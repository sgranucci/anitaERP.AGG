@extends("theme.$theme.layout")
@section('titulo')
    Recepciones de proveedores
@endsection

@section("styles")
<link rel="stylesheet" href="{{ asset('assets/css/listado-workbench.css') }}?v={{ filemtime(public_path('assets/css/listado-workbench.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
    .lw-workbench .cp-grilla-ancha {
        --tabla-ancha-der: 11rem;
    }
    .lw-workbench .cp-grilla-ancha th.lw-col-acciones,
    .lw-workbench .cp-grilla-ancha td.lw-col-acciones {
        width: var(--tabla-ancha-der);
        min-width: var(--tabla-ancha-der);
        max-width: var(--tabla-ancha-der);
        white-space: nowrap;
        overflow: visible;
        vertical-align: middle;
        text-align: center;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
    }
    .lw-workbench .cp-grilla-ancha .lw-acciones-inner form {
        display: inline-flex;
        align-items: center;
        margin: 0;
        padding: 0;
        border: 0;
        flex: 0 0 auto;
    }
    .lw-workbench.lw-cp-grilla #tabla-paginada thead th {
        font-size: 0.78rem;
        padding: 0.28rem 0.35rem;
        line-height: 1.15;
    }
    .lw-workbench.lw-cp-grilla #tabla-paginada tbody td {
        font-size: 0.8rem;
        padding: 0.28rem 0.35rem;
        line-height: 1.2;
        vertical-align: middle;
    }
    .lw-workbench.lw-cp-grilla #tabla-paginada .badge {
        font-size: 0.7rem;
        padding: 0.15em 0.4em;
    }
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha th.cp-col-compacta,
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha td.cp-col-compacta,
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha th.cp-col-empresa,
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha td.cp-col-empresa,
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha td.cp-col-numero {
        white-space: nowrap;
        word-break: normal;
    }
    .lw-workbench .cp-grilla-ancha .lw-table-fit .tabla-ancha td.cp-col-texto {
        white-space: normal;
        word-break: break-word;
    }
</style>
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
@php
    $qbeGruposJs = public_path('assets/pages/scripts/listado/workbench-qbe-grupos.js');
    $ordenJs = public_path('assets/pages/scripts/listado/workbench-orden.js');
    $agruparJs = public_path('assets/pages/scripts/listado/workbench-agrupar.js');
    $disenadorJs = public_path('assets/pages/scripts/listado/workbench-disenador-preview.js');
    $vistaGuardarJs = public_path('assets/pages/scripts/listado/workbench-vista-guardar.js');
    $workbenchJs = public_path('assets/pages/scripts/stock/recepcion_proveedor/workbench.js');
    $columnasDndJs = public_path('assets/pages/scripts/listado/workbench-columnas-dnd.js');
    $tablaAnchaJs = public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js');
@endphp
<script src="{{ asset('assets/pages/scripts/listado/workbench-qbe-grupos.js') }}?v={{ file_exists($qbeGruposJs) ? filemtime($qbeGruposJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-orden.js') }}?v={{ file_exists($ordenJs) ? filemtime($ordenJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-agrupar.js') }}?v={{ file_exists($agruparJs) ? filemtime($agruparJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-disenador-preview.js') }}?v={{ file_exists($disenadorJs) ? filemtime($disenadorJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-vista-guardar.js') }}?v={{ file_exists($vistaGuardarJs) ? filemtime($vistaGuardarJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/workbench.js') }}?v={{ file_exists($workbenchJs) ? filemtime($workbenchJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-columnas-dnd.js') }}?v={{ file_exists($columnasDndJs) ? filemtime($columnasDndJs) : time() }}"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ file_exists($tablaAnchaJs) ? filemtime($tablaAnchaJs) : time() }}"></script>
@include('stock.recepcion_proveedor.partials.banner_confirmando_styles')
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/confirmar.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/confirmar.js')) ?: time() }}" type="text/javascript"></script>
@if (can('cambiar-cotizacion-recepcion-proveedor', false))
<script>
window.abrirRecalcularTraTito = @json(session('abrir_recalcular_tra_tito'));
</script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/cambiar_cotizacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/cambiar_cotizacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/recalcular_tra_tito.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/recalcular_tra_tito.js')) ?: time() }}" type="text/javascript"></script>
@endif
@include('compras.partials.documentos_relacionados_circuito_script')
@endsection

@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Listado\ListadoOrdenamientoSupport;
    use App\Support\Listado\QueryRetornoListado;
    use App\Support\Stock\RecepcionProveedorListadoColumnas;
    use App\Support\Stock\RecepcionProveedorListadoFiltros;

    $columnasVisibles = $columnasVisibles ?? [];
    $empresaScope = $filtros['empresa_scope'] ?? 'una';
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $estadoActual = (string) ($filtros['estado'] ?? \App\Support\Stock\RecepcionProveedorEstados::FILTRO_TODOS);
    $limpiarUrl = route('recepcion_proveedor', ['limpiar_filtros' => 1]);
    $retornoListadoQuery = QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $camposOrdenablesThead = RecepcionProveedorListadoFiltros::camposOrdenables();
    $ordenActualThead = ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $camposOrdenablesThead);
    $qsQuitarOrden = $filtrosQuery ?? [];
    unset($qsQuitarOrden['sort']);
    $qsQuitarOrden['quitar_orden'] = 1;
    $urlQuitarOrden = route('recepcion_proveedor', $qsQuitarOrden);
@endphp

@section('contenido')
@include('compras.partials.documentos_relacionados_circuito_modal')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info lw-workbench lw-cp-grilla shadow-sm">
            <div class="card-header lw-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0"><i class="fa fa-truck"></i> Recepciones de proveedores</h3>
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center justify-content-end" style="gap:.4rem;">
                    @if (can('editar-configuracion-recepcion-proveedor', false))
                        <a href="{{ route('configuracion_recepcion_proveedor') }}" class="btn btn-outline-secondary btn-sm" title="Configuración contable y tolerancias">
                            <i class="fa fa-fw fa-cogs"></i> Configuración
                        </a>
                    @endif
                    @include('includes.stock.boton-manual-recepcion-movstock')
                    @if (can('crear-recepcion-proveedor', false))
                        <a href="{{ route('crear_recepcion_proveedor', $retornoListadoQuery) }}" class="btn btn-light btn-sm">
                            <i class="fa fa-fw fa-plus-circle"></i> Nueva recepción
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
            <form method="get" action="{{ route('recepcion_proveedor') }}" id="form-filtros-recepcion" class="mb-0">
                <input type="hidden" name="filtro_busqueda_rapida" id="filtro_busqueda_rapida" value="">
                <input type="hidden" name="filtro_modo" id="filtro_modo" value="{{ $filtros['modo'] ?? 'todos' }}">
                <input type="hidden" name="filtro_valor" id="filtro_valor" value="{{ $filtros['valor'] ?? '' }}">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @if ($empresaScope === 'todas')
                    <input type="hidden" name="empresa_todas" value="1">
                @elseif ($empresaActual > 0)
                    <input type="hidden" name="empresa_id" value="{{ $empresaActual }}">
                @endif
                @if ($estadoActual === \App\Support\Stock\RecepcionProveedorEstados::FILTRO_TODOS)
                    <input type="hidden" name="estado_todas" value="1">
                @else
                    <input type="hidden" name="estado" value="{{ $estadoActual }}">
                @endif
                @php
                    $diferenciasHidden = RecepcionProveedorListadoFiltros::normalizarDiferencias((array) ($filtros['diferencias'] ?? []));
                @endphp
                @if ($diferenciasHidden !== [])
                    <input type="hidden" name="diferencia" value="{{ implode(',', $diferenciasHidden) }}">
                @endif
                @if ($vistaActiva ?? null)
                    <input type="hidden" name="vista_id" value="{{ $vistaActiva->id }}">
                @elseif (! empty($filtros['vista_estandar']))
                    <input type="hidden" name="vista_estandar" value="1">
                @endif
                <div class="lw-toolbar">
                    <div class="lw-toolbar-left">
                        <select id="lw-vista-select" class="form-control form-control-sm lw-vista-select"
                                data-base-url="{{ route('recepcion_proveedor') }}"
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
                        <button type="button" class="btn btn-sm btn-outline-info collapsed" data-toggle="collapse" data-target="#lw-analisis-panel" aria-expanded="false" title="Gráfico y color de fila">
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
                               placeholder="Texto o número"
                               autocomplete="off">
                        <button type="button" id="btn-lw-buscar-rapida" class="btn btn-sm btn-primary">
                            <i class="fa fa-search"></i>
                        </button>
                        @if (RecepcionProveedorListadoFiltros::tieneCriteriosTexto($filtros ?? []))
                            <a href="{{ $limpiarUrl }}" class="btn btn-sm btn-outline-warning">
                                <i class="fa fa-eraser"></i> Limpiar filtros
                            </a>
                        @endif
                        @if (($ordenActualThead ?? []) !== [])
                            @php
                                $partesOrdenBarra = [];
                                foreach ($ordenActualThead as $criterioOrdenBarra) {
                                    $campoOrdenBarra = (string) ($criterioOrdenBarra['campo'] ?? '');
                                    $etiquetaOrdenBarra = ($etiquetasColumnas ?? [])[$campoOrdenBarra]
                                        ?? ($camposOrdenablesThead[$campoOrdenBarra]['label'] ?? $campoOrdenBarra);
                                    $flechaOrdenBarra = ($criterioOrdenBarra['dir'] ?? '') === 'desc' ? '↓' : '↑';
                                    $partesOrdenBarra[] = trim($etiquetaOrdenBarra.' '.$flechaOrdenBarra);
                                }
                                $textoOrdenBarra = implode(' · ', $partesOrdenBarra);
                            @endphp
                            <span class="btn btn-sm btn-info lw-orden-recordado" title="Este orden queda recordado para su usuario">
                                <i class="fa fa-sort-amount-down"></i> {{ $textoOrdenBarra }}
                            </span>
                            <a href="{{ $urlQuitarOrden }}" class="btn btn-sm btn-outline-secondary" title="Olvida el orden elegido y vuelve al orden estándar (más reciente primero)">
                                <i class="fa fa-undo"></i> Orden estándar
                            </a>
                        @endif
                    </div>
                </div>
                @include('stock.recepcion_proveedor.partials.filtros_externos')
                @include('stock.recepcion_proveedor.partials.workbench_qbe')
                @php
                    $ejesVisual = RecepcionProveedorListadoFiltros::camposOrdenables();
                    $medidasVisual = \App\Support\Listado\ListadoVisualSupport::medidasDisponibles($ejesVisual);
                    $lienzoVisual = true;
                @endphp
                @include('includes.listado.workbench_visual')
            </form>
            @include('includes.listado.workbench_grafico', [
                'recursoVisual' => RecepcionProveedorListadoColumnas::RECURSO,
                'rutaListadoVisual' => 'recepcion_proveedor',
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
                $usaScrollHorizontal = count($columnasVisibles) > 14
                    || LwGrilla::debeUsarScrollHorizontal($grillaLayout ?? [], LwGrilla::ANCHO_PRESUPUESTO_PANTALLA + 280);
                $anchoAcciones = 176;
            @endphp
            <div class="tabla-ancha-grilla cp-grilla-ancha" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden>
                    <div class="tabla-ancha-scroll-top-inner"></div>
                </div>
                <div class="tabla-ancha-wrap card-body p-0 lw-table-wrap {{ $usaScrollHorizontal ? 'table-responsive lw-table-scroll' : 'lw-table-fit' }}">
                    <table class="tabla-ancha table table-striped table-bordered table-hover mb-0 lw-tabla-grilla" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            @foreach ($columnasVisibles as $keyColumna)
                                @php
                                    $cfg = $layoutPorKey[$keyColumna] ?? null;
                                    $cfgPantalla = $layoutPantallaPorKey[$keyColumna] ?? $cfg;
                                    $ancho = (int) ($cfgPantalla['ancho'] ?? 100);
                                    $tituloCol = $etiquetasColumnas[$keyColumna] ?? ($catalogoColumnas[$keyColumna]['label'] ?? $keyColumna);
                                    $styleCol = '';
                                    if ($usaScrollHorizontal) {
                                        $minLegible = LwGrilla::anchoMinimoLegible(
                                            $keyColumna,
                                            $catalogoColumnas[$keyColumna] ?? [],
                                            $tituloCol
                                        );
                                        $styleCol = 'width:'.$ancho.'px;min-width:'.$minLegible.'px;';
                                    }
                                @endphp
                                @include('stock.recepcion_proveedor.partials.workbench_th', [
                                    'key' => $keyColumna,
                                    'styleCol' => $styleCol,
                                    'cfg' => $cfg,
                                ])
                            @endforeach
                            <th class="lw-col-acciones" data-orderable="false"
                                style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($coleccion as $row)
                        @php
                            $tonoFila = \App\Support\Listado\ListadoVisualSupport::tonoFila(
                                $row,
                                $filtros['formato'] ?? [],
                                static fn ($fila, $key) => RecepcionProveedorListadoColumnas::valorCelda($fila, $key)
                            );
                            $tieneDiff = $row->fl_precio_diferencia || $row->fl_diferencia_cantidad || $row->fl_articulo_extra || $row->fl_faltante_oc;
                            $esBorrador = ($row->estado ?? '') === 'BORRADOR';
                            $precioPendiente = ! empty($row->fl_precio_pendiente_aprobacion);
                        @endphp
                        <tr @class([
                            'table-info' => $precioPendiente,
                            'table-secondary' => ! $precioPendiente && $esBorrador,
                            'table-warning' => ! $precioPendiente && ! $esBorrador && $tieneDiff,
                            'lw-tono-danger' => $tonoFila === 'danger',
                            'lw-tono-warning' => $tonoFila === 'warning',
                            'lw-tono-success' => $tonoFila === 'success',
                        ])>
                            @foreach ($columnasVisibles as $keyColumna)
                                @include('stock.recepcion_proveedor.partials.workbench_celda', [
                                    'key' => $keyColumna,
                                    'data' => $row,
                                    'retornoListadoQuery' => $retornoListadoQuery,
                                ])
                            @endforeach
                            <td class="lw-col-acciones text-nowrap"
                                style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">
                                <div class="lw-acciones-inner">
                                @include('stock.recepcion_proveedor.partials.boton_imprimir_com_pdf', [
                                    'recepcionId' => $row->id,
                                    'modo' => 'tabla',
                                ])
                                @if (can('listar-recepcion-proveedor', false) || can('editar-recepcion-proveedor', false))
                                <button type="button"
                                        class="btn-accion-tabla tooltipsC text-info js-circuito-documentos-relacionados"
                                        title="Documentos relacionados (RQ, OC, factura, OP)"
                                        data-url="{{ route('recepcion_proveedor_documentos_relacionados', ['id' => $row->id]) }}"
                                        data-numero="COM {{ $row->numerorecepcion }}">
                                    <i class="fa fa-sitemap"></i>
                                </button>
                                @endif
                                @if (can('editar-recepcion-proveedor', false) || can('actualizar-recepcion-proveedor', false))
                                <a href="{{ route('editar_recepcion_proveedor', array_merge(['id' => $row->id], $retornoListadoQuery)) }}" class="btn-accion-tabla tooltipsC" title="{{ $row->estado === 'BORRADOR' ? 'Editar borrador' : 'Ver recepción' }}">
                                    <i class="fa fa-edit"></i>
                                </a>
                                @endif
                                @if($row->estado === 'BORRADOR' && can('actualizar-recepcion-proveedor', false))
                                <a href="{{ route('editar_recepcion_proveedor', array_merge(['id' => $row->id, 'enfocar_oc' => 1], $retornoListadoQuery)) }}"
                                   class="btn-accion-tabla tooltipsC" title="Cambiar orden de compra">
                                    <i class="fa fa-exchange text-warning"></i>
                                </a>
                                @endif
                                @if($row->estado === 'BORRADOR' && can('confirmar-recepcion-proveedor', false) && ! $precioPendiente)
                                <form action="{{ route('confirmar_recepcion_proveedor', $row->id) }}" class="d-inline form-confirmar-recepcion" method="POST"
                                      data-confirm-msg="¿Confirmar recepción {{ $row->numerorecepcion }}? Generará movimiento de stock y asiento contable.">
                                    @csrf
                                    <button type="submit" class="btn-accion-tabla tooltipsC" title="Confirmar recepción">
                                        <i class="fa fa-check text-success"></i>
                                    </button>
                                </form>
                                @endif
                                @if($row->estado === 'CONFIRMADA' && can('cambiar-cotizacion-recepcion-proveedor', false))
                                <button type="button"
                                        class="btn-accion-tabla tooltipsC btn-cambiar-cotizacion-recepcion"
                                        title="Cambiar cotización"
                                        data-id="{{ $row->id }}"
                                        data-numero="{{ $row->numerorecepcion }}"
                                        data-cotizacion="{{ rtrim(rtrim(number_format((float) ($row->cotizacion ?? 1), 6, '.', ''), '0'), '.') }}">
                                    <i class="fas fa-dollar-sign text-info"></i>
                                </button>
                                @endif
                                @if($row->estado === 'BORRADOR' && can('borrar-recepcion-proveedor', false))
                                <form action="{{ route('eliminar_recepcion_proveedor', ['id' => $row->id]) }}" class="d-inline form-eliminar" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar borrador">
                                        <i class="fa fa-trash text-danger"></i>
                                    </button>
                                </form>
                                @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ count($columnasVisibles) + 1 }}" class="text-center text-muted py-4">No hay recepciones con estos filtros.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </div>
        </div>
    </div>
</div>
{{ $coleccion->appends($filtrosQuery ?? [])->links() }}
{{-- Reordenar/ocultar columnas en thead; agregar = Diseñar vista. --}}
@include('includes.listado.workbench_columnas_dnd', [
    'rutaGuardarColumnasDnd' => 'guardar_columnas_listado_recepcion_proveedor',
    'paraQueryStringDnd' => [\App\Support\Stock\RecepcionProveedorListadoFiltros::class, 'paraQueryString'],
    'filtrosDnd' => $filtros ?? [],
])
@include('stock.recepcion_proveedor.partials.workbench_modales')

@include('stock.recepcion_proveedor.partials.modal_cambiar_cotizacion')
@if (can('cambiar-cotizacion-recepcion-proveedor', false))
@include('stock.recepcion_proveedor.partials.modal_recalcular_tra_tito')
<input type="hidden" id="rp-preview-recalcular-tra-tito-url" value="{{ route('recepcion_proveedor_preview_recalcular_tra_tito', ['id' => '__ID__']) }}">
<input type="hidden" id="rp-aplicar-recalcular-tra-tito-url" value="{{ route('recepcion_proveedor_aplicar_recalcular_tra_tito', ['id' => '__ID__']) }}">
@endif
@endsection
