<?php

namespace App\Services\Compras;

use App\Models\Compras\Pagoproveedor;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\PagoproveedorAnitaBridgeGate;
use App\Support\Compras\PagoproveedorAnitaSyncEstado;
use App\Support\Compras\PagoproveedorAnitaSyncLock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispara la grabación Anita diferida (cola / barrido) por el mismo camino
 * que {@see PagoproveedorService::sincronizarAnitaTesoreria()}.
 */
final class PagoproveedorAnitaSyncBridgeService
{
    public const ESPERA_FACTURA = 'espera_factura';

    public function __construct(
        private readonly PagoproveedorService $pagoproveedorService,
    ) {}

    /**
     * @return array{estado: string, mensaje: ?string}
     */
    public function sincronizarId(int $pagoproveedorId, bool $reemplazar, int $marca): array
    {
        if (! PagoproveedorAnitaBridgeGate::escrituraHabilitada()) {
            return ['estado' => 'omitido', 'mensaje' => 'Escritura Anita apagada.'];
        }

        $pago = Pagoproveedor::query()->find($pagoproveedorId);
        if ($pago === null) {
            return ['estado' => 'omitido', 'mensaje' => 'Orden de pago inexistente.'];
        }

        if ((string) $pago->estado === 'PRE CARGA') {
            return ['estado' => 'omitido', 'mensaje' => 'La OP sigue en PRE CARGA.'];
        }

        if ((int) ($pago->anita_sync_marca ?? 0) !== $marca) {
            return ['estado' => 'superado', 'mensaje' => 'Hay una grabación más nueva de esta OP.'];
        }

        $estado = strtoupper(trim((string) ($pago->anita_sync_estado ?? '')));
        if (! in_array($estado, [
            PagoproveedorAnitaSyncEstado::PENDIENTE,
            PagoproveedorAnitaSyncEstado::ERROR,
            '',
        ], true)) {
            return ['estado' => 'omitido', 'mensaje' => 'Estado Anita no pendiente: '.$estado];
        }

        // La cuenta corriente graba aplmovp contra la compra de Anita. Si la factura
        // todavía está en cola, el sync de CC la crea por su cuenta (syncCreate) en
        // paralelo con el job de la factura y puede duplicar la compra.
        $facturas = $this->facturasPendientesAnita($pagoproveedorId);
        if ($facturas !== []) {
            $mensaje = 'Espera que se graben en Anita las facturas: '.implode(', ', $facturas).'.';
            Pagoproveedor::query()
                ->whereKey($pagoproveedorId)
                ->where('anita_sync_marca', $marca)
                ->update(['anita_sync_error' => $mensaje]);

            return ['estado' => self::ESPERA_FACTURA, 'mensaje' => $mensaje];
        }

        try {
            $this->pagoproveedorService->sincronizarAnitaTesoreria($pago->fresh() ?? $pago, $reemplazar);
            $cerradas = Pagoproveedor::query()
                ->whereKey($pagoproveedorId)
                ->where('anita_sync_marca', $marca)
                ->update([
                    'anita_sync_estado' => PagoproveedorAnitaSyncEstado::SYNC_OK,
                    'anita_sync_error' => null,
                    'anita_sync_at' => now(),
                ]);
            if ($cerradas === 0) {
                return ['estado' => 'superado', 'mensaje' => 'La OP se volvió a grabar mientras Anita escribía.'];
            }

            return ['estado' => PagoproveedorAnitaSyncEstado::SYNC_OK, 'mensaje' => null];
        } catch (Throwable $e) {
            $mensaje = mb_substr($e->getMessage(), 0, 2000);
            $marcadas = Pagoproveedor::query()
                ->whereKey($pagoproveedorId)
                ->where('anita_sync_marca', $marca)
                ->update([
                    'anita_sync_estado' => PagoproveedorAnitaSyncEstado::ERROR,
                    'anita_sync_error' => $mensaje,
                    'anita_sync_at' => now(),
                ]);
            Log::warning('pagoproveedor.anita.cola.sync_fallo', [
                'pagoproveedor_id' => $pagoproveedorId,
                'marca' => $marca,
                'error' => $mensaje,
            ]);
            if ($marcadas === 0) {
                return ['estado' => 'superado', 'mensaje' => $mensaje];
            }

            throw $e;
        }
    }

    /**
     * @return array{
     *     omitida: bool,
     *     motivo: ?string,
     *     dry_run: bool,
     *     total: int,
     *     sincronizadas: int,
     *     errores: list<array{id: int, etiqueta: string, mensaje: string}>,
     *     filas: list<array{id: int, etiqueta: string, estado: string}>
     * }
     */
    public function barrer(bool $dryRun = false, ?int $limite = null, ?int $soloId = null): array
    {
        $vacio = [
            'omitida' => false,
            'motivo' => null,
            'dry_run' => $dryRun,
            'total' => 0,
            'sincronizadas' => 0,
            'errores' => [],
            'filas' => [],
        ];

        if (! PagoproveedorAnitaBridgeGate::syncBridgeProgramadoHabilitado()) {
            $vacio['omitida'] = true;
            $vacio['motivo'] = 'El barrido al bridge está deshabilitado, o la escritura Anita está apagada.';

            return $vacio;
        }

        $query = Pagoproveedor::query()
            ->where('estado', '!=', 'PRE CARGA')
            ->whereIn('anita_sync_estado', [
                PagoproveedorAnitaSyncEstado::PENDIENTE,
                PagoproveedorAnitaSyncEstado::ERROR,
            ])
            ->orderBy('id');

        if ($soloId !== null && $soloId > 0) {
            $query->where('id', $soloId);
        }

        if ($limite !== null && $limite > 0) {
            $query->limit($limite);
        }

        $ids = $query->pluck('id');
        $vacio['total'] = $ids->count();

        foreach ($ids as $id) {
            $pago = Pagoproveedor::query()->find((int) $id);
            if ($pago === null) {
                continue;
            }

            $etiqueta = $this->etiqueta($pago);
            if ($dryRun) {
                $facturas = $this->facturasPendientesAnita((int) $pago->id);
                $vacio['filas'][] = [
                    'id' => (int) $pago->id,
                    'etiqueta' => $etiqueta,
                    'estado' => (string) ($pago->anita_sync_estado ?? '')
                        .($facturas !== [] ? ' (espera facturas '.implode(', ', $facturas).')' : ''),
                ];

                continue;
            }

            try {
                $resultado = PagoproveedorAnitaSyncLock::conLock(
                    (int) $pago->id,
                    5,
                    fn () => $this->sincronizarId(
                        (int) $pago->id,
                        true,
                        (int) (Pagoproveedor::query()->whereKey((int) $pago->id)->value('anita_sync_marca') ?? 0),
                    ),
                );
                if (($resultado['estado'] ?? '') === PagoproveedorAnitaSyncEstado::SYNC_OK) {
                    $vacio['sincronizadas']++;
                }
                $vacio['filas'][] = [
                    'id' => (int) $pago->id,
                    'etiqueta' => $etiqueta,
                    'estado' => (string) ($resultado['estado'] ?? ''),
                ];
            } catch (LockTimeoutException) {
                $vacio['filas'][] = [
                    'id' => (int) $pago->id,
                    'etiqueta' => $etiqueta,
                    'estado' => 'en_curso',
                ];
            } catch (Throwable $e) {
                $mensaje = mb_substr($e->getMessage(), 0, 2000);
                $vacio['errores'][] = [
                    'id' => (int) $pago->id,
                    'etiqueta' => $etiqueta,
                    'mensaje' => $mensaje,
                ];
                Log::warning('pagoproveedor.sync_bridge_fallo', [
                    'pagoproveedor_id' => (int) $pago->id,
                    'error' => $mensaje,
                ]);
            }
        }

        return $vacio;
    }

    /**
     * Facturas contabilizadas que la OP aplica y que Anita todavía no tiene.
     *
     * @return list<string>
     */
    public function facturasPendientesAnita(int $pagoproveedorId): array
    {
        return DB::table('proveedor_cuentacorriente_aplicacion as a')
            ->join('proveedor_cuentacorriente as cc', function ($join) {
                $join->on('cc.id', '=', 'a.proveedor_cuentacorriente_id')
                    ->orOn('cc.id', '=', 'a.proveedor_cuentacorriente_aplicado_id');
            })
            ->join('comprobante_proveedor as cp', 'cp.id', '=', 'cc.comprobante_proveedor_id')
            ->where('a.pagoproveedor_id', $pagoproveedorId)
            ->where('cp.estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->whereIn('cp.anita_sync_estado', [
                ComprobanteProveedorAnitaSyncEstado::PENDIENTE,
                ComprobanteProveedorAnitaSyncEstado::ERROR,
            ])
            ->distinct()
            ->orderBy('cp.id')
            ->pluck('cp.id')
            ->map(fn ($id) => '#'.(int) $id)
            ->all();
    }

    private function etiqueta(Pagoproveedor $pago): string
    {
        $tipo = strtoupper(substr(trim((string) ($pago->tipocomprobante ?: 'OPP')), 0, 3));

        return sprintf('%s %s-%s', $tipo, (int) $pago->sucursal, (string) $pago->numerotransaccion);
    }
}
