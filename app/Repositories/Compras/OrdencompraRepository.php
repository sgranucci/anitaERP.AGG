<?php

namespace App\Repositories\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Pagoproveedor_Comprobante;
use App\Models\Compras\Pagoproveedor_Retencion;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Queries\Configuracion\CotizacionQueryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Compras\AnitaSync\Ordencompra\OrdencompraAnitaNumeracionSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Compras\OrdencompraEstados;
use App\Support\Compras\OrdencompraCircuitoRelacion;
use App\Support\Compras\OrdencompraListadoColumnas;
use App\Support\Compras\OrdencompraListadoFiltros;
use App\Support\Compras\OrdencompraNovedadSupport;
use App\Support\Compras\OrdencompraPrecioCambioSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Compras\OrdencompraUiConfigSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Compras\OrdencompraSectorVisibilidadSupport;
use App\Support\Ventas\UsuarioSalaAsignadaSupport;
use App\Services\Compras\OrdencompraLegajoFacturaPdfService;
use App\Support\Compras\OrdencompraTotalesCabecera;
use App\Support\Compras\PortalProveedorOrdencompraListadoFiltros;
use App\Support\Compras\PortalProveedorPagosListadoFiltros;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator as LengthAwarePaginatorConcrete;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrdencompraRepository implements OrdencompraRepositoryInterface
{
    public function __construct(
        private Ordencompra $model,
        private CotizacionQueryInterface $cotizacionQuery,
        private EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    public function create(array $data)
    {
        $data = self::limpiaPayloadCabecera($data);
        if (empty($data['numeroordencompra'])) {
            $empresaId = isset($data['empresa_id']) ? (int) $data['empresa_id'] : null;
            $data['numeroordencompra'] = OrdencompraAnitaNumeracionSupport::estaHabilitada()
                ? OrdencompraAnitaNumeracionSupport::asignarNumeroOcLibre($empresaId)
                : self::siguienteNumero();
        }

        return $this->model->create($data);
    }

    /**
     * Alta desde Anita: id secuencial (auto); numeroordencompra = penmp_nro en $data.
     */
    public function createDesdeAnita(array $data)
    {
        unset($data['id']);

        return $this->model->create($data);
    }

    public function update(array $data, $id)
    {
        $data = self::limpiaPayloadCabecera($data);

        return $this->model->findOrFail($id)->update($data);
    }

    public function delete($id)
    {
        return $this->model->destroy($id) > 0;
    }

    public function find($id)
    {
        $oc = $this->model->with([
            'empresas', 'centrocostos', 'proveedores', 'requisiciones', 'usuarios', 'solicitantes', 'sector_legajocompras',
            'condicioncompras', 'condicionentregas', 'condicionpagos', 'transportes', 'incoterm', 'importaciones',
            'ordencompra_articulos.articulos.unidadesdemedidasalternativas', 'ordencompra_articulos.monedas', 'ordencompra_articulos.centrocostos_destino',
            'ordencompra_articulos.partidagastos.articulos', 'ordencompra_articulos.capexs',
            'ordencompra_articulos.color', 'ordencompra_articulos.talle',
            'ordencompra_articulos.articulo_proveedor.unidadesmedidacompra',
            'ordencompra_articulos.articulo_proveedor.proveedores',
            'ordencompra_articulos.entregas',
            'ordencompra_comprobantes.monedas', 'ordencompra_comprobantes.condicionpagos',
            'ordencompra_comprobantes.ordencompra_comprobante_cuotas.monedas',
            'ordencompra_comprobantes.ordencompra_comprobante_cuotas.formapagos',
            'ordencompra_estados.usuarios',
            'ordencompra_archivos',
            'contrato_cuentacontables',
            'contrato_responsables',
        ])->find($id);
        if (! $oc) {
            throw new ModelNotFoundException('Orden de compra no encontrada');
        }

        return $oc;
    }

    public function findOrFail($id)
    {
        return $this->find($id);
    }

    public function existeRegistro(): bool
    {
        return $this->model->query()->exists();
    }

    /**
     * @param  int|null  $sectorUsuarioId  null = todos los sectores; 0 = ninguno; >0 = ese sector
     */
    public function listadoIndex($filtros, ?int $sectorUsuarioId, bool $paginar = false)
    {
        if ($paginar) {
            $perPage = (int) (is_array($filtros) ? ($filtros['_per_page'] ?? 10) : 10);
            $perPage = $perPage > 0 ? $perPage : 10;
            // El COUNT de paginate() arrastraba los leftJoinSub del circuito.
            $qCount = $this->queryListadoIndex($filtros, $sectorUsuarioId, false);
            $qCount->reorder();
            $total = (int) $qCount->toBase()->getCountForPagination();
            $page = Paginator::resolveCurrentPage();
            // El SELECT de la página también arrastraba los leftJoinSub del circuito (~0,9 s).
            // Si el orden no usa recepción/factura/pago, se pagina sin esas columnas y se hidratan después.
            $circuitoEnSql = $this->listadoOrdenaPorCircuito($filtros);
            $q = $this->queryListadoIndex($filtros, $sectorUsuarioId, $circuitoEnSql);
            $items = $total > 0 ? $q->forPage($page, $perPage)->get() : $q->getModel()->newCollection();
            if (! $circuitoEnSql) {
                $this->hidratarColumnasCircuito($items);
            }
            $result = new LengthAwarePaginatorConcrete($items, $total, $perPage, $page, [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]);
            $this->aplicarMontoLineasListado($result->getCollection());
            OrdencompraPrecioCambioSupport::hidratarFilasListado($result->getCollection());
            OrdencompraNovedadSupport::hidratarFilasListado($result->getCollection());

            return $result;
        }

        $q = $this->queryListadoIndex($filtros, $sectorUsuarioId);

        $collection = $q->get();
        $this->aplicarMontoLineasListado($collection);
        OrdencompraPrecioCambioSupport::hidratarFilasListado($collection);
        OrdencompraNovedadSupport::hidratarFilasListado($collection);

        return $collection;
    }

    public function listadoIndexCursor($filtros, ?int $sectorUsuarioId)
    {
        return $this->queryListadoIndex($filtros, $sectorUsuarioId)->cursor();
    }

    /**
     * Conteos por estado con los mismos filtros del listado, excepto el chip de estado.
     *
     * @param  array<string, mixed>|string|null  $filtros
     * @return array{total: int, por_estado: array<string, int>, pendiente: int, aprobada: int, cumplida: int, suspendida: int, cerrada: int}
     */
    public function resumenIndex($filtros, ?int $sectorUsuarioId): array
    {
        $filtros = $this->normalizarFiltros($filtros);
        $filtros['estado'] = '';

        $porEstado = array_fill_keys(OrdencompraEstados::todos(), 0);
        $total = 0;

        $q = $this->model->query()
            ->selectRaw('ordencompra.estadoordencompra as estado, COUNT(*) as cantidad')
            ->leftJoin('empresa', 'empresa.id', '=', 'ordencompra.empresa_id')
            ->leftJoin('centrocosto', 'centrocosto.id', '=', 'ordencompra.centrocosto_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'ordencompra.proveedor_id')
            ->leftJoin('usuario', 'usuario.id', '=', 'ordencompra.creousuario_id')
            ->leftJoin('sector_legajocompra', 'sector_legajocompra.id', '=', 'ordencompra.sector_legajocompra_id')
            ->leftJoin('condicioncompra', 'condicioncompra.id', '=', 'ordencompra.condicioncompra_id')
            ->leftJoin('requisicion', 'requisicion.id', '=', 'ordencompra.requisicion_id');

        $this->aplicarFiltrosListado($q, $filtros, $sectorUsuarioId);
        $q->reorder();

        foreach ($q->groupBy('ordencompra.estadoordencompra')->get() as $row) {
            $estado = (string) ($row->estado ?? '');
            $n = (int) $row->cantidad;
            if ($estado !== '' && array_key_exists($estado, $porEstado)) {
                $porEstado[$estado] = $n;
            } elseif ($estado !== '') {
                $porEstado[$estado] = ($porEstado[$estado] ?? 0) + $n;
            }
            $total += $n;
        }

        return [
            'total' => $total,
            'por_estado' => $porEstado,
            'pendiente' => (int) ($porEstado[OrdencompraEstados::PENDIENTE] ?? 0),
            'aprobada' => (int) ($porEstado[OrdencompraEstados::APROBADA] ?? 0),
            'cumplida' => (int) ($porEstado[OrdencompraEstados::CUMPLIDA] ?? 0),
            'suspendida' => (int) ($porEstado[OrdencompraEstados::SUSPENDIDA] ?? 0),
            'cerrada' => (int) ($porEstado[OrdencompraEstados::CERRADA] ?? 0),
        ];
    }

    public function listadoExport($filtros, ?int $sectorUsuarioId): Collection
    {
        $collection = $this->queryListadoExport($filtros, $sectorUsuarioId)
            ->with([
                'ordencompra_articulos.articulos',
                'ordencompra_articulos.monedas',
                'ordencompra_articulos.centrocostos_destino',
                'ordencompra_articulos.partidagastos.articulos',
                'ordencompra_articulos.capexs',
                'ordencompra_articulos.color',
                'ordencompra_articulos.talle',
            ])
            ->get();

        foreach ($collection as $oc) {
            OrdencompraTotalesCabecera::aplicarAtributosVirtuales($oc, $this->cotizacionQuery);
        }
        OrdencompraPrecioCambioSupport::hidratarFilasListado($collection);
        OrdencompraNovedadSupport::hidratarFilasListado($collection);

        return $collection;
    }

    public function listadoExportCursor($filtros, ?int $sectorUsuarioId)
    {
        return $this->queryListadoExport($filtros, $sectorUsuarioId)->cursor();
    }

    /**
     * @param  array<string, mixed>|string|null  $filtros
     */
    private function normalizarFiltros($filtros): array
    {
        if (is_string($filtros)) {
            $texto = trim($filtros);

            return [
                'modo' => OrdencompraListadoFiltros::MODO_TODOS,
                'campo' => 'numeroordencompra',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
                'empresa_id' => null,
                'empresa_scope' => 'todas',
                'sala_id' => null,
                'sala_scope' => 'todas',
                'presupuesto' => '',
                'cambio_precio' => '',
                'cambio_cantidad' => '',
                'cambio_items' => '',
                'cambio_condiciones' => '',
                'estado' => '',
            ];
        }

        if (! is_array($filtros)) {
            return OrdencompraListadoFiltros::filtrosVacios();
        }

        return $filtros;
    }

    private function queryListadoIndex($filtros, ?int $sectorUsuarioId, bool $conColumnasCircuito = true)
    {
        $filtros = $this->normalizarFiltros($filtros);

        // Se seleccionan también los escalares que el diseñador de vista puede mostrar:
        // los joins ya están, así la grilla no necesita un select dinámico por columna.
        $select = [
            'ordencompra.id',
            'ordencompra.numeroordencompra',
            'ordencompra.fecha',
            'ordencompra.fechaentrega',
            'ordencompra.estadoordencompra',
            'ordencompra.requisicion_id',
            'ordencompra.proveedor_id',
            'ordencompra.sector_legajocompra_id',
            'ordencompra.creousuario_id',
            'ordencompra.tratamiento',
            'ordencompra.comentario',
            'ordencompra.detalle',
            'ordencompra.created_at',
            'ordencompra.updated_at',
            'empresa.nombre as nombreempresa',
            'centrocosto.codigo as codigocentrocosto',
            'centrocosto.nombre as nombrecentrocosto',
            'proveedor.codigo as codigoproveedor',
            'proveedor.nombre as nombreproveedor',
            $this->expresionNombreSolicitanteListado(),
            'sector_legajocompra.nombre as nombresector',
            'condicioncompra.nombre as nombrecondicioncompra',
            'requisicion.numerorequisicion',
            'requisicion.motivotratamiento',
            'requisicion.contrataciondirecta',
        ];
        if (Schema::hasColumn('requisicion', 'nroinscripcion')) {
            $select[] = 'requisicion.nroinscripcion as nroinscripcion';
        }
        if (EntornoEmpresaSupport::esCrown() && Schema::hasColumn('ordencompra', 'sala_id')) {
            $select[] = 'sala.codigo as codigosala';
            $select[] = 'sala.nombre as nombresala';
        }

        $q = $this->model->query()
            ->select($select)
            ->leftJoin('empresa', 'empresa.id', '=', 'ordencompra.empresa_id')
            ->leftJoin('centrocosto', 'centrocosto.id', '=', 'ordencompra.centrocosto_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'ordencompra.proveedor_id')
            ->leftJoin('usuario', 'usuario.id', '=', 'ordencompra.creousuario_id');
        $this->unirSolicitanteListado($q);
        $q->leftJoin('sector_legajocompra', 'sector_legajocompra.id', '=', 'ordencompra.sector_legajocompra_id')
            ->leftJoin('condicioncompra', 'condicioncompra.id', '=', 'ordencompra.condicioncompra_id')
            ->leftJoin('requisicion', 'requisicion.id', '=', 'ordencompra.requisicion_id');
        if (EntornoEmpresaSupport::esCrown() && Schema::hasColumn('ordencompra', 'sala_id')) {
            $q->leftJoin('sala', 'sala.id', '=', 'ordencompra.sala_id');
        }
        if ($conColumnasCircuito) {
            OrdencompraCircuitoRelacion::aplicarColumnas($q);
        }

        $this->aplicarFiltrosListado($q, $filtros, $sectorUsuarioId);
        OrdencompraListadoFiltros::aplicarOrden($q, $filtros);

        return $q;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesIndex(array $filtros, ?int $sectorUsuarioId): array
    {
        $campos = OrdencompraListadoFiltros::camposOrdenables();
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            OrdencompraListadoColumnas::RECURSO,
            OrdencompraListadoColumnas::catalogoActivo()
        );

        return ListadoCortesSupport::calcular(
            $this->queryListadoIndex($filtros, $sectorUsuarioId),
            ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos),
            $campos,
            'ordencompra.id',
            static fn (object $row, string $key): string => OrdencompraListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => OrdencompraListadoColumnas::sqlAgrupacion($key),
            $etiquetas,
        );
    }

    private function queryListadoExport($filtros, ?int $sectorUsuarioId)
    {
        $filtros = $this->normalizarFiltros($filtros);

        $select = [
            'ordencompra.id',
            'ordencompra.numeroordencompra',
            'ordencompra.fecha',
            'ordencompra.fechaentrega',
            'ordencompra.estadoordencompra',
            'ordencompra.requisicion_id',
            'ordencompra.comentario',
            'ordencompra.detalle',
            'ordencompra.tratamiento',
            'empresa.nombre as nombreempresa',
            'centrocosto.codigo as codigocentrocosto',
            'centrocosto.nombre as nombrecentrocosto',
            'proveedor.codigo as codigoproveedor',
            'proveedor.nombre as nombreproveedor',
            $this->expresionNombreSolicitanteListado(),
            'sector_legajocompra.nombre as nombresector',
            'condicioncompra.nombre as nombrecondicioncompra',
            'requisicion.numerorequisicion',
            'requisicion.motivotratamiento',
            'requisicion.contrataciondirecta',
        ];

        if (Schema::hasColumn('requisicion', 'nroinscripcion')) {
            $select[] = 'requisicion.nroinscripcion as nroinscripcion';
        }
        if (EntornoEmpresaSupport::esCrown() && Schema::hasColumn('ordencompra', 'sala_id')) {
            $select[] = 'sala.codigo as codigosala';
            $select[] = 'sala.nombre as nombresala';
        }

        $q = $this->model->query()
            ->select($select)
            ->leftJoin('empresa', 'empresa.id', '=', 'ordencompra.empresa_id')
            ->leftJoin('centrocosto', 'centrocosto.id', '=', 'ordencompra.centrocosto_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'ordencompra.proveedor_id')
            ->leftJoin('usuario', 'usuario.id', '=', 'ordencompra.creousuario_id');
        $this->unirSolicitanteListado($q);
        $q->leftJoin('sector_legajocompra', 'sector_legajocompra.id', '=', 'ordencompra.sector_legajocompra_id')
            ->leftJoin('condicioncompra', 'condicioncompra.id', '=', 'ordencompra.condicioncompra_id')
            ->leftJoin('requisicion', 'requisicion.id', '=', 'ordencompra.requisicion_id');
        if (EntornoEmpresaSupport::esCrown() && Schema::hasColumn('ordencompra', 'sala_id')) {
            $q->leftJoin('sala', 'sala.id', '=', 'ordencompra.sala_id');
        }
        $q->orderByDesc('ordencompra.fecha')
            ->orderByDesc('ordencompra.id');

        $this->aplicarFiltrosListado($q, $filtros, $sectorUsuarioId);

        return $q;
    }

    /**
     * En El Bierzo el listado muestra el solicitante elegido; si no hay, quien cargó.
     * En el resto de instalaciones sigue siendo el usuario de alta.
     */
    private function expresionNombreSolicitanteListado(): \Illuminate\Contracts\Database\Query\Expression|string
    {
        if (! OrdencompraUiConfigSupport::solicitanteEditable()) {
            return 'usuario.nombre as nombreusuario';
        }

        return DB::raw(SqlDialectSupport::coalesce('usuario_solicitante.nombre', 'usuario.nombre').' as nombreusuario');
    }

    private function unirSolicitanteListado(Builder $query): void
    {
        if (! OrdencompraUiConfigSupport::solicitanteEditable()) {
            return;
        }

        $query->leftJoin(
            'usuario as usuario_solicitante',
            'usuario_solicitante.id',
            '=',
            'ordencompra.solicitante_usuario_id'
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltrosListado($q, array $filtros, ?int $sectorUsuarioId): void
    {
        OrdencompraSectorVisibilidadSupport::aplicarFiltroConId(
            $q,
            'ordencompra.sector_legajocompra_id',
            $sectorUsuarioId
        );

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($q, 'ordencompra.empresa_id');

        if (EntornoEmpresaSupport::esCrown()
            && Schema::hasColumn('ordencompra', 'sala_id')
            && UsuarioSalaAsignadaSupport::idsDesdeSesion() !== []
        ) {
            UsuarioSalaAsignadaSupport::aplicarFiltro($q, 'ordencompra.sala_id', false);
        }

        OrdencompraListadoFiltros::aplicar($q, $filtros);
    }

    /**
     * @param  array<string, mixed>|string|null  $filtros
     */
    private function listadoOrdenaPorCircuito($filtros): bool
    {
        $filtros = $this->normalizarFiltros($filtros);
        $claves = ['recepcion_numero', 'factura_numero', 'pago_numero'];
        $campos = OrdencompraListadoFiltros::camposOrdenables();

        foreach (ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $campos) as $criterio) {
            if (in_array((string) ($criterio['campo'] ?? ''), $claves, true)) {
                return true;
            }
        }
        foreach (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos) as $campo) {
            if (in_array((string) $campo, $claves, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Compras\Ordencompra>  $items
     */
    private function hidratarColumnasCircuito($items): void
    {
        $ids = $items->pluck('id')->map(static fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) {
            return;
        }

        $q = $this->model->query()
            ->select('ordencompra.id')
            ->whereIn('ordencompra.id', $ids);
        OrdencompraCircuitoRelacion::aplicarColumnas($q, $ids);
        $porId = $q->get()->keyBy('id');

        foreach ($items as $item) {
            $extra = $porId->get($item->id);
            foreach (['recepcion_numero', 'recepcion_ids', 'factura_numero', 'factura_ids', 'pago_numero', 'pago_ids'] as $columna) {
                $item->setAttribute($columna, $extra?->{$columna});
            }
        }
    }

    public function proximoNumeroOrdencompra(): int
    {
        if (OrdencompraAnitaNumeracionSupport::estaHabilitada()) {
            return OrdencompraAnitaNumeracionSupport::ultimoNumeroOcGlobal() + 1;
        }

        return self::siguienteNumero();
    }

    private static function limpiaPayloadCabecera(array $data): array
    {
        unset(
            $data['articulo_ids'],
            $data['colores_id'],
            $data['talles_id'],
            $data['cantidades'],
            $data['precios'],
            $data['moneda_linea_ids'],
            $data['fechaentrega_articulos'],
            $data['cantidadalternativas'],
            $data['detalle_articulos'],
            $data['centrocostodestino_ids'],
            $data['partidagasto_ids'],
            $data['capex_ids'],
            $data['ordencompra_articulo_ids'],
            $data['modo_stock_color_talle'],
            $data['fechas'],
            $data['estados'],
            $data['usuario_ids'],
            $data['observacionestados'],
            $data['comprobantes_json'],
            $data['_token'],
            $data['_method'],
        );

        return $data;
    }

    private static function siguienteNumero(): int
    {
        $ultimo = DB::table('ordencompra')->max('numeroordencompra');

        return $ultimo ? ((int) $ultimo + 1) : 1;
    }

    private function aplicarMontoLineasListado(Collection $filas): void
    {
        if ($filas->isEmpty()) {
            return;
        }

        $ids = $filas->pluck('id')->filter()->all();
        if ($ids === []) {
            return;
        }

        $lineasPorOc = $this->model->newQuery()
            ->whereIn('id', $ids)
            ->with(['ordencompra_articulos.monedas'])
            ->get()
            ->keyBy('id');

        foreach ($filas as $row) {
            $oc = $lineasPorOc->get((int) $row->id);
            if (! $oc) {
                $row->monto_lineas = 0.0;

                continue;
            }

            $totales = OrdencompraTotalesCabecera::sumaLineasEnMonedaReferencia($oc->ordencompra_articulos ?? []);
            $row->monto_lineas = $totales['monto'];
            $row->moneda_sugerida_id = app(OrdencompraLegajoFacturaPdfService::class)->monedaSugeridaId($oc);
        }
    }

    public function listarPortalProveedor(int $proveedorId, array $filtros = [], bool $paginar = true): LengthAwarePaginator|Collection
    {
        $query = $this->queryPortalBase($proveedorId, $filtros)
            ->with([
                'empresas:id,nombre',
                'condicionpagos:id,nombre',
                'ordencompra_articulos.monedas',
            ])
            ->withCount([
                'comprobante_proveedores as facturas_count' => function (Builder $q) {
                    $q->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles());
                },
            ])
            ->orderByDesc('fecha')
            ->orderByDesc('numeroordencompra');

        $resultado = $paginar ? $query->paginate(15) : $query->get();
        $coleccion = $paginar ? $resultado->getCollection() : $resultado;
        $this->enriquecerFilasPortal($coleccion);

        return $resultado;
    }

    public function resumenPortalProveedor(int $proveedorId, array $filtros = []): array
    {
        $ocs = $this->queryPortalBase($proveedorId, $filtros)
            ->with(['ordencompra_articulos.monedas'])
            ->withCount([
                'comprobante_proveedores as facturas_count' => function (Builder $q) {
                    $q->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles());
                },
            ])
            ->get();

        $cantidad = $ocs->count();
        $conFactura = $ocs->filter(static fn ($oc) => (int) ($oc->facturas_count ?? 0) > 0)->count();
        $montoOc = 0.0;
        $montoFacturado = 0.0;

        foreach ($ocs as $oc) {
            $totales = OrdencompraTotalesCabecera::sumaLineasEnMonedaReferencia($oc->ordencompra_articulos ?? []);
            $montoOc += (float) ($totales['monto'] ?? 0);
        }

        $ocIds = $ocs->pluck('id')->filter()->all();
        if ($ocIds !== []) {
            $montoFacturado = (float) Comprobante_Proveedor::query()
                ->whereIn('ordencompra_id', $ocIds)
                ->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles())
                ->sum('total');
        }

        return [
            'cantidad' => $cantidad,
            'con_factura' => $conFactura,
            'sin_factura' => max(0, $cantidad - $conFactura),
            'monto_oc' => $montoOc,
            'monto_facturado' => $montoFacturado,
        ];
    }

    public function findPortalProveedor(int $id, int $proveedorId): Ordencompra
    {
        $oc = $this->model->with([
            'empresas:id,nombre',
            'proveedores:id,nombre,nroinscripcion,codigo',
            'condicionpagos:id,nombre',
            'condicioncompras:id,nombre',
            'condicionentregas:id,nombre',
            'ordencompra_articulos.articulos:id,sku,descripcion',
            'ordencompra_articulos.monedas:id,abreviatura,nombre',
        ])
            ->whereKey($id)
            ->where('proveedor_id', $proveedorId)
            ->first();

        if ($oc === null) {
            throw new ModelNotFoundException('Orden de compra no encontrada para este proveedor.');
        }

        $this->assertEmpresaPortalPermitida((int) $oc->empresa_id);

        $totales = OrdencompraTotalesCabecera::sumaLineasEnMonedaReferencia($oc->ordencompra_articulos ?? []);
        $oc->setAttribute('monto_lineas', $totales['monto']);
        $oc->setAttribute('monedacabecera_abreviatura', $totales['monedacabecera_abreviatura']);

        $facturasDirectas = Comprobante_Proveedor::query()
            ->where('ordencompra_id', $oc->id)
            ->where('proveedor_id', $proveedorId)
            ->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles())
            ->with([
                'empresas:id,nombre',
                'monedas:id,abreviatura',
                'tipotransaccion_compras:id,abreviatura,nombre',
                'comprobante_proveedor_cuotas',
            ])
            ->orderByDesc('fechacomprobante')
            ->orderByDesc('id')
            ->get();

        $numeroOc = (string) $oc->numeroordencompra;
        $numeroOcAlt = ltrim($numeroOc, '0');
        $numerosOc = array_values(array_unique(array_filter([$numeroOc, $numeroOcAlt !== '' ? $numeroOcAlt : null])));

        $idsYa = $facturasDirectas->pluck('id')->all();
        $facturasViaPrecarga = Comprobante_Proveedor::query()
            ->where('proveedor_id', $proveedorId)
            ->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles())
            ->when($idsYa !== [], static fn (Builder $q) => $q->whereNotIn('id', $idsYa))
            ->whereHas('precarga_comprobante_proveedores', function (Builder $q) use ($numerosOc) {
                $q->whereIn('numeroordencompra', $numerosOc);
            })
            ->with([
                'empresas:id,nombre',
                'monedas:id,abreviatura',
                'tipotransaccion_compras:id,abreviatura,nombre',
                'comprobante_proveedor_cuotas',
                'precarga_comprobante_proveedores:id,numeroordencompra',
            ])
            ->orderByDesc('fechacomprobante')
            ->orderByDesc('id')
            ->get();

        $facturas = $facturasDirectas->concat($facturasViaPrecarga)->values();

        $this->adjuntarPagosAFacturasPortal($facturas);

        $precargas = Precarga_Comprobante_Proveedor::query()
            ->where('proveedor_id', $proveedorId)
            ->whereIn('numeroordencompra', $numerosOc)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('comprobante_proveedor')
                    ->whereColumn('comprobante_proveedor.precarga_comprobante_proveedor_id', 'precarga_comprobante_proveedor.id');
            })
            ->orderByDesc('id')
            ->get([
                'id', 'letra', 'sucursal', 'numerocomprobante', 'fechafactura',
                'total', 'estado', 'origen_entrada', 'numeroordencompra',
            ]);

        $oc->setRelation('portal_facturas', $facturas);
        $oc->setAttribute('portal_precargas', $precargas);
        $oc->setAttribute('portal_pagos_count', $facturas->sum(static fn ($f) => count($f->portal_pagos ?? [])));
        $oc->setAttribute('portal_retenciones', $this->retencionesDesdeFacturasPortal($facturas));

        return $oc;
    }

    /**
     * Certificados de retención de las OP vinculadas a las facturas del expediente OC.
     *
     * @param  Collection<int, Comprobante_Proveedor>  $facturas
     * @return Collection<int, Pagoproveedor_Retencion>
     */
    private function retencionesDesdeFacturasPortal(Collection $facturas): Collection
    {
        $pagoIds = [];
        foreach ($facturas as $fac) {
            foreach ($fac->portal_pagos ?? [] as $pago) {
                $pid = (int) ($pago->id ?? 0);
                if ($pid > 0) {
                    $pagoIds[$pid] = true;
                }
            }
        }
        $ids = array_keys($pagoIds);
        if ($ids === []) {
            return collect();
        }

        return Pagoproveedor_Retencion::query()
            ->whereIn('pagoproveedor_id', $ids)
            ->with([
                'pagoproveedores:id,empresa_id,proveedor_id,fecha,tipocomprobante,letra,sucursal,numerotransaccion,estado',
                'provincias:id,nombre',
            ])
            ->orderBy('pagoproveedor_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryPortalBase(int $proveedorId, array $filtros): Builder
    {
        $query = $this->model->query()
            ->where('proveedor_id', $proveedorId);

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query);

        if (! empty($filtros['empresa_id'])) {
            $query->where('empresa_id', (int) $filtros['empresa_id']);
        }

        $estadoEspecifico = trim((string) ($filtros['estadoordencompra'] ?? ''));
        if ($estadoEspecifico !== '' && OrdencompraEstados::esNombreValido($estadoEspecifico)) {
            $query->where('estadoordencompra', $estadoEspecifico);
        } else {
            $grupo = $filtros['grupo_estado'] ?? PortalProveedorOrdencompraListadoFiltros::GRUPO_ACTIVAS;
            match ($grupo) {
                PortalProveedorOrdencompraListadoFiltros::GRUPO_CERRADAS => $query->where(
                    'estadoordencompra',
                    OrdencompraEstados::CERRADA
                ),
                PortalProveedorOrdencompraListadoFiltros::GRUPO_TODAS => null,
                default => $query->whereIn(
                    'estadoordencompra',
                    PortalProveedorOrdencompraListadoFiltros::estadosActivas()
                ),
            };
        }

        $numero = trim((string) ($filtros['numero'] ?? ''));
        if ($numero !== '') {
            $query->where('numeroordencompra', 'like', '%'.$numero.'%');
        }

        if (! empty($filtros['fecha_desde'])) {
            $query->whereDate('fecha', '>=', $filtros['fecha_desde']);
        }
        if (! empty($filtros['fecha_hasta'])) {
            $query->whereDate('fecha', '<=', $filtros['fecha_hasta']);
        }

        return $query;
    }

    private function enriquecerFilasPortal(Collection $filas): void
    {
        if ($filas->isEmpty()) {
            return;
        }

        $ids = $filas->pluck('id')->map(static fn ($id) => (int) $id)->filter()->all();

        $facturadoPorOc = Comprobante_Proveedor::query()
            ->selectRaw('ordencompra_id, COUNT(*) as cant, COALESCE(SUM(total), 0) as monto')
            ->whereIn('ordencompra_id', $ids)
            ->whereIn('estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles())
            ->groupBy('ordencompra_id')
            ->get()
            ->keyBy('ordencompra_id');

        $pagosPorOc = $this->contarPagosPorOrdencompra($ids);
        $precargasPorNumero = $this->contarPrecargasPorNumerosOc(
            $filas->pluck('numeroordencompra')->map(static fn ($n) => (string) $n)->all(),
            (int) ($filas->first()->proveedor_id ?? 0)
        );

        foreach ($filas as $row) {
            $totales = OrdencompraTotalesCabecera::sumaLineasEnMonedaReferencia($row->ordencompra_articulos ?? []);
            $row->monto_lineas = $totales['monto'];
            $row->monedacabecera_abreviatura = $totales['monedacabecera_abreviatura'];

            $agg = $facturadoPorOc->get((int) $row->id);
            $row->facturas_count = (int) ($agg->cant ?? $row->facturas_count ?? 0);
            $row->monto_facturado = (float) ($agg->monto ?? 0);
            $row->pagos_count = (int) ($pagosPorOc[(int) $row->id] ?? 0);
            $nro = (string) $row->numeroordencompra;
            $row->precargas_count = (int) ($precargasPorNumero[$nro] ?? $precargasPorNumero[ltrim($nro, '0')] ?? 0);
            $row->nombreempresa = $row->empresas->nombre ?? '';
        }
    }

    /**
     * @param  list<string>  $numeros
     * @return array<string, int>
     */
    private function contarPrecargasPorNumerosOc(array $numeros, int $proveedorId): array
    {
        $numeros = array_values(array_unique(array_filter($numeros)));
        if ($numeros === [] || $proveedorId <= 0) {
            return [];
        }

        $filas = Precarga_Comprobante_Proveedor::query()
            ->where('proveedor_id', $proveedorId)
            ->whereIn('numeroordencompra', $numeros)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('comprobante_proveedor')
                    ->whereColumn('comprobante_proveedor.precarga_comprobante_proveedor_id', 'precarga_comprobante_proveedor.id');
            })
            ->selectRaw('numeroordencompra, COUNT(*) as cant')
            ->groupBy('numeroordencompra')
            ->get();

        $out = [];
        foreach ($filas as $f) {
            $out[(string) $f->numeroordencompra] = (int) $f->cant;
        }

        return $out;
    }

    /**
     * @param  list<int>  $ordencompraIds
     * @return array<int, int>
     */
    private function contarPagosPorOrdencompra(array $ordencompraIds): array
    {
        if ($ordencompraIds === []) {
            return [];
        }

        $filas = DB::table('comprobante_proveedor as cp')
            ->join('proveedor_cuentacorriente as cc', 'cc.comprobante_proveedor_id', '=', 'cp.id')
            ->join('pagoproveedor_comprobante as ppc', 'ppc.proveedor_cuentacorriente_id', '=', 'cc.id')
            ->join('pagoproveedor as pp', 'pp.id', '=', 'ppc.pagoproveedor_id')
            ->whereIn('cp.ordencompra_id', $ordencompraIds)
            ->whereIn('cp.estado', PortalProveedorOrdencompraListadoFiltros::estadosFacturaVisibles())
            ->whereIn('pp.estado', PortalProveedorPagosListadoFiltros::estadosVisiblesPortal())
            ->selectRaw('cp.ordencompra_id, COUNT(DISTINCT pp.id) as cant')
            ->groupBy('cp.ordencompra_id')
            ->get();

        $out = [];
        foreach ($filas as $f) {
            $out[(int) $f->ordencompra_id] = (int) $f->cant;
        }

        return $out;
    }

    private function adjuntarPagosAFacturasPortal(Collection $facturas): void
    {
        if ($facturas->isEmpty()) {
            foreach ($facturas as $f) {
                $f->setAttribute('portal_pagos', collect());
                $f->setAttribute('total_pagado_portal', 0.0);
                $f->setAttribute('saldo_portal', (float) ($f->total ?? 0));
            }

            return;
        }

        $facturaIds = $facturas->pluck('id')->all();
        $ctPorFactura = Proveedor_Cuentacorriente::query()
            ->whereIn('comprobante_proveedor_id', $facturaIds)
            ->get(['id', 'comprobante_proveedor_id'])
            ->groupBy('comprobante_proveedor_id');

        $ctIds = $ctPorFactura->flatten(1)->pluck('id')->all();

        $aplicaciones = collect();
        if ($ctIds !== []) {
            $aplicaciones = Pagoproveedor_Comprobante::query()
                ->whereIn('proveedor_cuentacorriente_id', $ctIds)
                ->with([
                    'pagoproveedores:id,empresa_id,proveedor_id,fecha,tipocomprobante,letra,sucursal,numerotransaccion,monto,moneda_id,estado',
                    'pagoproveedores.monedas:id,abreviatura',
                    'monedas:id,abreviatura',
                ])
                ->get()
                ->filter(static function ($apl) {
                    $pago = $apl->pagoproveedores;
                    if ($pago === null) {
                        return false;
                    }

                    return in_array($pago->estado, PortalProveedorPagosListadoFiltros::estadosVisiblesPortal(), true);
                })
                ->groupBy('proveedor_cuentacorriente_id');
        }

        foreach ($facturas as $factura) {
            $cts = $ctPorFactura->get($factura->id, collect());
            $pagosUnicos = collect();
            $totalPagado = 0.0;

            foreach ($cts as $ct) {
                foreach ($aplicaciones->get($ct->id, collect()) as $apl) {
                    $pago = $apl->pagoproveedores;
                    if ($pago === null) {
                        continue;
                    }
                    $totalPagado += (float) $apl->montoaplicado;
                    if (! $pagosUnicos->has($pago->id)) {
                        $pago->setAttribute('monto_aplicado_a_factura', (float) $apl->montoaplicado);
                        $pagosUnicos->put($pago->id, $pago);
                    } else {
                        $existente = $pagosUnicos->get($pago->id);
                        $existente->setAttribute(
                            'monto_aplicado_a_factura',
                            (float) $existente->monto_aplicado_a_factura + (float) $apl->montoaplicado
                        );
                    }
                }
            }

            // Fallback por cuotas si aún no hay CT
            if ($pagosUnicos->isEmpty()) {
                $totalPagado = (float) $factura->comprobante_proveedor_cuotas->sum('total_pagado');
            }

            $factura->setAttribute('portal_pagos', $pagosUnicos->values());
            $factura->setAttribute('total_pagado_portal', $totalPagado);
            $factura->setAttribute(
                'saldo_portal',
                max(0.0, (float) ($factura->total ?? 0) - $totalPagado)
            );
            $factura->setAttribute(
                'etiqueta_factura',
                PortalProveedorOrdencompraListadoFiltros::etiquetaFactura($factura)
            );
        }
    }

    private function assertEmpresaPortalPermitida(int $empresaId): void
    {
        if ($empresaId <= 0) {
            return;
        }
        if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            throw new ModelNotFoundException('Orden de compra no disponible para este usuario.');
        }
    }
}
