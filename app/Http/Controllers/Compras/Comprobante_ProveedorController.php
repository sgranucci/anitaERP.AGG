<?php

namespace App\Http\Controllers\Compras;

use App\Exports\Compras\ComprobanteProveedorListadoExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionComprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Archivo;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Proveedor;
use App\Models\Stock\Recepcion_Proveedor;
use App\Repositories\Compras\Comprobante_ProveedorRepositoryInterface;
use App\Repositories\Compras\Concepto_IvacompraRepositoryInterface;
use App\Repositories\Compras\Tipotransaccion_CompraRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Services\Compras\ComprobanteProveedorBloqueoPagoService;
use App\Services\Compras\ComprobanteProveedorComplianceValidacionService;
use App\Services\Compras\ComprobanteProveedorPersistenciaService;
use App\Services\Compras\PrecargaComprobanteMarcarCargadaAnitaService;
use App\Services\Compras\ComprobanteProveedorPrefillService;
use App\Services\Compras\ComprobanteProveedorLeyendaOcIaService;
use App\Services\Compras\ComprobanteProveedorRecepcionesSupport;
use App\Services\Compras\ComprobanteProveedorComLegajoResolucionService;
use App\Services\Compras\ComprobanteProveedorContabilizarService;
use App\Services\Compras\ComprobanteProveedorEliminarService;
use App\Services\Compras\ComprobanteProveedorAsientoService;
use App\Services\Compras\ComprobanteProveedorInternoPdfService;
use App\Services\Compras\Tracking\TrackingPdfResolverService;
use App\Queries\Configuracion\CotizacionQueryInterface;
use App\Support\Archivos\ArchivoAdjuntoCacheSupport;
use App\Support\Compras\CircuitoComprasDocumentosRelacionadosSupport;
use App\Support\Compras\ComprobanteProveedorImportacionSupport;
use App\Support\Compras\ComprobanteProveedorArchivoPathSupport;
use App\Support\Compras\ComprobanteProveedorArchivoTipos;
use App\Support\Compras\ComprobanteProveedorComContabilidadSupport;
use App\Support\Compras\ComprobanteProveedorControlesConfigSupport;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use App\Support\Compras\ComprobanteProveedorDuplicadoException;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Compras\ComprobanteProveedorYaExistenteEnAnitaException;
use App\Support\Compras\PrecargaComprobanteEstados;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport;
use App\Support\Compras\OrdencompraLegajoDocumentoTipoSupport;
use App\Support\Compras\OrdencompraSectorVisibilidadSupport;
use App\Support\Compras\ComprobanteProveedorListadoColumnas;
use App\Support\Compras\ComprobanteProveedorListadoFiltros;
use App\Support\Compras\ComprobanteProveedorListadoPreferenciasUsuario;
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
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ProveedorSuspendidoOperacionSupport;
use App\Support\Compras\ComprobanteProveedorIngresoEgresoEdicionSupport;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Compras\ComprobanteProveedorReversoAsientoEspejoSupport;
use App\Support\Compras\ComprobanteProveedorTipoCargaSesion;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Compras\ComprobanteProveedorRetornoLegajoSupport;
use App\Support\Compras\ComprobanteProveedorPagoSupport;
use App\Support\Compras\ComprobanteProveedorAsientoPreviewSupport;
use App\Support\Compras\ComprobanteProveedorCupoNcLegajoSupport;
use App\Support\Compras\ComprobanteProveedorToleranciaImporteSupport;
use App\Support\Compras\OrdencompraLegajoGastronomiaSupport;
use App\Support\Compras\OrdencompraEnvioCuentasAPagarGateSupport;
use App\Support\Compras\TipotransaccionCompraAsientoSupport;
use App\Support\Compras\TipotransaccionCompraBienUsoSupport;
use App\Services\Compras\ComprobanteProveedorBienUsoProvisorioService;
use App\Services\Compras\ComprobanteProveedorReversoContableService;
use App\Support\Compras\ComprobanteProveedorReversoContableSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Compras\PrecargaFacturaScanPathResolver;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorNumeroOcSupport;
use App\Services\Arca\ConstanciaInscripcionService;
use App\Support\Ventas\ArcaPadronImpuestosClienteValidacion;
use App\Support\Compras\ProveedorFacturasApocrifasSupport;
use Illuminate\Http\Request;
use App\Support\Listado\RecuerdaFiltrosListado;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class Comprobante_ProveedorController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_comprobante_proveedor';

    public function __construct(
        private Comprobante_ProveedorRepositoryInterface $comprobanteRepository,
        private EmpresaRepositoryInterface $empresaRepository,
        private Tipotransaccion_CompraRepositoryInterface $tipotransaccionCompraRepository,
        private Concepto_IvacompraRepositoryInterface $conceptoIvacompraRepository,
        private MonedaRepositoryInterface $monedaRepository,
        private ComprobanteProveedorPrefillService $prefillService,
        private ComprobanteProveedorPersistenciaService $persistenciaService,
        private PrecargaFacturaScanPathResolver $facturaScanPathResolver,
        private ComprobanteProveedorArchivoPathSupport $archivoPathSupport,
        private ComprobanteProveedorContabilizarService $contabilizarService,
        private ComprobanteProveedorEliminarService $eliminarService,
        private ComprobanteProveedorRecepcionesSupport $recepcionesSupport,
        private ComprobanteProveedorAsientoService $asientoService,
        private ComprobanteProveedorAsientoPreviewSupport $asientoPreviewSupport,
        private PrecargaProveedorNumeroOcSupport $numeroOcSupport,
        private ComprobanteProveedorComLegajoResolucionService $comLegajoResolucion,
        private CotizacionQueryInterface $cotizacionQuery,
        private PrecargaComprobanteMarcarCargadaAnitaService $marcarCargadaAnitaService,
        private TrackingPdfResolverService $trackingPdfResolver,
        private ComprobanteProveedorInternoPdfService $pdfInternoService,
        private ComprobanteProveedorBienUsoProvisorioService $bienUsoProvisorioService,
        private ComprobanteProveedorReversoContableService $reversoContableService,
    ) {}

    public function index(Request $request)
    {
        can('listar-comprobante-proveedor');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'comprobante_proveedor', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        ComprobanteProveedorTipoCargaSesion::olvidar();

        $armado = $this->armarListado($request);
        if ($armado instanceof \Illuminate\Http\RedirectResponse) {
            return $armado;
        }

        $armado['filtrosQuery'] = $this->recordarFiltrosListadoSiCorresponde($request, $armado['filtrosQuery'] ?? []);

        return view('compras.comprobante_proveedor.index', $armado + [
            'empresa_query' => $this->empresaRepository->allFiltrado(),
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-comprobante-proveedor');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->resolverFiltrosListado($request, $busqueda);
        $filtrosQuery = ComprobanteProveedorListadoFiltros::paraQueryString($filtros);
        $columnasVisibles = $this->columnasDesdeRequest($request);
        $filtros['_columnas'] = $columnasVisibles;
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ComprobanteProveedorListadoColumnas::RECURSO,
            ComprobanteProveedorListadoColumnas::catalogoActivo()
        );

        if (! $formato) {
            return redirect()->route('comprobante_proveedor', $filtrosQuery);
        }

        switch ($formato) {
            case 'PDF':
                $datas = $this->comprobanteRepository->leeComprobanteProveedor($filtros, false);
                $view = \View::make('compras.comprobante_proveedor.listado', [
                    'datas' => $datas,
                    'filtros' => $filtros,
                    'filtrosQuery' => $filtrosQuery,
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_comprobante_proveedor.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Comprobantes de proveedor',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return (new ComprobanteProveedorListadoExport($this->comprobanteRepository))
                    ->parametros($filtros, false, $columnasVisibles, $etiquetas)
                    ->download('comprobante_proveedor.xlsx');

            case 'CSV':
                return (new ComprobanteProveedorListadoExport($this->comprobanteRepository))
                    ->parametros($filtros, true, $columnasVisibles, $etiquetas)
                    ->download('comprobante_proveedor.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('comprobante_proveedor', $filtrosQuery);
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-comprobante-proveedor');

        $filtros = $this->resolverFiltrosListado($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = ComprobanteProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $filtros['_columnas'] = ListadoGrillaConfigSupport::keysVisibles($layout);
        $page = $this->comprobanteRepository->leeComprobanteProveedor($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            ComprobanteProveedorListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            ComprobanteProveedorListadoFiltros::camposOrdenables()
        );
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== []
            ? $this->comprobanteRepository->cortesComprobanteProveedor($filtrosCortes)
            : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => ComprobanteProveedorListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-comprobante-proveedor');

        $filtros = $this->resolverFiltrosListado($request);
        $layout = ComprobanteProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            ComprobanteProveedorListadoColumnas::RECURSO,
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
                    ComprobanteProveedorListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
                'formato' => ListadoVisualSupport::normalizarFormato($request->input('formato'), ComprobanteProveedorListadoFiltros::camposOrdenables()),
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('comprobante_proveedor', ComprobanteProveedorListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, ComprobanteProveedorListadoColumnas::RECURSO);
        $qs = ComprobanteProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('comprobante_proveedor', $qs)
            ->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-comprobante-proveedor');
        $ok = ListadoVistaSupport::eliminar($id, ComprobanteProveedorListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('comprobante_proveedor', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-comprobante-proveedor');
        $layout = ComprobanteProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, ComprobanteProveedorListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            ComprobanteProveedorListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = $this->resolverFiltrosListado($request);
        $qs = ComprobanteProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('comprobante_proveedor', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-comprobante-proveedor');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            ComprobanteProveedorListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(ComprobanteProveedorListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            'comprobante_proveedor',
            ComprobanteProveedorListadoFiltros::paraQueryString($this->resolverFiltrosListado($request))
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function crear(Request $request)
    {
        can('crear-comprobante-proveedor');

        $prefill = $this->prefillService->construirDesdeRequest($request);

        $facturaYaEnAnita = $this->avisoFacturaYaMarcadaEnErpDesdePrefill($prefill);
        if (($facturaYaEnAnita['ya_marcada'] ?? false) === true) {
            return redirect()
                ->route('precarga_comprobante_proveedor', ['estado' => PrecargaComprobanteEstados::CARGADA_ANITA])
                ->with('errores', [$facturaYaEnAnita['mensaje'] ?? 'Esta precarga ya está marcada como cargada en Anita.']);
        }

        return view('compras.comprobante_proveedor.crear', array_merge(
            $this->datosFormulario($prefill),
            [
                'facturaYaEnAnita' => $facturaYaEnAnita,
                'retornoListadoQuery' => $this->queryRetornoListado($request),
                'retornoLegajo' => ComprobanteProveedorRetornoLegajoSupport::paraVista(
                    $request,
                    (int) ($prefill['data']->ordencompra_id ?? 0)
                ),
            ]
        ));
    }

    public function opcionesCarga(Request $request)
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('listar-precarga-proveedores', false)
            && ! can('crear-precarga-proveedores', false)) {
            abort(403);
        }

        $pedido = (string) $request->query('tipo', '');
        if (ComprobanteProveedorTipoCargaSesion::esValido($pedido)) {
            ComprobanteProveedorTipoCargaSesion::recordar($pedido);
        }
        $tipo = ComprobanteProveedorTipoCargaSesion::esValido($pedido)
            ? $pedido
            : ComprobanteProveedorTipoCargaSesion::actual();
        if ($pedido === '' && in_array($tipo, [
            ComprobanteProveedorTipoCargaSesion::SIN_OC,
            ComprobanteProveedorTipoCargaSesion::PRECARGA,
        ], true)) {
            return redirect()->to(ComprobanteProveedorTipoCargaSesion::urlContinuar($tipo));
        }

        return view('compras.comprobante_proveedor.opciones_carga', [
            'pdfIaHabilitado' => (bool) config('comprobante_proveedor_pdf_ia.habilitado'),
            'tipoCargaRecordado' => $tipo ?? '',
        ]);
    }

    public function recordarTipoCarga(Request $request)
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('listar-precarga-proveedores', false)
            && ! can('crear-precarga-proveedores', false)) {
            abort(403);
        }

        $tipo = (string) $request->query('tipo', '');
        if (! ComprobanteProveedorTipoCargaSesion::esValido($tipo)) {
            return redirect()->route('comprobante_proveedor_opciones_carga');
        }

        ComprobanteProveedorTipoCargaSesion::recordar($tipo);

        return redirect()->to(ComprobanteProveedorTipoCargaSesion::urlContinuar($tipo));
    }

    public function resolverOrdencompraParaAlta(Request $request): JsonResponse
    {
        can('crear-comprobante-proveedor');

        try {
            $numeroOc = $this->numeroOcSupport->normalizar($request->input('numero_oc', ''));
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $ordencompra = Ordencompra::query()
            ->where('numeroordencompra', (int) $numeroOc)
            ->orderByDesc('id')
            ->first();

        if (! $ordencompra) {
            return response()->json([
                'ok' => false,
                'message' => 'No existe orden de compra «'.$numeroOc.'» en el ERP.',
            ], 404);
        }

        ComprobanteProveedorTipoCargaSesion::recordar(ComprobanteProveedorTipoCargaSesion::OC);

        return response()->json([
            'ok' => true,
            'ordencompra_id' => (int) $ordencompra->id,
            'numero_oc' => $numeroOc,
            'redirect' => route('crear_comprobante_proveedor', ['ordencompra_id' => $ordencompra->id]),
        ]);
    }

    public function guardar(ValidacionComprobante_Proveedor $request)
    {
        can('crear-comprobante-proveedor');

        try {
            $comprobante = $this->persistenciaService->crearDesdeRequest($request);
            $this->aplicarExclusionCircuitoPago($request, $comprobante);
        } catch (ComprobanteProveedorDuplicadoException $e) {
            return $this->respuestaComprobanteDuplicado($e);
        } catch (ComprobanteProveedorYaExistenteEnAnitaException $e) {
            return $this->respuestaFacturaYaEnAnita($request, $e);
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errores', [$this->mensajeErrorPersistencia('No se pudo guardar el comprobante', $e)]);
        }

        $mensaje = 'Comprobante de proveedor guardado en borrador.';
        $avisos = $this->persistenciaService->ultimosAvisosControles();
        try {
            ComprobanteProveedorImportacionSupport::sincronizarDesdeRequest($comprobante, $request);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->route(
                    'editar_comprobante_proveedor',
                    ['id' => $comprobante->id]
                        + $this->queryRetornoListado($request)
                        + ComprobanteProveedorRetornoLegajoSupport::queryParams($request)
                )
                ->with('errores', [
                    'El comprobante se guardó, pero no se asoció a la carpeta de importación: '.$e->getMessage(),
                ]);
        }

        $contabilizarAlGuardar = $request->input('accion') === 'contabilizar';
        if ($contabilizarAlGuardar) {
            can('contabilizar-comprobante-proveedor');
            try {
                $this->contabilizarService->contabilizar((int) $comprobante->id);
            } catch (ComprobanteProveedorYaExistenteEnAnitaException $e) {
                return $this->respuestaFacturaYaEnAnita(
                    $request,
                    $e,
                    'El comprobante se guardó en borrador, pero no se pudo confirmar. No se generó asiento ni cuenta corriente',
                    (int) $comprobante->id,
                );
            } catch (\Throwable $e) {
                return $this->conAvisosControles(
                    redirect()
                        ->route(
                            'editar_comprobante_proveedor',
                            ['id' => $comprobante->id]
                                + $this->queryRetornoListado($request)
                                + ComprobanteProveedorRetornoLegajoSupport::queryParams($request)
                        )
                        ->with('errores', [
                            'El comprobante se guardó en borrador, pero no se pudo contabilizar. '
                            .'El aviso permanece en esta pantalla hasta que se complete. Motivo: '.$e->getMessage(),
                        ]),
                    $avisos
                );
            }

            return $this->conAvisosControles(
                $this->redirectTrasContabilizar(
                    $request,
                    $comprobante,
                    $this->mensajeContabilizadoConLegajo($comprobante)
                ),
                $avisos
            );
        }

        return $this->conAvisosControles(
            $this->redirectTrasGuardarComprobante($request, $comprobante, $mensaje, 'editar'),
            $avisos
        );
    }

    public function editar(Request $request, int $id)
    {
        // Listar alcanza para consultar (Control de Gestión, circuito). Actualizar sigue exigiendo su permiso.
        if (! can('editar-comprobante-proveedor', false)
            && ! can('listar-comprobante-proveedor', false)
            && ! can('listar-comprobantes-pdf-lote', false)) {
            can('editar-comprobante-proveedor');
        }

        $comprobante = $this->comprobanteRepository->find($id);
        if (! $comprobante) {
            abort(404);
        }

        $this->assertComprobanteEnAlcanceOc($id);

        $prefill = $this->prefillService->paraEdicion($comprobante);

        $bienUsoModal = $this->bienUsoProvisorioService->datosModal($comprobante);

        return view('compras.comprobante_proveedor.editar', $this->datosFormulario($prefill) + [
            'retornoListadoQuery' => $this->queryRetornoListado($request),
            'retornoLegajo' => ComprobanteProveedorRetornoLegajoSupport::paraVista(
                $request,
                (int) ($comprobante->ordencompra_id ?? 0)
            ),
            'bien_uso_modal' => $bienUsoModal,
            'abrir_modal_bienes_uso' => (bool) session('abrir_modal_bienes_uso'),
            'puede_cargar_bienes_uso' => ($bienUsoModal['puede'] ?? false)
                && (
                    can('crear-bien-uso', false)
                    || can('contabilizar-comprobante-proveedor', false)
                    || can('editar-comprobante-proveedor', false)
                ),
        ]);
    }

    public function guardarBienesUsoProvisorios(Request $request, int $id)
    {
        if (! can('crear-bien-uso', false)
            && ! can('contabilizar-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)
        ) {
            can('crear-bien-uso');
        }

        $comprobante = $this->comprobanteRepository->find($id);
        if (! $comprobante) {
            abort(404);
        }

        $renglones = $request->input('renglones', []);
        if (! is_array($renglones)) {
            $renglones = [];
        }

        try {
            $creados = $this->bienUsoProvisorioService->crearDesdeComprobante($comprobante, $renglones);
        } catch (\Throwable $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $id] + $this->queryRetornoListado($request))
                ->with('error', $e->getMessage());
        }

        $ids = array_map(static fn ($b) => (int) $b->id, $creados);
        $urlListado = route('bien_uso', [
            'comprobante_proveedor_id' => (int) $comprobante->id,
            'filtro_estado' => 'P',
        ]);
        $mensaje = count($creados) === 1
            ? 'Se creó 1 bien de uso provisorio (id '.$ids[0].'). Está en estado Provisorio: en Bienes de uso usá el filtro «Provisorio».'
            : 'Se crearon '.count($creados).' bienes de uso provisorios (ids '.implode(', ', $ids).'). Están en estado Provisorio: en Bienes de uso usá el filtro «Provisorio».';

        if ($request->expectsJson() || $request->ajax()) {
            // Persiste para el reload de la factura (includes.mensaje).
            session()->flash('mensaje', $mensaje);

            return response()->json([
                'ok' => true,
                'message' => $mensaje,
                'ids' => $ids,
                'url_listado' => $urlListado,
            ]);
        }

        return redirect()
            ->route('editar_comprobante_proveedor', ['id' => $id] + $this->queryRetornoListado($request))
            ->with('mensaje', $mensaje);
    }

    public function documentosRelacionados(int $id)
    {
        if (! can('listar-comprobante-proveedor', false) && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'No tiene permisos para esta consulta.'], 403);
        }

        $comprobante = $this->comprobanteRepository->find($id);
        if (! $comprobante) {
            return response()->json(['message' => 'Comprobante no encontrado.'], 404);
        }

        return response()->json(
            CircuitoComprasDocumentosRelacionadosSupport::armarDesdeComprobanteProveedor($comprobante)
        );
    }

    public function actualizar(ValidacionComprobante_Proveedor $request, int $id)
    {
        can('actualizar-comprobante-proveedor');

        try {
            $this->persistenciaService->actualizarDesdeRequest($request, $id);
            $comprobanteSync = $this->comprobanteRepository->find($id);
            if ($comprobanteSync) {
                ComprobanteProveedorImportacionSupport::sincronizarDesdeRequest($comprobanteSync, $request);
            }
        } catch (ComprobanteProveedorDuplicadoException $e) {
            return $this->respuestaComprobanteDuplicado($e, quedarseEnFormulario: true);
        } catch (ComprobanteProveedorYaExistenteEnAnitaException $e) {
            return $this->respuestaFacturaYaEnAnita($request, $e, 'No se pudo actualizar el comprobante');
        } catch (\App\Exceptions\Contable\PeriodoContableCerradoException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errores', [$e->getMessage()])
                ->with('errores_titulo', 'Período cerrado');
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errores', [$e->getMessage()]);
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errores', [$this->mensajeErrorPersistencia('No se pudo actualizar el comprobante', $e)]);
        }

        $mensaje = 'Comprobante de proveedor actualizado.';
        $avisos = $this->persistenciaService->ultimosAvisosControles();

        if ($request->input('accion') === 'contabilizar') {
            can('contabilizar-comprobante-proveedor');
            try {
                $this->contabilizarService->contabilizar($id);
            } catch (ComprobanteProveedorYaExistenteEnAnitaException $e) {
                return $this->respuestaFacturaYaEnAnita(
                    $request,
                    $e,
                    'El comprobante se guardó, pero no se pudo confirmar. No se generó asiento ni cuenta corriente',
                    $id,
                );
            } catch (\Throwable $e) {
                return $this->conAvisosControles(
                    redirect()
                        ->route(
                            'editar_comprobante_proveedor',
                            ['id' => $id]
                                + $this->queryRetornoListado($request)
                                + ComprobanteProveedorRetornoLegajoSupport::queryParams($request)
                        )
                        ->with('errores', [
                            'El comprobante se guardó, pero no se pudo contabilizar. '
                            .'El aviso permanece en esta pantalla hasta que se complete. Motivo: '.$e->getMessage(),
                        ]),
                    $avisos
                );
            }

            $comprobante = $this->comprobanteRepository->find($id);

            return $this->conAvisosControles(
                $this->redirectTrasContabilizar(
                    $request,
                    $comprobante,
                    $this->mensajeContabilizadoConLegajo($comprobante)
                ),
                $avisos
            );
        }

        return $this->conAvisosControles(
            $this->redirectTrasGuardarComprobante(
                $request,
                $this->comprobanteRepository->find($id),
                $mensaje,
                'index'
            ),
            $avisos
        );
    }

    /**
     * Constatación ARCA WSCDC en vivo (async). Se dispara cuando la cabecera ya tiene
     * todos los datos del CmpReq; el grabado reutiliza el token y no vuelve a llamar al WS.
     */
    public function apiConstatarWscdc(Request $request, ComprobanteProveedorComplianceValidacionService $compliance): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $total = $request->input('total', 0);
        if (! is_numeric($total)) {
            $total = \App\Support\Contable\MontoEsArSupport::parse($total);
        }

        $payload = [
            'empresa_id' => (int) $request->input('empresa_id', 0),
            'proveedor_id' => (int) $request->input('proveedor_id', 0),
            'tipotransaccion_compra_id' => (int) $request->input('tipotransaccion_compra_id', 0),
            'letra' => strtoupper(substr(trim((string) $request->input('letra', '')), 0, 1)),
            'sucursal' => (int) $request->input('sucursal', 0),
            'numerocomprobante' => (int) $request->input('numerocomprobante', 0),
            'fechacomprobante' => (string) $request->input('fechacomprobante', ''),
            'total' => (float) $total,
            'numerocae' => (string) $request->input('numerocae', ''),
            'tipo_autorizacion' => (string) $request->input('tipo_autorizacion', ''),
        ];

        $out = $compliance->constatarEnVivo($payload);

        return response()->json([
            'ok' => (bool) ($out['ok'] ?? false),
            'aplica' => (bool) ($out['aplica'] ?? false),
            'listo' => (bool) ($out['listo'] ?? false),
            'fingerprint' => (string) ($out['fingerprint'] ?? ''),
            'token' => $out['token'] ?? null,
            'mensaje' => $out['mensaje'] ?? null,
            'errores' => $out['errores'] ?? [],
            'avisos' => $out['avisos'] ?? [],
            'total_arca' => $out['total_arca'] ?? null,
            'bloquear' => filter_var(config('arca_wscdc.comprobante.bloquear_al_fallar', true), FILTER_VALIDATE_BOOLEAN)
                && ! ($out['ok'] ?? false)
                && ($out['aplica'] ?? false)
                && ($out['listo'] ?? false)
                && empty(($out['wscdc']['ws_caido'] ?? false)),
        ]);
    }

    /**
     * Aviso temprano (como Anita): al completar letra/sucursal/número verifica ERP + Anita
     * sin esperar a Guardar/Contabilizar. Pensado para carga sin OC (y también con datos editables).
     */
    public function apiVerificarDuplicadoCabecera(Request $request): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $empresaId = (int) $request->input('empresa_id', 0);
        $tipoId = (int) $request->input('tipotransaccion_compra_id', 0);
        $letra = strtoupper(substr(trim((string) $request->input('letra', '')), 0, 1));
        $sucursal = (int) $request->input('sucursal', 0);
        $numero = (int) $request->input('numerocomprobante', 0);
        $proveedorId = (int) $request->input('proveedor_id', 0) ?: null;
        $documentoEventual = trim((string) $request->input('proveedor_documento_eventual', ''));
        $excluirComprobanteId = (int) $request->input('excluir_comprobante_id', 0) ?: null;
        $excluirPrecargaId = (int) $request->input('excluir_precarga_id', 0) ?: null;
        $esFce = $request->exists('es_fce') ? $request->boolean('es_fce') : null;

        $erp = ComprobanteProveedorUnicidadSupport::consultarDuplicadoCabecera(
            $empresaId,
            $tipoId,
            $letra,
            $sucursal,
            $numero,
            $proveedorId,
            $documentoEventual !== '' ? $documentoEventual : null,
            $excluirComprobanteId,
            $excluirPrecargaId,
            $esFce,
        );

        $intercompany = ComprobanteProveedorUnicidadSupport::consultarAvisoIntercompanyCabecera(
            $empresaId,
            $tipoId,
            $letra,
            $sucursal,
            $numero,
            $proveedorId,
            $documentoEventual !== '' ? $documentoEventual : null,
            $excluirComprobanteId,
            $esFce,
        );
        $htmlIntercompany = '';
        if ($intercompany['hay_aviso'] ?? false) {
            $htmlIntercompany = view('compras.comprobante_proveedor.partials.aviso_intercompany_cabecera', [
                'titulo' => $intercompany['titulo'] ?? null,
                'mensaje' => $intercompany['mensaje'] ?? null,
                'comprobantes' => $intercompany['comprobantes'] ?? [],
            ])->render();
        }

        if (! ($erp['listo'] ?? false)) {
            return response()->json([
                'ok' => true,
                'listo' => false,
                'duplicado' => false,
                'fuente' => null,
                'mensaje' => null,
                'html' => '',
                'url_editar' => null,
                'aviso_intercompany' => false,
                'html_intercompany' => '',
                'mensaje_intercompany' => null,
            ]);
        }

        if ($erp['duplicado'] ?? false) {
            $comprobanteIdDup = (int) ($erp['comprobante_id'] ?? 0);
            $urlEditar = $comprobanteIdDup > 0
                ? route('editar_comprobante_proveedor', ['id' => $comprobanteIdDup])
                : null;
            $html = view('compras.comprobante_proveedor.partials.aviso_duplicado_cabecera', [
                'fuente' => $erp['fuente'],
                'titulo' => $erp['titulo'] ?? null,
                'mensaje' => $erp['mensaje'],
                'comprobanteId' => $comprobanteIdDup ?: null,
                'precargaId' => (int) ($erp['precarga_id'] ?? 0) ?: null,
                'urlEditar' => $urlEditar,
            ])->render();

            return response()->json([
                'ok' => true,
                'listo' => true,
                'duplicado' => true,
                'fuente' => $erp['fuente'],
                'mensaje' => $erp['mensaje'],
                'comprobante_id' => $comprobanteIdDup ?: null,
                'precarga_id' => (int) ($erp['precarga_id'] ?? 0) ?: null,
                'url_editar' => $urlEditar,
                'html' => $html,
                'bloquea_contabilizar' => true,
                'aviso_intercompany' => (bool) ($intercompany['hay_aviso'] ?? false),
                'html_intercompany' => $htmlIntercompany,
                'mensaje_intercompany' => $intercompany['mensaje'] ?? null,
            ]);
        }

        return response()->json([
            'ok' => true,
            'listo' => true,
            'duplicado' => false,
            'fuente' => null,
            'mensaje' => null,
            'html' => '',
            'url_editar' => null,
            'bloquea_contabilizar' => false,
            'aviso_intercompany' => (bool) ($intercompany['hay_aviso'] ?? false),
            'html_intercompany' => $htmlIntercompany,
            'mensaje_intercompany' => $intercompany['mensaje'] ?? null,
        ]);
    }

    /**
     * Aviso al abrir edición/alta con comprobante o precarga ya conocidos (AJAX).
     */
    public function apiAvisoFacturaYaEnAnita(Request $request): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $comprobanteId = (int) $request->query('comprobante_id', 0);
        if ($comprobanteId > 0) {
            $comprobante = Comprobante_Proveedor::query()->find($comprobanteId);
            if (! $comprobante) {
                return response()->json(['ok' => true, 'aviso' => null, 'html' => '']);
            }

            return $this->respuestaAvisoDuplicadoErp(
                ComprobanteProveedorUnicidadSupport::consultarDuplicadoCabecera(
                    (int) ($comprobante->empresa_id ?? 0),
                    (int) ($comprobante->tipotransaccion_compra_id ?? 0),
                    (string) ($comprobante->letra ?? ''),
                    (int) ($comprobante->sucursal ?? 0),
                    (int) ($comprobante->numerocomprobante ?? 0),
                    (int) ($comprobante->proveedor_id ?? 0) ?: null,
                    $comprobante->proveedor_documento_eventual ?? null,
                    (int) $comprobante->id,
                    (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0) ?: null,
                    (bool) ($comprobante->es_fce ?? false),
                )
            );
        }

        $precargaId = (int) $request->query('precarga_id', 0);
        if ($precargaId <= 0) {
            return response()->json(['ok' => true, 'aviso' => null]);
        }

        $precarga = Precarga_Comprobante_Proveedor::query()->find($precargaId);
        if (! $precarga) {
            return response()->json(['ok' => true, 'aviso' => null]);
        }

        $aviso = $this->marcarCargadaAnitaService->avisoSiYaExisteEnAnita($precarga);
        if ($aviso === null) {
            return response()->json(['ok' => true, 'aviso' => null, 'html' => '']);
        }

        if (! empty($aviso['ya_marcada'])) {
            $aviso['precarga_id'] = $precargaId;
            $html = view('compras.precarga_comprobante_proveedor.partials.aviso_ya_en_anita', [
                'facturaYaEnAnita' => $aviso,
            ])->render();

            return response()->json([
                'ok' => true,
                'aviso' => $aviso,
                'html' => $html,
                'ya_marcada' => true,
            ]);
        }

        return $this->respuestaAvisoDuplicadoErp($aviso);
    }

    /**
     * @param  array<string, mixed>  $erp
     */
    private function respuestaAvisoDuplicadoErp(array $erp): JsonResponse
    {
        if (! ($erp['duplicado'] ?? false)) {
            return response()->json(['ok' => true, 'aviso' => null, 'html' => '']);
        }

        $comprobanteIdDup = (int) ($erp['comprobante_id'] ?? 0);
        $precargaIdDup = (int) ($erp['precarga_id'] ?? 0);
        $html = view('compras.comprobante_proveedor.partials.aviso_duplicado_cabecera', [
            'fuente' => $erp['fuente'] ?? null,
            'titulo' => $erp['titulo'] ?? null,
            'mensaje' => $erp['mensaje'] ?? '',
            'comprobanteId' => $comprobanteIdDup ?: null,
            'precargaId' => $precargaIdDup ?: null,
            'urlEditar' => $comprobanteIdDup > 0
                ? route('editar_comprobante_proveedor', ['id' => $comprobanteIdDup])
                : null,
        ])->render();

        return response()->json([
            'ok' => true,
            'aviso' => [
                'mensaje' => $erp['mensaje'] ?? null,
                'fuente' => $erp['fuente'] ?? null,
                'comprobante_id' => $comprobanteIdDup ?: null,
                'precarga_id' => $precargaIdDup ?: null,
            ],
            'html' => $html,
            'ya_marcada' => false,
        ]);
    }

    public function apiSincronizarOcComAlta(Request $request): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $precargaId = (int) $request->query('precarga_id', 0);
        $ordencompraId = (int) $request->query('ordencompra_id', 0);
        $ocImportada = false;

        if ($precargaId > 0) {
            $precarga = Precarga_Comprobante_Proveedor::query()->find($precargaId);
            $nro = (int) preg_replace('/\D/', '', (string) ($precarga->numeroordencompra ?? ''));
            if ($nro > 0) {
                $antes = Ordencompra::query()->where('numeroordencompra', $nro)->exists();
                $oc = $this->prefillService->traerOrdencompraDesdeAnitaSiFalta($nro);
                $ocImportada = $oc !== null && ! $antes;
                if ($oc) {
                    $ordencompraId = (int) $oc->id;
                }
            }
        }

        $stats = [
            'claves' => 0,
            'importadas' => 0,
            'vinculadas' => 0,
            'omitidas' => 0,
            'errores' => [],
        ];
        if ($ordencompraId > 0) {
            $stats = $this->recepcionesSupport->sincronizarDesdeAnita($ordencompraId);
        }

        $nuevasCom = (int) ($stats['importadas'] ?? 0) + (int) ($stats['vinculadas'] ?? 0);
        $reload = $ocImportada || $nuevasCom > 0;

        $mensaje = null;
        if ($reload) {
            $partes = [];
            if ($ocImportada) {
                $partes[] = 'se importó la orden de compra';
            }
            if ($nuevasCom > 0) {
                $partes[] = $nuevasCom.' recepción(es) COM';
            }
            $mensaje = 'Anita: '.implode(' y ', $partes).'. Recargando el alta…';
        }

        return response()->json([
            'ok' => true,
            'reload' => $reload,
            'ordencompra_id' => $ordencompraId > 0 ? $ordencompraId : null,
            'oc_importada' => $ocImportada,
            'com' => $stats,
            'mensaje' => $mensaje,
        ]);
    }

    public function apiSugerirLeyendaOc(Request $request, ComprobanteProveedorLeyendaOcIaService $leyendaOcIa): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $ordencompraId = (int) $request->query('ordencompra_id', 0);
        if ($ordencompraId <= 0) {
            return response()->json(['ok' => false, 'leyenda' => '', 'message' => 'Falta la orden de compra.'], 422);
        }

        if (! OrdencompraSectorVisibilidadSupport::ocEstaEnAlcance($ordencompraId)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $ordencompra = Ordencompra::query()->find($ordencompraId);
        if (! $ordencompra) {
            return response()->json(['ok' => false, 'leyenda' => '', 'message' => 'Orden de compra no encontrada.'], 404);
        }

        $empresasAsignadas = collect(session('usuario_empresas'))->pluck('id')->map(fn ($id) => (int) $id)->filter()->all();
        if ($empresasAsignadas !== [] && ! in_array((int) $ordencompra->empresa_id, $empresasAsignadas, true)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $resultado = $leyendaOcIa->sugerir($ordencompra);

        return response()->json([
            'ok' => (bool) ($resultado['ok'] ?? false),
            'leyenda' => (string) ($resultado['leyenda'] ?? ''),
            'fuente' => (string) ($resultado['fuente'] ?? ''),
            'error' => $resultado['error'] ?? null,
        ]);
    }

    public function apiCotizacionMonedaFecha(Request $request): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)
            && ! can('actualizar-comprobante-proveedor', false)
            && ! can('aplicar-cuentacorriente-proveedor', false)
            && ! can('crear-pagoproveedor', false)
            && ! can('editar-pagoproveedor', false)) {
            return response()->json(['message' => 'Sin permisos'], 403);
        }

        $request->validate([
            'fecha' => 'required|date',
            'moneda_id' => 'required|integer|exists:moneda,id',
        ]);

        $fecha = substr((string) $request->query('fecha'), 0, 10);
        $monedaId = (int) $request->query('moneda_id');
        if ((int) substr($fecha, 0, 4) < ComprobanteProveedorFechaContableSupport::anioMinimoComprobante()) {
            return response()->json([
                'cotizacion' => null,
                'moneda_id' => $monedaId,
                'fecha' => $fecha,
                'message' => 'Fecha fuera de rango.',
            ]);
        }
        $cot = ComprobanteProveedorCotizacionSupport::resolverParaMonedaYFecha(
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

    public function previewAsientoContable(Request $request, ?int $id = null): JsonResponse
    {
        if (! can('editar-comprobante-proveedor', false)
            && ! can('crear-comprobante-proveedor', false)
            && ! can('actualizar-comprobante-proveedor', false)) {
            can('editar-comprobante-proveedor');
        }

        $existente = null;
        if ($id) {
            $existente = $this->comprobanteRepository->find($id);
            if (! $existente) {
                abort(404);
            }
        }

        $asientoPreview = $this->asientoService->previewDesdeFormulario($request, $existente);

        try {
            $comprobanteVista = $this->asientoPreviewSupport->construirDesdeRequest($request, $existente);
        } catch (\RuntimeException $e) {
            $comprobanteVista = $existente ?? new \App\Models\Compras\Comprobante_Proveedor;
            if (empty($asientoPreview['error'])) {
                $asientoPreview['error'] = $e->getMessage();
            }
        }

        $html = view('compras.comprobante_proveedor.partials.solapa_asiento_contable_body', [
            'asientoPreview' => $asientoPreview,
            'data' => $comprobanteVista,
        ])->render();

        return response()->json([
            'html' => $html,
            'error' => $asientoPreview['error'] ?? null,
            'es_preview' => $asientoPreview['es_preview'] ?? true,
            'avisos' => $asientoPreview['avisos'] ?? [],
            'cuadra' => empty($asientoPreview['error']) && empty($asientoPreview['avisos'] ?? []),
        ]);
    }

    private function assertNoEsFacturaDeIngresoEgreso(int $id): void
    {
        $comprobante = Comprobante_Proveedor::query()->find($id);
        if ($comprobante) {
            ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
        }
    }

    private function assertComprobanteEnAlcanceOc(int $id): void
    {
        if (! OrdencompraSectorVisibilidadSupport::comprobanteEstaEnAlcance($id)) {
            abort(403, 'Sin permiso para consultar comprobantes de otros sectores.');
        }
    }

    public function eliminar(Request $request, int $id)
    {
        can('borrar-comprobante-proveedor');

        try {
            $this->assertNoEsFacturaDeIngresoEgreso($id);
            $resultado = $this->eliminarService->eliminar($id, tambienPrecarga: false);
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['mensaje' => 'error', 'error' => $e->getMessage()], 422);
            }

            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $id])
                ->with('errores', ['No se pudo borrar el comprobante: '.$e->getMessage()]);
        }

        if ($request->ajax()) {
            return response()->json(['mensaje' => 'ok', 'detalle' => $resultado['mensaje']]);
        }

        return $this->redirectIndexConMensaje($request, $resultado['mensaje']);
    }

    public function eliminarConPrecarga(Request $request, int $id)
    {
        can('borrar-comprobante-proveedor');
        if (! can('borrar-precarga-proveedores', false)) {
            can('borrar-precarga-proveedores');
        }

        try {
            $this->assertNoEsFacturaDeIngresoEgreso($id);
            $resultado = $this->eliminarService->eliminar($id, tambienPrecarga: true);
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['mensaje' => 'error', 'error' => $e->getMessage()], 422);
            }

            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $id])
                ->with('errores', ['No se pudo borrar: '.$e->getMessage()]);
        }

        if ($request->ajax()) {
            return response()->json(['mensaje' => 'ok', 'detalle' => $resultado['mensaje']]);
        }

        return $this->redirectIndexConMensaje($request, $resultado['mensaje']);
    }

    public function generarDesdePrecarga(int $precargaId)
    {
        can('crear-comprobante-proveedor');

        $existente = Comprobante_Proveedor::query()
            ->where('precarga_comprobante_proveedor_id', $precargaId)
            ->orderBy('id')
            ->first();
        if ($existente) {
            return redirect()
                ->route('editar_comprobante_proveedor', [
                    'id' => $existente->id,
                    'origen' => ComprobanteProveedorRetornoLegajoSupport::ORIGEN_PRECARGA,
                ])
                ->with('mensaje', 'Esta precarga ya tiene el comprobante #'.$existente->id.' generado. Se abrió para revisión.');
        }

        $precarga = Precarga_Comprobante_Proveedor::query()->find($precargaId);
        if ($precarga && (string) $precarga->estado === PrecargaComprobanteEstados::CARGADA_ANITA) {
            return redirect()
                ->route('precarga_comprobante_proveedor', ['estado' => PrecargaComprobanteEstados::CARGADA_ANITA])
                ->with('errores', ['La precarga #'.$precargaId.' ya está marcada como cargada en Anita.']);
        }

        // No grabar hasta que el operador pulse Guardar en el alta.
        return redirect()->route('crear_comprobante_proveedor', [
            'precarga_id' => $precargaId,
            'origen' => ComprobanteProveedorRetornoLegajoSupport::ORIGEN_PRECARGA,
        ]);
    }

    /**
     * Liberación explícita de una factura retenida para pago (criterio SAP MRBR). El motivo es
     * obligatorio: es la contrapartida de haber dejado pasar una diferencia contra la COM.
     */
    public function liberarBloqueoPago(Request $request, int $id)
    {
        can('liberar-bloqueo-pago-comprobante-proveedor');

        $validated = $request->validate([
            'motivo' => 'required|string|min:5|max:500',
        ]);

        $comprobante = Comprobante_Proveedor::query()->findOrFail($id);

        try {
            ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
            app(ComprobanteProveedorBloqueoPagoService::class)
                ->liberar($comprobante, (string) $validated['motivo']);
        } catch (\Throwable $e) {
            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $id] + $this->queryRetornoListado($request))
                ->with('errores', ['No se pudo liberar el bloqueo para pago. Motivo: '.$e->getMessage()]);
        }

        return redirect()
            ->route('editar_comprobante_proveedor', ['id' => $id] + $this->queryRetornoListado($request))
            ->with('mensaje', 'Bloqueo para pago liberado. La factura ya puede incluirse en una orden de pago.');
    }

    /**
     * Tilde manual de pagos: la factura sigue en la deuda y sale de propuestas, OP y proyección.
     * No toca el asiento ni la cuenta corriente.
     */
    public function excluirCircuitoPago(Request $request, int $id)
    {
        can('excluir-circuito-pago-comprobante-proveedor');

        $comprobante = Comprobante_Proveedor::query()->findOrFail($id);
        try {
            ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route(
                    'editar_comprobante_proveedor',
                    ['id' => $id]
                        + $this->queryRetornoListado($request)
                        + ComprobanteProveedorRetornoLegajoSupport::queryParams($request)
                )
                ->with('errores', [$e->getMessage()]);
        }
        $excluir = $request->boolean('excluir_circuito_pago');
        $this->aplicarExclusionCircuitoPago($request, $comprobante, true);

        return redirect()
            ->route(
                'editar_comprobante_proveedor',
                ['id' => $id]
                    + $this->queryRetornoListado($request)
                    + ComprobanteProveedorRetornoLegajoSupport::queryParams($request)
            )
            ->with('mensaje', $excluir
                ? 'La factura queda fuera del circuito de pago y de la proyección. Sigue en la deuda.'
                : 'La factura vuelve al circuito de pago y a la proyección.');
    }

    public function contabilizar(Request $request, int $id)
    {
        can('contabilizar-comprobante-proveedor');

        try {
            $this->contabilizarService->contabilizar($id);
        } catch (ComprobanteProveedorYaExistenteEnAnitaException $e) {
            return $this->respuestaFacturaYaEnAnita(
                $request,
                $e,
                'No se pudo confirmar el comprobante. No se generó asiento ni cuenta corriente',
                $id,
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $id] + $this->queryRetornoListado($request))
                ->with('errores', [
                    'No se pudo contabilizar. El comprobante quedó en borrador y el error permanece visible '
                    .'hasta que se complete. Motivo: '.$e->getMessage(),
                ]);
        }

        $comprobante = $this->comprobanteRepository->find($id);

        return $this->redirectTrasContabilizar(
            $request,
            $comprobante,
            $this->mensajeContabilizadoConLegajo($comprobante)
        );
    }

    /**
     * Preview JSON del reverso contable compensatorio (modal del index).
     */
    public function previsualizarReversoContable(int $id): JsonResponse
    {
        can(ComprobanteProveedorReversoContableSupport::SLUG_PERMISO);

        try {
            $preview = $this->reversoContableService->previsualizar($id);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true] + $preview);
    }

    /**
     * Crea la NCJ interna (exenta) en mes abierto con el asiento espejo de la factura.
     * Sin pagos la aplica a la factura; pagada en total la deja a cuenta del proveedor.
     */
    public function revertirContable(Request $request, int $id)
    {
        can(ComprobanteProveedorReversoContableSupport::SLUG_PERMISO);

        $fecha = $request->input('fecha_contable');
        try {
            $resultado = $this->reversoContableService->revertir(
                $id,
                is_string($fecha) ? $fecha : null
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('comprobante_proveedor', $this->queryRetornoListado($request))
                ->with('errores', ['No se pudo revertir contablemente. Motivo: '.$e->getMessage()]);
        }

        return redirect()
            ->route('editar_comprobante_proveedor', ['id' => $resultado['nc_id']] + $this->queryRetornoListado($request))
            ->with('mensaje', $resultado['mensaje']);
    }

    public function verFacturaPdf(Request $request, int $id): Response
    {
        if (! can('editar-comprobante-proveedor', false)
            && ! can('listar-comprobante-proveedor', false)
            && ! can('listar-cuentacorriente-proveedor', false)
            && ! can('listar-legajo-compra', false)
            && ! can('listar-seguimiento-legajo-compra', false)
            && ! can('listar-ordencompra', false)
            && ! can('listar-comprobantes-pdf-lote', false)) {
            abort(403);
        }

        $comprobante = $this->comprobanteRepository->find($id);
        if (! $comprobante) {
            abort(404);
        }

        $this->assertComprobanteEnAlcanceOc($id);

        // 1) Adjunto ORIGEN_IA / precarga
        $ruta = ComprobanteProveedorArchivoPathSupport::referenciaPdfPrecarga($comprobante);
        $path = $this->facturaScanPathResolver->resolve($ruta);

        // 1b) Factura PDF subida a mano (tipo FACTURA en storage ERP)
        if ($path === null || ! is_readable((string) $path)) {
            $comprobante->loadMissing('comprobante_proveedor_archivos');
            $facturaManual = $comprobante->comprobante_proveedor_archivos
                ->firstWhere('tipo', ComprobanteProveedorArchivoTipos::FACTURA);
            if ($facturaManual) {
                $basename = basename((string) $facturaManual->nombrearchivo);
                if ($basename !== '' && ! str_contains($basename, '..')) {
                    $local = public_path('storage/archivos/comprobantes_proveedor/'.$id.'/'.$basename);
                    if (is_file($local) && is_readable($local)) {
                        $path = $local;
                    }
                }
            }
        }

        // 2) Convención Facturas_scan/comprobantes/{CUIT}/{Y-m}/…
        if ($path === null) {
            $path = $this->archivoPathSupport->absolutePathDesdeComprobante($comprobante);
        }

        // 3) Cascada completa del tracking (índice Anita, etc.)
        if ($path === null || ! is_readable($path)) {
            $path = $this->trackingPdfResolver->resolver($comprobante)?->ruta;
        }

        // 4) PDF sintético para FIN/CIN
        if (($path === null || ! is_readable((string) $path)) && $this->pdfInternoService->puedeGenerar($comprobante)) {
            return $this->pdfInternoService->generarRespuesta($comprobante, $request->boolean('descargar'));
        }

        if ($path === null || ! is_readable($path)) {
            abort(404, 'No se encontró el PDF del comprobante en el ERP ni en el escaneo.');
        }

        $nombre = basename($path);

        if ($request->boolean('inline') || ! $request->boolean('descargar')) {
            return ArchivoAdjuntoCacheSupport::aplicarAntiCacheNavegador(response()->file($path, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            ]));
        }

        return response()->download($path, $nombre);
    }

    public function descargarArchivo(Request $request, int $id, int $archivo): BinaryFileResponse
    {
        can('editar-comprobante-proveedor');

        $registro = Comprobante_Proveedor_Archivo::query()
            ->where('id', $archivo)
            ->where('comprobante_proveedor_id', $id)
            ->first();

        if (! $registro) {
            abort(404);
        }

        if ($registro->tipo === ComprobanteProveedorArchivoTipos::ORIGEN_IA) {
            return $this->verFacturaPdf($request, $id);
        }

        $basename = basename((string) $registro->nombrearchivo);
        if ($basename === '' || str_contains($registro->nombrearchivo, '..')) {
            abort(404);
        }

        $path = public_path('storage/archivos/comprobantes_proveedor/'.$id.'/'.$basename);
        if (! is_file($path)) {
            abort(404);
        }

        if ($request->boolean('inline')) {
            $response = response()->file($path);
            ArchivoAdjuntoCacheSupport::aplicarAntiCacheNavegador($response);

            return $response;
        }

        return response()->download($path, $basename);
    }

    public function validarProveedorArcaPadron(Request $request): JsonResponse
    {
        can('editar-comprobante-proveedor');

        if (! filter_var(config('arca.padron_validacion_proveedor.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $proveedorId = (int) $request->input('proveedor_id', 0);
        if ($proveedorId <= 0) {
            return response()->json(['ok' => false, 'message' => 'Proveedor no indicado.'], 422);
        }

        $proveedor = Proveedor::query()->find($proveedorId);
        if (! $proveedor) {
            return response()->json(['ok' => false, 'message' => 'Proveedor inexistente.'], 404);
        }

        $condicionivaId = (int) ($proveedor->condicioniva_id ?? 0);

        if (Proveedor::esRegularizado((string) ($proveedor->estado ?? ''))) {
            return response()->json([
                'ok' => true,
                'regularizado' => true,
                'message' => null,
                'validacion' => null,
                'proveedor' => [
                    'id' => $proveedor->id,
                    'codigo' => $proveedor->codigo,
                    'nombre' => $proveedor->nombre,
                    'condicioniva_id' => $condicionivaId,
                    'estado' => (string) $proveedor->estado,
                ],
            ]);
        }

        // Ferli (avisar): el banner amarillo de suspendido ya informa; el modal de padrón
        // (IVA no activo) se lee como bloqueo y corta la carga aunque esté permitido.
        if (ProveedorSuspendidoOperacionSupport::esSuspendido($proveedor)
            && ProveedorSuspendidoOperacionSupport::permiteCargaConAviso()) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'motivo' => 'proveedor_suspendido_avisar',
                'message' => ProveedorSuspendidoOperacionSupport::mensajeAviso(),
                'validacion' => null,
                'proveedor' => [
                    'id' => $proveedor->id,
                    'codigo' => $proveedor->codigo,
                    'nombre' => $proveedor->nombre,
                    'condicioniva_id' => $condicionivaId,
                    'estado' => (string) $proveedor->estado,
                ],
            ]);
        }

        $cuit = preg_replace('/\D+/', '', (string) $proveedor->nroinscripcion) ?? '';
        if (strlen($cuit) !== 11) {
            return response()->json([
                'ok' => false,
                'message' => 'El proveedor no tiene una CUIT válida (11 dígitos) para consultar ARCA.',
            ], 422);
        }

        try {
            $data = app(ConstanciaInscripcionService::class)->getPersonaV2($cuit);
            $validacion = ArcaPadronImpuestosClienteValidacion::validar(
                $condicionivaId > 0 ? $condicionivaId : null,
                $data
            );

            $httpOk = ! ($validacion['aplica'] ?? false) || ($validacion['ok'] ?? false);

            return response()->json([
                'ok' => $httpOk,
                'message' => $validacion['mensaje'] ?? null,
                'validacion' => $validacion,
                'proveedor' => [
                    'id' => $proveedor->id,
                    'codigo' => $proveedor->codigo,
                    'nombre' => $proveedor->nombre,
                    'condicioniva_id' => $condicionivaId,
                    'estado' => (string) $proveedor->estado,
                ],
            ], $httpOk ? 200 : 422);
        } catch (\Throwable $e) {
            $mensaje = $e->getMessage();
            if (\App\Support\Arca\ArcaPadronConsultaFalloSupport::debeReportar($mensaje)) {
                report($e);
            } else {
                Log::warning('comprobante_proveedor.padron_arca_fallo', [
                    'proveedor_id' => $proveedor->id,
                    'cuit' => $cuit,
                    'error' => $mensaje,
                    'transporte' => \App\Support\Arca\ArcaPadronConsultaFalloSupport::esTransporte($mensaje),
                    'negocio' => \App\Support\Arca\ArcaPadronConsultaFalloSupport::esNegocio($mensaje),
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => \App\Support\Arca\ArcaPadronConsultaFalloSupport::mensajeUsuario($mensaje),
            ], \App\Support\Arca\ArcaPadronConsultaFalloSupport::statusHttp($mensaje));
        }
    }

    public function validarProveedorArcaApoc(Request $request): JsonResponse
    {
        if (! can('crear-comprobante-proveedor', false)
            && ! can('editar-comprobante-proveedor', false)
            && ! can('actualizar-comprobante-proveedor', false)
            && ! can('contabilizar-comprobante-proveedor', false)) {
            can('editar-comprobante-proveedor');
        }

        $support = app(ProveedorFacturasApocrifasSupport::class);
        if (! $support->habilitadoParaComprobante()) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $proveedorId = (int) $request->input('proveedor_id', 0);
        if ($proveedorId <= 0) {
            return response()->json(['ok' => false, 'message' => 'Proveedor no indicado.'], 422);
        }

        $proveedor = Proveedor::query()->find($proveedorId);
        if (! $proveedor) {
            return response()->json(['ok' => false, 'message' => 'Proveedor inexistente.'], 404);
        }

        try {
            $validacion = $support->evaluarProveedor($proveedor, suspenderSiApocrifo: true);
            $httpOk = ! ($validacion['aplica'] ?? false) || ($validacion['ok'] ?? false);

            return response()->json([
                'ok' => $httpOk,
                'message' => $validacion['mensaje'] ?? null,
                'validacion' => $validacion,
                'suspendido' => $validacion['suspendido'] ?? false,
                'facturas_apocrifas' => (bool) ($validacion['es_apocrifo'] ?? false),
                'proveedor' => [
                    'id' => $proveedor->id,
                    'codigo' => $proveedor->codigo,
                    'nombre' => $proveedor->nombre,
                ],
            ], $httpOk ? 200 : 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => true,
                'message' => \App\Services\Arca\WsapocConsultaService::mensajeAvisoNoDisponible(),
                'validacion' => [
                    'aplica' => true,
                    'ok' => true,
                    'error_servicio' => true,
                    'mensaje' => \App\Services\Arca\WsapocConsultaService::mensajeAvisoNoDisponible(),
                    'es_apocrifo' => false,
                    'detalles' => [],
                ],
                'facturas_apocrifas' => false,
            ]);
        }
    }

    /** @param array<string, mixed> $prefill */
    private function respuestaComprobanteDuplicado(
        ComprobanteProveedorDuplicadoException $e,
        bool $quedarseEnFormulario = false,
    ) {
        if (! $quedarseEnFormulario && $e->puedeAbrirEdicion()) {
            return redirect()
                ->route('editar_comprobante_proveedor', ['id' => $e->comprobanteId()])
                ->with('errores', [$e->getMessage()]);
        }

        return redirect()
            ->back()
            ->withInput()
            ->with('errores', [$e->getMessage()]);
    }

    /**
     * Estado local de la precarga (marcada como cargada). El duplicado fiscal
     * se consulta en el ERP, sin bridge Anita.
     *
     * @param  array<string, mixed>  $prefill
     */
    private function avisoFacturaYaMarcadaEnErpDesdePrefill(array $prefill): ?array
    {
        $data = $prefill['data'] ?? null;
        $precargaId = (int) ($data->precarga_comprobante_proveedor_id ?? 0);
        if ($precargaId <= 0) {
            return null;
        }

        $precarga = Precarga_Comprobante_Proveedor::query()->find($precargaId);
        if (! $precarga || (string) $precarga->estado !== PrecargaComprobanteEstados::CARGADA_ANITA) {
            return null;
        }

        $aviso = $this->marcarCargadaAnitaService->avisoSiYaExisteEnAnita($precarga);
        if ($aviso === null) {
            return null;
        }

        $aviso['precarga_id'] = $precargaId;

        return $aviso;
    }

    private function respuestaFacturaYaEnAnita(
        Request $request,
        ComprobanteProveedorYaExistenteEnAnitaException $e,
        string $prefijo = 'No se pudo guardar el comprobante',
        ?int $redirigirEditarId = null,
    ) {
        $precargaId = (int) $request->input('precarga_comprobante_proveedor_id', 0);
        $aviso = [
            'mensaje' => $e->getMessage(),
            'nro_interno' => $e->nroInterno(),
            'fila' => $e->fila(),
            'ya_marcada' => false,
            'precarga_id' => $precargaId > 0 ? $precargaId : null,
        ];

        $redirect = $redirigirEditarId !== null && $redirigirEditarId > 0
            ? redirect()->route(
                'editar_comprobante_proveedor',
                ['id' => $redirigirEditarId] + $this->queryRetornoListado($request)
            )
            : redirect()->back()->withInput();

        return $redirect
            ->with('errores', [$this->mensajeErrorPersistencia($prefijo, $e)])
            ->with('factura_ya_en_anita', $aviso);
    }

    private function mensajeErrorPersistencia(string $prefijo, \Throwable $e): string
    {
        Log::warning('comprobante_proveedor.persistencia_error', [
            'prefijo' => $prefijo,
            'clase' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return ComprobanteProveedorUnicidadSupport::mensajeParaErrorPersistencia($prefijo, $e);
    }

    /**
     * Consulta sin actualizar: se ven las líneas del asiento, sin cuentas ni importes editables.
     *
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    private function asientoPreviewSoloLectura(array $preview): array
    {
        $preview['permite_reparto_gasto'] = false;
        $preview['permite_editar_cuentas'] = false;
        $lineas = $preview['lineas'] ?? [];
        if (! is_array($lineas)) {
            return $preview;
        }

        foreach ($lineas as $i => $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $linea['editable_cuenta'] = false;
            $linea['editable_importe'] = false;
            $lineas[$i] = $linea;
        }
        $preview['lineas'] = $lineas;

        return $preview;
    }

    private function datosFormulario(array $prefill): array
    {
        $data = $prefill['data'] ?? null;
        $ordencompraId = (int) ($data->ordencompra_id ?? 0);
        $comprobanteId = $data->id ?? null;

        $recepcionesDisponibles = $this->resolverRecepcionesDisponiblesFormulario($data, $ordencompraId, $comprobanteId);

        if (($prefill['recepciones_disponibles'] ?? null) instanceof \Illuminate\Support\Collection
            && $prefill['recepciones_disponibles']->isNotEmpty()) {
            $recepcionesDisponibles = $prefill['recepciones_disponibles']
                ->merge($recepcionesDisponibles)
                ->unique('id')
                ->values();
        }

        $recepcionesDisponibles = $this->recepcionesSupport->enriquecerConImporteProvision($recepcionesDisponibles);

        $recepcionesSeleccionadas = $prefill['recepciones_seleccionadas'] ?? [];
        $contabilizado = ($data->estado ?? '') === ComprobanteProveedorEstados::CONTABILIZADO;
        $tienePagos = $comprobanteId
            ? ComprobanteProveedorPagoSupport::tienePagosAplicados((int) $comprobanteId)
            : false;
        $bloqueadoEdicion = $tienePagos
            || ($data->estado ?? '') === ComprobanteProveedorEstados::ANULADO;
        // Con pagos el resto del comprobante sigue cerrado. Conceptos y cuentas sí, si el total no cambia.
        $edicionCuentasConPagos = false;
        // Consulta (Control de Gestión, etc.): listar/editar sin actualizar → formulario solo lectura.
        if ($comprobanteId && ! can('actualizar-comprobante-proveedor', false)) {
            $bloqueadoEdicion = true;
        }
        $origenIngresoEgreso = $data && ComprobanteProveedorIngresoEgresoEdicionSupport::es($data);
        $urlIngresoEgreso = null;
        $numeroIngresoEgreso = null;
        $avisoAlcanceIngresoEgreso = null;
        if ($origenIngresoEgreso) {
            $bloqueadoEdicion = true;
            $data->loadMissing('caja_movimientos');
            $numeroIngresoEgreso = optional($data->caja_movimientos)->numerotransaccion;
            $urlIngresoEgreso = ComprobanteProveedorIngresoEgresoEdicionSupport::urlMovimiento($data);
            $avisoAlcanceIngresoEgreso = ComprobanteProveedorIngresoEgresoEdicionSupport::avisoAlcanceMovimiento($data);
        }
        $edicionCuentasConPagos = $tienePagos
            && $contabilizado
            && ! $origenIngresoEgreso
            && ($data->estado ?? '') !== ComprobanteProveedorEstados::ANULADO
            && can('actualizar-comprobante-proveedor', false)
            && (string) ($data->origen_entrada ?? '') !== ComprobanteProveedorOrigenEntrada::ANITA_IMPORT
            && (int) ($data->asiento_id ?? 0) > 0
            && $data instanceof \App\Models\Compras\Comprobante_Proveedor
            && TipotransaccionCompraAsientoSupport::generaDesdeComprobante($data)
            && ! ComprobanteProveedorReversoAsientoEspejoSupport::aplica($data);
        $puedeActualizar = (bool) $comprobanteId
            && (! $bloqueadoEdicion || $edicionCuentasConPagos)
            && can('actualizar-comprobante-proveedor', false);
        // Solapa asiento: solo si el tipo genera asiento (o ya hay asiento grabado).
        $asientoPreview = ['activo' => true, 'es_preview' => true, 'lineas' => []];

        $monedaFacturaId = (int) ($data->moneda_id ?? 1);
        $cotizacionFactura = (float) ($data->cotizacion ?? 0);
        $fechaFactura = null;
        if ($data) {
            if ($data->fechacomprobante instanceof \DateTimeInterface) {
                $fechaFactura = $data->fechacomprobante->format('Y-m-d');
            } else {
                $fechaFactura = substr((string) ($data->fechacomprobante ?? ''), 0, 10) ?: null;
            }
        }
        $recepcionesDisponibles = $this->recepcionesSupport->enriquecerConImporteEnMonedaFactura(
            $recepcionesDisponibles,
            $monedaFacturaId,
            $cotizacionFactura,
            $fechaFactura,
        );

        if ($comprobanteId && $data) {
            $data->loadMissing([
                'comprobante_proveedor_recepciones.recepcion_proveedores.ordencompras',
                'comprobante_proveedor_recepciones.recepcion_proveedores.recepcion_proveedor_articulos.articulos',
                'comprobante_proveedor_recepciones.recepcion_proveedores.recepcion_proveedor_articulos.unidadesmedida',
            ]);
            $recepcionesSeleccionadas = $data->comprobante_proveedor_recepciones
                ->pluck('recepcion_proveedor_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($recepcionesSeleccionadas !== []) {
                $vinculadas = Recepcion_Proveedor::query()
                    ->with([
                        'ordencompras',
                        'recepcion_proveedor_articulos.articulos',
                        'recepcion_proveedor_articulos.unidadesmedida',
                    ])
                    ->whereIn('id', $recepcionesSeleccionadas)
                    ->get();
                $recepcionesDisponibles = $vinculadas
                    ->merge($recepcionesDisponibles)
                    ->unique('id')
                    ->values();
                $recepcionesDisponibles = $this->recepcionesSupport->enriquecerConImporteEnMonedaFactura(
                    $recepcionesDisponibles,
                    $monedaFacturaId,
                    $cotizacionFactura,
                    $fechaFactura,
                );
                $recepcionesDisponibles = $this->recepcionesSupport->enriquecerConArticulos($recepcionesDisponibles);
            }

            $asientoPreview = $this->asientoService->previewParaVista($data);
            $tieneAsientoGrabado = (int) ($data->asiento_id ?? 0) > 0
                || (int) ($asientoPreview['asiento_id'] ?? 0) > 0;
            $asientoImportAnita = $tieneAsientoGrabado
                && (string) ($data->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::ANITA_IMPORT;
            // Contabilizado sin pagos (CAP/compras): preview regenerable con Prorratear CC.
            // Con pagos: mismas cuentas editables, el total no se toca.
            // Import Anita / I/E: asiento grabado en solo lectura.
            $puedeEditarAsientoPreview = ($edicionCuentasConPagos || ! $bloqueadoEdicion)
                && ! $origenIngresoEgreso
                && ! $asientoImportAnita;
            if ((! $edicionCuentasConPagos && $bloqueadoEdicion) || $origenIngresoEgreso || ($tieneAsientoGrabado && ! $puedeEditarAsientoPreview)) {
                $asientoPreview = $this->asientoPreviewSoloLectura($asientoPreview);
                if ($asientoImportAnita || $origenIngresoEgreso) {
                    $asientoPreview['avisos'] = [];
                    unset($asientoPreview['error']);
                }
            } elseif ($tieneAsientoGrabado && $puedeEditarAsientoPreview) {
                $data->loadMissing([
                    'comprobante_proveedor_conceptos.concepto_ivacompras',
                    'proveedores',
                    'comprobante_proveedor_recepciones',
                ]);
                $asientoPreview = $this->asientoService->previewRegenerableParaEdicion($data);
                if ($edicionCuentasConPagos) {
                    $asientoPreview['permite_prorratear_concepto'] = false;
                    $asientoPreview['reimputacion_con_pagos'] = true;
                    $avisos = is_array($asientoPreview['avisos'] ?? null) ? $asientoPreview['avisos'] : [];
                    $avisos = array_values(array_filter(
                        $avisos,
                        static fn ($aviso) => ! is_array($aviso)
                            || ! str_contains((string) ($aviso['mensaje'] ?? ''), 'se reemplaza el asiento vigente')
                    ));
                    $avisos[] = [
                        'tipo' => 'info',
                        'mensaje' => 'Puede cambiar conceptos, cuentas y centros de costo. El monto total de la factura no se modifica'
                            .' y los pagos siguen aplicados. Al guardar se reemplaza el asiento.',
                    ];
                    $asientoPreview['avisos'] = $avisos;
                }
            } else {
                $data->loadMissing([
                    'comprobante_proveedor_conceptos.concepto_ivacompras',
                    'proveedores',
                    'comprobante_proveedor_recepciones',
                ]);
                $asientoPreview['avisos'] = $this->asientoPreviewSupport->unicosAvisos(
                    $this->asientoPreviewSupport->avisosFaltantes($data),
                    $asientoPreview['error'] ?? null
                );
            }
        }

        $comObligatoria = false;
        $comPolitica = [
            'exige_flujo' => false,
            'es_anticipada' => false,
            'tiene_com' => false,
            'debe_asignar_com' => false,
            'permite_factura_anticipada' => false,
            'anticipada_elige_modo' => false,
            'bloquea_sin_com' => false,
            'sin_com_por_tipo' => false,
        ];
        if ($data) {
            $data->loadMissing([
                'proveedores.condicionivas',
                'tipotransaccion_compras',
                'ordencompras.sector_legajocompras',
                'ordencompras.contrato_cuentacontables',
                'ordencompras.centrocostos',
                'ordencompras.ordencompra_articulos.articulos',
                'ordencompras.ordencompra_articulos.centrocostos_destino',
                'ordencompras.ordencompra_articulos.monedas',
            ]);
            $oc = $data->ordencompras;
            $tieneCom = $recepcionesDisponibles->isNotEmpty();
            $fechaPolitica = null;
            if ($data->fechacomprobante instanceof \DateTimeInterface) {
                $fechaPolitica = $data->fechacomprobante->format('Y-m-d');
            } elseif (filled($data->fechacomprobante ?? null)) {
                $fechaPolitica = substr((string) $data->fechacomprobante, 0, 10);
            }
            $tipoDoc = OrdencompraLegajoDocumentoTipoSupport::desdeComprobante($data);
            $comPolitica = ComprobanteProveedorFlujoOcComFacSupport::resolverPolitica(
                $oc,
                $tieneCom,
                $fechaPolitica,
                $tipoDoc
            );
            $comObligatoria = (bool) ($comPolitica['debe_asignar_com'] ?? false);

            $excluirCpId = (int) ($data->id ?? 0) ?: null;
            $primeraAnticipadaSinCom = ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($oc)
                && ! ComprobanteProveedorFlujoOcComFacSupport::permiteAsignarComEnLegajoAnticipado($oc, $excluirCpId);

            // Alta por OC / precarga / edición: 1ª factura anticipada siempre sin COM.
            if ($primeraAnticipadaSinCom && ! $contabilizado) {
                $data->modo_carga = ComprobanteProveedorModoCarga::ASIGNA_OC;
                $recepcionesSeleccionadas = [];
                $comPolitica['permite_factura_anticipada'] = true;
                $comPolitica['anticipada_elige_modo'] = false;
                $comPolitica['debe_asignar_com'] = false;
                $comObligatoria = false;
                $prefill['com_resolucion'] = [
                    'ambigua' => false,
                    'mensaje' => ComprobanteProveedorFlujoOcComFacSupport::mensajeBloqueaComPrimeraAnticipada(),
                    'importe_comparacion' => (float) (($prefill['com_resolucion']['importe_comparacion'] ?? 0)),
                    'importe_comparacion_etiqueta' => (string) ($prefill['com_resolucion']['importe_comparacion_etiqueta'] ?? ''),
                    'ordencompra_id' => (int) $oc->id,
                ];
            }

            // No pisar modo_carga de imports Anita contabilizados (vienen SIN_RECEPCION).
            $esImportAnitaContabilizado = $contabilizado
                && (string) ($data->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::ANITA_IMPORT;
            $modoSugerido = ComprobanteProveedorFlujoOcComFacSupport::modoCargaSugerido(
                $comPolitica,
                (string) ($data->modo_carga ?? '')
            );
            if (! $esImportAnitaContabilizado
                && ($comObligatoria
                    || ($comPolitica['permite_factura_anticipada'] ?? false)
                    || ($comPolitica['contrato_vigente'] ?? false)
                    || ($comPolitica['sin_com_por_tipo'] ?? false)
                    || $primeraAnticipadaSinCom)) {
                $data->modo_carga = $modoSugerido;
            }
        }

        $toleranciaPct = 0.0;
        $yaFacturadoPorRecepcion = [];
        $anticipadasSinCom = 0.0;
        $anticipoPorCom = null;
        $ocAnticipadaForm = false;
        $cupoNcLegajo = 0.0;
        $ncPendienteSinImporte = false;
        $urlPaqueteLegajo = null;
        $cpPuedeDevolverCompras = false;
        $urlDevolverCompras = null;
        if ($data) {
            $data->loadMissing('ordencompras');
            $oc = $data->ordencompras;
            if ($oc) {
                $toleranciaPct = ComprobanteProveedorToleranciaImporteSupport::porcentajeDesdeOc($oc);
                $resumenNc = ComprobanteProveedorCupoNcLegajoSupport::resumenNcDelLegajo($oc);
                $cupoNcLegajo = (float) $resumenNc['cupo'];
                $ncPendienteSinImporte = (int) $resumenNc['nc_sin_importe'] > 0;
                if ((int) $oc->id > 0
                    && (can('listar-legajo-compra', false) || can('listar-ordencompra', false))) {
                    $urlPaqueteLegajo = route('ordencompra_legajo_bandeja_paquete', ['id' => (int) $oc->id]);
                }
                $cpPuedeDevolverCompras = (int) $oc->id > 0
                    && (
                        can('actualizar-ordencompra', false)
                        || can('crear-comprobante-proveedor', false)
                        || can('editar-pagoproveedor', false)
                        || can('crear-pagoproveedor', false)
                        || can('listar-legajo-compra', false)
                    )
                    && OrdencompraLegajoGastronomiaSupport::puedeDevolverACompras($oc);
                if ($cpPuedeDevolverCompras) {
                    $urlDevolverCompras = route('ordencompra_devolver_compras', ['id' => (int) $oc->id]);
                }
            }
        }

        $recepcionesDisponibles = $this->recepcionesSupport->enriquecerConArticulos($recepcionesDisponibles);

        $cotizacionMeta = [
            'cotizacion_dia' => 1.0,
            'cotizacion_origen' => 'mn',
            'cotizacion_factura' => null,
        ];
        if ($data) {
            $fechaCot = '';
            if ($data->fechacomprobante instanceof \DateTimeInterface) {
                $fechaCot = $data->fechacomprobante->format('Y-m-d');
            } else {
                $fechaCot = substr((string) ($data->fechacomprobante ?? now()->format('Y-m-d')), 0, 10);
            }
            $monedaCot = (int) ($data->moneda_id ?? 1);
            $cotPrecarga = null;
            if (! empty($data->precarga_comprobante_proveedor_id)) {
                $data->loadMissing('precarga_comprobante_proveedores');
                $cotPrecarga = $data->precarga_comprobante_proveedores->cotizacion ?? null;
            }
            $cotizacionMeta = ComprobanteProveedorCotizacionSupport::resolverConReferenciaDia(
                $this->cotizacionQuery,
                $fechaCot,
                $monedaCot,
                $data->cotizacion ?? null,
                $cotPrecarga
            );
            // Sin cotización usable: en ME la del día de esa moneda; en pesos, el dólar del día.
            if ((float) ($data->cotizacion ?? 0) <= 1.0
                && (float) $cotizacionMeta['cotizacion'] > 1.0) {
                $data->cotizacion = $cotizacionMeta['cotizacion'];
            }
        }

        if ($data && $data->ordencompras) {
            $excluirYa = (int) ($data->id ?? 0) ?: null;
            $idsYa = $recepcionesDisponibles
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();
            $monedaYa = (int) ($data->moneda_id ?? 1);
            $cotYa = (float) ($data->cotizacion ?? 1);
            $yaFacturadoPorRecepcion = \App\Support\Compras\ComprobanteProveedorImporteYaFacturadoLegajoSupport::detallePorRecepcion(
                $idsYa,
                $excluirYa,
                $monedaYa,
                $cotYa,
                $fechaFactura,
            );
            $ocAnticipadaForm = ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($data->ordencompras);
            if ($ocAnticipadaForm) {
                $anticipadasSinCom = (float) \App\Support\Compras\ComprobanteProveedorImporteYaFacturadoLegajoSupport::sumarComparableAnticipadasSinCom(
                    (int) $data->ordencompras->id,
                    $excluirYa,
                    $monedaYa,
                    $cotYa,
                    $fechaFactura,
                )['importe'];
                $anticipoPorCom = \App\Support\Compras\AnticipoProrrateoComSupport::porRecepcion(
                    (int) $data->ordencompras->id,
                    $anticipadasSinCom,
                    $monedaYa,
                    $cotYa,
                    $fechaFactura,
                );
            }
        }

        $politicaValidacionAbono = [];
        $validacionAbono = null;
        $urlValidacionAbono = null;
        $validacionAbonoCompleta = true;
        $mostrarContabilizarAbono = true;
        if ($data && (int) ($data->id ?? 0) > 0 && $data->ordencompras) {
            $svcVal = app(\App\Services\Compras\ContratoValidacionAbonoService::class);
            $politicaValidacionAbono = $svcVal->politicaDeOc($data->ordencompras);
            if (\App\Support\Compras\ContratoValidacionAbonoPoliticaSupport::cortaFactura($politicaValidacionAbono)) {
                $validacionAbono = $svcVal->asegurarParaComprobante($data);
                $validacionAbono?->loadMissing('usuarios');
                $urlValidacionAbono = route('editar_validacion_abono_comprobante', ['id' => $data->id]);
                $validacionAbonoCompleta = $validacionAbono?->estaCompleta() ?? false;
                $mostrarContabilizarAbono = $validacionAbonoCompleta;
            }
        }

        $conceptosIva = $this->conceptoIvacompraRepository->all();
        $tiposCompra = $this->tipotransaccionCompraRepository->all('*');
        if ($data) {
            $data->loadMissing('tipotransaccion_compras');
        }
        $generaAsientoTipo = TipotransaccionCompraAsientoSupport::generaDesdeTipo(
            $data?->tipotransaccion_compras
        );
        // Sin tipo elegido (alta vacía) se muestra la solapa; al elegir NCI/NDI el JS la oculta.
        $tipoIdForm = (int) old('tipotransaccion_compra_id', $data->tipotransaccion_compra_id ?? 0);
        if ($tipoIdForm <= 0) {
            $generaAsientoTipo = true;
        }
        $mostrarSolapaAsiento = $generaAsientoTipo
            || (int) ($data->asiento_id ?? 0) > 0
            || $origenIngresoEgreso
            || (int) (($asientoPreview['asiento_id'] ?? 0)) > 0;

        return array_merge($prefill, [
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'tipotransaccion_compra_query' => $tiposCompra,
            'concepto_ivacompra_query' => $conceptosIva,
            'moneda_query' => $this->monedaRepository->all(),
            'modos_carga' => ComprobanteProveedorModoCarga::todos(),
            'origenes_entrada' => ComprobanteProveedorOrigenEntrada::todos(),
            'estados' => ComprobanteProveedorEstados::todos(),
            'recepciones_disponibles' => $recepcionesDisponibles,
            'recepciones_seleccionadas' => $recepcionesSeleccionadas,
            'com_obligatoria' => $comObligatoria,
            'com_genera_contabilidad' => ComprobanteProveedorComContabilidadSupport::generaAsientoCom(
                (int) ($data->empresa_id ?? 0)
            ),
            'com_politica' => $comPolitica,
            'com_tolerancia_pct' => $toleranciaPct,
            'com_ya_facturado_por_recepcion' => (object) $yaFacturadoPorRecepcion,
            'com_anticipadas_sin_com' => $anticipadasSinCom,
            'com_anticipo_por_recepcion' => $anticipoPorCom === null ? null : (object) $anticipoPorCom,
            'com_oc_anticipada' => $ocAnticipadaForm,
            'legajo_cupo_nc_importe' => $cupoNcLegajo,
            'legajo_nc_sin_importe' => $ncPendienteSinImporte,
            'url_paquete_legajo' => $urlPaqueteLegajo,
            'cp_puede_devolver_compras' => $cpPuedeDevolverCompras,
            'url_devolver_compras' => $urlDevolverCompras,
            'com_resolucion' => $prefill['com_resolucion'] ?? $this->resolverComResolucionFormulario($data, $recepcionesSeleccionadas),
            'asientoPreview' => $asientoPreview,
            'mostrarSolapaAsiento' => $mostrarSolapaAsiento,
            'generaAsientoTipo' => $generaAsientoTipo,
            'tipos_asiento_contable' => TipotransaccionCompraAsientoSupport::mapaDesdeColeccion($tiposCompra),
            'tipos_genera_bien_de_uso' => TipotransaccionCompraBienUsoSupport::mapaDesdeColeccion($tiposCompra),
            'tipos_numeracion_automatica' => \App\Support\Compras\TipotransaccionCompraNumeracionAutomaticaSupport::mapaDesdeColeccion($tiposCompra),
            'tiene_pagos' => $tienePagos,
            'edicion_cuentas_con_pagos' => $edicionCuentasConPagos,
            'origen_ingreso_egreso' => $origenIngresoEgreso,
            'url_ingreso_egreso' => $urlIngresoEgreso,
            'numero_ingreso_egreso' => $numeroIngresoEgreso,
            'aviso_alcance_ingreso_egreso' => $avisoAlcanceIngresoEgreso,
            'pagos_comprobante' => $comprobanteId
                ? $this->pagosVisiblesDelComprobante((int) $comprobanteId)
                : [],
            'bloqueado_edicion' => $bloqueadoEdicion,
            // Congelar solo si no se puede editar (anulado / I/E / sin permiso) o
            // import Anita ya enganchado al asiento. Con pagos las cuentas siguen editables
            // mientras el total no cambie. Contabilizado sin pagos: CAP puede
            // Prorratear CC y Actualizar (regenera asiento + CC + Anita).
            // ANITA_IMPORT sin asiento_id sigue sin congelar (incidente FAC Clara Huevo).
            'congelar_preview_asiento' => ($bloqueadoEdicion && ! $edicionCuentasConPagos)
                || (
                    (int) ($data?->asiento_id ?? 0) > 0
                    && (string) ($data?->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::ANITA_IMPORT
                ),
            'puede_actualizar' => $puedeActualizar,
            'puede_excluir_circuito_pago' => can('excluir-circuito-pago-comprobante-proveedor', false),
            // Origen I/E: sin solapas de COM/OC/artículos (circuito de caja, no de compras).
            'mostrarSolapaCom' => ! $origenIngresoEgreso
                && ! ($comPolitica['sin_com_por_tipo'] ?? false)
                && ! (($comPolitica['contrato_vigente'] ?? false) && ! ($comPolitica['contrato_requiere_recepcion'] ?? true))
                && (
                    $comObligatoria
                    || count($recepcionesSeleccionadas) > 0
                    || ($comPolitica['permite_factura_anticipada'] ?? false)
                    || ($comPolitica['anticipada_elige_modo'] ?? false)
                    || ($comPolitica['bloquea_sin_com'] ?? false)
                    || (string) ($data->modo_carga ?? '') === ComprobanteProveedorModoCarga::ASIGNA_RECEPCION
                ),
            'mostrarSolapaOc' => ! $origenIngresoEgreso && (int) ($data?->ordencompra_id ?? 0) > 0,
            // Match SKU/precio off en AGG: ocultar solapa vacía; mostrar si hay líneas (OCR) o flags activos.
            'mostrarSolapaArticulos' => ! $origenIngresoEgreso && $this->mostrarSolapaArticulosFormulario(
                (int) ($data->empresa_id ?? 0),
                $prefill['articulos'] ?? collect()
            ),
            'conceptos_cuenta_meta' => $this->asientoPreviewSupport->metaConceptosParaCliente(
                $conceptosIva,
                (int) ($data->empresa_id ?? 0) ?: null
            ),
            'cotizacion_dia' => $cotizacionMeta['cotizacion_dia'],
            'cotizacion_origen' => $cotizacionMeta['cotizacion_origen'],
            'cotizacion_factura' => $cotizacionMeta['cotizacion_factura'],
            'politicaValidacionAbono' => $politicaValidacionAbono,
            'validacionAbono' => $validacionAbono,
            'urlValidacionAbono' => $urlValidacionAbono,
            'accionValidacionAbono' => 'contabilizar la factura',
            'validacionAbonoCompleta' => $validacionAbonoCompleta,
            'mostrarContabilizarAbono' => $mostrarContabilizarAbono,
            'importacion_gastos_vinculados' => $comprobanteId
                ? ComprobanteProveedorImportacionSupport::gastosVinculados((int) $comprobanteId)
                : [],
            'importacion_form' => ComprobanteProveedorImportacionSupport::prefijoFormulario(
                $comprobanteId ? $data : null
            ),
        ]);
    }

    /**
     * Órdenes de pago aplicadas a esta factura, para abrirlas desde la consulta.
     *
     * @return list<array{id: int, etiqueta: string, url_ver: string}>
     */
    private function pagosVisiblesDelComprobante(int $comprobanteId): array
    {
        if ($comprobanteId <= 0) {
            return [];
        }

        $puedeVer = can('listar-pagoproveedor', false)
            || can('editar-pagoproveedor', false)
            || can('crear-pagoproveedor', false)
            || can('listar-cuentacorriente-proveedor', false)
            || can('listar-legajo-compra', false)
            || can('listar-seguimiento-legajo-compra', false)
            || can('listar-ordencompra', false)
            || can('listar-comprobante-proveedor', false)
            || can('editar-comprobante-proveedor', false);
        if (! $puedeVer) {
            return [];
        }

        $ids = CircuitoComprasDocumentosRelacionadosSupport::pagoproveedorIdsPorComprobante($comprobanteId);
        if ($ids === []) {
            return [];
        }

        return Pagoproveedor::query()
            ->whereIn('id', $ids)
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (Pagoproveedor $pago): bool => OrdencompraSectorVisibilidadSupport::pagoEstaEnAlcance((int) $pago->id))
            ->map(static function (Pagoproveedor $pago): array {
                return [
                    'id' => (int) $pago->id,
                    'etiqueta' => $pago->etiquetaComprobante(),
                    'url_ver' => route('editar_pagoproveedor', [
                        'id' => $pago->id,
                        'origen' => 'modal_consulta',
                        'vista' => 'consulta',
                    ]),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * El tilde de alta solo prende la exclusión. En un comprobante ya grabado también la saca.
     */
    private function aplicarExclusionCircuitoPago(Request $request, Comprobante_Proveedor $comprobante, bool $permiteQuitar = false): void
    {
        if (! can('excluir-circuito-pago-comprobante-proveedor', false)) {
            return;
        }

        $excluir = $request->boolean('excluir_circuito_pago');
        if (! $excluir && ! $permiteQuitar) {
            return;
        }

        $servicio = app(ComprobanteProveedorBloqueoPagoService::class);
        if ($excluir && ! $servicio->estaBloqueado($comprobante)) {
            $servicio->bloquearManual($comprobante, 'Excluida manualmente del circuito de pago.');
        } elseif (! $excluir && $servicio->estaBloqueado($comprobante)) {
            $servicio->liberar($comprobante, 'Incluida de nuevo en el circuito de pago desde la carga.');
        }
    }

    /**
     * @return array<string, string|int>
     */
    private function queryRetornoListado(Request $request): array
    {
        return QueryRetornoListado::desdeRequestSiIndex($request, ComprobanteProveedorListadoFiltros::class);
    }

    /**
     * @param  list<string>  $avisos
     */
    private function conAvisosControles(\Illuminate\Http\RedirectResponse $redirect, array $avisos): \Illuminate\Http\RedirectResponse
    {
        if ($avisos === []) {
            return $redirect;
        }

        return $redirect->with('avisos', $avisos);
    }

    private function redirectIndexConMensaje(Request $request, string $mensaje)
    {
        return redirect()
            ->route('comprobante_proveedor', $this->queryRetornoListado($request))
            ->with('mensaje', $mensaje);
    }

    private function mensajeContabilizadoConLegajo(mixed $comprobante): string
    {
        $id = (int) ($comprobante->id ?? 0);
        $anitaEnLinea = ComprobanteProveedorAnitaBridgeGate::grabacionEnLineaHabilitada();
        $anitaMsg = $anitaEnLinea
            ? 'asiento, cuenta corriente y sync Anita.'
            : 'asiento y cuenta corriente. Anita en segundo plano.';
        $base = $id > 0
            ? 'Comprobante ID '.$id.' contabilizado: '.$anitaMsg
            : 'Comprobante contabilizado: '.$anitaMsg;
        $ocId = (int) ($comprobante->ordencompra_id ?? 0);
        if ($ocId <= 0) {
            return $base;
        }

        $oc = \App\Models\Compras\Ordencompra::query()->find($ocId);
        if (! $oc) {
            return $base;
        }

        $pendientes = OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($oc);
        if ($pendientes !== []) {
            $n = count($pendientes);
            $sig = (string) ($pendientes[0]['etiqueta'] ?? '');
            $msg = $base.' Quedan '.$n.' comprobante'.($n === 1 ? '' : 's').' por cargar';
            if ($sig !== '') {
                $msg .= ' (siguiente: '.$sig.')';
            }

            return $msg.'.';
        }

        if (OrdencompraLegajoGastronomiaSupport::esSectorPagos((int) ($oc->sector_legajocompra_id ?? 0))) {
            return $base.' El legajo se envió automáticamente a Pagos.';
        }

        return $base;
    }

    private function redirectTrasContabilizar(Request $request, mixed $comprobante, string $mensaje)
    {
        // El ID queda en el cartel verde para anotarlo en la factura física: no auto-cerrar.
        $persistirMensaje = fn ($redirect) => $redirect->with('mensaje_sin_auto_dismiss', 1);

        if ($comprobante instanceof \App\Models\Compras\Comprobante_Proveedor
            || (is_object($comprobante) && isset($comprobante->id))
        ) {
            $cp = $comprobante instanceof \App\Models\Compras\Comprobante_Proveedor
                ? $comprobante
                : $this->comprobanteRepository->find((int) $comprobante->id);
            if ($cp && TipotransaccionCompraBienUsoSupport::generaDesdeComprobante($cp)) {
                return $persistirMensaje(
                    redirect()
                        ->route('editar_comprobante_proveedor', ['id' => (int) $cp->id] + $this->queryRetornoListado($request))
                        ->with('mensaje', $mensaje)
                        ->with('abrir_modal_bienes_uso', 1)
                );
            }
        }

        $origenRetorno = ComprobanteProveedorRetornoLegajoSupport::origenDesdeRequest($request);
        if (in_array($origenRetorno, [
            ComprobanteProveedorRetornoLegajoSupport::ORIGEN_BANDEJA,
            ComprobanteProveedorRetornoLegajoSupport::ORIGEN_OC,
        ], true)) {
            return $persistirMensaje(
                $this->redirectTrasGuardarComprobante($request, $comprobante, $mensaje, 'index')
            );
        }

        if (! EntornoEmpresaSupport::esCrown()) {
            return $persistirMensaje(
                $this->redirectTrasGuardarComprobante($request, $comprobante, $mensaje, 'index')
            );
        }

        $tipo = ComprobanteProveedorTipoCargaSesion::actual();
        if ($tipo === null) {
            $tipo = ComprobanteProveedorTipoCargaSesion::desdeOrigenEntrada(
                (string) ($comprobante->origen_entrada ?? $request->input('origen_entrada', ''))
            );
            if ($tipo !== null) {
                ComprobanteProveedorTipoCargaSesion::recordar($tipo);
            }
        }

        if ($tipo === null) {
            return $persistirMensaje(
                $this->redirectTrasGuardarComprobante($request, $comprobante, $mensaje, 'index')
            );
        }

        return $persistirMensaje(
            redirect()
                ->to(ComprobanteProveedorTipoCargaSesion::urlContinuar($tipo))
                ->with('mensaje', $mensaje)
        );
    }

    private function redirectTrasGuardarComprobante(
        Request $request,
        mixed $comprobante,
        string $mensaje,
        string $fallback = 'editar'
    ) {
        $ocId = (int) ($comprobante->ordencompra_id ?? 0);
        $origen = ComprobanteProveedorRetornoLegajoSupport::origenDesdeRequest($request);
        $paramsRetorno = ComprobanteProveedorRetornoLegajoSupport::queryParams($request, $ocId);

        // Grabación provisoria desde precarga: sale al listado de comprobantes (no al de precargas).
        if ($fallback === 'editar'
            && $origen === ComprobanteProveedorRetornoLegajoSupport::ORIGEN_PRECARGA) {
            return $this->redirectIndexConMensaje($request, $mensaje);
        }

        $url = ComprobanteProveedorRetornoLegajoSupport::url($request, $ocId);
        if ($url) {
            return redirect()->to($url)->with('mensaje', $mensaje);
        }

        if ($fallback === 'editar' && $comprobante && (int) ($comprobante->id ?? 0) > 0) {
            return redirect()
                ->route(
                    'editar_comprobante_proveedor',
                    ['id' => (int) $comprobante->id] + $this->queryRetornoListado($request) + $paramsRetorno
                )
                ->with('mensaje', $mensaje);
        }

        return $this->redirectIndexConMensaje($request, $mensaje);
    }

    private function resolverFiltrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = optional($this->empresaRepository->allFiltrado()->first())->id;

        return ComprobanteProveedorListadoFiltros::resolverDesdeRequest(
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
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(ComprobanteProveedorListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                ComprobanteProveedorListadoColumnas::RECURSO,
                $usuarioId
            );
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
            && ! $request->has('fuera_pago')
            && ! $request->has('fuera_pago_todas')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(ComprobanteProveedorListadoColumnas::RECURSO, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol(ComprobanteProveedorListadoColumnas::RECURSO, (int) session('rol_id'));
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            $this->resolverFiltrosListado($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = ComprobanteProveedorListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            ComprobanteProveedorListadoFiltros::camposOrdenables()
        );
        $guardoQbeVista = ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($request->boolean('quitar_qbe') && $vistaActiva && $guardoQbeVista) {
            return redirect()
                ->route('comprobante_proveedor', ['vista_id' => $vistaActiva->id])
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
            ComprobanteProveedorListadoPreferenciasUsuario::olvidarOrden();
            if ($vistaActiva) {
                $filtros['vista_id'] = $vistaActiva->id;
                unset($filtros['vista_estandar']);
                ListadoVistaSupport::recordarOrdenYAgrupar(
                    $vistaActiva,
                    [],
                    $filtros['agrupar'] ?? []
                );
            } elseif ($forzarEstandar) {
                $filtros['vista_estandar'] = 1;
            }

            return redirect()
                ->route('comprobante_proveedor', ComprobanteProveedorListadoFiltros::paraQueryString($filtros))
                ->with('mensaje', 'Se volvió al orden estándar (fecha IVA, más reciente primero).');
        }

        if ($request->exists('sort')) {
            ComprobanteProveedorListadoPreferenciasUsuario::persistirOrden($filtros['sort'] ?? []);
        } elseif (ListadoOrdenamientoSupport::normalizar(
            $filtros['sort'] ?? [],
            ComprobanteProveedorListadoFiltros::camposOrdenables()
        ) === []) {
            $ordenRecordado = ComprobanteProveedorListadoPreferenciasUsuario::leerOrden();
            if ($ordenRecordado !== []) {
                $filtros['sort'] = $ordenRecordado;
            }
        }

        $catalogo = ComprobanteProveedorListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ComprobanteProveedorListadoColumnas::RECURSO,
            $catalogo
        );
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = ComprobanteProveedorListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = ComprobanteProveedorListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);
        $filtros['_columnas'] = $columnasVisibles;

        $datas = $this->comprobanteRepository->leeComprobanteProveedor($filtros, true);
        $reversoYaMap = [];
        if (can(ComprobanteProveedorReversoContableSupport::SLUG_PERMISO, false)) {
            $reversoYaMap = ComprobanteProveedorReversoContableSupport::mapaYaReversados(
                $datas->pluck('id')
            );
        }
        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], ComprobanteProveedorListadoFiltros::camposOrdenables()) !== []) {
            $cortes = $this->comprobanteRepository->cortesComprobanteProveedor($filtros);
        }

        $camposFiltro = ComprobanteProveedorListadoFiltros::camposQbeDisponibles();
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
        $filtrosQuery = ComprobanteProveedorListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));

        return [
            'datas' => $datas,
            'reversoYaMap' => $reversoYaMap,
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
                ComprobanteProveedorListadoFiltros::camposOrdenables(),
                $etiquetas,
                fn (array $para): array => $this->comprobanteRepository->cortesComprobanteProveedor($para)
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

        return ComprobanteProveedorListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
    }

    private function resolverRecepcionesDisponiblesFormulario(
        mixed $data,
        int $ordencompraId,
        mixed $comprobanteId,
    ): \Illuminate\Support\Collection {
        $coleccion = collect();

        if ($ordencompraId > 0) {
            // Solo COM de esta OC: no ofrecer ni auto-seleccionar una COM de otro trimestre/OC.
            return $this->recepcionesSupport->listarDisponibles($ordencompraId, $comprobanteId, false);
        }

        // Precarga/alta sin OC (servicios, gasto): no listar COM de otros legajos del proveedor.
        // Eso hacía que Biyemas marcara COM obligatoria con recepciones ajenas a la factura.
        return $coleccion;
    }

    /** @param list<int> $recepcionesSeleccionadas */
    private function resolverComResolucionFormulario(mixed $data, array $recepcionesSeleccionadas): ?array
    {
        if (! $data || ($data->modo_carga ?? '') !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            return null;
        }

        $precargaId = (int) ($data->precarga_comprobante_proveedor_id ?? 0);
        if ($precargaId <= 0) {
            return null;
        }

        $precarga = Precarga_Comprobante_Proveedor::query()
            ->with(['proveedores', 'precarga_comprobante_proveedor_conceptos'])
            ->find($precargaId);

        if (! $precarga) {
            return null;
        }

        $data->loadMissing('ordencompras');
        $resolucion = $this->comLegajoResolucion->resolverDesdePrecarga($precarga, $data->ordencompras);

        if ($recepcionesSeleccionadas !== []) {
            return [
                'ambigua' => false,
                'mensaje' => null,
                'importe_comparacion' => $resolucion['com_resolucion']['importe_comparacion'],
                'importe_comparacion_etiqueta' => $resolucion['com_resolucion']['importe_comparacion_etiqueta'],
                'ordencompra_id' => (int) ($data->ordencompra_id ?? 0) ?: null,
            ];
        }

        return $resolucion['com_resolucion'];
    }

    /**
     * Solapa Artículos: uso operativo = match SKU/precio (flags).
     * Si están off (AGG), solo mostrar cuando ya hay líneas (OCR/precarga/edición).
     *
     * @param  \Illuminate\Support\Collection<int, mixed>|iterable<mixed>  $articulos
     */
    private function mostrarSolapaArticulosFormulario(int $empresaId, iterable $articulos): bool
    {
        if (old('articulo_skus') !== null || old('articulo_skus_marker') !== null) {
            return true;
        }

        $cfg = ComprobanteProveedorControlesConfigSupport::paraEmpresa($empresaId);
        if (! empty($cfg['match_lineas_activo']) && ! empty($cfg['activo'])) {
            return true;
        }

        if ($articulos instanceof \Illuminate\Support\Collection) {
            return $articulos->isNotEmpty();
        }

        return count(is_countable($articulos) ? $articulos : iterator_to_array($articulos)) > 0;
    }
}
