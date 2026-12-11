<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Asiento;
use App\Support\Contable\CalendarioImpositivoImpuestosSupport as Imp;
use App\Support\Contable\CuentacontableSaldoMesSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaSupport;
use Illuminate\Support\Facades\DB;

/**
 * Lectura mensual de mayores para el dashboard de Impuestos
 * (agregado cuentacontable_saldo_mes, una query por empresa).
 */
final class ImpuestosMayorReader
{
    /**
     * Debe/Haber/saldo por cuenta y mes (YYYYMM) para una empresa.
     * haber_sin_apertura = Haber del mes menos el asiento de apertura (tipo APE).
     *
     * @param  list<int>  $cuentas
     * @param  list<int>  $periodosMes  YYYYMM
     * @return array<int, array<int, array{debe: float, haber: float, haber_sin_apertura: float, saldo_periodo: float, saldo_ejercicio: float}>>
     */
    public function seriesPorCuenta(int $empresaId, array $cuentas, array $periodosMes): array
    {
        $cuentas = array_values(array_unique(array_filter(array_map('intval', $cuentas), fn (int $c) => $c > 0)));
        $periodosMes = array_values(array_filter(array_map('intval', $periodosMes), fn (int $p) => $p > 0));
        sort($periodosMes);

        $out = [];
        foreach ($cuentas as $c) {
            $out[$c] = [];
            foreach ($periodosMes as $p) {
                $out[$c][$p] = [
                    'debe' => 0.0,
                    'haber' => 0.0,
                    'haber_sin_apertura' => 0.0,
                    'saldo_periodo' => 0.0,
                    'saldo_ejercicio' => 0.0,
                ];
            }
        }
        if ($empresaId <= 0 || $cuentas === [] || $periodosMes === []) {
            return $out;
        }

        $hasta = max($periodosMes);
        $anio = intdiv(min($periodosMes), 100);
        $inicioEjercicio = $anio * 100 + 1;
        $monedaId = CuentacontableSaldoMesSupport::monedaLocalId();
        $periodosSet = array_fill_keys($periodosMes, true);

        $placeholders = implode(',', array_fill(0, count($cuentas), '?'));
        $rows = DB::table('cuentacontable_saldo_mes as s')
            ->join('cuentacontable as c', 'c.id', '=', 's.cuentacontable_id')
            ->where('s.empresa_id', $empresaId)
            ->whereRaw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED) IN ('.$placeholders.')', $cuentas)
            ->whereBetween('s.anio_mes', [$inicioEjercicio, $hasta])
            ->where(function ($q) use ($monedaId) {
                $q->where('s.moneda_id', $monedaId)->orWhereNull('s.moneda_id');
            })
            ->groupBy('s.anio_mes', DB::raw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED)'))
            ->orderBy('s.anio_mes')
            ->select([
                's.anio_mes',
                DB::raw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED) as codigo'),
                DB::raw('SUM(COALESCE(s.debe_local, s.debe)) as debe'),
                DB::raw('SUM(COALESCE(s.haber_local, s.haber)) as haber'),
                DB::raw('SUM(COALESCE(s.monto_local, s.monto)) as saldo_periodo'),
            ])
            ->get();

        /** @var array<int, array<int, array{debe: float, haber: float, saldo_periodo: float}>> $porMes */
        $porMes = [];
        foreach ($rows as $row) {
            $codigo = (int) $row->codigo;
            $periodo = (int) $row->anio_mes;
            $porMes[$codigo][$periodo] = [
                'debe' => (float) $row->debe,
                'haber' => (float) $row->haber,
                'saldo_periodo' => (float) $row->saldo_periodo,
            ];
        }

        foreach ($cuentas as $codigo) {
            $running = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $periodo = $anio * 100 + $m;
                if ($periodo > $hasta) {
                    break;
                }
                $mov = $porMes[$codigo][$periodo] ?? [
                    'debe' => 0.0,
                    'haber' => 0.0,
                    'saldo_periodo' => 0.0,
                ];
                $running += $mov['saldo_periodo'];
                if (isset($periodosSet[$periodo])) {
                    $out[$codigo][$periodo] = [
                        'debe' => $mov['debe'],
                        'haber' => $mov['haber'],
                        'haber_sin_apertura' => $mov['haber'],
                        'saldo_periodo' => $mov['saldo_periodo'],
                        'saldo_ejercicio' => $running,
                    ];
                }
            }
        }

        $apertura = $this->haberAsientoApertura($empresaId, $cuentas, $periodosMes);
        foreach ($cuentas as $codigo) {
            foreach ($periodosMes as $periodo) {
                $haber = (float) ($out[$codigo][$periodo]['haber'] ?? 0);
                $ape = (float) ($apertura[$codigo][$periodo] ?? 0);
                $out[$codigo][$periodo]['haber_sin_apertura'] = max(0.0, $haber - $ape);
            }
        }

        return $out;
    }

    /**
     * Haber (moneda local) de asientos de apertura por cuenta y mes.
     *
     * @param  list<int>  $cuentas
     * @param  list<int>  $periodosMes
     * @return array<int, array<int, float>>
     */
    private function haberAsientoApertura(int $empresaId, array $cuentas, array $periodosMes): array
    {
        $out = [];
        foreach ($cuentas as $c) {
            $out[$c] = [];
            foreach ($periodosMes as $p) {
                $out[$c][$p] = 0.0;
            }
        }
        if ($empresaId <= 0 || $cuentas === [] || $periodosMes === []) {
            return $out;
        }

        $anio = intdiv(min($periodosMes), 100);
        $desde = sprintf('%04d-01-01', $anio);
        $hastaMes = max($periodosMes) % 100;
        $hasta = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', intdiv(max($periodosMes), 100), $hastaMes)));
        $periodosSet = array_fill_keys($periodosMes, true);
        $placeholders = implode(',', array_fill(0, count($cuentas), '?'));

        $rows = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as c', 'c.id', '=', 'am.cuentacontable_id')
            ->join('tipoasiento as t', 't.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->where('am.monto', '<', 0)
            ->whereRaw('UPPER(TRIM(t.abreviatura)) = ?', [MayorPlanoCuentaSupport::TIPO_ASIENTO_APERTURA])
            ->whereRaw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED) IN ('.$placeholders.')', $cuentas)
            ->where(function ($q) {
                $q->whereNull('a.estado_aprobacion')
                    ->orWhere('a.estado_aprobacion', Asiento::ESTADO_APROBACION_CONFIRMADO);
            })
            ->select([
                'a.fecha',
                'am.monto',
                'am.moneda_id',
                'am.cotizacion',
                DB::raw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED) as codigo'),
            ])
            ->get();

        foreach ($rows as $row) {
            $codigo = (int) $row->codigo;
            $periodo = (int) date('Ym', strtotime((string) $row->fecha));
            if (! isset($out[$codigo][$periodo]) || ! isset($periodosSet[$periodo])) {
                continue;
            }
            $local = CuentacontableSaldoMesSupport::convertirMontoLocal(
                (float) $row->monto,
                (int) $row->moneda_id,
                $row->cotizacion,
            );
            $out[$codigo][$periodo] += abs($local);
        }

        return $out;
    }

    /**
     * Ventas mensuales (cuentas 41*): Haber − Debe.
     *
     * @param  list<int>  $periodosMes
     * @return array<int, float> YYYYMM => monto
     */
    public function ventasMensuales(int $empresaId, array $periodosMes): array
    {
        $periodosMes = array_values(array_filter(array_map('intval', $periodosMes), fn (int $p) => $p > 0));
        $out = [];
        foreach ($periodosMes as $p) {
            $out[$p] = 0.0;
        }
        if ($empresaId <= 0 || $periodosMes === []) {
            return $out;
        }

        $desde = min($periodosMes);
        $hasta = max($periodosMes);
        $monedaId = CuentacontableSaldoMesSupport::monedaLocalId();

        $rows = DB::table('cuentacontable_saldo_mes as s')
            ->join('cuentacontable as c', 'c.id', '=', 's.cuentacontable_id')
            ->where('s.empresa_id', $empresaId)
            ->whereBetween('s.anio_mes', [$desde, $hasta])
            ->whereRaw('CAST(REPLACE(c.codigo, "-", "") AS UNSIGNED) BETWEEN ? AND ?', [
                Imp::VENTAS_DESDE,
                Imp::VENTAS_HASTA,
            ])
            ->where(function ($q) use ($monedaId) {
                $q->where('s.moneda_id', $monedaId)->orWhereNull('s.moneda_id');
            })
            ->groupBy('s.anio_mes')
            ->select([
                's.anio_mes',
                DB::raw('SUM(COALESCE(s.debe_local, s.debe)) as debe'),
                DB::raw('SUM(COALESCE(s.haber_local, s.haber)) as haber'),
            ])
            ->get();

        foreach ($rows as $row) {
            $periodo = (int) $row->anio_mes;
            if (! array_key_exists($periodo, $out)) {
                continue;
            }
            $out[$periodo] = (float) $row->haber - (float) $row->debe;
        }

        return $out;
    }
}
