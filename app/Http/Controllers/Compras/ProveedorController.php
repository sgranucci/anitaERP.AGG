<?php

namespace App\Http\Controllers\Compras;

use Illuminate\Http\Request;
use App\Support\Listado\RecuerdaFiltrosListado;
use App\Http\Controllers\Controller;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Exclusion;
use App\Models\Configuracion\Pais;
use App\Models\Configuracion\Localidad;
use App\Models\Configuracion\Provincia;
use App\Models\Configuracion\Condicioniva;
use App\Models\Configuracion\Moneda;
use App\Support\Compras\ProveedorExteriorSupport;
use App\Support\Configuracion\CondicionivaLetraComprasSupport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\ValidacionProveedor;
use App\Repositories\Compras\TiposuspensionproveedorRepositoryInterface;
use App\Repositories\Compras\TipoempresaRepositoryInterface;
use App\Repositories\Compras\Tiposervicio_ProveedorRepositoryInterface;
use App\Repositories\Compras\RetenciongananciaRepositoryInterface;
use App\Repositories\Compras\RetencionsussRepositoryInterface;
use App\Repositories\Compras\RetencionivaRepositoryInterface;
use App\Repositories\Compras\CondicionpagoRepositoryInterface;
use App\Repositories\Compras\CondicioncompraRepositoryInterface;
use App\Repositories\Compras\CondicionentregaRepositoryInterface;
use App\Repositories\Compras\EncuestaRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Caja\TipocuentacajaRepositoryInterface;
use App\Repositories\Caja\BancoRepositoryInterface;
use App\Repositories\Caja\MediopagoRepositoryInterface;
use App\Queries\Compras\ProveedorQueryInterface;
use App\Services\Configuracion\IIBBService;
use App\Support\Compras\ProveedorIntegranteSupport;
use App\Support\Compras\ProveedorPadronIibbEtiquetaSupport;
use App\Services\Compras\RequisicionService;
use App\Services\Compras\OrdencompraService;
use App\Repositories\Configuracion\CondicionIIBBRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Compras\ProveedorRepositoryInterface;
use App\Repositories\Compras\Proveedor_SalaRepositoryInterface;
use App\Repositories\Compras\Proveedor_Cm05RepositoryInterface;
use App\Support\Compras\ProveedorSalaAnitaSupport;
use App\Support\Configuracion\AnitaSyncIndexSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Repositories\Compras\OrdencompraRepositoryInterface;
use App\Models\Compras\Sector_Legajocompra;
use App\Support\Compras\OrdencompraEstados;
use App\Support\Compras\OrdencompraListadoFiltros;
use App\Services\Arca\ConstanciaInscripcionService;
use App\Support\Ventas\ArcaPadronImpuestosClienteValidacion;
use App\Support\Compras\ProveedorFacturasApocrifasSupport;
use App\Support\Compras\ProveedorPadronArcaSuspensionSupport;
use Illuminate\Http\JsonResponse;
use App\Repositories\Compras\Proveedor_ExclusionRepositoryInterface;
use App\Repositories\Compras\Proveedor_ArchivoRepositoryInterface;
use App\Repositories\Compras\Proveedor_Documento_FiscalRepositoryInterface;
use App\Repositories\Compras\Proveedor_FormapagoRepositoryInterface;
use App\Repositories\Compras\Proveedor_ServicioRepositoryInterface;
use App\Repositories\Compras\Proveedor_EncuestaRepositoryInterface;
use App\Repositories\Compras\Proveedor_Encuesta_PreguntaRepositoryInterface;
use App\Repositories\Compras\Proveedor_CuentacorrienteRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Mail\Compras\ProveedorProvisorio;
use App\Support\Compras\ProveedorAltaMailSupport;
use App\Exports\Compras\ProveedorExport;
use App\Support\Compras\ProveedorListadoBancarioSupport;
use App\Support\Compras\ProveedorListadoColumnas;
use App\Support\Compras\ProveedorListadoFiltros;
use App\Support\Compras\ProveedorListadoPreferenciasUsuario;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Seguridad\IngresoProveedorVinculoSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Exports\Compras\ProveedorCuentacorrienteListadoExport;
use App\Support\Compras\ProveedorCuentacorrienteListadoFiltros;
use App\Support\Compras\ProveedorLeyendaCuentaCorrienteSupport;
use App\Support\Compras\ProveedorCuentacorrientePreferenciasUsuario;
use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use Carbon\Carbon;
use Mail;
use DB;

class ProveedorController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_proveedor';

	private $proveedorRepository;
	private $proveedor_exclusionRepository;
	private $proveedor_archivoRepository;
	private $proveedor_documento_fiscalRepository;
    private $proveedor_formapagoRepository;
    private $proveedor_servicioRepository;
    private $proveedor_salaRepository;
    private $proveedor_cm05Repository;
    private $proveedor_encuestaRepository;
    private $proveedor_encuesta_preguntaRepository;
    private $proveedor_cuentacorrienteRepository;
    private $tiposuspensionproveedorRepository;
    private $tipoempresaRepository;
    private $tiposervicio_proveedorRepository;
    private $retenciongananciaRepository;
    private $retencionsussRepository;
    private $retencionivaRepository;
    private $condicionpagoRepository;
    private $condicioncompraRepository;
    private $condicionentregaRepository;
    private $condicionIIBBRepository;
    private $conceptogastoRepository;
	private $iibbService;
    private $requisicionService;
    private $ordencompraService;
	private $proveedorQuery;
    private $formapagoRepository;
    private $monedaRepository;
    private $tipocuentacajaRepository;
    private $bancoRepository;
    private $mediopagoRepository;
    private $centrocostoRepository;
    private $cuentacontableRepository;
    private $encuestaRepository;

    public function __construct(
		IIBBService $iibbService,
        RequisicionService $requisicionService,
        OrdencompraService $ordencompraService,
        TiposuspensionproveedorRepositoryInterface $tiposuspensionproveedorrepository,
        TipoempresaRepositoryInterface $tipoempresarepository,
        Tiposervicio_ProveedorRepositoryInterface $tiposervicio_proveedorrepository,
        RetenciongananciaRepositoryInterface $retenciongananciarepository,
        RetencionivaRepositoryInterface $retencionivarepository,
        RetencionsussRepositoryInterface $retencionsussrepository,
        CondicionpagoRepositoryInterface $condicionpagorepository,
        CondicioncompraRepositoryInterface $condicioncomprarepository,
        CondicionentregaRepositoryInterface $condicionentregarepository,
        CondicionIIBBRepositoryInterface $condicionIIBBrepository,
        ConceptogastoRepositoryInterface $conceptogastorepository,
        FormapagoRepositoryInterface $formapagorepository,
        TipocuentacajaRepositoryInterface $tipocuentacajarepository,
        BancoRepositoryInterface $bancorepository,
        MediopagoRepositoryInterface $mediopagorepository,
        ProveedorRepositoryInterface $proveedorrepository, 
		Proveedor_ExclusionRepositoryInterface $proveedor_exclusionrepository, 
        Proveedor_FormapagoRepositoryInterface $proveedor_formapagorepository,
        Proveedor_ServicioRepositoryInterface $proveedor_serviciorepository,
        Proveedor_SalaRepositoryInterface $proveedor_salarepository,
        Proveedor_Cm05RepositoryInterface $proveedor_cm05repository,
		Proveedor_ArchivoRepositoryInterface $proveedor_archivorepository,
        Proveedor_Documento_FiscalRepositoryInterface $proveedor_documento_fiscalrepository,
        Proveedor_EncuestaRepositoryInterface $proveedor_encuestarepository, 
        Proveedor_Encuesta_PreguntaRepositoryInterface $proveedor_encuesta_preguntarepository, 
        Proveedor_CuentacorrienteRepositoryInterface $proveedor_cuentacorrienterepository, 
        ProveedorQueryInterface $proveedorquery,
        CentrocostoRepositoryInterface $centrocostorepository,
        CuentacontableRepositoryInterface $cuentacontablerepository,
        EncuestaRepositoryInterface $encuestaRepository,
        MonedaRepositoryInterface $monedaRepository,
        private EmpresaRepositoryInterface $empresaRepository)
    {
        $this->proveedorRepository = $proveedorrepository;
        $this->proveedor_exclusionRepository = $proveedor_exclusionrepository;
        $this->proveedor_archivoRepository = $proveedor_archivorepository;
        $this->proveedor_documento_fiscalRepository = $proveedor_documento_fiscalrepository;
        $this->proveedor_encuestaRepository = $proveedor_encuestarepository;
        $this->proveedor_encuesta_preguntaRepository = $proveedor_encuesta_preguntarepository;
        $this->proveedor_formapagoRepository = $proveedor_formapagorepository;
        $this->proveedor_servicioRepository = $proveedor_serviciorepository;
        $this->proveedor_salaRepository = $proveedor_salarepository;
        $this->proveedor_cm05Repository = $proveedor_cm05repository;
        $this->proveedor_cuentacorrienteRepository = $proveedor_cuentacorrienterepository;
        $this->tiposuspensionproveedorRepository = $tiposuspensionproveedorrepository;
        $this->tipoempresaRepository = $tipoempresarepository;
        $this->tiposervicio_proveedorRepository = $tiposervicio_proveedorrepository;
        $this->retenciongananciaRepository = $retenciongananciarepository;
        $this->retencionivaRepository = $retencionivarepository;
        $this->retencionsussRepository = $retencionsussrepository;
        $this->condicionpagoRepository = $condicionpagorepository;
        $this->condicioncompraRepository = $condicioncomprarepository;
        $this->condicionentregaRepository = $condicionentregarepository;
        $this->condicionIIBBRepository = $condicionIIBBrepository;
        $this->iibbService = $iibbService;
        $this->requisicionService = $requisicionService;
        $this->ordencompraService = $ordencompraService;
        $this->conceptogastoRepository = $conceptogastorepository;
        $this->formapagoRepository = $formapagorepository;
        $this->tipocuentacajaRepository = $tipocuentacajarepository;
        $this->bancoRepository = $bancorepository;
        $this->mediopagoRepository = $mediopagorepository;
        $this->centrocostoRepository = $centrocostorepository;
        $this->cuentacontableRepository = $cuentacontablerepository;
        $this->encuestaRepository = $encuestaRepository;
        $this->monedaRepository = $monedaRepository;

        $this->proveedorQuery = $proveedorquery;
        $this->flRemoto = false;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-proveedor');

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, 'proveedor', [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $hay_proveedores = $this->proveedorQuery->first();

		if (! $hay_proveedores && AnitaSyncIndexSupport::autoImportHabilitado()) {
			$this->proveedorRepository->sincronizarConAnita();
			$this->proveedor_archivoRepository->sincronizarConAnita();
		}

        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(ProveedorListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                ProveedorListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->has('filtro_codigo')
            && ! $request->boolean('limpiar_filtros')
        ) {
            // Solo auto-aplicar vista default al entrar sin criterios (no al elegir "Vista estándar").
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(ProveedorListadoColumnas::RECURSO, $usuarioId);
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            $this->resolverFiltrosListado($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = ProveedorListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            ProveedorListadoFiltros::camposOrdenables()
        );
        $guardoQbeVista = ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($request->boolean('quitar_qbe') && $vistaActiva && $guardoQbeVista) {
            return redirect()
                ->route('proveedor', ['vista_id' => $vistaActiva->id])
                ->with('mensaje', 'Se quitaron los filtros de la vista «'.$vistaActiva->nombre.'». Las columnas siguen igual.');
        }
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
            $params = ProveedorListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif (!empty($forzarEstandar)) {
                $params['vista_estandar'] = 1;
            }

            return redirect()
                ->route('proveedor', $params)
                ->with('mensaje', 'Se volvió al orden estándar.');
        }


        $catalogo = ProveedorListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ProveedorListadoColumnas::RECURSO,
            $catalogo
        );

        // Grilla: vista nombrada = su JSON; estándar = preferencia/defaults. Nunca mezclar.
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = ProveedorListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = ProveedorListadoPreferenciasUsuario::grillaEstandar();
        }

        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $empresa_query = ProveedorListadoFiltros::filtroEmpresaActivo()
            ? app(EmpresaRepositoryInterface::class)->allFiltrado()
            : collect();

        $proveedores = $this->proveedorRepository->leeProveedor($filtros, true);
        if (ProveedorListadoColumnas::requiereDatosBancarios($columnasVisibles)) {
            $items = ProveedorListadoBancarioSupport::anexarResumenCbuAlias($proveedores->items());
            $proveedores->setCollection($items);
        }

        $cortes = ['activo' => false];
        $agruparActivo = ListadoAgrupacionSupport::normalizar(
            $filtros['agrupar'] ?? [],
            ProveedorListadoFiltros::camposOrdenables()
        );
        if ($agruparActivo !== []) {
            $cortes = $this->proveedorRepository->cortesProveedor($filtros);
        }

        $camposFiltro = ProveedorListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = ProveedorListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        $filtrosQuery = $this->recordarFiltrosListadoSiCorresponde($request, $filtrosQuery);

        return view('compras.proveedor.index', [
            'proveedores' => $proveedores,
            'busqueda' => $filtros['busqueda'],
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'empresa_query' => $empresa_query,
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
                ProveedorListadoFiltros::camposOrdenables(),
                $etiquetas,
                fn (array $para): array => $this->proveedorRepository->cortesProveedor($para)
            )),
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-proveedor'); 

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->resolverFiltrosListado($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }
        $columnasVisibles = ProveedorListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ProveedorListadoColumnas::RECURSO,
            ProveedorListadoColumnas::catalogoActivo()
        );

        switch($formato)
        {
        case 'PDF':
            $proveedores = $this->proveedorRepository->leeProveedor($filtros, false);
            if (ProveedorListadoColumnas::requiereDatosBancarios($columnasVisibles)) {
                $proveedores = ProveedorListadoBancarioSupport::expandirConCbuAlias($proveedores);
            }

            $view =  \View::make('compras.proveedor.listado', [
                'proveedores' => $proveedores,
                'columnasVisibles' => $columnasVisibles,
                'etiquetasColumnas' => $etiquetas,
                'filtros' => $filtros,
            ])->render();
            $rutaPdf = storage_path('pdf/listados/listado_proveedor.pdf');
            DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                'titulo_corto' => 'Listado de proveedores',
                'dompdf' => [
                    'isFontSubsettingEnabled' => false,
                    'isJavascriptEnabled' => false,
                ],
            ]);

            return response()->download($rutaPdf);
            break;

        case 'EXCEL':
            return (new ProveedorExport($this->proveedorRepository))
                        ->parametros($filtros, $columnasVisibles, $etiquetas)
                        ->download('proveedor.xlsx');
            break;

        case 'CSV':
            return (new ProveedorExport($this->proveedorRepository))
                        ->parametros($filtros, $columnasVisibles, $etiquetas)
                        ->download('proveedor.csv', \Maatwebsite\Excel\Excel::CSV);
            break;            
        }   

        return redirect()->route('proveedor', ProveedorListadoFiltros::paraQueryString($filtros));
    }

    /**
     * Preview B del diseñador: muestra acotada con los mismos filtros + layout borrador.
     */
    public function previewWorkbench(Request $request)
    {
        can('listar-proveedor');

        $filtros = $this->resolverFiltrosListado($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = ProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);

        $page = $this->proveedorRepository->leeProveedor($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;

        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['orden'] ?? []),
            ProveedorListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            ProveedorListadoFiltros::camposOrdenables()
        );

        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== []
            ? $this->proveedorRepository->cortesProveedor($filtrosCortes)
            : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => ProveedorListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-proveedor');

        $usuarioId = (int) auth()->id();
        $filtros = $this->resolverFiltrosListado($request);
        // Solo el JSON de la vista; NO pisar la grilla estándar del usuario.
        $layout = ProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);

        $vista = ListadoVistaSupport::guardar(
            ProveedorListadoColumnas::RECURSO,
            $usuarioId,
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'campo' => $filtros['campo'],
                'operador' => $filtros['operador'],
                'valor' => $filtros['valor'],
                'valor_hasta' => $filtros['valor_hasta'] ?? '',
                'qbe' => $filtros['qbe'] ?? [],
                'orden' => $filtros['orden'] ?? [],
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista = ListadoLienzoSupport::normalizar(
                    $request->input('graficos'),
                    $request->input('grafico'),
                    $request->exists('graficos'),
                    ProveedorListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );

        if (! $vista) {
            return redirect()->route('proveedor', ProveedorListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }

        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));

        $qs = ProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        $msg = 'Vista «'.$vista->nombre.'» guardada (grilla + filtros).';
        if ($request->boolean('crear_en_menu') && ListadoVistaMenuSupport::columnaMenuDisponible()) {
            $msg .= ' Atajo de menú sincronizado.';
        }

        return redirect()->route('proveedor', $qs)
            ->with('mensaje', $msg);
    }

    public function eliminarVistaListado(Request $request, int $id)
    {
        can('listar-proveedor');

        $ok = ListadoVistaSupport::eliminar($id, ProveedorListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('proveedor', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-proveedor');

        $layout = ProveedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;

        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            // Aplicar solo sobre la vista nombrada activa.
            $vista = ListadoVistaSupport::findParaUsuario(
                $vistaId,
                ProveedorListadoColumnas::RECURSO,
                (int) auth()->id()
            );
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            // Sin vista activa → modifica la Vista estándar personal.
            ProveedorListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }

        $filtros = $this->resolverFiltrosListado($request);
        $qs = ProveedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        if ($vistaId > 0) {
            $qs['vista_id'] = $vistaId;
        } else {
            $qs['vista_estandar'] = 1;
        }

        return redirect()->route('proveedor', $qs)
            ->with('mensaje', $vistaId > 0
                ? 'Grilla de la vista actualizada.'
                : 'Vista estándar actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-proveedor');

        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            ProveedorListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(ProveedorListadoColumnas::catalogoActivo())
        );

        $filtros = $this->resolverFiltrosListado($request);
        $qs = ProveedorListadoFiltros::paraQueryString($filtros);
        if ($request->filled('columnas')) {
            $qs['columnas'] = (string) $request->input('columnas');
        }
        if ($request->filled('vista_id')) {
            $qs['vista_id'] = (int) $request->input('vista_id');
        }

        return redirect()->route('proveedor', $qs)
            ->with('mensaje', 'Etiquetas por defecto de la instalación actualizadas.');
    }

    /**
     * @return array<string, mixed>
     */
    private function resolverFiltrosListado(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = null;
        if (ProveedorListadoFiltros::filtroEmpresaActivo()) {
            $empresaDefault = optional(app(EmpresaRepositoryInterface::class)->allFiltrado()->first())->id;
            $empresaDefault = $empresaDefault ? (int) $empresaDefault : null;
        }

        return ProveedorListadoFiltros::resolverDesdeRequest(
            $request,
            $busquedaRuta,
            $empresaDefault
        );
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function crear(Request $request, $tipoalta = null)
    {
        can('crear-proveedor');

        $estado_enum = [];
		$this->armaTablasVista($pais_query, $provincia_query, $tipoempresa_query,
            $condicioniva_query, $condicionIIBB_query,
            $retencionganancia_query, $retencioniva_query, $retencionsuss_query,
        	$condicionpago_query, $condicioncompra_query, $condicionentrega_query,
            $cuentacontable_query, $retieneiva_enum, $retieneganancia_enum, 
            $condicionganancia_enum, $retienesuss_enum, $agentepercepcioniva_enum, $agentepercepcionIIBB_enum, 
            $centrocosto_query, $conceptogasto_query,
            $estado_enum, '', $tasaarba, $tasacaba, 
            $formapago_query, $tipocuentacaja_query, $moneda_query, $banco_query, $mediopago_query,
            $tiporetencion_enum, $semaforo_enum, $tiposervicio_proveedor_query, $regimenfacturacion_enum,
            'crear'); 

        $tipoAlta_enum = Proveedor::$enumTipoAlta;
        if (!isset($tipoalta))
            $tipoalta = substr(config("proveedor.tipoalta"),0,1);

        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ProveedorListadoFiltros::class);
        $empresa_query = ProveedorListadoFiltros::filtroEmpresaActivo()
            ? app(EmpresaRepositoryInterface::class)->allFiltrado()
            : collect();

        $mostrar_solapa_salas = EntornoEmpresaSupport::esCrown();
        $sala_query = $mostrar_solapa_salas
            ? ProveedorSalaAnitaSupport::salasParaSelector()
            : collect();
        $cuentacontableDefaultId = 0;
        if (EntornoEmpresaSupport::esFerli()) {
            $empresaPlanId = (int) (optional($cuentacontable_query->first())->empresa_id ?? 0);
            $cuentacontableDefaultId = ParametroSistemaSupport::proveedorAltaCuentaIdParaEmpresa($empresaPlanId);
        }

        return view('compras.proveedor.crear', compact('pais_query', 'provincia_query', 'tipoempresa_query',
			'condicioniva_query', 'condicionIIBB_query',
            'retencionganancia_query', 'retencioniva_query', 'retencionsuss_query',
			'condicionpago_query', 'condicioncompra_query', 'condicionentrega_query',
            'cuentacontable_query', 'retieneiva_enum', 
            'retieneganancia_enum', 'retienesuss_enum', 'condicionganancia_enum',
            'centrocosto_query', 'conceptogasto_query', 'agentepercepcioniva_enum', 'agentepercepcionIIBB_enum',
            'estado_enum', 'tasaarba', 'tasacaba', 'tipoalta', 'semaforo_enum',
            'formapago_query', 'tipocuentacaja_query', 'moneda_query', 'banco_query', 'mediopago_query',
            'tiporetencion_enum', 'tiposervicio_proveedor_query', 'regimenfacturacion_enum', 'filtrosQuery',
            'empresa_query', 'mostrar_solapa_salas', 'sala_query', 'cuentacontableDefaultId'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionProveedor $request)
    {
        $proveedor = null;
        DB::beginTransaction();
        try
        {
            $data = $request->all();

            $proveedor = $this->proveedorRepository->create($data);

            // Guarda tablas asociadas
            if ($proveedor)
            {
                $proveedor_exclusion = $this->proveedor_exclusionRepository->create($request->all(), $proveedor->id);
                $proveedor_formapago = $this->proveedor_formapagoRepository->create($request->all(), $proveedor->id);
                $this->proveedor_servicioRepository->create($request->all(), $proveedor->id);
                if (EntornoEmpresaSupport::esCrown()) {
                    $this->proveedor_salaRepository->create($request->all(), (int) $proveedor->id);
                    $this->proveedor_cm05Repository->create($request->all(), (int) $proveedor->id);
                }
                $proveedor_archivo = $this->proveedor_archivoRepository->create($request, $proveedor->id);
                $this->proveedor_documento_fiscalRepository->sincronizarDesdeRequest((int) $proveedor->id, $request);
                if ($request->has('integrantes_presentes')) {
                    ProveedorIntegranteSupport::sincronizar((int) $proveedor->id, (array) $request->input('integrantes', []));
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()->back()->withInput()->withErrors(['errores' => $e->getMessage()]);
        }

        // Procesa envio del correo para aprobacion del proveedor provisorio
        if (substr(config("proveedor.tipoalta"),0,1) == 'P' && config("proveedor.enviamailaprobacion") == 'S')
        {
            $receivers = config("proveedor.emailapruebaalta");

            Mail::to($receivers)->send(new ProveedorProvisorio($request));
        }

        // Anita a-promae envia_mail_alta (Bierzo: impuestos / habilitación)
        if (isset($proveedor) && $proveedor) {
            ProveedorAltaMailSupport::enviarSiCorresponde($proveedor);
        }

        return redirect()->route('proveedor', QueryRetornoListado::desdeRequest($request, ProveedorListadoFiltros::class))
            ->with('mensaje', 'Proveedor creado con exito');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar(Request $request, $id)
    {
        if ($request->query('vista') === 'consulta') {
            if (! can('editar-proveedor', false) && ! can('listar-proveedor', false) && ! can('actualizar-proveedor', false)) {
                abort(403);
            }
        } else {
            can('editar-proveedor');
        }
        $data = $this->proveedorRepository->findOrFail($id);
        $data->loadMissing(['cuentascontables', 'cuentascontablesme', 'cuentascontablescompra']);

        $referer = $request->header("referer");

        if (strstr($referer, "/public/compras/proveedor"))
            $tipoconsulta = '';
        else
            $tipoconsulta = 'REMOTA';

        $estado_enum = [];
        $this->armaTablasVista($pais_query, $provincia_query, $tipoempresa_query,
            $condicioniva_query, $condicionIIBB_query,
            $retencionganancia_query, $retencioniva_query, $retencionsuss_query,
        	$condicionpago_query, $condicioncompra_query, $condicionentrega_query,
        	$cuentacontable_query, $retieneiva_enum, $retieneganancia_enum, $condicionganancia_enum,
            $retienesuss_enum, $agentepercepcioniva_enum, $agentepercepcionIIBB_enum, 
            $centrocosto_query, $conceptogasto_query,
            $estado_enum, $data->nroinscripcion, $tasaarba, $tasacaba, 
            $formapago_query, $tipocuentacaja_query, $moneda_query, $banco_query, $mediopago_query,
            $tiporetencion_enum, $semaforo_enum, $tiposervicio_proveedor_query, $regimenfacturacion_enum,
            'editar'); 

        $tiposuspensionproveedor_query = $this->tiposuspensionproveedorRepository->all();
        
		$tipoalta = $data->tipoalta;

        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ProveedorListadoFiltros::class);
        $empresa_query = ProveedorListadoFiltros::filtroEmpresaActivo()
            ? app(EmpresaRepositoryInterface::class)->allFiltrado()
            : collect();

        $mostrar_solapa_ingresos = IngresoProveedorVinculoSupport::usuarioPuedeVerSolapa();
        $tickets_ingreso = $mostrar_solapa_ingresos
            ? IngresoProveedorVinculoSupport::ticketsDeProveedor((int) $data->id)
            : collect();
        $url_nuevo_ticket_ingreso = IngresoProveedorVinculoSupport::urlNuevoTicket([
            'proveedor_id' => $data->id,
        ]);

        $mostrar_solapa_salas = EntornoEmpresaSupport::esCrown();
        $sala_query = $mostrar_solapa_salas
            ? ProveedorSalaAnitaSupport::salasParaSelector()
            : collect();

        return view('compras.proveedor.editar', compact('data', 'pais_query', 'provincia_query', 'tipoempresa_query',
			'condicioniva_query', 'condicionIIBB_query',
            'retencionganancia_query', 'retencioniva_query', 'retencionsuss_query',
            'condicionpago_query', 'condicioncompra_query', 'condicionentrega_query',
			'cuentacontable_query', 'retieneiva_enum', 
            'retieneganancia_enum', 'retienesuss_enum', 'condicionganancia_enum',
            'centrocosto_query', 'conceptogasto_query',
            'estado_enum', 'tasaarba', 'tasacaba', 'tipoalta', 'semaforo_enum',
		    'tiposuspensionproveedor_query', 'agentepercepcioniva_enum', 'agentepercepcionIIBB_enum',
            'formapago_query', 'tipocuentacaja_query', 'moneda_query', 'banco_query', 'mediopago_query',
            'tiporetencion_enum', 'tipoconsulta', 'tiposervicio_proveedor_query', 'regimenfacturacion_enum', 'filtrosQuery',
            'empresa_query', 'mostrar_solapa_ingresos', 'tickets_ingreso', 'url_nuevo_ticket_ingreso',
            'mostrar_solapa_salas', 'sala_query'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionProveedor $request, $id)
    {
        can('actualizar-proveedor');

        DB::beginTransaction();
        try
        {
            // Graba proveedor
            $this->proveedorRepository->update($request->all(), $id);

            // Graba exclusion de retenciones
            $this->proveedor_exclusionRepository->update($request->all(), $id);

            // Graba forma de pago
            $this->proveedor_formapagoRepository->update($request->all(), $id);

            // Graba servicios / medidores
            $this->proveedor_servicioRepository->update($request->all(), $id);

            if (EntornoEmpresaSupport::esCrown()) {
                $this->proveedor_salaRepository->update($request->all(), (int) $id);
                $this->proveedor_cm05Repository->update($request->all(), (int) $id);
            }

            // Graba archivos asociados
            $this->proveedor_archivoRepository->update($request, $id);

            // Graba CUIT / CM05 (solapa dedicada)
            $this->proveedor_documento_fiscalRepository->sincronizarDesdeRequest((int) $id, $request);
            if ($request->has('integrantes_presentes')) {
                ProveedorIntegranteSupport::sincronizar((int) $id, (array) $request->input('integrantes', []));
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            Log::warning('proveedor.actualizar.fallo', [
                'proveedor_id' => $id,
                'mensaje' => $e->getMessage(),
            ]);

            return redirect()->back()->withInput()->withErrors(['errores' => $e->getMessage()]);
        }

        return redirect()->route('proveedor', QueryRetornoListado::desdeRequest($request, ProveedorListadoFiltros::class))
            ->with('mensaje', 'Proveedor actualizado con exito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-proveedor');

		$proveedor = $this->proveedorRepository->find($id);

		if ($proveedor)
		{
			$codigo = $proveedor->codigo;
	
        	if ($request->ajax()) {
				$proveedor = $this->proveedorRepository->delete($id);
        		if ($proveedor) {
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

    private function armaTablasVista(&$pais_query, &$provincia_query, &$tipoempresa_query,
        &$condicioniva_query, &$condicionIIBB_query,
        &$retencionganancia_query, &$retencioniva_query, &$retencionsuss_query,
        &$condicionpago_query, &$condicioncompra_query, &$condicionentrega_query,
        &$cuentacontable_query, &$retieneiva_enum, &$retieneganancia_enum, &$condicionganancia_enum,
        &$retienesuss_enum, &$agentepercepcioniva_enum, &$agentepercepcionIIBB_enum,
        &$centrocosto_query, &$conceptogasto_query,
        &$estado_enum, $nroinscripcion, &$tasaarba, &$tasacaba, 
        &$formapago_query, &$tipocuentacaja_query, &$moneda_query, &$banco_query, &$mediopago_query,
        &$tiporetencion_enum, &$semaforo_enum, &$tiposervicio_proveedor_query, &$regimenfacturacion_enum,
        $funcion)
	{
        $pais_query = Pais::orderBy('nombre')->get();
        $provincia_query = Provincia::orderBy('nombre')->get();
        $tipoempresa_query = $this->tipoempresaRepository->all();
        $tiposervicio_proveedor_query = $this->tiposervicio_proveedorRepository->all();
        // Compras: monotributo y exento → letra C (el maestro ventas no se toca).
        $condicioniva_query = CondicionivaLetraComprasSupport::coleccionConLetraCompras(
            Condicioniva::orderBy('nombre')->get()
        );
        $condicionIIBB_query = $this->condicionIIBBRepository->all();
        $retencionganancia_query = $this->retenciongananciaRepository->all();
        $retencioniva_query = $this->retencionivaRepository->all();
        $retencionsuss_query = $this->retencionsussRepository->all();
        $condicionpago_query = $this->condicionpagoRepository->all();
        $condicioncompra_query = $this->condicioncompraRepository->all();
        $condicionentrega_query = $this->condicionentregaRepository->all();
        $centrocosto_query = $this->centrocostoRepository->all();
        $conceptogasto_query = $this->conceptogastoRepository->all();
        $cuentacontable_query = $this->cuentacontableRepository->allPrimeraEmpresa();
        $retieneiva_enum = Proveedor::$enumRetieneiva;
        $retieneganancia_enum = Proveedor::$enumRetieneganancia;
        $condicionganancia_enum = Proveedor::$enumCondicionganancia;
        $retienesuss_enum = Proveedor::$enumRetienesuss;
        $agentepercepcioniva_enum = Proveedor::$enumAgentePercepcioniva;
        $agentepercepcionIIBB_enum = Proveedor::$enumAgentePercepcionIIBB;
        $semaforo_enum = Proveedor::$enumSemaforo;
        $regimenfacturacion_enum = Proveedor::$enumRegimenfacturacion;
        $formapago_query = $this->formapagoRepository->all();
        $tipocuentacaja_query = $this->tipocuentacajaRepository->all();
        $banco_query = $this->bancoRepository->all();
        $mediopago_query = $this->mediopagoRepository->all();
        $moneda_query = Moneda::get();
        
        $tiporetencion_enum = Proveedor_Exclusion::$enumTipoRetencion;
		$estado_enum = Proveedor::$enumEstado;

		if ($funcion == 'editar')
		{
            $fechaHoy = Carbon::now();

			$tasaarba = ProveedorPadronIibbEtiquetaSupport::retencion(
                $this->iibbService->leeTasaRetencion($nroinscripcion, 902, $fechaHoy)
            );
            $tasacaba = ProveedorPadronIibbEtiquetaSupport::retencion(
                $this->iibbService->leeTasaRetencion($nroinscripcion, 901, $fechaHoy)
            );
		}
		else
			$tasaarba = $tasacaba = '';
	}

    // Reporte maestro de proveedores
    public function indexReporteProveedor()
    {
        $proveedor_query = $this->proveedorQuery->all();
        $proveedor_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
        $proveedor_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        $estado_enum = [
            'ACTIVOS' => 'Proveedors activos',
			'SUSPENDIDOS' => 'Proveedors suspendidos',
            'TODOS' => 'Todos los proveedores',
		];
        $tiposuspensionproveedor_query = $this->tiposuspensionproveedorRepository->all();
        $tiposuspensionproveedor_query->prepend((object) ['id'=>'TODOS','nombre'=>'Todos los tipos de suspensión']);
        $vendedor_query = Vendedor::all();
		$vendedor_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
		$vendedor_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        
        return view('compras.repproveedor.crear', compact('proveedor_query', 'estado_enum', 
                                                        'tiposuspensionproveedor_query', 'vendedor_query'));
    }

    public function crearReporteProveedor(Request $request)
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

        return (new ProveedorExport($this->proveedorQuery, $this->tiposuspensionproveedorRepository))
                ->parametros($request->desdeproveedor_id, 
                             $request->hastaproveedor_id, 
                             $request->estado, 
                             $request->tiposuspensionproveedor_id,
                             $request->desdevendedor_id,
                             $request->hastavendedor_id)
                ->download('proveedor.'.$extension);
    }
    
    // Consulta de proveedores (lupa)
    public function consultaProveedor(Request $request)
    {
        $empresaId = null;
        if (ProveedorListadoFiltros::filtroEmpresaActivo() && $request->filled('empresa_id')) {
            $empresaId = (int) $request->input('empresa_id');
        }

        $payload = $this->proveedorQuery->consultaProveedor(
            $request->input('consulta'),
            $empresaId > 0 ? $empresaId : null,
            $request->boolean('incluir_suspendidos'),
            (string) $request->input('modalidad', 'generica')
        );

        return response()->json($payload, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

    /**
     * CBU de pago del proveedor (para modal de elección en OP / IE).
     */
    public function cbusPago(Request $request, int $id)
    {
        $cbus = \App\Support\Compras\ProveedorCbuPagoSupport::listarCbusValidos($id);

        return response()->json([
            'ok' => true,
            'proveedor_id' => $id,
            'cantidad' => count($cbus),
            'requiere_eleccion' => count($cbus) > 1,
            'cbus' => $cbus,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Consulta ARCA en background desde el ABM; suspende el proveedor si los impuestos no son válidos (RI / Monotributo).
     */
    public function validarArcaPadron(Request $request, int $id): JsonResponse
    {
        can('editar-proveedor');

        if (! filter_var(config('arca.padron_validacion_proveedor.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $proveedor = $this->proveedorRepository->find($id);
        if (! $proveedor) {
            return response()->json(['ok' => false, 'message' => 'Proveedor inexistente.'], 404);
        }

        $cuit = preg_replace('/\D+/', '', (string) $proveedor->nroinscripcion);
        if (strlen($cuit) !== 11) {
            return response()->json([
                'ok' => false,
                'message' => 'El proveedor no tiene una CUIT válida (11 dígitos) para consultar ARCA.',
            ], 422);
        }

        $condicionivaId = (int) $request->input('condicioniva_id', $proveedor->condicioniva_id);

        try {
            $data = app(ConstanciaInscripcionService::class)->getPersonaV2($cuit);
            $validacion = ArcaPadronImpuestosClienteValidacion::validar(
                $condicionivaId > 0 ? $condicionivaId : null,
                $data
            );
            $regularizado = \App\Models\Compras\Proveedor::esRegularizado((string) ($proveedor->estado ?? ''));
            $aplicacion = ProveedorPadronArcaSuspensionSupport::aplicar($proveedor, $validacion);
            $suspendido = (bool) ($aplicacion['suspendido'] ?? false);
            $regularizado = $regularizado || (bool) ($aplicacion['regularizado'] ?? false);

            // Regularizado: informa el padrón pero no trata el ABM como error bloqueante.
            $httpOk = $regularizado
                || ! ($validacion['aplica'] ?? false)
                || ($validacion['ok'] ?? false);

            return response()->json([
                'ok' => $httpOk,
                'message' => $validacion['mensaje'] ?? null,
                'data' => $data,
                'validacion' => $validacion,
                'suspendido' => $suspendido,
                'regularizado' => $regularizado,
                'tiposuspension_id' => $aplicacion['tiposuspension_id'] ?? null,
                'tiposuspension_nombre' => $aplicacion['tiposuspension_nombre'] ?? null,
                'estado' => $suspendido
                    ? \App\Models\Compras\Proveedor::ESTADO_SUSPENDIDO
                    : (string) $proveedor->estado,
                'soap' => $data['soap'] ?? null,
            ], $httpOk ? 200 : 422);
        } catch (\Throwable $e) {
            $mensaje = $e->getMessage();
            if (\App\Support\Arca\ArcaPadronConsultaFalloSupport::debeReportar($mensaje)) {
                report($e);
            } else {
                Log::warning('proveedor.padron_arca_fallo', [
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

    /**
     * Consulta WSAPOC (facturas apócrifas) en background desde el ABM; suspende si figura en APOC.
     */
    public function validarArcaApoc(Request $request, int $id): JsonResponse
    {
        can('editar-proveedor');

        $support = app(ProveedorFacturasApocrifasSupport::class);
        if (! $support->habilitadoParaAbm()) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'validacion' => null,
            ]);
        }

        $proveedor = $this->proveedorRepository->find($id);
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
                'tiposuspension_id' => $validacion['tiposuspension_id'] ?? null,
                'estado' => ($validacion['suspendido'] ?? false) ? 'Suspendido' : (string) $proveedor->estado,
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

    public function leeProveedor($proveedor_id)
    {
        // JSON explícito: si no existe, "null" (no body vacío) para que el front no caiga en .fail().
        return response()->json($this->proveedorJsonCompras($this->proveedorRepository->find($proveedor_id)));
    }

    public function leeProveedorPorCodigo(Request $request, $codigo)
    {
        $empresaId = null;
        if (ProveedorListadoFiltros::filtroEmpresaActivo() && $request->filled('empresa_id')) {
            $empresaId = (int) $request->input('empresa_id');
        }

        $proveedor = $this->proveedorRepository->findPorCodigo($codigo, $empresaId > 0 ? $empresaId : null);

        return response()->json($this->proveedorJsonCompras($proveedor));
    }

    /**
     * En compras, monotributo y exento exponen letra C (el maestro ventas no cambia).
     *
     * @return array<string, mixed>|null
     */
    private function proveedorJsonCompras($proveedor): ?array
    {
        if ($proveedor === null) {
            return null;
        }

        $arr = $proveedor->toArray();
        $letra = CondicionivaLetraComprasSupport::letraDesdeId(
            isset($proveedor->condicioniva_id) ? (int) $proveedor->condicioniva_id : null
        );
        $arr['letra'] = $letra;
        // Del exterior = país distinto de Argentina (no hay flag propio). Sus facturas van con letra E.
        $esExterior = ProveedorExteriorSupport::esDelExterior(
            isset($proveedor->pais_id) ? (int) $proveedor->pais_id : null
        );
        $arr['es_exterior'] = $esExterior;
        if ($esExterior === true) {
            $arr['letra'] = $letra = ProveedorExteriorSupport::LETRA_EXTERIOR;
        }
        if (isset($arr['condicionivas']) && is_array($arr['condicionivas'])) {
            $arr['condicionivas']['letra'] = $letra;
        }

        return $arr;
    }    

    public function generarEncuesta($codigoProveedor, $encuesta_id, $origen, $hash)
    {
        $proveedor = $this->proveedorRepository->findPorCodigo($codigoProveedor);

        $encuesta = $this->encuestaRepository->find($encuesta_id);

        if (!$encuesta)
            return redirect()->route('inicio')->with('mensaje', 'Encuesta inexistente')->send();

        return view('compras.proveedor.formencuesta', compact('proveedor', 'encuesta', 'origen'));
    }

    public function guardarEncuesta(Request $request)
    {
		DB::beginTransaction();
		try
		{
            $data = $request->all();

            $data['fecha'] = Carbon::now();
            $proveedor_encuesta = $this->proveedor_encuestaRepository->create($data);

            // Guarda tablas asociadas
            if ($proveedor_encuesta)
                $proveedor_encuesta_pregunta = $this->proveedor_encuesta_preguntaRepository->create($request->all(), $proveedor_encuesta->id);     

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            dd($e->getMessage());
            return ['errores' => $e->getMessage()];
        }
        return redirect()->route('inicio')->with('mensaje', 'Encuesta guardada con éxito')->send();
    }

    public function listarEncuesta(Request $request, $proveedor_id)
    {
        $busqueda = '';
        if (isset($request->busqueda))
            $busqueda = $request->busqueda;

        $encuesta_proveedor = $this->proveedor_encuestaRepository->leePorProveedor($proveedor_id, $busqueda);

        $datas = ['encuesta_proveedor' => $encuesta_proveedor, 'busqueda' => $busqueda, 'id' => $proveedor_id];

        return view('compras.proveedor.indexencuesta', $datas);
    }

    public function listarRequisicion(Request $request, $proveedor_id)
    {
        can('listar-requisicion-proveedor');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $formato = $request->formato;
        $busqueda = $request->busqueda;
        $proveedor = $this->proveedorRepository->find($proveedor_id);

        $urlOrigen = request()->headers->get('referer');

        $nombreproveedor = '';
        $codigoproveedor = '';
        if ($proveedor)
        {
            $nombreproveedor = $proveedor->nombre;
            $codigoproveedor = $proveedor->codigo;
        }

        $requisicion = $this->requisicionService->leeRequisicionPorProveedor($busqueda, $proveedor_id);
        $moneda_query = $this->monedaRepository->all();

        if (!isset($requisicion['requisicion']))
            $requisicion['requisicion'] = [];

        if (!isset($requisicion['item']))
            $requisicion['item'] = [];
        
        $datas = ['requisicion' => $requisicion['requisicion'], 'items' => $requisicion['item'], 'busqueda' => $busqueda, 
                    'id' => $proveedor_id, 'codigoproveedor' => $codigoproveedor, 
                    'nombreproveedor' => $nombreproveedor, 'urlOrigen' => $urlOrigen,
                    'moneda_query' => $moneda_query];

        return view('compras.requisicion.proveedor_index', $datas);
    }

    public function listarOrdenCompra(Request $request, $proveedor_id)
    {
        can('listar-ordencompra-proveedor');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $proveedor = $this->proveedorRepository->find($proveedor_id);
        $codigoproveedor = $proveedor ? (string) $proveedor->codigo : '';

        // Reutiliza el índice paginado/filtrable de OC forzando el filtro por proveedor,
        // así comparte vista, filtros y exportaciones con el listado general.
        $filtros = array_merge(OrdencompraListadoFiltros::filtrosVacios(), [
            'modo' => OrdencompraListadoFiltros::MODO_CAMPO,
            'campo' => 'codigoproveedor',
            'operador' => 'igual',
            'valor' => $codigoproveedor,
            'valor_hasta' => '',
            'busqueda' => $codigoproveedor,
            'empresa_scope' => 'todas',
        ]);

        // Sin restricción por sector: la vista del proveedor muestra todas sus OC.
        $repoOc = app(OrdencompraRepositoryInterface::class);
        $ordencompra = $repoOc->listadoIndex($filtros, null, true);

        return view('compras.ordencompra.index', [
            'ordencompra' => $ordencompra,
            'busqueda' => $codigoproveedor,
            'filtros' => $filtros,
            'filtrosQuery' => OrdencompraListadoFiltros::paraQueryString($filtros),
            'camposFiltro' => OrdencompraListadoFiltros::CAMPOS,
            'estados' => OrdencompraEstados::todos(),
            'sectores' => Sector_Legajocompra::orderBy('nombre')->get(),
            'sectorUsuario' => null,
            'resumen' => $repoOc->resumenIndex($filtros, null),
        ]);
    }    

    public function listarCuentaCorriente(Request $request, $proveedor_id)
    {
        can('listar-cuentacorriente-proveedor');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $formato = $request->formato;
        $filtros = $this->resolverFiltrosCuentaCorriente($request);
        $busqueda = (string) ($filtros['busqueda'] ?? '');
        $modoVista = ProveedorCuentacorrientePreferenciasUsuario::resolverModoVista($request->input('modo_vista'));
        $monedaId = ProveedorCuentacorrientePreferenciasUsuario::resolverMonedaId(
            $request->input('moneda_id'),
            $request->has('moneda_id'),
        );
        $expresion = ProveedorCuentacorrientePreferenciasUsuario::resolverExpresion(
            $request->input('expresion'),
            $request->has('expresion'),
        );
        $filtros['moneda_id'] = $monedaId;
        $filtrosQuery = array_merge(
            ProveedorCuentacorrienteListadoFiltros::paraQueryString($filtros),
            ['modo_vista' => $modoVista, 'expresion' => $expresion],
            $request->only(['origen', 'vista'])
        );

        if ($request->has('modo_vista')) {
            ProveedorCuentacorrientePreferenciasUsuario::persistirModoVista($modoVista);
        }
        if ($request->has('moneda_id')) {
            ProveedorCuentacorrientePreferenciasUsuario::persistirMonedaId($monedaId);
        }
        if ($request->has('expresion')) {
            ProveedorCuentacorrientePreferenciasUsuario::persistirExpresion($expresion);
        }

        $proveedor = $this->proveedorRepository->find($proveedor_id);

        $urlOrigen = request()->headers->get('referer');

        $nombreproveedor = '';
        $codigoproveedor = '';
        $leyendaProveedor = '';
        if ($proveedor) {
            $nombreproveedor = $proveedor->nombre;
            $codigoproveedor = $proveedor->codigo;
            $leyendaProveedor = ProveedorLeyendaCuentaCorrienteSupport::texto($proveedor->leyenda ?? null);
        }

        $saldosPorMoneda = $this->proveedor_cuentacorrienteRepository->calcularSaldosYDeudasPorMoneda((int) $proveedor_id, $filtros);
        $equivalentePesos = $this->proveedor_cuentacorrienteRepository->calcularEquivalentePesos((int) $proveedor_id, $filtros);
        $mostrarSaldoCorrido = CuentacorrienteSaldosPorMoneda::mostrarSaldoCorrido($monedaId, $saldosPorMoneda);

        switch ($formato) {
        case 'PDF':
            if ($modoVista === ProveedorCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
                $cuentacorriente = $this->proveedor_cuentacorrienteRepository->listarDeudaProveedor($busqueda, $proveedor_id, false, $filtros);
            } else {
                $cuentacorriente = $this->proveedor_cuentacorrienteRepository->listarCuentaCorriente($busqueda, $proveedor_id, false, $filtros);
            }

            $view = \View::make('compras.cuentacorriente.listado', compact(
                'cuentacorriente',
                'nombreproveedor',
                'codigoproveedor',
                'leyendaProveedor',
                'modoVista',
                'saldosPorMoneda',
                'equivalentePesos',
                'monedaId',
                'expresion',
                'mostrarSaldoCorrido',
            ))->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_cuentacorriente_proveedor';

            $pdf = \App::make('dompdf.wrapper');
            $pdf->setPaper('legal', 'landscape');
            $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

            return response()->download($path.'/'.$nombre_pdf.'.pdf');
            break;

        case 'EXCEL':
            return (new ProveedorCuentacorrienteListadoExport($this->proveedor_cuentacorrienteRepository))
                ->parametros($busqueda, (int) $proveedor_id, $modoVista, $nombreproveedor, $saldosPorMoneda, $monedaId, false, $filtros, $expresion, $equivalentePesos, $codigoproveedor, $leyendaProveedor)
                ->download('cuentacorriente_proveedor.xlsx');
            break;

        case 'CSV':
            return (new ProveedorCuentacorrienteListadoExport($this->proveedor_cuentacorrienteRepository))
                ->parametros($busqueda, (int) $proveedor_id, $modoVista, $nombreproveedor, $saldosPorMoneda, $monedaId, true, $filtros, $expresion, $equivalentePesos, $codigoproveedor, $leyendaProveedor)
                ->download('cuentacorriente_proveedor.csv', \Maatwebsite\Excel\Excel::CSV);
            break;

        default:
            if ($modoVista === ProveedorCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
                $cuentacorriente = $this->proveedor_cuentacorrienteRepository->listarDeudaProveedor($busqueda, $proveedor_id, true, $filtros);
                $saldosAnterioresPorMoneda = [];
                $saldoAnteriorPesos = 0.0;
            } else {
                $cuentacorriente = $this->proveedor_cuentacorrienteRepository->listarCuentaCorriente($busqueda, $proveedor_id, true, $filtros);
                $primerRegistro = $cuentacorriente->first();
                $saldosAnterioresPorMoneda = $this->proveedor_cuentacorrienteRepository->saldosAnterioresPorMoneda(
                    (int) $proveedor_id,
                    $primerRegistro,
                    $filtros,
                );
                $saldoAnteriorPesos = $this->proveedor_cuentacorrienteRepository->saldoAnteriorPaginaEnPesos(
                    (int) $proveedor_id,
                    $primerRegistro,
                    $filtros,
                );
            }

            $moneda_query = $this->monedaRepository->all();

            $datas = [
                'cuentacorriente' => $cuentacorriente,
                'busqueda' => $busqueda,
                'id' => $proveedor_id,
                'nombreproveedor' => $nombreproveedor,
                'codigoproveedor' => $codigoproveedor,
                'leyendaProveedor' => $leyendaProveedor,
                'urlOrigen' => $urlOrigen,
                'moneda_query' => $moneda_query,
                'modoVista' => $modoVista,
                'saldosPorMoneda' => $saldosPorMoneda,
                'equivalentePesos' => $equivalentePesos,
                'monedaId' => $monedaId,
                'expresion' => $expresion,
                'mostrarSaldoCorrido' => $mostrarSaldoCorrido,
                'saldosAnterioresPorMoneda' => $saldosAnterioresPorMoneda ?? [],
                'saldoAnteriorPesos' => $saldoAnteriorPesos ?? 0.0,
                'filtros' => $filtros,
                'filtrosQuery' => $filtrosQuery,
                'camposFiltro' => ProveedorCuentacorrienteListadoFiltros::CAMPOS,
                'empresa_query' => $this->empresaRepository->allFiltrado(),
            ];

            return view('compras.cuentacorriente.index', $datas);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolverFiltrosCuentaCorriente(Request $request, ?string $busquedaRuta = null): array
    {
        $empresaDefault = optional($this->empresaRepository->allFiltrado()->first())->id;

        return ProveedorCuentacorrienteListadoFiltros::resolverDesdeRequest(
            $request,
            $busquedaRuta,
            $empresaDefault ? (int) $empresaDefault : null
        );
    }

    public function editarCuentaCorriente(Request $request, $cuentacorriente_id)
    {
        can('listar-cuentacorriente-proveedor');

        $cuentacorriente = $this->proveedor_cuentacorrienteRepository->find($cuentacorriente_id);

        $params = [];
        if ($request->boolean('embed')) {
            $params['embed'] = 1;
        }

        // OP primero: en imports Anita el crédito puede tener también factura linkeada.
        if ((int) ($cuentacorriente->pagoproveedor_id ?? 0) > 0) {
            return redirect()->route('editar_pagoproveedor', array_merge([
                'id' => (int) $cuentacorriente->pagoproveedor_id,
            ], $params));
        }

        if ((int) ($cuentacorriente->comprobante_proveedor_id ?? 0) > 0) {
            return redirect()->route('editar_comprobante_proveedor', array_merge([
                'id' => (int) $cuentacorriente->comprobante_proveedor_id,
            ], $params));
        }

        return 'No encontro movimiento a editar';
    }

    public function leerCuentaCorrienteAplicacion($proveedor_cuentacorriente_id)
    {
        return $this->proveedor_cuentacorrienteRepository->consultarAplicacion($proveedor_cuentacorriente_id);
    }
}

