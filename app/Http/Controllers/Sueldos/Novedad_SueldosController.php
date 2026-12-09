<?php

namespace App\Http\Controllers\Sueldos;

use App\Exports\Sueldos\NovedadSueldosListadoExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionNovedad_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Sueldos\Novedad_SueldosRepositoryInterface;
use App\Services\Sueldos\NovedadSueldosImportService;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Sueldos\NovedadSueldosCatalogo;
use App\Support\Sueldos\NovedadSueldosImportColumnasSupport;
use App\Support\Sueldos\NovedadSueldosImportPreferenciasUsuario;
use App\Support\Sueldos\NovedadSueldosListadoColumnas;
use App\Support\Sueldos\NovedadSueldosListadoFiltros;
use App\Support\Sueldos\NovedadSueldosListadoPreferenciasUsuario;
use Illuminate\Http\Request;

class Novedad_SueldosController extends Controller
{
    private const SESSION_FILTROS = 'filtros_novedad_sueldos';

    public function __construct(
        private Novedad_SueldosRepositoryInterface $repository,
        private EmpresaRepositoryInterface $empresaRepository,
        private NovedadSueldosImportService $importService,
    ) {
    }

    public function index(Request $request)
    {
        can('listar-novedad-sueldos');

        // Limpiar saca QBE, búsqueda, corrida y empleado, y deja el chip de empresa que el usuario tenía.
        if (ListadoFiltrosMemoriaSupport::solicitudLimpia($request)) {
            $empresa = NovedadSueldosListadoFiltros::querySoloEmpresa(
                NovedadSueldosListadoFiltros::resolverDesdeRequest($request)
            );
            ListadoFiltrosMemoriaSupport::olvidar(self::SESSION_FILTROS);

            return redirect()->route('consultar_novedad_sueldos', $empresa);
        }

        $forzarEstandar = $request->boolean('vista_estandar')
            || $request->input('vista_modo') === 'estandar';

        if (! ListadoFiltrosMemoriaSupport::requestTraeFiltros($request) && ! $forzarEstandar) {
            $guardados = ListadoFiltrosMemoriaSupport::restaurar(self::SESSION_FILTROS);
            if ($guardados !== []) {
                return redirect()->route('consultar_novedad_sueldos', $guardados);
            }
        }

        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario(NovedadSueldosListadoColumnas::RECURSO, $usuarioId);
        $vistaActiva = null;

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                NovedadSueldosListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->has('empresa_id')
            && ! $request->has('empresa_todas')
            && ! $request->has('liquidacion_id')
            && ! $request->has('empleado_id')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(NovedadSueldosListadoColumnas::RECURSO, $usuarioId);
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            NovedadSueldosListadoFiltros::resolverDesdeRequest($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = NovedadSueldosListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            NovedadSueldosListadoFiltros::camposOrdenables()
        );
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
            $params = NovedadSueldosListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif ($forzarEstandar) {
                $params['vista_estandar'] = 1;
            }

            return redirect()
                ->route('consultar_novedad_sueldos', $params)
                ->with('mensaje', 'Se volvió al orden estándar.');
        }

        $catalogo = NovedadSueldosListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            NovedadSueldosListadoColumnas::RECURSO,
            $catalogo
        );
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = NovedadSueldosListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = NovedadSueldosListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $datas = $this->repository->leeNovedad($filtros, true);

        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], NovedadSueldosListadoFiltros::camposOrdenables()) !== []) {
            $cortes = $this->repository->cortesNovedad($filtros);
        }

        $camposFiltro = NovedadSueldosListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = NovedadSueldosListadoFiltros::paraQueryString($filtros);
        $filtrosQuery = array_merge($filtrosQuery, ListadoVisualSupport::paraQueryString($filtros));
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }

        $page = (int) $request->input('page', 0);
        if ($page > 1) {
            $filtrosQuery['page'] = $page;
        }
        if (ListadoFiltrosMemoriaSupport::requestTraeFiltros($request)) {
            ListadoFiltrosMemoriaSupport::persistir(self::SESSION_FILTROS, $filtrosQuery);
        }

        return view('sueldos.novedad.index', [
            'datas' => $datas,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'liquidacionContexto' => ! empty($filtros['liquidacion_id'])
                ? Liquidacion_Sueldos::query()->find((int) $filtros['liquidacion_id'], ['id', 'numero', 'descripcion', 'periodo'])
                : null,
            'empleadoContexto' => ! empty($filtros['empleado_id'])
                ? Empleado_Sueldos::query()->find((int) $filtros['empleado_id'], ['id', 'legajo', 'nombre'])
                : null,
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
                NovedadSueldosListadoFiltros::camposOrdenables(),
                $etiquetas,
                fn (array $para): array => $this->repository->cortesNovedad($para)
            )),
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-novedad-sueldos');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }
        $columnasVisibles = NovedadSueldosListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            NovedadSueldosListadoColumnas::RECURSO,
            NovedadSueldosListadoColumnas::catalogoActivo()
        );

        switch ($formato) {
            case 'PDF':
                $datas = $this->repository->leeNovedad($filtros, false);
                $view = \View::make('sueldos.novedad.listado', [
                    'datas' => $datas,
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                    'filtros' => $filtros,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_novedad_sueldos.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Novedades de liquidación',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return app(NovedadSueldosListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('novedad_sueldos.xlsx');

            case 'CSV':
                return app(NovedadSueldosListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('novedad_sueldos.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('consultar_novedad_sueldos', NovedadSueldosListadoFiltros::paraQueryString($filtros));
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-novedad-sueldos');

        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = NovedadSueldosListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $page = $this->repository->leeNovedad($filtros, true);
        $total = method_exists($page, 'total') ? (int) $page->total() : $page->count();
        $filas = method_exists($page, 'getCollection') ? $page->getCollection() : $page;
        $orden = ListadoOrdenamientoSupport::normalizar(
            $request->input('sort', $filtros['sort'] ?? []),
            NovedadSueldosListadoFiltros::camposOrdenables()
        );
        $agrupar = ListadoAgrupacionSupport::normalizar(
            $request->input('group', $filtros['agrupar'] ?? []),
            NovedadSueldosListadoFiltros::camposOrdenables()
        );
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;
        $cortes = $agrupar !== [] ? $this->repository->cortesNovedad($filtrosCortes) : ['activo' => false];

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $filas,
            static fn (object $row, string $key): string => NovedadSueldosListadoColumnas::valorCelda($row, $key),
            $total,
            $etiquetas,
            $cortes
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-novedad-sueldos');

        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest($request);
        $layout = NovedadSueldosListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            NovedadSueldosListadoColumnas::RECURSO,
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
                    NovedadSueldosListadoFiltros::camposOrdenables()
                )),
                'graficos' => $graficosVista,
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('consultar_novedad_sueldos', NovedadSueldosListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        $qs = NovedadSueldosListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('consultar_novedad_sueldos', $qs)
            ->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-novedad-sueldos');
        $ok = ListadoVistaSupport::eliminar($id, NovedadSueldosListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('consultar_novedad_sueldos', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-novedad-sueldos');
        $layout = NovedadSueldosListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($layout);
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, NovedadSueldosListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            NovedadSueldosListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest($request);
        $qs = NovedadSueldosListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', $columnasVisibles);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('consultar_novedad_sueldos', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-novedad-sueldos');
        $etiquetas = $request->input('etiquetas', []);
        if (! is_array($etiquetas)) {
            $etiquetas = [];
        }
        ListadoColumnaEtiquetaSupport::guardar(
            NovedadSueldosListadoColumnas::RECURSO,
            $etiquetas,
            array_keys(NovedadSueldosListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            'consultar_novedad_sueldos',
            NovedadSueldosListadoFiltros::paraQueryString(NovedadSueldosListadoFiltros::resolverDesdeRequest($request))
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function crear(Request $request)
    {
        can('crear-novedad-sueldos');

        return view('sueldos.novedad.crear', $this->datosFormulario($request));
    }

    public function guardar(ValidacionNovedad_Sueldos $request)
    {
        can('crear-novedad-sueldos');
        $data = $request->validated();
        $data['origen'] = $data['origen'] ?? NovedadSueldosCatalogo::ORIGEN_MANUAL;
        $this->repository->create($data);

        if ($request->filled('retorno_liquidacion_id')) {
            return redirect()
                ->route('novedades_liquidacion_sueldos', ['id' => (int) $request->input('retorno_liquidacion_id')])
                ->with('mensaje', 'Novedad creada con éxito');
        }

        return redirect('sueldos/novedad')->with('mensaje', 'Novedad creada con éxito');
    }

    public function editar($id)
    {
        can('editar-novedad-sueldos');
        $data = $this->repository->findOrFail($id);

        return view('sueldos.novedad.editar', array_merge(
            $this->datosFormulario(request(), $data),
            compact('data')
        ));
    }

    public function actualizar(ValidacionNovedad_Sueldos $request, $id)
    {
        can('actualizar-novedad-sueldos');
        $this->repository->update($request->validated(), $id);

        return redirect('sueldos/novedad')->with('mensaje', 'Novedad actualizada con éxito');
    }

    public function eliminar(Request $request, $id)
    {
        can('borrar-novedad-sueldos');

        if ($request->ajax()) {
            return response()->json(['mensaje' => $this->repository->delete($id) ? 'ok' : 'ng']);
        }
        abort(404);
    }

    public function sincronizarAnita(Request $request)
    {
        can('crear-novedad-sueldos');

        $r = $this->repository->sincronizarConAnita();
        $msg = 'Anita: '.$r['en_anita']
            .' · Importadas: '.$r['importados']
            .' · Actualizadas: '.($r['actualizados'] ?? 0)
            .' · Eliminadas: '.($r['eliminados'] ?? 0)
            .' · Omitidas: '.$r['omitidos'];
        if ($r['errores'] !== []) {
            $msg .= ' · Errores: '.implode('; ', array_slice($r['errores'], 0, 3));
        }

        return redirect()->route('consultar_novedad_sueldos')->with('mensaje', $msg);
    }

    public function importarForm()
    {
        can('crear-novedad-sueldos');

        return view('sueldos.novedad.importar', [
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'prefsImport' => NovedadSueldosImportPreferenciasUsuario::leer(),
            'prefsMapping' => NovedadSueldosImportPreferenciasUsuario::mapping(),
        ]);
    }

    public function plantillaImportacion()
    {
        can('crear-novedad-sueldos');

        $csv = "\xEF\xBB\xBF".implode(';', NovedadSueldosImportColumnasSupport::campos())."\r\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_novedades_sueldos.csv"',
        ]);
    }

    public function previewImportacion(Request $request)
    {
        can('crear-novedad-sueldos');

        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'empresa_id' => 'nullable|integer',
            'modo_columnas' => 'nullable|in:titulo,numero',
            'csv_separador' => 'nullable|string|max:5',
            'fila_encabezado' => 'nullable|integer|min:1|max:50',
            'hoja_indice' => 'nullable|integer|min:1|max:50',
            'mapping' => 'nullable|array',
        ]);

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '120');

        NovedadSueldosImportPreferenciasUsuario::persistirDesdeRequest($request);

        $empresaId = (int) $request->input('empresa_id', 0);

        return response()->json($this->importService->preview(
            $request->file('archivo'),
            is_array($request->input('mapping')) ? $request->input('mapping') : [],
            $empresaId > 0 ? $empresaId : null,
            $request->filled('hoja_indice') ? (int) $request->input('hoja_indice') : null,
            $request->filled('fila_encabezado') ? (int) $request->input('fila_encabezado') : null,
            $request->input('modo_columnas'),
            $request->input('csv_separador')
        ));
    }

    public function importar(Request $request)
    {
        can('crear-novedad-sueldos');

        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'empresa_id' => 'nullable|integer',
            'modo_columnas' => 'nullable|in:titulo,numero',
            'csv_separador' => 'nullable|string|max:5',
            'fila_encabezado' => 'nullable|integer|min:1|max:50',
            'hoja_indice' => 'nullable|integer|min:1|max:50',
            'mapping' => 'nullable|array',
        ]);

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '300');

        NovedadSueldosImportPreferenciasUsuario::persistirDesdeRequest($request);

        $empresaId = (int) $request->input('empresa_id', 0);
        $r = $this->importService->import(
            $request->file('archivo'),
            is_array($request->input('mapping')) ? $request->input('mapping') : [],
            $empresaId > 0 ? $empresaId : null,
            $request->filled('hoja_indice') ? (int) $request->input('hoja_indice') : null,
            $request->filled('fila_encabezado') ? (int) $request->input('fila_encabezado') : null,
            $request->input('modo_columnas'),
            $request->input('csv_separador')
        );

        $msg = 'Importadas: '.$r['importados'].' · Omitidas: '.$r['omitidos'].' · Con error: '.$r['errores'];
        if ($r['detalle_errores'] !== []) {
            $primero = $r['detalle_errores'][0];
            $msg .= ' (fila '.$primero['fila'].': '.$primero['mensaje'].')';
        }

        return redirect()->route('consultar_novedad_sueldos')->with('mensaje', $msg);
    }

    public function liquidacion(Request $request, $id)
    {
        can('listar-novedad-sueldos');
        $liquidacion = Liquidacion_Sueldos::with('empresa')->findOrFail($id);

        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest($request);
        $filtros['liquidacion_id'] = (int) $liquidacion->id;
        $datas = $this->repository->leeNovedad($filtros, true);

        return view('sueldos.novedad.liquidacion', [
            'liquidacion' => $liquidacion,
            'datas' => $datas,
            'filtros' => $filtros,
            'filtrosQuery' => NovedadSueldosListadoFiltros::paraQueryString($filtros),
            'camposFiltro' => NovedadSueldosListadoFiltros::campos(),
            'puedeCrear' => can('crear-novedad-sueldos', false),
        ]);
    }

    public function empleadosPorEmpresa(Request $request)
    {
        can('listar-novedad-sueldos');
        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId <= 0) {
            return response()->json([]);
        }

        $items = Empleado_Sueldos::query()
            ->where('empresa_id', $empresaId)
            ->orderBy('legajo')
            ->limit(500)
            ->get(['id', 'legajo', 'nombre'])
            ->map(fn ($e) => [
                'id' => $e->id,
                'texto' => $e->legajo.' — '.$e->nombre,
            ]);

        return response()->json($items);
    }

    public function liquidacionesPorEmpresa(Request $request)
    {
        can('listar-novedad-sueldos');
        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId <= 0) {
            return response()->json([]);
        }

        $items = $this->liquidacionesDeEmpresa($empresaId)
            ->map(fn ($l) => [
                'id' => $l->id,
                'texto' => 'N° '.$l->numero.' · '.$l->periodo.' · '.$l->descripcion.' ('.$l->estado.')',
            ]);

        return response()->json($items);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosFormulario(Request $request, $data = null): array
    {
        $empresas = $this->empresaRepository->allFiltrado();
        $preLiquidacionId = (int) $request->input('liquidacion_id', $data->liquidacion_id ?? 0);
        $liquidacion = $preLiquidacionId > 0
            ? Liquidacion_Sueldos::with('empresa')->find($preLiquidacionId)
            : null;

        $liquidacionIdForm = (int) old('liquidacion_id', $data->liquidacion_id ?? ($liquidacion->id ?? 0));
        $liquidacionSeleccionada = null;
        if ($liquidacionIdForm > 0) {
            if ($liquidacion && (int) $liquidacion->id === $liquidacionIdForm) {
                $liquidacionSeleccionada = $liquidacion;
            } elseif ($data && (int) optional($data->liquidacion)->id === $liquidacionIdForm) {
                $liquidacionSeleccionada = $data->liquidacion;
            } else {
                $liquidacionSeleccionada = Liquidacion_Sueldos::query()->find($liquidacionIdForm);
            }
            $liquidacionSeleccionada?->loadMissing('empresa');
        }

        $empleadoId = (int) old('empleado_id', $data->empleado_id ?? 0);
        $empleadoSeleccionado = null;
        if ($empleadoId > 0) {
            if ($data !== null && (int) $data->empleado_id === $empleadoId) {
                $empleadoSeleccionado = $data->relationLoaded('empleado')
                    ? $data->empleado
                    : $data->empleado()->first();
            }
            if ($empleadoSeleccionado === null) {
                $empleadoSeleccionado = Empleado_Sueldos::query()->find($empleadoId);
            }
        }

        return [
            'empresas' => $empresas,
            'empleadoSeleccionado' => $empleadoSeleccionado,
            'liquidacionSeleccionada' => $liquidacionSeleccionada,
            'liquidacionPrefill' => $liquidacion,
            'estados' => NovedadSueldosCatalogo::ESTADOS,
            'origenes' => NovedadSueldosCatalogo::ORIGENES,
        ];
    }

    /**
     * Corridas de la empresa (endpoint del alta). Vacío si no hay empresa.
     */
    private function liquidacionesDeEmpresa(int $empresaId)
    {
        if ($empresaId <= 0) {
            return collect();
        }

        return Liquidacion_Sueldos::query()
            ->where('empresa_id', $empresaId)
            ->orderByDesc('periodo')
            ->orderByDesc('numero')
            ->limit(100)
            ->get(['id', 'numero', 'descripcion', 'periodo', 'estado']);
    }
}
