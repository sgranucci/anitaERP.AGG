<?php

namespace App\Support\Contable\ReporteDefinible;

use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Contable\AsientoMovimientoVentanaSupport;
use App\Support\Contable\CuentacontableSaldoMesSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaSupport;
use Illuminate\Support\Facades\DB;

/**
 * Lectura de saldos para reportes definibles (asientos + filtro c.costo).
 */
class ReporteDefinibleSaldoReader
{
    /** @var array<string, array{valor: float, fecha: string|null, exacta: bool, hacia_adelante: bool}> */
    private array $cacheCotizacionDia = [];

    /** Movimientos descartados en la última lectura porque la moneda no tiene ninguna cotización cargada. */
    private int $movimientosSinCotizacion = 0;

    /** Movimientos convertidos con la cotización vigente de un día anterior (la tabla no la tiene para su fecha). */
    private int $movimientosCotizacionVigente = 0;

    private ?string $fechaCotizacionVigenteMasVieja = null;

    public function movimientosSinCotizacion(): int
    {
        return $this->movimientosSinCotizacion;
    }

    public function movimientosCotizacionVigente(): int
    {
        return $this->movimientosCotizacionVigente;
    }

    public function fechaCotizacionVigenteMasVieja(): ?string
    {
        return $this->fechaCotizacionVigenteMasVieja;
    }

    /**
     * @param  list<int>  $empresaIds
     * @param  list<int>  $codigos
     * @return list<array{codigo: int, ccosto: int, monto: float, fecha: string, empresa_id: int}>
     */
    public function listarMovimientos(
        array $empresaIds,
        string $fechaDesde,
        string $fechaHasta,
        array $codigos,
        string $modoAsientos,
        int $monedaId,
        bool $soloMonedaOrigen = false,
        ?string $fechaCotizacionCierre = null,
    ): array {
        if ($empresaIds === [] || $codigos === [] || $fechaDesde === '' || $fechaHasta === '') {
            return [];
        }

        $this->movimientosSinCotizacion = 0;
        $this->movimientosCotizacionVigente = 0;
        $this->fechaCotizacionVigenteMasVieja = null;
        $monedaLocalId = CuentacontableSaldoMesSupport::monedaLocalId();
        $codigosStr = array_map('strval', $codigos);
        $fechaFx = $fechaCotizacionCierre && strlen($fechaCotizacionCierre) >= 10
            ? substr($fechaCotizacionCierre, 0, 10)
            : null;

        // c.codigo no tiene índice: el plan arranca por asiento y recorre todos
        // los movimientos. Resolver ids deja entrar por asiento_movimiento_cuenta_asiento_idx.
        $cuentaIds = DB::table('cuentacontable')
            ->whereIn('empresa_id', $empresaIds)
            ->where('tipocuenta', 1)
            ->whereIn('codigo', $codigosStr)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        if ($cuentaIds === []) {
            return [];
        }

        $usarSaldoMes = $this->puedeLeerSaldoMes($monedaId, $monedaLocalId, $soloMonedaOrigen, $fechaFx);
        $out = [];
        $mesesCompletos = [];

        foreach (AsientoMovimientoVentanaSupport::ventanasMensuales($fechaDesde, $fechaHasta) as [$mesDesde, $mesHasta]) {
            if ($usarSaldoMes && AsientoMovimientoVentanaSupport::esMesCompleto($mesDesde, $mesHasta)) {
                $mesesCompletos[] = [$mesDesde, $mesHasta];
                continue;
            }
            $this->acumularMovimientosAsiento(
                $out,
                $empresaIds,
                $cuentaIds,
                $mesDesde,
                $mesHasta,
                $fechaDesde,
                $fechaHasta,
                $modoAsientos,
                $monedaId,
                $monedaLocalId,
                $soloMonedaOrigen,
                $fechaFx,
            );
        }

        if ($mesesCompletos !== []) {
            $desdeAgg = $mesesCompletos[0][0];
            $hastaAgg = $mesesCompletos[array_key_last($mesesCompletos)][1];
            $agregados = $this->movimientosDesdeSaldoMes(
                $empresaIds,
                $cuentaIds,
                $desdeAgg,
                $hastaAgg,
                $monedaId,
                $soloMonedaOrigen,
            );
            if ($agregados === null) {
                // Snapshot ausente: el mes completo se lee de asientos, igual que un rango a día.
                foreach ($mesesCompletos as [$mesDesde, $mesHasta]) {
                    $this->acumularMovimientosAsiento(
                        $out,
                        $empresaIds,
                        $cuentaIds,
                        $mesDesde,
                        $mesHasta,
                        $fechaDesde,
                        $fechaHasta,
                        $modoAsientos,
                        $monedaId,
                        $monedaLocalId,
                        $soloMonedaOrigen,
                        $fechaFx,
                    );
                }
            } else {
                $this->restarExcluidosDeAgregado(
                    $agregados,
                    $empresaIds,
                    $cuentaIds,
                    $desdeAgg,
                    $hastaAgg,
                    $fechaDesde,
                    $fechaHasta,
                    $modoAsientos,
                    $monedaId,
                    $monedaLocalId,
                    $soloMonedaOrigen,
                );
                foreach ($agregados as $fila) {
                    if (abs((float) $fila['monto']) < 1e-9) {
                        continue;
                    }
                    $out[] = $fila;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array{codigo: int, ccosto: int, monto: float, fecha: string}>  $movimientos
     * @param  list<array{desde: int, hasta: int}>  $rangosDefinicion
     * @param  array{desde: int, hasta: int}|null  $filtroRuntime
     */
    public function sumarAsignacion(
        array $movimientos,
        int $codigoCuenta,
        string $cargaCcosto,
        array $rangosDefinicion,
        ?array $filtroRuntime,
        int $signo = 1,
    ): float {
        $signo = $signo >= 0 ? 1 : -1;
        $total = 0.0;

        foreach ($movimientos as $mov) {
            if ((int) $mov['codigo'] !== $codigoCuenta) {
                continue;
            }
            $cc = (int) $mov['ccosto'];
            if (! $this->pasaFiltroDefinicion($cargaCcosto, $rangosDefinicion, $cc)) {
                continue;
            }
            if ($filtroRuntime !== null && ! $this->pasaFiltroRuntime($cc, $filtroRuntime)) {
                continue;
            }
            $total += (float) $mov['monto'];
        }

        return round($total * $signo, 2);
    }

    /**
     * Suma de una asignación acotada a un c.costo concreto (0 = sin c.costo).
     *
     * @param  list<array{codigo: int, ccosto: int, monto: float, fecha: string}>  $movimientos
     * @param  list<array{desde: int, hasta: int}>  $rangosDefinicion
     */
    public function sumarAsignacionEnCcosto(
        array $movimientos,
        int $codigoCuenta,
        string $cargaCcosto,
        array $rangosDefinicion,
        int $ccostoExacto,
        int $signo = 1,
    ): float {
        $signo = $signo >= 0 ? 1 : -1;
        $total = 0.0;

        foreach ($movimientos as $mov) {
            if ((int) $mov['codigo'] !== $codigoCuenta) {
                continue;
            }
            $cc = (int) $mov['ccosto'];
            if ($cc !== $ccostoExacto) {
                continue;
            }
            if (! $this->pasaFiltroDefinicion($cargaCcosto, $rangosDefinicion, $cc)) {
                continue;
            }
            $total += (float) $mov['monto'];
        }

        return round($total * $signo, 2);
    }

    /**
     * Códigos de c.costo presentes en movimientos (incluye 0 si hay sin c.costo).
     *
     * @param  list<array{codigo: int, ccosto: int, monto: float, fecha: string}>  $movimientos
     * @return list<int>
     */
    public function codigosCcostoEnMovimientos(array $movimientos): array
    {
        $set = [];
        foreach ($movimientos as $mov) {
            $set[(int) $mov['ccosto']] = true;
        }
        $out = array_map('intval', array_keys($set));
        sort($out);

        return $out;
    }

    /**
     * @param  list<array{desde: int, hasta: int}>  $rangos
     */
    private function pasaFiltroDefinicion(string $carga, array $rangos, int $ccosto): bool
    {
        $carga = ReporteDefinibleSupport::normalizarCargaCcosto($carga);
        if ($carga === ReporteDefinibleSupport::CCOSTO_SIN) {
            return true;
        }
        // Anita l-infomae valida_ccosto: si la cuenta pide rango o particular
        // pero no tiene filas en infoccos, el movimiento entra igual.
        if ($rangos === []) {
            return true;
        }
        foreach ($rangos as $r) {
            if ($this->pasaRango($ccosto, (int) $r['desde'], (int) $r['hasta'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{desde?: int, hasta?: int, codigo_set?: array<int, true>}  $filtroRuntime
     */
    private function pasaFiltroRuntime(int $ccosto, array $filtroRuntime): bool
    {
        if (isset($filtroRuntime['codigo_set']) && is_array($filtroRuntime['codigo_set'])) {
            if (! isset($filtroRuntime['codigo_set'][$ccosto])) {
                return false;
            }
        }
        $desde = (int) ($filtroRuntime['desde'] ?? 0);
        $hasta = (int) ($filtroRuntime['hasta'] ?? 0);
        if ($desde > 0 || $hasta > 0) {
            return $this->pasaRango($ccosto, $desde, $hasta);
        }

        return true;
    }

    private function pasaRango(int $ccosto, int $desde, int $hasta): bool
    {
        if ($desde <= 0 && $hasta <= 0) {
            return true;
        }
        if ($hasta < $desde) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        if ($desde > 0 && $ccosto < $desde) {
            return false;
        }
        if ($hasta > 0 && $ccosto > $hasta) {
            return false;
        }

        return true;
    }

    private function puedeLeerSaldoMes(
        int $monedaId,
        int $monedaLocalId,
        bool $soloMonedaOrigen,
        ?string $fechaFx,
    ): bool {
        // El agregado ya está en pesos (monto_local) o en moneda origen.
        // Reexpresar a otra moneda, o cotizar al cierre, exige cada asiento.
        if ($fechaFx !== null) {
            return false;
        }
        if ($soloMonedaOrigen) {
            return true;
        }

        return $monedaId === $monedaLocalId;
    }

    /**
     * @param  list<array{codigo: int, ccosto: int, monto: float, fecha: string, empresa_id: int}>  $out
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentaIds
     */
    private function acumularMovimientosAsiento(
        array &$out,
        array $empresaIds,
        array $cuentaIds,
        string $mesDesde,
        string $mesHasta,
        string $ventanaDesde,
        string $ventanaHasta,
        string $modoAsientos,
        int $monedaId,
        int $monedaLocalId,
        bool $soloMonedaOrigen,
        ?string $fechaFx,
    ): void {
        $query = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as c', 'c.id', '=', 'am.cuentacontable_id')
            ->leftJoin('centrocosto as cc', 'cc.id', '=', 'am.centrocosto_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->whereIn('a.empresa_id', $empresaIds)
            ->whereIn('am.cuentacontable_id', $cuentaIds)
            ->where('a.fecha', '>=', $mesDesde)
            ->where('a.fecha', '<=', $mesHasta)
            ->select([
                'c.codigo',
                'cc.codigo as ccosto_codigo',
                'a.fecha',
                'a.empresa_id',
                'am.monto',
                'am.moneda_id',
                'am.cotizacion',
                'am.observacion as mov_obs',
                'a.observacion as asiento_obs',
                'ta.abreviatura as tipo_abrev',
            ]);

        if ($soloMonedaOrigen) {
            $query->where('am.moneda_id', $monedaId);
        }

        foreach ($query->cursor() as $row) {
            $tipo = (string) ($row->tipo_abrev ?? '');
            $descripcion = trim((string) ($row->mov_obs ?? ''));
            if ($descripcion === '') {
                $descripcion = trim((string) ($row->asiento_obs ?? ''));
            }
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento($tipo, $modoAsientos, $descripcion)
                || MayorPlanoCuentaSupport::aperturaOmitidaPorCierreEnVentana(
                    $tipo,
                    MayorPlanoCuentaSupport::ymdDesdeFecha((string) $row->fecha),
                    $modoAsientos,
                    MayorPlanoCuentaSupport::ymdDesdeFecha($ventanaDesde),
                    MayorPlanoCuentaSupport::ymdDesdeFecha($ventanaHasta),
                )) {
                continue;
            }

            $fechaAsiento = (string) $row->fecha;
            $fechaParaFx = $fechaFx ?? $fechaAsiento;

            $importe = $this->importeEnMonedaReporte(
                (float) $row->monto,
                (int) $row->moneda_id,
                $monedaId,
                $monedaLocalId,
                $soloMonedaOrigen,
                isset($row->cotizacion) ? (float) $row->cotizacion : null,
                $fechaParaFx,
            );
            if (abs($importe) < 1e-9) {
                continue;
            }

            $out[] = [
                'codigo' => (int) $row->codigo,
                'ccosto' => (int) ($row->ccosto_codigo ?? 0),
                'monto' => $importe,
                'fecha' => $fechaAsiento,
                'empresa_id' => (int) ($row->empresa_id ?? 0),
            ];
        }
    }

    /**
     * Una fila por cuenta + c.costo + mes. La fecha es el día 1: los cortes del
     * informe definible por períodos / meses calendario incluyen ese día.
     * Null = no hay snapshot para esas cuentas en el rango.
     *
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentaIds
     * @return array<string, array{codigo: int, ccosto: int, monto: float, fecha: string, empresa_id: int}>|null
     */
    private function movimientosDesdeSaldoMes(
        array $empresaIds,
        array $cuentaIds,
        string $fechaDesde,
        string $fechaHasta,
        int $monedaId,
        bool $soloMonedaOrigen,
    ): ?array {
        $anioMesDesde = AsientoMovimientoVentanaSupport::anioMesDesdeFecha($fechaDesde);
        $anioMesHasta = AsientoMovimientoVentanaSupport::anioMesDesdeFecha($fechaHasta);
        if ($anioMesDesde <= 0 || $anioMesHasta < $anioMesDesde) {
            return null;
        }

        $query = DB::table('cuentacontable_saldo_mes as s')
            ->join('cuentacontable as c', 'c.id', '=', 's.cuentacontable_id')
            ->leftJoin('centrocosto as cc', 'cc.id', '=', 's.centrocosto_id')
            ->whereIn('s.empresa_id', $empresaIds)
            ->whereIn('s.cuentacontable_id', $cuentaIds)
            ->where('s.anio_mes', '>=', $anioMesDesde)
            ->where('s.anio_mes', '<=', $anioMesHasta)
            ->select([
                's.empresa_id',
                'c.codigo',
                'cc.codigo as ccosto_codigo',
                's.anio_mes',
                's.moneda_id',
                's.monto',
                's.monto_local',
            ]);

        if ($soloMonedaOrigen) {
            $query->where('s.moneda_id', $monedaId);
        }

        $filas = $query->get();
        if ($filas->isEmpty()) {
            $haySnapshot = DB::table('cuentacontable_saldo_mes')
                ->whereIn('empresa_id', $empresaIds)
                ->where('anio_mes', '>=', $anioMesDesde)
                ->where('anio_mes', '<=', $anioMesHasta)
                ->exists();
            if (! $haySnapshot) {
                return null;
            }

            return [];
        }

        $usarLocal = ! $soloMonedaOrigen;
        $out = [];
        foreach ($filas as $row) {
            $importe = $usarLocal ? (float) $row->monto_local : (float) $row->monto;
            if (abs($importe) < 1e-9) {
                continue;
            }
            $empresaId = (int) $row->empresa_id;
            $codigo = (int) $row->codigo;
            $ccosto = (int) ($row->ccosto_codigo ?? 0);
            $fecha = AsientoMovimientoVentanaSupport::primerDiaAnioMes((int) $row->anio_mes);
            $key = $empresaId.'|'.$codigo.'|'.$ccosto.'|'.$fecha;
            if (! isset($out[$key])) {
                $out[$key] = [
                    'codigo' => $codigo,
                    'ccosto' => $ccosto,
                    'monto' => 0.0,
                    'fecha' => $fecha,
                    'empresa_id' => $empresaId,
                ];
            }
            $out[$key]['monto'] += $importe;
        }

        return $out;
    }

    /**
     * El snapshot incluye cierre / inflación / apertura. Se restan solo esos asientos.
     *
     * @param  array<string, array{codigo: int, ccosto: int, monto: float, fecha: string, empresa_id: int}>  $agregados
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentaIds
     */
    private function restarExcluidosDeAgregado(
        array &$agregados,
        array $empresaIds,
        array $cuentaIds,
        string $fechaDesde,
        string $fechaHasta,
        string $ventanaDesde,
        string $ventanaHasta,
        string $modoAsientos,
        int $monedaId,
        int $monedaLocalId,
        bool $soloMonedaOrigen,
    ): void {
        $tipoIds = AsientoMovimientoVentanaSupport::idsTipoPorAbreviaturas(
            MayorPlanoCuentaSupport::abreviaturasCandidatasExclusion($modoAsientos)
        );
        if ($tipoIds === []) {
            return;
        }

        $query = DB::table('asiento as a')
            ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
            ->join('cuentacontable as c', 'c.id', '=', 'am.cuentacontable_id')
            ->leftJoin('centrocosto as cc', 'cc.id', '=', 'am.centrocosto_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->whereIn('a.empresa_id', $empresaIds)
            ->whereIn('a.tipoasiento_id', $tipoIds)
            ->whereIn('am.cuentacontable_id', $cuentaIds)
            ->where('a.fecha', '>=', $fechaDesde)
            ->where('a.fecha', '<=', $fechaHasta)
            ->select([
                'a.empresa_id',
                'c.codigo',
                'cc.codigo as ccosto_codigo',
                'a.fecha',
                'a.observacion as asiento_obs',
                'am.observacion as mov_obs',
                'am.monto',
                'am.moneda_id',
                'am.cotizacion',
                'ta.abreviatura as tipo_abrev',
            ]);

        if ($soloMonedaOrigen) {
            $query->where('am.moneda_id', $monedaId);
        }

        foreach ($query->cursor() as $row) {
            $tipo = (string) ($row->tipo_abrev ?? '');
            $descripcion = trim((string) ($row->mov_obs ?? ''));
            if ($descripcion === '') {
                $descripcion = trim((string) ($row->asiento_obs ?? ''));
            }
            $excluir = ! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento($tipo, $modoAsientos, $descripcion)
                || MayorPlanoCuentaSupport::aperturaOmitidaPorCierreEnVentana(
                    $tipo,
                    MayorPlanoCuentaSupport::ymdDesdeFecha((string) $row->fecha),
                    $modoAsientos,
                    MayorPlanoCuentaSupport::ymdDesdeFecha($ventanaDesde),
                    MayorPlanoCuentaSupport::ymdDesdeFecha($ventanaHasta),
                );
            if (! $excluir) {
                continue;
            }

            $importe = $this->importeEnMonedaReporte(
                (float) $row->monto,
                (int) $row->moneda_id,
                $monedaId,
                $monedaLocalId,
                $soloMonedaOrigen,
                isset($row->cotizacion) ? (float) $row->cotizacion : null,
                (string) $row->fecha,
            );
            if (abs($importe) < 1e-9) {
                continue;
            }

            $empresaId = (int) ($row->empresa_id ?? 0);
            $codigo = (int) $row->codigo;
            $ccosto = (int) ($row->ccosto_codigo ?? 0);
            $fecha = AsientoMovimientoVentanaSupport::primerDiaAnioMes(
                AsientoMovimientoVentanaSupport::anioMesDesdeFecha((string) $row->fecha)
            );
            $key = $empresaId.'|'.$codigo.'|'.$ccosto.'|'.$fecha;
            if (! isset($agregados[$key])) {
                $agregados[$key] = [
                    'codigo' => $codigo,
                    'ccosto' => $ccosto,
                    'monto' => 0.0,
                    'fecha' => $fecha,
                    'empresa_id' => $empresaId,
                ];
            }
            $agregados[$key]['monto'] -= $importe;
        }
    }

    private function importeEnMonedaReporte(
        float $montoFirmado,
        int $monedaMovimientoId,
        int $monedaReporteId,
        int $monedaLocalId,
        bool $soloOrigen,
        ?float $cotizacionMovimiento,
        string $fechaAsiento = '',
    ): float {
        if (abs($montoFirmado) < 1e-12) {
            return 0.0;
        }
        if ($soloOrigen) {
            return $monedaMovimientoId === $monedaReporteId ? $montoFirmado : 0.0;
        }
        if ($monedaMovimientoId === $monedaReporteId) {
            return $montoFirmado;
        }

        $enPesos = CuentacontableSaldoMesSupport::convertirMontoLocal(
            $montoFirmado,
            $monedaMovimientoId,
            $cotizacionMovimiento,
        );
        if ($monedaReporteId === $monedaLocalId) {
            return $enPesos;
        }

        $cotizReporte = $this->cotizacionVentaParaFecha($fechaAsiento, $monedaReporteId);
        if ($cotizReporte < 0.01) {
            // Sin cotización del día el movimiento queda afuera: se cuenta para avisarlo,
            // porque una columna en otra moneda que pierde importes en silencio miente.
            $this->movimientosSinCotizacion++;

            return 0.0;
        }

        return $enPesos * calculaCoeficienteMoneda($monedaReporteId, $monedaLocalId, $cotizReporte);
    }

    private function cotizacionVentaParaFecha(string $fecha, int $monedaId): float
    {
        $fecha = trim($fecha);
        if ($fecha === '' || $monedaId <= 1) {
            return 1.0;
        }
        $fechaKey = strlen($fecha) >= 10 ? substr($fecha, 0, 10) : $fecha;
        $cacheKey = $fechaKey.'|'.$monedaId;
        $cot = $this->cacheCotizacionDia[$cacheKey]
            ??= CotizacionVigenteSupport::venta($fechaKey, $monedaId);

        $valor = (float) $cot['valor'];
        if ($valor > 0 && ! $cot['exacta'] && $cot['fecha'] !== null) {
            // La tabla no tiene cotización propia de ese día (fila en cero o día sin carga):
            // se usó la vigente y se cuenta el movimiento para poder avisarlo en el informe.
            $this->movimientosCotizacionVigente++;
            if ($this->fechaCotizacionVigenteMasVieja === null || $cot['fecha'] < $this->fechaCotizacionVigenteMasVieja) {
                $this->fechaCotizacionVigenteMasVieja = $cot['fecha'];
            }
        }

        return $valor;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function fechasDesdePeriodo(int $periodo): array
    {
        $y = intdiv($periodo, 100);
        $m = $periodo % 100;
        $desde = sprintf('%04d-%02d-01', $y, $m);
        $hasta = date('Y-m-t', strtotime($desde));

        return [$desde, $hasta];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function fechasDesdePeriodos(int $periodoDesde, int $periodoHasta): array
    {
        [$d] = self::fechasDesdePeriodo($periodoDesde);
        [, $h] = self::fechasDesdePeriodo($periodoHasta);

        return [$d, $h];
    }
}
