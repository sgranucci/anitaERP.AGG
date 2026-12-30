<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionCobranza;
use App\Repositories\Caja\CobranzaRepositoryInterface;
use App\Repositories\Caja\Tipotransaccion_CajaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Caja\CajaRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\Retencion_CobranzaRepositoryInterface;
use App\Services\Caja\CobranzaAnularRevertirService;
use App\Services\Caja\CobranzaService;
use App\Queries\Caja\CobranzaQueryInterface;
use App\Exports\Caja\CobranzaExport;
use App\Support\Caja\CobranzaDeudaAnitaSyncSupport;
use App\Support\Caja\CobranzaListadoColumnas;
use App\Support\Caja\CobranzaListadoFiltros;
use App\Support\Caja\CobranzaListadoPreferenciasUsuario;
use App\Support\Caja\CobranzaListadoVisual;
use App\Support\Caja\CobranzaOrigenFerliSupport;
use App\Support\Caja\CobranzaPromedioPagoSupport;
use App\Support\Caja\CobranzaRepartoPreferenciasUsuario;
use App\Support\Caja\CobranzaTiposObligatoriosSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Models\Ventas\Transporte;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Exception;
use RuntimeException;
use DB;

class CobranzaController extends Controller
{
    private const SESSION_FILTROS_LISTADO = 'cobranza_listado_filtros';

    private $cobranzaRepository;
    private $caja_movimiento_cuentacajaRepository;
    private $caja_movimiento_estadoRepository;
    private $caja_movimiento_archivoRepository;
    private $retencion_cobranzaRepository;
    private $tipotransaccion_cajaRepository;
    private $cuentacajaRepository;
    private $monedaRepository;
    private $empresaRepository;
    private $cuentacontableRepository;
    private $centrocostoRepository;
    private $cobranzaQuery;
    private $cobranzaService;
    private $cajaRepository;
    private $chequeRepository;
    private $cobranza_estadoRepository;
    private $cobranza_archivoRepository;
    private $cobranza_comprobanteRepository;
    private $cobranzaAnularRevertirService;

	public function __construct(CobranzaRepositoryInterface $cobranzarepository,
                                Retencion_CobranzaRepositoryInterface $retencion_cobranzaRepository,
                                Tipotransaccion_CajaRepositoryInterface $tipotransaccion_cajarepository,
                                CuentacajaRepositoryInterface $cuentacajarepository,
                                MonedaRepositoryInterface $monedarepository,
                                EmpresaRepositoryInterface $empresarepository,
                                CuentacontableRepositoryInterface $cuentacontablerepository,
                                CentroCostoRepositoryInterface $centrocostorepository,
                                CobranzaQueryInterface $cobranzaquery,
                                CobranzaService $cobranzaservice,
                                CajaRepositoryInterface $cajarepository,
                                CobranzaAnularRevertirService $cobranzaAnularRevertirService,
                                )
    {
        $this->cobranzaRepository = $cobranzarepository;
        $this->retencion_cobranzaRepository = $retencion_cobranzaRepository;
        $this->tipotransaccion_cajaRepository = $tipotransaccion_cajarepository;
        $this->cuentacajaRepository = $cuentacajarepository;
        $this->monedaRepository = $monedarepository;
        $this->empresaRepository = $empresarepository;
        $this->cuentacontableRepository = $cuentacontablerepository;
        $this->centrocostoRepository = $centrocostorepository;
        $this->cobranzaQuery = $cobranzaquery;
        $this->cobranzaService = $cobranzaservice;
        $this->cajaRepository = $cajarepository;
        $this->cobranzaAnularRevertirService = $cobranzaAnularRevertirService;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-cobranza');

        if (! $this->requestTraeFiltrosListado($request)) {
            $guardados = $this->filtrosListadoGuardados();
            if ($guardados !== []) {
                $redirect = redirect()->route('cobranza', $guardados);
                if (session()->has('mensaje')) {
                    $redirect->with('mensaje', session('mensaje'));
                }

                return $redirect;
            }
        }
		
        $hayMovimientosCobranza = $this->cobranzaQuery->first();

		if (!$hayMovimientosCobranza)
			$this->cobranzaRepository->sincronizarConAnita();

        $filtros = $this->filtrosListado($request);
        // Workbench siempre activo: misma visión por defecto (columnas clásicas),
        // con mover/ocultar/vistas disponibles sin modo paralelo.
        $wbActivo = true;
        $usuarioId = auth()->id() ? (int) auth()->id() : null;

        [$vistaActiva, $forzarEstandar] = $this->resolverVistaActiva($request, $usuarioId);
        $vistaJson = ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null;
        $wbFiltros = $this->resolverFiltrosWorkbench($request, $vistaActiva);

        $base = [
            'busqueda' => $filtros['busqueda'],
            'fecha_desde' => $filtros['fecha_desde'],
            'fecha_hasta' => $filtros['fecha_hasta'],
            'qbe' => $wbFiltros['qbe'],
            'sort' => $wbFiltros['sort'],
            'agrupar' => $wbFiltros['agrupar'],
        ];
        $visual = ListadoVisualSupport::aplicarPedido($base, $request, $vistaJson, CobranzaListadoVisual::campos());

        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, ['qbe' => $wbFiltros['qbe']]);
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, $wbFiltros['sort'], $wbFiltros['agrupar']);
        }

        $extra = $this->extraListado($filtros, $wbFiltros['sort']);

        $filtrosQuery = array_merge($filtros['query'], ListadoVisualSupport::paraQueryString($visual));
        unset($filtrosQuery['wb'], $filtrosQuery['vista_id'], $filtrosQuery['vista_estandar']);

        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = CobranzaListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = CobranzaListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);

        $filtrosQuery = array_merge(
            $filtrosQuery,
            ListadoQbeSupport::paraQueryString($wbFiltros['qbe']),
            ListadoOrdenamientoSupport::paraQueryString($wbFiltros['sort']),
            ListadoAgrupacionSupport::paraQueryString($wbFiltros['agrupar'])
        );
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        if ($request->boolean('quitar_orden')) {
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, [], $wbFiltros['agrupar']);
            }
            $qsSinOrden = $filtrosQuery;
            unset($qsSinOrden['sort']);

            return redirect()
                ->route('cobranza', $qsSinOrden)
                ->with('mensaje', 'Se quitó el orden de la grilla.');
        }

        $cobranza = $this->cobranzaQuery->leeCobranza(
            $filtros['busqueda'],
            0,
            true,
            $filtros['fecha_desde'],
            $filtros['fecha_hasta'],
            is_array($visual['qbe'] ?? null) ? $visual['qbe'] : null,
            $filtros['origen'],
            $extra,
        );
        $qbeVisual = is_array($visual['qbe'] ?? null) ? $visual['qbe'] : null;
        $totalesPorReparto = CobranzaListadoFiltros::esOrdenReparto($extra)
            ? $this->cobranzaQuery->totalesIndexPorReparto(
                $filtros['busqueda'],
                $filtros['fecha_desde'],
                $filtros['fecha_hasta'],
                $qbeVisual,
                $filtros['origen'],
                $extra
            )
            : collect();
        $totalesRango = CobranzaListadoFiltros::esOrdenReparto($extra)
            ? $this->cobranzaQuery->totalesIndexRango(
                $filtros['busqueda'],
                $filtros['fecha_desde'],
                $filtros['fecha_hasta'],
                $qbeVisual,
                $filtros['origen'],
                $extra
            )
            : null;
        $this->recordarFiltrosListado($request, $filtrosQuery);
        $etiquetas = [];
        foreach (CobranzaListadoVisual::campos() as $key => $meta) {
            $etiquetas[$key] = $meta['label'];
        }
        $graficoSeries = ListadoVisualSupport::seriesDeConsulta(
            $visual,
            CobranzaListadoVisual::campos(),
            $etiquetas,
            fn (array $para): array => $this->cobranzaQuery->cortes($para + [
                'busqueda' => $filtros['busqueda'],
                'fecha_desde' => $filtros['fecha_desde'],
                'fecha_hasta' => $filtros['fecha_hasta'],
                'origen' => $filtros['origen'],
            ] + $extra)
        );

        $filtrosVista = array_merge($filtros, $visual, [
            'empresa_scope' => $filtros['empresa_scope'],
            'empresa_id' => $filtros['empresa_id'],
            'estado' => $filtros['estado'],
            'filtro_reparto' => $filtros['filtro_reparto'] ?? '',
            'orden' => $filtros['orden'] ?? CobranzaListadoFiltros::ORDEN_ID,
            'qbe' => $wbFiltros['qbe'],
            'sort' => $wbFiltros['sort'],
            'agrupar' => $wbFiltros['agrupar'],
        ]);

        $catalogo = CobranzaListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(CobranzaListadoColumnas::RECURSO, $catalogo);
        $etiquetasColumnas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);
        $camposFiltro = CobranzaListadoFiltros::camposQbe();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetasColumnas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }
        $camposOrdenables = CobranzaListadoFiltros::camposOrdenables();

        return view('caja.cobranza.index', [
            'avisoTiposObligatorios' => CobranzaTiposObligatoriosSupport::mensaje(),
            'cobranza' => $cobranza,
            'totalesPorReparto' => $totalesPorReparto,
            'totalesRango' => $totalesRango,
            'busqueda' => $filtros['busqueda'],
            'fechaDesde' => $filtros['fecha_desde'],
            'fechaHasta' => $filtros['fecha_hasta'],
            'origen' => $filtros['origen'],
            'muestraFiltroOrigen' => CobranzaOrigenFerliSupport::aplica(),
            'filtrosQuery' => $filtrosQuery,
            'filtros' => $filtrosVista,
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'wbActivo' => true,
            'graficoSeries' => $graficoSeries,
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
            'vistaActiva' => $vistaActiva,
            'vistasListado' => ListadoVistaSupport::listarParaUsuario(CobranzaListadoColumnas::RECURSO, $usuarioId),
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetasColumnas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
            'camposFiltro' => $camposFiltro,
            'camposOrdenables' => $camposOrdenables,
            'camposOrdenablesThead' => $camposOrdenables,
            'ordenActual' => $wbFiltros['sort'],
            'ordenActualThead' => $wbFiltros['sort'],
            'retornoListadoQuery' => \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery),
            'rolesVista' => ListadoVisualSupport::rolesParaInstalacion(),
        ]);
    }

    /**
     * Vista guardada del workbench: la pedida por vista_id o, si no hay pedido
     * explícito (ni QBE/orden/agrupación), la default del usuario / del rol.
     *
     * @return array{0: ?\App\Models\Listado\ListadoVista, 1: bool}
     */
    private function resolverVistaActiva(Request $request, ?int $usuarioId): array
    {
        $vistaActiva = null;
        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                CobranzaListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('qbe')
            && ! $request->has('sort')
            && ! $request->has('group')
            && ! $request->boolean('aplicar_qbe')
            && ! $request->boolean('quitar_qbe')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(CobranzaListadoColumnas::RECURSO, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol(CobranzaListadoColumnas::RECURSO, (int) session('rol_id'));
        }

        return [$vistaActiva, $forzarEstandar];
    }

    /**
     * QBE / orden / agrupación del workbench: lo que vino en el request manda;
     * si no vino nada, aplica lo guardado en la vista.
     *
     * @return array{qbe: array<string, mixed>, sort: list<array{campo: string, dir: string}>, agrupar: list<string>}
     */
    private function resolverFiltrosWorkbench(Request $request, ?\App\Models\Listado\ListadoVista $vista = null): array
    {
        $desdeRequest = CobranzaListadoFiltros::resolverDesdeRequest($request, null);
        $qbe = $desdeRequest['qbe'];
        $sort = $desdeRequest['sort'];
        $agrupar = $desdeRequest['agrupar'];

        $json = ($vista && is_array($vista->filtros_json)) ? $vista->filtros_json : null;
        if ($json !== null) {
            if (! $request->exists('qbe') && ! ListadoVistaSupport::envioQbeDeVista($request)) {
                $qbe = CobranzaListadoFiltros::normalizarQbe($json['qbe'] ?? []);
            }
            if (! $request->exists('sort')) {
                $sort = ListadoOrdenamientoSupport::normalizar(
                    $json['sort'] ?? $json['orden'] ?? [],
                    CobranzaListadoFiltros::camposOrdenables()
                );
            }
            if (! $request->exists('group')) {
                $agrupar = ListadoAgrupacionSupport::normalizar(
                    $json['agrupar'] ?? [],
                    CobranzaListadoFiltros::camposOrdenables()
                );
            }
        }

        if ($request->boolean('quitar_qbe')) {
            $qbe = ListadoQbeSupport::vacio();
        }
        if ($request->boolean('quitar_orden')) {
            $sort = [];
        }

        return [
            'qbe' => $qbe,
            'sort' => $sort,
            'agrupar' => $agrupar,
        ];
    }

    /**
     * Filtros "externos" (empresa / estado) + orden para CobranzaQuery::leeCobranza.
     *
     * @param  array<string, mixed>  $filtros
     * @param  list<array{campo: string, dir: string}>  $sort
     * @return array<string, mixed>
     */
    private function extraListado(array $filtros, array $sort = []): array
    {
        return [
            'empresa_id' => $filtros['empresa_id'],
            'empresa_scope' => $filtros['empresa_scope'],
            'estado' => $filtros['estado'],
            'filtro_reparto' => $filtros['filtro_reparto'] ?? '',
            'orden' => $filtros['orden'] ?? CobranzaListadoFiltros::ORDEN_ID,
            'sort' => $sort,
        ];
    }

    /**
     * Filtros completos del workbench (base + QBE/orden/agrupación del request) para
     * preview, guardar vista, columnas y etiquetas.
     *
     * @return array<string, mixed>
     */
    private function filtrosWorkbenchDesdeRequest(Request $request): array
    {
        $filtros = $this->filtrosListado($request);
        $wb = $this->resolverFiltrosWorkbench($request);

        return array_merge($filtros, $wb);
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-cobranza');

        $filtros = $this->filtrosWorkbenchDesdeRequest($request);
        $layout = CobranzaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            CobranzaListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            CobranzaListadoFiltros::camposOrdenables()
        );

        // Muestra: primera página (10) de leeCobranza; el total sale del paginador.
        $page = $this->cobranzaQuery->leeCobranza(
            $filtros['busqueda'],
            0,
            true,
            $filtros['fecha_desde'],
            $filtros['fecha_hasta'],
            is_array($filtros['qbe'] ?? null) ? $filtros['qbe'] : null,
            $filtros['origen'],
            $this->extraListado($filtros, $orden),
        );
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => CobranzaListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            ['activo' => false]
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-cobranza');

        $filtros = $this->filtrosWorkbenchDesdeRequest($request);
        $graficosVista = ListadoLienzoSupport::normalizar(
            $request->input('graficos'),
            $request->input('grafico'),
            $request->exists('graficos'),
            CobranzaListadoVisual::campos()
        );
        $layout = CobranzaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            CobranzaListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? [])) ? 'qbe' : 'todos',
                'qbe' => $filtros['qbe'] ?? [],
                'sort' => $orden,
                'orden' => $orden,
                'agrupar' => $filtros['agrupar'] ?? [],
                'grafico' => ListadoLienzoSupport::primero($graficosVista),
                'graficos' => $graficosVista,
                'formato' => ListadoVisualSupport::normalizarFormato($request->input('formato'), CobranzaListadoVisual::campos()),
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('cobranza', CobranzaListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, CobranzaListadoColumnas::RECURSO);
        $qs = CobranzaListadoFiltros::paraQueryString($filtros);
        $qs['wb'] = 1;
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('cobranza', $qs)
            ->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-cobranza');
        $ok = ListadoVistaSupport::eliminar($id, CobranzaListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('cobranza', ['wb' => 1, 'vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-cobranza');
        $layout = CobranzaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, CobranzaListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            CobranzaListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = $this->filtrosWorkbenchDesdeRequest($request);
        $qs = CobranzaListadoFiltros::paraQueryString($filtros);
        $qs['wb'] = 1;
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('cobranza', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-cobranza');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            CobranzaListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(CobranzaListadoColumnas::catalogoActivo())
        );

        $qs = CobranzaListadoFiltros::paraQueryString($this->filtrosWorkbenchDesdeRequest($request));
        $qs['wb'] = 1;

        return redirect()->route('cobranza', $qs)->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-cobranza'); 

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->filtrosListado($request, $busqueda);
        // Empresa / estado siempre; QBE y orden del workbench solo si la exportación viene de la grilla avanzada.
        $extra = $this->extraListado($filtros);
        if ($filtros['wb']) {
            $wbFiltros = $this->resolverFiltrosWorkbench($request);
            $extra['sort'] = $wbFiltros['sort'];
            if (ListadoQbeSupport::tieneCriterios($wbFiltros['qbe'])) {
                $extra['qbe'] = $wbFiltros['qbe'];
            }
        }
        $subtitulo = CobranzaPromedioPagoSupport::subtituloListado(
            $filtros['busqueda'],
            $filtros['fecha_desde'],
            $filtros['fecha_hasta'],
        );
        if ($filtros['origen'] !== '') {
            $subtitulo .= ' · Origen: '.CobranzaOrigenFerliSupport::etiqueta($filtros['origen']);
        }

        switch($formato)
        {
        case 'PDF':
            $cobranza = $this->cobranzaQuery->leeCobranza(
                $filtros['busqueda'],
                0,
                false,
                $filtros['fecha_desde'],
                $filtros['fecha_hasta'],
                null,
                $filtros['origen'],
                $extra,
            );

            $view = \View::make('caja.cobranza.listado', compact('cobranza', 'subtitulo'))
                        ->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_cobranza';
            DompdfListadoSupport::guardarLegalLandscape($view, $path.'/'.$nombre_pdf.'.pdf', [
                'titulo_corto' => 'Cobranzas',
            ]);

            return response()->download($path.'/'.$nombre_pdf.'.pdf');

        case 'EXCEL':
            return (new CobranzaExport($this->cobranzaQuery))
                        ->parametros($filtros['busqueda'], $filtros['fecha_desde'], $filtros['fecha_hasta'], $subtitulo, $filtros['origen'])
                        ->filtrosExtra($extra)
                        ->download('cobranza.xlsx');

        case 'CSV':
            return (new CobranzaExport($this->cobranzaQuery))
                        ->parametros($filtros['busqueda'], $filtros['fecha_desde'], $filtros['fecha_hasta'], $subtitulo, $filtros['origen'])
                        ->filtrosExtra($extra)
                        ->download('cobranza.csv', \Maatwebsite\Excel\Excel::CSV);
        }   

        return redirect()->route('cobranza', $filtros['query']);
    }

    /**
     * @return array{busqueda: string, fecha_desde: ?string, fecha_hasta: ?string, origen: string, empresa_id: ?int, empresa_scope: string, estado: string, wb: bool, vista_id: ?int, query: array<string, mixed>}
     */
    private function filtrosListado(Request $request, $busquedaRuta = null): array
    {
        $busqueda = $request->input('busqueda', $busquedaRuta);
        $busqueda = is_string($busqueda) ? trim($busqueda) : '';
        // Búsqueda rápida del workbench: el texto del buscador pisa al hidden "busqueda".
        if ($request->boolean('filtro_busqueda_rapida')) {
            $busqueda = trim((string) $request->input('filtro_valor', ''));
        }
        $fechaDesde = $this->fechaFiltro($request->input('fecha_desde'));
        $fechaHasta = $this->fechaFiltro($request->input('fecha_hasta'));
        if ($fechaDesde && $fechaHasta && $fechaDesde > $fechaHasta) {
            [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
        }
        $origen = CobranzaOrigenFerliSupport::normalizar($request->input('origen'));

        // Por defecto TODAS las empresas (no cambia lo que se veía antes de los chips).
        [$empresaId, $empresaScope] = CobranzaListadoFiltros::resolverEmpresaExterna($request, null);
        $estado = CobranzaListadoFiltros::normalizarEstado((string) $request->input('estado', ''));
        $filtroReparto = CobranzaListadoFiltros::muestraFiltroReparto()
            ? trim((string) $request->input('filtro_reparto', ''))
            : '';
        $orden = CobranzaListadoFiltros::muestraFiltroReparto()
            ? CobranzaListadoFiltros::normalizarOrden($request->input('filtro_orden', $request->input('orden')))
            : CobranzaListadoFiltros::ORDEN_ID;
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : null;
        if ($vistaId !== null && $vistaId <= 0) {
            $vistaId = null;
        }
        $wb = $request->boolean('wb') || $vistaId !== null;

        $query = array_filter([
            'busqueda' => $busqueda,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'origen' => $origen,
        ], static fn ($valor) => $valor !== null && $valor !== '');

        // Empresa solo si se eligió explícitamente (el default "todas" no ensucia la URL).
        if ($request->boolean('empresa_todas') || $request->filled('empresa_id') || $request->input('empresa_scope') === 'todas') {
            $query = array_merge($query, CobranzaListadoFiltros::paraQueryString([
                'empresa_id' => $empresaId,
                'empresa_scope' => $empresaScope,
            ]));
        }
        $query = array_merge($query, CobranzaListadoFiltros::paraQueryString([
            'estado' => $estado,
            'filtro_reparto' => $filtroReparto,
            'orden' => $orden,
        ]));
        if ($wb) {
            $query['wb'] = 1;
        }
        if ($vistaId !== null) {
            $query['vista_id'] = $vistaId;
        }

        return [
            'busqueda' => $busqueda,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'origen' => $origen,
            'empresa_id' => $empresaId,
            'empresa_scope' => $empresaScope,
            'estado' => $estado,
            'filtro_reparto' => $filtroReparto,
            'orden' => $orden,
            'wb' => $wb,
            'vista_id' => $vistaId,
            'query' => $query,
        ];
    }

    /**
     * El menú abre el index sin query. Si hay una elección previa (fechas, texto,
     * gráfico y, en Ferli, Locales / Administración), se vuelve a esa URL.
     */
    private function requestTraeFiltrosListado(Request $request): bool
    {
        foreach ([
            'busqueda',
            'fecha_desde',
            'fecha_hasta',
            'origen',
            'empresa_id',
            'empresa_todas',
            'estado',
            'filtro_reparto',
            'filtro_orden',
            'orden',
            'wb',
            'vista_id',
            'columnas',
            'qbe',
            'sort',
            'group',
            'vista_estandar',
            'grafico',
            'graficos',
            'grafico_off',
            'formato',
            'grafico_click',
            'grafico_click_dimension',
        ] as $key) {
            if ($request->query->has($key)) {
                return true;
            }
        }

        return (int) $request->query('page', 0) > 1;
    }

    /**
     * @param  array<string, mixed>  $filtrosQuery
     */
    private function recordarFiltrosListado(Request $request, array $filtrosQuery): void
    {
        if (! $this->requestTraeFiltrosListado($request)) {
            return;
        }

        $page = (int) $request->query('page', 0);
        if ($page > 1) {
            $filtrosQuery['page'] = $page;
        }

        if ($this->filtrosListadoSinCriterio($filtrosQuery)) {
            ListadoFiltrosMemoriaSupport::olvidar(self::SESSION_FILTROS_LISTADO);

            return;
        }

        ListadoFiltrosMemoriaSupport::persistir(self::SESSION_FILTROS_LISTADO, $filtrosQuery);
    }

    /**
     * @return array<string, mixed>
     */
    private function filtrosListadoGuardados(): array
    {
        $guardados = ListadoFiltrosMemoriaSupport::restaurar(self::SESSION_FILTROS_LISTADO);
        if (! is_array($guardados)) {
            return [];
        }

        $limpio = [];
        foreach (['busqueda', 'fecha_desde', 'fecha_hasta', 'grafico_click', 'grafico_click_dimension'] as $key) {
            if (! isset($guardados[$key]) || ! is_scalar($guardados[$key])) {
                continue;
            }
            $valor = trim((string) $guardados[$key]);
            if ($valor !== '') {
                $limpio[$key] = $valor;
            }
        }

        $origen = CobranzaOrigenFerliSupport::normalizar($guardados['origen'] ?? '');
        if ($origen !== '') {
            $limpio['origen'] = $origen;
        }

        // Empresa / estado / workbench (solo escalares; QBE, orden y columnas no se recuerdan).
        if (! empty($guardados['empresa_todas'])) {
            $limpio['empresa_todas'] = 1;
        } elseif (isset($guardados['empresa_id']) && is_scalar($guardados['empresa_id']) && (int) $guardados['empresa_id'] > 0) {
            $limpio['empresa_id'] = (int) $guardados['empresa_id'];
        }
        $estado = CobranzaListadoFiltros::normalizarEstado(is_scalar($guardados['estado'] ?? null) ? (string) $guardados['estado'] : '');
        if ($estado !== '') {
            $limpio['estado'] = $estado;
        }
        if (CobranzaListadoFiltros::muestraFiltroReparto()) {
            if (isset($guardados['filtro_reparto']) && is_scalar($guardados['filtro_reparto'])) {
                $reparto = trim((string) $guardados['filtro_reparto']);
                if ($reparto !== '') {
                    $limpio['filtro_reparto'] = $reparto;
                }
            }
            $ordenGuardado = CobranzaListadoFiltros::normalizarOrden(
                $guardados['filtro_orden'] ?? $guardados['orden'] ?? null
            );
            if ($ordenGuardado === CobranzaListadoFiltros::ORDEN_REPARTO) {
                $limpio['filtro_orden'] = CobranzaListadoFiltros::ORDEN_REPARTO;
            }
        }
        if (! empty($guardados['wb'])) {
            $limpio['wb'] = 1;
        }
        if (isset($guardados['vista_id']) && is_scalar($guardados['vista_id']) && (int) $guardados['vista_id'] > 0) {
            $limpio['vista_id'] = (int) $guardados['vista_id'];
        }
        if (! empty($guardados['vista_estandar']) && ! isset($limpio['vista_id'])) {
            $limpio['vista_estandar'] = 1;
        }

        foreach (['grafico', 'graficos', 'formato'] as $key) {
            if (isset($guardados[$key]) && is_array($guardados[$key]) && $guardados[$key] !== []) {
                $limpio[$key] = $guardados[$key];
            }
        }

        if (! empty($guardados['grafico_off']) && ! isset($limpio['graficos']) && ! isset($limpio['grafico'])) {
            $limpio['grafico_off'] = 1;
        }

        $page = (int) ($guardados['page'] ?? 0);
        if ($page > 1) {
            $limpio['page'] = $page;
        }

        return $this->filtrosListadoSinCriterio($limpio) ? [] : $limpio;
    }

    /**
     * @param  array<string, mixed>  $filtrosQuery
     */
    private function filtrosListadoSinCriterio(array $filtrosQuery): bool
    {
        if ($filtrosQuery === []) {
            return true;
        }

        $claves = array_keys($filtrosQuery);

        return $claves === ['grafico_off'];
    }

    private function fechaFiltro($valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        try {
            return Carbon::parse($valor)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear($venta_id = null, $caja_id = null)
    {
        can('crear-cobranza');

        if (CobranzaTiposObligatoriosSupport::faltantes() !== []) {
            // El listado muestra el aviso con el tipo que falta.
            return redirect()->route('cobranza');
        }

        $tipotransaccion_caja_query = $this->tipotransaccion_cajaRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $centrocosto_query = $this->centrocostoRepository->all();
        $retencion_cobranza_query = $this->retencion_cobranzaRepository->all();

        $referer = request()->headers->get('referer');

        // Extrae la orden de venta del referer para actualizar al grabar la cobranza
        $ordenventa_id = 0;
        if (str_contains($referer, 'ordenventa'))
        {
            $posicion = strrpos($referer, 'ordenventa');

            if ($posicion !== false) {
                // Corta desde esa posición hasta el final
                $resultado = substr($referer, $posicion);
                if ($resultado && preg_match('/(\d+)/', $resultado, $matches)) {
                    $ordenventa_id = $matches[1]; // "123"
                }
            }
        }

        $nombreCaja = '';
        $origen = 'cobranza';
        if (isset($caja_id))
        {
            $caja = $this->cajaRepository->find($caja_id);

            if ($caja)
                $nombreCaja = $caja->nombre;

            $origen = 'movimientocaja';
        }
        if ($ordenventa_id > 0)
            $origen = 'ordenventa';
        
        $tipotransaccion_caja_id = session('tipotransaccioncobranza_caja_id');
        $empresa_id = session('empresa_id');
        $puede_descuento_cobranza = can('generar-nota-de-credito', false)
            && (bool) config('cobranza.descuento_nc_habilitado', true);
        $puede_nd_cheque = can('generar-nota-de-debito-cheque', false)
            && (bool) config('cheque.nd_habilitado', true);

        $transportePrefill = ['id' => '', 'codigo' => '', 'nombre' => ''];
        if (EntornoEmpresaSupport::esElBierzo()) {
            $transportePrefillId = CobranzaRepartoPreferenciasUsuario::leer();
            if ($transportePrefillId) {
                $transportePref = Transporte::query()
                    ->select(['id', 'codigo', 'nombre'])
                    ->find($transportePrefillId);
                if ($transportePref) {
                    $transportePrefill = [
                        'id' => (int) $transportePref->id,
                        'codigo' => (string) $transportePref->codigo,
                        'nombre' => (string) $transportePref->nombre,
                    ];
                }
            }
        }

        return view('caja.cobranza.crear', compact('tipotransaccion_caja_query', 'moneda_query', 
                                                'tipotransaccion_caja_id', 'empresa_id',
                                                'empresa_query',  'retencion_cobranza_query', 
                                                'venta_id', 'referer', 'ordenventa_id',
                                                'centrocosto_query', 'caja_id', 'nombreCaja', 'origen',
                                                'puede_descuento_cobranza', 'puede_nd_cheque',
                                                'transportePrefill'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionCobranza $request)
    {
        session(['empresa_id' => $request->empresa_id]);
        session(['tipotransaccioncobranza_caja_id' => $request->tipotransaccion_caja_id]);

		return $this->cobranzaService->guardaCobranza($request);
	}

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id, $origen = null)
    {
        if (!isset($origen)) {
            $origen = 'cobranza';
        }

        // Cobranza POS gastronomía: sin comprobantes de cuenta corriente; solo consulta.
        if ($origen === 'gastronomia') {
            can('listar-cobranza');

            return redirect()->route('listar_una_cobranza', ['id' => $id]);
        }

        can('editar-cobranza');

        if (CobranzaTiposObligatoriosSupport::faltantes() !== []) {
            return redirect()->route('cobranza');
        }

        $data = $this->cobranzaRepository->find($id);
        $data->load('cobranza_descuentos');

        $tipotransaccion_caja_query = $this->tipotransaccion_cajaRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $centrocosto_query = $this->centrocostoRepository->all();
        $retencion_cobranza_query = $this->retencion_cobranzaRepository->all();
        $caja_id = $data->caja_id;

        $nombreCaja = '';
        if (isset($caja_id))
        {
            $caja = $this->cajaRepository->find($caja_id);

            if ($caja)
                $nombreCaja = $caja->nombre;
        }

        $tipotransaccion_caja_id = session('tipotransaccioncobranza_caja_id');
        $empresa_id = session('empresa_id');
        $puede_descuento_cobranza = can('generar-nota-de-credito', false)
            && (bool) config('cobranza.descuento_nc_habilitado', true);
        $puede_nd_cheque = can('generar-nota-de-debito-cheque', false)
            && (bool) config('cheque.nd_habilitado', true);
        $cobranza_descuentos_json = ($data->cobranza_descuentos ?? collect())
            ->where('estado', '!=', 'emitida')
            ->values()
            ->map(fn ($d) => [
                'venta_origen_id' => $d->venta_origen_id,
                'tipo' => $d->tipo,
                'valor' => $d->valor,
                'importe_calculado' => $d->importe_calculado,
                'leyenda' => $d->leyenda,
            ])
            ->all();

        return view('caja.cobranza.editar', compact('data', 
                                                    'tipotransaccion_caja_query', 'moneda_query',
                                                    'tipotransaccion_caja_id', 'empresa_id',
                                                    'empresa_query',  'retencion_cobranza_query',
                                                    'centrocosto_query', 'caja_id', 'nombreCaja', 'origen',
                                                    'puede_descuento_cobranza', 'puede_nd_cheque',
                                                    'cobranza_descuentos_json'));
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionCobranza $request, $id)
    {
        can('actualizar-cobranza');

        session(['empresa_id' => $request->empresa_id]);
        session(['tipotransaccioncobranza_caja_id' => $request->tipotransaccion_caja_id]);

        return $this->cobranzaService->actualizaCobranza($request, $id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id, $origen = null)
    {
        can('borrar-cobranza');

        try {
            $anulacion = $this->cobranzaAnularRevertirService->anularFisicamente((int) $id);
        } catch (RuntimeException $e) {
            if ($request->ajax()) {
                return response()->json([
                    'mensaje' => 'ng',
                    'errores' => $e->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('mensaje', $e->getMessage());
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json([
                    'mensaje' => 'ng',
                    'errores' => 'No se pudo anular la cobranza: '.$e->getMessage(),
                ], 500);
            }

            return redirect()->back()->with('mensaje', 'No se pudo anular la cobranza: '.$e->getMessage());
        }

        $aviso = trim((string) ($anulacion['aviso'] ?? ''));
        $mensajeOk = 'Cobranza anulada con éxito';
        if ($aviso !== '') {
            $mensajeOk .= '. '.$aviso;
        }

        if ($request->ajax()) {
            $json = ['mensaje' => 'ok'];
            if ($aviso !== '') {
                $json['aviso'] = $aviso;
            }
            if (! empty($anulacion['ndp'])) {
                $json['ndp'] = $anulacion['ndp'];
            }

            return response()->json($json);
        }

        if ($origen == 'movimientocaja') {
            return redirect('caja/movimientocaja')->with('mensaje', $mensajeOk);
        }

        return redirect('caja/cobranza')->with('mensaje', $mensajeOk);
    }

    public function revertir(Request $request)
    {
        can('revertir-cobranza');

        try {
            $resultado = $this->cobranzaAnularRevertirService->revertir(
                (int) $request->input('id'),
                $request->input('fecha')
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'mensaje' => 'ng',
                'errores' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'mensaje' => 'ng',
                'errores' => 'No se pudo revertir la cobranza: '.$e->getMessage(),
            ], 500);
        }

        return response()->json($resultado);
    }

    public function generaAsientoContable(Request $request)
    {
        return $this->cobranzaService->generaAsientoContable($request->all());
    }

    /**
     * Trae FAC / COA / NC abiertas en Anita (climov) a cliente_cuentacorriente del ERP.
     * Botón de la pantalla de cobranza; fuerza sync (ignora cache de 5 min).
     */
    public function apiImportarDeudaAnita(Request $request)
    {
        if (! can('crear-cobranza', false) && ! can('editar-cobranza', false)) {
            return response()->json(['ok' => false, 'error' => 'Sin permiso'], 403);
        }

        if (! EntornoEmpresaSupport::esElBierzo()) {
            return response()->json([
                'ok' => false,
                'error' => 'Traer deuda de Anita solo está habilitado en El Bierzo.',
            ], 403);
        }

        $clienteId = (int) $request->input('cliente_id', 0);
        $empresaId = (int) $request->input('empresa_id', 0);
        if ($clienteId <= 0) {
            return response()->json([
                'ok' => false,
                'error' => 'Seleccione un cliente antes de traer la deuda de Anita.',
            ], 422);
        }

        $resultado = CobranzaDeudaAnitaSyncSupport::sincronizarCliente(
            $clienteId,
            $empresaId,
            auth()->id() ? (int) auth()->id() : null,
            true,
        );

        if (! ($resultado['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'error' => $resultado['mensaje'] ?? 'No se pudo consultar Anita.',
            ], 502);
        }

        $stats = is_array($resultado['stats'] ?? null) ? $resultado['stats'] : [];
        $creadas = (int) ($stats['cc_creadas'] ?? 0);
        $ventas = (int) ($stats['ventas_creadas'] ?? 0);
        $climov = (int) ($stats['anita_climov'] ?? 0);

        $partes = [];
        if ($creadas > 0) {
            $partes[] = $creadas === 1 ? '1 comprobante nuevo' : $creadas.' comprobantes nuevos';
        }
        if ($ventas > 0) {
            $partes[] = $ventas === 1 ? '1 venta creada' : $ventas.' ventas creadas';
        }
        if ($partes === []) {
            $mensaje = $climov > 0
                ? 'Anita respondió ('.$climov.' en climov); no había deuda nueva para importar.'
                : 'No se encontraron FAC/COA/NC abiertas en Anita para este cliente.';
        } else {
            $mensaje = 'Deuda Anita importada: '.implode(', ', $partes).'.';
        }

        return response()->json([
            'ok' => true,
            'mensaje' => $mensaje,
            'stats' => $stats,
        ]);
    }

    public function leerHistoriaCobranza($cobranza_id)
    {
        return $this->cobranzaService->leeHistoriaCobranza($cobranza_id);
    }

    // Lista una cobranza
    public function listarUnaCobranza($id)
    {
		return $this->cobranzaService->listarUnaCobranza($id);
    }

    public function editaUnaCobranza($id)
    {
        return $this->cobranzaService->editaUnaCobranza($id);   
    }

}
