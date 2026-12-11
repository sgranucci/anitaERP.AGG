<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Repositories\Ventas\ClienteRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * El Bierzo: candado de «Emite NC» que quedó prendido.
 *
 * Al grabar la nota de crédito el flag se apaga en el momento
 * (FacturacionService). Este paso barre lo que sigue habilitado
 * después de HORAS_GRACIA desde la última vez que lo pasaron a «Emite».
 *
 * La gracia sale de las habilitaciones reales de noviembre y diciembre 2026:
 * la nota sale en minutos, salvo un caso (habilitada a la tarde, emitida
 * a la mañana siguiente, 20 horas). 24 horas deja terminar ese circuito
 * y corta el resto, Carrefour incluido.
 */
final class NotaCreditoClienteEmiteNcCaducidadSupport
{
    public const HORAS_GRACIA = 24;

    /**
     * @return array{vencidos: list<array<string, mixed>>, en_gracia: list<array<string, mixed>>}
     */
    public function clasificar(?Carbon $ahora = null): array
    {
        $ahora = $ahora ?? now();
        $corte = $ahora->copy()->subHours(self::HORAS_GRACIA);

        $clientes = Cliente::query()
            ->whereIn('emitenotadecredito', [
                NotaCreditoClienteAprobacionSupport::EMITE,
                'S',
                's',
            ])
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'nombre', 'created_at']);

        $habilitadoEn = $this->ultimaHabilitacionPorCliente($clientes->pluck('id')->map(static fn ($id) => (int) $id)->all());

        $vencidos = [];
        $enGracia = [];
        foreach ($clientes as $cliente) {
            $id = (int) $cliente->id;
            $origen = isset($habilitadoEn[$id]) ? 'auditoria' : 'alta_cliente';
            $momento = $habilitadoEn[$id] ?? Carbon::parse((string) $cliente->created_at);
            $horas = round(($ahora->getTimestamp() - $momento->getTimestamp()) / 3600, 1);
            $fila = [
                'id' => $id,
                'codigo' => (string) $cliente->codigo,
                'nombre' => (string) $cliente->nombre,
                'habilitado_en' => $momento->format('Y-m-d H:i:s'),
                'horas' => $horas,
                'origen_fecha' => $origen,
            ];
            if ($momento->lte($corte)) {
                $vencidos[] = $fila;
            } else {
                $enGracia[] = $fila;
            }
        }

        return ['vencidos' => $vencidos, 'en_gracia' => $enGracia];
    }

    /**
     * Pasa a «No Emite» los vencidos (ERP + Anita). La auditoría de consola
     * se prende solo en esta corrida para que quede el cambio en la ficha.
     *
     * @return array{vencidos: list<array<string, mixed>>, en_gracia: list<array<string, mixed>>, errores: list<string>}
     */
    public function revocarVencidos(): array
    {
        $clasificacion = $this->clasificar();
        $errores = [];
        $anterior = config('audit.console');
        config(['audit.console' => true]);
        try {
            $repo = app(ClienteRepositoryInterface::class);
            foreach ($clasificacion['vencidos'] as $fila) {
                try {
                    $repo->marcarNoEmiteNcTrasNotaCredito((int) $fila['id']);
                } catch (\Throwable $e) {
                    $errores[] = $fila['codigo'].': '.$e->getMessage();
                    Log::warning('cliente.emite_nc.caducidad_fallo', [
                        'cliente_id' => $fila['id'],
                        'codigo' => $fila['codigo'],
                        'mensaje' => $e->getMessage(),
                    ]);
                }
            }
        } finally {
            config(['audit.console' => $anterior]);
        }

        $clasificacion['errores'] = $errores;
        Log::info('cliente.emite_nc.caducidad', [
            'vencidos' => count($clasificacion['vencidos']),
            'en_gracia' => count($clasificacion['en_gracia']),
            'errores' => count($errores),
        ]);

        return $clasificacion;
    }

    /**
     * Última vez que el flag pasó a un valor que autoriza la nota de crédito.
     * Una baja posterior no pisa esa fecha: si hoy está en «Emite», manda el alta más nueva.
     *
     * @param  list<int>  $ids
     * @return array<int, Carbon>
     */
    private function ultimaHabilitacionPorCliente(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $filas = DB::table('audits')
            ->where('auditable_type', Cliente::class)
            ->whereIn('auditable_id', $ids)
            ->where('new_values', 'like', '%emitenotadecredito%')
            ->orderByDesc('id')
            ->get(['auditable_id', 'created_at', 'new_values']);

        $ultimo = [];
        foreach ($filas as $fila) {
            $id = (int) $fila->auditable_id;
            if (isset($ultimo[$id])) {
                continue;
            }
            $nuevo = json_decode((string) $fila->new_values, true);
            if (! is_array($nuevo) || ! array_key_exists('emitenotadecredito', $nuevo)) {
                continue;
            }
            if (! NotaCreditoClienteAprobacionSupport::clienteAutoriza($nuevo['emitenotadecredito'])) {
                continue;
            }
            $ultimo[$id] = Carbon::parse((string) $fila->created_at);
        }

        return $ultimo;
    }
}
