<?php

declare(strict_types=1);

namespace App\Support\Contable\MayorPlanoCuenta;

use App\ApiAnita;
use App\Models\Contable\Asiento;
use App\Services\Contable\AnitaAsientoImportService;
use App\Support\Contable\AsientoAnitaMetadatosSupport;
use App\Support\Contable\AsientoOrigenProcesoSupport;
use App\Support\Database\SqlDialectSupport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Lee asientos locales ERP y los proyecta como filas estilo ctamov para el mayor plano.
 *
 * Los importados desde subdiario/subhist ([SUBD]/[SUBH] en observacion) ya son
 * asientos normales: el mayor ERP nativo los incluye siempre. El flag
 * incluye_subdiario solo enriquece emisor desde subhist Anita; no filtra filas.
 */
final class MayorPlanoCuentaErpAsientoReader
{
    private const SUBHIST_EMISOR_CAMPOS = 'subh_empresa,subh_fecha,subh_tipo,subh_letra,subh_sucursal,subh_nro,'
        .'subh_emisor,subh_sistema,subh_nro_operacion';

    /** Hasta este historial de los centros filtrados se lee el rango en una sola consulta. */
    private const MAX_MOVIMIENTOS_CC_TRAMO_UNICO = 50000;

    public function __construct(
        private readonly ApiAnita $api = new ApiAnita,
    ) {}

    /**
     * Hay asiento APE en [fechaDesdeRango, fechaHastaExclusiva) → ejercicio anterior tratado como cerrado.
     */
    public function existeAsientoAperturaEnRango(
        int $empresaId,
        int $fechaDesdeRangoYmd,
        int $fechaHastaExclusivaYmd,
    ): bool {
        if ($empresaId <= 0 || $fechaDesdeRangoYmd <= 0 || $fechaHastaExclusivaYmd <= 0) {
            return false;
        }

        $hastaYmd = $this->fechaAnteriorYmd($fechaHastaExclusivaYmd);
        if ($hastaYmd < $fechaDesdeRangoYmd) {
            return false;
        }

        $desdeIso = $this->ymdAIso($fechaDesdeRangoYmd);
        $hastaIso = $this->ymdAIso($hastaYmd);

        return DB::table('asiento as a')
            ->join('tipoasiento as t', 't.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desdeIso, $hastaIso])
            ->whereRaw('UPPER(TRIM(t.abreviatura)) = ?', [MayorPlanoCuentaSupport::TIPO_ASIENTO_APERTURA])
            ->where(function ($q) {
                $q->whereNull('a.estado_aprobacion')
                    ->orWhere('a.estado_aprobacion', Asiento::ESTADO_APROBACION_CONFIRMADO);
            })
            ->exists();
    }

    private function fechaAnteriorYmd(int $ymd): int
    {
        if ($ymd <= 0) {
            return 0;
        }
        $dt = \DateTimeImmutable::createFromFormat('Ymd', (string) $ymd);
        if (! $dt) {
            return $ymd - 1;
        }

        return (int) $dt->modify('-1 day')->format('Ymd');
    }

    /**
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentas
     * @return array{ctamov: list<object>, subdiario: list<object>, errores: list<string>, timings: array<string, float|int>}
     */
    public function cargarPeriodo(
        array $empresaIds,
        int $fechaDesdeYmd,
        int $fechaHastaYmd,
        bool $incluyeSubdiario,
        int $cuentaDesde = 0,
        int $cuentaHasta = 0,
        array $cuentas = [],
        bool $cargarMetadatosComprobante = true,
        string $moduloMovimientos = '',
        ?MayorPlanoCuentaCentrocostoFiltroSupport $centrocostoFiltro = null,
    ): array {
        $t0 = microtime(true);
        $errores = [];
        $ctamov = [];

        if ($fechaDesdeYmd <= 0 || $fechaHastaYmd <= 0 || $fechaHastaYmd < $fechaDesdeYmd || $empresaIds === []) {
            return [
                'ctamov' => [],
                'subdiario' => [],
                'errores' => $errores,
                'timings' => ['erp_asientos_ms' => 0, 'erp_asientos_filas' => 0],
            ];
        }

        $desdeIso = $this->ymdAIso($fechaDesdeYmd);
        $hastaIso = $this->ymdAIso($fechaHastaYmd);
        $cuentasSet = $cuentas !== [] ? array_fill_keys($cuentas, true) : null;
        // El filtro de cuenta va en SQL. Sin esto el cursor recorre asiento_movimiento
        // entero (~2 M de renglones) y descarta la cuenta en PHP: una cuenta de octubre
        // tardaba ~12 s, casi todo en el saldo desde el 01/01.
        $idsCuenta = $this->idsCuentacontableFiltro($empresaIds, $cuentaDesde, $cuentaHasta, $cuentas);
        // Mismo criterio para el centro de costo: sin esto un mayor filtrado solo por
        // centro leía todos los renglones del ejercicio (~20 s).
        $idsCentrocosto = $this->idsCentrocostoFiltro($centrocostoFiltro);
        if ($idsCuenta === [] || $idsCentrocosto === []) {
            return [
                'ctamov' => [],
                'subdiario' => [],
                'errores' => $errores,
                'timings' => [
                    'erp_asientos_ms' => round((microtime(true) - $t0) * 1000, 1),
                    'erp_asientos_filas' => 0,
                    'erp_asientos_movimientos_origen' => 0,
                    'erp_asientos_grupos' => 0,
                    'erp_subhist_emisores_ms' => 0,
                    'erp_subhist_emisores_resueltos' => 0,
                ],
            ];
        }
        // El id y las FK de origen viajan en la misma lectura: evita que los enrichers
        // vuelvan a consultar asiento por numeroasiento y por id.
        $columnasFk = $this->columnasFkDisponibles();
        $columnasAnita = $this->columnasAnitaDisponibles();

        $modulo = MayorPlanoCuentaModuloFiltroSupport::normalizar($moduloMovimientos);

        $linea = 0;
        $movimientosOrigen = 0;
        $gruposAsiento = [];
        $asientoActualId = 0;
        $requiereEmisoresBridge = false;
        // Con filtro de cuentas el motor puede entrar por cuentacontable_id y leer
        // todo el historial de esas cuentas. Si ese historial supera al tramo, se
        // parte del asiento (empresa+fecha).
        $movimientosHistoricosCuentas = $this->contarMovimientosHistoricosCuentas($idsCuenta);
        // Un rango largo sin cuenta ordenaba cientos de miles de renglones de una vez.
        // Por mes el índice empresa+fecha alcanza y el orden se conserva al concatenar.
        $tramos = $this->tramosMensualesIso($desdeIso, $hastaIso);
        if ($idsCentrocosto !== null) {
            $movimientosHistoricosCc = (int) DB::table('asiento_movimiento')
                ->whereIn('centrocosto_id', $idsCentrocosto)
                ->count();
            if ($movimientosHistoricosCuentas !== null) {
                $movimientosHistoricosCuentas = min($movimientosHistoricosCuentas, $movimientosHistoricosCc);
            }
            // Con pocos renglones conviene entrar una vez por el índice de centro de costo.
            if ($movimientosHistoricosCc <= self::MAX_MOVIMIENTOS_CC_TRAMO_UNICO) {
                $tramos = [[$desdeIso, $hastaIso]];
            }
        }
        foreach ($tramos as [$tramoDesde, $tramoHasta]) {
            $query = $this->consultaMovimientosErp(
                $empresaIds,
                $tramoDesde,
                $tramoHasta,
                $idsCuenta,
                $columnasFk,
                $columnasAnita,
                $modulo,
                $movimientosHistoricosCuentas,
            );
            if ($idsCentrocosto !== null) {
                $query->whereIn('am.centrocosto_id', $idsCentrocosto);
            }
            foreach ($query->cursor() as $row) {
                $rowAsientoId = (int) $row->asiento_id;
                if ($asientoActualId > 0 && $rowAsientoId !== $asientoActualId) {
                    $this->volcarGruposAsiento(
                        $gruposAsiento,
                        $ctamov,
                        $linea,
                        $requiereEmisoresBridge,
                        $columnasFk,
                    );
                    $gruposAsiento = [];
                }
                $asientoActualId = $rowAsientoId;

                $cuenta = (int) preg_replace('/\D/', '', (string) $row->cuenta_codigo);
                if ($cuenta <= 0) {
                    continue;
                }
                if ($cuentasSet !== null && ! isset($cuentasSet[$cuenta])) {
                    continue;
                }
                if ($cuentaDesde > 0 && $cuenta < $cuentaDesde) {
                    continue;
                }
                if ($cuentaHasta > 0 && $cuenta > $cuentaHasta) {
                    continue;
                }

                $monto = (float) $row->monto;
                if (abs($monto) < 0.00005) {
                    continue;
                }

                $movimientosOrigen++;
                $obsAsiento = trim((string) ($row->asiento_obs ?? ''));
                $comprobante = AsientoAnitaMetadatosSupport::desdeObservacion($obsAsiento);
                $origenPersistido = trim((string) ($row->anita_origen ?? ''));
                $origen = $origenPersistido !== '' ? $origenPersistido : $comprobante['origen'];
                $esDetalleImportado = AsientoAnitaMetadatosSupport::esDetalle($origen);

                $claveGrupo = $this->claveAgrupacionMovimiento($row, $rowAsientoId, $monto, $esDetalleImportado);
                if (! isset($gruposAsiento[$claveGrupo])) {
                    $gruposAsiento[$claveGrupo] = [
                        'row' => $row,
                        'cuenta' => $cuenta,
                        'monto' => 0.0,
                        'observacion' => '',
                    ];
                }
                $gruposAsiento[$claveGrupo]['monto'] += $monto;
                if ($gruposAsiento[$claveGrupo]['observacion'] === '') {
                    $gruposAsiento[$claveGrupo]['observacion'] = trim((string) ($row->mov_obs ?? ''));
                }
            }
            $this->volcarGruposAsiento(
                $gruposAsiento,
                $ctamov,
                $linea,
                $requiereEmisoresBridge,
                $columnasFk,
            );
            $gruposAsiento = [];
            $asientoActualId = 0;
        }

        $subhistEmisores = 0;
        $cutoffErp = $this->fuenteErpHastaYmd();
        $subhistHasta = $cutoffErp > 0 ? min($fechaHastaYmd, $cutoffErp) : 0;
        if ($cargarMetadatosComprobante && $requiereEmisoresBridge && $incluyeSubdiario
            && $ctamov !== [] && $fechaDesdeYmd <= $subhistHasta) {
            $tSubhist = microtime(true);
            $indiceEmisores = $this->cargarEmisoresSubhistMasivo(
                $empresaIds,
                $fechaDesdeYmd,
                $subhistHasta,
                $cuentaDesde,
                $cuentaHasta,
                $cuentas,
                $errores,
                $modulo,
            );
            foreach ($ctamov as $fila) {
                if (empty($fila->erp_origen_subdiario)) {
                    continue;
                }
                if (trim((string) ($fila->erp_emisor_anita ?? '')) !== '') {
                    continue;
                }
                $clave = $this->claveDocumentoSubhistDesdeCtamov($fila);
                $emisor = trim((string) ($indiceEmisores[$clave]['emisor'] ?? ''));
                if ($emisor !== '') {
                    $fila->erp_emisor_anita = $emisor;
                    // El subsistema define si ese código es proveedor, cliente o cuenta de caja.
                    if (trim((string) ($fila->ctav_sistema ?? '')) === '') {
                        $fila->ctav_sistema = trim((string) ($indiceEmisores[$clave]['sistema'] ?? ''));
                    }
                    $subhistEmisores++;
                }
            }
            $timingSubhist = round((microtime(true) - $tSubhist) * 1000, 1);
        }

        return [
            'ctamov' => $ctamov,
            'subdiario' => [],
            'errores' => $errores,
            'timings' => [
                'erp_asientos_ms' => round((microtime(true) - $t0) * 1000, 1),
                'erp_asientos_filas' => count($ctamov),
                'erp_asientos_movimientos_origen' => $movimientosOrigen,
                'erp_asientos_grupos' => count($ctamov),
                'erp_subhist_emisores_ms' => $timingSubhist ?? 0,
                'erp_subhist_emisores_resueltos' => $subhistEmisores,
            ],
        ];
    }

    /**
     * Dentro de cada asiento, los renglones de la misma cuenta, moneda, centro de
     * costo y cotización se suman en una línea del mayor. Debe y Haber quedan en
     * piernas distintas. Una observación distinta, u otro comprobante u orden de
     * compra en el renglón, no se mezcla: eso es una discriminación del asiento.
     *
     * @param  array<string, array{row: object, cuenta: int, monto: float, observacion: string}>  $grupos
     * @param  list<object>  $ctamov
     * @param  list<string>  $columnasFk
     */
    private function volcarGruposAsiento(
        array $grupos,
        array &$ctamov,
        int &$linea,
        bool &$requiereEmisoresBridge,
        array $columnasFk,
    ): void {
        foreach ($grupos as $grupo) {
            $monto = (float) $grupo['monto'];
            if (abs($monto) < 0.00005) {
                continue;
            }

            $row = $grupo['row'];
            $obsAsiento = trim((string) ($row->asiento_obs ?? ''));
            $comprobante = AsientoAnitaMetadatosSupport::desdeObservacion($obsAsiento);
            $origenPersistido = trim((string) ($row->anita_origen ?? ''));
            $origen = $origenPersistido !== '' ? $origenPersistido : $comprobante['origen'];
            $esSub = AsientoAnitaMetadatosSupport::esDetalle($origen);
            $emisorPersistido = trim((string) ($row->anita_emisor ?? ''));
            if ($origenPersistido === '' && $esSub && $emisorPersistido === '') {
                $requiereEmisoresBridge = true;
            }
            $linea++;
            $nroMov = (int) ($row->mov_anita_nro ?? 0);
            $usaDocumentoLinea = $nroMov > 0;
            // La observación de una cobranza nativa trae el cliente («NORMA - Cobranza
            // Nro. 77722»). Ese texto no es el tipo: Tip tiene que decir COB/FAC/….
            $visible = AsientoAnitaMetadatosSupport::comprobanteVisible($obsAsiento);
            $tipoPersistido = $usaDocumentoLinea
                ? trim((string) ($row->mov_anita_tipo ?? ''))
                : trim((string) ($row->anita_tipo ?? ''));
            if ($tipoPersistido !== '') {
                $tipo = $tipoPersistido;
                $letra = $usaDocumentoLinea
                    ? (string) ($row->mov_anita_letra ?? ' ')
                    : (($row->anita_letra ?? null) !== null
                        ? (string) $row->anita_letra
                        : $comprobante['letra']);
                $sucursal = $usaDocumentoLinea
                    ? (int) ($row->mov_anita_sucursal ?? 0)
                    : (($row->anita_sucursal ?? null) !== null
                        ? (int) $row->anita_sucursal
                        : $comprobante['sucursal']);
                $nro = $usaDocumentoLinea
                    ? $nroMov
                    : (($row->anita_nro ?? null) !== null
                        ? (int) $row->anita_nro
                        : $comprobante['nro']);
            } else {
                $tipo = $visible['tipo'];
                $letra = $visible['letra'];
                $sucursal = $visible['sucursal'];
                $nro = $visible['nro'];
            }
            $sistemaPersistido = trim((string) ($row->anita_sistema ?? ''));
            $fks = $this->fksDeFila($row, $columnasFk);
            $sistema = $sistemaPersistido !== '' ? $sistemaPersistido : (string) ($visible['sistema'] ?? '');
            // Facturas ERP nativas (PV ARCA, etc.): tip FAC sin anita_sistema → ventas.
            if ($sistema === ''
                && (
                    (int) ($fks['venta_id'] ?? 0) > 0
                    || strtoupper(trim((string) ($row->tipo_asiento ?? ''))) === MayorPlanoCuentaVentasFiltroSupport::TIPO_ASIENTO_VENTA
                )
            ) {
                $sistema = MayorPlanoCuentaVentasFiltroSupport::SISTEMA_VENTAS;
            }

            $filaCtamov = (object) [
                'ctav_empresa' => (int) $row->empresa_id,
                'ctav_nro_asiento' => (int) $row->numeroasiento,
                'ctav_nro_linea' => $linea,
                'ctav_d_h' => $monto >= 0 ? 'D' : 'H',
                'ctav_cuenta' => (int) $grupo['cuenta'],
                'ctav_fecha' => (int) str_replace('-', '', substr((string) $row->fecha, 0, 10)),
                'ctav_tipo' => $tipo,
                'ctav_letra' => $letra,
                'ctav_sucursal' => $sucursal,
                'ctav_nro' => $nro,
                'ctav_importe' => abs($monto),
                'ctav_desc_mov' => $grupo['observacion'] !== '' ? $grupo['observacion'] : $obsAsiento,
                'ctav_cod_mon' => (string) ($row->moneda_codigo ?? '1'),
                'ctav_cotizacion' => (float) ($row->cotizacion ?? 1),
                'ctav_tipo_asiento' => strtoupper(trim((string) ($row->tipo_asiento ?? ''))),
                'ctav_balancea' => 'S',
                'ctav_o_compra' => (int) ($row->mov_nro_ordencompra ?? 0),
                'ctav_ccosto' => (int) ($row->ccosto_codigo ?? 0),
                'ctav_sistema' => $sistema,
                'ctav_asi_mon_ref' => AnitaAsientoImportService::ASI_MON_REF_ORIGEN_ERP,
                'erp_origen_subdiario' => $esSub,
                'erp_asiento_obs' => $obsAsiento,
                'erp_asiento_id' => (int) $row->asiento_id,
                'erp_asiento_fks' => $fks,
                'erp_mov_comprobante_proveedor_id' => (int) ($row->mov_comprobante_proveedor_id ?? 0),
                'erp_cheque_id' => (int) ($row->mov_cheque_id ?? 0),
                'erp_numerocheque' => trim((string) ($row->mov_numerocheque ?? '')),
            ];
            if ($emisorPersistido !== '') {
                $filaCtamov->erp_emisor_anita = $emisorPersistido;
            }
            $ctamov[] = $filaCtamov;
        }
    }

    /**
     * Clave de suma dentro del asiento. En asientos nativos la cotización entra
     * en la clave para que Mon. Ref. siga saliendo con la tasa de esas líneas.
     * El detalle importado conserva la clave anterior (sin cotización ni texto).
     */
    private function claveAgrupacionMovimiento(object $row, int $asientoId, float $monto, bool $esDetalleImportado): string
    {
        $partes = [
            $asientoId,
            (int) $row->cuentacontable_id,
            (int) ($row->moneda_id ?? 0),
            (int) ($row->centrocosto_id ?? 0),
            $monto >= 0 ? 'D' : 'H',
        ];
        if (! $esDetalleImportado) {
            $partes[] = number_format(round((float) ($row->cotizacion ?? 0), 6), 6, '.', '');
        }
        $partes[] = strtoupper(trim((string) ($row->mov_anita_tipo ?? '')));
        $partes[] = trim((string) ($row->mov_anita_letra ?? ''));
        $partes[] = (int) ($row->mov_anita_sucursal ?? 0);
        $partes[] = (int) ($row->mov_anita_nro ?? 0);
        $partes[] = (int) ($row->mov_nro_ordencompra ?? 0);
        if (! $esDetalleImportado) {
            $observacion = preg_replace('/\s+/', ' ', trim((string) ($row->mov_obs ?? ''))) ?? '';
            $partes[] = (int) ($row->mov_comprobante_proveedor_id ?? 0);
            $partes[] = (int) ($row->mov_cheque_id ?? 0);
            $partes[] = $observacion;
        }

        return implode('|', $partes);
    }

    /**
     * Una sola lectura de subhist para todo el rango y todas las empresas.
     * No consulta por asiento ni por comprobante.
     *
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentas
     * @param  list<string>  $errores
     * @return array<string, array{emisor: string, sistema: string}>
     */
    private function cargarEmisoresSubhistMasivo(
        array $empresaIds,
        int $fechaDesde,
        int $fechaHasta,
        int $cuentaDesde,
        int $cuentaHasta,
        array $cuentas,
        array &$errores,
        string $moduloMovimientos = '',
    ): array {
        $empresaIds = array_values(array_unique(array_filter(array_map('intval', $empresaIds), fn (int $id) => $id > 0)));
        if ($empresaIds === []) {
            return [];
        }

        $where = ' WHERE subh_empresa IN ('.implode(',', $empresaIds).')'
            .' AND subh_fecha BETWEEN '.$fechaDesde.' AND '.$fechaHasta;
        $modulo = MayorPlanoCuentaModuloFiltroSupport::normalizar($moduloMovimientos);
        if ($modulo !== '') {
            $where .= MayorPlanoCuentaModuloFiltroSupport::condicionSqlAnita('subh_sistema', 'subh_tipo', $modulo);
        }
        $filtroCuenta = $this->condicionCuentasSubhist($cuentaDesde, $cuentaHasta, $cuentas);
        if ($filtroCuenta !== '') {
            $where .= ' AND ('.$filtroCuenta.')';
        }

        $t0 = microtime(true);
        $raw = $this->api->apiCall([
            'acc' => 'list',
            'sistema' => 'contab',
            'tabla' => 'subhist',
            'campos' => self::SUBHIST_EMISOR_CAMPOS,
            'whereArmado' => $where,
        ]);
        $error = ApiAnita::extraerMensajeError($raw);
        if ($error !== null) {
            $errores[] = 'subhist-emisores-erp: '.$error;

            return [];
        }

        $filas = ApiAnita::decodificarListaFilas($raw);
        $indice = [];
        foreach ($filas as $fila) {
            $emisor = trim((string) ($fila->subh_emisor ?? ''));
            if ($emisor === '') {
                continue;
            }
            $indice[$this->claveDocumentoSubhist(
                (int) ($fila->subh_empresa ?? 0),
                (int) ($fila->subh_fecha ?? 0),
                (int) ($fila->subh_nro_operacion ?? 0),
                (string) ($fila->subh_tipo ?? ''),
                (string) ($fila->subh_letra ?? ' '),
                (int) ($fila->subh_sucursal ?? 0),
                (int) ($fila->subh_nro ?? 0),
            )] = [
                'emisor' => $emisor,
                'sistema' => trim((string) ($fila->subh_sistema ?? '')),
            ];
        }

        Log::info('mayor_plano_cuenta.bridge_subhist_erp', [
            'empresas' => $empresaIds,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'filas' => count($filas),
            'emisores' => count($indice),
            'ms' => round((microtime(true) - $t0) * 1000, 1),
        ]);

        return $indice;
    }

    private function fuenteErpHastaYmd(): int
    {
        $raw = trim((string) config('contable.mayor_plano_cuenta.fuente_erp_hasta', ''));
        if (preg_match('/^\d{8}$/', $raw) === 1) {
            return (int) $raw;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return (int) str_replace('-', '', $raw);
        }

        return 0;
    }

    /**
     * IDs de cuenta del filtro. null = sin filtro (todas las cuentas).
     *
     * @param  list<int>  $empresaIds
     * @param  list<int>  $cuentas
     * @return list<int>|null
     */
    private function idsCuentacontableFiltro(
        array $empresaIds,
        int $cuentaDesde,
        int $cuentaHasta,
        array $cuentas,
    ): ?array {
        $cuentas = array_values(array_unique(array_filter(
            array_map('intval', $cuentas),
            fn (int $cuenta) => $cuenta > 0,
        )));
        if ($cuentas === [] && $cuentaDesde <= 0 && $cuentaHasta <= 0) {
            return null;
        }

        $query = DB::table('cuentacontable')->whereIn('empresa_id', $empresaIds);
        if ($cuentas !== []) {
            $query->whereIn('codigo', array_map('strval', $cuentas));
        }
        $codigoEntero = SqlDialectSupport::castEntero('codigo');
        if ($cuentaDesde > 0) {
            $query->whereRaw($codigoEntero.' >= ?', [$cuentaDesde]);
        }
        if ($cuentaHasta > 0) {
            $query->whereRaw($codigoEntero.' <= ?', [$cuentaHasta]);
        }

        return array_map('intval', $query->pluck('id')->all());
    }

    /**
     * @param  list<int>  $cuentas
     */
    private function condicionCuentasSubhist(int $desde, int $hasta, array $cuentas): string
    {
        $cuentas = array_values(array_unique(array_filter(array_map('intval', $cuentas), fn (int $c) => $c > 0)));
        $porColumna = function (string $columna) use ($desde, $hasta, $cuentas): string {
            $partes = [];
            if ($cuentas !== []) {
                $partes[] = $columna.' IN ('.implode(',', $cuentas).')';
            }
            if ($desde > 0 && $hasta > 0) {
                $partes[] = $columna.' BETWEEN '.$desde.' AND '.$hasta;
            } elseif ($desde > 0) {
                $partes[] = $columna.'>='.$desde;
            } elseif ($hasta > 0) {
                $partes[] = $columna.'<='.$hasta;
            }

            return $partes === [] ? '' : '('.implode(' OR ', $partes).')';
        };

        $cuenta = $porColumna('subh_cuenta');

        return $cuenta === '' ? '' : $cuenta.' OR '.$porColumna('subh_contrapartida');
    }

    private function claveDocumentoSubhistDesdeCtamov(object $fila): string
    {
        return $this->claveDocumentoSubhist(
            (int) ($fila->ctav_empresa ?? 0),
            (int) ($fila->ctav_fecha ?? 0),
            (int) ($fila->ctav_nro_asiento ?? 0),
            (string) ($fila->ctav_tipo ?? ''),
            (string) ($fila->ctav_letra ?? ' '),
            (int) ($fila->ctav_sucursal ?? 0),
            (int) ($fila->ctav_nro ?? 0),
        );
    }

    private function claveDocumentoSubhist(
        int $empresa,
        int $fecha,
        int $nroOperacion,
        string $tipo,
        string $letra,
        int $sucursal,
        int $nro,
    ): string {
        return implode('|', [
            $empresa,
            $fecha,
            $nroOperacion,
            strtoupper(trim($tipo)),
            strtoupper(trim($letra)),
            $sucursal,
            $nro,
        ]);
    }

    /**
     * @return list<string>
     */
    private function columnasFkDisponibles(): array
    {
        $columnas = [];
        foreach (AsientoOrigenProcesoSupport::columnasFk() as $fk) {
            if (Schema::hasColumn('asiento', $fk)) {
                $columnas[] = $fk;
            }
        }

        return $columnas;
    }

    /**
     * @return list<string>
     */
    private function columnasAnitaDisponibles(): array
    {
        $columnas = [];
        foreach ([
            'anita_origen',
            'anita_sistema',
            'anita_tipo',
            'anita_letra',
            'anita_sucursal',
            'anita_nro',
            'anita_emisor',
        ] as $columna) {
            if (Schema::hasColumn('asiento', $columna)) {
                $columnas[] = $columna;
            }
        }

        return $columnas;
    }

    /**
     * Factura y OC guardadas en el renglón. Alias para no pisar los de la cabecera.
     *
     * @return list<string>
     */
    private function columnasDocumentoMovimiento(): array
    {
        $columnas = [];
        foreach ([
            'anita_tipo' => 'mov_anita_tipo',
            'anita_letra' => 'mov_anita_letra',
            'anita_sucursal' => 'mov_anita_sucursal',
            'anita_nro' => 'mov_anita_nro',
            'nro_ordencompra' => 'mov_nro_ordencompra',
        ] as $columna => $alias) {
            if (Schema::hasColumn('asiento_movimiento', $columna)) {
                $columnas[] = 'am.'.$columna.' as '.$alias;
            }
        }

        return $columnas;
    }

    /**
     * Cheque discriminado en la pata banco (FK + número para conciliación).
     *
     * @return list<string>
     */
    private function columnasChequeMovimiento(): array
    {
        if (! Schema::hasColumn('asiento_movimiento', 'cheque_id')) {
            return [];
        }

        $cols = ['am.cheque_id as mov_cheque_id'];
        if (Schema::hasTable('cheque') && Schema::hasColumn('cheque', 'numerocheque')) {
            $cols[] = 'chq.numerocheque as mov_numerocheque';
        }

        return $cols;
    }

    /**
     * Solo las FK con valor: el resultado se guarda en cache de archivo y la mayoría
     * de los asientos no tiene documento de origen.
     *
     * @param  list<string>  $columnasFk
     * @return array<string, int>
     */
    private function fksDeFila(object $row, array $columnasFk): array
    {
        $fks = [];
        foreach ($columnasFk as $fk) {
            $id = (int) ($row->{$fk} ?? 0);
            if ($id > 0) {
                $fks[$fk] = $id;
            }
        }

        return $fks;
    }

    private function ymdAIso(int $ymd): string
    {
        $s = str_pad((string) $ymd, 8, '0', STR_PAD_LEFT);

        return substr($s, 0, 4).'-'.substr($s, 4, 2).'-'.substr($s, 6, 2);
    }

    /**
     * Sin filtro de cuenta arranca por asiento (empresa + fecha) y usa
     * asiento_empresa_fecha_idx. Con cuentas de mucho historial el optimizador
     * entra por el índice de cuenta: se fuerza el mismo orden que MovCcosto.
     *
     * @param  list<int>  $empresaIds
     * @param  list<int>|null  $idsCuenta
     * @param  list<string>  $columnasFk
     * @param  list<string>  $columnasAnita
     */
    private function consultaMovimientosErp(
        array $empresaIds,
        string $desdeIso,
        string $hastaIso,
        ?array $idsCuenta,
        array $columnasFk,
        array $columnasAnita,
        string $modulo,
        ?int $movimientosHistoricosCuentas = null,
    ): Builder {
        $partirDesdeAsiento = $this->convienePartirDesdeAsiento(
            $idsCuenta,
            $movimientosHistoricosCuentas,
            $empresaIds,
            $desdeIso,
            $hastaIso,
        );
        $query = $this->iniciarQueryAsientoMovimiento(
            $empresaIds,
            $desdeIso,
            $hastaIso,
            $partirDesdeAsiento,
        )
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as t', 't.id', '=', 'a.tipoasiento_id')
            ->leftJoin('centrocosto as cco', 'cco.id', '=', 'am.centrocosto_id')
            ->leftJoin('moneda as m', 'm.id', '=', 'am.moneda_id');
        if (Schema::hasColumn('asiento_movimiento', 'cheque_id') && Schema::hasTable('cheque')) {
            $query->leftJoin('cheque as chq', 'chq.id', '=', 'am.cheque_id');
        }
        $query->whereIn('a.empresa_id', $empresaIds)
            ->whereBetween('a.fecha', [$desdeIso, $hastaIso])
            ->when($idsCuenta !== null, fn ($q) => $q->whereIn('am.cuentacontable_id', $idsCuenta))
            ->orderBy('a.fecha')
            ->orderBy('a.numeroasiento')
            ->orderBy('a.id')
            ->orderBy('am.id')
            ->select(array_merge([
                'a.id as asiento_id',
                'a.empresa_id',
                'a.numeroasiento',
                'a.fecha',
                'a.observacion as asiento_obs',
                't.abreviatura as tipo_asiento',
                'am.id as mov_id',
                'am.cuentacontable_id',
                'am.centrocosto_id',
                'am.moneda_id',
                'am.monto',
                'am.cotizacion',
                'am.observacion as mov_obs',
                'am.comprobante_proveedor_id as mov_comprobante_proveedor_id',
                'cc.codigo as cuenta_codigo',
                'cco.codigo as ccosto_codigo',
                'm.codigo as moneda_codigo',
            ], $this->columnasChequeMovimiento(),
                array_map(fn (string $columna) => 'a.'.$columna, array_merge($columnasFk, $columnasAnita)),
                $this->columnasDocumentoMovimiento()));

        if ($modulo !== '') {
            MayorPlanoCuentaModuloFiltroSupport::aplicarFiltroErpQuery($query, $modulo, $columnasAnita);
        }

        return $query;
    }

    /**
     * Ids de centro de costo que pasan el filtro, o null si no conviene filtrar en SQL.
     * Si se incluyen los renglones sin centro (NULL, 0 o código no numérico) decide PHP.
     *
     * @return list<int>|null
     */
    private function idsCentrocostoFiltro(?MayorPlanoCuentaCentrocostoFiltroSupport $filtro): ?array
    {
        if ($filtro === null || ! $filtro->tieneFiltro() || $filtro->incluirSinCc()) {
            return null;
        }

        $ids = [];
        foreach (DB::table('centrocosto')->get(['id', 'codigo']) as $centro) {
            // Mismo valor que ctav_ccosto en volcarGruposAsiento().
            if ($filtro->pasaFiltro((string) (int) ($centro->codigo ?? 0))) {
                $ids[] = (int) $centro->id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<int>|null  $idsCuenta
     */
    private function contarMovimientosHistoricosCuentas(?array $idsCuenta): ?int
    {
        if ($idsCuenta === null || $idsCuenta === []) {
            return null;
        }

        return (int) DB::table('asiento_movimiento')
            ->whereIn('cuentacontable_id', $idsCuenta)
            ->count();
    }

    /**
     * Cuenta con poco historial: conviene el índice de cuenta.
     * Cuentas con más renglones históricos que asientos del tramo: partir del asiento.
     *
     * @param  list<int>|null  $idsCuenta
     * @param  list<int>  $empresaIds
     */
    private function convienePartirDesdeAsiento(
        ?array $idsCuenta,
        ?int $movimientosHistoricosCuentas,
        array $empresaIds,
        string $desdeIso,
        string $hastaIso,
    ): bool {
        if ($idsCuenta === null || $movimientosHistoricosCuentas === null) {
            return false;
        }
        if ($movimientosHistoricosCuentas <= 1000) {
            return false;
        }

        $asientosTramo = (int) DB::table('asiento')
            ->whereIn('empresa_id', $empresaIds)
            ->whereBetween('fecha', [$desdeIso, $hastaIso])
            ->count();

        return $movimientosHistoricosCuentas > max(1000, $asientosTramo * 4);
    }

    /**
     * @param  list<int>  $empresaIds
     */
    private function iniciarQueryAsientoMovimiento(
        array $empresaIds,
        string $desdeIso,
        string $hastaIso,
        bool $partirDesdeAsiento,
    ): Builder {
        $driver = SqlDialectSupport::driver();

        if ($partirDesdeAsiento && ($driver === 'mysql' || $driver === 'mariadb')) {
            return DB::table(DB::raw(
                '`asiento` as `a` STRAIGHT_JOIN `asiento_movimiento` as `am` ON `am`.`asiento_id` = `a`.`id`'
            ));
        }

        if ($partirDesdeAsiento && SqlDialectSupport::esPostgres()) {
            $sub = DB::table('asiento')
                ->whereIn('empresa_id', $empresaIds)
                ->whereBetween('fecha', [$desdeIso, $hastaIso])
                ->offset(0);

            return DB::query()
                ->fromSub($sub, 'a')
                ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id');
        }

        return DB::table('asiento as a')
            ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id');
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function tramosMensualesIso(string $desdeIso, string $hastaIso): array
    {
        $desde = \DateTimeImmutable::createFromFormat('!Y-m-d', $desdeIso);
        $hasta = \DateTimeImmutable::createFromFormat('!Y-m-d', $hastaIso);
        if (! $desde || ! $hasta || $hasta < $desde) {
            return [[$desdeIso, $hastaIso]];
        }

        $tramos = [];
        $cursor = $desde;
        while ($cursor <= $hasta) {
            $finMes = $cursor->modify('last day of this month');
            if ($finMes > $hasta) {
                $finMes = $hasta;
            }
            $tramos[] = [$cursor->format('Y-m-d'), $finMes->format('Y-m-d')];
            $cursor = $finMes->modify('+1 day');
        }

        return $tramos;
    }
}
