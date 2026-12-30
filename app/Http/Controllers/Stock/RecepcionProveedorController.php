<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Support\Stock\RecepcionProveedorVisibilidadSupport;
use App\Exports\Stock\RecepcionProveedorListadoExport;
use App\Http\Requests\ValidacionRecepcionProveedor;
use App\Models\Stock\Configuracion_RecepcionProveedor;
use App\Models\Configuracion\Moneda;
use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Recepcion_Proveedor_Token;
use App\Queries\Configuracion\CotizacionQueryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Stock\Recepcion_ProveedorRepositoryInterface;
use App\Services\Stock\RecepcionProveedorAsientoService;
use App\Services\Stock\RecepcionProveedorCambioCotizacionService;
use App\Services\Stock\TransferenciaMercaderiaTitoRecalculoService;
use App\Services\Stock\RecepcionProveedorOcrService;
use App\Services\Stock\RecepcionProveedorOrdencompraResolverService;
use App\Services\Stock\RecepcionProveedorPdfService;
use App\Services\Stock\RecepcionProveedorService;
use App\Services\Compras\ContratoValidacionAbonoService;
use App\Support\Archivos\ArchivoAdjuntoCacheSupport;
use App\Support\Compras\CircuitoComprasDocumentosRelacionadosSupport;
use App\Support\Compras\OrdencompraDescuentoSupport;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Stock\RecepcionProveedorArticuloProveedorSyncSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\RecepcionProveedorListadoFiltros;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Listado\RecuerdaFiltrosListado;
use App\Support\Stock\RecepcionProveedorListadoColumnas;
use App\Support\Stock\RecepcionProveedorListadoPreferenciasUsuario;
use App\Support\Stock\RecepcionProveedorDevolucionDisponibleSupport;
use App\Support\Stock\RecepcionProveedorOcPendienteSupport;
use App\Support\Compras\ContratoValidacionAbonoPoliticaSupport;
use App\Support\Seguridad\IngresoProveedorConsultaSupport;
use App\Support\Seguridad\IngresoProveedorVinculoSupport;
use App\Support\Configuracion\OperacionPublicaTokenSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class RecepcionProveedorController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_recepcion_proveedor';

    public function __construct(
        private readonly RecepcionProveedorService $service,
        private readonly RecepcionProveedorOrdencompraResolverService $ocResolver,
        private readonly RecepcionProveedorOcrService $ocrService,
        private readonly RecepcionProveedorPdfService $pdfService,
        private readonly RecepcionProveedorAsientoService $asientoService,
        private readonly RecepcionProveedorCambioCotizacionService $cambioCotizacionService,
        private readonly TransferenciaMercaderiaTitoRecalculoService $titoRecalculoService,
        private readonly Recepcion_ProveedorRepositoryInterface $repository,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly CotizacionQueryInterface $cotizacionQuery,
        private readonly ContratoValidacionAbonoService $contratoValidacionAbonoService,
    ) {}

    public function index(Request $request)
    {
        can('listar-recepcion-proveedor');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'recepcion_proveedor', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $armado = $this->armarListado($request);
        if ($armado instanceof \Illuminate\Http\RedirectResponse) {
            return $armado;
        }

        $armado['filtrosQuery'] = $this->recordarFiltrosListadoSiCorresponde($request, $armado['filtrosQuery'] ?? []);

        return view('stock.recepcion_proveedor.index', $armado + [
            'empresa_query' => $this->empresaRepository->allFiltrado(),
        ]);
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-recepcion-proveedor');

        $filtros = $this->resolverFiltrosListado($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = RecepcionProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $filtros['_columnas'] = ListadoGrillaConfigSupport::keysVisibles($layout);
        $page = $this->repository->leeRecepciones($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            RecepcionProveedorListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            RecepcionProveedorListadoFiltros::camposOrdenables()
        );
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== []
            ? $this->repository->cortesRecepciones($filtrosCortes)
            : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => RecepcionProveedorListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-recepcion-proveedor');

        $filtros = $this->resolverFiltrosListado($request);
        $layout = RecepcionProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            RecepcionProveedorListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'qbe' => $filtros['qbe'] ?? [],
                'sort' => $orden,
                'orden' => $orden,
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista = ListadoLienzoSupport::normalizar(
                    $request->input('graficos'),
                    $request->input('grafico'),
                    $request->exists('graficos'),
                    RecepcionProveedorListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
                'formato' => ListadoVisualSupport::normalizarFormato($request->input('formato'), RecepcionProveedorListadoFiltros::camposOrdenables()),
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('recepcion_proveedor', RecepcionProveedorListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, RecepcionProveedorListadoColumnas::RECURSO);
        $qs = RecepcionProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('recepcion_proveedor', $qs)
            ->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-recepcion-proveedor');
        $ok = ListadoVistaSupport::eliminar($id, RecepcionProveedorListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('recepcion_proveedor', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-recepcion-proveedor');
        $layout = RecepcionProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, RecepcionProveedorListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            RecepcionProveedorListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = $this->resolverFiltrosListado($request);
        $qs = RecepcionProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('recepcion_proveedor', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-recepcion-proveedor');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            RecepcionProveedorListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(RecepcionProveedorListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            'recepcion_proveedor',
            RecepcionProveedorListadoFiltros::paraQueryString($this->resolverFiltrosListado($request))
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    private function resolverFiltrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = optional($this->empresaRepository->allFiltrado()->first())->id;

        return RecepcionProveedorListadoFiltros::resolverDesdeRequest(
            $request,
            $busquedaRuta,
            $empresaDefault ? (int) $empresaDefault : null
        );
    }

    /**
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    private function armarListado(Request $request): array|\Illuminate\Http\RedirectResponse
    {
        $recurso = RecepcionProveedorListadoColumnas::RECURSO;
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario($recurso, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario((int) $request->input('vista_id'), $recurso, $usuarioId);
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->boolean('limpiar_filtros')
            && ! $request->boolean('filtro_limpiar')
            && ! $request->has('empresa_id')
            && ! $request->has('empresa_todas')
            && ! $request->has('estado')
            && ! $request->has('estado_todas')
            && ! $request->has('diferencia')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario($recurso, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol($recurso, (int) session('rol_id'));
        }

        $camposOrdenables = RecepcionProveedorListadoFiltros::camposOrdenables();
        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            $this->resolverFiltrosListado($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = RecepcionProveedorListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            $camposOrdenables
        );
        $guardoQbeVista = ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($request->boolean('quitar_qbe') && $vistaActiva && $guardoQbeVista) {
            return redirect()
                ->route('recepcion_proveedor', ['vista_id' => $vistaActiva->id])
                ->with('mensaje', 'Se quitaron los filtros de la vista «'.$vistaActiva->nombre.'». Las columnas siguen igual.');
        }
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            if ($request->exists('group')) {
                $filtros['agrupar'] = $filtrosRequest['agrupar'] ?? [];
            }
            if ($request->exists('sort')) {
                $filtros['sort'] = $filtrosRequest['sort'] ?? [];
            }
            ListadoVistaSupport::recordarOrdenYAgrupar(
                $vistaActiva,
                $filtros['sort'] ?? [],
                $filtros['agrupar'] ?? []
            );
        }

        if ($request->boolean('quitar_orden')) {
            $filtros['sort'] = [];
            RecepcionProveedorListadoPreferenciasUsuario::olvidarOrden();
            if ($vistaActiva) {
                $filtros['vista_id'] = $vistaActiva->id;
                unset($filtros['vista_estandar']);
                ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, [], $filtros['agrupar'] ?? []);
            } elseif ($forzarEstandar) {
                $filtros['vista_estandar'] = 1;
            }

            return redirect()
                ->route('recepcion_proveedor', RecepcionProveedorListadoFiltros::paraQueryString($filtros))
                ->with('mensaje', 'Se volvió al orden estándar (más reciente primero).');
        }

        if ($request->exists('sort')) {
            RecepcionProveedorListadoPreferenciasUsuario::persistirOrden($filtros['sort'] ?? []);
        } elseif (ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $camposOrdenables) === []) {
            $ordenRecordado = RecepcionProveedorListadoPreferenciasUsuario::leerOrden();
            if ($ordenRecordado !== []) {
                $filtros['sort'] = $ordenRecordado;
            }
        }

        $catalogo = RecepcionProveedorListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas($recurso, $catalogo);
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = RecepcionProveedorListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = RecepcionProveedorListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);
        $filtros['_columnas'] = $columnasVisibles;

        $coleccion = $this->service->listar($filtros);
        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $camposOrdenables) !== []) {
            $cortes = $this->repository->cortesRecepciones($filtros);
        }

        $camposFiltro = RecepcionProveedorListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        if ($vistaActiva) {
            $filtros['vista_id'] = $vistaActiva->id;
            unset($filtros['vista_estandar']);
        } elseif ($forzarEstandar) {
            $filtros['vista_estandar'] = 1;
            unset($filtros['vista_id']);
        }
        $filtros['columnas'] = implode(',', $columnasVisibles);
        $filtrosQuery = array_merge(
            RecepcionProveedorListadoFiltros::paraQueryString($filtros),
            ListadoVisualSupport::paraQueryString($filtros)
        );

        return [
            'coleccion' => $coleccion,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
            'vistasListado' => $vistas,
            'vistaActiva' => $vistaActiva,
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'cortes' => $cortes,
            'graficoSeries' => ($graficoSeries = ListadoVisualSupport::seriesDeConsulta(
                $filtros,
                $camposOrdenables,
                $etiquetas,
                fn (array $para): array => $this->repository->cortesRecepciones($para)
            )),
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
            'rolesVista' => ListadoVisualSupport::rolesParaInstalacion(),
        ];
    }

    /**
     * @return list<string>
     */
    private function columnasDesdeRequest(Request $request): array
    {
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }

        return RecepcionProveedorListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
    }

    public function crear(Request $request)
    {
        can('crear-recepcion-proveedor');
        $empresa_query = $this->empresaRepository->allFiltrado();
        $moneda_query = Moneda::query()->orderBy('nombre')->get();
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, RecepcionProveedorListadoFiltros::class);

        return view('stock.recepcion_proveedor.crear', compact('empresa_query', 'moneda_query', 'filtrosQuery'));
    }

    public function guardar(ValidacionRecepcionProveedor $request)
    {
        can('crear-recepcion-proveedor');

        $confirmarAlGuardar = $this->pideConfirmarAlGuardar($request);
        if ($confirmarAlGuardar) {
            can('confirmar-recepcion-proveedor');
        }

        try {
            $recepcion = $this->service->guardar($request->validated());
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        if ($confirmarAlGuardar) {
            return $this->confirmarTrasPersistir(
                $request,
                (int) $recepcion->id,
                'La recepción se guardó en borrador, pero no se pudo confirmar. '
            );
        }

        return redirect()->route('editar_recepcion_proveedor', QueryRetornoListado::paramsRutaEditar(
            $request,
            RecepcionProveedorListadoFiltros::class,
            (int) $recepcion->id
        ))->with('mensaje', 'Recepción creada en BORRADOR. Revise los datos y confirme.');
    }

    public function editar(Request $request, int $id)
    {
        $soloConsulta = $request->query('origen') === 'modal_consulta';

        if ($soloConsulta) {
            if (! can('listar-recepcion-proveedor', false) && ! can('editar-recepcion-proveedor', false)) {
                abort(403);
            }
        }

        // Desde factura/OC/reportes (modo consulta) no aplicar filtro por centro de costo:
        // el operador ya tiene la COM en contexto y suele ser de otro CC (Cuentas a Pagar).
        $recepcion = $this->service->buscar($id, soloFiltroEmpresa: $soloConsulta);
        $recepcion->loadMissing(['ordencompras.proveedores']);

        if (! $soloConsulta) {
            if ($recepcion->estado === 'BORRADOR') {
                if (! can('editar-recepcion-proveedor', false) && ! can('actualizar-recepcion-proveedor', false)) {
                    can('editar-recepcion-proveedor');
                }
            } else {
                can('editar-recepcion-proveedor');
            }
        }

        $empresa_query = $this->empresaRepository->allFiltrado();
        $moneda_query = Moneda::query()->orderBy('nombre')->get();
        $asientoPreview = $this->asientoService->previewParaVista($recepcion);
        $ocultarVolver = $soloConsulta;
        $puedeActualizarRecepcion = can('actualizar-recepcion-proveedor', false);
        $filtrosQuery = $soloConsulta
            ? []
            : QueryRetornoListado::desdeRequest($request, RecepcionProveedorListadoFiltros::class);

        $politicaValidacionAbono = $this->contratoValidacionAbonoService->politicaDeOc($recepcion->ordencompras ?? null);
        $validacionAbono = null;
        if (ContratoValidacionAbonoPoliticaSupport::cortaRecepcion($politicaValidacionAbono)
            && $recepcion->estado === 'BORRADOR'
        ) {
            $validacionAbono = $this->contratoValidacionAbonoService->asegurarParaRecepcion($recepcion);
        } else {
            $validacionAbono = $this->contratoValidacionAbonoService->deRecepcion($recepcion);
        }
        $validacionAbono?->loadMissing(['usuarios', 'plantillas.preguntas', 'respuestas']);
        $urlValidacionAbono = route('editar_validacion_abono_recepcion', ['id' => $recepcion->id]);
        $accionValidacionAbono = 'confirmar la recepción';
        $validacionAbonoCompleta = $validacionAbono?->estaCompleta() ?? ! ($politicaValidacionAbono['aplica'] ?? false);
        $esDevolucion = ($recepcion->tipo ?? '') === Recepcion_Proveedor::TIPO_DEVOLUCION;
        $mostrar_solapa_validacion = ! $esDevolucion
            && ($validacionAbono !== null || (bool) ($politicaValidacionAbono['aplica'] ?? false));

        $ocRecepcion = $recepcion->ordencompras ?? null;
        $ingresosValidacionVivos = 0;
        if ($validacionAbono && $ocRecepcion) {
            $ingresosValidacionVivos = IngresoProveedorConsultaSupport::cantidadEnPeriodo(
                (int) ($ocRecepcion->proveedor_id ?? 0),
                (string) ($validacionAbono->periodo_desde?->format('Y-m-d') ?? ''),
                (string) ($validacionAbono->periodo_hasta?->format('Y-m-d') ?? ''),
                (int) ($ocRecepcion->empresa_id ?? 0) ?: null,
                (int) ($ocRecepcion->id ?? $validacionAbono->ordencompra_id ?? 0) ?: null
            );
        }
        $tickets_ingreso = IngresoProveedorVinculoSupport::ticketsDeRecepcion($recepcion);
        $ocPermiteIngresos = IngresoProveedorVinculoSupport::ocPermiteCargarPersonas($ocRecepcion);
        $mostrar_solapa_ingresos = IngresoProveedorVinculoSupport::usuarioPuedeVerSolapa()
            && ($ocPermiteIngresos || $tickets_ingreso->isNotEmpty());
        $url_nuevo_ticket_ingreso = $mostrar_solapa_ingresos && $ocPermiteIngresos
            ? IngresoProveedorVinculoSupport::urlNuevoTicket([
                'empresa_id' => $ocRecepcion->empresa_id ?? $recepcion->empresa_id ?? null,
                'proveedor_id' => $ocRecepcion->proveedor_id ?? optional($recepcion->proveedores)->id ?? null,
                'ordencompra_id' => $recepcion->ordencompra_id,
            ])
            : null;

        // Una devolución cargada por otro centro de costo solo se puede abrir en modo consulta.
        $devolucionesSoloConsulta = [];
        foreach ($recepcion->devoluciones_confirmadas ?? [] as $devolucion) {
            if ($soloConsulta || ! RecepcionProveedorVisibilidadSupport::recepcionAccesiblePorId((int) $devolucion->id)) {
                $devolucionesSoloConsulta[] = (int) $devolucion->id;
            }
        }

        return view('stock.recepcion_proveedor.editar', compact(
            'recepcion', 'empresa_query', 'moneda_query', 'asientoPreview', 'devolucionesSoloConsulta',
            'soloConsulta', 'ocultarVolver', 'puedeActualizarRecepcion', 'filtrosQuery',
            'politicaValidacionAbono', 'validacionAbono', 'urlValidacionAbono',
            'accionValidacionAbono', 'validacionAbonoCompleta',
            'mostrar_solapa_validacion', 'ingresosValidacionVivos',
            'mostrar_solapa_ingresos', 'tickets_ingreso', 'url_nuevo_ticket_ingreso',
        ));
    }

    public function documentosRelacionados(int $id)
    {
        if (! can('listar-recepcion-proveedor', false) && ! can('editar-recepcion-proveedor', false)) {
            return response()->json(['message' => 'No tiene permisos para esta consulta.'], 403);
        }

        $recepcion = Recepcion_Proveedor::query()->find($id);
        if ($recepcion === null) {
            return response()->json(['message' => 'Recepción no encontrada.'], 404);
        }

        return response()->json(
            CircuitoComprasDocumentosRelacionadosSupport::armarDesdeRecepcion($recepcion)
        );
    }

    public function actualizar(ValidacionRecepcionProveedor $request, int $id)
    {
        can('actualizar-recepcion-proveedor');

        $confirmarAlGuardar = $this->pideConfirmarAlGuardar($request);
        if ($confirmarAlGuardar) {
            can('confirmar-recepcion-proveedor');
        }

        try {
            $this->service->actualizar($id, $request->validated(), $request);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        if ($confirmarAlGuardar) {
            return $this->confirmarTrasPersistir(
                $request,
                $id,
                'La recepción se actualizó, pero no se pudo confirmar. '
            );
        }

        return redirect()->route('editar_recepcion_proveedor', QueryRetornoListado::paramsRutaEditar(
            $request,
            RecepcionProveedorListadoFiltros::class,
            $id
        ))->with('mensaje', 'Recepción actualizada.');
    }

    public function confirmar(Request $request, int $id)
    {
        can('confirmar-recepcion-proveedor');

        try {
            $this->service->confirmar($id);
        } catch (\Throwable $e) {
            return back()->with('mensaje', 'Error al confirmar: '.$e->getMessage());
        }

        return redirect()->route('editar_recepcion_proveedor', QueryRetornoListado::paramsRutaEditar(
            $request,
            RecepcionProveedorListadoFiltros::class,
            $id
        ))->with('mensaje', 'Recepción confirmada. Stock y contabilidad generados.');
    }

    /**
     * Mismo patrón que factura de proveedor: persistir y, si pidieron confirmar, generar stock/asiento/Anita.
     * Si la confirmación falla, el borrador queda grabado y el error se muestra en editar.
     */
    private function confirmarTrasPersistir(Request $request, int $id, string $prefijoError)
    {
        $paramsEditar = QueryRetornoListado::paramsRutaEditar(
            $request,
            RecepcionProveedorListadoFiltros::class,
            $id
        );

        try {
            $this->service->confirmar($id);
        } catch (\Throwable $e) {
            return redirect()->route('editar_recepcion_proveedor', $paramsEditar)
                ->with('mensaje', $prefijoError.'Motivo: '.$e->getMessage());
        }

        return redirect()->route('editar_recepcion_proveedor', $paramsEditar)
            ->with('mensaje', 'Recepción confirmada. Stock y contabilidad generados.');
    }

    private function pideConfirmarAlGuardar(Request $request): bool
    {
        $accion = $request->input('accion');
        if ($accion === 'confirmar') {
            return true;
        }

        return is_array($accion) && in_array('confirmar', $accion, true);
    }

    public function cambiarCotizacion(Request $request, int $id)
    {
        can('cambiar-cotizacion-recepcion-proveedor');

        $request->validate([
            'cotizacion' => 'required|numeric|gt:0',
        ]);

        $nuevaCotizacion = (float) $request->input('cotizacion');
        $recepcion = Recepcion_Proveedor::query()->findOrFail($id);
        $contextoTito = $this->titoRecalculoService->contextoSiHayTito($recepcion);
        if ($contextoTito !== null) {
            $contextoTito['cotizacion_anterior'] = (float) ($recepcion->cotizacion ?: 1);
            $contextoTito['cotizacion_nueva'] = $nuevaCotizacion;
        }

        try {
            $this->cambioCotizacionService->cambiar($id, $nuevaCotizacion);
        } catch (\Throwable $e) {
            return back()->with('mensaje', 'Error al cambiar la cotización: '.$e->getMessage());
        }

        $redirect = back()->with(
            'mensaje',
            'Cotización actualizada en la recepción, asiento contable ERP y Anita (ctamov y recepmov).'
        );
        if ($contextoTito !== null) {
            $redirect->with('abrir_recalcular_tra_tito', $contextoTito);
        }

        return $redirect;
    }

    public function apiPreviewRecalcularTraTito(int $id): JsonResponse
    {
        can('cambiar-cotizacion-recepcion-proveedor');

        try {
            return response()->json($this->titoRecalculoService->preview($id));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiAplicarRecalcularTraTito(Request $request, int $id): JsonResponse
    {
        can('cambiar-cotizacion-recepcion-proveedor');

        $lineaIds = $request->input('linea_ids', []);
        if (! is_array($lineaIds)) {
            $lineaIds = [];
        }

        try {
            return response()->json($this->titoRecalculoService->aplicar($id, $lineaIds));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiPreviewArticuloProveedor(Request $request): JsonResponse
    {
        if (! config('recepcion_proveedor.modal_articulo_proveedor_habilitado')) {
            return response()->json(['requiere_modal' => false, 'lineas' => []]);
        }

        if (! can('crear-recepcion-proveedor', false) && ! can('actualizar-recepcion-proveedor', false)) {
            can('crear-recepcion-proveedor');
        }

        $request->validate([
            'proveedor_id' => 'required|integer|min:1',
            'fecha' => 'nullable|date',
            'items' => 'required|array|min:1',
        ]);

        try {
            $preview = RecepcionProveedorArticuloProveedorSyncSupport::previewDesdeItems(
                (int) $request->input('proveedor_id'),
                $request->input('items', []),
                (string) ($request->input('fecha') ?: date('Y-m-d'))
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(array_merge($preview, [
            'unidades' => RecepcionProveedorArticuloProveedorSyncSupport::unidadesMedidaParaModal(),
        ]));
    }

    public function apiPrecargaOc(Request $request): JsonResponse
    {
        can('crear-recepcion-proveedor');

        $ordencompraId = (int) $request->input('ordencompra_id', 0);
        $numeroOc = (int) $request->input('numero_oc', 0);
        $fechaRecepcion = substr((string) ($request->input('fecha') ?: date('Y-m-d')), 0, 10);

        try {
            if ($ordencompraId > 0) {
                $data = $this->ocResolver->resolverPorId($ordencompraId, true, $fechaRecepcion);
            } elseif ($numeroOc > 0) {
                $data = $this->service->precargaDesdeOc($numeroOc, $fechaRecepcion);
            } else {
                return response()->json(['error' => 'Indique número de OC o seleccione una desde AnitaERP'], 422);
            }
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $oc = $data['cabecera'];
        $importacionCtx = \App\Support\Stock\RecepcionProveedorImportacionSupport::contextoDesdeOrdencompra($oc);

        return response()->json([
            'ordencompra_id' => $oc->id,
            'numeroordencompra' => $oc->numeroordencompra,
            'empresa_id' => $oc->empresa_id,
            'centrocosto_id' => $oc->centrocosto_id,
            'proveedor_id' => $oc->proveedor_id,
            'proveedor_nombre' => optional($oc->proveedores)->nombre,
            'empresa_nombre' => optional($oc->empresas)->nombre,
            'tratamiento' => $oc->tratamiento,
            'descuento_ordencompra' => OrdencompraDescuentoSupport::porcentajeEfectivoDesdeOrdencompra($oc),
            'lineas' => $data['lineas'],
        ] + $importacionCtx);
    }

    /**
     * Cotización de venta del día (tabla cotización / cron BNA) para moneda y fecha de recepción.
     */
    public function apiCotizacionMonedaFecha(Request $request): JsonResponse
    {
        if (! can('crear-recepcion-proveedor', false)
            && ! can('editar-recepcion-proveedor', false)
            && ! can('actualizar-recepcion-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $request->validate([
            'fecha' => 'required|date',
            'moneda_id' => 'required|integer|exists:moneda,id',
        ]);

        $fecha = substr((string) $request->query('fecha'), 0, 10);
        $monedaId = (int) $request->query('moneda_id');
        $cot = ComprobanteProveedorCotizacionSupport::cotizacionVentaDelDia(
            $this->cotizacionQuery,
            $fecha,
            $monedaId
        );

        return response()->json([
            'cotizacion' => $cot,
            'moneda_id' => $monedaId,
            'fecha' => $fecha,
        ]);
    }

    public function apiBuscarOcPendientes(Request $request): JsonResponse
    {
        if (! can('crear-recepcion-proveedor', false) && ! can('editar-recepcion-proveedor', false)) {
            can('crear-recepcion-proveedor');
        }

        $proveedorId = (int) $request->query('proveedor_id', 0) ?: null;
        $consulta = $request->query('q');
        $consulta = is_string($consulta) ? trim($consulta) : null;

        return response()->json(
            RecepcionProveedorOcPendienteSupport::buscar($proveedorId, $consulta !== '' ? $consulta : null)
        );
    }

    public function subirOcr(Request $request, int $id): JsonResponse
    {
        can('ocr-recepcion-proveedor');

        return $this->responderOcr($request, fn (UploadedFile $archivo) => $this->ocrService->procesarArchivo($id, $archivo));
    }

    public function descargarArchivo(Request $request, int $id, int $archivo)
    {
        if (! can('listar-recepcion-proveedor', false) && ! can('editar-recepcion-proveedor', false)) {
            can('listar-recepcion-proveedor');
        }

        $recepcion = $this->repository->find($id);
        $registro = $recepcion->recepcion_proveedor_archivos->firstWhere('id', $archivo);
        if ($registro === null) {
            abort(404);
        }

        $ruta = $this->ocrService->rutaAbsoluta($registro);
        if (! is_file($ruta)) {
            abort(404, 'Archivo no encontrado en el servidor.');
        }

        if ($request->query('inline') === '1') {
            return ArchivoAdjuntoCacheSupport::aplicarAntiCacheNavegador(response()->file($ruta, [
                'Content-Disposition' => 'inline; filename="'.addslashes($registro->nombre).'"',
            ]));
        }

        return response()->download($ruta, $registro->nombre);
    }

    public function procesarOcrPreview(Request $request): JsonResponse
    {
        can('ocr-recepcion-proveedor');

        $ordencompraId = (int) $request->input('ordencompra_id', 0) ?: null;
        $numeroOc = (int) $request->input('numero_oc', 0) ?: null;

        return $this->responderOcr(
            $request,
            fn (UploadedFile $archivo) => $this->ocrService->procesarArchivoPreview($archivo, $ordencompraId, $numeroOc)
        );
    }

    /**
     * @param  callable(UploadedFile): array<string, mixed>  $procesar
     */
    private function responderOcr(Request $request, callable $procesar): JsonResponse
    {
        /** @var UploadedFile|null $archivo */
        $archivo = $request->file('archivo');
        if ($archivo === null || ! $archivo->isValid()) {
            return response()->json(['error' => $this->mensajeErrorSubidaOcr($archivo)], 422);
        }

        $request->validate([
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        try {
            $resultado = $procesar($archivo);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($resultado);
    }

    private function mensajeErrorSubidaOcr(?UploadedFile $archivo): string
    {
        if ($archivo === null) {
            return 'No se recibió el archivo. Si la foto pesa varios MB, el servidor puede rechazarla '
                .'(límite PHP: '.ini_get('upload_max_filesize').'). Recargue la página e intente de nuevo.';
        }

        return match ($archivo->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite de subida del servidor ('
                .ini_get('upload_max_filesize').'). La imagen debería comprimirse automáticamente; recargue la página (Ctrl+F5) e intente otra vez.',
            UPLOAD_ERR_PARTIAL => 'La subida se interrumpió. Intente nuevamente.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
            default => 'No se pudo subir el archivo (código '.$archivo->getError().').',
        };
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-recepcion-proveedor');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->resolverFiltrosListado($request, $busqueda);
        $filtrosQuery = RecepcionProveedorListadoFiltros::paraQueryString($filtros);
        $columnasVisibles = $this->columnasDesdeRequest($request);
        $filtros['_columnas'] = $columnasVisibles;
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            RecepcionProveedorListadoColumnas::RECURSO,
            RecepcionProveedorListadoColumnas::catalogoActivo()
        );

        if (! $formato) {
            return redirect()->route('recepcion_proveedor', $filtrosQuery);
        }

        switch ($formato) {
            case 'PDF':
                $coleccion = $this->repository->leeRecepciones($filtros, false);
                $view = view('stock.recepcion_proveedor.listado', [
                    'coleccion' => $coleccion,
                    'filtros' => $filtros,
                    'filtrosQuery' => $filtrosQuery,
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_recepcion_proveedor.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Recepciones de proveedor',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return (new RecepcionProveedorListadoExport($this->repository))
                    ->parametros($filtros, false, $columnasVisibles, $etiquetas)
                    ->download('recepcion_proveedor.xlsx');

            case 'CSV':
                return (new RecepcionProveedorListadoExport($this->repository))
                    ->parametros($filtros, true, $columnasVisibles, $etiquetas)
                    ->download('recepcion_proveedor.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('recepcion_proveedor', $filtrosQuery);
    }

    public function imprimirCom(Request $request, int $id)
    {
        can('listar-recepcion-proveedor');

        return $this->pdfService->descargarCom($id, $request->boolean('inline'));
    }

    public function verPublico(string $token)
    {
        $row = OperacionPublicaTokenSupport::buscarActivo(
            Recepcion_Proveedor_Token::class,
            $token,
            Recepcion_Proveedor_Token::ACCION_VISUALIZAR
        );
        if ($row === null) {
            return response()->view('stock.prestamo.publico_resultado', [
                'titulo' => 'Enlace no válido',
                'detalle' => 'Este enlace ya fue utilizado, fue invalidado o expiró.',
                'tipo' => 'error',
            ], 410);
        }

        $recepcion = $this->service->buscar((int) $row->recepcion_proveedor_id);
        $recepcion->loadMissing([
            'proveedores',
            'ordencompras',
            'depositos',
            'creousuarios',
            'recepcion_proveedor_articulos.articulos',
        ]);

        return view('stock.recepcion_proveedor.publico_ver', [
            'recepcion' => $recepcion,
            'token' => $token,
        ]);
    }

    public function imprimirComPublico(string $token)
    {
        $row = OperacionPublicaTokenSupport::buscarActivo(
            Recepcion_Proveedor_Token::class,
            $token,
            Recepcion_Proveedor_Token::ACCION_VISUALIZAR
        );
        if ($row === null) {
            return response()->view('stock.prestamo.publico_resultado', [
                'titulo' => 'Enlace no válido',
                'detalle' => 'Este enlace ya fue utilizado, fue invalidado o expiró.',
                'tipo' => 'error',
            ], 410);
        }

        return $this->pdfService->descargarCom((int) $row->recepcion_proveedor_id, true);
    }

    public function crearDevolucion(int $id)
    {
        can('devolver-recepcion-proveedor');
        $recepcion = $this->service->buscar($id);
        if ($recepcion->estado !== Recepcion_Proveedor::ESTADO_CONFIRMADA || $recepcion->tipo !== Recepcion_Proveedor::TIPO_RECEPCION) {
            return redirect('stock/recepcion-proveedor/'.$id.'/editar')
                ->with('mensaje', 'Solo se puede devolver contra una recepción confirmada.');
        }

        try {
            RecepcionProveedorDevolucionDisponibleSupport::assertOrigenSinFacturasCargadas($recepcion);
            RecepcionProveedorDevolucionDisponibleSupport::assertOrigenTieneDisponible($recepcion);
        } catch (\Throwable $e) {
            return redirect('stock/recepcion-proveedor/'.$id.'/editar')
                ->with('mensaje', $e->getMessage());
        }

        $disponiblePorClave = RecepcionProveedorDevolucionDisponibleSupport::disponiblesDesdeOrigen($recepcion);

        return view('stock.recepcion_proveedor.devolucion', [
            'recepcion' => $recepcion,
            'moneda_query' => Moneda::query()->orderBy('nombre')->get(),
            'disponibleDevolucionPorClave' => $disponiblePorClave,
        ]);
    }

    public function guardarDevolucion(ValidacionRecepcionProveedor $request, int $id)
    {
        can('devolver-recepcion-proveedor');

        try {
            $dev = $this->service->crearDevolucion($id, $request->validated());
        } catch (\Throwable $e) {
            return back()->withInput()->with('mensaje', 'Error: '.$e->getMessage());
        }

        return redirect('stock/recepcion-proveedor/'.$dev->id.'/editar')
            ->with('mensaje', 'Devolución registrada y confirmada.');
    }

    public function anular(Request $request, int $id)
    {
        can('anular-recepcion-proveedor');

        try {
            $this->service->anular($id, $request->input('motivo'));
        } catch (\Throwable $e) {
            return back()->with('mensaje', 'Error al anular: '.$e->getMessage());
        }

        return redirect('stock/recepcion-proveedor/'.$id.'/editar')
            ->with('mensaje', 'Recepción anulada. Se revirtió stock, asiento y sincronización Anita.');
    }

    public function eliminar(Request $request, int $id)
    {
        can('borrar-recepcion-proveedor');

        if ($request->ajax()) {
            try {
                $this->service->eliminarBorrador($id);

                return response()->json(['mensaje' => 'ok']);
            } catch (\Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
        }

        try {
            $this->service->eliminarBorrador($id);
        } catch (\Throwable $e) {
            return redirect('stock/recepcion-proveedor')
                ->with('mensaje', 'Error al eliminar: '.$e->getMessage());
        }

        return redirect('stock/recepcion-proveedor')
            ->with('mensaje', 'Borrador de recepción eliminado.');
    }
}
