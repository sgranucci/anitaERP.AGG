<?php

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\ArticuloExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionArticulo;
use App\Mail\Stock\AltaArticulo;
use App\Models\Configuracion\Impuesto;
use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Cuentacontable;
use App\Models\Stock\Articulo_Estado;
use App\Models\Stock\Caja;
use App\Models\Stock\Capacidad;
use App\Models\Stock\Categoria;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Depmae;
use App\Models\Stock\Linea;
use App\Models\Stock\Mventa;
use App\Models\Stock\Precio;
use App\Models\Stock\Subcategoria;
use App\Models\Stock\Tipoarticulo;
use App\Models\Stock\Tipoliquido;
use App\Models\Stock\Tipoproducto;
use App\Models\Stock\Unidadmedida;
use App\Models\Stock\Usoarticulo;
use App\Models\Ventas\Canal;
use App\Support\Ventas\ClienteArticuloSuspendidoSupport;
use App\Repositories\Compras\CondicionentregaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\OficinacompraRepositoryInterface;
use App\Repositories\Configuracion\PeriodicidadcompraRepositoryInterface;
use App\Repositories\Configuracion\SeteoModeloetiquetaRepositoryInterface;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Stock\Articulo_ArchivoRepositoryInterface;
use App\Repositories\Stock\Articulo_CajaRepositoryInterface;
use App\Repositories\Stock\Articulo_CostoRepositoryInterface;
use App\Repositories\Stock\Articulo_CuentacontableRepositoryInterface;
use App\Repositories\Stock\Articulo_EstadoRepositoryInterface;
use App\Repositories\Stock\Articulo_ProveedorRepositoryInterface;
use App\Repositories\Stock\ArticuloRepositoryInterface;
use App\Repositories\Ventas\DescuentoventaRepositoryInterface;
use App\Services\Stock\ArticuloAnitaSyncService;
use App\Services\Stock\ArticuloParteUnicaService;
use App\Services\Stock\PrecioService;
use App\Support\Logistica\ArticuloCatalogoLogisticaSupport;
use App\Support\Compras\ArticuloProveedorMatchSupport;
use App\Support\Compras\ArticuloProveedorOperativoSupport;
use App\Support\Compras\ArticuloProveedorPrecioListaSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\SeteoSalidaProgramaSupport;
use App\Support\Database\DbContencionSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Stock\ArticuloAnitaAbmSupport;
use App\Support\Stock\ArticuloConsultaDesdeModal;
use App\Support\Stock\ArticuloDatoImportacionSupport;
use App\Support\Compras\ArticuloSkuCompraAggSupport;
use App\Support\Compras\RequisicionArticuloCatalogoSupport;
use App\Support\Compras\ArticuloCentrocostoCuentaSupport;
use App\Support\Compras\RequisicionCapexCuentaPuenteSupport;
use App\Support\Stock\ArticuloCuentaCompraGastoSupport;
use App\Support\Stock\ArticuloEstadoCanalSupport;
use App\Support\Stock\ArticuloEtiquetaNpuRangoSupport;
use App\Support\Stock\ArticuloEtiquetaNpuSupport;
use App\Support\Stock\ArticuloEtiquetaZplSupport;
use App\Support\Stock\ArticuloKardexCombinacionSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\ArticuloMarketplaceGrillaSupport;
use App\Support\Stock\ArticuloProveedorCodigoEnUsoSupport;
use App\Support\Stock\ArticuloListadoColumnas;
use App\Support\Stock\ArticuloListadoCuentasSupport;
use App\Support\Stock\ArticuloListadoFiltros;
use App\Support\Stock\ArticuloListadoPreferenciasUsuario;
use App\Support\Stock\ArticuloProveedorLineasSupport;
use App\Support\Stock\ArticuloSaldosDepositoSupport;
use App\Support\Stock\ArticuloSimilaresDescripcionSupport;
use App\Support\Stock\ArticuloStkleyAnitaBridgeSupport;
use App\Support\Stock\ArticuloUltimoCreatePrefill;
use App\Support\Stock\MovimientosArticuloDepositoSupport;
use App\Support\Stock\PrecioListaVigenteSupport;
use App\Support\Stock\RecepcionProveedorParteUnicaSupport;
use App\Support\Stock\TransferenciaMercaderiaRepararCostosSupport;
use App\Models\Configuracion\Modeloetiqueta;
use App\Models\Stock\Talle;
use Auth;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use App\Support\Listado\RecuerdaFiltrosListado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mail;

class ArticuloController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_articulo';

    private $articuloRepository;

    private $articulo_cajaRepository;

    private $articulo_costoRepository;

    private $articulo_estadoRepository;

    private $articulo_archivoRepository;

    private $articulo_cuentacontableRepository;

    private $articulo_proveedorRepository;

    private $cuentacontableRepository;

    private $empresaRepository;

    private $descuentoventaRepository;

    private $oficinacompraRepository;

    private $condicionentregaRepository;

    private $peridicidadcompraRepository;

    private $seteoModeloetiquetaRepository;

    private $seteosalidaRepository;

    protected $precioService;

    private ArticuloAnitaSyncService $articuloAnitaSyncService;

    public function __construct(Articulo_CajaRepositoryInterface $articulo_cajaRepository,
        Articulo_CostoRepositoryInterface $articulo_costoRepository,
        Articulo_EstadoRepositoryInterface $articulo_estadoRepository,
        Articulo_ArchivoRepositoryInterface $articulo_archivoRepository,
        Articulo_CuentacontableRepositoryInterface $articulo_cuentacontableRepository,
        Articulo_ProveedorRepositoryInterface $articulo_proveedorRepository,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        ArticuloRepositoryInterface $articuloRepository,
        OficinacompraRepositoryInterface $oficinacompraRepository,
        PeriodicidadcompraRepositoryInterface $periodicidadcompraRepository,
        CondicionentregaRepositoryInterface $condicionentregaRepository,
        DescuentoventaRepositoryInterface $descuentoventarepository,
        EmpresaRepositoryInterface $empresaRepository,
        SeteoModeloetiquetaRepositoryInterface $seteoModeloetiquetaRepository,
        SeteosalidaRepositoryInterface $seteosalidarepository,
        PrecioService $precioservice,
        ArticuloAnitaSyncService $articuloAnitaSyncService)
    {
        $this->articulo_cajaRepository = $articulo_cajaRepository;
        $this->articulo_costoRepository = $articulo_costoRepository;
        $this->articulo_estadoRepository = $articulo_estadoRepository;
        $this->articulo_archivoRepository = $articulo_archivoRepository;
        $this->articulo_cuentacontableRepository = $articulo_cuentacontableRepository;
        $this->articulo_proveedorRepository = $articulo_proveedorRepository;
        $this->cuentacontableRepository = $cuentacontableRepository;
        $this->articuloRepository = $articuloRepository;
        $this->oficinacompraRepository = $oficinacompraRepository;
        $this->condicionentregaRepository = $condicionentregaRepository;
        $this->periodicidadcompraRepository = $periodicidadcompraRepository;
        $this->descuentoventaRepository = $descuentoventarepository;
        $this->empresaRepository = $empresaRepository;
        $this->seteoModeloetiquetaRepository = $seteoModeloetiquetaRepository;
        $this->seteoSalidaRepository = $seteosalidarepository;
        $this->precioService = $precioservice;
        $this->articuloAnitaSyncService = $articuloAnitaSyncService;
    }

    /**
     * Importación desde Anita (stkmae). Puede superar el timeout del proxy (504);
     * en ese caso usar: php artisan articulo:sincronizar-anita
     */
    public function sincronizarDesdeAnita(Request $request)
    {
        can('actualizar-articulos');

        if (! $request->isMethod('post')) {
            abort(405);
        }

        if (! ArticuloAnitaAbmSupport::habilitado()) {
            return redirect()->route('articulo')->with('mensaje', 'En Crown el ABM de artículos no sincroniza con Anita.');
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');
        set_time_limit(0);
        ignore_user_abort(true);

        try {
            $ret = $this->articuloAnitaSyncService->sincronizarDesdeAnita();
            $msg = 'Sincronización desde Anita: '.$ret['en_anita'].' códigos en Anita, '
                .$ret['importados'].' altas ejecutadas, '.$ret['omitidos_ya_en_erp'].' ya existían en el ERP.';
            if (! empty($ret['advertencias'])) {
                $msg .= ' '.implode(' ', array_slice($ret['advertencias'], 0, 8));
            }

            return redirect()->route('articulo')->with('mensaje', $msg);
        } catch (\Throwable $e) {
            Log::warning('Articulo sincronizarDesdeAnita: '.$e->getMessage(), ['exception' => $e]);

            return redirect()->route('articulo')->with('errores', [
                'No se completó la sincronización desde Anita. Si el error fue por tiempo de espera (504), ejecute en el servidor: php artisan articulo:sincronizar-anita — Detalle: '.$e->getMessage(),
            ]);
        }
    }

    public function index(Request $request)
    {
        can('listar-articulos');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'articulo', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(ArticuloListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar');
        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                ArticuloListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->boolean('limpiar_filtros')
            && ! $request->has('filtro_estado')
            && ! $request->has('filtro_canal')
            && ! $request->has('empresa_id')
            && ! $request->has('empresa_todas')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(ArticuloListadoColumnas::RECURSO, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol(ArticuloListadoColumnas::RECURSO, (int) session('rol_id'));
        }

        $filtros = ListadoVistaSupport::prepararQbeContraVista(
            $this->resolverFiltrosListado($request),
            $request
        );
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = ArticuloListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            ArticuloListadoFiltros::camposOrdenables()
        );
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            ListadoVistaSupport::recordarOrdenYAgrupar(
                $vistaActiva,
                $filtros['sort'] ?? [],
                $filtros['agrupar'] ?? []
            );
        }
        if ($request->boolean('quitar_orden')) {
            $filtros['sort'] = [];
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar(
                    $vistaActiva,
                    [],
                    $filtros['agrupar'] ?? []
                );
            }
            $params = ArticuloListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif ($forzarEstandar) {
                $params['vista_estandar'] = 1;
            }

            return redirect()
                ->route('articulo', $params)
                ->with('mensaje', 'Se quitó el orden de la grilla.');
        }

        $empresa_query = ArticuloListadoFiltros::filtroEmpresaActivo()
            ? $this->empresaRepository->allFiltrado()
            : collect();

        $catalogo = ArticuloListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ArticuloListadoColumnas::RECURSO,
            $catalogo
        );
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = ArticuloListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = ArticuloListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        if (! ArticuloListadoFiltros::filtroCanalActivo()) {
            $columnasVisibles = array_values(array_filter($columnasVisibles, static fn ($key) => $key !== 'canal'));
        }
        if (! ArticuloListadoFiltros::filtroEmpresaActivo() || $empresa_query->count() <= 1) {
            $columnasVisibles = array_values(array_filter($columnasVisibles, static fn ($key) => $key !== 'empresa'));
        }
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);
        $filtros = ArticuloListadoCuentasSupport::marcarColumnas($filtros, $columnasVisibles);

        $articulos = $this->articuloRepository->leeArticulo($filtros, true);

        if (
            $articulos->isEmpty()
            && config('app.anita_sync_articulo_index')
            && ArticuloAnitaAbmSupport::habilitado()
            && ! ArticuloListadoFiltros::tieneCriteriosAplicados($filtros)
        ) {
            $Articulo = new Articulo;
            $Articulo->sincronizarConAnita();

            $articulos = $this->articuloRepository->leeArticulo($filtros, true);
        }

        $saldosDeposito = in_array('saldo', $columnasVisibles, true)
            ? ArticuloSaldosDepositoSupport::saldosDepositoEntrega($articulos)
            : [];

        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], ArticuloListadoFiltros::camposOrdenables()) !== []) {
            $cortes = $this->articuloRepository->cortesArticulo($filtros);
        }

        $camposFiltro = ArticuloListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }
        $filtrosQuery = ArticuloListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));
        unset($filtros['_columnas']);
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        $filtrosQuery = $this->recordarFiltrosListadoSiCorresponde($request, $filtrosQuery);

        return view('stock.articulo.index', [
            'articulos' => $articulos,
            'busqueda' => $filtros['busqueda'],
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'empresa_query' => $empresa_query,
            'canalesFiltro' => ArticuloListadoFiltros::filtroCanalActivo()
                ? Canal::query()->where('activo', true)->orderBy('nombre')->get(['id', 'codigo', 'nombre'])
                : collect(),
            'saldosDeposito' => $saldosDeposito,
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'vistasListado' => $vistas,
            'vistaActiva' => $vistaActiva,
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'cortes' => $cortes,
            'graficoSeries' => ($graficoSeries = ListadoVisualSupport::seriesDeConsulta(
                $filtros,
                ArticuloListadoFiltros::camposOrdenables(),
                $etiquetas,
                fn (array $para): array => $this->articuloRepository->cortesArticulo($para)
            )),
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
            'rolesVista' => ListadoVisualSupport::rolesParaInstalacion(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolverFiltrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = null;
        if (ArticuloListadoFiltros::filtroEmpresaActivo()) {
            $empresaDefault = optional($this->empresaRepository->allFiltrado()->first())->id;
            $empresaDefault = $empresaDefault ? (int) $empresaDefault : null;
        }

        return ArticuloListadoFiltros::resolverDesdeRequest($request, $busquedaRuta, $empresaDefault);
    }

    public function apiSaldosDeposito(Request $request): \Illuminate\Http\JsonResponse
    {
        if (! ArticuloSaldosDepositoSupport::puedeConsultar()) {
            abort(403, 'No tiene permisos para consultar saldos de stock.');
        }

        $articuloId = (int) $request->query('articulo_id', 0);
        if ($articuloId <= 0) {
            return response()->json(['error' => 'Artículo inválido.'], 422);
        }

        $empresaId = (int) $request->query('empresa_id', 0);
        $empresaId = $empresaId > 0 ? $empresaId : null;

        if ($empresaId !== null && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403, 'Empresa no autorizada.');
        }

        try {
            $datos = ArticuloSaldosDepositoSupport::listadoPorArticulo($articuloId, $empresaId);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($datos);
    }

    public function apiPreviewRecalcularTransferenciasFormula(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        if (! TransferenciaMercaderiaRepararCostosSupport::puedeRecalcularDesdeArticulo()) {
            abort(403, 'No tiene permisos para recalcular transferencias a fórmulas.');
        }

        $articuloId = (int) $id;
        if ($articuloId <= 0) {
            return response()->json(['error' => 'Artículo inválido.'], 422);
        }

        try {
            $datos = TransferenciaMercaderiaRepararCostosSupport::previewPorArticulo($articuloId, [
                'modo' => (string) $request->input('modo', 'ultima'),
                'fecha_desde' => $request->input('fecha_desde'),
                'fecha_hasta' => $request->input('fecha_hasta'),
                'coeficiente' => $request->input('coeficiente'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($datos);
    }

    public function apiAplicarRecalcularTransferenciasFormula(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        if (! TransferenciaMercaderiaRepararCostosSupport::puedeRecalcularDesdeArticulo()) {
            abort(403, 'No tiene permisos para recalcular transferencias a fórmulas.');
        }

        $articuloId = (int) $id;
        if ($articuloId <= 0) {
            return response()->json(['error' => 'Artículo inválido.'], 422);
        }

        $lineaIds = $request->input('linea_ids', []);
        if (! is_array($lineaIds)) {
            $lineaIds = [];
        }

        try {
            $datos = TransferenciaMercaderiaRepararCostosSupport::aplicarPorArticulo($articuloId, [
                'modo' => (string) $request->input('modo', 'ultima'),
                'fecha_desde' => $request->input('fecha_desde'),
                'fecha_hasta' => $request->input('fecha_hasta'),
                'coeficiente' => $request->input('coeficiente'),
                'linea_ids' => $lineaIds,
                'solo_con_cambio' => filter_var($request->input('solo_con_cambio', true), FILTER_VALIDATE_BOOLEAN),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($datos);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-articulos');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->resolverFiltrosListado($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_values(array_filter(array_map('trim', explode(',', $columnasRequest))));
        }
        $columnasVisibles = ArticuloListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $filtros = ArticuloListadoCuentasSupport::marcarColumnas($filtros, $columnasVisibles);
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ArticuloListadoColumnas::RECURSO,
            ArticuloListadoColumnas::catalogoActivo()
        );

        switch ($formato) {
            case 'PDF':
                $articulos = $this->articuloRepository->leeArticulo($filtros, false);
                $view = \View::make('stock.articulo.listado', [
                    'articulos' => $articulos,
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                    'filtros' => $filtros,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_articulo.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Listado de artículos',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return (new ArticuloExport($this->articuloRepository))
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('articulo.xlsx');

            case 'CSV':
                return (new ArticuloExport($this->articuloRepository))
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('articulo.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('articulo', ArticuloListadoFiltros::paraQueryString($filtros));
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-articulos');

        $filtros = $this->resolverFiltrosListado($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = ArticuloListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $filtros = ArticuloListadoCuentasSupport::marcarColumnas(
            $filtros,
            ListadoGrillaConfigSupport::keysVisibles($layout)
        );
        $page = $this->articuloRepository->leeArticulo($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            ArticuloListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            ArticuloListadoFiltros::camposOrdenables()
        );
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== [] ? $this->articuloRepository->cortesArticulo($filtrosCortes) : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => ArticuloListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-articulos');

        $filtros = $this->resolverFiltrosListado($request);
        $layout = ArticuloListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vista = ListadoVistaSupport::guardar(
            ArticuloListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'qbe' => $filtros['qbe'] ?? [],
                'sort' => $filtros['sort'] ?? [],
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista = ListadoLienzoSupport::normalizar(
                    $request->input('graficos'),
                    $request->input('grafico'),
                    $request->exists('graficos'),
                    ArticuloListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
                'formato' => ListadoVisualSupport::normalizarFormato($request->input('formato'), ArticuloListadoFiltros::camposOrdenables()),
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('articulo', ArticuloListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, ArticuloListadoColumnas::RECURSO);
        $qs = ArticuloListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('articulo', $qs)->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-articulos');
        $ok = ListadoVistaSupport::eliminar($id, ArticuloListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('articulo', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-articulos');
        $layout = ArticuloListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, ArticuloListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            ArticuloListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = $this->resolverFiltrosListado($request);
        $qs = ArticuloListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('articulo', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-articulos');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            ArticuloListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(ArticuloListadoColumnas::catalogoActivo())
        );
        $qs = ArticuloListadoFiltros::paraQueryString($this->resolverFiltrosListado($request));

        return redirect()->route('articulo', $qs)->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function limpiafiltro(Request $request)
    {
        session()->forget('filtros');

        return json_encode(['ok']);
    }

    // Consulta productos desde QR de etiquetas

    public function consultaProducto($sku)
    {

        // $articulo = Articulo::where("sku",$sku)->first();
        // $combinacion = '';
        // if ($articulo)
        // {
        // $combinacion = Combinacion::where("articulo_id",$articulo->id)->where("estado",'A')->get();

        // return view("stock.product.consultaproducto",compact('articulo', 'combinacion'));
        // }

        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

        $_fecha = Carbon::now();
        $fecha_hoy = \Carbon\Carbon::parse($_fecha)->format('d/m/Y');

        $combinacion = Combinacion::select(
            'combinacion.codigo as codigo',
            'combinacion.nombre as nombre',
            'articulo.id as articulo_id',
            'articulo.sku as sku',
            'articulo.descripcion as descripcion',
            'articulo.mventa_id as marca',
            'numeracion.nombre as numeracion',
            'material.nombre as material',
            'forro.nombre as forro',
            'compfondo.nombre as fondo',
            'combinacion.foto as foto',
            'linea.nombre as linea',
            'articulo.linea_id as linea_id',
            'p1.nombre as nombrelista1',
            'p2.nombre as nombrelista2',
            'p3.nombre as nombrelista3',
            'p4.nombre as nombrelista4',
        )
            ->leftJoin('articulo', 'combinacion.articulo_id', 'articulo.id')
            ->leftJoin('linea', 'linea.id', 'articulo.linea_id')
            ->leftJoin('numeracion', 'numeracion.id', 'linea.numeracion_id')
            ->leftJoin('material', 'material.id', 'articulo.material_id')
            ->leftJoin('forro', 'forro.id', 'articulo.forro_id')
            ->leftJoin('compfondo', 'compfondo.id', 'articulo.compfondo_id')
            ->leftJoin('listaprecio as p1', function ($joinp1) {
                $joinp1->where('p1.id', '1');
            })
            ->leftJoin('listaprecio as p2', function ($joinp2) {
                $joinp2->where('p2.id', '2');
            })
            ->leftJoin('listaprecio as p3', function ($joinp3) {
                $joinp3->where('p3.id', '3');
            })
            ->leftJoin('listaprecio as p4', function ($joinp4) {
                $joinp4->where('p4.id', '6');
            })
            ->orderBy('linea', 'asc')
            ->orderBy('articulo.sku', 'asc')
            ->where(
                \App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                ),
                'A'
            )
            ->where('articulo.sku', $sku)
            ->get();

        $combinacion = $combinacion->groupBy(function ($linea) {
            return $linea->linea;
        })->all();

        if (count($combinacion) > 0) {
            foreach ($combinacion as $linea) {
                $items = collect();

                foreach ($linea as $item) {
                    $nombre_pdf = $item->linea;
                    $linea_id = $item->linea_id;
                    $tiponumeracion = Linea::select('tiponumeracion_id')->where('id', $linea_id)->first();

                    // Asigna precio por vigencia
                    $precios = $this->precioService->
                        asignaPrecioPorTipoNumeracion($item->articulo_id,
                            $tiponumeracion->tiponumeracion_id,
                            $_fecha);

                    // Asigna precio por vigencia
                    $item->precio4 = 0;
                    foreach ($precios as $precio) {
                        if ($precio['listaprecio_id'] == 1) {
                            $item->precio1 = $precio['precio'];
                        }
                        if ($precio['listaprecio_id'] == 2) {
                            $item->precio2 = $precio['precio'];
                        }
                        if ($precio['listaprecio_id'] == 3) {
                            $item->precio3 = $precio['precio'];
                        }
                        if ($precio['listaprecio_id'] >= 4) {
                            $item->precio1 = $precio['precio'];
                        }
                    }
                    $items->push($item);
                }
                $modulos = Linea::select('linea.id',
                    'linea.nombre as nombre',
                    'modulo_talle.modulo_id as modulo_id',
                    'modulo.nombre as modulo_nombre',
                    'modulo_talle.talle_id as talle_id',
                    'talle.nombre as talle',
                    'modulo_talle.cantidad as cantidad')
                    ->where('linea.id', $linea_id)
                    ->leftJoin('linea_modulo', 'linea_modulo.linea_id', '=', 'linea.id')
                    ->leftJoin('modulo_talle', 'modulo_talle.modulo_id', '=', 'linea_modulo.modulo_id')
                    ->leftJoin('modulo', 'modulo.id', '=', 'linea_modulo.modulo_id')
                    ->leftJoin('talle', 'talle.id', '=', 'modulo_talle.talle_id')->get();

                $modulos = $modulos->groupBy(function ($modulo) {
                    return $modulo->modulo_nombre;
                })->all();

                return view('exports.stock.catalogo', compact('items', 'modulos'));
            }
        }
    }

    // Lista etiqueta QR

    public function consultarNpuEtiqueta(Request $request, int $id)
    {
        can('imprimir-articulos-qr');

        $articulo = Articulo::query()->findOrFail($id);
        if (! RecepcionProveedorParteUnicaSupport::articuloManejaParteUnica($articulo)) {
            return response()->json(['mensaje' => 'El artículo no lleva número de parte única.'], 422);
        }

        [$npuDesde, $npuHasta] = $this->npuEtiquetaEntradaDesdeRequest($request);
        $sinCriterio = trim($npuDesde) === '' && trim($npuHasta) === '';

        try {
            if ($sinCriterio) {
                $pagina = ArticuloEtiquetaNpuRangoSupport::consultaPaginada(
                    $id,
                    (int) $request->query('page', 1),
                );
                $npus = $pagina['npus'];
                $cantidad = $pagina['total'];
                $criterio = ArticuloEtiquetaNpuRangoSupport::formatearCriterio($npuDesde, $npuHasta);
                $imprimirUrl = null;
                $datos = null;

                return response()->json([
                    'ok' => true,
                    'datos' => $datos,
                    'cantidad' => $cantidad,
                    'criterio' => $criterio,
                    'npus' => $npus,
                    'listado' => true,
                    'page' => $pagina['page'],
                    'last_page' => $pagina['last_page'],
                    'per_page' => $pagina['per_page'],
                    'imprimir_url' => $imprimirUrl,
                ]);
            }

            $npus = ArticuloEtiquetaNpuRangoSupport::resolverCriterioConsulta($id, $npuDesde, $npuHasta);
        } catch (\Throwable $e) {
            return response()->json(['mensaje' => $e->getMessage()], 422);
        }

        $criterio = ArticuloEtiquetaNpuRangoSupport::formatearCriterio($npuDesde, $npuHasta);
        $cantidad = count($npus);

        $datos = null;
        if ($cantidad === 1) {
            try {
                $datos = ArticuloEtiquetaNpuSupport::resolver($id, $npus[0]);
            } catch (\Throwable $e) {
                return response()->json(['mensaje' => $e->getMessage()], 422);
            }
        }

        $imprimirUrl = null;
        if ($cantidad > 0) {
            try {
                ArticuloEtiquetaNpuRangoSupport::resolverParaImpresion($id, $npuDesde, $npuHasta);
                $imprimirUrl = $this->npuEtiquetaImprimirUrl($id, $npuDesde, $npuHasta);
            } catch (\Throwable $e) {
                return response()->json([
                    'ok' => true,
                    'datos' => $datos,
                    'cantidad' => $cantidad,
                    'criterio' => $criterio,
                    'npus' => $npus,
                    'listado' => false,
                    'imprimir_url' => null,
                    'mensaje_impresion' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'ok' => true,
            'datos' => $datos,
            'cantidad' => $cantidad,
            'criterio' => $criterio,
            'npus' => $npus,
            'listado' => false,
            'imprimir_url' => $imprimirUrl,
        ]);
    }

    public function download(Request $request, $id)
    {
        can('imprimir-articulos-qr');

        $articulo = Articulo::query()->findOrFail($id);

        $npusEtiqueta = [];
        $cantidadEtiquetas = 1;

        if (RecepcionProveedorParteUnicaSupport::articuloManejaParteUnica($articulo)) {
            [$npuDesde, $npuHasta] = $this->npuEtiquetaEntradaDesdeRequest($request);

            if (trim($npuDesde) === '' && trim($npuHasta) === '') {
                return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                    'Indique el NPU, lista o rango a imprimir.',
                ]);
            }

            try {
                $npusEtiqueta = ArticuloEtiquetaNpuRangoSupport::resolverParaImpresion((int) $id, $npuDesde, $npuHasta);
            } catch (\Throwable $e) {
                return $this->responderImpresionEtiquetaArticulo($request, false, '', [$e->getMessage()]);
            }
        } else {
            $cantidadEtiquetas = $this->cantidadEtiquetaDesdeRequest($request);
            if ($cantidadEtiquetas === null) {
                return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                    'Indique una cantidad válida de etiquetas (entero entre 1 y '.ArticuloEtiquetaNpuRangoSupport::MAX_ETIQUETAS.').',
                ]);
            }
        }

        $combinacionId = (int) $request->query('combinacion_id', 0);
        $talleId = (int) $request->query('talle_id', 0);
        $modeloEtiquetaId = (int) $request->query('modeloetiqueta_id', 0);
        $datosCombinacion = null;
        if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli() && ($combinacionId > 0 || $talleId > 0)) {
            $datosCombinacion = $this->resolverDatosEtiquetaCombinacion($articulo, $combinacionId, $talleId);
            if (isset($datosCombinacion['error'])) {
                return $this->responderImpresionEtiquetaArticulo($request, false, '', [$datosCombinacion['error']]);
            }
        }

        // Arma nombre de archivo
        $nombreEtiqueta = 'tmp/eti-'.Str::random(10).'.txt';

        $usuario_id = Auth()->id();
        $modeloetiqueta = null;
        if ($modeloEtiquetaId > 0 && \App\Support\Configuracion\EntornoEmpresaSupport::esFerli()) {
            $modeloDirecto = Modeloetiqueta::query()->find($modeloEtiquetaId);
            if ($modeloDirecto && (string) $modeloDirecto->estado === 'A') {
                $modeloetiqueta = (object) ['modeloetiquetas' => $modeloDirecto];
            }
        }
        if (! $modeloetiqueta) {
            $modeloetiqueta = $this->seteoModeloetiquetaRepository->buscaSeteoModeloetiqueta(
                $usuario_id,
                SeteoSalidaProgramaSupport::STOCK_ARTICULO
            );
        }

        if (! $modeloetiqueta || ! $modeloetiqueta->modeloetiquetas) {
            return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                'No hay modelo de etiqueta configurado. Use «Configura etiqueta» o el diseñador de etiquetas.',
            ]);
        }

        $plantillaEtiqueta = $modeloetiqueta->modeloetiquetas->codigoetiqueta;
        $etiqueta = '';

        if ($npusEtiqueta === []) {
            for ($i = 0; $i < $cantidadEtiquetas; $i++) {
                $etiqueta .= $this->armarCodigoEtiquetaArticulo($plantillaEtiqueta, $articulo, null, $datosCombinacion);
            }
        } else {
            foreach ($npusEtiqueta as $numeroparte) {
                try {
                    $datosNpu = ArticuloEtiquetaNpuSupport::resolver((int) $id, $numeroparte);
                } catch (\Throwable $e) {
                    return $this->responderImpresionEtiquetaArticulo($request, false, '', [$e->getMessage()]);
                }

                $etiqueta .= $this->armarCodigoEtiquetaArticulo($plantillaEtiqueta, $articulo, $datosNpu, $datosCombinacion);
            }
        }

        Storage::disk('local')->put($nombreEtiqueta, $etiqueta);
        $path = Storage::path($nombreEtiqueta);

        $seteosalida = $this->seteoSalidaRepository->buscaSeteo($usuario_id, SeteoSalidaProgramaSupport::STOCK_ARTICULO);
        if (! $seteosalida || ! $seteosalida->salidas) {
            Storage::disk('local')->delete($nombreEtiqueta);

            return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                'No hay impresora configurada para artículos. Use «Configura salida» en el listado.',
            ]);
        }

        $comando = \App\Support\Ventas\NcjetdirectSalidaSupport::normalizarPlantilla(trim((string) $seteosalida->salidas->comando));
        if ($comando === '' || ! str_contains($comando, '%s')) {
            Storage::disk('local')->delete($nombreEtiqueta);

            return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                'El comando de la impresora configurada debe incluir %s (ruta del archivo de etiqueta).',
            ]);
        }

        $exitCode = 0;
        passthru(sprintf($comando, $path), $exitCode);

        Storage::disk('local')->delete($nombreEtiqueta);

        if ($exitCode !== 0) {
            return $this->responderImpresionEtiquetaArticulo($request, false, '', [
                'No se pudo enviar la etiqueta a la impresora. Verifique la cola CUPS y que el comando use impresión ZPL cruda (bin/imprimir-etiqueta-zebra.sh).',
            ]);
        }

        $totalImpresas = $npusEtiqueta !== [] ? count($npusEtiqueta) : $cantidadEtiquetas;
        $mensaje = $totalImpresas > 1
            ? 'Se imprimieron '.$totalImpresas.' etiquetas con éxito.'
            : 'El producto seleccionado se imprimió con éxito.';

        return $this->responderImpresionEtiquetaArticulo($request, true, $mensaje);
    }

    /**
     * Cantidad de etiquetas sin NPU (1–MAX_ETIQUETAS). null si el valor no es válido.
     */
    private function cantidadEtiquetaDesdeRequest(Request $request): ?int
    {
        $raw = trim((string) $request->query('cantidad', '1'));
        if ($raw === '' || ! preg_match('/^\d+$/', $raw)) {
            return null;
        }

        $cantidad = (int) $raw;
        if ($cantidad < 1 || $cantidad > ArticuloEtiquetaNpuRangoSupport::MAX_ETIQUETAS) {
            return null;
        }

        return $cantidad;
    }

    private function responderImpresionEtiquetaArticulo(Request $request, bool $ok, string $mensaje = '', array $errores = [])
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'ok' => $ok,
                'mensaje' => $mensaje,
                'errores' => $errores,
            ], $ok ? 200 : 422);
        }

        if (! $ok) {
            return redirect()->back()->with('errores', $errores);
        }

        return redirect()->back()->with('mensaje', $mensaje);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function npuEtiquetaEntradaDesdeRequest(Request $request): array
    {
        $desde = trim((string) $request->query('npu_desde', ''));
        $hasta = trim((string) $request->query('npu_hasta', ''));

        if ($desde === '' && $hasta === '') {
            $legacy = trim((string) $request->query('npu', ''));
            if ($legacy !== '') {
                $desde = $legacy;
            }
        }

        return ArticuloEtiquetaNpuRangoSupport::normalizarEntrada($desde, $hasta);
    }

    private function npuEtiquetaImprimirUrl(int $articuloId, string $desde, string $hasta): string
    {
        $query = array_filter([
            'npu_desde' => $desde !== '' ? $desde : null,
            'npu_hasta' => $hasta !== '' ? $hasta : null,
        ], fn ($v) => $v !== null && $v !== '');

        $path = 'stock/listar_etiqueta_articulo/'.$articuloId;
        if ($query !== []) {
            $path .= '?'.http_build_query($query);
        }

        return urlAppAbsoluta($path);
    }

    /**
     * @param  array<string, mixed>|null  $datosNpu
     * @param  array<string, mixed>|null  $datosCombinacion
     */
    private function armarCodigoEtiquetaArticulo(
        string $plantilla,
        Articulo $articulo,
        ?array $datosNpu,
        ?array $datosCombinacion = null
    ): string {
        $plantilla = ArticuloEtiquetaZplSupport::normalizarPlantilla($plantilla);

        $etiqueta = Str::replace('@sku@', $articulo->sku, $plantilla, caseSensitive: false);
        $etiqueta = Str::replace('@descripcion@', (string) ($articulo->descripcion ?? ''), $etiqueta, caseSensitive: false);

        if ($datosNpu !== null) {
            $etiqueta = Str::replace('@npu@', (string) $datosNpu['numeroparte'], $etiqueta, caseSensitive: false);
            $etiqueta = Str::replace('@codigoproveedor@', (string) $datosNpu['codigoproveedor'], $etiqueta, caseSensitive: false);
            $etiqueta = Str::replace('@numerorecepcion@', (string) $datosNpu['numerorecepcion'], $etiqueta, caseSensitive: false);
        } else {
            $etiqueta = Str::replace('@npu@', ' ', $etiqueta, caseSensitive: false);
            $etiqueta = Str::replace('@codigoproveedor@', ' ', $etiqueta, caseSensitive: false);
            $etiqueta = Str::replace('@numerorecepcion@', ' ', $etiqueta, caseSensitive: false);
        }

        $combCodigo = (string) ($datosCombinacion['combinacion_codigo'] ?? ' ');
        $combNombre = (string) ($datosCombinacion['combinacion_nombre'] ?? ' ');
        $talleNombre = (string) ($datosCombinacion['talle_nombre'] ?? ' ');
        $etiqueta = Str::replace('@combinacion@', $combCodigo !== '' ? $combCodigo : ' ', $etiqueta, caseSensitive: false);
        $etiqueta = Str::replace('@combinacion_nombre@', $combNombre !== '' ? $combNombre : ' ', $etiqueta, caseSensitive: false);
        $etiqueta = Str::replace('@talle@', $talleNombre !== '' ? $talleNombre : ' ', $etiqueta, caseSensitive: false);

        return ArticuloEtiquetaZplSupport::normalizarCodigoFinal($etiqueta);
    }

    /**
     * @return array{combinacion_codigo:string,combinacion_nombre:string,talle_nombre:string}|array{error:string}
     */
    private function resolverDatosEtiquetaCombinacion(Articulo $articulo, int $combinacionId, int $talleId): array
    {
        $out = [
            'combinacion_codigo' => '',
            'combinacion_nombre' => '',
            'talle_nombre' => '',
        ];

        if ($combinacionId > 0) {
            $comb = Combinacion::query()
                ->whereKey($combinacionId)
                ->where('articulo_id', $articulo->id)
                ->first(['id', 'codigo', 'nombre', 'estado']);
            if (! $comb) {
                return ['error' => 'La combinación indicada no pertenece al artículo.'];
            }
            $out['combinacion_codigo'] = (string) ($comb->codigo ?? '');
            $out['combinacion_nombre'] = (string) ($comb->nombre ?? '');
        }

        if ($talleId > 0) {
            $talle = Talle::query()->find($talleId, ['id', 'nombre', 'codigo']);
            if (! $talle) {
                return ['error' => 'Talle inválido.'];
            }
            $out['talle_nombre'] = (string) ($talle->nombre ?: $talle->codigo ?: $talleId);
        }

        return $out;
    }

    public function crear(Request $request)
    {
        can('crear-articulos');

        $categoria = Categoria::orderBy('nombre')->get();
        $subcategoria = Subcategoria::orderBy('nombre')->get();
        $linea = Linea::where('nombre', '!=', '')->orderBy('nombre')->get();
        $marca = Mventa::orderBy('nombre')->get();
        $unidadmedida = Unidadmedida::orderBy('nombre')->get();
        $usosArticulos = Usoarticulo::all();
        $tiposArticulos = Tipoarticulo::all();
        $deposito_query = Depmae::query()->paraUsuarioAutorizado()->orderByRaw(SqlDialectSupport::ordenCodigoAsc('codigo'))->get();
        $oficinacompra_query = $this->oficinacompraRepository->all();
        $periodicidadcompra_query = $this->periodicidadcompraRepository->all();
        $condicionentrega_query = $this->condicionentregaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $referer = request()->headers->get('referer');
        $tipoimputacion_enum = Articulo_Cuentacontable::$enumTipoImputacion;
        $nofactura_enum = Articulo_Estado::$enumNoFactura;
        $codimp = Impuesto::soloNacionales()->orderBy('nombre')->get();
        $estado_enum = Articulo_Estado::$enumEstado;
        $tipoproducto_query = Tipoproducto::orderBy('nombre')->get();
        $capacidad_query = (config('app.empresa') === 'FRASLE')
                            ? Capacidad::orderBy('nombre')->get()
                            : collect();
        $color_query = (config('app.empresa') === 'FRASLE')
                            ? $this->articuloRepository->leeColores()
                            : collect();
        $tipoliquido_query = (config('app.empresa') === 'FRASLE')
                            ? Tipoliquido::orderBy('nombre')->get()
                            : collect();
        $divide_enum = (config('app.empresa') === 'EL BIERZO')
                            ? Articulo::$enumDivide
                            : [];
        $enviaalarma_enum = (config('app.empresa') === 'EL BIERZO')
                            ? Articulo::$enumEnviaAlarma
                            : [];

        $numeroparte_enum = [
            ['id' => '0', 'nombre' => 'No tiene (a granel)'],
            ['id' => '1', 'nombre' => 'Lleva número de parte'],
        ];

        $producto = ArticuloUltimoCreatePrefill::cargarProductoPrefill();
        $articulo_proveedor_lineas = ArticuloProveedorLineasSupport::lineasParaFormulario($producto);
        $datosMarketplace = ArticuloMarketplaceGrillaSupport::datosParaFormulario($producto instanceof Articulo ? $producto : null);
        $articuloMarketplaceLineas = $datosMarketplace['lineas'];
        $articuloCombinacionesLista = $datosMarketplace['combinaciones'];
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ArticuloListadoFiltros::class);

        return view('stock.articulo.crear', compact('producto', 'categoria', 'subcategoria', 'linea', 'marca', 'tipoimputacion_enum',
            'unidadmedida', 'usosArticulos', 'oficinacompra_query', 'referer', 'codimp',
            'periodicidadcompra_query', 'condicionentrega_query', 'empresa_query', 'estado_enum',
            'tiposArticulos', 'deposito_query', 'numeroparte_enum', 'nofactura_enum',
            'tipoproducto_query', 'capacidad_query', 'color_query', 'tipoliquido_query',
            'divide_enum', 'enviaalarma_enum', 'articulo_proveedor_lineas', 'filtrosQuery',
            'articuloMarketplaceLineas', 'articuloCombinacionesLista'));
    }

    public function guardar(ValidacionArticulo $request)
    {
        can('crear-articulos');

        if ($rechazo = $this->rechazoCodigoProveedorEnUso($request, 0)) {
            return $rechazo;
        }

        $nombre_foto = $request->sku;
        if ($foto = Articulo::setFoto($request, $nombre_foto)) {
            $request->request->add(['foto' => $foto]);
        }

        $estado_enum = Articulo_Estado::$enumEstado;
        $mventa = Mventa::where('id', $request->mventa_id)->first();
        $linea = Linea::where('id', $request->linea_id)->first();
        $data = ArticuloListadoFiltros::normalizarEmpresaIdEnData($request->all());
        $data['fl_precio_promedio_transferencia'] = $request->boolean('fl_precio_promedio_transferencia');
        $data['sin_percepcion_sircip'] = $request->boolean('sin_percepcion_sircip');
        if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo()) {
            $data['suma_kilos'] = $request->boolean('suma_kilos', true);
        } else {
            unset($data['suma_kilos']);
        }

        $circuitoAlta = \App\Support\Stock\ArticuloAprobacionAltaSupport::habilitado();
        if ($circuitoAlta) {
            $data['estado'] = \App\Support\Stock\ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE;
        } else {
            $data = ArticuloEstadoCanalSupport::normalizarDataFormularioFerli($data);
        }

        DB::beginTransaction();
        try {
            $data['foto'] = ($nombre_foto != null ? $nombre_foto.'.jpg' : null);

            // Crea el articulo
            $articulo = Articulo::create($data);

            // Guarda tablas asociadas
            if ($articulo) {
                if (ArticuloEstadoCanalSupport::uiFerliActiva()) {
                    ArticuloEstadoCanalSupport::sincronizarCanales(
                        (int) $articulo->id,
                        $request->input('canal_ids', [])
                    );
                    ArticuloMarketplaceGrillaSupport::sincronizarDesdeRequest($request, (int) $articulo->id);
                }

                // Crea estado
                $data['estadofechas'][] = Carbon::now();
                $data['estados'][] = $circuitoAlta
                    ? \App\Support\Stock\ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE
                    : $estado_enum[0]['nombre'];
                $data['estadoobservaciones'][] = $circuitoAlta
                    ? 'Alta pendiente de aprobación'
                    : 'Alta de Artículo';
                $data['estadousuarios'][] = Auth::user()->id;

                $articulo_estado = $this->articulo_estadoRepository->create($data, $articulo->id);
                $articulo_cuentacontable = $this->articulo_cuentacontableRepository->create($data, $articulo->id);
                $articulo_archivo = $this->articulo_archivoRepository->create($request, $articulo->id);

                if (can('actualizar-compras-articulos', false)) {
                    $this->articulo_proveedorRepository->syncFromRequest($data, (int) $articulo->id);
                }

                ArticuloCatalogoLogisticaSupport::sincronizarDesdeRequest($request, (int) $articulo->id);

                \App\Support\Stock\ArticuloWaitrySupport::aplicarDesdeRequest($request, (int) $articulo->id);

                ArticuloDatoImportacionSupport::sincronizarDesdeRequest($request, (int) $articulo->id);

                if ($circuitoAlta) {
                    app(\App\Services\Stock\ArticuloArbolIntegracionService::class)
                        ->iniciarCircuito((int) $articulo->id, 'insert');
                }
            }

            $producto = $this->articuloRepository->find($articulo->id);

            if (ArticuloAnitaAbmSupport::habilitado()) {
                // Graba anita
                $Articulo = new Articulo;
                $anita = $Articulo->guardarAnita($producto);

                if (isset($anita['error'])) {
                    if ($anita['error'] == 'Error') {
                        throw new Exception('Error en grabacion anita. '.$anita['mensaje']);
                    }
                }
            }

            if (EntornoEmpresaSupport::esInterforming()) {
                $producto->refresh();
                $stk = ArticuloStkleyAnitaBridgeSupport::grabarLeyendaExportacion($producto);
                if (! $stk['ok']) {
                    throw new Exception('Error en Anita stkley (descripción exportación): '.implode('; ', $stk['errores']));
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return ['errores' => $e->getMessage()];
        }

        // Envia correo de alta del articulo (legacy; con circuito activo el árbol avisa)
        if (! $circuitoAlta && config('articulo.ENVIA_MAIL_ALTA_ARTICULO') == 'SI') {
            // Busca el uso del articulo para enviar mail
            $destinatario = config('articulo.DESTINATARIO_ALTA_ARTICULO');

            foreach ($destinatario as $destino) {
                if ($destino['uso'] == $data['usoarticulo_id']) {
                    $receivers = $destino['destinatarios'];

                    Mail::to($receivers)->send(new AltaArticulo($request->all(), $mventa->nombre ?? '', $linea->nombre ?? ''));
                }
            }
        }

        $mensajeOk = $circuitoAlta
            ? 'Producto creado — pendiente de aprobación'
            : 'Producto creado';

        return redirect()->route('articulo', QueryRetornoListado::desdeRequest($request, ArticuloListadoFiltros::class))
            ->with('status', $mensajeOk);
    }

    public function editar(Request $request, $id, $type = null, $filtros = null)
    {
        $soloConsulta = $request->query('origen') === 'modal_consulta';
        if ($soloConsulta) {
            if (! ArticuloConsultaDesdeModal::puedeConsultar()) {
                abort(403);
            }
        } else {
            can('editar-articulos');
        }

        $producto = $this->articuloRepository->find($id);
        if ($producto) {
            $producto->loadMissing('codigosenasas');
            if (ArticuloDatoImportacionSupport::uiActiva()) {
                $producto->loadMissing('datoImportacion');
            }
            if (ArticuloEstadoCanalSupport::uiFerliActiva()) {
                $producto->loadMissing('canales:id,codigo,nombre');
            }
        }
        $puedeActualizarArticulo = can('actualizar-articulos', false);

        $categoria = Categoria::orderBy('nombre')->get();
        $subcategoria = Subcategoria::orderBy('nombre')->get();
        $unidadmedida = Unidadmedida::orderBy('nombre')->get();
        $marca = Mventa::orderBy('nombre')->get();
        $linea = Linea::orderBy('nombre')->get();
        $usosArticulos = Usoarticulo::all();
        $tiposArticulos = Tipoarticulo::all();
        $codimp = Impuesto::soloNacionales()->orderBy('nombre')->get();
        $deposito_query = Depmae::query()->paraUsuarioAutorizado()->orderByRaw(SqlDialectSupport::ordenCodigoAsc('codigo'))->get();
        $oficinacompra_query = $this->oficinacompraRepository->all();
        $periodicidadcompra_query = $this->periodicidadcompraRepository->all();
        $condicionentrega_query = $this->condicionentregaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $tipoimputacion_enum = Articulo_Cuentacontable::$enumTipoImputacion;

        $referer = $request->headers->get('referer');
        $ocultarVolver = $soloConsulta;
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ArticuloListadoFiltros::class);

        $nofactura_enum = Articulo_Estado::$enumNoFactura;
        $estado_enum = Articulo_Estado::$enumEstado;
        $tipoproducto_query = Tipoproducto::orderBy('nombre')->get();
        $capacidad_query = (config('app.empresa') === 'FRASLE')
                            ? Capacidad::orderBy('nombre')->get()
                            : collect();
        $color_query = (config('app.empresa') === 'FRASLE')
                            ? $this->articuloRepository->leeColores()
                            : collect();
        $tipoliquido_query = (config('app.empresa') === 'FRASLE')
                            ? Tipoliquido::orderBy('nombre')->get()
                            : collect();
        $divide_enum = (config('app.empresa') === 'EL BIERZO')
                            ? Articulo::$enumDivide
                            : [];
        $enviaalarma_enum = (config('app.empresa') === 'EL BIERZO')
                            ? Articulo::$enumEnviaAlarma
                            : [];
        $numeroparte_enum = [
            ['id' => '0', 'nombre' => 'No tiene (a granel)'],
            ['id' => '1', 'nombre' => 'Lleva número de parte'],
        ];

        $articulo_proveedor_lineas = ArticuloProveedorLineasSupport::lineasParaFormulario($producto);
        $datosMarketplace = ArticuloMarketplaceGrillaSupport::datosParaFormulario($producto);
        $articuloMarketplaceLineas = $datosMarketplace['lineas'];
        $articuloCombinacionesLista = $datosMarketplace['combinaciones'];
        $partesUnicasTotal = (string) ($producto->numeroparte ?? '0') === '1'
            ? app(ArticuloParteUnicaService::class)->contarPorArticulo((int) $producto->id)
            : 0;
        $aprobacionCircuito = $producto
            ? app(\App\Services\Stock\ArticuloArbolIntegracionService::class)->resumenCircuito((int) $producto->id)
            : [];

        return view('stock.articulo.editar', compact('producto', 'id', 'categoria', 'marca', 'linea', 'subcategoria',
            'usosArticulos', 'codimp', 'empresa_query', 'referer', 'estado_enum',
            'unidadmedida', 'filtros', 'nofactura_enum', 'tiposArticulos',
            'periodicidadcompra_query', 'condicionentrega_query', 'tipoimputacion_enum',
            'deposito_query', 'numeroparte_enum', 'oficinacompra_query',
            'divide_enum', 'enviaalarma_enum',
            'tipoproducto_query', 'capacidad_query', 'color_query', 'tipoliquido_query',
            'puedeActualizarArticulo', 'ocultarVolver', 'soloConsulta',
            'articulo_proveedor_lineas', 'partesUnicasTotal', 'filtrosQuery',
            'articuloMarketplaceLineas', 'articuloCombinacionesLista', 'aprobacionCircuito'));
    }

    public function actualizar(ValidacionArticulo $request, $id)
    {
        can('actualizar-articulos');

        if ($rechazo = $this->rechazoCodigoProveedorEnUso($request, (int) $id)) {
            return $rechazo;
        }

        $nombre_foto = $request->sku;
        if ($foto = Articulo::setFoto($request, $nombre_foto)) {
            $request->request->add(['foto' => $foto]);
        }

        $data = ArticuloListadoFiltros::normalizarEmpresaIdEnData($request->all());
        $data['fl_precio_promedio_transferencia'] = $request->boolean('fl_precio_promedio_transferencia');
        $data['sin_percepcion_sircip'] = $request->boolean('sin_percepcion_sircip');
        if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo()) {
            $data['suma_kilos'] = $request->boolean('suma_kilos', true);
        } else {
            unset($data['suma_kilos']);
        }
        $data = ArticuloEstadoCanalSupport::normalizarDataFormularioFerli($data);

        $articuloPrevio = Articulo::query()
            ->whereKey((int) ($data['articulo_id'] ?? $id))
            ->first(['id', 'coeficienteconversion', 'estado', 'usoarticulo_id']);
        $coefAnterior = $articuloPrevio !== null
            ? (float) ($articuloPrevio->coeficienteconversion ?? 0)
            : null;
        $coefNuevo = array_key_exists('coeficienteconversion', $data)
            ? (float) ($data['coeficienteconversion'] ?? 0)
            : $coefAnterior;
        $coeficienteCambio = $coefAnterior !== null
            && abs($coefAnterior - (float) $coefNuevo) > 0.000001;

        $arbolSvc = app(\App\Services\Stock\ArticuloArbolIntegracionService::class);
        $antesArbol = [
            'cuentas_fp' => $arbolSvc->fingerprintCuentas((int) $id),
            'uso' => (int) ($articuloPrevio->usoarticulo_id ?? 0),
        ];

        DB::beginTransaction();
        try {
            $data['foto'] = ($nombre_foto != null ? $nombre_foto.'.jpg' : null);

            // No permitir forzar ACTIVO desde el form si está en circuito
            if (\App\Support\Stock\ArticuloAprobacionAltaSupport::habilitado()
                && $articuloPrevio
                && \App\Support\Stock\ArticuloAprobacionAltaSupport::requiereCircuito((string) $articuloPrevio->estado)) {
                unset($data['estado'], $data['estado_fabrica'], $data['estado_local']);
            }

            $articulo = Articulo::findOrFail($data['articulo_id'])->update($data);

            if (ArticuloEstadoCanalSupport::uiFerliActiva()) {
                ArticuloEstadoCanalSupport::sincronizarCanales(
                    (int) $id,
                    $request->input('canal_ids', [])
                );
                ArticuloMarketplaceGrillaSupport::sincronizarDesdeRequest($request, (int) $id);
            }

            $articulo_estado = $this->articulo_estadoRepository->update($data, $id);
            $articulo_cuentacontable = $this->articulo_cuentacontableRepository->update($data, $id);

            $articulo_archivo = $this->articulo_archivoRepository->update($request, $id);

            if (can('actualizar-compras-articulos', false)) {
                $this->articulo_proveedorRepository->syncFromRequest($data, (int) $id);
            }

            ArticuloCatalogoLogisticaSupport::sincronizarDesdeRequest($request, (int) $id);

            \App\Support\Stock\ArticuloWaitrySupport::aplicarDesdeRequest($request, (int) $id);

            ArticuloDatoImportacionSupport::sincronizarDesdeRequest($request, (int) $id);

            $despuesArbol = [
                'cuentas_fp' => $arbolSvc->fingerprintCuentas((int) $id),
                'uso' => (int) Articulo::query()->whereKey((int) $id)->value('usoarticulo_id'),
            ];
            $arbolSvc->evaluarTrasActualizar((int) $id, $antesArbol, $despuesArbol);

            if (ArticuloAnitaAbmSupport::habilitado() && ! EntornoEmpresaSupport::esFerli()) {
                // Lee nuevo precio con relaciones para interface Anita
                $producto = Articulo::with('categorias')->with('subcategorias')->with('lineas')->with('mventas')->with('impuestos')
                    ->with('unidadesdemedidas')->with('unidadesdemedidasalternativas')->with('cuentascontablesventas')
                    ->with('cuentascontablescompras')->with('cuentascontablesimpinternos')->with('usoarticulos')
                    ->with('materiales')->with('tipocortes')->with('punteras')->with('contrafuertes')
                    ->with('tipocorteforros')->with('forros')->with('compfondos')->with('articulos_caja')->
                                    where('id', $request->id)->get()->first();

                // Actualiza anita
                $Articulo = new Articulo;
                $anita = $Articulo->actualizarAnita($producto, $producto->sku);

                if (isset($anita['error'])) {
                    if (str_contains($anita['error'], 'Error')) {
                        throw new Exception('Error en grabacion anita. '.$anita['mensaje']);
                    }
                }
            }

            if (EntornoEmpresaSupport::esInterforming()) {
                $producto->refresh();
                $stk = ArticuloStkleyAnitaBridgeSupport::grabarLeyendaExportacion($producto);
                if (! $stk['ok']) {
                    throw new Exception('Error en Anita stkley (descripción exportación): '.implode('; ', $stk['errores']));
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()
                ->back()
                ->withInput()
                ->with('errores', [$e->getMessage()]);
        }

        $redirigirRecalcularTra = $coeficienteCambio
            && TransferenciaMercaderiaRepararCostosSupport::puedeRecalcularDesdeArticulo()
            && (float) $coefNuevo > 0;

        if ($redirigirRecalcularTra) {
            $paramsEditar = ['id' => $id];
            if ($request->input('origen') === 'modal_consulta') {
                $paramsEditar['origen'] = 'modal_consulta';
                $paramsEditar['vista'] = 'consulta';
            }

            return redirect()
                ->route('editar_articulo', $paramsEditar)
                ->with('status', 'Artículo actualizado con éxito. Revisá si hay que recalcular TRA a fórmulas.')
                ->with('abrir_recalcular_tra_formula', [
                    'coeficiente' => (float) $coefNuevo,
                    'coeficiente_anterior' => (float) $coefAnterior,
                    'modo' => 'rango',
                    'fecha_desde' => now()->subMonths(3)->startOfMonth()->toDateString(),
                    'fecha_hasta' => now()->toDateString(),
                ]);
        }

        if ($request->input('origen') === 'modal_consulta') {
            return redirect()
                ->route('editar_articulo', [
                    'id' => $id,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ])
                ->with('status', 'Artículo actualizado con éxito');
        }

        return redirect()->route('articulo', QueryRetornoListado::desdeRequest($request, ArticuloListadoFiltros::class))
            ->with('status', 'Artículo actualizado con éxito');
    }

    public function eliminar(Request $request, $id)
    {
        can('borrar-articulos');

        if (! $request->ajax()) {
            abort(404);
        }

        $producto = Articulo::select('id', 'sku')->where('id', $id)->first();
        if (! $producto) {
            return response()->json(['mensaje' => 'ng', 'error' => 'Artículo no encontrado.'], 404);
        }

        if (ArticuloAnitaAbmSupport::habilitado()) {
            $Articulo = new Articulo;
            $Articulo->eliminarAnita($producto->sku);
        }

        try {
            DB::transaction(function () use ($id) {
                // precio tiene FK RESTRICT; es dato propio del ABM y debe ir con el artículo.
                EloquentAuditDeleteSupport::each(Precio::query()->where('articulo_id', (int) $id));

                if (! Articulo::destroy($id)) {
                    throw new Exception('No se pudo eliminar el artículo.');
                }
            });

            return response()->json(['mensaje' => 'ok']);
        } catch (\Throwable $e) {
            if (DbContencionSupport::esViolacionClaveForanea($e)) {
                Log::warning('Articulo eliminar: FK', [
                    'articulo_id' => (int) $id,
                    'sku' => $producto->sku,
                    'mensaje' => $e->getMessage(),
                ]);

                return response()->json([
                    'mensaje' => 'ng',
                    'error' => 'El artículo está en uso (movimientos, compras u otras referencias) y no se puede eliminar.',
                ], 422);
            }

            Log::warning('Articulo eliminar: '.$e->getMessage(), [
                'articulo_id' => (int) $id,
                'sku' => $producto->sku,
                'exception' => $e,
            ]);

            return response()->json([
                'mensaje' => 'ng',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function consultaArticulo(Request $request)
    {
        $columns = ['articulo.id', 'sku', 'descripcion', 'unidadmedida.abreviatura', 'categoria.nombre', 'articulo.unidadmedida_id', 'articulo.categoria_id', 'articulo.subcategoria_id'];
        $columnsOut = ['articulo_id', 'sku', 'descripcion', 'unidadmedida', 'nombrecategoria', 'idunidadmedida', 'categoria_id', 'subcategoria_id'];
        $muestraColumnas = [true, true, true, true, true, false, false, false];

        $listaPrecioReq = $request->input('listaprecio_id');
        $listaPrecioReq = ($listaPrecioReq !== null && $listaPrecioReq !== '') ? (int) $listaPrecioReq : null;
        $listaPrecio = PrecioListaVigenteSupport::resolverListaDesdeRequest($listaPrecioReq);
        if (filter_var($request->input('ocultar_precio'), FILTER_VALIDATE_BOOLEAN)
            || strtoupper(trim((string) $request->input('canal', ''))) === \App\Models\Ventas\Canal::CODIGO_LOCAL) {
            $listaPrecio['mostrar'] = false;
        }
        $colspanTabla = $listaPrecio['mostrar'] ? 7 : 6;

        $consultaRaw = $request->input('consulta');
        $consulta = is_string($consultaRaw) ? trim($consultaRaw) : '';

        $skuDigitosSufijo = max(0, (int) $request->input('sku_digitos_sufijo', 0));
        $minLen = \App\Support\Ventas\GastronomiaSkuCatalogoSupport::longitudMinimaBusqueda($consulta, $skuDigitosSufijo);

        if (mb_strlen($consulta) < $minLen) {
            $mensaje = '<tr><td colspan="'.$colspanTabla.'" class="text-muted">Ingrese al menos '.$minLen
                .($minLen === 1 ? ' dígito' : ' caracteres').' para buscar.</td></tr>';

            return response()->json([
                'data' => $mensaje,
                'listaprecio_id' => $listaPrecio['id'],
                'listaprecio_nombre' => $listaPrecio['nombre'],
                'mostrar_precio_lista' => $listaPrecio['mostrar'],
            ], 200, [], JSON_UNESCAPED_UNICODE);
        }

        $query = Articulo::select('articulo.id as articulo_id', 'sku', 'descripcion', 'unidadmedida.abreviatura as unidadmedida',
            'categoria.nombre as nombrecategoria', 'articulo.unidadmedida_id as idunidadmedida',
            'articulo.categoria_id as categoria_id', 'articulo.subcategoria_id as subcategoria_id',
            'articulo.depositoentrega_id as depositoentrega_id', 'articulo.estado as estado')
            ->leftJoin('unidadmedida', 'articulo.unidadmedida_id', '=', 'unidadmedida.id')
            ->leftJoin('categoria', 'articulo.categoria_id', '=', 'categoria.id');

        if (ArticuloListadoFiltros::filtroEmpresaActivo() && $request->filled('empresa_id')) {
            $query->paraEmpresa((int) $request->input('empresa_id'));
        }

        if (filter_var($request->input('solo_facturable'), FILTER_VALIDATE_BOOLEAN)) {
            $query->where('articulo.nofactura', '0');
        }

        // POS / venta: exige fila de precio vigente (importe 0 = sin cargo; sin fila = no listar).
        if (filter_var($request->input('requiere_precio'), FILTER_VALIDATE_BOOLEAN)
            && (int) ($listaPrecio['id'] ?? 0) > 0) {
            $listaIdReq = (int) $listaPrecio['id'];
            $fechaPrecio = \Carbon\Carbon::today()->toDateString();
            $query->whereExists(function ($q) use ($listaIdReq, $fechaPrecio) {
                $q->selectRaw('1')
                    ->from('precio')
                    ->whereColumn('precio.articulo_id', 'articulo.id')
                    ->where('precio.listaprecio_id', $listaIdReq)
                    ->where('precio.fechavigencia', '<=', $fechaPrecio);
            });
        }

        if (filter_var($request->input('solo_insumo_gastronomia'), FILTER_VALIDATE_BOOLEAN)) {
            $insumoId = \App\Support\Stock\ArticuloUsoInsumoSupport::idUsoInsumo();
            if ($insumoId !== null && $insumoId > 0) {
                $query->where('articulo.usoarticulo_id', $insumoId);
            }
        }

        if (filter_var($request->input('excluir_insumo_venta'), FILTER_VALIDATE_BOOLEAN)) {
            RequisicionArticuloCatalogoSupport::aplicarExclusion($query);
        }

        if (filter_var($request->input('excluir_sku_compra_agg'), FILTER_VALIDATE_BOOLEAN)) {
            ArticuloSkuCompraAggSupport::aplicarExclusion($query);
        }

        if (filter_var($request->input('filtrar_depositos_usuario'), FILTER_VALIDATE_BOOLEAN)) {
            \App\Support\Sala\RequisicionSalaArticuloCatalogoSupport::aplicarFiltroArticulo($query);
        }

        // Movimientos de stock y nota de crédito: el artículo se puede cargar aunque
        // el maestro esté inactivo. Pedidos, OC y facturas siguen viendo solo activos.
        $incluirInactivos = self::consultaArticuloIncluyeInactivos($request);

        if (! $incluirInactivos) {
            \App\Support\Stock\ArticuloSeleccionOperativaSupport::aplicarSoloActivos($query);
        }

        // deposito_id manda (mov. stock / TRA Ferli): canal del depósito + calzado con
        // combinación activa O insumos sin combinación. Canal=LOCAL suelto queda para facturación local.
        if ($request->filled('deposito_id')
            && \App\Support\Stock\MovimientoStockFerliSupport::usaCanales()
            && ! $incluirInactivos) {
            $depId = (int) $request->input('deposito_id');
            \App\Support\Stock\MovimientoStockFerliSupport::aplicarFiltroCatalogo(
                $query,
                $depId > 0 ? $depId : null
            );
        } elseif (! $incluirInactivos
            && strtoupper(trim((string) $request->input('canal', ''))) === \App\Models\Ventas\Canal::CODIGO_LOCAL
            && \App\Support\Stock\ArticuloEstadoCanalSupport::uiFerliActiva()) {
            \App\Support\Stock\ArticuloEstadoCanalSupport::aplicarSoloActivosEnCanal(
                $query,
                \App\Models\Ventas\Canal::CODIGO_LOCAL
            );
        }

        $cont = count($columns);

        $skuPrefijoRaw = $request->input('sku_prefijo');
        $skuPrefijo = is_string($skuPrefijoRaw) ? trim($skuPrefijoRaw) : '';
        $skuPrefijoUpper = $skuPrefijo !== '' && preg_match('/^[A-Za-z0-9_-]{1,24}$/', $skuPrefijo)
            ? mb_strtoupper($skuPrefijo, 'UTF-8')
            : '';

        if ($skuPrefijoUpper !== '' && $skuDigitosSufijo > 0) {
            \App\Support\Ventas\GastronomiaSkuCatalogoSupport::aplicarScopeFormatoCatalogo(
                $query,
                $skuPrefijoUpper,
                $skuDigitosSufijo,
                'articulo.sku',
            );
            \App\Support\Ventas\GastronomiaSkuCatalogoSupport::aplicarFiltroTerminoCatalogo(
                $query,
                $consulta,
                $skuPrefijoUpper,
                $skuDigitosSufijo,
                'articulo.sku',
            );
        } elseif ($skuPrefijoUpper !== '') {
            $query->whereRaw('UPPER(articulo.sku) LIKE ?', [$skuPrefijoUpper.'%']);
            \App\Support\Ventas\GastronomiaSkuCatalogoSupport::aplicarFiltroTerminoCatalogo(
                $query,
                $consulta,
                $skuPrefijoUpper,
                0,
                'articulo.sku',
            );
        } elseif (strtolower(trim((string) $request->input('modalidad', 'generica'))) === 'nombre_empieza') {
            $query->where('articulo.descripcion', 'LIKE', addcslashes($consulta, '%_\\').'%');
        } elseif (ArticuloListadoFiltros::terminoPareceCodigo($consulta)) {
            $like = '%'.addcslashes($consulta, '%_\\').'%';
            $query->where(function ($q) use ($consulta, $like) {
                $q->where('articulo.sku', 'like', $like)
                    ->orWhere('articulo.codigobarra', 'like', $like)
                    ->orWhere('articulo.descripcion', 'like', $like);
                $id = filter_var($consulta, FILTER_VALIDATE_INT);
                if ($id !== false) {
                    $q->orWhere('articulo.id', (int) $id);
                }
            });
        } else {
            $tokens = preg_split('/\s+/u', $consulta, -1, PREG_SPLIT_NO_EMPTY);
            if (! is_array($tokens) || $tokens === []) {
                $tokens = [$consulta];
            }
            $query->where(function ($q) use ($columns, $cont, $tokens) {
                foreach ($tokens as $token) {
                    $like = '%'.$token.'%';
                    $q->where(function ($inner) use ($columns, $cont, $like) {
                        $inner->where($columns[0], 'LIKE', $like);
                        for ($i = 1; $i < $cont; $i++) {
                            $inner->orWhere($columns[$i], 'LIKE', $like);
                        }
                    });
                }
            });
        }

        $query = $query->orderBy('articulo.descripcion')->limit(250)->get();

        $preciosLista = [];
        if ($listaPrecio['mostrar'] && count($query) > 0) {
            $articuloIds = $query->pluck('articulo_id')->map(fn ($id) => (int) $id)->all();
            $preciosLista = PrecioListaVigenteSupport::vigentesPorArticulos(
                $articuloIds,
                $listaPrecio['id'],
            );
        }

        $output = [];
        $output['data'] = '';
        $output['listaprecio_id'] = $listaPrecio['id'];
        $output['listaprecio_nombre'] = $listaPrecio['nombre'];
        $output['mostrar_precio_lista'] = $listaPrecio['mostrar'];
        $puedeConsultarArticulo = ArticuloConsultaDesdeModal::puedeConsultar();
        $puedeVerKardex = MovimientosArticuloDepositoSupport::puedeConsultar();
        $suspendidosCliente = array_fill_keys(
            ClienteArticuloSuspendidoSupport::idsSuspendidos((int) $request->input('cliente_id', 0)),
            true
        );
        if (count($query) > 0) {
            foreach ($query as $row) {
                $suspendido = isset($suspendidosCliente[(int) $row['articulo_id']]);
                $mensajeSuspension = $suspendido
                    ? ClienteArticuloSuspendidoSupport::mensaje((string) $row['sku'], (string) $row['descripcion'])
                    : '';
                $output['data'] .= '<tr'
                    .($suspendido
                        ? ' data-articulo-suspendido="1" data-mensaje-suspension="'.e($mensajeSuspension).'"'
                        : '')
                    .'>';
                $ocultos = '';
                for ($i = 0; $i < $cont; $i++) {
                    if ($muestraColumnas[$i]) {
                        $celda = e($row[$columnsOut[$i]]);
                        if ($incluirInactivos
                            && $columnsOut[$i] === 'descripcion'
                            && strtoupper(trim((string) ($row['estado'] ?? ''))) !== 'ACTIVO') {
                            $celda .= ' <span class="badge badge-secondary">Inactivo</span>';
                        }
                        $output['data'] .= '<td class="'.$columnsOut[$i].'">'.$celda.'</td>';
                    } else {
                        $ocultos .= '<input type="hidden" class="'.$columnsOut[$i].'" value="'.e($row[$columnsOut[$i]]).'">';
                    }
                }
                if ($listaPrecio['mostrar']) {
                    $precioFmt = PrecioListaVigenteSupport::formatearPrecioLista(
                        $preciosLista[(int) $row['articulo_id']] ?? null,
                    );
                    $output['data'] .= '<td class="preciolista text-right">'.$precioFmt.'</td>';
                }
                $output['data'] .= '<td>'
                    .$ocultos
                    .($suspendido ? '<span class="badge badge-danger mr-1">Suspendido</span>' : '')
                    .'<a class="btn btn-warning btn-sm eligeconsultaarticulo">Elegir</a>';
                if ($puedeConsultarArticulo) {
                    $urlConsulta = ArticuloConsultaDesdeModal::urlEditar((int) $row['articulo_id']);
                    $output['data'] .= ' <a class="btn btn-info btn-sm" href="'.e($urlConsulta).'" target="_blank" rel="noopener">Consultar</a>';
                }
                if ($puedeVerKardex) {
                    $output['data'] .= ' <button type="button" class="btn btn-outline-info btn-sm btn-movimientos-stock-articulo btn-kardex-consulta-articulo"'
                        .' data-articulo-id="'.(int) $row['articulo_id'].'"'
                        .' data-articulo-sku="'.e((string) $row['sku']).'"'
                        .' data-articulo-descripcion="'.e((string) $row['descripcion']).'"'
                        .' data-deposito-id="'.(int) ($row['depositoentrega_id'] ?? 0).'"'
                        .' title="Kardex de stock">'
                        .'<i class="fa fa-list-alt"></i></button>';
                }
                $output['data'] .= ' <button type="button" class="btn btn-outline-secondary btn-sm btn-movimientos-articulo-deposito d-none"'
                    .' data-articulo-id="'.(int) $row['articulo_id'].'"'
                    .' data-articulo-sku="'.e((string) $row['sku']).'"'
                    .' data-articulo-descripcion="'.e((string) $row['descripcion']).'"'
                    .' title="Kardex en el dep&oacute;sito del recuento">'
                    .'<i class="fa fa-list"></i></button>';
                $output['data'] .= '</td>';
                $output['data'] .= '</tr>';
            }
        } else {
            $output['data'] .= '<tr>';
            $output['data'] .= '<td colspan="'.$colspanTabla.'">Sin resultados</td>';
            $output['data'] .= '</tr>';
        }

        return response()->json($output, 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Movimientos de stock (Ferli) y nota de crédito piden incluir inactivos.
     * Pedidos, OC y facturas no mandan el flag: siguen viendo solo artículos activos.
     */
    private static function consultaArticuloIncluyeInactivos(Request $request): bool
    {
        if (! filter_var($request->input('incluir_inactivos'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        if (can('generar-nota-de-credito', false)) {
            return true;
        }

        if (! \App\Support\Stock\MovimientoStockFerliSupport::usaCanales()) {
            return false;
        }

        return \App\Support\Stock\Surmar\MovimientoSurmarPermisoSupport::puedeCrear(false)
            || \App\Support\Stock\Surmar\MovimientoSurmarPermisoSupport::puedeEditar(false);
    }

    public function leeUnArticulo($articulo_id)
    {
        return $this->articuloRepository->find($articulo_id);
    }

    public function precioProveedorArticulo(int $articulo_id, int $proveedor_id)
    {
        if (! can('editar-articulos', false)
            && ! can('listar-articulos', false)
            && ! can('editar-compras-articulos', false)
            && ! can('actualizar-compras-articulos', false)) {
            abort(403);
        }

        $vigente = ArticuloProveedorPrecioListaSupport::precioVigente($articulo_id, $proveedor_id);

        if (! $vigente) {
            return response()->json(['tiene_precio' => false]);
        }

        return response()->json(array_merge($vigente, ['tiene_precio' => true]));
    }

    /**
     * Códigos de la solapa Proveedores que ya usa otro artículo.
     * GET stock/articulo-proveedor/codigos-en-uso
     */
    public function codigosProveedorEnUso(Request $request)
    {
        if (! can('editar-compras-articulos', false) && ! can('actualizar-compras-articulos', false)) {
            abort(403);
        }

        $filas = [];
        foreach (ArticuloProveedorCodigoEnUsoSupport::revisar($request->query(), (int) $request->query('articulo_id', 0)) as $i => $fila) {
            $filas[] = $fila + [
                'renglon' => $i,
                'url' => ArticuloProveedorCodigoEnUsoSupport::urlArticulo($fila['articulo_id']),
            ];
        }

        return response()->json(['en_uso' => $filas]);
    }

    /** La pantalla ya lo frena; esto cubre un guardado que llegue sin pasar por ese control. */
    private function rechazoCodigoProveedorEnUso(Request $request, int $articuloId)
    {
        if (! can('actualizar-compras-articulos', false)) {
            return null;
        }
        $bloqueo = ArticuloProveedorCodigoEnUsoSupport::primerBloqueo($request->all(), $articuloId);
        if ($bloqueo === null) {
            return null;
        }

        return redirect()
            ->back()
            ->withInput($request->except('_token', '_method', 'foto_up', 'nombrearchivos'))
            ->with('errores', [$bloqueo['mensaje']])
            ->with('errores_enlace', [
                'url' => ArticuloProveedorCodigoEnUsoSupport::urlArticulo($bloqueo['articulo_id']),
                'texto' => 'Abrir '.trim($bloqueo['sku'].' '.$bloqueo['descripcion']),
            ]);
    }

    public function resolverArticuloProveedor(int $proveedor_id, Request $request)
    {
        if (! can('editar-articulos', false)
            && ! can('listar-articulos', false)
            && ! can('editar-compras-articulos', false)
            && ! can('actualizar-compras-articulos', false)
            && ! can('listar-requisicion', false)
            && ! can('crear-ordencompra', false)) {
            abort(403);
        }

        $match = ArticuloProveedorMatchSupport::resolver(
            $proveedor_id,
            $request->query('codigo_articulo_proveedor'),
            $request->query('codigobarra')
        );

        if (! $match) {
            return response()->json(['encontrado' => false]);
        }

        return response()->json(array_merge($match, ['encontrado' => true]));
    }

    /**
     * Catálogo articulo_proveedor para grillas RQ/OC/recepción.
     * GET stock/articulo/{articulo_id}/proveedores-compra?proveedor_id=&restrictivo=1
     */
    public function proveedoresCompraArticulo(int $articulo_id, Request $request)
    {
        if (! can('editar-articulos', false)
            && ! can('listar-articulos', false)
            && ! can('editar-compras-articulos', false)
            && ! can('actualizar-compras-articulos', false)
            && ! can('listar-requisicion', false)
            && ! can('crear-requisicion', false)
            && ! can('editar-requisicion', false)
            && ! can('crear-ordencompra', false)
            && ! can('editar-ordencompra', false)
            && ! can('listar-ordencompra', false)
            && ! can('crear-recepcion-proveedor', false)
            && ! can('editar-recepcion-proveedor', false)
            && ! can('listar-recepcion-proveedor', false)) {
            abort(403);
        }

        $proveedorId = (int) $request->query('proveedor_id', 0);
        $restrictivo = filter_var($request->query('restrictivo'), FILTER_VALIDATE_BOOLEAN);
        $decision = ArticuloProveedorOperativoSupport::decidirSeleccion(
            $articulo_id,
            $proveedorId > 0 ? $proveedorId : null,
            $restrictivo
        );

        return response()->json([
            'articulo_id' => $articulo_id,
            'opcion' => $decision['opcion'],
            'proveedores' => $decision['items'],
            'elegido' => $decision['elegido'],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Cuenta de compras o gastos del artículo para la empresa de la requisición.
     * GET stock/articulo/{articulo_id}/cuenta-compra-gasto?empresa_id=
     */
    public function cuentaCompraGastoArticulo(int $articulo_id, Request $request)
    {
        if (! can('editar-articulos', false)
            && ! can('listar-articulos', false)
            && ! can('editar-compras-articulos', false)
            && ! can('actualizar-compras-articulos', false)
            && ! can('listar-requisicion', false)
            && ! can('crear-requisicion', false)
            && ! can('editar-requisicion', false)
            && ! can('actualizar-requisicion', false)
            && ! can('crear-ordencompra', false)
            && ! can('editar-ordencompra', false)
            && ! can('listar-ordencompra', false)) {
            abort(403);
        }

        $empresaId = (int) $request->query('empresa_id', 0);
        $vacia = [
            'cuentacontable_id' => 0,
            'codigo' => '',
            'nombre' => '',
            'tipo' => '',
            'exige_capex' => false,
            'restringe_centrocosto' => false,
            'centrocosto_ids' => [],
        ];
        if ($articulo_id <= 0 || $empresaId <= 0) {
            return response()->json($vacia);
        }

        $articulo = Articulo::query()->find($articulo_id);
        $cuenta = ArticuloCuentaCompraGastoSupport::resolver($articulo, $empresaId);
        if ($cuenta === null) {
            return response()->json($vacia, 200, [], JSON_UNESCAPED_UNICODE);
        }
        $cuenta['exige_capex'] = RequisicionCapexCuentaPuenteSupport::cuentaExigeCapex($cuenta);
        $cuenta = array_merge($cuenta, ArticuloCentrocostoCuentaSupport::datosRespuesta($cuenta));

        return response()->json($cuenta, 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function leeUnArticuloPorSku($sku, Request $request)
    {
        $empresaId = null;
        if (ArticuloListadoFiltros::filtroEmpresaActivo() && $request->filled('empresa_id')) {
            $empresaId = (int) $request->input('empresa_id');
        }
        $articulo = $this->articuloRepository->findPorSku($sku, $empresaId);

        $incluirInactivos = self::consultaArticuloIncluyeInactivos($request);

        if (! $incluirInactivos
            && ! \App\Support\Stock\ArticuloSeleccionOperativaSupport::esSeleccionable($articulo)) {
            return response()->json(null);
        }

        if ($articulo
            && ! $incluirInactivos
            && $request->filled('deposito_id')
            && \App\Support\Stock\MovimientoStockFerliSupport::usaCanales()) {
            $depId = (int) $request->query('deposito_id', $request->input('deposito_id'));
            $ok = Articulo::query()->whereKey((int) $articulo->id);
            \App\Support\Stock\MovimientoStockFerliSupport::aplicarFiltroCatalogo(
                $ok,
                $depId > 0 ? $depId : null
            );
            if (! $ok->exists()) {
                return response()->json(null);
            }
        } elseif ($articulo && ! $incluirInactivos
            && strtoupper(trim((string) $request->query('canal', $request->input('canal', '')))) === \App\Models\Ventas\Canal::CODIGO_LOCAL
            && \App\Support\Stock\ArticuloEstadoCanalSupport::uiFerliActiva()
            && ! \App\Support\Ventas\FacturacionLocal\ArticuloCanalSupport::articuloOperativoLocal((int) $articulo->id)) {
            return response()->json(null);
        }

        if ($articulo && filter_var($request->query('solo_facturable'), FILTER_VALIDATE_BOOLEAN)
            && (string) $articulo->nofactura === '1') {
            return response()->json(null);
        }

        if ($articulo) {
            $mensajeSuspension = ClienteArticuloSuspendidoSupport::mensajeSiSuspendido(
                (int) $request->input('cliente_id', 0),
                (int) $articulo->id,
                (string) ($articulo->sku ?? ''),
                (string) ($articulo->descripcion ?? '')
            );
            if ($mensajeSuspension !== null) {
                return response()->json([
                    'id' => null,
                    'excluido' => true,
                    'mensaje' => $mensajeSuspension,
                ], 200, [], JSON_UNESCAPED_UNICODE);
            }
        }

        if ($articulo && filter_var($request->input('filtrar_depositos_usuario'), FILTER_VALIDATE_BOOLEAN)) {
            $depositoEntregaId = (int) ($articulo->depositoentrega_id ?? 0);
            if (! \App\Support\Sala\RequisicionSalaArticuloCatalogoSupport::articuloPermitido($depositoEntregaId)) {
                return response()->json(null);
            }
        }

        if ($articulo && filter_var($request->input('excluir_insumo_venta'), FILTER_VALIDATE_BOOLEAN)) {
            $mensajeExclusion = RequisicionArticuloCatalogoSupport::mensajeExclusion($articulo);
            if ($mensajeExclusion !== null) {
                return response()->json([
                    'id' => null,
                    'excluido' => true,
                    'mensaje' => $mensajeExclusion,
                ], 200, [], JSON_UNESCAPED_UNICODE);
            }
        }

        if ($articulo && filter_var($request->input('excluir_sku_compra_agg'), FILTER_VALIDATE_BOOLEAN)) {
            $mensajeSku = ArticuloSkuCompraAggSupport::mensaje((string) ($articulo->sku ?? ''));
            if ($mensajeSku !== null) {
                return response()->json([
                    'id' => null,
                    'excluido' => true,
                    'mensaje' => $mensajeSku,
                ], 200, [], JSON_UNESCAPED_UNICODE);
            }
        }

        $this->aplicarUnidadMedidaDefaultSeleccion($articulo);

        return $articulo;
    }

    /**
     * En El Bierzo casi ningún artículo tiene UM en el maestro. Sin fallback el
     * select del pedido queda vacío al hacer .val(null).
     */
    private function aplicarUnidadMedidaDefaultSeleccion(?Articulo $articulo): void
    {
        if ($articulo === null || (int) ($articulo->unidadmedida_id ?? 0) > 0) {
            return;
        }

        $kg = Unidadmedida::query()->where('abreviatura', 'KG')->first();
        if ($kg === null) {
            return;
        }

        $articulo->setAttribute('unidadmedida_id', (int) $kg->id);
        $articulo->setRelation('unidadesdemedidas', $kg);
    }

    /**
     * JSON: artículos con descripción similar (alerta de duplicados al crear).
     */
    public function buscarSimilaresDescripcion(Request $request)
    {
        can('crear-articulos');

        $descripcion = trim((string) $request->input('descripcion', ''));
        $excluirId = (int) $request->input('excluir_articulo_id', 0);

        $similares = ArticuloSimilaresDescripcionSupport::buscar($descripcion, $excluirId);

        return response()->json([
            'descripcion' => $descripcion,
            'min_len' => \App\Support\Listado\CoincidenciaFlexibleTexto::LONGITUD_MINIMA_ARTICULO,
            'total' => $similares->count(),
            'articulos' => $similares->values()->all(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Opción 1/2/3: cajas, piezas o kilos tipeados son el total del renglón (bonificación incluida);
     * solo convierte unidades. Opción 4: se acaba de elegir la bonificación; las piezas son las
     * vendidas y se les suma el bonus (10 x 1: 10 → 11).
     *
     * Con kilos_finales=1 (mostrador El Bierzo): en opción 4 lo tipeado ya es el total a entregar;
     * se detrae la bonificación a piezas vendidas y se reaplica el mismo cálculo.
     */
    public function redondeaCaja($articulo_id, $unidadmedida, $caja, $pieza, $kilo, $descuentoventa_id, $opcion)
    {
        $opcion = (int) $opcion;
        $aplicaBonificacion = $opcion === 4;

        // Lee el articulo
        $articulo = $this->articuloRepository->find($articulo_id);

        // Facturación mostrador (El Bierzo): vende por kilo y no debe completar a caja/pieza.
        $sinRedondeoCaja = request()->boolean('sin_redondeo_caja');
        $kilosFinales = request()->boolean('kilos_finales')
            && EntornoEmpresaSupport::esElBierzo();
        $unidadEsCaja = $this->unidadMedidaEsCaja($unidadmedida);

        $cajaCalculo = $piezaCalculo = $kiloCalculo = 0;
        if ($articulo) {
            $unidadesxenvase = $articulo->unidadesxenvase;
            $peso = $articulo->peso;

            $kilo = floatval($kilo);
            $peso = floatval($peso);
            $caja = floatval($caja);
            $pieza = floatval($pieza);

            switch ($opcion) {
                case 1: // ingresa cajas
                    $cajaCalculo = $caja;
                    $piezaCalculo = $cajaCalculo * $unidadesxenvase;
                    $kiloCalculo = $piezaCalculo * $peso;
                    break;
                case 2: // ingresa unidades
                case 4: // aplica bonificación sobre las unidades vendidas
                    if ($unidadEsCaja && ! $sinRedondeoCaja) {
                        self::redondeaPieza($pieza, $peso, $unidadesxenvase, $cajaCalculo, $piezaCalculo, $kiloCalculo);
                    } else {
                        $piezaCalculo = $pieza;
                        $kiloCalculo = $pieza * $peso;
                        $cajaCalculo = $this->cajasDesdeKilo($kiloCalculo, $peso, $unidadesxenvase);
                    }
                    break;
                case 3: // ingresa kilos
                    if ($sinRedondeoCaja) {
                        $kiloCalculo = $kilo;
                        $piezaCalculo = $peso != 0 ? $kilo / $peso : 0;
                        $cajaCalculo = $this->cajasDesdeKilo($kilo, $peso, $unidadesxenvase);
                        break;
                    }

                    if ($unidadEsCaja) {
                        $cajas = $this->cajasDesdeKilo($kilo, $peso, $unidadesxenvase);

                        // Si el resto no da 0 ajusta a la siguiente caja
                        if (abs($cajas - floor($cajas)) < 0.0000001) {
                            $cajaCalculo = $cajas;
                        } else {
                            $cajaCalculo = floor($cajas) + 1;
                        }

                        $piezaCalculo = $cajaCalculo * $unidadesxenvase;
                        $kiloCalculo = $piezaCalculo * $peso;
                    } else {
                        $kiloCalculo = $kilo;

                        if ($peso != 0) {
                            $piezaCalculo = $kilo / $peso;

                            // Redondea piezas
                            if (abs($piezaCalculo - floor($piezaCalculo)) > 0.0001) {
                                $piezaCalculo = floor($piezaCalculo) + 1;
                            }
                        }

                        if ($unidadesxenvase != 0) {
                            $cajaCalculo = $piezaCalculo / $unidadesxenvase;
                        }
                    }
                    break;
            }
        }

        // Agrega el descuento
        if ($aplicaBonificacion && $descuentoventa_id > 0) {
            if ($piezaCalculo != 0) {
                $descuentoventa = $this->descuentoventaRepository->find($descuentoventa_id);

                if ($descuentoventa) {
                    if ($descuentoventa->tipodescuento == 'POR CANTIDAD VENDIDA') {
                        $cantidadVenta = (float) $descuentoventa->cantidadventa;
                        $cantidadDescuento = (float) $descuentoventa->cantidaddescuento;

                        if ($cantidadVenta > 0) {
                            if ($kilosFinales) {
                                // Lo tipeado es el total a entregar (bonificación incluida).
                                $denominador = $cantidadVenta + $cantidadDescuento;
                                if ($denominador > 0) {
                                    $piezaCalculo = ($piezaCalculo / $denominador) * $cantidadVenta;
                                }
                            }

                            // Calcula el bonus sobre las piezas vendidas
                            $piezaDescuento = ($piezaCalculo / $cantidadVenta) * $cantidadDescuento;

                            // Lo suma a las piezas calculadas
                            $pieza = $piezaCalculo + $piezaDescuento;

                            if ($unidadEsCaja && ! $sinRedondeoCaja) {
                                self::redondeaPieza($pieza, $peso, $unidadesxenvase, $cajaCalculo, $piezaCalculo, $kiloCalculo);
                            } else {
                                $piezaCalculo = $pieza;
                                $kiloCalculo = $piezaCalculo * $peso;
                                $cajaCalculo = $this->cajasDesdeKilo($kiloCalculo, $peso, $unidadesxenvase);
                            }
                        }
                    }
                }
            }
        }

        return ['caja' => $cajaCalculo, 'pieza' => $piezaCalculo, 'kilo' => $kiloCalculo];
    }

    private function unidadMedidaEsCaja($unidadmedida): bool
    {
        $um = strtoupper(trim((string) $unidadmedida));

        return in_array($um, ['CAJ', 'CJ', 'C'], true);
    }

    private function cajasDesdeKilo(float $kilo, float $peso, $unidadesxenvase): float
    {
        if ($peso == 0 || $unidadesxenvase == 0) {
            return 0;
        }

        return $kilo / $peso / (float) $unidadesxenvase;
    }

    private function redondeaPieza($pieza, $peso, $unidadesxenvase, &$cajaCalculo, &$piezaCalculo, &$kiloCalculo)
    {
        $kilo = $pieza * $peso;
        if ($peso != 0 && $unidadesxenvase != 0) {
            $cajas = $kilo / $peso / $unidadesxenvase;
        } else {
            $cajas = 0;
        }

        // Si el resto no da 0 ajusta a la siguiente caja
        if (abs($cajas - floor($cajas)) < 0.0000001) {
            $cajaCalculo = $cajas;
        } else {
            $cajaCalculo = floor($cajas) + 1;
        }

        $piezaCalculo = $cajaCalculo * $unidadesxenvase;
        $kiloCalculo = $piezaCalculo * $peso;
    }

    public function leerHistoriaArticulo($articulo_id)
    {
        return $this->articulo_estadoRepository->leeHistoriaArticulo($articulo_id);
    }

    public function actualizaEstadoArticulo($estadoarticulo, $articulo_id)
    {
        DB::beginTransaction();
        try {
            $data = ArticuloEstadoCanalSupport::aplicarEstadoUnicoEnData([], (string) $estadoarticulo);

            Articulo::findOrFail($articulo_id)->update($data);

            // Crea estado
            if (isset($estadoarticulo)) {
                $dataHist = [];
                $dataHist['estadofechas'][] = Carbon::now();
                $dataHist['usuario_ids'][] = Auth::user()->id;

                if ($estadoarticulo == 'INACTIVO') {
                    $dataHist['estadoobservaciones'][] = 'Inactivación de Artículo';
                    $dataHist['estados'][] = Articulo_Estado::$enumEstado[array_search('I', array_column(Articulo_Estado::$enumEstado, 'valor'))]['nombre'];
                } else {
                    $dataHist['estadoobservaciones'][] = 'Activación de Artículo';
                    $dataHist['estados'][] = Articulo_Estado::$enumEstado[array_search('A', array_column(Articulo_Estado::$enumEstado, 'valor'))]['nombre'];
                }

                $dataHist['estadousuarios'][] = Auth::user()->id;

                $this->articulo_estadoRepository->create($dataHist, $articulo_id);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return ['mensaje' => 'error', 'errores' => $e->getMessage()];
        }
    }

    public function apiKardexCombinacion(Request $request): \Illuminate\Http\JsonResponse
    {
        if (! ArticuloKardexCombinacionSupport::puedeConsultar()) {
            abort(403, 'No tiene permisos para consultar el kardex.');
        }

        $articuloId = (int) $request->query('articulo_id', 0);
        if ($articuloId <= 0) {
            return response()->json(['error' => 'Artículo inválido.'], 422);
        }

        $empresaId = (int) $request->query('empresa_id', 0);
        $empresaId = $empresaId > 0 ? $empresaId : null;
        if ($empresaId !== null && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403, 'Empresa no autorizada.');
        }

        try {
            return response()->json(ArticuloKardexCombinacionSupport::explorador($articuloId, $empresaId));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiDatosEtiquetaFerli(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        if (! \App\Support\Configuracion\EntornoEmpresaSupport::esFerli() || ! can('imprimir-articulos-qr', false)) {
            abort(403);
        }

        $articuloId = (int) $id;
        $articulo = Articulo::query()->select('id', 'sku', 'descripcion')->findOrFail($articuloId);

        $combinaciones = Combinacion::query()
            ->select('id', 'codigo', 'nombre')
            ->where('articulo_id', $articuloId)
            ->where(
                \App\Support\Stock\CombinacionEstadoCanalSupport::columnaCortaPorAmbito(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                ),
                'A'
            )
            ->orderBy('codigo')
            ->get();

        $talles = Talle::query()->select('id', 'codigo', 'nombre')->orderBy('id')->get();

        $modelos = Modeloetiqueta::query()
            ->select('id', 'nombre', 'estado')
            ->where('estado', 'A')
            ->orderBy('nombre')
            ->get();

        $seteado = $this->seteoModeloetiquetaRepository->buscaSeteoModeloetiqueta(
            Auth()->id(),
            SeteoSalidaProgramaSupport::STOCK_ARTICULO
        );
        $modeloDefaultId = $seteado && $seteado->modeloetiquetas
            ? (int) $seteado->modeloetiquetas->id
            : 0;

        return response()->json([
            'articulo' => [
                'id' => (int) $articulo->id,
                'sku' => (string) $articulo->sku,
                'descripcion' => (string) $articulo->descripcion,
            ],
            'combinaciones' => $combinaciones,
            'talles' => $talles,
            'modelos' => $modelos,
            'modelo_default_id' => $modeloDefaultId,
            'max_cantidad' => ArticuloEtiquetaNpuRangoSupport::MAX_ETIQUETAS,
        ]);
    }

    // En base a una cuenta ingresada, verificar el resto de las empresas asignadas y las genera

    public function replicarCuentaContableArticulo($empresa_id, $tipoimputacion, $cuentacontable_id)
    {
        $empresa_query = $this->empresaRepository->allFiltrado();

        $cuentacontable = $this->cuentacontableRepository->find($cuentacontable_id);

        if ($cuentacontable) {
            $codigoCuentaContable = $cuentacontable->codigo;
        }

        $arrayCuenta = [];
        foreach ($empresa_query as $empresa) {
            // Solo crea las empresas distintas a la empresa del parametro
            if ($empresa->id != $empresa_id) {
                // busca la cuenta en la otra empresa
                $cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa->id, $codigoCuentaContable);

                if ($cuentacontable) {
                    $arrayCuenta[] = [
                        'empresa_id' => $empresa->id,
                        'tipoimputacion' => $tipoimputacion,
                        'cuentacontable_id' => $cuentacontable->id,
                        'codigocuentacontable' => $cuentacontable->codigo,
                        'nombrecuentacontable' => $cuentacontable->nombre,
                    ];
                }
            }
        }

        return $arrayCuenta;
    }
}
