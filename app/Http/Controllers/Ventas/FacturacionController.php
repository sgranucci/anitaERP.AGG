<?php

namespace App\Http\Controllers\Ventas;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Support\Ventas\UsuarioPreferenciaFacturacionSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use App\Services\Ventas\FacturacionService;
use App\Services\Ventas\FacturaAnitaImportarParaNcService;
use App\Services\Ventas\FacturacionServiceFerli;
use App\Support\Stock\MovimientoStockFerliSupport;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Repositories\Ventas\TipotransaccionRepository;
use App\Repositories\Ventas\TransporteRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepository;
use App\Repositories\Stock\LoteRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepositoryInterface;
use App\Repositories\Ventas\TipotransaccionRepositoryInterface;
use App\Repositories\Ventas\IncotermRepositoryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\Actividad_ArcaRepositoryInterface;
use App\Repositories\Ventas\DescuentoventaRepositoryInterface;
use App\Models\Stock\Mventa;
use App\Models\Stock\Unidadmedida;
use App\Models\Configuracion\Impuesto;
use App\Models\Stock\Depmae;
use App\Models\Stock\Modulo;
use App\Models\Stock\Listaprecio;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Condicionventa;
use App\Exports\Ventas\FacturaExport;
use App\Models\Ventas\Venta;
use App\Support\Ventas\ComprobanteImpresionFormulario;
use App\Support\Ventas\ComprobanteImpresionSesionUrlSupport;
use App\Support\Ventas\ArcaApocClienteOperacionValidacionSupport;
use App\Support\Ventas\FacturaListadoSupport;
use App\Support\Ventas\FacturaListadoFiltros;
use App\Support\Ventas\FacturaListadoColumnas;
use App\Support\Ventas\FacturaListadoPreferenciasUsuario;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Ventas\ComprobanteReferenciaConsultaSupport;
use App\Support\Ventas\FacturaCopiarItemsSupport;
use App\Support\Ventas\NotaCreditoClienteAprobacionSupport;
use App\Support\Ventas\NotaCreditoCompletaUnicaSupport;
use App\Support\Ventas\RepartoObligatorioMostradorSupport;
use App\Support\Ventas\RinBorradoFisicoSupport;
use App\Support\Ventas\PedidoFacturaFleteSupport;
use App\Support\Ventas\ComprobanteAjustePercepcionSupport;
use App\Support\Ventas\NotaDebitoReversionNotaCreditoSupport;
use App\Services\Ventas\AjustePercepcionComprobanteService;
use App\Support\Ventas\VentaFacturasPorArticuloClienteSupport;
use App\Support\Ventas\Ferli\FacturaMostradorOtFerliSupport;
use App\Support\Ventas\Ferli\FacturaMostradorPickingFerliSupport;
use App\Support\Ventas\Ferli\FacturaMostradorStockLoteFerliSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\PedidoListadoSupport;
use App\Support\Ventas\LogisticaBierzoSupport;
use App\Support\Ventas\PedidoFacturaAnitaReplicaAvisoSupport;
use App\Support\Ventas\FacturacionMostradorCobranzaConfigSupport;
use App\Services\Ventas\FacturacionMostradorCobranzaService;
use App\Support\Listado\FiltrosListadoRequest;
use App\Support\Listado\QueryRetornoListado;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use InvalidArgumentException;

class FacturacionController extends Controller
{
	private $facturacionService;
    private $tipotransaccionRepository;
    private $puntoventaRepository;
    private $loteRepository;
    private $clienteQuery;
    private $incotermRepository;
	private $formpagoRepository;
    private $transporteRepository;
    private $monedaRepository;
    private $actividad_arcaRepository;
    private $descuentoventaRepository;
    private $empresaRepository;

    public function __construct(FacturacionService $facturacionservice,
                                LoteRepositoryInterface $loterepository,
                                ClienteQueryInterface $clientequery,
                                TipotransaccionRepository $tipotransaccionRepository,
                                PuntoventaRepository $puntoventaRepository,
                                IncotermRepositoryInterface $incotermrepository,
								FormapagoRepositoryInterface $formpagorepository,
                                TransporteRepositoryInterface $transporterepository,
                                MonedaRepositoryInterface $monedarepository,
                                Actividad_ArcaRepositoryInterface $actividad_arcarepository,
                                DescuentoventaRepositoryInterface $descuentoventarepository,
                                EmpresaRepositoryInterface $empresarepository)
    {
        $this->middleware('auth');

        $this->facturacionService = $facturacionservice;
        $this->tipotransaccionRepository = $tipotransaccionRepository;
        $this->puntoventaRepository = $puntoventaRepository;
        $this->loteRepository = $loterepository;
        $this->clienteQuery = $clientequery;
        $this->incotermRepository = $incotermrepository;
		$this->formapagoRepository = $formpagorepository;
        $this->transporteRepository = $transporterepository;
        $this->monedaRepository = $monedarepository;
        $this->actividad_arcaRepository = $actividad_arcarepository;
        $this->descuentoventaRepository = $descuentoventarepository;
        $this->empresaRepository = $empresarepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-factura');

        if ($request->boolean('limpiar_filtros') || FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            FacturaListadoFiltros::olvidar();
            $filtrosEmpresa = FacturaListadoFiltros::resolverDesdeRequest(
                $request,
                null,
                $this->empresaDefaultListado()
            );

            return redirect()->route(
                'factura',
                FacturaListadoFiltros::paraQueryStringEmpresa($filtrosEmpresa)
            );
        }

        if (QueryRetornoListado::requestTraeContextoIndex($request)) {
            $filtros = $this->filtrosListado($request);
            $filtrosQuery = FacturaListadoFiltros::paraQueryString($filtros);
            $page = (int) $request->query('page', 0);
            if ($page > 1) {
                $filtrosQuery['page'] = $page;
            }
            FacturaListadoFiltros::persistir($filtrosQuery);
        } else {
            $guardados = FacturaListadoFiltros::guardados();
            if ($guardados !== []) {
                return redirect()->route('factura', $guardados);
            }
            $filtros = $this->filtrosListado($request);
            $filtrosQuery = FacturaListadoFiltros::paraQueryString($filtros);
        }

		$ventas = $this->facturacionService->leePaginando($filtros);
        $idsPagina = [];
        foreach ($ventas as $filaVenta) {
            $idsPagina[] = (int) ($filaVenta->id ?? 0);
        }
        $totalesPorReparto = FacturaListadoFiltros::esOrdenReparto($filtros)
            ? $this->facturacionService->totalesIndexPorReparto($filtros)
            : collect();
        $totalesRango = $this->facturacionService->totalesIndexRango($filtros);

        $anitaReplicaPorVenta = EntornoEmpresaSupport::esElBierzo()
            ? PedidoFacturaAnitaReplicaAvisoSupport::estadosPorVentaIds($idsPagina)
            : [];

        $catalogo = FacturaListadoColumnas::catalogoActivo();
        $grillaLayout = FacturaListadoPreferenciasUsuario::grillaEstandar();
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            FacturaListadoColumnas::RECURSO,
            $catalogo
        );
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);

        $datas = [
            'ventas' => $ventas,
            'totalesPorReparto' => $totalesPorReparto,
            'totalesRango' => $totalesRango,
            'busqueda' => $filtros['busqueda'],
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => FacturaListadoFiltros::camposParaVista(),
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'ncCompletaPorFactura' => NotaCreditoCompletaUnicaSupport::codigosCompletasPorFactura($idsPagina),
            'ndPorNotaCredito' => NotaDebitoReversionNotaCreditoSupport::codigosNdPorNotaCredito($idsPagina),
            'idsNcPos' => NotaDebitoReversionNotaCreditoSupport::idsEmisionPos($idsPagina),
            'anitaReplicaPorVenta' => $anitaReplicaPorVenta,
            'grillaLayout' => $grillaLayout,
            'columnasVisibles' => $columnasVisibles,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
        ];

        return view('ventas.factura.index', $datas);
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-factura');
        $layout = FacturaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        FacturaListadoPreferenciasUsuario::persistirGrillaEstandar($layout);

        $qs = FacturaListadoFiltros::paraQueryString(
            FacturaListadoFiltros::resolverDesdeRequest(
                $request,
                null,
                $this->empresaDefaultListado()
            )
        );
        $qs['columnas'] = implode(',', ListadoGrillaConfigSupport::keysVisibles($layout));

        return redirect()->route('factura', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-factura'); 

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->filtrosListado($request, $busqueda);

		$ventas = $this->facturacionService->leeSinPaginar($filtros);
        $totalesPorReparto = FacturaListadoFiltros::esOrdenReparto($filtros)
            ? $this->facturacionService->totalesIndexPorReparto($filtros)
            : collect();
        $totalesRango = $this->facturacionService->totalesIndexRango($filtros);

        switch($formato)
        {
        case 'PDF':
            $view =  \View::make('ventas.factura.listado', [
                        'ventas' => $ventas,
                        'filtros' => $filtros,
                        'totalesPorReparto' => $totalesPorReparto,
                        'totalesRango' => $totalesRango,
                    ])->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_factura';

            $pdf = \App::make('dompdf.wrapper');
            $pdf->setPaper('legal','landscape');
            $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

            return response()->download($path.'/'.$nombre_pdf.'.pdf');
            break;

        case 'EXCEL':
            return (new FacturaExport($this->facturacionService))
                        ->parametros($filtros)
                        ->download('factura.xlsx');
            break;

        case 'CSV':
            return (new FacturaExport($this->facturacionService))
                        ->parametros($filtros, true)
                        ->download('factura.csv', \Maatwebsite\Excel\Excel::CSV);
            break;            
        }   

        return redirect()->route('factura', FacturaListadoFiltros::paraQueryString($filtros));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        $pideNc = request('modo') === 'nc';
        // El botón Nota de crédito del listado entra por crear?modo=nc.
        // El rol Ventas tiene generar-nota-de-credito y no crear-factura.
        if (! ($pideNc && can('generar-nota-de-credito', false))) {
            can('crear-factura');
        }

        $this->armarTablasVista($deposito_query, $cliente_query,
                                $condicionventa_query, $vendedor_query, $transporte_query,
                                $formapago_query, $incoterm_query,
                                $mventa_query, $modulo_query, 
                                $listaprecio_query, 
                                $tipotransaccion_query, $puntoventa_query, $lote_query, $moneda_query,
                                $actividad_arca_query);

        $prefsFacturacion = UsuarioPreferenciaFacturacionSupport::leer();
        $tipotransacciondefault_id = $prefsFacturacion['tipotransaccion_id'];
        $puntoventadefault_id = $prefsFacturacion['puntoventa_id'];
        $puntoventaremitodefault_id = $prefsFacturacion['puntoventaremito_id'];
        $conceptoPrecioNeto = (bool) ($prefsFacturacion['concepto_precio_neto'] ?? false);
        $kilosFinalesBonificacion = (bool) ($prefsFacturacion['kilos_finales_bonificacion'] ?? true);

        $data = new \stdClass();
        $layoutItemsPedido = facturaUsaLayoutItemsPedido();
        $descuentoventa_query = collect();
        $unidadmedida_query = [];
        $impuesto_query = Impuesto::soloNacionales()->orderBy('valor')->orderBy('nombre')->get();

        if ($layoutItemsPedido) {
            $descuentoventa_query = $this->descuentoventaRepository->all();
            $unidadmedida_query = Unidadmedida::all()->toArray();
            array_splice($unidadmedida_query, 1, 1);
        }

        $modoNc = $pideNc && can('generar-nota-de-credito', false);
        if ($modoNc) {
            $tipotransaccion_query = $this->tipotransaccionRepository->all(['C'], ['A']);
            $primeroNc = $tipotransaccion_query->first();
            if ($primeroNc) {
                $tipotransacciondefault_id = $primeroNc->id;
            }
        }
        $permisoModificarPrecioNc = \App\Support\Ventas\NotaCreditoPrecioEditableSupport::puedeModificarPrecio();
        $puedeModificarPrecioNc = $modoNc && $permisoModificarPrecioNc;
        $permisoModificarPrecioFactura = \App\Support\Ventas\FacturaPrecioEditableSupport::puedeModificarPrecio();
        $puedeModificarPrecioFactura = ! $modoNc
            && empty($layoutItemsPedido)
            && $permisoModificarPrecioFactura;

        return view('ventas.factura.crear', compact(
            'permisoModificarPrecioNc',
            'permisoModificarPrecioFactura',
            'puedeModificarPrecioFactura',
            'data',
            'mventa_query', 'modulo_query', 'listaprecio_query',
            'tipotransaccion_query', 'tipotransacciondefault_id', 'puntoventa_query', 'puntoventadefault_id',
            'puntoventaremitodefault_id',
            'deposito_query', 'lote_query', 'cliente_query', 'vendedor_query', 'condicionventa_query',
            'transporte_query', 'formapago_query', 'incoterm_query', 'moneda_query', 'actividad_arca_query',
            'layoutItemsPedido', 'descuentoventa_query', 'unidadmedida_query', 'impuesto_query',
            'modoNc', 'conceptoPrecioNeto', 'kilosFinalesBonificacion', 'puedeModificarPrecioNc'));
    }

    public function preferencias(Request $request): JsonResponse
    {
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('generar-nota-de-credito', false)
            && ! can('editar-pedidos', false)
            && ! can('crear-remitos', false)
            && ! can('editar-remitos', false)
        ) {
            can('crear-factura');
        }

        UsuarioPreferenciaFacturacionSupport::guardar($request->only([
            'tipotransaccion_id',
            'puntoventa_id',
            'puntoventaremito_id',
            'concepto_precio_neto',
            'kilos_finales_bonificacion',
        ]));

        return response()->json(['ok' => true]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(Request $request)
    {
		try
		{
            if ($bloqueo = $this->bloqueoClienteApocOperacion($request)) {
                return $bloqueo;
            }

            // Mostrador (FAC/ND/NC con o sin artículo). La facturación por OT/picking
            // entra por facturarItemOt, que sí manda pedido_combinacion_id.
            // Contado con modal: factura + cobranza vía orquestador.
            $data = app(FacturacionMostradorCobranzaService::class)
                ->emitirConCobranzaSiCorresponde(
                    RepartoObligatorioMostradorSupport::completarOExigir($this->payloadMostrador($request))
                );

			if (is_array($data) && ! empty($data['error']) && empty($data['factura'])) {
				return $this->responderComprobanteMostrador($request, false, $data['error']);
			}

			if (is_array($data) && ! empty($data['factura'])) {
				$mensaje = 'Comprobante '.$data['factura'].' generado con éxito';
				if (! empty($data['aviso_caea'])) {
					$mensaje .= ' '.$data['aviso_caea'];
				}
				if (! empty($data['aviso_cobranza'])) {
					$mensaje .= ' '.$data['aviso_cobranza'];
				}

				return $this->responderComprobanteMostrador(
					$request,
					true,
					null,
					(string) $data['factura'],
					isset($data['venta_id']) ? (int) $data['venta_id'] : null,
					isset($data['aviso_caea']) ? (string) $data['aviso_caea'] : null,
					$this->redirectPostFacturaMostrador($data),
					$mensaje,
					isset($data['aviso_cobranza']) ? (string) $data['aviso_cobranza'] : null,
				);
			}

			return $this->responderComprobanteMostrador($request, false, 'No se pudo generar el comprobante');
		} catch (InvalidArgumentException $e)
		{
			return $this->responderComprobanteMostrador($request, false, $e->getMessage());
		} catch (\Exception $e)
		{
			return $this->responderComprobanteMostrador($request, false, $e->getMessage());
		}
    }

    public function apiCobranzaContadoConfig(Request $request): JsonResponse
    {
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('generar-nota-de-credito', false)
        ) {
            can('crear-factura');
        }

        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId <= 0) {
            $pvId = (int) $request->input('puntoventa_id', 0);
            if ($pvId > 0) {
                $empresaId = (int) ($this->puntoventaRepository->find($pvId)->empresa_id ?? 0);
            }
        }

        $condicionventaId = (int) $request->input('condicionventa_id', 0);
        $payload = FacturacionMostradorCobranzaConfigSupport::payloadFrontend($empresaId);
        $payload['abre_modal'] = FacturacionMostradorCobranzaConfigSupport::debeAbrirModalCobranza(
            $empresaId,
            $condicionventaId
        );
        $payload['empresa_id'] = $empresaId;

        return response()->json($payload);
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id)
    {
        $soloConsulta = request()->query('vista') === 'consulta'
            || request()->query('origen') === 'modal_consulta';
        if ($soloConsulta) {
            if (! can('editar-factura', false) && ! can('listar-factura', false) && ! can('actualizar-factura', false)) {
                can('listar-factura');
            }
        } else {
            can('editar-factura');
        }

        return $this->facturacionService->editaUnaFactura($id);
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(Request $request, $id)
    {
        can('actualizar-factura');

        return redirect('venta/factura')->with('mensaje', 'Factura actualizada con éxito');       
    }

    /**
     * Actualiza las cuentas del asiento vinculado a la factura (período contable abierto).
     */
    public function actualizarAsiento(Request $request, $id)
    {
        can('editar-factura');

        $resultado = $this->facturacionService->actualizarAsientoCuentasFactura((int) $id, $request->all());
        if (! empty($resultado['requiere_confirmacion_imputacion'])) {
            return redirect()
                ->route('editar_factura', ['id' => (int) $id])
                ->with('errores', ['El asiento de la factura cambió de cuentas o renglones. Confirme el antes y el después antes de grabar.']);
        }
        if (! empty($resultado['errores'])) {
            return redirect()
                ->route('editar_factura', ['id' => (int) $id])
                ->with('errores', [$resultado['errores']]);
        }

        return redirect()
            ->route('editar_factura', ['id' => (int) $id])
            ->with('mensaje', $resultado['mensaje'] ?? 'Asiento actualizado');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        if (! can('editar-factura', false) && ! can('generar-nota-de-credito', false)) {
            abort(403, 'Sin permiso para borrar el remito interno');
        }

        try {
            RinBorradoFisicoSupport::borrar((int) $id);
        } catch (\RuntimeException $e) {
            return response()->json(['errores' => $e->getMessage()], 422);
        }

        return response()->json(['mensaje' => 'ok']);
    }

    public function facturarItemOt(Request $request)
    {
        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            return app(FacturacionServiceFerli::class)->generaFacturaPorItemOt($request->all());
        }

        return $this->facturacionService->generaFacturaPorItemOt($request->all());
    }

    /*
	 * Arma tablas de select para enviar a vista
	 */
	private function armarTablasVista(&$deposito_query, &$cliente_query,
                &$condicionventa_query, &$vendedor_query, &$transporte_query,
                &$formapago_query, &$incoterm_query,
                &$mventa_query, &$modulo_query, &$listaprecio_query, 
                &$tipotransaccion_query, &$puntoventa_query, &$lote_query, &$moneda_query,
                &$actividad_arca_query)
    {
        $mventa_query = Mventa::all();
        $tipotransaccion_query = $this->tipotransaccionRepository->all(['V', 'C'], ['A']);
        if (method_exists($tipotransaccion_query, 'load')) {
            try {
                $tipotransaccion_query->load('conceptoVenta:id,codigo,nombre,descripcion,impuesto_id');
            } catch (\Throwable $e) {
                // Columna/tabla concepto_venta aún no migrada.
            }
        }
        $puntoventa_query = $this->puntoventaRepository->all();
        $deposito_query = Depmae::query()->paraUsuarioAutorizado()->orderBy('nombre')->get();
        $cliente_query = $this->clienteQuery->allQueryPorContexto(['id','nombre','codigo'], \App\Support\Ventas\ClientePoliticaComercialSupport::OP_FACTURA);
        $vendedor_query = Vendedor::all();
		$vendedor_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
		$vendedor_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        $condicionventa_query = Condicionventa::all();
		$vendedor_query = Vendedor::orderBy('nombre','ASC')->get();
		$transporte_query = $this->transporteRepository->all();
        $formapago_query = $this->formapagoRepository->all();
		$incoterm_query = $this->incotermRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $actividad_arca_query = $this->actividad_arcaRepository->all();
    
        $modulo_query = Modulo::all();
        $listaprecio_query = Listaprecio::all();
        $lote_query = $this->loteRepository->all();
    }

    public function calculaFacturaPorPedido(Request $request)
    {
        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            return response()->json(['error' => 'La facturación Ferli es por OT y combinación.'], 422);
        }

        return $this->facturacionService->calculaFacturaPorPedido($request->all());
    }

    /**
     * Preview del artículo de flete (SKU configurable) × kilos × precio de lista.
     */
    public function previewFletePedido(Request $request): JsonResponse
    {
        if (! PedidoFacturaFleteSupport::habilitado()) {
            return response()->json(['error' => 'El flete en facturación de pedidos no está habilitado.'], 422);
        }

        $clienteId = (int) $request->input('cliente_id', 0);
        $kilos = PedidoFacturaFleteSupport::kilosDesdeRequest($request->all());
        $fecha = trim((string) $request->input('fechafactura', ''));
        $preview = PedidoFacturaFleteSupport::preview(
            $clienteId,
            $kilos,
            $fecha !== '' ? $fecha : null
        );
        if (! ($preview['ok'] ?? false)) {
            return response()->json(['error' => $preview['error'] ?? 'No se pudo armar el flete.'], 422);
        }

        return response()->json($preview);
    }

    public function facturarPorPedido(Request $request)
    {
        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            return response()->json(['error' => 'La facturación Ferli es por OT y combinación.'], 422);
        }

        if (! PedidoListadoSupport::usuarioPuedeEmitirFacturaPedido()) {
            return ['error' => 'No tiene permiso para facturar pedidos.'];
        }

        return $this->facturacionService->generaFacturaPorPedido($request->all());
    }

    public function calculaFacturaPorOrdenventa(Request $request)
    {
        return $this->facturacionService->calculaFacturaPorOrdenventa($request->all());
    }    

    public function facturarPorOrdenventa(Request $request)
    {
        return $this->facturacionService->generaFacturaPorOrdenventa($request->all());
    }

    public function calculaFacturaPorRemito(Request $request)
    {
        return $this->facturacionService->calculaFacturaPorRemito($request->all());
    }

    public function facturarPorRemito(Request $request)
    {
        return $this->facturacionService->generaFacturaPorRemito($request->all());
    }

    // Lista una factura de ventas (sesión con envío a impresora)
    public function listaUnaFactura($id)
    {
        return $this->irASesionImpresionFactura($id, 'impresora');
    }

    public function listaUnaFacturaPdf($id)
    {
        return $this->irASesionImpresionFactura($id, 'pdf');
    }

    public function listaUnaFacturaCopias($id)
    {
        return $this->irASesionImpresionFactura($id, 'copias');
    }

    private function irASesionImpresionFactura($id, string $destino)
    {
        $venta = Venta::query()->with([
            'gastronomiaEmision',
            'estacionamientoEmision',
            'facturacionLocalEmision',
            'facturacionLocalEmisionComoNc',
        ])->find($id);
        if ($venta && (
            $venta->gastronomiaEmision
            || $venta->estacionamientoEmision
            || $venta->facturacionLocalEmision
            || $venta->facturacionLocalEmisionComoNc
        )) {
            return $this->facturacionService->listaUnaFactura($id);
        }

        $params = ['id' => $id];
        if ($destino === 'impresora') {
            $params['auto'] = 1;
            $params['enviar_impresora'] = 1;
        } elseif ($destino === 'pdf') {
            // auto=1 + pdf=1 → la sesión dispara autoDescargarPdf (sin mandar a impresora).
            $params['pdf'] = 1;
            $params['auto'] = 1;
            $params['enviar_impresora'] = 0;
        } else {
            $params['elegir'] = 1;
            $params['enviar_impresora'] = 1;
        }
        if (request()->boolean('con_envios')) {
            $params['con_envios'] = 1;
        }
        $soloFormulario = strtoupper(trim((string) request()->query('solo_formulario', '')));
        if (in_array($soloFormulario, ComprobanteImpresionFormulario::todos(), true)) {
            $params['solo_formulario'] = $soloFormulario;
        }
        $retorno = ComprobanteImpresionSesionUrlSupport::pathConCarpeta(
            (string) request()->query('retorno', '')
        );
        if ($retorno !== '') {
            $params['retorno'] = $retorno;
        }

        // redirect()->route() usa el root de la petición (con APP_CARPETA si corresponde).
        // No armar path a mano + redirect($path): UrlGenerator::to() antepone otra vez el root
        // → /anitaERP/public/anitaERP/public/... → 404 al click del PDF/impresora.
        return redirect()->route('sesion_impresion_factura', $params);
    }

    public function generaNotaDeCredito($id)
    {
        can('generar-nota-de-credito');

        $ventaId = (int) $id;
        $origen = Venta::query()->with(['tipotransacciones', 'clientes'])->find($ventaId);
        if (RinBorradoFisicoSupport::es($origen)) {
            return redirect()->route('factura')->with('errores', [
                'Un remito interno no lleva nota de crédito. Hay que borrarlo para volver a facturar la orden.',
            ]);
        }

        if ($origen) {
            $rechazoCliente = NotaCreditoClienteAprobacionSupport::errorSiNoAutoriza($origen->clientes);
            if ($rechazoCliente !== null) {
                return redirect()->route('factura')->with('errores', [$rechazoCliente['error']]);
            }
        }

        $ncCompleta = NotaCreditoCompletaUnicaSupport::completaExistente($ventaId);
        if ($ncCompleta !== null) {
            $factura = Venta::query()->find($ventaId, ['codigo']);

            return redirect()->back()->with('errores', [
                NotaCreditoCompletaUnicaSupport::mensaje(
                    (string) ($factura->codigo ?? ''),
                    $ncCompleta['codigo']
                ),
            ]);
        }

        $articuloId = (int) request()->query('articulo_id', 0);

        return $this->facturacionService->editaUnaFactura($id, true, $articuloId);
    }

    public function generaNotaDeDebito($id)
    {
        can('generar-nota-de-credito');

        $venta = Venta::query()
            ->with(['tipotransacciones', 'gastronomiaEmision', 'estacionamientoEmision'])
            ->find((int) $id);
        $error = NotaDebitoReversionNotaCreditoSupport::errorAlAbrir($venta);
        if ($error !== null) {
            return redirect()->route('factura')->with('errores', [$error]);
        }

        return $this->facturacionService->editaUnaFactura((int) $id, null, 0, true);
    }

    /**
     * Pantalla dedicada: NC/ND fiscal de solo percepción sobre una factura.
     * No modifica el formulario normal de alta/NC/ND.
     */
    public function ajustePercepcion($id)
    {
        can('generar-nota-de-credito');

        try {
            $datos = app(AjustePercepcionComprobanteService::class)->datosParaPantalla((int) $id);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('factura')->with('errores', [$e->getMessage()]);
        }

        return view('ventas.factura.ajuste_percepcion', [
            'datos' => $datos,
            'ventaId' => (int) $id,
        ]);
    }

    public function emitirAjustePercepcion(Request $request, $id)
    {
        can('generar-nota-de-credito');

        $filas = $request->input('filas', []);
        if (! is_array($filas)) {
            $filas = [];
        }

        try {
            $resultado = app(AjustePercepcionComprobanteService::class)->emitir((int) $id, [
                'accion' => (string) $request->input('accion', ''),
                'tipotransaccion_id' => (int) $request->input('tipotransaccion_id', 0),
                'fechafactura' => (string) $request->input('fechafactura', date('Y-m-d')),
                'leyenda' => (string) $request->input('leyenda', ''),
                'filas' => $filas,
            ]);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->route('ajuste_percepcion_factura', ['id' => (int) $id])
                ->withInput()
                ->with('errores', [$e->getMessage()]);
        } catch (\Throwable $e) {
            return redirect()
                ->route('ajuste_percepcion_factura', ['id' => (int) $id])
                ->withInput()
                ->with('errores', [$e->getMessage()]);
        }

        $verbo = ($resultado['accion'] ?? '') === ComprobanteAjustePercepcionSupport::ACCION_COBRAR
            ? 'cobro'
            : 'devolución';
        $mensaje = 'Ajuste de percepción ('.$verbo.') emitido: '.$resultado['codigo']
            .' por $'.number_format((float) $resultado['total'], 2, ',', '.');

        $impresionUrl = trim((string) ($resultado['impresion_url'] ?? ''));
        if ($impresionUrl !== '') {
            // Misma regla que mostrador: Configura salida / programa con «Disparar al grabar».
            if (! str_contains($impresionUrl, 'retorno=')) {
                $impresionUrl = ComprobanteImpresionSesionUrlSupport::anexarRetorno(
                    $impresionUrl,
                    FacturaListadoSupport::pathRetornoIndex()
                );
            }

            return redirect($impresionUrl)->with('mensaje', $mensaje);
        }

        return redirect()
            ->route('factura')
            ->with('mensaje', $mensaje);
    }

    /**
     * Payload de la facturación de mostrador. La marca SIRCIP la pone el servidor (circuito habilitado),
     * no el formulario.
     *
     * @return array<string, mixed>
     */
    private function payloadMostrador(Request $request): array
    {
        return array_merge($request->all(), ['sircip_circuito' => true]);
    }

    public function calculaFacturaGeneral(Request $request)
    {
        $resultado = $this->facturacionService->calculaFacturaGeneral($this->payloadMostrador($request));
        if (
            is_array($resultado)
            && isset($resultado['conceptostotales'])
            && is_array($resultado['conceptostotales'])
            && EntornoEmpresaSupport::esElBierzo()
        ) {
            // En pantalla el gravado es mercadería + logística, la base del IVA.
            // Lo grabado sigue siendo solo mercadería: Anita suma la logística aparte.
            $resultado['conceptostotales'] = LogisticaBierzoSupport::prepararConceptosTotalesParaImpresion(
                $resultado['conceptostotales']
            );
        }

        if (is_array($resultado) && isset($resultado['conceptostotales']) && is_array($resultado['conceptostotales'])) {
            $previewAsiento = $this->facturacionService->previewAsientoMostrador($resultado, $request->all());
            if ($previewAsiento !== null) {
                $resultado['asiento_manual'] = $previewAsiento;
            }
        }

        return $resultado;
    }

    public function consultaOtPedido(Request $request): JsonResponse
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('actualizar-factura', false)
        ) {
            abort(403, 'Sin permiso para facturar');
        }

        $clienteId = (int) $request->query('cliente_id');
        if ($clienteId <= 0) {
            return response()->json(['error' => 'Elegí el cliente de la factura.'], 422);
        }

        $pedidoCombinacionId = (int) $request->query('pedido_combinacion_id');
        $ordentrabajoId = (int) $request->query('ordentrabajo_id');
        if ($pedidoCombinacionId > 0 && $ordentrabajoId > 0) {
            $resuelto = FacturaMostradorOtFerliSupport::resolver(
                $pedidoCombinacionId,
                $ordentrabajoId,
                $clienteId,
                (string) $request->query('fecha', date('Y-m-d'))
            );
            if (isset($resuelto['error'])) {
                return response()->json($resuelto, 422);
            }

            return response()->json($resuelto);
        }

        return response()->json([
            'filas' => FacturaMostradorOtFerliSupport::listarPendientes(
                $clienteId,
                (string) $request->query('q', '')
            ),
        ]);
    }

    public function consultaPickingPedido(Request $request): JsonResponse
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('actualizar-factura', false)
        ) {
            abort(403, 'Sin permiso para facturar');
        }

        $clienteId = (int) $request->query('cliente_id');
        if ($clienteId <= 0) {
            return response()->json(['error' => 'Elegí el cliente de la factura.'], 422);
        }

        $pedidoCombinacionId = (int) $request->query('pedido_combinacion_id');
        if ($pedidoCombinacionId > 0) {
            $resuelto = FacturaMostradorPickingFerliSupport::resolver(
                $pedidoCombinacionId,
                $clienteId,
                (string) $request->query('fecha', date('Y-m-d'))
            );
            if (isset($resuelto['error'])) {
                return response()->json($resuelto, 422);
            }

            return response()->json($resuelto);
        }

        return response()->json([
            'filas' => FacturaMostradorPickingFerliSupport::listarPendientes(
                $clienteId,
                (string) $request->query('q', '')
            ),
        ]);
    }

    public function consultaLotesStockMostrador(Request $request): JsonResponse
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('actualizar-factura', false)
        ) {
            abort(403, 'Sin permiso para facturar');
        }

        $articuloId = (int) $request->input('articulo_id', 0);
        $combinacionId = (int) $request->input('combinacion_id', 0);
        $moduloId = (int) $request->input('modulo_id', 0);
        $texto = trim((string) $request->input('texto', $request->input('consulta', '')));
        $soloModuloLinea = $request->boolean('solo_modulo_linea');

        $result = FacturaMostradorStockLoteFerliSupport::consultaLotes(
            $articuloId,
            $combinacionId,
            $soloModuloLinea && $moduloId > 0 ? $moduloId : null,
            $texto !== '' ? $texto : null,
            (int) $request->input('deposito_id', 0) ?: null,
        );
        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function curvaLoteStockMostrador(Request $request): JsonResponse
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('actualizar-factura', false)
        ) {
            abort(403, 'Sin permiso para facturar');
        }

        $result = FacturaMostradorStockLoteFerliSupport::curvaDeLote(
            (int) $request->input('articulo_id', 0),
            (int) $request->input('combinacion_id', 0),
            (int) $request->input('modulo_id', 0),
            trim((string) $request->input('lote', '')),
            (int) $request->input('deposito_id', 0),
            (int) $request->input('ordentrabajo_id', 0),
            (string) $request->input('fecha', date('Y-m-d')),
        );
        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    // Graba el comprobante
    public function grabaComprobante(Request $request)
    {
        if ($bloqueo = $this->bloqueoClienteApocOperacion($request)) {
            return $bloqueo;
        }

        try {
            $payload = RepartoObligatorioMostradorSupport::completarOExigir($this->payloadMostrador($request));
        } catch (InvalidArgumentException $e) {
            return $this->responderComprobanteMostrador($request, false, $e->getMessage());
        }

        try {
            $comprobante = $this->facturacionService->generaComprobanteGeneral($payload);
        } catch (\Throwable $e) {
            Log::error('ventas.factura.grabacomprobante.excepcion', [
                'error' => $e->getMessage(),
                'venta_id' => $request->input('venta_id'),
                'tipotransaccion_id' => $request->input('tipotransaccion_id'),
                'puntoventa_id' => $request->input('puntoventa_id'),
            ]);

            return $this->responderComprobanteMostrador(
                $request,
                false,
                $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo generar el comprobante.',
            );
        }

        if (! empty($comprobante['error'])) {
            $detalle = trim((string) ($comprobante['error'] ?? ''));
            $mensaje = trim((string) ($comprobante['mensaje'] ?? ''));
            if ($mensaje !== '' && ! str_contains($detalle, $mensaje)) {
                $detalle = trim($detalle.': '.$mensaje);
            }
            Log::warning('ventas.factura.grabacomprobante.error', [
                'error' => $comprobante['error'] ?? null,
                'mensaje' => $comprobante['mensaje'] ?? null,
                'venta_id' => $request->input('venta_id'),
                'tipotransaccion_id' => $request->input('tipotransaccion_id'),
                'puntoventa_id' => $request->input('puntoventa_id'),
            ]);

            return $this->responderComprobanteMostrador(
                $request,
                false,
                $detalle !== '' ? $detalle : 'No se pudo generar el comprobante.',
            );
        }

        $mensaje = 'Comprobante '.$comprobante['factura'].' generado con éxito';
        if (! empty($comprobante['aviso_caea'])) {
            $mensaje .= ' '.$comprobante['aviso_caea'];
        }

        return $this->responderComprobanteMostrador(
            $request,
            true,
            null,
            (string) ($comprobante['factura'] ?? ''),
            isset($comprobante['venta_id']) ? (int) $comprobante['venta_id'] : null,
            isset($comprobante['aviso_caea']) ? (string) $comprobante['aviso_caea'] : null,
            $this->redirectPostFacturaMostrador($comprobante),
            $mensaje,
        );
    }

    /**
     * Red de seguridad server-side: bloquea facturación admin si el cliente está en APOC.
     * Clientes regularizados (estado R) no se bloquean (mismo criterio que el padrón).
     * No afecta gastronomía ni estacionamiento (no pasan por este controller).
     */
    private function bloqueoClienteApocOperacion(Request $request)
    {
        $clienteId = (int) $request->input('cliente_id');
        if ($clienteId <= 0) {
            return null;
        }

        $cliente = $this->clienteQuery->traeClienteporId($clienteId);
        if (! $cliente) {
            return null;
        }

        $bloqueo = ArcaApocClienteOperacionValidacionSupport::bloqueoOperacion($cliente);
        if ($bloqueo === null) {
            return null;
        }

        return $this->responderComprobanteMostrador($request, false, (string) $bloqueo['error']);
    }

    /**
     * Sesión de impresión si el programa dispara; si no, listado de facturas.
     */
    private function redirectPostFacturaMostrador(array $comprobante): string
    {
        $url = trim((string) ($comprobante['impresion_url'] ?? ''));
        if ($url !== '') {
            // impresion_url ya puede traer retorno (pedido / factura / origen).
            if (str_contains($url, 'retorno=')) {
                return $url;
            }

            return ComprobanteImpresionSesionUrlSupport::anexarRetorno(
                $url,
                FacturaListadoSupport::pathRetornoIndex()
            );
        }

        return url('ventas/factura');
    }

    private function requestQuiereJsonOverlay(Request $request): bool
    {
        return $request->ajax()
            || $request->wantsJson()
            || $request->boolean('ajax_overlay');
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function responderComprobanteMostrador(
        Request $request,
        bool $ok,
        ?string $error = null,
        ?string $factura = null,
        ?int $ventaId = null,
        ?string $avisoCaea = null,
        ?string $redirect = null,
        ?string $mensajeFlash = null,
        ?string $avisoCobranza = null,
    ) {
        if ($this->requestQuiereJsonOverlay($request)) {
            if ($ok) {
                return response()->json([[
                    'factura' => $factura,
                    'venta_id' => $ventaId,
                    'aviso_caea' => $avisoCaea,
                    'aviso_cobranza' => $avisoCobranza,
                    'redirect' => $redirect,
                    'impresion_url' => (is_string($redirect) && str_contains($redirect, 'impresion-sesion'))
                        ? $redirect
                        : null,
                ]]);
            }

            return response()->json([[
                'error' => $error !== null && $error !== '' ? $error : 'No se pudo generar el comprobante.',
            ]], 422);
        }

        if ($ok) {
            $mensaje = $mensajeFlash
                ?: ('Comprobante '.$factura.' generado con éxito');

            if ($redirect) {
                return redirect($redirect)->with('mensaje', $mensaje);
            }

            return redirect()->back()->with('mensaje', $mensaje);
        }

        return back()->withInput()->with('errores', [
            $error !== null && $error !== '' ? $error : 'No se pudo generar el comprobante.',
        ]);
    }

    /**
     * Modal de comprobantes a referenciar en NC (CbteAsoc / FCE).
     * Une venta ERP + venta Anita del cliente.
     */
    public function consultaComprobanteReferencia(Request $request): JsonResponse
    {
        $this->assertPuedeConsultarReferenciaFactura();

        $clienteId = (int) $request->input('cliente_id', 0);
        if ($clienteId <= 0) {
            return response()->json([
                'data' => '<tr><td colspan="5" class="text-muted">Seleccione un cliente primero.</td></tr>',
            ]);
        }

        $empresaId = (int) $request->input('empresa_id', 0);
        $consulta = trim((string) $request->input('consulta', ''));
        $soloFce = (int) $request->input('solo_fce', 0) === 1;

        $filas = app(ComprobanteReferenciaConsultaSupport::class)->listar(
            $clienteId,
            $empresaId,
            $consulta,
            $soloFce
        );

        $puedeAbm = can('listar-factura', false) || can('editar-factura', false) || can('facturar', false);
        if ($filas === []) {
            return response()->json(['data' => '<tr><td colspan="5">Sin resultados</td></tr>']);
        }

        $html = '';
        foreach ($filas as $row) {
            $codigo = (string) ($row['codigo'] ?? '');
            $total = number_format((float) ($row['total'] ?? 0), 2, ',', '.');
            $html .= '<tr data-origen="'.e((string) ($row['origen'] ?? '')).'">';
            $html .= '<td class="venta_codigo">'.e($codigo).'</td>';
            $html .= '<td class="fecha_venta">'.e((string) ($row['fecha'] ?? '')).'</td>';
            $html .= '<td class="text-right">'.e($total).'</td>';
            $html .= '<td>'.e((string) ($row['origen'] ?? '')).'</td>';
            $html .= '<td class="text-nowrap"><a class="btn btn-warning btn-sm eligeconsultafacturareferencia">Elegir</a>';
            $ventaId = (int) ($row['venta_id'] ?? 0);
            if ($puedeAbm && $ventaId > 0) {
                $url = route('editar_factura', [
                    'id' => $ventaId,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ]);
                $html .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
            }
            $html .= '</td></tr>';
        }

        return response()->json(['data' => $html]);
    }

    public function resolverComprobanteReferencia(Request $request): JsonResponse
    {
        $this->assertPuedeConsultarReferenciaFactura();

        $clienteId = (int) $request->input('cliente_id', 0);
        $empresaId = (int) $request->input('empresa_id', 0);
        $valor = trim((string) $request->input('valor', $request->input('codigo', '')));
        if ($clienteId <= 0) {
            return response()->json(['ok' => false, 'mensaje' => 'Seleccione un cliente']);
        }
        if ($valor === '') {
            return response()->json(['ok' => false, 'mensaje' => 'Ingrese el comprobante']);
        }

        $item = app(ComprobanteReferenciaConsultaSupport::class)->resolver($clienteId, $empresaId, $valor);
        if ($item === null) {
            return response()->json(['ok' => false, 'mensaje' => 'Comprobante no encontrado para el cliente']);
        }

        return response()->json([
            'ok' => true,
            'item' => [
                'id' => (int) ($item['venta_id'] ?? 0),
                'codigo' => (string) ($item['codigo'] ?? ''),
                'fecha' => (string) ($item['fecha'] ?? ''),
                'total' => (float) ($item['total'] ?? 0),
                'origen' => (string) ($item['origen'] ?? ''),
            ],
        ]);
    }

    /**
     * «Copiar artículos de otro comprobante»: lista comprobantes de venta (de cualquier cliente).
     */
    public function copiarItemsListar(Request $request): JsonResponse
    {
        $this->assertPuedeConsultarReferenciaFactura();

        $clienteId = $request->boolean('solo_cliente') ? (int) $request->input('cliente_id', 0) : 0;
        $filas = app(FacturaCopiarItemsSupport::class)->listar(
            (string) $request->input('consulta', ''),
            $clienteId,
            (int) $request->input('empresa_id', 0)
        );

        return response()->json(['ok' => true, 'filas' => $filas]);
    }

    /**
     * Renglones de un comprobante para la vista previa de «Copiar artículos».
     */
    public function copiarItemsRenglones(Request $request, $id): JsonResponse
    {
        $this->assertPuedeConsultarReferenciaFactura();

        $datos = app(FacturaCopiarItemsSupport::class)->renglones(
            (int) $id,
            (int) $request->input('empresa_id', 0)
        );
        if ($datos === null) {
            return response()->json(['ok' => false, 'mensaje' => 'No se encontró el comprobante.']);
        }

        return response()->json(['ok' => true] + $datos);
    }

    /**
     * NC de mostrador sobre una factura que solo está en Anita: la trae al ERP y devuelve la URL de la
     * NC total (la misma que el botón «Generar nota de crédito» del index).
     */
    public function importarFacturaAnitaParaNc(Request $request): JsonResponse
    {
        if (! can('generar-nota-de-credito', false)) {
            return response()->json(['ok' => false, 'mensaje' => 'Sin permiso para generar notas de crédito.'], 403);
        }

        $clienteId = (int) $request->input('cliente_id', 0);
        $empresaId = (int) $request->input('empresa_id', 0);
        $codigo = trim((string) $request->input('codigo', ''));
        if ($clienteId <= 0 || $codigo === '') {
            return response()->json(['ok' => false, 'mensaje' => 'Indique el cliente y el comprobante.']);
        }

        try {
            $resultado = app(FacturaAnitaImportarParaNcService::class)->importar($clienteId, $empresaId, $codigo);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('facturacion.nc.importar_factura_anita_error', [
                'codigo' => $codigo,
                'cliente_id' => $clienteId,
                'mensaje' => $e->getMessage(),
                'origen' => basename($e->getFile()).':'.$e->getLine(),
            ]);

            return response()->json(['ok' => false, 'mensaje' => 'No se pudo traer la factura de Anita. Avise a sistemas.']);
        }

        return response()->json([
            'ok' => true,
            'creada' => $resultado['creada'],
            'codigo' => $resultado['codigo'],
            'venta_id' => $resultado['venta_id'],
            'url' => route('generar_notadecredito', ['id' => $resultado['venta_id']]),
        ]);
    }

    /**
     * Facturas ERP del cliente que contienen un artículo (NC parcial / devolución).
     */
    public function consultaFacturasPorArticulo(Request $request): JsonResponse
    {
        $this->assertPuedeConsultarFacturasPorArticuloNc();

        $clienteId = (int) $request->input('cliente_id', 0);
        if ($clienteId <= 0) {
            return response()->json([
                'data' => '<tr><td colspan="6" class="text-muted">Seleccione un cliente primero.</td></tr>',
            ]);
        }

        $articuloId = (int) $request->input('articulo_id', 0);
        $empresaId = (int) $request->input('empresa_id', 0);
        $consulta = trim((string) $request->input('consulta', ''));

        $filas = app(VentaFacturasPorArticuloClienteSupport::class)->listar(
            $clienteId,
            $articuloId,
            $empresaId,
            $consulta
        );

        $puedeAbm = can('listar-factura', false) || can('editar-factura', false) || can('facturar', false);
        $marcaNcCliente = \App\Models\Ventas\Cliente::query()->whereKey($clienteId)->value('emitenotadecredito');
        $puedeNc = can('generar-nota-de-credito', false)
            && NotaCreditoClienteAprobacionSupport::habilitadaParaCliente($marcaNcCliente);
        if ($filas === []) {
            $msg = $articuloId > 0
                ? 'No hay facturas de este cliente con ese artículo.'
                : 'Sin facturas del cliente.';

            return response()->json(['data' => '<tr><td colspan="6">'.e($msg).'</td></tr>']);
        }

        $html = '';
        if (can('generar-nota-de-credito', false) && ! $puedeNc) {
            $html .= '<tr><td colspan="6" class="text-muted">'.e(NotaCreditoClienteAprobacionSupport::mensaje()).'</td></tr>';
        }
        foreach ($filas as $row) {
            $codigo = (string) ($row['codigo'] ?? '');
            $total = number_format((float) ($row['total'] ?? 0), 2, ',', '.');
            $cant = number_format((float) ($row['cantidad'] ?? 0), 2, ',', '.');
            $pend = number_format((float) ($row['cantidad_pendiente'] ?? 0), 2, ',', '.');
            $ventaId = (int) ($row['venta_id'] ?? 0);
            $html .= '<tr data-venta-id="'.$ventaId.'">';
            $html .= '<td class="venta_codigo">'.e($codigo).'</td>';
            $html .= '<td class="fecha_venta">'.e((string) ($row['fecha'] ?? '')).'</td>';
            $html .= '<td class="text-right">'.($articuloId > 0 ? e($cant) : '—').'</td>';
            $html .= '<td class="text-right">'.($articuloId > 0 ? e($pend) : '—').'</td>';
            $html .= '<td class="text-right">'.e($total).'</td>';
            $html .= '<td class="text-nowrap">';
            if ($puedeNc && $ventaId > 0) {
                $html .= '<a class="btn btn-warning btn-sm eligeconsultafacturaarticulo" href="#">Elegir</a>';
            }
            if ($puedeAbm && $ventaId > 0) {
                $url = route('editar_factura', [
                    'id' => $ventaId,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ]);
                $html .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
            }
            $html .= '</td></tr>';
        }

        return response()->json(['data' => $html]);
    }

    private function assertPuedeConsultarFacturasPorArticuloNc(): void
    {
        if (
            ! can('generar-nota-de-credito', false)
            && ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('listar-factura', false)
            && ! can('facturar', false)
        ) {
            abort(403, 'Sin permiso para consultar facturas por artículo');
        }
    }

    private function assertPuedeConsultarReferenciaFactura(): void
    {
        if (
            ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('actualizar-factura', false)
            && ! can('listar-factura', false)
            && ! can('facturar', false)
        ) {
            abort(403, 'Sin permiso para consultar comprobantes de venta');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function filtrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        return FacturaListadoFiltros::resolverDesdeRequest(
            $request,
            $busquedaRuta,
            $this->empresaDefaultListado()
        );
    }

    /**
     * Empresa 1 si el usuario la tiene asignada; si no, la primera asignada.
     */
    private function empresaDefaultListado(): ?int
    {
        $empresas = $this->empresaRepository->allFiltrado();
        $preferida = FacturaListadoFiltros::EMPRESA_ID_DEFAULT;
        if ($empresas->contains(static fn ($emp) => (int) $emp->id === $preferida)) {
            return $preferida;
        }
        $primera = $empresas->first();

        return $primera ? (int) $primera->id : null;
    }

}

