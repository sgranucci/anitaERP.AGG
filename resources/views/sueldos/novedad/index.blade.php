@extends("theme.$theme.layout")
@section('titulo')
    Novedades de liquidaci&oacute;n
@endsection

@section("styles")
<link rel="stylesheet" href="{{ asset('assets/css/listado-workbench.css') }}?v={{ filemtime(public_path('assets/css/listado-workbench.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
.lw-workbench .novedad-grilla {
    --tabla-ancha-der: 4.25rem;
}
.lw-workbench .novedad-grilla #tabla-paginada th.lw-col-acciones,
.lw-workbench .novedad-grilla #tabla-paginada td.lw-col-acciones {
    width: var(--tabla-ancha-der);
    min-width: var(--tabla-ancha-der);
    max-width: var(--tabla-ancha-der);
    white-space: nowrap;
    overflow: hidden;
    text-align: center;
    vertical-align: middle;
    padding-left: .2rem;
    padding-right: .2rem;
}
.lw-workbench .novedad-grilla #tabla-paginada .lw-acciones-inner {
    gap: .15rem;
    justify-content: center;
}
</style>
@endsection

@section("scripts")
@php
    $jsListado = [
        'assets/pages/scripts/listado/workbench-qbe-grupos.js',
        'assets/pages/scripts/listado/workbench-orden.js',
        'assets/pages/scripts/listado/workbench-agrupar.js',
        'assets/pages/scripts/listado/workbench-disenador-preview.js',
        'assets/pages/scripts/listado/workbench-vista-guardar.js',
        'assets/pages/scripts/sueldos/novedad/workbench.js',
        'assets/pages/scripts/listado/workbench-columnas-dnd.js',
        'assets/pages/scripts/admin/tabla-ancha-reporte.js',
    ];
@endphp
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
@foreach ($jsListado as $js)
    <script src="{{ asset($js) }}?v={{ @filemtime(public_path($js)) ?: time() }}"></script>
@endforeach
@endsection

@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Sueldos\NovedadSueldosListadoColumnas;
    use App\Support\Sueldos\NovedadSueldosListadoFiltros;

    $retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $columnasVisibles = $columnasVisibles ?? [];
    $empresaFiltrada = NovedadSueldosListadoFiltros::empresaFiltrada($filtros ?? []);
    $limpiarUrl = route('consultar_novedad_sueldos', array_merge(
        ['limpiar_filtros' => 1],
        NovedadSueldosListadoFiltros::querySoloEmpresa($filtros ?? [])
    ));
    $camposOrdenablesThead = NovedadSueldosListadoFiltros::camposOrdenables();
    $ordenActualThead = \App\Support\Listado\ListadoOrdenamientoSupport::normalizar(
        $filtros['sort'] ?? [],
        $camposOrdenablesThead
    );
    $qsQuitarOrden = $filtrosQuery ?? [];
    unset($qsQuitarOrden['sort'], $qsQuitarOrden['page']);
    $qsQuitarOrden['quitar_orden'] = 1;
    $urlQuitarOrden = route('consultar_novedad_sueldos', $qsQuitarOrden);
    $urlSinContexto = function (string $clave) use ($filtrosQuery) {
        $q = $filtrosQuery ?? [];
        unset($q[$clave], $q['page']);

        return route('consultar_novedad_sueldos', $q);
    };
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info lw-workbench shadow-sm">
            <div class="card-header lw-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Novedades de liquidaci&oacute;n</h3>
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center justify-content-end" style="gap:.4rem;">
                    @if (can('crear-novedad-sueldos', false))
                        <form action="{{ route('sincronizar_novedad_sueldos') }}" method="POST" class="d-inline mb-0"
                              onsubmit="return confirm('¿Sincronizar novedades desde Anita? Solo se agregarán las que falten.');">
                            @csrf
                            <button type="submit" class="btn btn-light btn-sm">
                                <i class="fa fa-fw fa-refresh"></i> Sincronizar desde Anita
                            </button>
                        </form>
                        <a href="{{ route('importar_novedad_sueldos') }}" class="btn btn-light btn-sm">
                            <i class="fa fa-fw fa-file-excel-o"></i> Importar Excel
                        </a>
                        <a href="{{ route('crear_novedad_sueldos', $retornoListadoQuery) }}" class="btn btn-light btn-sm">
                            <i class="fa fa-plus"></i> Nueva novedad
                        </a>
                    @endif
                </div>
            </div>
            @if (! ($workbenchListo ?? false))
                <div class="alert alert-warning lw-aviso-migracion mb-0">
                    <strong>Migración pendiente.</strong>
                    Para vistas y configuración de grilla hace falta la tabla <code>listado_vista</code>.
                </div>
            @endif
            <form method="get" action="{{ route('consultar_novedad_sueldos') }}" id="form-filtros-novedad-sueldos" class="mb-0">
                <input type="hidden" name="filtro_busqueda_rapida" id="filtro_busqueda_rapida" value="">
                <input type="hidden" name="filtro_modo" id="filtro_modo" value="{{ $filtros['modo'] ?? 'todos' }}">
                <input type="hidden" name="filtro_valor" id="filtro_valor" value="{{ $filtros['valor'] ?? '' }}">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @if ($empresaFiltrada !== null)
                    <input type="hidden" name="empresa_id" value="{{ $empresaFiltrada }}">
                @else
                    <input type="hidden" name="empresa_todas" value="1">
                @endif
                @if (! empty($filtros['liquidacion_id']))
                    <input type="hidden" name="liquidacion_id" value="{{ (int) $filtros['liquidacion_id'] }}">
                @endif
                @if (! empty($filtros['empleado_id']))
                    <input type="hidden" name="empleado_id" value="{{ (int) $filtros['empleado_id'] }}">
                @endif
                @if ($vistaActiva ?? null)
                    <input type="hidden" name="vista_id" value="{{ $vistaActiva->id }}">
                @endif
                <div class="lw-toolbar">
                    <div class="lw-toolbar-left">
                        <select id="lw-vista-select" class="form-control form-control-sm lw-vista-select"
                                data-base-url="{{ route('consultar_novedad_sueldos') }}"
                                title="Vistas guardadas"
                                @if (! ($workbenchListo ?? false)) disabled @endif>
                            <option value="">Vista estándar</option>
                            @foreach (($vistasListado ?? []) as $vista)
                                <option value="{{ $vista->id }}" @if (($vistaActiva ?? null) && (int) $vistaActiva->id === (int) $vista->id) selected @endif>
                                    {{ $vista->nombre }}
                                    @if ($vista->es_default) ★ @endif
                                    @if ($vista->compartida) (compartida) @endif
                                </option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-sm btn-primary" data-toggle="modal" data-target="#modal-lw-grilla"
                                @if (! ($workbenchListo ?? false)) disabled title="Requiere migración" @endif>
                            <i class="fa fa-th"></i> Diseñar vista
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info collapsed" data-toggle="collapse" data-target="#lw-qbe-panel" aria-expanded="false" aria-controls="lw-qbe-panel">
                            <i class="fa fa-filter"></i> QBE
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info collapsed" data-toggle="collapse" data-target="#lw-analisis-panel" aria-expanded="false" title="Gráfico">
                            <i class="fa fa-bar-chart"></i> Visual
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle="modal" data-target="#modal-lw-etiquetas"
                                @if (! ($workbenchListo ?? false)) disabled title="Requiere migración" @endif>
                            <i class="fa fa-font"></i> Defaults instalación
                        </button>
                    </div>
                    <div class="lw-toolbar-right">
                        <input type="search" id="lw-search-rapida" class="form-control form-control-sm lw-search-rapida"
                               value="{{ ($filtros['modo'] ?? '') !== 'qbe' ? ($filtros['valor'] ?? '') : '' }}"
                               placeholder="Legajo, empleado, concepto, corrida…"
                               autocomplete="off">
                        <button type="button" id="btn-lw-buscar-rapida" class="btn btn-sm btn-primary">
                            <i class="fa fa-search"></i>
                        </button>
                        @if (NovedadSueldosListadoFiltros::tieneCriteriosAplicados($filtros ?? []))
                            <a href="{{ $limpiarUrl }}" class="btn btn-sm btn-outline-warning" title="Quita la búsqueda, el QBE, la corrida y el empleado; conserva la empresa">
                                <i class="fa fa-eraser"></i> Limpiar filtros
                            </a>
                        @endif
                        @if (($ordenActualThead ?? []) !== [])
                            <a href="{{ $urlQuitarOrden }}" class="btn btn-sm btn-outline-secondary" title="Vuelve al orden de instalación y lo saca de la vista">
                                <i class="fa fa-undo"></i> Quitar orden
                            </a>
                        @endif
                    </div>
                </div>
                @include('sueldos.novedad.partials.filtros_externos')
                @if (! empty($filtros['liquidacion_id']) || ! empty($filtros['empleado_id']))
                    <div class="card-body py-2 border-bottom bg-white small">
                        @if (! empty($filtros['liquidacion_id']))
                            <span class="badge badge-info mr-1">
                                Corrida
                                @if ($liquidacionContexto ?? null)
                                    N° {{ $liquidacionContexto->numero }} · {{ $liquidacionContexto->periodo }} · {{ $liquidacionContexto->descripcion }}
                                @else
                                    #{{ (int) $filtros['liquidacion_id'] }}
                                @endif
                                <a href="{{ $urlSinContexto('liquidacion_id') }}" class="text-white ml-1" title="Quitar filtro de corrida">&times;</a>
                            </span>
                        @endif
                        @if (! empty($filtros['empleado_id']))
                            <span class="badge badge-info mr-1">
                                Empleado
                                @if ($empleadoContexto ?? null)
                                    {{ $empleadoContexto->legajo }} — {{ $empleadoContexto->nombre }}
                                @else
                                    #{{ (int) $filtros['empleado_id'] }}
                                @endif
                                <a href="{{ $urlSinContexto('empleado_id') }}" class="text-white ml-1" title="Quitar filtro de empleado">&times;</a>
                            </span>
                        @endif
                    </div>
                @endif
                @include('sueldos.novedad.partials.workbench_qbe')
                @php
                    $ejesVisual = NovedadSueldosListadoFiltros::camposOrdenables();
                    $medidasVisual = \App\Support\Listado\ListadoVisualSupport::medidasDisponibles($ejesVisual);
                    $lienzoVisual = true;
                @endphp
                @include('includes.listado.workbench_visual')
            </form>
            @include('includes.listado.workbench_grafico', [
                'recursoVisual' => NovedadSueldosListadoColumnas::RECURSO,
                'rutaListadoVisual' => 'consultar_novedad_sueldos',
            ])
            <div class="px-3 pt-2">
                @include('includes.listado.workbench_cortes', ['cortes' => $cortes ?? []])
            </div>
            @php
                $layoutPorKey = [];
                foreach (($grillaLayout ?? []) as $filaLayout) {
                    $layoutPorKey[$filaLayout['key']] = $filaLayout;
                }
                $layoutPantalla = LwGrilla::escalarAnchosParaPantalla($grillaLayout ?? []);
                $layoutPantallaPorKey = [];
                foreach ($layoutPantalla as $filaP) {
                    $layoutPantallaPorKey[$filaP['key']] = $filaP;
                }
                $sumaAnchosPantalla = max(1, LwGrilla::sumaAnchosVisibles($layoutPantalla));
                $usaScrollHorizontal = LwGrilla::debeUsarScrollHorizontal($grillaLayout ?? []);
                $anchoAcciones = 68;
                $pctDatosDisponible = $usaScrollHorizontal
                    ? 100.0
                    : round(100 * $sumaAnchosPantalla / ($sumaAnchosPantalla + $anchoAcciones), 2);
                $estiloCol = static function (string $keyColumna) use ($usaScrollHorizontal, $layoutPorKey, $layoutPantallaPorKey, $sumaAnchosPantalla, $pctDatosDisponible): string {
                    if ($usaScrollHorizontal) {
                        return 'width:'.((int) (($layoutPorKey[$keyColumna] ?? [])['ancho'] ?? 100)).'px;';
                    }
                    $ancho = (int) (($layoutPantallaPorKey[$keyColumna] ?? [])['ancho'] ?? 100);

                    return 'width:'.round(($ancho / $sumaAnchosPantalla) * $pctDatosDisponible, 2).'%;';
                };
            @endphp
            <div class="card-body py-2 border-bottom bg-white">
                <div class="small text-muted">
                    <i class="fa fa-calculator"></i>
                    <strong>{{ number_format((int) $datas->total(), 0, ',', '.') }}</strong> novedad(es)
                    <span class="ml-1" title="Total del filtro completo, no solo de la página">(filtro completo)</span>
                </div>
            </div>
            <div class="tabla-ancha-grilla novedad-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden>
                    <div class="tabla-ancha-scroll-top-inner"></div>
                </div>
                <div class="tabla-ancha-wrap card-body p-0 lw-table-wrap {{ $usaScrollHorizontal ? 'table-responsive lw-table-scroll' : 'lw-table-fit' }}">
                    <table class="tabla-ancha table table-striped table-bordered table-hover mb-0 lw-tabla-grilla" id="tabla-paginada">
                    <thead style="background-color:#85C1E9;color:#17202A;">
                        <tr>
                            @foreach ($columnasVisibles as $keyColumna)
                                @php
                                    $cfg = $layoutPorKey[$keyColumna] ?? null;
                                    $tituloCol = $etiquetasColumnas[$keyColumna] ?? ($catalogoColumnas[$keyColumna]['label'] ?? $keyColumna);
                                    $minLegible = LwGrilla::anchoMinimoLegible($keyColumna, $catalogoColumnas[$keyColumna] ?? [], $tituloCol);
                                    $styleCol = $usaScrollHorizontal
                                        ? $estiloCol($keyColumna).'min-width:'.$minLegible.'px;'
                                        : $estiloCol($keyColumna).'min-width:0;';
                                @endphp
                                @include('sueldos.novedad.partials.workbench_th', [
                                    'key' => $keyColumna,
                                    'styleCol' => $styleCol,
                                    'clsAlinea' => LwGrilla::claseAlineacion($cfg['alinea'] ?? 'izquierda'),
                                    'tituloOverride' => $tituloCol,
                                ])
                            @endforeach
                            <th class="lw-col-acciones col-fija-der-1" data-orderable="false"
                                style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $filasVista = \App\Support\Listado\ListadoAgrupacionSupport::segmentar(
                                $datas,
                                \App\Support\Listado\ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $camposOrdenablesThead),
                                static fn ($row, string $campo): string => NovedadSueldosListadoColumnas::valorCelda($row, $campo),
                                $etiquetasColumnas ?? [],
                                ! empty($cortes['por_clave']) ? $cortes['por_clave'] : null
                            );
                            $colspanGrilla = count($columnasVisibles) + 1;
                            $puedeEditar = can('editar-novedad-sueldos', false);
                            $puedeBorrar = can('borrar-novedad-sueldos', false);
                        @endphp
                        @forelse ($filasVista as $filaVista)
                            @if (($filaVista['type'] ?? '') === 'header')
                                <tr class="lw-group-header lw-group-nivel-{{ (int) ($filaVista['nivel'] ?? 0) }}">
                                    <td colspan="{{ $colspanGrilla }}">
                                        <i class="fa fa-folder-open-o"></i>
                                        <strong>{{ $filaVista['label'] }}:</strong>
                                        {{ $filaVista['valor'] !== '' ? $filaVista['valor'] : '(vacío)' }}
                                        <span class="lw-group-count" title="{{ ! empty($filaVista['count_universo']) ? 'Universo filtrado' : 'Página visible' }}">
                                            {{ number_format((int) ($filaVista['count'] ?? 0), 0, ',', '.') }}
                                        </span>
                                    </td>
                                </tr>
                            @else
                                @php $data = $filaVista['row']; @endphp
                                <tr>
                                    @foreach ($columnasVisibles as $keyColumna)
                                        @include('sueldos.novedad.partials.workbench_celda', [
                                            'key' => $keyColumna,
                                            'data' => $data,
                                            'cfg' => $layoutPorKey[$keyColumna] ?? null,
                                            'styleCol' => $estiloCol($keyColumna),
                                        ])
                                    @endforeach
                                    <td class="lw-col-acciones col-fija-der-1 text-nowrap"
                                        style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">
                                        <div class="lw-acciones-inner">
                                            @if ($puedeEditar)
                                                <a href="{{ route('editar_novedad_sueldos', ['id' => $data->id] + $retornoListadoQuery) }}" class="btn-accion-tabla tooltipsC" title="Editar">
                                                    <i class="fa fa-edit"></i>
                                                </a>
                                            @endif
                                            @if ($puedeBorrar)
                                                <form action="{{ route('eliminar_novedad_sueldos', ['id' => $data->id]) }}" class="d-inline-flex mb-0 form-eliminar" method="POST">
                                                    @csrf @method("delete")
                                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar">
                                                        <i class="fa fa-times-circle text-danger"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ $colspanGrilla }}" class="text-center text-muted py-4">No hay novedades con estos filtros.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>
            @if ($datas->total() > 0)
                <div class="card-footer py-2 d-flex flex-wrap align-items-center justify-content-between">
                    <span class="small text-muted">{{ $datas->firstItem() }}–{{ $datas->lastItem() }} de {{ number_format($datas->total(), 0, ',', '.') }}</span>
                    {{ $datas->appends($filtrosQuery ?? [])->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@include('includes.listado.workbench_columnas_dnd', [
    'rutaGuardarColumnasDnd' => 'guardar_columnas_listado_novedad_sueldos',
    'paraQueryStringDnd' => [NovedadSueldosListadoFiltros::class, 'paraQueryString'],
    'filtrosDnd' => $filtros ?? [],
])
@include('sueldos.empleado.partials.workbench_modales', [
    'rutaGuardarColumnas' => 'guardar_columnas_listado_novedad_sueldos',
    'rutaGuardarVista' => 'guardar_vista_listado_novedad_sueldos',
    'rutaEliminarVista' => 'eliminar_vista_listado_novedad_sueldos',
    'rutaPreview' => 'preview_workbench_novedad_sueldos',
    'rutaGuardarEtiquetas' => 'guardar_etiquetas_listado_novedad_sueldos',
    'camposOrdenables' => NovedadSueldosListadoFiltros::camposOrdenables(),
    'etiquetaMenuPadre' => 'Novedades',
])
@endsection
