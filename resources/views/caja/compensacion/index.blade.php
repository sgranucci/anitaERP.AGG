@extends("theme.$theme.layout")
@section('titulo')
    Compensación cliente-proveedor
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/listado-workbench.css') }}?v={{ @filemtime(public_path('assets/css/listado-workbench.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-qbe-grupos.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-qbe-grupos.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-orden.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-orden.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-agrupar.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-agrupar.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-disenador-preview.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-disenador-preview.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-vista-guardar.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-vista-guardar.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/caja/compensacion/workbench.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/compensacion/workbench.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-columnas-dnd.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-columnas-dnd.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
@if (($graficoCmp['total'] ?? 0) > 0)
<script src="{{ asset('assets/lte/plugins/chart.js/Chart.min.js') }}"></script>
<script>
(function () {
    var datos = @json($graficoCmp ?? []);
    var grafico = null;
    function dibujar() {
        var canvas = document.getElementById('cmp-grafico-estado');
        if (!canvas || typeof Chart === 'undefined' || !datos.labels || !datos.labels.length) {
            return;
        }
        if (!grafico) {
            grafico = new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: datos.labels,
                    datasets: [{
                        label: 'Importe',
                        data: datos.montos,
                        backgroundColor: '#85C1E9',
                        borderColor: '#2471A3',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    legend: { display: false },
                    tooltips: {
                        callbacks: {
                            label: function (item) {
                                var i = item.index;
                                var monto = datos.montos[i] || 0;
                                var cant = datos.cantidades[i] || 0;
                                return monto.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                    + ' · ' + cant + ' CMP';
                            }
                        }
                    },
                    scales: {
                        yAxes: [{ ticks: { beginAtZero: true } }],
                        xAxes: [{ ticks: { autoSkip: false, maxRotation: 40, minRotation: 0 } }]
                    }
                }
            });
            return;
        }
        grafico.resize();
    }
    var panel = document.getElementById('cmp-grafico-body');
    if (panel && window.jQuery) {
        window.jQuery(panel).on('shown.bs.collapse', dibujar);
    }
})();
</script>
@endif
@endsection

@php
    use App\Support\Caja\CompensacionListadoFiltros;
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $estadoActual = (string) ($filtros['estado'] ?? '');
    $qbeAbierto = \App\Support\Listado\ListadoQbeSupport::tieneCriterios($filtros['qbe'] ?? []);
    $camposOrdenablesThead = CompensacionListadoFiltros::camposOrdenables();
    $ordenActualThead = \App\Support\Listado\ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $camposOrdenablesThead);
    $qsQuitarOrden = $filtrosQuery ?? [];
    unset($qsQuitarOrden['sort']);
    $qsQuitarOrden['quitar_orden'] = 1;
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info lw-workbench shadow-sm">
            <div class="card-header lw-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Compensación cliente-proveedor</h3>
                <div class="card-tools ml-auto d-flex flex-wrap" style="gap:.4rem;">
                    @if (can('administrar-vinculo-compensacion', false))
                        <a href="{{ route('compensacion_vinculos') }}" class="btn btn-light btn-sm"><i class="fa fa-link"></i> Vínculos</a>
                    @endif
                    @if (can('editar-configuracion-compensacion', false))
                        <a href="{{ route('editar_configuracion_compensacion') }}" class="btn btn-light btn-sm"><i class="fa fa-cog"></i> Config</a>
                    @endif
                    @if (can('crear-compensacion-cliente-proveedor', false))
                        <a href="{{ route('crear_compensacion', array_filter(['empresa_id' => $empresaActual])) }}" class="btn btn-light btn-sm">
                            <i class="fa fa-plus"></i> Nueva CMP
                        </a>
                    @endif
                </div>
            </div>
            @if (! ($workbenchListo ?? false))
                <div class="alert alert-warning mb-0"><strong>Migración pendiente.</strong> Las vistas guardadas requieren <code>listado_vista</code>.</div>
            @endif
            <form method="get" action="{{ route('compensacion_cliente_proveedor') }}" id="form-filtros-compensacion" class="mb-0">
                <input type="hidden" name="filtro_busqueda_rapida" id="filtro_busqueda_rapida" value="">
                <input type="hidden" name="filtro_modo" id="filtro_modo" value="{{ $filtros['modo'] ?? 'todos' }}">
                <input type="hidden" name="filtro_valor" id="filtro_valor" value="{{ $filtros['valor'] ?? '' }}">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @if (($filtros['empresa_scope'] ?? 'todas') === 'todas')
                    <input type="hidden" name="empresa_todas" value="1">
                @elseif ($empresaActual > 0)
                    <input type="hidden" name="empresa_id" value="{{ $empresaActual }}">
                @endif
                @if ($estadoActual !== '')
                    <input type="hidden" name="filtro_estado" value="{{ $estadoActual }}">
                @endif
                @if ($vistaActiva)
                    <input type="hidden" name="vista_id" value="{{ $vistaActiva->id }}">
                @endif
                <div class="lw-toolbar">
                    <div class="lw-toolbar-left">
                        <select id="lw-vista-select" class="form-control form-control-sm lw-vista-select"
                                data-base-url="{{ route('compensacion_cliente_proveedor') }}"
                                @if (! ($workbenchListo ?? false)) disabled @endif>
                            <option value="">Vista estándar</option>
                            @foreach (($vistasListado ?? []) as $vista)
                                <option value="{{ $vista->id }}" @if ($vistaActiva && (int) $vistaActiva->id === (int) $vista->id) selected @endif>
                                    {{ $vista->nombre }}{{ $vista->es_default ? ' ★' : '' }}{{ $vista->compartida ? ' (compartida)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-sm btn-primary" data-toggle="modal" data-target="#modal-lw-grilla"
                                @if (! ($workbenchListo ?? false)) disabled @endif>
                            <i class="fa fa-th"></i> Diseñar vista
                        </button>
                        <button type="button" class="btn btn-sm {{ $qbeAbierto ? 'btn-info' : 'btn-outline-info collapsed' }}"
                                data-toggle="collapse" data-target="#lw-qbe-panel">
                            <i class="fa fa-filter"></i> Consulta avanzada
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle="modal" data-target="#modal-lw-etiquetas"
                                @if (! ($workbenchListo ?? false)) disabled @endif>
                            <i class="fa fa-font"></i> Defaults instalación
                        </button>
                    </div>
                    <div class="lw-toolbar-right">
                        <input type="search" id="lw-search-rapida" class="form-control form-control-sm lw-search-rapida"
                               value="{{ ($filtros['modo'] ?? '') !== 'qbe' ? ($filtros['valor'] ?? '') : '' }}"
                               placeholder="Texto o número" autocomplete="off">
                        <button type="button" id="btn-lw-buscar-rapida" class="btn btn-sm btn-primary"><i class="fa fa-search"></i></button>
                        @if (CompensacionListadoFiltros::tieneCriteriosAplicados($filtros))
                            <a href="{{ route('compensacion_cliente_proveedor', ['limpiar_filtros' => 1]) }}" class="btn btn-sm btn-outline-warning">
                                <i class="fa fa-eraser"></i> Limpiar filtros
                            </a>
                        @endif
                        @if ($ordenActualThead !== [])
                            <a href="{{ route('compensacion_cliente_proveedor', $qsQuitarOrden) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="fa fa-undo"></i> Orden estándar
                            </a>
                        @endif
                    </div>
                </div>
                <div class="px-3 py-2 border-bottom bg-white">
                    @php
                        $qsEmpresaTodas = $filtrosQuery ?? [];
                        unset($qsEmpresaTodas['empresa_id']);
                        $qsEmpresaTodas['empresa_todas'] = 1;
                        $qsEstadoTodos = $filtrosQuery ?? [];
                        unset($qsEstadoTodos['filtro_estado']);
                    @endphp
                    <div class="d-flex flex-wrap align-items-center mb-1" style="gap:.35rem;">
                        <strong class="small mr-1">Empresa:</strong>
                        <a href="{{ route('compensacion_cliente_proveedor', $qsEmpresaTodas) }}"
                           class="btn btn-sm {{ ($filtros['empresa_scope'] ?? 'todas') === 'todas' ? 'btn-primary' : 'btn-outline-primary' }}">Todas</a>
                        @foreach ($empresa_query as $empresa)
                            @php
                                $qsEmpresa = $filtrosQuery ?? [];
                                unset($qsEmpresa['empresa_todas']);
                                $qsEmpresa['empresa_id'] = $empresa->id;
                            @endphp
                            <a href="{{ route('compensacion_cliente_proveedor', $qsEmpresa) }}"
                               class="btn btn-sm {{ $empresaActual === (int) $empresa->id ? 'btn-primary' : 'btn-outline-primary' }}">{{ $empresa->nombre }}</a>
                        @endforeach
                    </div>
                    <div class="d-flex flex-wrap align-items-center" style="gap:.35rem;">
                        <strong class="small mr-1">Estado:</strong>
                        <a href="{{ route('compensacion_cliente_proveedor', $qsEstadoTodos) }}"
                           class="btn btn-sm {{ $estadoActual === '' ? 'btn-info' : 'btn-outline-info' }}">Todos</a>
                        @foreach ($estados as $estadoChip)
                            @php
                                $qsEstado = $filtrosQuery ?? [];
                                $qsEstado['filtro_estado'] = $estadoChip;
                            @endphp
                            <a href="{{ route('compensacion_cliente_proveedor', $qsEstado) }}"
                               class="btn btn-sm {{ $estadoActual === $estadoChip ? 'btn-info' : 'btn-outline-info' }}">{{ str_replace('_', ' ', $estadoChip) }}</a>
                        @endforeach
                    </div>
                </div>
                @include('caja.compensacion.partials.workbench_qbe')
            </form>
            <div class="px-3 py-2 border-bottom bg-white d-flex flex-wrap align-items-center justify-content-between" style="gap:.5rem;">
                <div>
                    <strong>{{ number_format($coleccion->total(), 0, ',', '.') }}</strong> compensaciones
                    · Importe total <strong>{{ number_format((float) $totalImporte, 2, ',', '.') }}</strong>
                </div>
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'listar_compensacion',
                    'queryparams' => $filtrosQuery ?? [],
                ])
            </div>
            @if (($graficoCmp['total'] ?? 0) > 0)
                <div class="px-3 pt-2 border-bottom bg-white">
                    <button type="button" class="btn btn-sm btn-outline-secondary collapsed" data-toggle="collapse"
                            data-target="#cmp-grafico-body" aria-expanded="false">
                        <i class="fa fa-bar-chart"></i> Importe por estado
                    </button>
                    <div id="cmp-grafico-body" class="collapse mt-2">
                        <div style="height:220px;">
                            <canvas id="cmp-grafico-estado"></canvas>
                        </div>
                    </div>
                </div>
            @endif
            <div class="px-3 pt-2">
                @include('includes.listado.workbench_cortes', ['cortes' => $cortes ?? []])
            </div>
            @php
                $layoutPorKey = collect($grillaLayout)->keyBy('key')->all();
                $layoutPantalla = LwGrilla::escalarAnchosParaPantalla($grillaLayout);
                $layoutPantallaPorKey = collect($layoutPantalla)->keyBy('key')->all();
                $sumaAnchos = max(1, LwGrilla::sumaAnchosVisibles($layoutPantalla));
                $usaScroll = LwGrilla::debeUsarScrollHorizontal($grillaLayout);
            @endphp
            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                <div class="tabla-ancha-wrap card-body p-0 lw-table-wrap {{ $usaScroll ? 'table-responsive lw-table-scroll' : 'lw-table-fit' }}">
                    <table class="tabla-ancha table table-striped table-bordered table-hover mb-0 lw-tabla-grilla" id="tabla-paginada">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                @foreach ($columnasVisibles as $keyColumna)
                                    @php
                                        $cfg = $layoutPorKey[$keyColumna] ?? null;
                                        $ancho = (int) (($layoutPantallaPorKey[$keyColumna] ?? $cfg)['ancho'] ?? 100);
                                        $styleCol = $usaScroll
                                            ? 'width:'.$ancho.'px;min-width:'.$ancho.'px;'
                                            : 'width:'.round(($ancho / $sumaAnchos) * 92, 2).'%;min-width:0;';
                                    @endphp
                                    @include('caja.compensacion.partials.workbench_th', ['key' => $keyColumna, 'cfg' => $cfg, 'styleCol' => $styleCol])
                                @endforeach
                                <th class="lw-col-acciones" data-orderable="false">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($coleccion as $data)
                                <tr>
                                    @foreach ($columnasVisibles as $keyColumna)
                                        @include('caja.compensacion.partials.workbench_celda', [
                                            'key' => $keyColumna,
                                            'data' => $data,
                                            'cfg' => $layoutPorKey[$keyColumna] ?? null,
                                        ])
                                    @endforeach
                                    <td class="lw-col-acciones text-nowrap">
                                        <a href="{{ route('consultar_compensacion', ['id' => $data->id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                                           class="btn-accion-tabla tooltipsC" title="Consultar CMP" target="_blank" rel="noopener">
                                            <i class="fa fa-edit"></i>
                                        </a>
                                        <a href="{{ route('pdf_compensacion', $data->id) }}" class="btn-accion-tabla tooltipsC" title="Comprobante PDF">
                                            <i class="fa fa-file-pdf text-danger"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($columnasVisibles) + 1 }}" class="text-center text-muted py-4">Sin compensaciones.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
{{ $coleccion->appends($filtrosQuery ?? [])->links() }}
@include('includes.listado.workbench_columnas_dnd', [
    'rutaGuardarColumnasDnd' => 'guardar_columnas_listado_compensacion',
    'paraQueryStringDnd' => [\App\Support\Caja\CompensacionListadoFiltros::class, 'paraQueryString'],
    'filtrosDnd' => $filtros ?? [],
])
@include('caja.compensacion.partials.workbench_modales')
@endsection
