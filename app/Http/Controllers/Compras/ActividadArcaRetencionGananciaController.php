<?php

declare(strict_types=1);

namespace App\Http\Controllers\Compras;

use App\Exports\Compras\ActividadArcaRetencionGananciaListadoExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionActividadArcaRetencionGanancia;
use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Models\Compras\Retencionganancia;
use App\Support\Compras\ActividadArcaRetencionGananciaListadoColumnas;
use App\Support\Compras\ActividadArcaRetencionGananciaListadoFiltros;
use App\Support\Compras\ActividadArcaRetencionGananciaListadoPreferenciasUsuario;
use App\Support\Compras\ActividadArcaRetencionGananciaListadoQuery;
use App\Support\Database\SqlDialectSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoLienzoSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Listado\RecuerdaFiltrosListado;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;

/**
 * ABM del mapeo actividad ARCA → retención de ganancias, con index workbench
 * (QBE, vistas, diseñador de columnas, cortes y export Pdf/Excel/Csv).
 */
class ActividadArcaRetencionGananciaController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_actividad_arca_retencion_ganancia';

    private const RUTA_INDEX = 'actividad_arca_retencion_ganancia';

    private const PERMISO_LISTAR = 'listar-actividad-arca-retencion-ganancia';

    public function index(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        $redir = $this->redirigirMemoriaOLimpiar($request, self::RUTA_INDEX, [], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $recurso = ActividadArcaRetencionGananciaListadoColumnas::RECURSO;
        $campos = ActividadArcaRetencionGananciaListadoFiltros::camposOrdenables();
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario($recurso, $usuarioId);
        $vistaActiva = null;

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario((int) $request->input('vista_id'), $recurso, $usuarioId);
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->boolean('limpiar_filtros')
            && ! $request->boolean('filtro_limpiar')
            && ! $request->has('filtro_tipo_persona')
            && ! $request->has('filtro_retiene')
            && ! $request->has('filtro_accion')
            && ! $request->has('filtro_activo')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario($recurso, $usuarioId);
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = ActividadArcaRetencionGananciaListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        $filtros = ListadoVisualSupport::aplicarPedido(
            $filtros,
            $request,
            ($vistaActiva && is_array($vistaActiva->filtros_json)) ? $vistaActiva->filtros_json : null,
            $campos
        );
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            if ($request->exists('group')) {
                $filtros['agrupar'] = $filtrosRequest['agrupar'] ?? [];
            }
            if ($request->exists('sort')) {
                $filtros['sort'] = $filtrosRequest['sort'] ?? [];
            }
            ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, $filtros['sort'] ?? [], $filtros['agrupar'] ?? []);
        }
        if ($request->boolean('quitar_orden')) {
            $filtros['sort'] = [];
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, [], $filtros['agrupar'] ?? []);
            }
            $params = array_merge(
                ActividadArcaRetencionGananciaListadoFiltros::paraQueryString($filtros),
                ListadoVisualSupport::paraQueryString($filtros)
            );
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif ($forzarEstandar) {
                $params['vista_estandar'] = 1;
            }

            return redirect()->route(self::RUTA_INDEX, $params)->with('mensaje', 'Se quitó el orden de la grilla.');
        }

        $catalogo = ActividadArcaRetencionGananciaListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas($recurso, $catalogo);
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $datas = ActividadArcaRetencionGananciaListadoQuery::lee($filtros, true);
        $resumen = ActividadArcaRetencionGananciaListadoQuery::resumen($filtros);

        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos) !== []) {
            $cortes = ActividadArcaRetencionGananciaListadoQuery::cortes($filtros);
        }

        $camposFiltro = ActividadArcaRetencionGananciaListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = array_merge(
            ActividadArcaRetencionGananciaListadoFiltros::paraQueryString($filtros),
            ListadoVisualSupport::paraQueryString($filtros)
        );
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }
        $filtrosQuery = $this->recordarFiltrosListadoSiCorresponde($request, $filtrosQuery);

        $graficoSeries = ListadoVisualSupport::seriesDeConsulta(
            $filtros,
            $campos,
            $etiquetas,
            static fn (array $para): array => ActividadArcaRetencionGananciaListadoQuery::cortes($para)
        );

        return view('compras.actividad_arca_retencion_ganancia.index', [
            'datas' => $datas,
            'resumen' => $resumen,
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
            'graficoSeries' => $graficoSeries,
            'graficoSerie' => $graficoSeries[0] ?? ['labels' => [], 'series' => [], 'tipo' => '', 'titulo' => ''],
            'puedeCrear' => can('crear-actividad-arca-retencion-ganancia', false),
            'puedeEditar' => can('editar-actividad-arca-retencion-ganancia', false),
            'puedeEliminar' => can('eliminar-actividad-arca-retencion-ganancia', false),
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can(self::PERMISO_LISTAR);
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }
        $columnasVisibles = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ActividadArcaRetencionGananciaListadoColumnas::RECURSO,
            ActividadArcaRetencionGananciaListadoColumnas::catalogoActivo()
        );

        switch ($formato) {
            case 'PDF':
                $datas = ActividadArcaRetencionGananciaListadoQuery::lee($filtros, false);
                // La tabla no tiene empresa: el logo de cabecera es el de la instalación.
                $datas->each(static function ($row): void {
                    $row->nombreempresa = (string) config('app.empresa');
                });
                $view = \View::make('compras.actividad_arca_retencion_ganancia.listado', [
                    'datas' => $datas,
                    'resumen' => ActividadArcaRetencionGananciaListadoQuery::resumen($filtros),
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                    'filtros' => $filtros,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_actividad_arca_retencion_ganancia.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Actividades ARCA → Ganancias',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return app(ActividadArcaRetencionGananciaListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('actividades_arca_retencion_ganancia.xlsx');

            case 'CSV':
                return app(ActividadArcaRetencionGananciaListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('actividades_arca_retencion_ganancia.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route(self::RUTA_INDEX, ActividadArcaRetencionGananciaListadoFiltros::paraQueryString($filtros));
    }

    public function previewWorkbench(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $campos = ActividadArcaRetencionGananciaListadoFiltros::camposOrdenables();
        $filtros = ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $page = ActividadArcaRetencionGananciaListadoQuery::lee($filtros, true);
        $orden = ListadoOrdenamientoSupport::normalizar($request->input('sort', $filtros['sort'] ?? []), $campos);
        $agrupar = ListadoAgrupacionSupport::normalizar($request->input('group', $filtros['agrupar'] ?? []), $campos);
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $page->getCollection(),
            static fn (object $row, string $key): string => ActividadArcaRetencionGananciaListadoColumnas::valorCelda($row, $key),
            (int) $page->total(),
            $etiquetas,
            $agrupar !== [] ? ActividadArcaRetencionGananciaListadoQuery::cortes($filtrosCortes) : ['activo' => false]
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $filtros = ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request);
        $layout = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $orden = $filtros['sort'] ?? [];
        $graficosVista = ListadoLienzoSupport::normalizar(
            $request->input('graficos'),
            $request->input('grafico'),
            $request->exists('graficos'),
            ActividadArcaRetencionGananciaListadoFiltros::camposOrdenables()
        );
        $vista = ListadoVistaSupport::guardar(
            ActividadArcaRetencionGananciaListadoColumnas::RECURSO,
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
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route(self::RUTA_INDEX, ActividadArcaRetencionGananciaListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        $qs = ActividadArcaRetencionGananciaListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', ListadoGrillaConfigSupport::keysVisibles($layout));
        $qs['vista_id'] = $vista->id;

        return redirect()->route(self::RUTA_INDEX, $qs)->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can(self::PERMISO_LISTAR);
        $ok = ListadoVistaSupport::eliminar($id, ActividadArcaRetencionGananciaListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route(self::RUTA_INDEX, ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can(self::PERMISO_LISTAR);
        $layout = ActividadArcaRetencionGananciaListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario(
                $vistaId,
                ActividadArcaRetencionGananciaListadoColumnas::RECURSO,
                (int) auth()->id()
            );
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            ActividadArcaRetencionGananciaListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $qs = ActividadArcaRetencionGananciaListadoFiltros::paraQueryString(
            ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request)
        );
        $qs['columnas'] = implode(',', ListadoGrillaConfigSupport::keysVisibles($layout));
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route(self::RUTA_INDEX, $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can(self::PERMISO_LISTAR);
        $etiquetas = $request->input('etiquetas', []);
        ListadoColumnaEtiquetaSupport::guardar(
            ActividadArcaRetencionGananciaListadoColumnas::RECURSO,
            is_array($etiquetas) ? $etiquetas : [],
            array_keys(ActividadArcaRetencionGananciaListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            self::RUTA_INDEX,
            ActividadArcaRetencionGananciaListadoFiltros::paraQueryString(
                ActividadArcaRetencionGananciaListadoFiltros::resolverDesdeRequest($request)
            )
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function crear()
    {
        can('crear-actividad-arca-retencion-ganancia');

        return view('compras.actividad_arca_retencion_ganancia.crear', $this->formData(
            new Actividad_Arca_Retencion_Ganancia([
                'tipo_persona' => Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS,
                'retiene' => Actividad_Arca_Retencion_Ganancia::RETIENE_SI,
                'condicion_ganancia' => Actividad_Arca_Retencion_Ganancia::CONDICION_INSCRIPTO,
                'accion' => Actividad_Arca_Retencion_Ganancia::ACCION_NORMAL,
                'activo' => true,
            ])
        ));
    }

    public function guardar(ValidacionActividadArcaRetencionGanancia $request)
    {
        can('crear-actividad-arca-retencion-ganancia');
        Actividad_Arca_Retencion_Ganancia::query()->create($request->datosNormalizados());

        return redirect()->route(self::RUTA_INDEX)
            ->with('mensaje', 'Mapeo de actividad creado');
    }

    public function editar($id)
    {
        can('editar-actividad-arca-retencion-ganancia');
        $data = Actividad_Arca_Retencion_Ganancia::query()->findOrFail($id);

        return view('compras.actividad_arca_retencion_ganancia.editar', $this->formData($data));
    }

    public function actualizar(ValidacionActividadArcaRetencionGanancia $request, $id)
    {
        can('actualizar-actividad-arca-retencion-ganancia');
        $data = Actividad_Arca_Retencion_Ganancia::query()->findOrFail($id);
        $data->update($request->datosNormalizados());

        return redirect()->route(self::RUTA_INDEX)
            ->with('mensaje', 'Mapeo de actividad actualizado');
    }

    public function eliminar($id)
    {
        can('eliminar-actividad-arca-retencion-ganancia');
        $data = Actividad_Arca_Retencion_Ganancia::query()->findOrFail($id);
        $data->delete();

        return redirect()->route(self::RUTA_INDEX)
            ->with('mensaje', 'Mapeo de actividad eliminado');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Actividad_Arca_Retencion_Ganancia $data): array
    {
        return [
            'data' => $data,
            'tipos' => Actividad_Arca_Retencion_Ganancia::$enumTipoPersona,
            'acciones' => Actividad_Arca_Retencion_Ganancia::$enumAccion,
            'retenciones' => Retencionganancia::query()
                ->orderByRaw(SqlDialectSupport::ordenCodigoAsc('codigo'))
                ->get(['id', 'codigo', 'nombre']),
        ];
    }
}
