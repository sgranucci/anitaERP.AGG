<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Caja_Movimiento_Cuentacaja;
use App\Models\Caja\Cuentacaja;
use App\Models\Contable\Asiento_Movimiento;
use Carbon\Carbon;

/**
 * Consulta de control del clearing Multicheque (cuenta de caja + mayor de orden).
 */
final class MultichequeSaldoSupport
{
    /**
     * @return array{
     *   cuenta: ?Cuentacaja,
     *   filas: list<array<string, mixed>>,
     *   saldo_final: float,
     *   total_debe: float,
     *   total_haber: float
     * }
     */
    public static function consultar(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta
    ): array {
        $cuenta = IngresoEgresoMultichequeSupport::cuentacaja();
        if (! $cuenta) {
            return [
                'cuenta' => null,
                'filas' => [],
                'saldo_final' => 0.0,
                'total_debe' => 0.0,
                'total_haber' => 0.0,
            ];
        }

        $desde = Carbon::parse($fechaDesde)->startOfDay();
        $hasta = Carbon::parse($fechaHasta)->endOfDay();

        $lineasCaja = Caja_Movimiento_Cuentacaja::query()
            ->with([
                'caja_movimientos:id,fecha,numerotransaccion,detalle,tipotransaccion_caja_id,empresa_id',
                'caja_movimientos.tipotransaccioncajas:id,abreviatura,nombre',
            ])
            ->where('cuentacaja_id', $cuenta->id)
            ->whereHas('caja_movimientos', function ($q) use ($empresaId, $desde, $hasta) {
                $q->where('empresa_id', $empresaId)
                    ->whereDate('fecha', '>=', $desde->toDateString())
                    ->whereDate('fecha', '<=', $hasta->toDateString());
            })
            ->get();

        $filas = [];
        foreach ($lineasCaja as $linea) {
            $mov = $linea->caja_movimientos;
            if (! $mov) {
                continue;
            }
            $monto = (float) ($linea->monto ?? 0);
            $filas[] = [
                'origen' => 'caja',
                'fecha' => self::fechaYmd($mov->fecha),
                'comprobante' => trim(
                    (string) ($mov->tipotransaccioncajas->abreviatura ?? '')
                    .' '
                    .(string) ($mov->numerotransaccion ?? '')
                ),
                'detalle' => (string) ($mov->detalle ?? $linea->observacion ?? ''),
                'debe' => $monto > 0 ? round($monto, 2) : 0.0,
                'haber' => $monto < 0 ? round(abs($monto), 2) : 0.0,
                'caja_movimiento_id' => (int) $mov->id,
            ];
        }

        $cuentaContableId = (int) ($cuenta->cuentacontable_id ?? 0);
        if ($cuentaContableId > 0) {
            $movimientosAsiento = Asiento_Movimiento::query()
                ->with(['asientos:id,fecha,numeroasiento,observacion,empresa_id,caja_movimiento_id'])
                ->where('cuentacontable_id', $cuentaContableId)
                ->whereHas('asientos', function ($q) use ($empresaId, $desde, $hasta) {
                    $q->where('empresa_id', $empresaId)
                        ->whereDate('fecha', '>=', $desde->toDateString())
                        ->whereDate('fecha', '<=', $hasta->toDateString());
                })
                ->get();

            $idsCajaYa = collect($filas)->pluck('caja_movimiento_id')->filter()->all();
            foreach ($movimientosAsiento as $am) {
                $asiento = $am->asientos;
                if (! $asiento) {
                    continue;
                }
                $cajaId = (int) ($asiento->caja_movimiento_id ?? 0);
                if ($cajaId > 0 && in_array($cajaId, $idsCajaYa, true)) {
                    continue;
                }
                $montoAsiento = (float) ($am->monto ?? 0);
                if (abs($montoAsiento) <= 0.000001) {
                    continue;
                }
                $filas[] = [
                    'origen' => 'asiento',
                    'fecha' => self::fechaYmd($asiento->fecha),
                    'comprobante' => 'ASI '.(string) ($asiento->numeroasiento ?? ''),
                    'detalle' => (string) ($asiento->observacion ?? $am->observacion ?? ''),
                    'debe' => $montoAsiento > 0 ? round($montoAsiento, 2) : 0.0,
                    'haber' => $montoAsiento < 0 ? round(abs($montoAsiento), 2) : 0.0,
                    'caja_movimiento_id' => $cajaId,
                ];
            }
        }

        usort($filas, static function (array $a, array $b): int {
            $cmp = strcmp((string) $a['fecha'], (string) $b['fecha']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) ($a['caja_movimiento_id'] ?? 0)) <=> ((int) ($b['caja_movimiento_id'] ?? 0));
        });

        $saldo = 0.0;
        $totalDebe = 0.0;
        $totalHaber = 0.0;
        foreach ($filas as &$fila) {
            $totalDebe += $fila['debe'];
            $totalHaber += $fila['haber'];
            $saldo = round($saldo + $fila['debe'] - $fila['haber'], 2);
            $fila['saldo'] = $saldo;
        }
        unset($fila);

        return [
            'cuenta' => $cuenta,
            'filas' => $filas,
            'saldo_final' => $saldo,
            'total_debe' => round($totalDebe, 2),
            'total_haber' => round($totalHaber, 2),
        ];
    }

    /**
     * @param  iterable  $empresaQuery
     * @return array{empresa_id: int, fecha_desde: string, fecha_hasta: string}
     */
    public static function filtrosDesdeRequest(array $input, $empresaQuery): array
    {
        $empresas = collect($empresaQuery);
        $empresaId = (int) ($input['empresa_id'] ?? 0);
        if ($empresaId <= 0 && $empresas->count() === 1) {
            $empresaId = (int) $empresas->first()->id;
        }

        $desde = (string) ($input['fecha_desde'] ?? now()->startOfMonth()->toDateString());
        $hasta = (string) ($input['fecha_hasta'] ?? now()->toDateString());

        return [
            'empresa_id' => $empresaId,
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
        ];
    }

    private static function fechaYmd(mixed $fecha): string
    {
        if ($fecha instanceof Carbon) {
            return $fecha->toDateString();
        }
        $raw = trim((string) $fecha);
        if ($raw === '') {
            return '';
        }

        try {
            return Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return $raw;
        }
    }
}
