<?php

namespace App\Services\Ventas;

use App\Models\Seguridad\Usuario;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\PedidoImpresionErpLogSupport;
use App\Support\Ventas\PedidoImpresoraDefaultSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Control horario: altas de pedido sin impresión OK → reimprime en la impresora del usuario que cargó.
 */
class PedidoImpresionAltaControlService
{
    public function __construct(
        private PedidoService $pedidoService,
    ) {}

    /**
     * @return array{
     *   omitido?: bool,
     *   motivo?: string,
     *   desde: string,
     *   hasta: string,
     *   cantidad: int,
     *   reimpresos_ok: int,
     *   reimpresos_fail: int,
     *   pedidos: list<array<string, mixed>>,
     *   destinos: list<string>,
     *   mail_enviado: bool,
     *   mail_destino?: string,
     *   mail_error?: string
     * }
     */
    public function ejecutar(bool $reimprimir, bool $enviarMail, bool $dryRun): array
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return [
                'omitido' => true,
                'motivo' => 'Solo aplica en El Bierzo.',
                'desde' => '',
                'hasta' => '',
                'cantidad' => 0,
                'reimpresos_ok' => 0,
                'reimpresos_fail' => 0,
                'pedidos' => [],
                'destinos' => [],
                'mail_enviado' => false,
            ];
        }

        $lookbackHoras = max(1, (int) config('pedido.control_impresion_alta.lookback_horas', 3));
        $graciaMinutos = max(0, (int) config('pedido.control_impresion_alta.gracia_minutos', 15));

        $hasta = Carbon::now()->subMinutes($graciaMinutos);
        $desde = $hasta->copy()->subHours($lookbackHoras);

        $filas = PedidoImpresionErpLogSupport::pedidosSinImpresionOk($desde, $hasta);
        $pedidos = $filas->map(static function ($r) {
            return [
                'id' => (int) $r->id,
                'codigo' => (string) $r->codigo,
                'created_at' => (string) $r->created_at,
                'usuario_id' => (int) $r->usuario_id,
                'usuario' => (string) $r->usuario,
                'nombre_usuario' => (string) $r->nombre_usuario,
                'cliente' => (string) ($r->cliente ?? ''),
                'reimpresion_ok' => null,
                'reimpresion_mensaje' => null,
            ];
        })->all();

        $base = [
            'desde' => $desde->format('Y-m-d H:i:s'),
            'hasta' => $hasta->format('Y-m-d H:i:s'),
            'cantidad' => count($pedidos),
            'reimpresos_ok' => 0,
            'reimpresos_fail' => 0,
            'pedidos' => $pedidos,
            'destinos' => $this->destinos(),
            'mail_enviado' => false,
        ];

        Log::info('pedido.control_impresion_alta', [
            'desde' => $base['desde'],
            'hasta' => $base['hasta'],
            'cantidad' => $base['cantidad'],
            'ids' => array_column($pedidos, 'id'),
            'dry_run' => $dryRun,
            'reimprimir' => $reimprimir && ! $dryRun,
        ]);

        if ($pedidos === [] || $dryRun) {
            return $base;
        }

        if ($reimprimir) {
            $authPrev = Auth::user();
            try {
                foreach ($base['pedidos'] as $i => $p) {
                    $resultado = $this->reimprimirComoUsuario((int) $p['id'], (int) $p['usuario_id']);
                    $base['pedidos'][$i]['reimpresion_ok'] = $resultado['ok'];
                    $base['pedidos'][$i]['reimpresion_mensaje'] = $resultado['mensaje'];
                    if ($resultado['ok']) {
                        $base['reimpresos_ok']++;
                    } else {
                        $base['reimpresos_fail']++;
                    }
                }
            } finally {
                if ($authPrev) {
                    Auth::login($authPrev);
                } else {
                    Auth::logout();
                }
            }
        }

        if (! $enviarMail) {
            return $base;
        }

        // Mail solo si quedaron fallos (o no se reimprimió y había pendientes).
        $fallidos = array_values(array_filter(
            $base['pedidos'],
            static fn (array $p) => $reimprimir
                ? empty($p['reimpresion_ok'])
                : true
        ));
        if ($fallidos === []) {
            return $base;
        }

        $destinos = $base['destinos'];
        if ($destinos === []) {
            $base['mail_error'] = 'Sin destinatarios configurados (PEDIDO_CONTROL_IMPRESION_ALTA_EMAIL).';

            return $base;
        }

        $lineas = [
            'Control impresión pedidos ERP (El Bierzo)',
            'Ventana: '.$base['desde'].' → '.$base['hasta'].' (gracia '.$graciaMinutos.' min)',
            'Pendientes detectados: '.$base['cantidad'],
            'Reimpresos OK: '.$base['reimpresos_ok'].' · Fallidos: '.$base['reimpresos_fail'],
            '',
        ];
        foreach ($fallidos as $p) {
            $lineas[] = sprintf(
                '- %s | id=%d | %s | %s | %s | %s',
                $p['created_at'],
                $p['id'],
                $p['codigo'],
                $p['usuario'],
                $p['cliente'],
                $p['reimpresion_mensaje'] ?? 'sin reimpresión'
            );
        }
        $lineas[] = '';
        $lineas[] = 'Se intentó imprimir con la impresora (Configura salida) del usuario que cargó el pedido.';

        try {
            Mail::raw(implode("\n", $lineas), function ($message) use ($destinos, $fallidos) {
                $message->to($destinos)
                    ->subject(sprintf(
                        '[anitaERP] %d pedido(s) sin imprimir tras reintento (%s)',
                        count($fallidos),
                        Carbon::now()->format('d/m H:i')
                    ));
            });
            $base['mail_enviado'] = true;
            $base['mail_destino'] = implode(', ', $destinos);
        } catch (\Throwable $e) {
            $base['mail_error'] = $e->getMessage();
            report($e);
        }

        return $base;
    }

    /**
     * @return array{ok:bool,mensaje:string}
     */
    private function reimprimirComoUsuario(int $pedidoId, int $usuarioId): array
    {
        if ($usuarioId <= 0) {
            return [
                'ok' => false,
                'mensaje' => 'Pedido sin usuario_id; no se puede usar seteo de impresora.',
            ];
        }

        $usuario = Usuario::query()->find($usuarioId);
        if (! $usuario) {
            return [
                'ok' => false,
                'mensaje' => 'Usuario id '.$usuarioId.' no encontrado.',
            ];
        }

        Auth::login($usuario);
        PedidoImpresoraDefaultSupport::asegurarParaUsuarioActual();

        return $this->pedidoService->imprimirPedido($pedidoId);
    }

    /**
     * @return list<string>
     */
    private function destinos(): array
    {
        $raw = (string) config('pedido.control_impresion_alta.email', '');
        $partes = preg_split('/[,\s;]+/', $raw) ?: [];
        $out = [];
        foreach ($partes as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = $email;
            }
        }

        return array_values(array_unique($out));
    }
}
