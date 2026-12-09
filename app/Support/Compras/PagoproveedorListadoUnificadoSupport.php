<?php

namespace App\Support\Compras;

use App\Models\Compras\Pagoproveedor;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Caja\IngresoEgresoSolicitudpagoSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoQbeSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator as PaginatorImpl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Index de órdenes de pago: `pagoproveedor` + OPP de Ingresos/Egresos (solo tipo OPP).
 */
final class PagoproveedorListadoUnificadoSupport
{
    private const PER_PAGE = 10;

    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, PagoproveedorListadoFila>|Collection<int, PagoproveedorListadoFila>
     */
    public function listar(array $filtros, bool $paginar = true): LengthAwarePaginator|Collection
    {
        // Sin cuentas_caja en el UNION: la subconsulta correlacionada por fila
        // hace timeout del index con ~24k OP + 100k movimientos de caja.
        $union = $this->queryUnion($filtros);

        $query = DB::query()->fromSub($union, 'listado_op');
        $this->aplicarOrden($query, $filtros);

        $perPage = (int) ($filtros['_per_page'] ?? self::PER_PAGE);
        if ($perPage < 1 || $perPage > ListadoDisenadorPreviewSupport::LIMITE_MUESTRA) {
            $perPage = self::PER_PAGE;
        }

        if ($paginar) {
            $page = PaginatorImpl::resolveCurrentPage();
            $total = (clone $query)->count();
            $this->aplicarColumnasCalculadas($query, $filtros);
            $filasRaw = (clone $query)
                ->forPage($page, $perPage)
                ->get();

            $filas = $filasRaw
                ->map(fn ($row) => PagoproveedorListadoFila::desdeUnionRow($row))
                ->values();

            return new PaginatorImpl(
                $this->hidratarAnitaSync($this->hidratarMailEnviado($this->hidratarCuentasCaja($filas))),
                $total,
                $perPage,
                $page,
                ['path' => PaginatorImpl::resolveCurrentPath()]
            );
        }

        $limiteMail = (int) ($filtros['_mail_limite'] ?? 0);
        if ($limiteMail > 0) {
            $query->limit($limiteMail);
        }
        $this->aplicarColumnasCalculadas($query, $filtros);
        $filas = $query->get()
            ->map(fn ($row) => PagoproveedorListadoFila::desdeUnionRow($row))
            ->values();

        return $this->hidratarAnitaSync($this->hidratarMailEnviado($this->hidratarCuentasCaja($filas)));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, string>  $etiquetas
     * @return array<string, mixed>
     */
    public function cortes(array $filtros, array $etiquetas = []): array
    {
        $agrupar = $filtros['agrupar'] ?? [];
        if ($agrupar === []) {
            return ['activo' => false];
        }

        $outer = DB::query()->fromSub($this->queryUnion($filtros), 'listado_op');
        $eloquent = Pagoproveedor::query()->withoutGlobalScopes();
        $eloquent->setQuery($outer);

        return ListadoCortesSupport::calcular(
            $eloquent,
            $agrupar,
            PagoproveedorListadoFiltros::camposOrdenables(),
            'listado_op.fila_clave',
            static fn (object $row, string $key): string => PagoproveedorListadoColumnas::valorCelda($row, $key),
            null,
            $etiquetas,
            [[
                'key' => 'monto',
                'column' => 'listado_op.monto',
                'label' => 'Monto',
            ]]
        );
    }

    /**
     * @param  QueryBuilder  $query
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarColumnasCalculadas(QueryBuilder $query, array $filtros): void
    {
        $defs = PagoproveedorListadoAnalisisSupport::sqlCalculadas($filtros);
        if ($defs === []) {
            return;
        }
        $query->select('listado_op.*');
        foreach ($defs as $def) {
            $query->selectRaw('('.$def['sql'].') as '.$def['alias'], $def['bindings']);
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryUnion(array $filtros): QueryBuilder
    {
        $pp = $this->queryPagoproveedor($filtros);
        $ie = $this->queryIeOpp($filtros);

        return $pp->unionAll($ie);
    }

    /**
     * @param  QueryBuilder  $query
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarOrden(QueryBuilder $query, array $filtros): void
    {
        $campos = PagoproveedorListadoFiltros::camposOrdenables();
        $sort = ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $campos);
        if ($sort === []) {
            $query->orderByDesc('fecha')
                ->orderByRaw("CAST(NULLIF(TRIM(numerotransaccion), '') AS UNSIGNED) DESC")
                ->orderByDesc('pk_id');

            return;
        }

        foreach ($sort as $criterio) {
            $dir = ($criterio['dir'] ?? '') === ListadoOrdenamientoSupport::DIR_DESC ? 'desc' : 'asc';
            if (($criterio['campo'] ?? '') === 'op') {
                $query->orderBy('tipocomprobante', $dir)
                    ->orderByRaw("CAST(NULLIF(TRIM(numerotransaccion), '') AS UNSIGNED) {$dir}");

                continue;
            }
            $column = (string) ($campos[$criterio['campo']]['column'] ?? '');
            if ($column !== '' && ListadoOrdenamientoSupport::esColumnaSqlSegura($column)) {
                $query->orderBy($column, $dir);
            }
        }

        $query->orderByDesc('pk_id');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryPagoproveedor(array $filtros): QueryBuilder
    {
        $query = DB::table('pagoproveedor as pp')
            ->leftJoin('empresa', 'empresa.id', '=', 'pp.empresa_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'pp.proveedor_id')
            ->leftJoin('moneda', 'moneda.id', '=', 'pp.moneda_id')
            ->select([
                DB::raw("'".PagoproveedorListadoFila::ORIGEN_PAGOPROVEEDOR."' as origen"),
                DB::raw("CONCAT('pp-', pp.id) as fila_clave"),
                'pp.id as pk_id',
                'pp.fecha',
                'pp.created_at as hora_emision',
                'pp.tipocomprobante',
                'pp.letra',
                'pp.sucursal',
                'pp.numerotransaccion',
                'pp.empresa_id',
                'empresa.nombre as nombreempresa',
                'pp.proveedor_id',
                DB::raw("CASE WHEN pp.tipocomprobante = 'OPV' AND proveedor.codigo IN ('0', '000000') THEN COALESCE(NULLIF(TRIM(pp.detalle), ''), proveedor.nombre) ELSE proveedor.nombre END as nombreproveedor"),
                'pp.monto',
                'pp.moneda_id',
                'moneda.abreviatura as moneda_abrev',
                'pp.estado',
                'pp.detalle',
                DB::raw('NULL as solicitudpago_id'),
                DB::raw("'' as cuentas_caja"),
                DB::raw("CASE WHEN pp.estado IN ('CONFIRMADA', 'PAGADA', 'CONCILIADA') AND COALESCE(pp.pagoproveedor_origen_id, 0) = 0 AND COALESCE(pp.pagoproveedor_revertido_por_id, 0) = 0 THEN 1 ELSE 0 END as revertible"),
            ]);

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'pp.empresa_id');
        OrdencompraSectorVisibilidadSupport::aplicarFiltroListadoPagoViaOc($query, 'pp.id');
        $this->aplicarFiltrosComunes($query, $filtros, [
            'id' => 'pp.id',
            'numero' => 'pp.numerotransaccion',
            'proveedor' => 'proveedor.nombre',
            'empresa' => 'empresa.nombre',
            'estado' => 'pp.estado',
            'fecha' => 'pp.fecha',
            'detalle' => 'pp.detalle',
            'empresa_id' => 'pp.empresa_id',
        ]);
        $this->aplicarFiltroMail($query, $filtros, 'pp.id');
        PagoproveedorListadoFiltros::aplicarQbe($query, (array) ($filtros['qbe'] ?? []), [
            'id' => 'pp.id',
            'op' => 'pp.numerotransaccion',
            'fecha' => 'pp.fecha',
            'empresa' => 'empresa.nombre',
            'proveedor' => 'proveedor.nombre',
            'detalle' => 'pp.detalle',
            'monto' => 'pp.monto',
            'estado' => 'pp.estado',
            'moneda' => 'moneda.abreviatura',
            'tipocomprobante' => 'pp.tipocomprobante',
        ], PagoproveedorListadoFila::ORIGEN_PAGOPROVEEDOR);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryIeOpp(array $filtros): QueryBuilder
    {
        $tipoOppId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorConfig();
        $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
        $tipoIds = array_values(array_unique(array_filter([
            $tipoOppId > 0 ? $tipoOppId : null,
            $tipoOpaId > 0 ? $tipoOpaId : null,
        ])));

        $montoSub = DB::table('caja_movimiento_cuentacaja as cmc')
            ->select('cmc.caja_movimiento_id')
            ->selectRaw(
                'COALESCE(SUM(ABS(cmc.monto * CASE WHEN COALESCE(cmc.moneda_id, 1) > 1 THEN COALESCE(cmc.cotizacion, 1) ELSE 1 END)), 0) as monto_mn'
            )
            ->groupBy('cmc.caja_movimiento_id');

        $monedaLocalAbrev = addcslashes(
            (string) (DB::table('moneda')->where('id', 1)->value('abreviatura') ?: 'PES'),
            "\\'"
        );

        $query = DB::table('caja_movimiento as cm')
            ->leftJoin('empresa', 'empresa.id', '=', 'cm.empresa_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'cm.proveedor_id')
            ->leftJoin('tipotransaccion_caja as ttc', 'ttc.id', '=', 'cm.tipotransaccion_caja_id')
            ->leftJoinSub($montoSub, 'monto_agg', function ($join) {
                $join->on('monto_agg.caja_movimiento_id', '=', 'cm.id');
            })
            ->whereNull('cm.pagoproveedor_id')
            ->select([
                DB::raw("'".PagoproveedorListadoFila::ORIGEN_IE_OPP."' as origen"),
                DB::raw("CONCAT('ie-', cm.id) as fila_clave"),
                'cm.id as pk_id',
                'cm.fecha',
                'cm.created_at as hora_emision',
                DB::raw("COALESCE(NULLIF(TRIM(ttc.abreviatura), ''), 'OPP') as tipocomprobante"),
                DB::raw("'' as letra"),
                DB::raw('COALESCE(empresa.codigo, cm.empresa_id, 0) as sucursal'),
                'cm.numerotransaccion',
                'cm.empresa_id',
                'empresa.nombre as nombreempresa',
                'cm.proveedor_id',
                'proveedor.nombre as nombreproveedor',
                DB::raw('COALESCE(monto_agg.monto_mn, 0) as monto'),
                DB::raw('1 as moneda_id'),
                DB::raw("'{$monedaLocalAbrev}' as moneda_abrev"),
                DB::raw("CASE WHEN cm.caja_movimiento_revertido_por_id IS NOT NULL THEN 'REVERTIDA' ELSE 'CONFIRMADA' END as estado"),
                'cm.detalle',
                'cm.solicitudpago_id',
                DB::raw("'' as cuentas_caja"),
                DB::raw('CASE WHEN COALESCE(cm.caja_movimiento_origen_id, 0) = 0 AND COALESCE(cm.caja_movimiento_revertido_por_id, 0) = 0 THEN 1 ELSE 0 END as revertible'),
            ]);

        if ($tipoIds !== []) {
            $query->whereIn('cm.tipotransaccion_caja_id', $tipoIds);
        } else {
            $query->whereIn(DB::raw('UPPER(TRIM(ttc.abreviatura))'), ['OPP', 'OPA'])
                ->whereNull('ttc.deleted_at');
        }

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'cm.empresa_id');
        // I/E sin vínculo a pagoproveedor/OC: fuera del alcance por CC de la OC.
        if (OrdencompraSectorVisibilidadSupport::debeRestringirDocumentosPorAlcanceOc()) {
            $query->whereRaw('0 = 1');
        }
        $this->aplicarFiltrosComunes($query, $filtros, [
            'id' => 'cm.id',
            'numero' => 'cm.numerotransaccion',
            'proveedor' => 'proveedor.nombre',
            'empresa' => 'empresa.nombre',
            'estado' => "CASE WHEN cm.caja_movimiento_revertido_por_id IS NOT NULL THEN 'REVERTIDA' ELSE 'CONFIRMADA' END",
            'fecha' => 'cm.fecha',
            'detalle' => 'cm.detalle',
            'empresa_id' => 'cm.empresa_id',
        ], true);
        if (PagoproveedorListadoFiltros::normalizarMail((string) ($filtros['mail'] ?? '')) !== '') {
            $query->whereRaw('0 = 1');
        }
        PagoproveedorListadoFiltros::aplicarQbe($query, (array) ($filtros['qbe'] ?? []), [
            'id' => 'cm.id',
            'op' => 'cm.numerotransaccion',
            'fecha' => 'cm.fecha',
            'empresa' => 'empresa.nombre',
            'proveedor' => 'proveedor.nombre',
            'detalle' => 'cm.detalle',
            'monto' => 'COALESCE(monto_agg.monto_mn, 0)',
            'estado' => "CASE WHEN cm.caja_movimiento_revertido_por_id IS NOT NULL THEN 'REVERTIDA' ELSE 'CONFIRMADA' END",
            'moneda' => "'".$monedaLocalAbrev."'",
            'tipocomprobante' => "COALESCE(NULLIF(TRIM(ttc.abreviatura), ''), 'OPP')",
        ], PagoproveedorListadoFila::ORIGEN_IE_OPP);

        return $query;
    }

    /**
     * Estado de la réplica Anita, solo para las filas de pagoproveedor de la página.
     *
     * @param  Collection<int, PagoproveedorListadoFila>  $filas
     * @return Collection<int, PagoproveedorListadoFila>
     */
    private function hidratarAnitaSync(Collection $filas): Collection
    {
        $ids = $filas
            ->filter(static fn (PagoproveedorListadoFila $f) => ! $f->esIeOpp())
            ->map(static fn (PagoproveedorListadoFila $f) => $f->id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return $filas;
        }

        $porId = [];
        foreach (array_chunk($ids, 1000) as $lote) {
            $encontrados = DB::table('pagoproveedor')
                ->whereIn('id', $lote)
                ->get(['id', 'anita_sync_estado', 'anita_sync_error']);
            foreach ($encontrados as $row) {
                $porId[(int) $row->id] = $row;
            }
        }

        return $filas->map(function (PagoproveedorListadoFila $fila) use ($porId) {
            if ($fila->esIeOpp() || ! isset($porId[$fila->id])) {
                return $fila;
            }
            $fila->anitaSyncEstado = (string) ($porId[$fila->id]->anita_sync_estado ?? '');
            $fila->anitaSyncError = (string) ($porId[$fila->id]->anita_sync_error ?? '');

            return $fila;
        })->values();
    }

    /**
     * Marca las OP que tienen un envío por correo en la historia, sin subquery por fila del union.
     *
     * @param  Collection<int, PagoproveedorListadoFila>  $filas
     * @return Collection<int, PagoproveedorListadoFila>
     */
    private function hidratarMailEnviado(Collection $filas): Collection
    {
        $ids = $filas
            ->filter(static fn (PagoproveedorListadoFila $f) => ! $f->esIeOpp())
            ->map(static fn (PagoproveedorListadoFila $f) => $f->id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return $filas;
        }

        $enviados = [];
        $prefijo = Pagoproveedor::PREFIJO_OBSERVACION_ENVIO_CORREO.'%';
        foreach (array_chunk($ids, 1000) as $lote) {
            $encontrados = DB::table('pagoproveedor_estado')
                ->whereIn('pagoproveedor_id', $lote)
                ->where('observacion', 'like', $prefijo)
                ->distinct()
                ->pluck('pagoproveedor_id');
            foreach ($encontrados as $id) {
                $enviados[(int) $id] = true;
            }
        }

        return $filas->map(function (PagoproveedorListadoFila $fila) use ($enviados) {
            if ($fila->esIeOpp() || ! isset($enviados[$fila->id])) {
                return $fila;
            }

            $nueva = new PagoproveedorListadoFila(
                origen: $fila->origen,
                id: $fila->id,
                fecha: $fila->fecha,
                etiqueta: $fila->etiqueta,
                nombreEmpresa: $fila->nombreEmpresa,
                nombreProveedor: $fila->nombreProveedor,
                monto: $fila->monto,
                monedaAbreviatura: $fila->monedaAbreviatura,
                estado: $fila->estado,
                detalle: $fila->detalle,
                solicitudpagoId: $fila->solicitudpagoId,
                cuentasCaja: $fila->cuentasCaja,
                revertible: $fila->revertible,
                mailEnviado: true,
                horaEmision: $fila->horaEmision,
            );

            return $nueva->conExtrasDe($fila);
        })->values();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltroMail(QueryBuilder $query, array $filtros, string $idColumna): void
    {
        $mail = PagoproveedorListadoFiltros::normalizarMail((string) ($filtros['mail'] ?? ''));
        if ($mail === '') {
            return;
        }

        $prefijo = Pagoproveedor::PREFIJO_OBSERVACION_ENVIO_CORREO.'%';
        $existe = function ($q) use ($idColumna, $prefijo) {
            $q->select(DB::raw('1'))
                ->from('pagoproveedor_estado as pe_mail')
                ->whereColumn('pe_mail.pagoproveedor_id', $idColumna)
                ->where('pe_mail.observacion', 'like', $prefijo);
        };

        if ($mail === 'enviado') {
            $query->whereExists($existe);

            return;
        }

        $query->whereNotExists($existe);
    }

    /**
     * Carga cuentas de caja solo para las filas visibles (página / export acotado).
     *
     * @param  Collection<int, PagoproveedorListadoFila>  $filas
     * @return Collection<int, PagoproveedorListadoFila>
     */
    private function hidratarCuentasCaja(Collection $filas): Collection
    {
        if ($filas->isEmpty()) {
            return $filas;
        }

        $ppIds = $filas
            ->filter(static fn (PagoproveedorListadoFila $f) => ! $f->esIeOpp())
            ->map(static fn (PagoproveedorListadoFila $f) => $f->id)
            ->unique()
            ->values()
            ->all();

        $ieIds = $filas
            ->filter(static fn (PagoproveedorListadoFila $f) => $f->esIeOpp())
            ->map(static fn (PagoproveedorListadoFila $f) => $f->id)
            ->unique()
            ->values()
            ->all();

        $cuentasPp = $this->fusionarCuentasCajaYCheques(
            $this->mapCuentasCajaPagoproveedor($ppIds),
            $this->mapCuentasChequePagoproveedor($ppIds)
        );
        // AOP compensatorio: cheques y cuentacaja quedan en la OPP original.
        $cuentasPp = $this->completarCuentasDesdeOrigenAop($filas, $cuentasPp, $ppIds);
        $cuentasPp = $this->completarCuentasDesdeOpvImportada($cuentasPp, $ppIds);

        $cuentasIe = $this->fusionarCuentasCajaYCheques(
            $this->mapCuentasCajaIeOpp($ieIds),
            $this->mapCuentasChequeIeOpp($ieIds)
        );

        return $filas->map(function (PagoproveedorListadoFila $fila) use ($cuentasPp, $cuentasIe) {
            $texto = $fila->esIeOpp()
                ? (string) ($cuentasIe[$fila->id] ?? '')
                : (string) ($cuentasPp[$fila->id] ?? '');

            if ($texto === '' || $texto === $fila->cuentasCaja) {
                return $fila;
            }

            return $fila->conCuentasCaja($texto);
        })->values();
    }

    /**
     * En reversiones el AOP no tiene cheques propios (siguen en la OPP). Si la fila
     * AOP quedó sin cuentas/cheques, copia la etiqueta del `pagoproveedor_origen_id`.
     *
     * @param  Collection<int, PagoproveedorListadoFila>  $filas
     * @param  array<int, string>  $cuentasPp
     * @param  list<int>  $ppIdsYaCargados
     * @return array<int, string>
     */
    private function completarCuentasDesdeOrigenAop(
        Collection $filas,
        array $cuentasPp,
        array $ppIdsYaCargados
    ): array {
        $aopIdsVacios = $filas
            ->filter(static function (PagoproveedorListadoFila $fila) use ($cuentasPp): bool {
                if ($fila->esIeOpp()) {
                    return false;
                }
                if (preg_match('/^AOP\b/i', $fila->etiquetaComprobante()) !== 1) {
                    return false;
                }

                return trim((string) ($cuentasPp[$fila->id] ?? '')) === '';
            })
            ->map(static fn (PagoproveedorListadoFila $fila): int => $fila->id)
            ->unique()
            ->values()
            ->all();

        if ($aopIdsVacios === []) {
            return $cuentasPp;
        }

        $origenPorAop = DB::table('pagoproveedor')
            ->whereIn('id', $aopIdsVacios)
            ->whereNotNull('pagoproveedor_origen_id')
            ->where('pagoproveedor_origen_id', '>', 0)
            ->pluck('pagoproveedor_origen_id', 'id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($origenPorAop === []) {
            return $cuentasPp;
        }

        $origenIds = array_values(array_unique(array_values($origenPorAop)));
        $faltantes = array_values(array_diff($origenIds, array_map('intval', $ppIdsYaCargados)));
        if ($faltantes !== []) {
            $extra = $this->fusionarCuentasCajaYCheques(
                $this->mapCuentasCajaPagoproveedor($faltantes),
                $this->mapCuentasChequePagoproveedor($faltantes)
            );
            foreach ($extra as $id => $texto) {
                $cuentasPp[(int) $id] = $texto;
            }
        }

        foreach ($origenPorAop as $aopId => $origenId) {
            $textoOrigen = trim((string) ($cuentasPp[(int) $origenId] ?? ''));
            if ($textoOrigen === '') {
                continue;
            }
            $cuentasPp[(int) $aopId] = $textoOrigen;
        }

        return $cuentasPp;
    }

    /**
     * OPV importadas no tienen movimiento de caja. La cuenta sale del asiento Anita guardado en el documento.
     *
     * @param  array<int, string>  $cuentasPp
     * @param  list<int>  $ppIds
     * @return array<int, string>
     */
    private function completarCuentasDesdeOpvImportada(array $cuentasPp, array $ppIds): array
    {
        $vacios = [];
        foreach ($ppIds as $id) {
            if (trim((string) ($cuentasPp[(int) $id] ?? '')) === '') {
                $vacios[] = (int) $id;
            }
        }
        if ($vacios === []) {
            return $cuentasPp;
        }

        foreach (array_chunk($vacios, 500) as $lote) {
            $filas = DB::table('pagoproveedor')
                ->whereIn('id', $lote)
                ->where('tipocomprobante', 'OPV')
                ->get(['id', 'anita_impresion_json']);
            foreach ($filas as $fila) {
                $raw = $fila->anita_impresion_json;
                $json = is_array($raw) ? $raw : json_decode((string) $raw, true);
                $cuenta = trim((string) (is_array($json) ? ($json['cuenta_contable'] ?? '') : ''));
                if ($cuenta !== '') {
                    $cuentasPp[(int) $fila->id] = $cuenta;
                }
            }
        }

        return $cuentasPp;
    }

    /**
     * @param  list<int>  $pagoproveedorIds
     * @return array<int, array<int, string>>
     */
    private function mapCuentasCajaPagoproveedor(array $pagoproveedorIds): array
    {
        if ($pagoproveedorIds === []) {
            return [];
        }

        $porFk = $this->mapCuentasPorCuentacajaId(
            DB::table('caja_movimiento as cmx')
                ->join('caja_movimiento_cuentacaja as cmc', 'cmc.caja_movimiento_id', '=', 'cmx.id')
                ->join('cuentacaja as cc', 'cc.id', '=', 'cmc.cuentacaja_id')
                ->whereIn('cmx.pagoproveedor_id', $pagoproveedorIds),
            'cmx.pagoproveedor_id'
        );

        $sinFk = array_values(array_diff($pagoproveedorIds, array_map('intval', array_keys($porFk))));
        if ($sinFk === []) {
            return $porFk;
        }

        $porCajaMov = $this->mapCuentasPorCuentacajaId(
            DB::table('pagoproveedor as pp')
                ->join('caja_movimiento as cmx', 'cmx.id', '=', 'pp.caja_movimiento_id')
                ->join('caja_movimiento_cuentacaja as cmc', 'cmc.caja_movimiento_id', '=', 'cmx.id')
                ->join('cuentacaja as cc', 'cc.id', '=', 'cmc.cuentacaja_id')
                ->whereIn('pp.id', $sinFk)
                ->whereNotNull('pp.caja_movimiento_id'),
            'pp.id'
        );

        return $porFk + $porCajaMov;
    }

    /**
     * @param  list<int>  $pagoproveedorIds
     * @return array<int, array<int, string>>
     */
    private function mapCuentasChequePagoproveedor(array $pagoproveedorIds): array
    {
        if ($pagoproveedorIds === []) {
            return [];
        }

        $porFk = $this->mapCuentasChequePorId(
            DB::table('cheque as ch')
                ->join('cuentacaja as cc', 'cc.id', '=', 'ch.cuentacaja_id')
                ->whereIn('ch.pagoproveedor_id', $pagoproveedorIds)
                ->where('ch.origen', 'E'),
            'ch.pagoproveedor_id'
        );

        $porCajaMov = $this->mapCuentasChequePorId(
            DB::table('pagoproveedor as pp')
                ->join('cheque as ch', 'ch.caja_movimiento_id', '=', 'pp.caja_movimiento_id')
                ->join('cuentacaja as cc', 'cc.id', '=', 'ch.cuentacaja_id')
                ->whereIn('pp.id', $pagoproveedorIds)
                ->whereNotNull('pp.caja_movimiento_id')
                ->where('ch.origen', 'E'),
            'pp.id'
        );

        return $this->combinarMapasPorCuenta($porFk, $porCajaMov);
    }

    /**
     * @param  list<int>  $cajaMovimientoIds
     * @return array<int, array<int, string>>
     */
    private function mapCuentasCajaIeOpp(array $cajaMovimientoIds): array
    {
        if ($cajaMovimientoIds === []) {
            return [];
        }

        return $this->mapCuentasPorCuentacajaId(
            DB::table('caja_movimiento_cuentacaja as cmc')
                ->join('cuentacaja as cc', 'cc.id', '=', 'cmc.cuentacaja_id')
                ->whereIn('cmc.caja_movimiento_id', $cajaMovimientoIds),
            'cmc.caja_movimiento_id'
        );
    }

    /**
     * @param  list<int>  $cajaMovimientoIds
     * @return array<int, array<int, string>>
     */
    private function mapCuentasChequeIeOpp(array $cajaMovimientoIds): array
    {
        if ($cajaMovimientoIds === []) {
            return [];
        }

        return $this->mapCuentasChequePorId(
            DB::table('cheque as ch')
                ->join('cuentacaja as cc', 'cc.id', '=', 'ch.cuentacaja_id')
                ->whereIn('ch.caja_movimiento_id', $cajaMovimientoIds)
                ->where('ch.origen', 'E'),
            'ch.caja_movimiento_id'
        );
    }

    /**
     * @param  array<int, array<int, string>>  $a
     * @param  array<int, array<int, string>>  $b
     * @return array<int, array<int, string>>
     */
    private function combinarMapasPorCuenta(array $a, array $b): array
    {
        $out = $a;
        foreach ($b as $id => $porCuenta) {
            foreach ($porCuenta as $cuentaId => $etiqueta) {
                $out[(int) $id][$cuentaId] = $etiqueta;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, string>>  $caja
     * @param  array<int, array<int, string>>  $cheques
     * @return array<int, string>
     */
    private function fusionarCuentasCajaYCheques(array $caja, array $cheques): array
    {
        $ids = array_unique(array_merge(array_keys($caja), array_keys($cheques)));
        $out = [];
        foreach ($ids as $id) {
            $porCuenta = ($caja[$id] ?? []) + [];
            foreach ($cheques[$id] ?? [] as $cuentaId => $etiquetaChp) {
                $porCuenta[$cuentaId] = $etiquetaChp;
            }
            $etiquetas = array_values(array_filter(
                array_map('trim', $porCuenta),
                static fn (string $item): bool => $item !== ''
            ));
            if ($etiquetas === []) {
                continue;
            }
            $out[(int) $id] = implode(' | ', $etiquetas);
        }

        return $out;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function mapCuentasPorCuentacajaId(QueryBuilder $query, string $idCol): array
    {
        $etiqueta = $this->sqlEtiquetaCuentaCaja();
        $filas = $query
            ->groupBy($idCol, 'cc.id', 'cc.codigo', 'cc.nombre')
            ->selectRaw("{$idCol} as id")
            ->selectRaw('cc.id as cuentacaja_id')
            ->selectRaw("{$etiqueta} as etiqueta")
            ->get();

        return $this->indexarEtiquetasPorCuenta($filas);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function mapCuentasChequePorId(QueryBuilder $query, string $idCol): array
    {
        $etiqueta = $this->sqlEtiquetaCuentaCaja();
        $filas = $query
            ->groupBy($idCol, 'cc.id', 'cc.codigo', 'cc.nombre')
            ->selectRaw("{$idCol} as id")
            ->selectRaw('cc.id as cuentacaja_id')
            ->selectRaw("CONCAT({$etiqueta}, ' · CHP ', GROUP_CONCAT(DISTINCT TRIM(ch.numerocheque) ORDER BY ch.numerocheque SEPARATOR ', ')) as etiqueta")
            ->get();

        return $this->indexarEtiquetasPorCuenta($filas);
    }

    /**
     * @param  Collection<int, object>  $filas
     * @return array<int, array<int, string>>
     */
    private function indexarEtiquetasPorCuenta(Collection $filas): array
    {
        $out = [];
        foreach ($filas as $fila) {
            $id = (int) ($fila->id ?? 0);
            $cuentaId = (int) ($fila->cuentacaja_id ?? 0);
            $etiqueta = trim((string) ($fila->etiqueta ?? ''));
            if ($id <= 0 || $cuentaId <= 0 || $etiqueta === '') {
                continue;
            }
            $out[$id][$cuentaId] = $etiqueta;
        }

        return $out;
    }

    private function sqlEtiquetaCuentaCaja(): string
    {
        return "TRIM(CONCAT(
            COALESCE(cc.codigo, ''),
            CASE WHEN COALESCE(cc.codigo, '') = '' THEN '' ELSE ' — ' END,
            COALESCE(cc.nombre, '')
        ))";
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, string>  $cols
     */
    private function aplicarFiltrosComunes(QueryBuilder $query, array $filtros, array $cols, bool $estadoEsExpresion = false): void
    {
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $query->where($cols['empresa_id'], (int) $filtros['empresa_id']);
        }

        if (($filtros['fecha_desde'] ?? '') !== '') {
            $query->whereDate($cols['fecha'], '>=', $filtros['fecha_desde']);
        }
        if (($filtros['fecha_hasta'] ?? '') !== '') {
            $query->whereDate($cols['fecha'], '<=', $filtros['fecha_hasta']);
        }

        $rango = ListadoQbeSupport::rangoPeriodo((string) ($filtros['periodo'] ?? ''));
        if ($rango !== null) {
            $hastaExclusivo = (new \DateTimeImmutable($rango[1]))->modify('+1 day')->format('Y-m-d');
            $query->where($cols['fecha'], '>=', $rango[0].' 00:00:00');
            $query->where($cols['fecha'], '<', $hastaExclusivo.' 00:00:00');
        }

        if (! PagoproveedorListadoFiltros::tieneCriteriosTextoParaBusqueda($filtros)) {
            return;
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        $modo = $filtros['modo'] ?? PagoproveedorListadoFiltros::MODO_TODOS;
        $operador = $filtros['operador'] ?? 'contiene';

        if ($modo === PagoproveedorListadoFiltros::MODO_CAMPO) {
            $campo = (string) ($filtros['campo'] ?? 'proveedor');
            $this->aplicarCampo($query, $campo, $operador, $valor, (string) ($filtros['valor_hasta'] ?? ''), $cols, $estadoEsExpresion);

            return;
        }

        if ($operador === 'vacio') {
            $query->where(function ($q) use ($cols) {
                foreach ([$cols['numero'], $cols['detalle'], $cols['proveedor']] as $col) {
                    $q->where(function ($w) use ($col) {
                        $w->whereNull($col)->orWhere($col, '');
                    });
                }
            });

            return;
        }

        if ($valor === '') {
            return;
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT);
        $like = $this->patronLike($operador, $valor);

        $query->where(function ($q) use ($valor, $like, $id, $cols, $estadoEsExpresion) {
            if ($id !== false) {
                $q->orWhere($cols['id'], (int) $id);
            }
            foreach (['numero', 'detalle', 'proveedor', 'empresa'] as $key) {
                $q->orWhere($cols[$key], 'like', $like);
            }
            if ($estadoEsExpresion) {
                $q->orWhereRaw($cols['estado'].' like ?', [$like]);
            } else {
                $q->orWhere($cols['estado'], 'like', $like);
            }
            // Búsqueda también por etiqueta OPP + número (valor completo)
            if ($valor !== '') {
                $q->orWhere($cols['numero'], 'like', $like);
            }
        });
    }

    /**
     * @param  array<string, string>  $cols
     */
    private function aplicarCampo(
        QueryBuilder $query,
        string $campoKey,
        string $operador,
        string $valor,
        string $valorHasta,
        array $cols,
        bool $estadoEsExpresion
    ): void {
        $map = [
            'id' => $cols['id'],
            'numero' => $cols['numero'],
            'numerotransaccion' => $cols['numero'],
            'proveedor' => $cols['proveedor'],
            'empresa' => $cols['empresa'],
            'estado' => $cols['estado'],
            'fecha' => $cols['fecha'],
            'detalle' => $cols['detalle'],
        ];
        $column = $map[$campoKey] ?? $cols['proveedor'];
        $type = PagoproveedorListadoFiltros::CAMPOS[$campoKey]['type'] ?? 'texto';

        if ($type === 'entero') {
            $id = filter_var($valor, FILTER_VALIDATE_INT);
            if ($id === false) {
                return;
            }
            $id = (int) $id;
            match ($operador) {
                'mayor' => $query->where($column, '>', $id),
                'menor' => $query->where($column, '<', $id),
                default => $query->where($column, '=', $id),
            };

            return;
        }

        if ($type === 'fecha') {
            $desde = trim($valor);
            $hasta = trim($valorHasta);
            if ($desde === '' && $hasta === '') {
                return;
            }
            if ($desde !== '' && $hasta !== '') {
                $query->whereDate($column, '>=', $desde)->whereDate($column, '<=', $hasta);

                return;
            }
            if ($desde !== '') {
                $op = match ($operador) {
                    'menor' => '<=',
                    'mayor' => '>=',
                    default => '=',
                };
                $query->whereDate($column, $op, $desde);
            }

            return;
        }

        if ($operador === 'vacio') {
            if ($estadoEsExpresion && $campoKey === 'estado') {
                return;
            }
            $query->where(function ($q) use ($column) {
                $q->whereNull($column)->orWhere($column, '');
            });

            return;
        }

        if ($valor === '') {
            return;
        }

        $like = $this->patronLike($operador, $valor);
        if ($operador === 'igual') {
            if ($estadoEsExpresion && $campoKey === 'estado') {
                $query->whereRaw($column.' = ?', [$valor]);
            } else {
                $query->where($column, '=', $valor);
            }

            return;
        }
        if ($operador === 'distinto') {
            if ($estadoEsExpresion && $campoKey === 'estado') {
                $query->whereRaw($column.' != ?', [$valor]);
            } else {
                $query->where($column, '!=', $valor);
            }

            return;
        }

        if ($estadoEsExpresion && $campoKey === 'estado') {
            $query->whereRaw($column.' like ?', [$like]);

            return;
        }

        if ($operador === 'contiene') {
            $query->where($column, 'like', $like);

            return;
        }

        $query->where($column, 'like', $like);
    }

    private function patronLike(string $operador, string $valor): string
    {
        $v = addcslashes($valor, '%_\\');

        return match ($operador) {
            'empieza' => $v.'%',
            'termina' => '%'.$v,
            'igual' => $v,
            default => '%'.$v.'%',
        };
    }
}
