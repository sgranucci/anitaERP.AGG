<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionIngresoEgreso;
use App\Repositories\Caja\Caja_MovimientoRepositoryInterface;
use App\Repositories\Caja\Tipotransaccion_CajaRepositoryInterface;
use App\Repositories\Caja\MediopagoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Caja\CajaRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Caja\ChequeraRepositoryInterface;
use App\Repositories\Caja\ChequeRepositoryInterface;
use App\Repositories\Compras\Tipotransaccion_CompraRepositoryInterface;
use App\Repositories\Configuracion\CondicionivaRepositoryInterface;
use App\Models\Caja\Cheque;
use App\Models\Listado\ListadoEnvioProgramado;
use App\Models\Compras\Concepto_Ivacompra;
use App\Services\Caja\IngresoEgresoComprobanteIvaPdfIaService;
use App\Services\Caja\IngresoEgresoComprobanteIvaService;
use App\Services\Caja\IngresoEgresoCanjeChequeDetalleIaService;
use App\Services\Caja\IngresoEgresoService;
use App\Services\Compras\PagoproveedorComprobantePdfService;
use App\Services\Caja\IngresoEgresoAnularRevertirService;
use App\Support\Compras\ComprobanteProveedorTipoTesoreria;
use App\Support\Caja\IngresoEgresoCanjeChequeSupport;
use App\Support\Caja\IngresoEgresoConfiguracionSupport;
use App\Support\Caja\IngresoEgresoMultichequeSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaValidacionSupport;
use App\Support\Caja\IngresoEgresoImputacionDiariaSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaExcelSupport;
use App\Support\Caja\IngresoEgresoGastoBancoSupport;
use App\Support\Caja\IngresoEgresoLiquidacionTarjetaSupport;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use App\Support\Caja\IngresoEgresoListadoColumnas;
use App\Support\Caja\IngresoEgresoListadoEnvioSupport;
use App\Support\Caja\IngresoEgresoPagoProveedorSupport;
use App\Support\Caja\IngresoEgresoListadoFiltros;
use App\Support\Caja\IngresoEgresoListadoMontoSupport;
use App\Support\Caja\IngresoEgresoListadoPreferenciasUsuario;
use App\Support\Caja\IngresoEgresoListadoResumen;
use App\Support\Caja\IngresoEgresoSolicitudpagoSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Caja\IngresoEgresoTransferenciaSupport;
use App\Support\Caja\IngresoEgresoEmpresaSupport;
use App\Support\Caja\IngresoEgresoVisibilidadSupport;
use App\Queries\Caja\Caja_MovimientoQueryInterface;
use App\Exports\Caja\Caja_MovimientoExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use App\Support\Listado\RecuerdaFiltrosListado;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Exception;
use DB;

class IngresoEgresoController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_ingresoegreso';

    private $caja_movimientoRepository;
    private $caja_movimiento_cuentacajaRepository;
    private $caja_movimiento_estadoRepository;
    private $caja_movimiento_archivoRepository;
    private $tipotransaccion_cajaRepository;
    private $conceptogastoRepository;
    private $cuentacajaRepository;
    private $monedaRepository;
    private $empresaRepository;
    private $cuentacontableRepository;
    private $centrocostoRepository;
    private $caja_movimientoQuery;
    private $ingresoegresoService;
    private $cajaRepository;
    private $chequeraRepository;
    private $chequeRepository;
    private $tipotransaccionCompraRepository;
    private $condicionivaRepository;
    private $comprobanteIvaService;
    private $comprobanteIvaPdfIaService;
    private IngresoEgresoAnularRevertirService $anularRevertirService;

	public function __construct(Caja_MovimientoRepositoryInterface $caja_movimientorepository,
                                Tipotransaccion_CajaRepositoryInterface $tipotransaccion_cajarepository,
                                ConceptogastoRepositoryInterface $conceptogastorepository,
                                CuentacajaRepositoryInterface $cuentacajarepository,
                                MonedaRepositoryInterface $monedarepository,
                                EmpresaRepositoryInterface $empresarepository,
                                CuentacontableRepositoryInterface $cuentacontablerepository,
                                CentroCostoRepositoryInterface $centrocostorepository,
                                Caja_MovimientoQueryInterface $caja_movimientoquery,
                                IngresoEgresoService $ingresoegresoservice,
                                CajaRepositoryInterface $cajarepository,
                                ChequeraRepositoryInterface $chequerarepository,
                                ChequeRepositoryInterface $chequeRepository,
                                Tipotransaccion_CompraRepositoryInterface $tipotransaccionCompraRepository,
                                CondicionivaRepositoryInterface $condicionivaRepository,
                                IngresoEgresoComprobanteIvaService $comprobanteIvaService,
                                IngresoEgresoComprobanteIvaPdfIaService $comprobanteIvaPdfIaService,
                                IngresoEgresoAnularRevertirService $anularRevertirService,
                                )
    {
        $this->caja_movimientoRepository = $caja_movimientorepository;
        $this->tipotransaccion_cajaRepository = $tipotransaccion_cajarepository;
        $this->conceptogastoRepository = $conceptogastorepository;
        $this->cuentacajaRepository = $cuentacajarepository;
        $this->monedaRepository = $monedarepository;
        $this->empresaRepository = $empresarepository;
        $this->cuentacontableRepository = $cuentacontablerepository;
        $this->centrocostoRepository = $centrocostorepository;
        $this->caja_movimientoQuery = $caja_movimientoquery;
        $this->ingresoegresoService = $ingresoegresoservice;
        $this->cajaRepository = $cajarepository;
        $this->chequeraRepository = $chequerarepository;
        $this->chequeRepository = $chequeRepository;
        $this->tipotransaccionCompraRepository = $tipotransaccionCompraRepository;
        $this->condicionivaRepository = $condicionivaRepository;
        $this->comprobanteIvaService = $comprobanteIvaService;
        $this->comprobanteIvaPdfIaService = $comprobanteIvaPdfIaService;
        $this->anularRevertirService = $anularRevertirService;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-ingresos-egresos-caja');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'ingresoegreso', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }
		
        $hayMovimientosCaja = $this->caja_movimientoQuery->first();

		if (!$hayMovimientosCaja)
			$this->caja_movimientoRepository->sincronizarConAnita();

        $armado = $this->armarListado($request);
        if ($armado instanceof \Illuminate\Http\RedirectResponse) {
            return $armado;
        }

        $armado['filtrosQuery'] = $this->recordarFiltrosListadoSiCorresponde($request, $armado['filtrosQuery'] ?? []);

        return view('caja.ingresoegreso.index', $armado);
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-ingresos-egresos-caja');

        $filtros = $this->resolverFiltrosListado($request);
        $layout = IngresoEgresoListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $page = $this->caja_movimientoQuery->builderListado($filtros)->paginate(ListadoDisenadorPreviewSupport::LIMITE_MUESTRA);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            IngresoEgresoListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            IngresoEgresoListadoFiltros::camposOrdenables()
        );
        $cortes = ['activo' => false];
        if ($agrupar !== []) {
            $filtrosCortes = $filtros;
            $filtrosCortes['agrupar'] = $agrupar;
            $universo = $this->caja_movimientoQuery->builderListado($filtrosCortes)->get();
            $cortes = IngresoEgresoListadoResumen::desdeFilas($universo, $agrupar, $etiquetas)['cortes'];
        }

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => IngresoEgresoListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-ingresos-egresos-caja');

        $filtros = $this->resolverFiltrosListado($request);
        $graficosVista = ListadoLienzoSupport::normalizar(
            $request->input('graficos'),
            $request->input('grafico'),
            $request->exists('graficos'),
            IngresoEgresoListadoFiltros::camposVisual()
        );
        $layout = IngresoEgresoListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            IngresoEgresoListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'qbe' => $filtros['qbe'] ?? [],
                'sort' => $orden,
                'orden' => $orden,
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista),
                'graficos' => $graficosVista,
                'formato' => ListadoVisualSupport::normalizarFormato($request->input('formato'), IngresoEgresoListadoFiltros::camposVisual()),
                'calculadas' => IngresoEgresoListadoFiltros::normalizarCalculadas($request->input('calculadas')),
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('ingresoegreso', IngresoEgresoListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, IngresoEgresoListadoColumnas::RECURSO);
        $qs = IngresoEgresoListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('ingresoegreso', $qs)
            ->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-ingresos-egresos-caja');
        $ok = ListadoVistaSupport::eliminar($id, IngresoEgresoListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('ingresoegreso', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-ingresos-egresos-caja');
        $layout = IngresoEgresoListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, IngresoEgresoListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            IngresoEgresoListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = $this->resolverFiltrosListado($request);
        $qs = IngresoEgresoListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('ingresoegreso', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-ingresos-egresos-caja');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            IngresoEgresoListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(IngresoEgresoListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            'ingresoegreso',
            IngresoEgresoListadoFiltros::paraQueryString($this->resolverFiltrosListado($request))
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-ingresos-egresos-caja');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->filtrosDePantalla($request, $busqueda);

        switch ($formato) {
        case 'PDF':
            $caja_movimiento = $this->caja_movimientoQuery->leeCaja_Movimiento($filtros, 0, false);

            $calculadas = IngresoEgresoListadoFiltros::normalizarCalculadas($filtros['calculadas'] ?? []);
            $view = \View::make('caja.ingresoegreso.listado', compact('caja_movimiento', 'calculadas'))->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_caja_movimiento';

            $pdf = \App::make('dompdf.wrapper');
            $pdf->setPaper('legal', 'landscape');
            $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

            return response()->download($path.'/'.$nombre_pdf.'.pdf');

        case 'EXCEL':
            return (new Caja_MovimientoExport($this->caja_movimientoQuery))
                        ->parametros($filtros, false)
                        ->download('caja_movimiento.xlsx');

        case 'CSV':
            return (new Caja_MovimientoExport($this->caja_movimientoQuery))
                        ->parametros($filtros, true)
                        ->download('caja_movimiento.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('ingresoegreso', IngresoEgresoListadoFiltros::paraQueryString($filtros));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear(Request $request, $caja_id = null)
    {
        can('crear-ingresos-egresos-caja');

        $tipotransaccion_caja_query = $this->tipotransaccion_cajaRepository->all();
        $conceptogasto_query = $this->conceptogastoRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $cuentacaja_query = $this->cuentacajaRepository->all();
        $cuentacontable_query = $this->cuentacontableRepository->all();
        $centrocosto_query = $this->centrocostoRepository->all();
        $chequera_query = $this->chequeraRepository->all();
        $caracter_enum = Cheque::$enumCaracter;
        $para_dep_enum = Cheque::$enumParaDep;
        $negociable_enum = Cheque::$enumNegociable;

        $nombreCaja = '';
        $origen = 'ingresoegreso';
        if (isset($caja_id))
        {
            $caja = $this->cajaRepository->find($caja_id);

            if ($caja)
                $nombreCaja = $caja->nombre;

            $origen = 'movimientocaja';
        } elseif ($request->input('origen') === 'solicitudpago') {
            $origen = 'solicitudpago';
        }

        $data = new \App\Models\Caja\Caja_Movimiento();
        $solicitudpagoOrigen = null;
        if ($request->filled('solicitudpago_id')) {
            $spId = (int) $request->input('solicitudpago_id');
            $data->solicitudpago_id = $spId;
            $solicitudpagoOrigen = \App\Models\Solicitudpago\Solicitudpago::query()
                ->with(['proveedores', 'monedas', 'cuentas.cuentacontables', 'cuentas.centrocostos', 'retenciones'])
                ->find($spId);
            if ($solicitudpagoOrigen) {
                if (! $request->filled('empresa_id') && $solicitudpagoOrigen->empresa_id) {
                    $data->empresa_id = (int) $solicitudpagoOrigen->empresa_id;
                    session(['empresa_id' => $data->empresa_id]);
                }
                if (! $request->filled('proveedor_id') && $solicitudpagoOrigen->proveedor_id) {
                    $data->proveedor_id = (int) $solicitudpagoOrigen->proveedor_id;
                }
                if (! $request->filled('detalle')
                    || \App\Support\Caja\IngresoEgresoSolicitudpagoSupport::esDescripcionGenericaPagoSp(
                        (string) $request->input('detalle')
                    )
                ) {
                    $data->detalle = \App\Support\Caja\IngresoEgresoSolicitudpagoSupport::descripcionMovimientoDesdeSp(
                        $solicitudpagoOrigen
                    );
                }
                $tipoSpId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorConfig($solicitudpagoOrigen);
                if ($tipoSpId > 0) {
                    $data->tipotransaccion_caja_id = $tipoSpId;
                    session(['tipotransaccion_caja_id' => $tipoSpId]);
                }
            }
        }
        // Desde "Pago a proveedores": entrar a IE ya con tipo OPP (u otro id pasado).
        if ($request->filled('tipotransaccion_caja_id') && empty($data->tipotransaccion_caja_id)) {
            $tipoId = (int) $request->input('tipotransaccion_caja_id');
            if ($tipoId > 0) {
                $data->tipotransaccion_caja_id = $tipoId;
                session(['tipotransaccion_caja_id' => $tipoId]);
            }
        }
        if ($request->filled('empresa_id')) {
            $data->empresa_id = (int) $request->input('empresa_id');
            session(['empresa_id' => $data->empresa_id]);
        }
        if ($request->filled('proveedor_id')) {
            $data->proveedor_id = (int) $request->input('proveedor_id');
        }
        if ($request->filled('detalle')) {
            $detalleReq = (string) $request->input('detalle');
            // No pisar el detalle Anita de la SP con el placeholder "Pago SP N" del redirect.
            if ($solicitudpagoOrigen === null
                || ! \App\Support\Caja\IngresoEgresoSolicitudpagoSupport::esDescripcionGenericaPagoSp($detalleReq)
            ) {
                $data->detalle = $detalleReq;
            } elseif (trim((string) ($data->detalle ?? '')) === '') {
                $data->detalle = \App\Support\Caja\IngresoEgresoSolicitudpagoSupport::descripcionMovimientoDesdeSp(
                    $solicitudpagoOrigen
                );
            }
        }
        if ($data->proveedor_id && $solicitudpagoOrigen && $solicitudpagoOrigen->proveedores) {
            $data->setRelation('proveedores', $solicitudpagoOrigen->proveedores);
        } elseif ($data->proveedor_id) {
            $prov = \App\Models\Compras\Proveedor::query()->find($data->proveedor_id);
            if ($prov) {
                $data->setRelation('proveedores', $prov);
            }
        }

        return view('caja.ingresoegreso.crear', array_merge(
            compact('tipotransaccion_caja_query', 'moneda_query',
                'conceptogasto_query',
                'empresa_query', 'cuentacaja_query', 'cuentacontable_query',
                'centrocosto_query', 'chequera_query', 'caracter_enum',
                'para_dep_enum', 'negociable_enum',
                'caja_id', 'nombreCaja', 'origen', 'data', 'solicitudpagoOrigen'),
            $this->datosComprobantesIva(null),
        ));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionIngresoEgreso $request)
    {
        try {
            IngresoEgresoEmpresaSupport::assertAlGuardar(
                false,
                (int) session('empresa_id'),
                (int) $request->input('empresa_id')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['errores' => $e->getMessage()]);
        }

        session(['empresa_id' => $request->empresa_id]);

		return $this->ingresoegresoService->guardaIngresoEgreso($request);
	}

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id, $origen = null)
    {
        if (! can('editar-ingresos-egresos-caja', false) && ! can('listar-ingresos-egresos-caja', false)) {
            can('editar-ingresos-egresos-caja');
        }
        IngresoEgresoVisibilidadSupport::abortSiNoAccesible((int) $id);

        if (!isset($origen))
            $origen = 'ingresoegreso';

        $data = $this->caja_movimientoRepository->find($id);
        $data->loadMissing(['solicitudpagos.monedas', 'solicitudpagos.retenciones', 'tipotransaccioncajas']);

        $solicitudpagoOrigen = $data->solicitudpagos;
        $tipotransaccion_caja_query = $this->tipotransaccion_cajaRepository->all();
        $conceptogasto_query = $this->conceptogastoRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $cuentacaja_query = $this->cuentacajaRepository->all();
        $cuentacontable_query = $this->cuentacontableRepository->all();
        $centrocosto_query = $this->centrocostoRepository->all();
        $chequera_query = $this->chequeraRepository->all();
        $caracter_enum = Cheque::$enumCaracter;
        $para_dep_enum = Cheque::$enumParaDep;
        $negociable_enum = Cheque::$enumNegociable;
        $caja_id = $data->caja_id;

        $nombreCaja = '';
        if (isset($caja_id))
        {
            $caja = $this->cajaRepository->find($caja_id);

            if ($caja)
                $nombreCaja = $caja->nombre;
        }

        return view('caja.ingresoegreso.editar', array_merge(
            compact('data',
                'tipotransaccion_caja_query', 'moneda_query',
                'conceptogasto_query',
                'empresa_query', 'cuentacaja_query', 'cuentacontable_query',
                'centrocosto_query', 'chequera_query', 'caracter_enum',
                'para_dep_enum', 'negociable_enum',
                'caja_id', 'nombreCaja', 'origen', 'solicitudpagoOrigen'),
            $this->datosComprobantesIva((int) $id),
        ));
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionIngresoEgreso $request, $id)
    {
        can('actualizar-ingresos-egresos-caja');
        IngresoEgresoVisibilidadSupport::abortSiNoAccesible((int) $id);

        $empresaAnterior = (int) ($this->caja_movimientoRepository->find($id)->empresa_id ?? 0);
        try {
            IngresoEgresoEmpresaSupport::assertAlGuardar(
                true,
                $empresaAnterior,
                (int) $request->input('empresa_id')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['errores' => $e->getMessage()]);
        }

        session(['empresa_id' => $request->empresa_id]);
        
        return $this->ingresoegresoService->actualizaIngresoEgreso($request, $id);
    }

    // Copiar o copia revirtiendo ingreso egreso

    public function copiarIngresoEgreso(Request $request)
    {
        return $this->ingresoegresoService->copiarIngresoEgreso($request);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id, $origen = null)
    {
        // El borrado crudo no reabre SP ni desmarca facturas CC; usar Revertir o Anular físico.
        $mensaje = 'No se permite eliminar el movimiento. Use Revertir (compensatorio) o Anular físico (solo administrador).';

        if ($request->ajax()) {
            return response()->json(['mensaje' => $mensaje], 403);
        }

        return redirect()
            ->back()
            ->with('mensaje', $mensaje);
    }

    public function anularFisicamente(Request $request, int $id)
    {
        can('anular-ingresos-egresos-caja');
        IngresoEgresoVisibilidadSupport::abortSiNoAccesible($id);

        try {
            $resultado = $this->anularRevertirService->anularFisicamente($id);
            if ($request->ajax()) {
                return response()->json([
                    'mensaje' => 'ok',
                    'resultado' => $resultado,
                ]);
            }

            return redirect()->route('ingresoegreso')->with('mensaje', 'Movimiento anulado físicamente.');
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['mensaje' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('mensaje', $e->getMessage());
        }
    }

    public function revertirIngresoEgreso(Request $request, $id = null)
    {
        can('revertir-ingresos-egresos-caja');
        $id = (int) ($id ?? $request->input('id') ?? $request->input('caja_movimiento_id') ?? 0);
        if ($id <= 0) {
            if ($request->ajax()) {
                return response()->json(['mensaje' => 'Falta id de movimiento.'], 422);
            }

            return redirect()->back()->with('mensaje', 'Falta id de movimiento.');
        }

        IngresoEgresoVisibilidadSupport::abortSiNoAccesible($id);

        try {
            $resultado = $this->anularRevertirService->revertir($id, $request->input('fecha'), true, true);
            $mensaje = ! empty($resultado['pagoproveedor_reverso_id'])
                ? 'OP revertida. Compensatoria N° '.$resultado['numerotransaccion'].'.'
                : 'Movimiento revertido. Anulación N° '.$resultado['numerotransaccion'].'.';
            if (! empty($resultado['aviso'])) {
                $mensaje .= ' '.$resultado['aviso'];
            }

            if ($request->ajax()) {
                return response()->json([
                    'mensaje' => 'ok',
                    'resultado' => $resultado,
                ]);
            }

            return redirect()->route('ingresoegreso')->with('mensaje', $mensaje);
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['mensaje' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('mensaje', $e->getMessage());
        }
    }

    public function generaAsientoContable(Request $request)
    {
        return $this->ingresoegresoService->generaAsientoContable($request->all());
    }

    public function imprimir(int $id)
    {
        can('listar-ingresos-egresos-caja');
        IngresoEgresoVisibilidadSupport::abortSiNoAccesible($id);

        $movimiento = $this->caja_movimientoRepository->find($id);

        // La OP de proveedores guarda el asiento, las retenciones y las facturas
        // aplicadas en pagoproveedor (el asiento no lleva caja_movimiento_id).
        // El comprobante de caja no los ve y sale incompleto.
        $pagoId = (int) ($movimiento->pagoproveedor_id ?? 0);
        if ($pagoId > 0) {
            return app(PagoproveedorComprobantePdfService::class)->generarRespuesta($pagoId);
        }

        $movimiento->loadMissing([
            'solicitudpagos.conceptos',
            'solicitudpagos.centrocostos',
            'solicitudpagos.monedas',
            'solicitudpagos.cuentas.centrocostos',
            'empresas.localidad',
            'proveedores.condicionivas',
            'proveedores.condicionIIBBs',
            'usuarios',
            'tipotransaccioncajas',
            'caja_movimiento_cuentacajas.cuentacajas',
            'caja_movimiento_cuentacajas.monedas',
            'cheques.bancos',
            'cheques.monedas',
            'asientos.asiento_movimientos.cuentacontables',
            'asientos.asiento_movimientos.centrocostos',
            'comprobante_proveedores.tipotransaccion_compras',
            'comprobante_proveedores.comprobante_proveedor_conceptos.concepto_ivacompras',
            'comprobante_proveedores.proveedores',
        ]);

        $cobranzaTarjeta = IngresoEgresoLiquidacionTarjetaSupport::resumenImpresion(
            $movimiento->comprobante_proveedores
        );

        $pdf = Pdf::loadView('caja.ingresoegreso.comprobante', [
            'movimiento' => $movimiento,
            'cobranzaTarjeta' => $cobranzaTarjeta,
        ])->setPaper('a4');

        $dir = storage_path('pdf/ingresoegreso');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // Asegurar escritura por www-data aunque el dir lo haya creado CLI/otro usuario.
        if (! is_writable($dir)) {
            @chmod($dir, 0775);
        }
        if (! is_writable($dir)) {
            throw new \RuntimeException(
                'No se puede escribir en '.$dir.'. Revisar permisos (grupo www-data, 775).'
            );
        }
        $path = $dir.'/op_'.$movimiento->id.'.pdf';
        $pdf->save($path);

        $tipoCaja = $movimiento->tipotransaccioncajas ?? null;
        $abrevArchivo = strtoupper(trim((string) ($tipoCaja->abreviatura ?? '')));
        $abrev3 = IngresoEgresoImputacionDiariaSupport::tipoDesdeAbreviatura($abrevArchivo);
        if (IngresoEgresoTransferenciaSupport::esTransferencia($tipoCaja)) {
            $nombreArchivo = 'transferencia_'.$movimiento->numerotransaccion.'.pdf';
        } elseif (IngresoEgresoCanjeChequeSupport::esCanje($tipoCaja)) {
            $nombreArchivo = 'canje_'.$movimiento->numerotransaccion.'.pdf';
        } elseif (! empty($cobranzaTarjeta['es'])) {
            $nombreArchivo = 'cobranza_tarjeta_'.$movimiento->numerotransaccion.'.pdf';
        } elseif (IngresoEgresoImputacionDiariaSupport::esTipoOppIe($abrev3)) {
            $nombreArchivo = 'orden_pago_'.$movimiento->numerotransaccion.'.pdf';
        } else {
            $slug = $abrevArchivo !== '' ? strtolower($abrevArchivo) : 'ingreso_egreso';
            $nombreArchivo = $slug.'_'.$movimiento->numerotransaccion.'.pdf';
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombreArchivo.'"',
        ]);
    }

    public function buscarCheque(Request $request)
    {
        can('listar-ingresos-egresos-caja', false);

        $empresaId = (int) $request->input('empresa_id');
        $numero = trim((string) $request->input('numerocheque', ''));
        $bancoId = (int) $request->input('banco_id', 0);

        if ($empresaId <= 0 || $numero === '') {
            return response()->json(['mensaje' => 'ng']);
        }

        $query = Cheque::query()
            ->where('empresa_id', $empresaId)
            ->where('numerocheque', $numero)
            ->whereNotIn('estado', ['A']);

        if ($bancoId > 0) {
            $query->where('banco_id', $bancoId);
        }

        $cheque = $query
            ->with(['bancos', 'monedas', 'cuentacajas', 'chequeras'])
            ->first();
        if ($cheque === null) {
            return response()->json(['mensaje' => 'ng']);
        }

        $chequera = $cheque->chequeras;
        $etiquetaChequera = '';
        if ($chequera !== null) {
            $etiquetaChequera = \App\Support\Caja\ChequeConsultaChequeraSupport::etiquetaCompleta(
                (string) ($chequera->codigo ?? ''),
                (string) ($chequera->tipocheque ?? 'N'),
                $chequera->desdenumerocheque ?? null,
                $chequera->hastanumerocheque ?? null
            );
        }

        return response()->json([
            'mensaje' => 'ok',
            'cheque' => [
                'id' => $cheque->id,
                'origen' => $cheque->origen,
                'numerocheque' => $cheque->numerocheque,
                'monto' => $cheque->monto,
                'moneda_id' => $cheque->moneda_id,
                'cotizacion' => $cheque->cotizacion,
                'fechapago' => $cheque->fechapago,
                'banco_id' => $cheque->banco_id,
                'banco' => $cheque->bancos->nombre ?? '',
                'banco_codigo' => $cheque->bancos->codigo ?? '',
                'cuentacaja_id' => $cheque->cuentacaja_id,
                'cuentacaja_codigo' => $cheque->cuentacajas->codigo ?? '',
                'cuentacaja_nombre' => $cheque->cuentacajas->nombre ?? '',
                'chequera_id' => $cheque->chequera_id,
                'chequera_etiqueta' => $etiquetaChequera,
                'chequera_tipo' => $chequera !== null ? (string) ($chequera->tipocheque ?? '') : '',
                'chequera_tipochequera' => $chequera !== null ? (string) ($chequera->tipochequera ?? '') : '',
                'sucursalpago' => $cheque->sucursalpago,
                'cuentalibradora' => $cheque->cuentalibradora,
                'anombrede' => $cheque->anombrede,
            ],
        ]);
    }

    /**
     * Sugiere el detalle del movimiento leyendo los cheques a canjear (IA + fallback).
     */
    public function sugerirDetalleCanjeCheque(Request $request, IngresoEgresoCanjeChequeDetalleIaService $detalleIaService)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $cheques = $request->input('cheques', []);
        if (! is_array($cheques)) {
            $cheques = [];
        }

        $resultado = $detalleIaService->sugerir(array_values($cheques));

        return response()->json([
            'mensaje' => 'ok',
            'detalle' => $resultado['detalle'],
            'fuente' => $resultado['fuente'],
            'error' => $resultado['error'],
        ]);
    }

    public function previewAsientoComprobanteIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $payload = json_decode((string) $request->input('comprobante_json', '{}'), true);
        if (! is_array($payload)) {
            return response()->json(['mensaje' => 'ng', 'error' => 'JSON inválido']);
        }

        $empresaId = (int) $request->input('empresa_id', $payload['empresa_id'] ?? 0);

        return response()->json(array_merge(
            ['mensaje' => 'ok'],
            $this->comprobanteIvaService->previewAsientoComprobante($payload, $empresaId),
        ));
    }

    public function previewPdfComprobanteIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $request->validate([
            'pdf' => 'required|file|mimes:pdf|max:20480',
            'empresa_id' => 'required|integer|min:1',
        ]);

        try {
            $resultado = $this->comprobanteIvaPdfIaService->preview(
                $request->file('pdf'),
                (int) $request->input('empresa_id'),
            );

            return response()->json(array_merge(['mensaje' => 'ok'], $resultado));
        } catch (\Throwable $e) {
            return response()->json(['mensaje' => 'ng', 'error' => $e->getMessage()]);
        }
    }

    public function validarTotalesComprobantesIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $comprobantes = json_decode((string) $request->input('comprobantes_ivacompra_json', '[]'), true);
        if (! is_array($comprobantes)) {
            return response()->json(['mensaje' => 'ng', 'error' => 'JSON de comprobantes inválido']);
        }

        if ($comprobantes === []) {
            return response()->json(['mensaje' => 'ok', 'valido' => true]);
        }

        $contextoOpv = [
            'tipotransaccion_caja_id' => (int) $request->input('tipotransaccion_caja_id', 0),
            'tipo_abreviatura' => (string) $request->input('tipo_abreviatura', ''),
            'tipo_operacion' => (string) $request->input('tipo_operacion', ''),
            'comprobantes_ivacompra_json' => $comprobantes,
        ];
        if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($contextoOpv)) {
            return response()->json([
                'mensaje' => 'ng',
                'error' => 'La operación varia (OPV) no admite comprobantes. Quitá los comprobantes y dejá solo el asiento contable.',
                'valido' => false,
            ]);
        }

        $lineasCaja = [];
        $montos = $request->input('montos', []);
        $monedaIds = $request->input('moneda_ids', []);
        $cotizaciones = $request->input('cotizaciones', []);

        if (is_array($montos)) {
            for ($i = 0; $i < count($montos); $i++) {
                $lineasCaja[] = [
                    'montos' => $montos[$i] ?? 0,
                    'moneda_ids' => $monedaIds[$i] ?? 1,
                    'cotizaciones' => $cotizaciones[$i] ?? 1,
                ];
            }
        }

        $monedaRef = (int) ($monedaIds[0] ?? 1);
        $conceptoGastoId = (int) $request->input('conceptogasto_id', 0);
        $debesAsiento = $request->input('debeasientos', []);
        $haberesAsiento = $request->input('haberasientos', []);
        $monedaAsientoIds = $request->input('monedaasiento_ids', []);
        $cotizacionesAsiento = $request->input('cotizacionasientos', []);

        $debes = is_array($debesAsiento) ? $debesAsiento : [];
        $haberes = is_array($haberesAsiento) ? $haberesAsiento : [];
        $monedasAsiento = is_array($monedaAsientoIds) ? $monedaAsientoIds : [];
        $cotizAsiento = is_array($cotizacionesAsiento) ? $cotizacionesAsiento : [];
        $totalPagoRespuesta = IngresoEgresoComprobanteIvaValidacionSupport::totalPagoCaja($lineasCaja, $monedaRef);

        try {
            $this->comprobanteIvaService->validarTotalesContraCaja(
                $comprobantes,
                $lineasCaja,
                $monedaRef,
                $conceptoGastoId,
                $debes,
                $haberes,
                $monedasAsiento,
                $cotizAsiento,
                $contextoOpv,
                (string) $request->input('fecha', ''),
            );

            return response()->json([
                'mensaje' => 'ok',
                'valido' => true,
                'total_comprobantes' => IngresoEgresoComprobanteIvaValidacionSupport::totalComprobantes($comprobantes, $monedaRef),
                'total_pago' => $totalPagoRespuesta,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'mensaje' => 'ng',
                'valido' => false,
                'error' => $e->getMessage(),
                'total_comprobantes' => IngresoEgresoComprobanteIvaValidacionSupport::totalComprobantes($comprobantes, $monedaRef),
                'total_pago' => $totalPagoRespuesta,
            ]);
        }
    }

    public function validarDuplicadoComprobanteIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $payload = json_decode((string) $request->input('comprobante_json', '{}'), true);
        if (! is_array($payload)) {
            return response()->json(['mensaje' => 'ng', 'error' => 'JSON inválido']);
        }

        $empresaId = (int) $request->input('empresa_id', $payload['empresa_id'] ?? 0);
        $excluirId = (int) ($payload['id'] ?? 0) ?: null;

        $error = $this->comprobanteIvaService->verificarDuplicadoDesdePayload($payload, $empresaId, $excluirId);

        if ($error !== null) {
            return response()->json(['mensaje' => 'ng', 'valido' => false, 'error' => $error]);
        }

        return response()->json(['mensaje' => 'ok', 'valido' => true]);
    }

    public function resolverBancoGastoComprobanteIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $lineas = json_decode((string) $request->input('lineas_json', '[]'), true);
        if (! is_array($lineas)) {
            return response()->json(['mensaje' => 'ng', 'error' => 'JSON de cuentas inválido']);
        }

        $elegida = (int) $request->input('cuentacaja_id', 0);

        return response()->json(array_merge(
            ['mensaje' => 'ok'],
            IngresoEgresoGastoBancoSupport::resolver($lineas, $elegida > 0 ? $elegida : null)
        ));
    }

    public function previewExcelComprobanteIva(Request $request)
    {
        can('crear-ingresos-egresos-caja', false);
        can('editar-ingresos-egresos-caja', false);

        $archivo = $request->file('archivo');
        if ($archivo === null || ! $archivo->isValid()) {
            return response()->json(['mensaje' => 'ng', 'error' => 'Seleccione un archivo Excel.'], 422);
        }
        $extension = strtolower((string) $archivo->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            return response()->json(['mensaje' => 'ng', 'error' => 'El archivo tiene que ser .xlsx, .xls o .csv.'], 422);
        }

        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId <= 0) {
            return response()->json(['mensaje' => 'ng', 'error' => 'Seleccione la empresa del ingreso o egreso antes de importar.'], 422);
        }

        try {
            return response()->json(
                app(IngresoEgresoComprobanteIvaExcelSupport::class)->previsualizar($archivo->getRealPath(), $empresaId)
            );
        } catch (\Throwable $e) {
            return response()->json(['mensaje' => 'ng', 'error' => 'No se pudo leer el Excel. '.$e->getMessage()], 422);
        }
    }

    /** @return array<string, mixed> */
    private function datosComprobantesIva(?int $cajaMovimientoId): array
    {
        $tipotransaccion_compra_query = $this->tipotransaccionCompraRepository->all('*');
        $condicioniva_query = $this->condicionivaRepository->all();
        $tipos_tesoreria = ComprobanteProveedorTipoTesoreria::todos();

        $conceptos = Concepto_Ivacompra::query()
            ->with(['impuestos', 'concepto_ivacompra_empresas'])
            ->get();

        $cuentaIds = [];
        foreach ($conceptos as $c) {
            $mapa = $c->mapaCuentaDebePorEmpresa();
            foreach ($mapa as $cuentaId) {
                if ((int) $cuentaId > 0) {
                    $cuentaIds[(int) $cuentaId] = true;
                }
            }
            $legacy = (int) ($c->cuentacontabledebe_id ?? 0);
            if ($legacy > 0) {
                $cuentaIds[$legacy] = true;
            }
        }

        $cuentasDetalle = [];
        if ($cuentaIds !== []) {
            $filasCuenta = \App\Models\Contable\Cuentacontable::query()
                ->whereIn('id', array_keys($cuentaIds))
                ->get(['id', 'codigo', 'nombre']);
            foreach ($filasCuenta as $cuenta) {
                $cuentasDetalle[(string) $cuenta->id] = [
                    'codigo' => (string) ($cuenta->codigo ?? ''),
                    'nombre' => (string) ($cuenta->nombre ?? ''),
                ];
            }
        }

        $conceptos_cuenta_meta = $conceptos
            ->mapWithKeys(static function (Concepto_Ivacompra $c) use ($cuentasDetalle) {
                $mapa = $c->mapaCuentaDebePorEmpresa();
                $primeraClave = array_key_first($mapa);
                $cuentaDebeId = (int) ($c->cuentacontabledebe_id ?? ($primeraClave !== null ? ($mapa[$primeraClave] ?? 0) : 0));
                $det = $cuentasDetalle[(string) $cuentaDebeId] ?? [];

                return [
                    (string) $c->id => [
                        'codigo' => (string) $c->codigo,
                        'nombre' => $c->nombre,
                        'tipoconcepto' => $c->tipoconcepto,
                        'cuenta_debe_id' => $cuentaDebeId,
                        'cuenta_debe_codigo' => (string) ($det['codigo'] ?? ''),
                        'cuenta_debe_nombre' => (string) ($det['nombre'] ?? ''),
                        'cuentas_por_empresa' => $mapa,
                        'impuesto_tasa' => round((float) ($c->impuestos->valor ?? 0), 3),
                    ],
                ];
            })
            ->all();

        $cuentas_detalle_meta = $cuentasDetalle;

        $comprobantes_ivacompra_inicial = $cajaMovimientoId
            ? $this->comprobanteIvaService->listarPorCajaMovimiento($cajaMovimientoId)
            : [];

        $liquidacion_tarjeta = IngresoEgresoLiquidacionTarjetaSupport::catalogo();
        $muestraCobranzaTarjeta = IngresoEgresoConfiguracionSupport::muestraCobranzaTarjeta()
            || IngresoEgresoLiquidacionTarjetaSupport::hay($comprobantes_ivacompra_inicial);
        $metaMultichequeIe = IngresoEgresoMultichequeSupport::metaUi();
        $muestraMultichequeIe = (bool) ($metaMultichequeIe['muestra'] ?? false);

        return compact(
            'tipotransaccion_compra_query',
            'condicioniva_query',
            'tipos_tesoreria',
            'conceptos_cuenta_meta',
            'cuentas_detalle_meta',
            'comprobantes_ivacompra_inicial',
            'liquidacion_tarjeta',
            'muestraCobranzaTarjeta',
            'metaMultichequeIe',
            'muestraMultichequeIe',
        );
    }

    /**
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    private function armarListado(Request $request): array|\Illuminate\Http\RedirectResponse
    {
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(IngresoEgresoListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                IngresoEgresoListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->boolean('filtro_limpiar')
            && ! $request->has('tipos')
            && ! $request->has('filtro_periodo')
            && ! $request->has('empresa_id')
            && ! $request->has('empresa_todas')
            && ! $request->has('fecha_desde')
            && ! $request->has('fecha_hasta')
            && ! $request->has('solicitudpago_id')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(IngresoEgresoListadoColumnas::RECURSO, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol(IngresoEgresoListadoColumnas::RECURSO, (int) session('rol_id'));
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            $this->resolverFiltrosListado($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = IngresoEgresoListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito'], $filtros['_limpiar']);
        $vistaJson = ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null;
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            $vistaJson,
            IngresoEgresoListadoFiltros::camposVisual()
        );
        $filtros = IngresoEgresoListadoFiltros::mezclarCalculadas($filtros, $request, $vistaJson);
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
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
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar(
                    $vistaActiva,
                    [],
                    $filtros['agrupar'] ?? []
                );
            }
            $params = IngresoEgresoListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif ($forzarEstandar) {
                $params['vista_estandar'] = 1;
            }

            return redirect()
                ->route('ingresoegreso', $params)
                ->with('mensaje', 'Se quitó el orden de la grilla.');
        }

        $catalogo = IngresoEgresoListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            IngresoEgresoListadoColumnas::RECURSO,
            $catalogo
        );
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = IngresoEgresoListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = IngresoEgresoListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $builder = $this->caja_movimientoQuery->builderListado($filtros);
        $universo = (clone $builder)->get();
        $resumen = IngresoEgresoListadoResumen::desdeFilas($universo, $filtros['agrupar'] ?? [], $etiquetas);
        $graficoSeries = $this->seriesGraficos($filtros, $etiquetas, $universo);
        $caja_movimiento = (clone $builder)->paginate(10);
        // Página aparte del universo: precarga OPV para que el blade no dispare loadMissing.
        IngresoEgresoListadoMontoSupport::precargarAsientosOpv($caja_movimiento);
        IngresoEgresoPagoProveedorSupport::marcarMailEnPagina($caja_movimiento);

        $camposFiltro = IngresoEgresoListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = IngresoEgresoListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($request->boolean('filtro_limpiar')) {
            $filtrosQuery['filtro_limpiar'] = 1;
        }
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        return [
            'caja_movimiento' => $caja_movimiento,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'alcance_centro_costo' => IngresoEgresoVisibilidadSupport::etiquetaAlcanceActivo(),
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
            'vistasListado' => $vistas,
            'vistaActiva' => $vistaActiva,
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'cortes' => $resumen['cortes'],
            'totalesListado' => $resumen['totales'],
            'tiposFichas' => IngresoEgresoListadoColumnas::tiposEnUso(),
            'graficoSeries' => $graficoSeries,
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
            'rolesVista' => ListadoVisualSupport::rolesParaInstalacion(),
            'enviosProgramados' => ListadoEnvioProgramado::query()
                ->where('usuario_id', (int) auth()->id())
                ->where('recurso', IngresoEgresoListadoColumnas::RECURSO)
                ->where('activo', true)
                ->orderByDesc('id')
                ->get(),
        ];
    }

    public function enviarListado(Request $request)
    {
        can('listar-ingresos-egresos-caja');
        $email = trim((string) $request->input('email', ''));
        $filtros = $this->filtrosDePantalla($request);
        $qs = IngresoEgresoListadoFiltros::paraQueryString($filtros);
        $qs = array_merge($qs, ListadoVisualSupport::paraQueryString($filtros));
        if ($request->filled('vista_id')) {
            $qs['vista_id'] = (int) $request->input('vista_id');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('ingresoegreso', $qs)->with('error', 'El correo no es válido.');
        }

        $frecuencia = (string) $request->input('programar', '');
        if (in_array($frecuencia, ['diaria', 'semanal'], true)) {
            ListadoEnvioProgramado::query()->create([
                'recurso' => IngresoEgresoListadoColumnas::RECURSO,
                'usuario_id' => (int) auth()->id(),
                'email' => $email,
                'frecuencia' => $frecuencia,
                'filtros_json' => $filtros,
                'activo' => true,
            ]);

            return redirect()->route('ingresoegreso', $qs)->with(
                'mensaje',
                $frecuencia === 'semanal'
                    ? 'El listado queda programado cada lunes a '.$email.'.'
                    : 'El listado queda programado todos los días a '.$email.'.'
            );
        }

        try {
            $filas = IngresoEgresoListadoEnvioSupport::enviar($filtros, $email);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('ingresoegreso', $qs)
                ->with('error', 'No se pudo enviar el listado. Revisá el correo o la configuración de mail.');
        }

        $recorte = $filas >= IngresoEgresoListadoEnvioSupport::MAX_FILAS;
        $aviso = 'Listado enviado a '.$email.'.';
        if ($recorte) {
            $aviso .= ' El archivo trae hasta '.number_format(IngresoEgresoListadoEnvioSupport::MAX_FILAS, 0, ',', '.').' filas.';
        }

        return redirect()->route('ingresoegreso', $qs)->with('mensaje', $aviso);
    }

    public function bajaEnvioProgramado(int $id)
    {
        can('listar-ingresos-egresos-caja');
        $envio = ListadoEnvioProgramado::query()
            ->where('usuario_id', (int) auth()->id())
            ->where('recurso', IngresoEgresoListadoColumnas::RECURSO)
            ->whereKey($id)
            ->first();
        if ($envio) {
            $envio->activo = false;
            $envio->save();
        }

        return redirect()->back()->with('mensaje', 'Se dio de baja el envío programado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function filtrosDePantalla(Request $request, ?string $busquedaRuta = null): array
    {
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistaJson = null;
        $filtros = $this->resolverFiltrosListado($request, $busquedaRuta);
        if ($request->filled('vista_id')) {
            $vista = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                IngresoEgresoListadoColumnas::RECURSO,
                $usuarioId
            );
            if ($vista && is_array($vista->filtros_json)) {
                $vistaJson = $vista->filtros_json;
                $filtros = IngresoEgresoListadoFiltros::fusionarDesdeVista($filtros, $vistaJson);
            }
        }
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            $vistaJson,
            IngresoEgresoListadoFiltros::camposVisual()
        );

        return IngresoEgresoListadoFiltros::mezclarCalculadas($filtros, $request, $vistaJson);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, string>  $etiquetas
     * @param  iterable<int, object>  $universo
     * @return list<array<string, mixed>>
     */
    private function seriesGraficos(array $filtros, array $etiquetas, iterable $universo): array
    {
        $campos = IngresoEgresoListadoFiltros::camposVisual();
        $lista = is_array($filtros['graficos'] ?? null) ? $filtros['graficos'] : [];
        if ($lista === [] && ($filtros['grafico']['tipo'] ?? '') !== '') {
            $lista = [$filtros['grafico']];
        }
        $out = [];
        foreach ($lista as $grafico) {
            if (! is_array($grafico) || ($grafico['tipo'] ?? '') === '') {
                continue;
            }
            $para = $filtros;
            $para['grafico'] = $grafico;
            $cortesPara = ListadoVisualSupport::filtrosParaCortes($para, $campos);
            if ($cortesPara === null) {
                continue;
            }
            $filas = ($cortesPara['qbe'] ?? []) == ($filtros['qbe'] ?? [])
                ? $universo
                : $this->caja_movimientoQuery->builderListado($cortesPara)->get();
            $cortes = IngresoEgresoListadoResumen::desdeFilas(
                $filas,
                $cortesPara['agrupar'] ?? [],
                $etiquetas
            )['cortes'] ?? ['filas' => []];
            $out[] = ListadoVisualSupport::serie($cortesPara['grafico'], is_array($cortes) ? $cortes : ['filas' => []], $etiquetas);
        }

        return $out;
    }

    private function resolverFiltrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = optional($this->empresaRepository->allFiltrado()->first())->id;

        return IngresoEgresoListadoFiltros::resolverDesdeRequest(
            $request,
            $busquedaRuta,
            $empresaDefault ? (int) $empresaDefault : null
        );
    }
}
