<?php

namespace App\Http\Controllers\Ventas;

use Illuminate\Http\Request;
use App\Support\Listado\RecuerdaFiltrosListado;
use App\Http\Controllers\Controller;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Cliente_Entrega;
use App\Models\Ventas\Cliente_Archivo;
use App\Models\Ventas\Cliente_Cm05;
use App\Models\Ventas\Cliente_Exclusion_Percepcion;
use App\Models\Ventas\Zonavta;
use App\Models\Ventas\Subzonavta;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Transporte;
use App\Models\Ventas\Abasto;
use App\Models\Ventas\Coeficiente;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Distribuidor;
use App\Models\Ventas\Descuentoventa;
use App\Models\Stock\Listaprecio;
use App\Models\Contable\Cuentacontable;
use App\Models\Configuracion\Pais;
use App\Models\Configuracion\Localidad;
use App\Models\Configuracion\Provincia;
use App\Models\Configuracion\Condicioniva;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\ValidacionCliente;
use App\Http\Requests\ValidacionClienteProvisorio;
use App\Repositories\Ventas\ClienteRepositoryInterface;
use App\Repositories\Ventas\Cliente_EntregaRepositoryInterface;
use App\Repositories\Ventas\Cliente_SeguimientoRepositoryInterface;
use App\Repositories\Ventas\Cliente_Cm05RepositoryInterface;
use App\Repositories\Ventas\Cliente_Exclusion_PercepcionRepositoryInterface;
use App\Repositories\Ventas\Cliente_AvisoRepositoryInterface;
use App\Repositories\Ventas\Cliente_Articulo_SuspendidoRepositoryInterface;
use App\Repositories\Ventas\Cliente_ArchivoRepositoryInterface;
use App\Repositories\Ventas\Cliente_CuentacorrienteRepositoryInterface;
use App\Repositories\Ventas\TiposuspensionclienteRepositoryInterface;
use App\Repositories\Ventas\TipoempresaClienteRepositoryInterface;
use App\Repositories\Ventas\DescuentoventaRepositoryInterface;
use App\Repositories\Configuracion\TipodocumentoRepositoryInterface;
use App\Repositories\Configuracion\CondicionIIBBRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Ordenventa\OrdenventaRepositoryInterface;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Queries\Ventas\Cliente_EntregaQueryInterface;
use App\Services\Configuracion\IIBBService;
use App\Services\Ventas\FacturacionService;
use App\Services\Caja\CobranzaService;
use App\Services\Crm\SuitecrmAccountService;
use App\Support\SuitecrmPermiso;
use App\Mail\Ventas\ClienteProvisorio;
use App\Mail\Ventas\ClienteDefinitivo;
use App\Exports\Ventas\ClienteExport;
use App\Exports\Ventas\ClienteListadoExport;
use App\Exports\Ventas\ClienteCuentacorrienteListadoExport;
use App\Support\Ventas\ClienteListadoColumnas;
use App\Support\Ventas\ClienteListadoFiltros;
use App\Support\Ventas\ClienteListadoPreferenciasUsuario;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Configuracion\EmpresaFiltroExternoSupport;
use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use App\Support\Ventas\ClienteCuentacorrientePreferenciasUsuario;
use App\Support\Ventas\ClienteCuentacorrienteChequesCarteraSupport;
use App\Support\Ventas\ArcaPadronImpuestosClienteValidacion;
use App\Support\Ventas\ArcaPadronClienteOperacionValidacionSupport;
use App\Support\Ventas\ArcaApocClienteOperacionValidacionSupport;
use App\Support\Ventas\ClienteFacturasApocrifasSupport;
use App\Support\Ventas\ClienteDocumentoUnicoSupport;
use App\Support\Ventas\ClienteHabilitacionAbmSupport;
use App\Support\Ventas\ClienteAvisoSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Support\Ventas\ClienteCodigoRecodificarSupport;
use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Services\Ventas\ClienteEtiquetaBierzoImpresionService;
use App\Services\Arca\ConstanciaInscripcionService;
use Carbon\Carbon;
use Mail;
use DB;

class ClienteController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_cliente';

	private $clienteRepository;
	private $cliente_entregaRepository;
    private $cliente_seguimientoRepository;
    private $cliente_cm05Repository;
    private $cliente_exclusion_percepcionRepository;
    private $cliente_avisoRepository;
    private $cliente_articulo_suspendidoRepository;
    private $cliente_cuentacorrienteRepository;
	private $cliente_archivoRepository;
    private $descuentoventaRepository;
    private $tiposuspensionclienteRepository;
    private $tipoempresaClienteRepository;
    private $tipodocumentoRepository;
	private $iibbService;
    private $facturacionService;
    private $cobranzaService;
	private $clienteQuery;
	private $cliente_entregaQuery;
    private $ordenventaRepository;
    private $condicionIIBBRepository;
    private $monedaRepository;

    public function __construct(
		ClienteRepositoryInterface $clienteRepository, 
		Cliente_EntregaRepositoryInterface $cliente_entregaRepository, 
		Cliente_ArchivoRepositoryInterface $cliente_archivoRepository, 
        Cliente_SeguimientoRepositoryInterface $cliente_seguimientorepository,
        Cliente_CuentacorrienteRepositoryInterface $cliente_cuentacorrienterepository,
        Cliente_Cm05RepositoryInterface $cliente_cm05repository,
        Cliente_Exclusion_PercepcionRepositoryInterface $cliente_exclusion_percepcionrepository,
        Cliente_AvisoRepositoryInterface $cliente_avisorepository,
        Cliente_Articulo_SuspendidoRepositoryInterface $cliente_articulo_suspendidorepository,
        DescuentoventaRepositoryInterface $descuentoventarepository,
        TipodocumentoRepositoryInterface $tipodocumentoRepository,
		IIBBService $iibbService,
        FacturacionService $facturacionService,
        CobranzaService $cobranzaService,
		ClienteQueryInterface $clientequery,
        TiposuspensionclienteRepositoryInterface $tiposuspensionclienterepository,
        TipoempresaClienteRepositoryInterface $tipoempresaClienterepository,
        Cliente_EntregaQueryInterface $cliente_entregaquery,
        OrdenventaRepositoryInterface $ordenventarepository,
        CondicionIIBBRepositoryInterface $condicionIIBBrepository,
        MonedaRepositoryInterface $monedaRepository)
    {
        $this->clienteRepository = $clienteRepository;
        $this->cliente_entregaRepository = $cliente_entregaRepository;
        $this->cliente_seguimientoRepository = $cliente_seguimientorepository;
        $this->cliente_cuentacorrienteRepository = $cliente_cuentacorrienterepository;
        $this->cliente_cm05Repository = $cliente_cm05repository;
        $this->cliente_exclusion_percepcionRepository = $cliente_exclusion_percepcionrepository;
        $this->cliente_avisoRepository = $cliente_avisorepository;
        $this->cliente_articulo_suspendidoRepository = $cliente_articulo_suspendidorepository;
        $this->cliente_archivoRepository = $cliente_archivoRepository;
        $this->descuentoventaRepository = $descuentoventarepository;
        $this->tiposuspensionclienteRepository = $tiposuspensionclienterepository;
        $this->tipoempresaClienteRepository = $tipoempresaClienterepository;
        $this->iibbService = $iibbService;
        $this->facturacionService = $facturacionService;
        $this->cobranzaService = $cobranzaService;
        $this->tipodocumentoRepository = $tipodocumentoRepository;

        $this->clienteQuery = $clientequery;
        $this->cliente_entregaQuery = $cliente_entregaquery;

        $this->ordenventaRepository = $ordenventarepository;
        $this->condicionIIBBRepository = $condicionIIBBrepository;
        $this->monedaRepository = $monedaRepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-clientes');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'cliente', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(ClienteListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                ClienteListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->has('filtro_codigo')
            && ! $request->has('filtro_nombre')
            && ! $request->boolean('limpiar_filtros')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(ClienteListadoColumnas::RECURSO, $usuarioId);
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            ClienteListadoFiltros::resolverDesdeRequest($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = ClienteListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            ClienteListadoFiltros::camposOrdenables()
        );
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            if ($request->exists('group')) {
                $filtros['agrupar'] = $filtrosRequest['agrupar'] ?? [];
            }
            if ($request->exists('sort')) {
                $filtros['orden'] = $filtrosRequest['orden'] ?? [];
            }
            ListadoVistaSupport::recordarOrdenYAgrupar(
                $vistaActiva,
                $filtros['orden'] ?? [],
                $filtros['agrupar'] ?? []
            );
        }

        if ($request->boolean('quitar_orden')) {
            $filtros['orden'] = [];
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar(
                    $vistaActiva,
                    [],
                    $filtros['agrupar'] ?? []
                );
            }
            $params = ClienteListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif (!empty($forzarEstandar)) {
                $params['vista_estandar'] = 1;
            }

            return redirect()
                ->route('cliente', $params)
                ->with('mensaje', 'Se volvió al orden estándar.');
        }


        $catalogo = ClienteListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ClienteListadoColumnas::RECURSO,
            $catalogo
        );

        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = ClienteListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = ClienteListadoPreferenciasUsuario::grillaEstandar();
        }

        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $clientes = $this->clienteRepository->leeCliente($filtros, true);

        if ($clientes->isEmpty() && ! ClienteListadoFiltros::tieneCriteriosAplicados($filtros)) {
            $this->clienteRepository->sincronizarConAnita();
            $this->cliente_entregaRepository->sincronizarConAnita();
            $this->cliente_archivoRepository->sincronizarConAnita();

            $clientes = $this->clienteRepository->leeCliente($filtros, true);
        }

        $cortes = ['activo' => false];
        $agruparActivo = ListadoAgrupacionSupport::normalizar(
            $filtros['agrupar'] ?? [],
            ClienteListadoFiltros::camposOrdenables()
        );
        if ($agruparActivo !== []) {
            $cortes = $this->clienteRepository->cortesCliente($filtros);
        }

        $camposFiltro = ClienteListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = ClienteListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        $filtrosQuery = $this->recordarFiltrosListadoSiCorresponde($request, $filtrosQuery);

        return view('ventas.cliente.index', [
            'clientes' => $clientes,
            'busqueda' => $filtros['busqueda'],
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
                ClienteListadoFiltros::camposOrdenables(),
                $etiquetas,
                fn (array $para): array => $this->clienteRepository->cortesCliente($para)
            )),
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-clientes');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = ClienteListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }
        $columnasVisibles = ClienteListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ClienteListadoColumnas::RECURSO,
            ClienteListadoColumnas::catalogoActivo()
        );

        switch ($formato) {
            case 'PDF':
                $clientes = $this->clienteRepository->leeCliente($filtros, false);

                $view = \View::make('ventas.cliente.listado', [
                    'clientes' => $clientes,
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                    'filtros' => $filtros,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_cliente.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Listado de clientes',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return (new ClienteListadoExport($this->clienteRepository))
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('cliente.xlsx');

            case 'CSV':
                return (new ClienteListadoExport($this->clienteRepository))
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('cliente.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('cliente', ClienteListadoFiltros::paraQueryString($filtros));
    }

    /**
     * Preview B del diseñador: muestra acotada con los mismos filtros + layout borrador.
     */
    public function previewWorkbench(Request $request)
    {
        can('listar-clientes');

        $filtros = ClienteListadoFiltros::resolverDesdeRequest($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = ClienteListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);

        $page = $this->clienteRepository->leeCliente($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;

        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['orden'] ?? []),
            ClienteListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            ClienteListadoFiltros::camposOrdenables()
        );

        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== []
            ? $this->clienteRepository->cortesCliente($filtrosCortes)
            : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => ClienteListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-clientes');

        $usuarioId = (int) auth()->id();
        $filtros = ClienteListadoFiltros::resolverDesdeRequest($request);
        $layout = ClienteListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);

        $vista = ListadoVistaSupport::guardar(
            ClienteListadoColumnas::RECURSO,
            $usuarioId,
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'campo' => $filtros['campo'],
                'operador' => $filtros['operador'],
                'valor' => $filtros['valor'],
                'valor_hasta' => $filtros['valor_hasta'] ?? '',
                'codigo' => $filtros['codigo'] ?? '',
                'nombre' => $filtros['nombre'] ?? '',
                'qbe' => $filtros['qbe'] ?? [],
                'orden' => $filtros['orden'] ?? [],
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista = ListadoLienzoSupport::normalizar(
                    $request->input('graficos'),
                    $request->input('grafico'),
                    $request->exists('graficos'),
                    ClienteListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );

        if (! $vista) {
            return redirect()->route('cliente', ClienteListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }

        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));

        $qs = ClienteListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        $msg = 'Vista «'.$vista->nombre.'» guardada (grilla + filtros).';
        if ($request->boolean('crear_en_menu') && ListadoVistaMenuSupport::columnaMenuDisponible()) {
            $msg .= ' Atajo de menú sincronizado.';
        }

        return redirect()->route('cliente', $qs)
            ->with('mensaje', $msg);
    }

    public function eliminarVistaListado(Request $request, int $id)
    {
        can('listar-clientes');

        $ok = ListadoVistaSupport::eliminar($id, ClienteListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('cliente', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-clientes');

        $layout = ClienteListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;

        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario(
                $vistaId,
                ClienteListadoColumnas::RECURSO,
                (int) auth()->id()
            );
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            ClienteListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }

        $filtros = ClienteListadoFiltros::resolverDesdeRequest($request);
        $qs = ClienteListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        if ($vistaId > 0) {
            $qs['vista_id'] = $vistaId;
        } else {
            $qs['vista_estandar'] = 1;
        }

        return redirect()->route('cliente', $qs)
            ->with('mensaje', $vistaId > 0
                ? 'Grilla de la vista actualizada.'
                : 'Vista estándar actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-clientes');

        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            ClienteListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(ClienteListadoColumnas::catalogoActivo())
        );

        $filtros = ClienteListadoFiltros::resolverDesdeRequest($request);
        $qs = ClienteListadoFiltros::paraQueryString($filtros);
        if ($request->filled('columnas')) {
            $qs['columnas'] = (string) $request->input('columnas');
        }
        if ($request->filled('vista_id')) {
            $qs['vista_id'] = (int) $request->input('vista_id');
        }

        return redirect()->route('cliente', $qs)
            ->with('mensaje', 'Etiquetas por defecto de la instalación actualizadas.');
    }

	public function leerCliente_Entrega($cliente_id)
    {
        return $this->cliente_entregaQuery->traeCliente_EntregaporCliente_Id($cliente_id);
    }

	public function leerCliente($cliente_id)
    {
        $cliente = $this->clienteQuery->traeClienteporId($cliente_id, [
            'id', 'vendedor_id', 'transporte_id', 'condicionventa_id', 'descuento',
            'tiposuspension_id', 'lugarentrega', 'zonavta_id', 'estado', 'leyenda', 'nombre',
            'condicioniva_id',
        ]);
        if (! $cliente) {
            return null;
        }

        $data = $cliente->toArray();
        $data['politica_comercial'] = ClientePoliticaComercialSupport::payload($cliente);
        $data['avisos'] = ClienteAvisoSupport::payloadVigentes($cliente);
        $letra = '';
        if (! empty($cliente->condicioniva_id)) {
            $letra = strtoupper(trim((string) (
                \App\Models\Configuracion\Condicioniva::query()
                    ->whereKey((int) $cliente->condicioniva_id)
                    ->value('letra') ?? ''
            )));
        }
        $data['letra'] = $letra;

        return $data;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function crear(Request $request, $tipoalta = null)
    {
        can('crear-clientes');

		$this->armaTablasVista($pais_query, $provincia_query, $condicioniva_query, $zonavta_query,
        	$subzonavta_query, $vendedor_query, $transporte_query, $condicionventa_query, $listaprecio_query,
        	$cuentacontable_query, $retieneiva_enum, $condicioniibb_enum, $vaweb_enum, $estado_enum, '', $tasaarba,
			$tasacaba, $modofacturacion_enum, $cajaespecial_enum, $abasto_query, $coeficiente_query, 
            $distribuidor_query,
            $emitecertificado_enum, $emitenotadecredito_enum, $agregabonificacion_enum, $descuentoventa_query,
            $tipodocumento_query, $condicioniibb_query, $tipopercepcion_enum, $certificadonoretencion_enum,
            $tipoempresa_cliente_query,
            'crear'); 

        if (!isset($tipoalta))
            $tipoalta = config('cliente.tipoalta')['DEFINITIVO'][0];

        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ClienteListadoFiltros::class);

        return view('ventas.cliente.crear', compact('pais_query', 'provincia_query',
			'condicioniva_query', 'zonavta_query', 'subzonavta_query', 'vendedor_query', 'transporte_query',
			'condicionventa_query', 'listaprecio_query', 'retieneiva_enum', 'condicioniibb_enum', 'cuentacontable_query',
			'vaweb_enum', 'tasaarba', 'tasacaba', 'estado_enum', 'tipoalta',
            'modofacturacion_enum', 'cajaespecial_enum', 'abasto_query', 'coeficiente_query', 'distribuidor_query',
            'emitecertificado_enum', 'emitenotadecredito_enum', 'agregabonificacion_enum', 'descuentoventa_query',
            'tipopercepcion_enum', 'certificadonoretencion_enum',
            'tipodocumento_query', 'condicioniibb_query', 'tipoempresa_cliente_query', 'filtrosQuery'));
    }

    public function crearRemoto(Request $request, $id)
    {
        can('crear-clientes');

        // Trae variables remotas
        $urlOrigen = request()->headers->get('referer');

        // Lee datos de origen
        if (str_contains($urlOrigen, 'ordenventa'))
        {
            $data = $this->ordenventaRepository->find($id);
            $data->nombre = $data->nombrecliente;
            $data->numerodocumento = $data->nroinscripcion;
            $data->fantasia = $data->fantasiacliente;
        }

        $idRemoto = $id;

		$this->armaTablasVista($pais_query, $provincia_query, $condicioniva_query, $zonavta_query,
        	$subzonavta_query, $vendedor_query, $transporte_query, $condicionventa_query, $listaprecio_query,
        	$cuentacontable_query, $retieneiva_enum, $condicioniibb_enum, $vaweb_enum, $estado_enum, '', $tasaarba,
			$tasacaba, $modofacturacion_enum, $cajaespecial_enum, $abasto_query, $coeficiente_query, 
            $distribuidor_query,
            $emitecertificado_enum, $emitenotadecredito_enum, $agregabonificacion_enum, $descuentoventa_query,
            $tipodocumento_query, $condicioniibb_query, $tipopercepcion_enum, $certificadonoretencion_enum,
            $tipoempresa_cliente_query,
            'crear'); 

        if (!isset($tipoalta))
            $tipoalta = config('cliente.tipoalta')['DEFINITIVO'][0];

        return view('ventas.cliente.crear', compact('data', 'pais_query', 'provincia_query',
			'condicioniva_query', 'zonavta_query', 'subzonavta_query', 'vendedor_query', 'transporte_query',
			'condicionventa_query', 'listaprecio_query', 'retieneiva_enum', 'condicioniibb_enum', 'cuentacontable_query',
			'vaweb_enum', 'tasaarba', 'tasacaba', 'estado_enum', 'tipoalta',
            'modofacturacion_enum', 'cajaespecial_enum', 'urlOrigen', 'idRemoto', 'abasto_query', 'coeficiente_query', 
            'emitecertificado_enum', 'emitenotadecredito_enum', 'agregabonificacion_enum',
            'distribuidor_query', 'descuentoventa_query', 'tipodocumento_query', 'tipopercepcion_enum', 'certificadonoretencion_enum',
            'condicioniibb_query', 'tipoempresa_cliente_query'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionCliente $request)
    {
        DB::beginTransaction();
        try
        {
            $cliente = $this->clienteRepository->create($request->all());

            // Guarda tablas asociadas
            if ($cliente)
            {
                $cliente_entrega = $this->cliente_entregaRepository->create($request->all(), $cliente->id);

                $cliente_seguimiento = $this->cliente_seguimientoRepository->create($request->all(), $cliente->id);

                $cliente_cm05 = $this->cliente_cm05Repository->create($request->all(), $cliente->id);

                $this->cliente_exclusion_percepcionRepository->create($request->all(), $cliente->id);

                $this->cliente_avisoRepository->create($request->all(), $cliente->id);

                $cliente_articulo_suspendido = $this->cliente_articulo_suspendidoRepository->create($request->all(), $cliente->id);

                $cliente_archivo = $this->cliente_archivoRepository->create($request, $cliente->id);

                $this->clienteRepository->sincronizarAnitaDespuesDeGrabado($cliente->id);

                $this->clienteRepository->registrarNumeradorAnitaTrasAlta((string) $cliente->codigo);

                if ($request->filled('urlOrigen'))
                {       
                    if (str_contains($request->urlOrigen, 'ordenventa'))
                        $this->ordenventaRepository->find($request->idRemoto)->update(['cliente_id' => $cliente->id]);

                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()->back()->withInput()->withErrors(['errores' => $e->getMessage()]);
        }

        $suitecrmAviso = $this->sincronizarSuitecrmCuentaTrasGrabado($cliente ?? null);

        if (config('cliente.ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO') == 'SI')
        {
            // Procesa envio del correo para aprobacion del cliente definitivo
            $receivers = config('cliente.DESTINATARIO_ALTA_CLIENTE_DEFINITIVO');

            Mail::to($receivers)->send(new ClienteDefinitivo($request));
        }

        return $this->redirectTrasGrabadoCliente($request, 'Cliente creado con éxito', $suitecrmAviso);
    }

    public function guardarClienteProvisorio(ValidacionClienteProvisorio $request)
    {
        DB::beginTransaction();
        try
        {
            $cliente = $this->clienteRepository->create($request->all());

            // Guarda tablas asociadas
            if ($cliente)
            {
                $cliente_entrega = $this->cliente_entregaRepository->create($request->all(), $cliente->id);

                $cliente_seguimiento = $this->cliente_seguimientoRepository->create($request->all(), $cliente->id);

                $cliente_cm05 = $this->cliente_cm05Repository->create($request->all(), $cliente->id);

                $this->cliente_exclusion_percepcionRepository->create($request->all(), $cliente->id);

                $this->cliente_avisoRepository->create($request->all(), $cliente->id);

                $cliente_articulo_suspendido = $this->cliente_articulo_suspendidoRepository->create($request->all(), $cliente->id);

                $cliente_archivo = $this->cliente_archivoRepository->create($request, $cliente->id);

                $this->clienteRepository->sincronizarAnitaDespuesDeGrabado($cliente->id);

                $this->clienteRepository->registrarNumeradorAnitaTrasAlta((string) $cliente->codigo);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()->back()->withInput()->withErrors(['errores' => $e->getMessage()]);
        }

        $suitecrmAviso = $this->sincronizarSuitecrmCuentaTrasGrabado($cliente ?? null);

        // Procesa envio del correo para aprobacion del cliente provisorio
        $receivers = config('cliente.MAIL_CLIENTE_PROVISORIO');

        Mail::to($receivers)->send(new ClienteProvisorio($request));

        return redirect('ventas/pedido/crear')->with($this->flashSuitecrm($suitecrmAviso, 'Cliente creado con exito'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar(Request $request, $id)
    {
        $soloConsulta = $request->query('origen') === 'modal_consulta'
            || $request->query('vista') === 'consulta';
        if ($soloConsulta) {
            if (! can('editar-clientes', false) && ! can('listar-clientes', false) && ! can('actualizar-clientes', false)) {
                abort(403);
            }
        } else {
            can('editar-clientes');
        }
        $data = $this->clienteRepository->findOrFail($id);

        $this->armaTablasVista($pais_query, $provincia_query, $condicioniva_query, $zonavta_query,
        	$subzonavta_query, $vendedor_query, $transporte_query, $condicionventa_query, $listaprecio_query,
        	$cuentacontable_query, $retieneiva_enum, $condicioniibb_enum, $vaweb_enum, $estado_enum,
            $data->numerodocumento ?? '', $tasaarba,
			$tasacaba, $modofacturacion_enum, $cajaespecial_enum, $abasto_query, $coeficiente_query, 
            $distribuidor_query,
            $emitecertificado_enum, $emitenotadecredito_enum, $agregabonificacion_enum, $descuentoventa_query,
            $tipodocumento_query, $condicioniibb_query, $tipopercepcion_enum, $certificadonoretencion_enum,
            $tipoempresa_cliente_query,
            'editar'); 

        // Solo conserva urlOrigen para volver a pantallas externas (ej. orden de venta).
        $urlOrigen = $this->urlOrigenEdicionClientePermitida();
        $tiposuspensioncliente_query = $this->tiposuspensionclienteRepository->all();

        $tipoalta = $data->tipoalta;
        if (!isset($tipoalta))
            $tipoalta = config('cliente.tipoalta')['DEFINITIVO'][0];

        $suitecrmHabilitado = SuitecrmPermiso::puedeVerSolapa();
        $suitecrmPuedeEditar = can('gestionar-notas-suitecrm-cliente', false)
            || can('actualizar-clientes', false);
        $suitecrmPuedeSincronizarCuenta = SuitecrmPermiso::puedeSincronizarCuenta();
        $ocultarVolver = $soloConsulta;
        $puedeActualizarCliente = can('actualizar-clientes', false);

        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ClienteListadoFiltros::class);

        return view('ventas.cliente.editar', compact('data', 'pais_query', 'provincia_query',
			'condicioniva_query', 'zonavta_query', 'subzonavta_query', 'vendedor_query', 'transporte_query',
			'condicionventa_query', 'listaprecio_query', 'retieneiva_enum', 'condicioniibb_enum', 'cuentacontable_query',
			'vaweb_enum', 'tasaarba', 'tasacaba', 'estado_enum', 'tipoalta', 'modofacturacion_enum',
            'cajaespecial_enum', 'urlOrigen',
            'tiposuspensioncliente_query', 'abasto_query', 'coeficiente_query',
            'emitecertificado_enum', 'emitenotadecredito_enum', 'agregabonificacion_enum', 'distribuidor_query', 'descuentoventa_query',
            'tipodocumento_query', 'tipopercepcion_enum', 'certificadonoretencion_enum', 'condicioniibb_query',
            'tipoempresa_cliente_query',
            'suitecrmHabilitado', 'suitecrmPuedeEditar', 'suitecrmPuedeSincronizarCuenta', 'filtrosQuery',
            'soloConsulta', 'ocultarVolver', 'puedeActualizarCliente'));
    }

    /**
     * Consulta padrón ARCA para pedidos/facturación clásica (solo frontend).
     * No suspende; respeta estado Regularizado y condición IVA aplicable.
     */
    public function validarPadronOperacion(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        if (! can('crear-pedidos', false) && ! can('actualizar-pedidos', false)
            && ! can('crear-factura', false) && ! can('editar-factura', false)
            && ! can('generar-nota-de-credito', false)
            && ! can('crear-cobranza', false) && ! can('editar-cobranza', false)
            && ! can('actualizar-cobranza', false)) {
            can('crear-pedidos');
        }

        if (! filter_var(config('arca.padron_validacion_cliente.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json(['ok' => true, 'skipped' => true]);
        }

        $cliente = $this->clienteRepository->findOrFail($id);
        $condicionivaId = $request->filled('condicioniva_id')
            ? (int) $request->input('condicioniva_id')
            : null;

        $resultado = ArcaPadronClienteOperacionValidacionSupport::evaluarOperacion($cliente, $condicionivaId);

        if (! ($resultado['ok'] ?? false)) {
            $motivo = (string) ($resultado['error'] ?? 'Problemas en ARCA: el cliente no cumple la validación del padrón.');
            app(\App\Services\Ventas\ClienteRetenidoAfipAvisoService::class)->despachar((int) $id, [
                'motivo' => $motivo,
            ]);

            return response()->json([
                'ok' => false,
                'message' => $motivo,
                'validacion' => $resultado['validacion'] ?? null,
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'aviso' => $resultado['aviso'] ?? null,
            'error_servicio' => (bool) ($resultado['error_servicio'] ?? false),
            'skipped' => (bool) ($resultado['skipped'] ?? false),
            'regularizado' => (bool) ($resultado['regularizado'] ?? false),
        ]);
    }

    /**
     * Valida WSAPOC (facturas apócrifas) en pedido / factura administrativa.
     */
    public function validarApocOperacion(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        if (! can('crear-pedidos', false) && ! can('actualizar-pedidos', false)
            && ! can('crear-factura', false) && ! can('editar-factura', false)
            && ! can('generar-nota-de-credito', false)) {
            can('crear-pedidos');
        }

        $support = app(ClienteFacturasApocrifasSupport::class);
        if (! $support->habilitadoParaFactura()) {
            return response()->json(['ok' => true, 'skipped' => true]);
        }

        $cliente = $this->clienteRepository->findOrFail($id);
        $bloqueo = ArcaApocClienteOperacionValidacionSupport::bloqueoOperacion($cliente);

        if ($bloqueo !== null) {
            return response()->json([
                'ok' => false,
                'message' => $bloqueo['error'],
                'validacion' => $bloqueo['validacion'] ?? null,
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'regularizado' => (string) ($cliente->estado ?? '') === Cliente::ESTADO_REGULARIZADO,
        ]);
    }

    /**
     * Consulta WSAPOC al ingresar al ABM cliente. Suspende automáticamente si figura en APOC.
     */
    public function validarArcaApoc(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        can('editar-clientes');

        $support = app(ClienteFacturasApocrifasSupport::class);
        if (! $support->habilitadoParaAbm()) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $cliente = $this->clienteRepository->find($id);
        if (! $cliente) {
            return response()->json(['ok' => false, 'message' => 'Cliente inexistente.'], 404);
        }

        try {
            $validacion = $support->evaluarCliente($cliente, suspenderSiApocrifo: true);
            $httpOk = ! ($validacion['aplica'] ?? false) || ($validacion['ok'] ?? false);

            return response()->json([
                'ok' => $httpOk,
                'message' => $validacion['mensaje'] ?? null,
                'validacion' => $validacion,
                'suspendido' => $validacion['suspendido'] ?? false,
                'tiposuspension_id' => $validacion['tiposuspension_id'] ?? null,
                'estado' => ($validacion['suspendido'] ?? false) ? Cliente::ESTADO_SUSPENDIDO : (string) $cliente->estado,
                'facturas_apocrifas' => (bool) ($validacion['es_apocrifo'] ?? false),
                'soap' => ($validacion['ws']['soap'] ?? null),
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

    /**
     * Consulta padrón ARCA al ingresar al ABM. Informa problemas; no suspende (decide el usuario).
     */
    public function validarArcaPadron(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        can('editar-clientes');

        if (! filter_var(config('arca.padron_validacion_cliente.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $cliente = $this->clienteRepository->findOrFail($id);
        $cuit = preg_replace('/\D+/', '', (string) $cliente->numerodocumento);
        if (strlen($cuit) !== 11) {
            return response()->json([
                'ok' => false,
                'message' => 'El cliente no tiene una CUIT válida (11 dígitos) para consultar ARCA.',
            ], 422);
        }

        $condicionivaId = (int) $request->input('condicioniva_id', $cliente->condicioniva_id);

        try {
            $data = app(ConstanciaInscripcionService::class)->getPersonaV2($cuit);
            $validacion = ArcaPadronImpuestosClienteValidacion::validar($condicionivaId, $data);

            $httpOk = ! ($validacion['aplica'] ?? false) || ($validacion['ok'] ?? false);
            $cliente->refresh();

            return response()->json([
                'ok' => $httpOk,
                'message' => $validacion['mensaje'] ?? null,
                'data' => $data,
                'validacion' => $validacion,
                'suspendido' => false,
                'estado' => (string) $cliente->estado,
                'tiposuspension_id' => $cliente->tiposuspension_id,
                'soap' => $data['soap'] ?? null,
            ], $httpOk ? 200 : 422);
        } catch (\Throwable $e) {
            $mensaje = $e->getMessage();
            if (\App\Support\Arca\ArcaPadronConsultaFalloSupport::debeReportar($mensaje)) {
                report($e);
            } else {
                Log::warning('cliente.padron_arca_fallo', [
                    'cliente_id' => $cliente->id ?? null,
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

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionCliente $request, $id)
    {
        can('actualizar-clientes');

        $estadoActual = (string) (Cliente::query()->whereKey($id)->value('estado') ?? '');
        $errorHabilitar = ClienteHabilitacionAbmSupport::errorSiHabilitaSuspendidoSinPermiso(
            $estadoActual,
            (string) $request->input('estado', '')
        );
        if ($errorHabilitar !== null) {
            return redirect()->back()->withInput()->withErrors(['estado' => $errorHabilitar]);
        }

        DB::beginTransaction();
        try
        {
            // Graba cliente
            $cliente = $this->clienteRepository->update($request->all(), $id);

            // Graba lugares de entrega
            $this->cliente_entregaRepository->update($request->all(), $id);

            $cliente_seguimiento = $this->cliente_seguimientoRepository->update($request->all(), $id);
            
            $cliente_cm05 = $this->cliente_cm05Repository->update($request->all(), $id);

            $this->cliente_exclusion_percepcionRepository->update($request->all(), $id);

            $this->cliente_avisoRepository->update($request->all(), $id);

            $cliente_articulo_suspendido = $this->cliente_articulo_suspendidoRepository->update($request->all(), $id);

            // Graba archivos asociados
            $this->cliente_archivoRepository->update($request, $id);

            $this->clienteRepository->sincronizarAnitaDespuesDeGrabado($id);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()->back()->withInput()->withErrors(['errores' => $e->getMessage()]);
        }

        $estadoNuevo = (string) (Cliente::query()->whereKey($id)->value('estado') ?? '');
        app(\App\Services\Ventas\ClienteSuspensionAvisoService::class)
            ->despacharSiPasoASuspendido((int) $id, $estadoActual, $estadoNuevo);

        $suitecrmAviso = $this->sincronizarSuitecrmCuentaTrasGrabado(Cliente::find($id));

        return $this->redirectTrasGrabadoCliente($request, 'Cliente actualizado con exito', $suitecrmAviso);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-clientes');

		$cliente = $this->clienteRepository->find($id);

		if ($cliente)
		{
			$codigo = $cliente->codigo;
	
        	if ($request->ajax()) {
				$cliente = $this->clienteRepository->delete($id);
				$cliente_entrega = $this->cliente_entregaRepository->delete($id, $codigo);
				$cliente_archivo = $this->cliente_archivoRepository->delete($id, $codigo);
        		if ($cliente) {
                	return response()->json(['mensaje' => 'ok']);
            	} else {
                	return response()->json(['mensaje' => 'ng']);
            	}
        	} else {
            	abort(404);
        	}
		}
		else
            return response()->json(['mensaje' => 'ng']);
    }

	private function armaTablasVista(&$pais_query, &$provincia_query, &$condicioniva_query, &$zonavta_query,
        	&$subzonavta_query, &$vendedor_query, &$transporte_query, &$condicionventa_query, &$listaprecio_query,
        	&$cuentacontable_query, &$retieneiva_enum, &$condicioniibb_enum, &$vaweb_enum, &$estado_enum, 
			$nroinscripcion, &$tasaarba, &$tasacaba, &$modofacturacion_enum, &$cajaespecial_enum, &$abasto_query, &$coeficiente_query,
            &$distribuidor_query, 
            &$emitecertificado_enum, &$emitenotadecredito_enum, &$agregabonificacion_enum, &$descuentoventa_query,
            &$tipodocumento_query, &$condicioniibb_query, &$tipopercepcion_enum, &$certificadonoretencion_enum,
            &$tipoempresa_cliente_query,
            $funcion)
	{
        $pais_query = Pais::orderBy('nombre')->get();
        $provincia_query = Provincia::orderBy('nombre')->get();
        $condicioniva_query = Condicioniva::orderBy('nombre')->get();
        $zonavta_query = Zonavta::orderBy('nombre')->get();
        $subzonavta_query = SubZonavta::orderBy('nombre')->get();
        $vendedor_query = Vendedor::orderBy('nombre')->get();
        $transporte_query = Transporte::orderBy('codigo')->get();
        $condicionventa_query = Condicionventa::orderBy('nombre')->get();
        $condicioniibb_query = $this->condicionIIBBRepository->all();
        $listaprecio_query = Listaprecio::orderBy('nombre')->get();
        $cuentacontable_query = Cuentacontable::where('empresa_id', config('cliente.EMPRESA_DEFAULT_ID'))->orderBy('nombre')->get();
        $abasto_query = Abasto::orderBy('nombre')->get();
        $coeficiente_query = Coeficiente::orderBy('nombre')->get();
        $distribuidor_query = Distribuidor::orderBy('nombre')->get();
        $descuentoventa_query = Descuentoventa::orderBy('nombre')->get();
        $tipodocumento_query = $this->tipodocumentoRepository->all();
        $tipoempresa_cliente_query = $this->tipoempresaClienteRepository->all();
		$retieneiva_enum = Cliente::$enumRetieneiva;
		$condicioniibb_enum = Cliente::$enumCondicioniibb;
		$vaweb_enum = Cliente::$enumVaweb;
		$estado_enum = Cliente::$enumEstado;
        $modofacturacion_enum = Cliente::$enumModoFacturacion;
        $cajaespecial_enum = Cliente::$enumCajaEspecial;
        $emitecertificado_enum = Cliente::$enumEmiteCertificado;
        $emitenotadecredito_enum = Cliente::$enumEmiteNotaDeCredito;
        $agregabonificacion_enum = Cliente::$enumAgregaBonificacion;
        $tipopercepcion_enum = Cliente_Cm05::$enumTipoPercepcion;
        $certificadonoretencion_enum = Cliente_Cm05::$enumCertificadoNoRetencion;

		if ($funcion == 'editar')
		{
			$tasaIibbArba = $this->iibbService->leeTasaPercepcion($nroinscripcion, '902');
            $tasaIibbCaba = $this->iibbService->leeTasaPercepcion($nroinscripcion, '901');

            $tasaArbaValor = $this->tasaPercepcionDesdePadron($tasaIibbArba);
            $tasaarba = $tasaArbaValor === null ? 'No esta en padron' : round($tasaArbaValor, 2).'%';

            $tasaCabaValor = $this->tasaPercepcionDesdePadron($tasaIibbCaba);
            $tasacaba = ($tasaCabaValor === null || $tasaCabaValor < 0.00001)
                ? 'No esta en padron'
                : round($tasaCabaValor, 2).'%';
		}
		else
			$tasaarba = $tasacaba = '';
	}

    private function tasaPercepcionDesdePadron($registroPadron): ?float
    {
        return $this->iibbService->tasaPercepcionDesdePadron($registroPadron);
    }

    // Reporte maestro de clientes
    public function indexReporteCliente()
    {
        $cliente_query = $this->clienteQuery->all();
        $cliente_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
        $cliente_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        $estado_enum = [
            'ACTIVOS' => 'Clientes activos',
			'SUSPENDIDOS' => 'Clientes suspendidos',
            'TODOS' => 'Todos los clientes',
		];
        $tiposuspensioncliente_query = $this->tiposuspensionclienteRepository->all();
        $tiposuspensioncliente_query->prepend((object) ['id'=>'TODOS','nombre'=>'Todos los tipos de suspensión']);
        $vendedor_query = Vendedor::all();
		$vendedor_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
		$vendedor_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        $provincia_query = Provincia::orderBy('nombre')->get();
		$provincia_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
		$provincia_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        
        return view('ventas.repcliente.crear', compact('cliente_query', 'estado_enum', 
                                                        'tiposuspensioncliente_query', 'vendedor_query', 'provincia_query'));
    }

    public function crearReporteCliente(Request $request)
    {
        switch($request->extension)
        {
        case "Genera Reporte en Excel":
            $extension = "xlsx";
            break;
        case "Genera Reporte en PDF":
            $extension = "pdf";
            break;
        case "Genera Reporte en CSV":
            $extension = "csv";
            break;
        }

        return (new ClienteExport($this->clienteQuery, $this->tiposuspensionclienteRepository))
                ->parametros($request->desdecliente_id, 
                             $request->hastacliente_id, 
                             $request->estado, 
                             $request->tiposuspensioncliente_id,
                             $request->desdevendedor_id,
                             $request->hastavendedor_id,
                             $request->desdeprovincia_id ?? 0,
                             $request->hastaprovincia_id ?? 99999999)
                ->download('cliente.'.$extension);
    }
    
    public function consultaCliente(Request $request)
    {
        return $this->clienteRepository->consultaCliente(
            $request->consulta,
            $request->boolean('omitir_cliente_despacho'),
            (string) $request->input('contexto', 'consultar'),
            (string) $request->input('modalidad', 'generica')
        );
	}

    public function verificarDocumentoAlta(Request $request)
    {
        if (! can('crear-clientes', false) && ! can('editar-clientes', false) && ! can('actualizar-clientes', false)) {
            abort(403);
        }

        $excluirId = (int) $request->input('excluir_cliente_id', 0);
        $paisId = (int) $request->input('pais_id', 0);
        $permitirDuplicado = ClienteDocumentoUnicoSupport::permiteCuitDuplicado();
        $repetiblePorPais = ClienteDocumentoUnicoSupport::documentoRepetiblePorPais($paisId > 0 ? $paisId : null);

        if ($repetiblePorPais) {
            return response()->json([
                'ok' => true,
                'duplicado' => false,
                'bloquear' => false,
                'permitir_duplicado' => true,
                'documento_repetible_por_pais' => true,
            ]);
        }

        $cliente = ClienteDocumentoUnicoSupport::findOtroCliente(
            (string) $request->input('numerodocumento', ''),
            $excluirId > 0 ? $excluirId : null
        );

        if ($cliente === null) {
            return response()->json([
                'ok' => true,
                'duplicado' => false,
                'bloquear' => false,
                'permitir_duplicado' => $permitirDuplicado,
            ]);
        }

        return response()->json([
            'ok' => true,
            'duplicado' => true,
            'bloquear' => ! $permitirDuplicado,
            'permitir_duplicado' => $permitirDuplicado,
            'cliente' => ClienteDocumentoUnicoSupport::payloadDuplicado($cliente),
            'mensaje' => ClienteDocumentoUnicoSupport::mensajeDuplicado($cliente),
        ]);
    }

    public function leeUnCliente($cliente_id)
    {
        return $this->clienteConAvisos(
            ClientePoliticaComercialSupport::anexarPayloadAlCliente($this->clienteRepository->find($cliente_id))
        );
	}

    public function leeUnClientePorCodigo($cliente_id)
    {
        try {
            $cliente = $this->clienteRepository->findPorCodigo($cliente_id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            // Lookup de código inexistente: 200 + id 0. El 404 ensuciaba el digest (blur/código parcial).
            return response()->json([
                'id' => 0,
                'mensaje' => $this->clienteRepository->motivoNoEncontradoPorCodigo($cliente_id),
            ]);
        }

        return $this->clienteConAvisos(
            ClientePoliticaComercialSupport::anexarPayloadAlCliente($cliente)
        );
	}

    private function clienteConAvisos($cliente)
    {
        if ($cliente) {
            $cliente->setAttribute('avisos', ClienteAvisoSupport::payloadVigentes($cliente));
        }

        return $cliente;
    }

    public function emiteNc($cliente_id)
    {
        can('modifica-emite-nota-de-credito');

        $resultado = $this->clienteRepository->updateEmiteNc($cliente_id);

        return response()->json([
            'ok' => true,
            'emitenotadecredito' => $resultado['emitenotadecredito'] ?? '',
            'aviso' => $resultado['aviso'] ?? null,
        ]);
    }

    public function recodificar(Request $request, int $id)
    {
        can('actualizar-clientes');

        if (! ClienteCodigoRecodificarSupport::habilitada()) {
            abort(404);
        }

        $datos = $request->validate([
            'modo' => 'required|in:secuencia,manual',
            'secuencia_codigo' => 'nullable|in:administracion,gastronomia,gastronomia_2500',
            'codigo' => 'nullable|string|max:20',
        ]);

        try {
            $resultado = ClienteCodigoRecodificarSupport::recodificar(
                $id,
                (string) $datos['modo'],
                $datos['secuencia_codigo'] ?? null,
                $datos['codigo'] ?? null
            );
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'mensaje' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'codigo_anterior' => $resultado['codigo_anterior'],
            'codigo' => $resultado['codigo'],
        ]);
    }

    /**
     * Imprime etiqueta Zebra de cliente (Anita l-eti_eltmanual). Solo El Bierzo.
     */
    public function imprimirEtiqueta(Request $request, int $id, ClienteEtiquetaBierzoImpresionService $impresionService)
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }

        can(ClienteEtiquetaBierzoSupport::PERMISO);

        $cantidad = (int) $request->query('cantidad', 1);
        $villa = (int) $request->query('villa', ClienteEtiquetaBierzoSupport::VILLA_BIERZO_SOLO);
        $resultado = $impresionService->imprimir($id, $cantidad, $villa);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($resultado, $resultado['ok'] ? 200 : 422);
        }

        if ($resultado['ok']) {
            return redirect()->route('cliente')->with('mensaje', $resultado['mensaje']);
        }

        return redirect()->route('cliente')->with('error_mensaje', implode(' ', $resultado['errores']));
    }

    public function listarCuentaCorriente(Request $request, $cliente_id)
    {
        can('listar-cuentacorriente-cliente');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $formato = $request->formato;
        $busqueda = (string) ($request->busqueda ?? '');
        $modoVista = ClienteCuentacorrientePreferenciasUsuario::resolverModoVista($request->input('modo_vista'));
        $monedaId = ClienteCuentacorrientePreferenciasUsuario::resolverMonedaId(
            $request->input('moneda_id'),
            $request->has('moneda_id'),
        );
        $expresion = ClienteCuentacorrientePreferenciasUsuario::resolverExpresion(
            $request->input('expresion'),
            $request->has('expresion'),
        );

        if ($request->has('modo_vista')) {
            ClienteCuentacorrientePreferenciasUsuario::persistirModoVista($modoVista);
        }
        if ($request->has('moneda_id')) {
            ClienteCuentacorrientePreferenciasUsuario::persistirMonedaId($monedaId);
        }
        if ($request->has('expresion')) {
            ClienteCuentacorrientePreferenciasUsuario::persistirExpresion($expresion);
        }
        $verChequesCartera = ClienteCuentacorrientePreferenciasUsuario::resolverVerChequesCartera(
            $request->input('ver_cheques_cartera'),
            $request->has('ver_cheques_cartera'),
        );
        if ($request->has('ver_cheques_cartera')) {
            ClienteCuentacorrientePreferenciasUsuario::persistirVerChequesCartera($verChequesCartera);
        }

        $cliente = Self::leeUnCliente($cliente_id);

        $paramsRetornoListado = $this->paramsRetornoListadoCliente($request);
        $volverListadoUrl = route('cliente', $paramsRetornoListado);
        $retornoQuery = $paramsRetornoListado !== [] ? http_build_query($paramsRetornoListado) : '';
        [$empresaQuery, $empresaId, $empresaScope] = $this->empresaCuentaCorrienteCliente($request);
        $mostrarColumnaEmpresa = $empresaScope === 'todas' && $empresaQuery->count() > 1;

        $nombrecliente = '';
        if ($cliente) {
            $nombrecliente = $cliente->nombre;
        }

        $saldosPorMoneda = $this->cliente_cuentacorrienteRepository->calcularSaldosYDeudasPorMoneda((int) $cliente_id, $empresaId);
        $equivalentePesos = $this->cliente_cuentacorrienteRepository->calcularEquivalentePesos((int) $cliente_id, null, $empresaId);
        $mostrarSaldoCorrido = CuentacorrienteSaldosPorMoneda::mostrarSaldoCorrido($monedaId, $saldosPorMoneda);
        $chequesCartera = $verChequesCartera
            ? ClienteCuentacorrienteChequesCarteraSupport::listar((int) $cliente_id, $empresaId, $monedaId)
            : collect();
        $totalesChequesCartera = ClienteCuentacorrienteChequesCarteraSupport::totales($chequesCartera);

        switch ($formato) {
        case 'PDF':
            if ($modoVista === ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
                $cuentacorriente = $this->cliente_cuentacorrienteRepository->listarDeudaCliente($busqueda, $cliente_id, false, $monedaId, $empresaId);
            } else {
                $cuentacorriente = $this->cliente_cuentacorrienteRepository->listarCuentaCorriente($busqueda, $cliente_id, false, $monedaId, $empresaId);
            }

            $view = \View::make('ventas.cuentacorriente.listado', compact(
                'cuentacorriente',
                'nombrecliente',
                'modoVista',
                'saldosPorMoneda',
                'equivalentePesos',
                'monedaId',
                'expresion',
                'mostrarSaldoCorrido',
                'mostrarColumnaEmpresa',
                'verChequesCartera',
                'chequesCartera',
                'totalesChequesCartera',
            ))->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_cuentacorriente';

            $pdf = \App::make('dompdf.wrapper');
            $pdf->setPaper('legal', 'landscape');
            $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

            return response()->download($path.'/'.$nombre_pdf.'.pdf');
            break;

        case 'EXCEL':
            return (new ClienteCuentacorrienteListadoExport($this->cliente_cuentacorrienteRepository))
                ->parametros($busqueda, (int) $cliente_id, $modoVista, $nombrecliente, $saldosPorMoneda, $monedaId, $expresion, $equivalentePesos, $empresaId, $mostrarColumnaEmpresa)
                ->conChequesCartera($verChequesCartera, $chequesCartera, $totalesChequesCartera)
                ->download('cuentacorriente_cliente.xlsx');
            break;

        case 'CSV':
            return (new ClienteCuentacorrienteListadoExport($this->cliente_cuentacorrienteRepository))
                ->parametros($busqueda, (int) $cliente_id, $modoVista, $nombrecliente, $saldosPorMoneda, $monedaId, $expresion, $equivalentePesos, $empresaId, $mostrarColumnaEmpresa)
                ->conChequesCartera($verChequesCartera, $chequesCartera, $totalesChequesCartera)
                ->download('cuentacorriente_cliente.csv', \Maatwebsite\Excel\Excel::CSV);
            break;

        default:
            if ($modoVista === ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
                $cuentacorriente = $this->cliente_cuentacorrienteRepository->listarDeudaCliente($busqueda, $cliente_id, true, $monedaId, $empresaId);
                $saldosAnterioresPorMoneda = [];
                $saldoAnteriorPesos = 0.0;
            } else {
                $cuentacorriente = $this->cliente_cuentacorrienteRepository->listarCuentaCorriente($busqueda, $cliente_id, true, $monedaId, $empresaId);
                $primerRegistro = $cuentacorriente->first();
                $saldosAnterioresPorMoneda = $this->cliente_cuentacorrienteRepository->saldosAnterioresPorMoneda(
                    (int) $cliente_id,
                    $primerRegistro,
                    $monedaId,
                    $empresaId,
                );
                $saldoAnteriorPesos = $this->cliente_cuentacorrienteRepository->saldoAnteriorPaginaEnPesos(
                    (int) $cliente_id,
                    $primerRegistro,
                    $monedaId,
                    $empresaId,
                );
            }

            $moneda_query = $this->monedaRepository->all();

            $datas = [
                'cuentacorriente' => $cuentacorriente,
                'busqueda' => $busqueda,
                'id' => $cliente_id,
                'nombrecliente' => $nombrecliente,
                'volverListadoUrl' => $volverListadoUrl,
                'retornoQuery' => $retornoQuery,
                'moneda_query' => $moneda_query,
                'modoVista' => $modoVista,
                'saldosPorMoneda' => $saldosPorMoneda,
                'equivalentePesos' => $equivalentePesos,
                'monedaId' => $monedaId,
                'expresion' => $expresion,
                'mostrarSaldoCorrido' => $mostrarSaldoCorrido,
                'saldosAnterioresPorMoneda' => $saldosAnterioresPorMoneda ?? [],
                'saldoAnteriorPesos' => $saldoAnteriorPesos ?? 0.0,
                'empresa_query' => $empresaQuery,
                'empresaId' => $empresaId,
                'empresaScope' => $empresaScope,
                'mostrarColumnaEmpresa' => $mostrarColumnaEmpresa,
                'verChequesCartera' => $verChequesCartera,
                'chequesCartera' => $chequesCartera,
                'totalesChequesCartera' => $totalesChequesCartera,
            ];

            return view('ventas.cuentacorriente.index', $datas);
        }
    }

    // Editar cuenta corriente
    public function editarCuentaCorriente(Request $request, $cuentacorriente_id)
    {
        $cuentacorriente = $this->cliente_cuentacorrienteRepository->find($cuentacorriente_id);

        $params = [];
        if ($request->boolean('embed')) {
            $params['embed'] = 1;
        }

        if ((int) ($cuentacorriente->cobranza_id ?? 0) > 0) {
            return redirect()->route('editar_cobranza', array_merge([
                'id' => (int) $cuentacorriente->cobranza_id,
            ], $params));
        }

        if ((int) ($cuentacorriente->venta_id ?? 0) > 0) {
            return redirect()->route('editar_factura', array_merge([
                'id' => (int) $cuentacorriente->venta_id,
            ], $params));
        }

        return 'No encontro movimiento a editar';
    }    

    // Editar cuenta corriente
    public function consultarDeuda($cliente_id, $empresa_id, $venta_id = null)
    {
        // Cobranza: trae FAC/COA/NC todavía abiertas en Anita (climov) que no están en el ERP.
        // El sync interno ya corta fuera de El Bierzo.
        if ($venta_id === null && (int) $cliente_id > 0) {
            \App\Support\Caja\CobranzaDeudaAnitaSyncSupport::sincronizarCliente(
                (int) $cliente_id,
                (int) $empresa_id,
                auth()->id() ? (int) auth()->id() : null,
            );
        }

        $cuentacorriente = $this->cliente_cuentacorrienteRepository->consultarDeuda($cliente_id, $empresa_id, $venta_id);

        return $cuentacorriente;
    }       

    public function leerCuentaCorrienteAplicacion($cliente_cuentacorriente_id)
    {
        return $this->cliente_cuentacorrienteRepository->consultarAplicacion($cliente_cuentacorriente_id);
    }

    /**
     * Sincroniza account + accounts_cstm en SuiteCRM tras alta/actualización en Anita.
     *
     * @return string|null Aviso si falló o quedó pendiente; null si OK o no aplica
     */
    private function sincronizarSuitecrmCuentaTrasGrabado($cliente): ?string
    {
        if (! $cliente instanceof Cliente) {
            return null;
        }

        $service = app(SuitecrmAccountService::class);
        if (! $service->isHabilitado() || ! SuitecrmPermiso::puedeSincronizarCuenta()) {
            return null;
        }

        try {
            $cliente = Cliente::with(['localidades', 'provincias', 'paises'])->find($cliente->id);
            if (! $cliente) {
                return null;
            }

            $resultado = $service->sincronizar($cliente);
            if ($resultado['ok']) {
                return null;
            }

            return $resultado['mensaje'] ?? 'No se pudo sincronizar con SuiteCRM.';
        } catch (\Throwable $e) {
            return 'SuiteCRM: '.$e->getMessage();
        }
    }

    /**
     * @return array<string, string>
     */
    private function flashSuitecrm(?string $suitecrmAviso, string $mensajeBase): array
    {
        if ($suitecrmAviso !== null && $suitecrmAviso !== '') {
            return ['mensaje' => $mensajeBase.' — '.$suitecrmAviso];
        }

        return ['mensaje' => $mensajeBase];
    }

    /**
     * Filtros del index de clientes para el botón «Volver al listado» de la cuenta corriente.
     * El referer deja de servir en cuanto se pagina o se cambia el modo, y se ocultaba
     * el botón cuando la ficha del cliente (URL con «editar») era la página anterior.
     *
     * @return array<string, mixed>
     */
    /**
     * @return array{0: \Illuminate\Support\Collection, 1: ?int, 2: string}
     */
    private function empresaCuentaCorrienteCliente(Request $request): array
    {
        $empresas = app(EmpresaRepositoryInterface::class)->allFiltrado();
        $permitidas = $empresas->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($request->boolean('empresa_todas') || $request->input('empresa_scope') === 'todas') {
            return [$empresas, null, 'todas'];
        }

        if ($request->filled('empresa_id')) {
            $id = (int) $request->input('empresa_id');
            if ($id > 0 && ($permitidas === [] || in_array($id, $permitidas, true))) {
                return [$empresas, $id, 'una'];
            }
        }

        $default = EmpresaFiltroExternoSupport::empresaDefaultDesdeSesion();
        if ($default !== null && $default > 0 && ($permitidas === [] || in_array($default, $permitidas, true))) {
            return [$empresas, $default, 'una'];
        }

        return [$empresas, null, 'todas'];
    }

    private function paramsRetornoListadoCliente(Request $request): array
    {
        $desdeParam = $this->parseQueryRetornoCliente($request->query('retorno'));
        if ($desdeParam !== []) {
            return $desdeParam;
        }

        return $this->queryIndexClienteDesdeReferer((string) $request->headers->get('referer', '')) ?? [];
    }

    /**
     * @param  mixed  $raw
     * @return array<string, mixed>
     */
    private function parseQueryRetornoCliente($raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $query = [];
        parse_str($raw, $query);

        return $this->limpiarQueryRetornoCliente($query);
    }

    /**
     * @return array<string, mixed>|null null si el referer no es el index ni la ficha del cliente
     */
    private function queryIndexClienteDesdeReferer(string $referer): ?array
    {
        if ($referer === '') {
            return null;
        }

        $partes = parse_url($referer);
        $path = (string) ($partes['path'] ?? '');
        $esIndex = (bool) preg_match('#/ventas/cliente/?$#', $path);
        $esFicha = (bool) preg_match('#/ventas/cliente/\d+/editar/?$#', $path);
        if (! $esIndex && ! $esFicha) {
            return null;
        }

        $query = [];
        if (! empty($partes['query'])) {
            parse_str((string) $partes['query'], $query);
        }

        return $this->limpiarQueryRetornoCliente(is_array($query) ? $query : []);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function limpiarQueryRetornoCliente(array $query): array
    {
        unset($query['origen'], $query['embed'], $query['retorno']);
        if (($query['vista'] ?? null) === 'consulta') {
            unset($query['vista']);
        }

        return $query;
    }

    /**
     * Referer válido para volver tras editar: solo flujos externos al ABM cliente.
     */
    private function urlOrigenEdicionClientePermitida(): ?string
    {
        $referer = (string) (request()->headers->get('referer') ?? '');
        if ($referer === '') {
            return null;
        }

        if (str_contains($referer, 'ordenventa')) {
            return $referer;
        }

        return null;
    }

    /**
     * @return \Illuminate\Http\RedirectResponse
     */
    private function redirectTrasGrabadoCliente(Request $request, string $mensajeBase, ?string $suitecrmAviso = null)
    {
        if ($request->input('origen') === 'modal_consulta') {
            $id = (int) ($request->route('id') ?? 0);
            if ($id <= 0) {
                $id = (int) $request->input('cliente_id', $request->input('id', 0));
            }
            if ($id > 0) {
                return redirect()
                    ->route('editar_cliente', [
                        'id' => $id,
                        'origen' => 'modal_consulta',
                        'vista' => 'consulta',
                    ])
                    ->with($this->flashSuitecrm($suitecrmAviso, $mensajeBase));
            }
        }

        $urlOrigen = (string) ($request->input('urlOrigen') ?? '');
        if ($urlOrigen !== '' && str_contains($urlOrigen, 'ordenventa')) {
            return redirect($urlOrigen)->with($this->flashSuitecrm($suitecrmAviso, $mensajeBase));
        }

        return redirect()->route('cliente', QueryRetornoListado::desdeRequest($request, ClienteListadoFiltros::class))
            ->with($this->flashSuitecrm($suitecrmAviso, $mensajeBase));
    }
}
