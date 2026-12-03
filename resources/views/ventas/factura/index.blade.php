@extends("theme.$theme.layout")
@section('titulo')
Comprobantes de Venta
@endsection

@section("scripts")
<link rel="stylesheet" href="{{ asset('assets/css/listado-workbench.css') }}?v={{ @filemtime(public_path('assets/css/listado-workbench.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/includes/listado-filtros.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/factura/filtro.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-columnas-dnd.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/listado/workbench-columnas-dnd.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/factura/workbench.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/workbench.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}" type="text/javascript"></script>
@endsection

<?php
use App\Support\Ventas\FacturaListadoColumnas;
use App\Support\Ventas\FacturaListadoFiltros;
use App\Support\Ventas\FacturaListadoSupport;
use App\Support\Ventas\VentasListadoEtiquetasSupport;
?>

@section('contenido')
@php
    $periodoTexto = FacturaListadoFiltros::formatearPeriodoTexto($filtros ?? []);
    $repartoTexto = FacturaListadoFiltros::formatearRepartoTexto($filtros ?? []);
    $ordenActual = FacturaListadoFiltros::normalizarOrden($filtros['orden'] ?? null);
    $tieneSortColumna = FacturaListadoFiltros::tieneSortColumna($filtros ?? []);
    $qsOrdenReparto = FacturaListadoFiltros::paraQueryString(
        FacturaListadoFiltros::conOrden($filtros ?? [], FacturaListadoFiltros::ORDEN_REPARTO)
    );
    $qsOrdenId = FacturaListadoFiltros::paraQueryString(
        FacturaListadoFiltros::conOrden($filtros ?? [], FacturaListadoFiltros::ORDEN_ID)
    );
    $qsQuitarOrden = FacturaListadoFiltros::paraQueryString(
        FacturaListadoFiltros::sinSortColumna($filtros ?? [])
    );
    $etiqTransporte = VentasListadoEtiquetasSupport::etiquetaTransporte();
    $etiqTransporteLc = mb_strtolower($etiqTransporte);
    $columnasVisibles = $columnasVisibles ?? FacturaListadoColumnas::defaultsVisibles();
    $catalogoColumnas = $catalogoColumnas ?? FacturaListadoColumnas::catalogoActivo();
    $camposOrdenablesThead = FacturaListadoColumnas::camposOrdenables();
    $ordenActualThead = is_array($filtros['sort'] ?? null) ? $filtros['sort'] : [];
    $layoutPorKey = [];
    foreach (($grillaLayout ?? []) as $filaLayout) {
        $layoutPorKey[$filaLayout['key']] = $filaLayout;
    }
    $colspanGrilla = count($columnasVisibles) + 1;
    $puedeVerCliente = can('editar-clientes', false) || can('listar-clientes', false);
    $puedeVerFactura = can('editar-factura', false) || can('listar-factura', false);
    $puedeVerTransporte = can('editar-transportes', false) || can('listar-transportes', false);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @if (!empty($anitaReplicaSemaforo))
            <div class="alert alert-warning py-2 mb-2">
                <i class="fas fa-exclamation-triangle"></i>
                Hay comprobantes con r&eacute;plica a Anita pendiente o en error.
                El cron de regrabado reintenta peri&oacute;dicamente; revis&aacute; el badge en la columna Comprobante.
            </div>
        @endif
        <div class="card card-info lw-workbench factura-index-grilla">
            <div class="card-header">
                <h3 class="card-title">Comprobantes de venta</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    <button type="button" class="btn btn-outline-light btn-sm mr-1 mb-1" data-toggle="modal" data-target="#modal-lw-grilla"
                            title="Ordenar, mostrar u ocultar columnas (se recuerda por usuario)">
                        <i class="fa fa-th"></i> Diseñar vista
                    </button>
                    @include('includes.ventas.link_mi_impresora', ['claseBtnMiImpresora' => 'btn btn-outline-secondary btn-sm mr-1'])
                    @if (can('listar-asignacion-remito-factura', false))
                        <a href="{{ route('asignacion_remito_factura') }}" class="btn btn-outline-secondary btn-sm mr-1" style="color:#fff;">
                            <i class="fa fa-link"></i> Asignar remitos
                        </a>
                    @endif
                    @if (can('generar-nota-de-credito', false))
                        <a href="{{ route('crear_factura', ['modo' => 'nc']) }}" class="btn btn-outline-light btn-sm mr-1 mb-1" title="Nota de crédito: buscar factura por artículo">
                            <i class="fa fa-undo"></i> Nota de crédito
                        </a>
                    @endif
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-factura',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => FacturaListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => route('factura', array_merge(
                            FacturaListadoFiltros::paraQueryStringEmpresa($filtros ?? []),
                            ['limpiar_filtros' => 1]
                        )),
                        'placeholder' => 'Búsqueda rápida (cliente, comprobante, empresa, '.$etiqTransporteLc.')…',
                        'toggleTarget' => '#panel-filtros-factura',
                        'toggleId' => 'btn-toggle-filtros-factura',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_factura'),
                        'nuevoRegistroCan' => 'crear-factura',
                        'nuevoRegistroLabel' => 'Nuevo comprobante',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('factura') }}" id="form-filtros-factura" class="mb-0">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @include('ventas.factura.partials.filtros_listado')
            </form>
            @include('ventas.factura.partials.filtros_externos')
            <div class="card-body p-0">
                <div class="px-3 py-2 border-bottom bg-white d-flex flex-wrap align-items-center justify-content-between">
                    <div class="d-flex flex-wrap align-items-center mb-1 mb-md-0" style="gap:.35rem;">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Orden del listado">
                            <a href="{{ route('factura', $qsOrdenReparto) }}"
                               class="btn {{ $ordenActual === FacturaListadoFiltros::ORDEN_REPARTO ? 'btn-warning' : 'btn-outline-secondary' }}"
                               title="Agrupar por código de {{ $etiqTransporteLc }} (mayor a menor)">
                                <i class="fa fa-truck"></i> {{ VentasListadoEtiquetasSupport::porTransporte() }}
                            </a>
                            <a href="{{ route('factura', $qsOrdenId) }}"
                               class="btn {{ $ordenActual === FacturaListadoFiltros::ORDEN_ID ? 'btn-warning' : 'btn-outline-secondary' }}"
                               title="Últimas facturas primero (ID mayor a menor)">
                                <i class="fa fa-sort-numeric-down"></i> Por ID
                            </a>
                        </div>
                        @if ($tieneSortColumna)
                            <a href="{{ route('factura', $qsQuitarOrden) }}"
                               class="btn btn-sm btn-outline-secondary"
                               title="Vuelve al orden original ({{ $ordenActual === FacturaListadoFiltros::ORDEN_ID ? 'Por ID' : VentasListadoEtiquetasSupport::porTransporte() }})">
                                <i class="fa fa-undo"></i> Quitar orden
                            </a>
                        @endif
                    </div>
                    <div class="mb-1 mb-md-0">
                        @include('includes.exportar-tabla-queryparams', [
                            'ruta' => 'listar_factura',
                            'queryparams' => $filtrosQuery ?? [],
                            'variant' => 'compact',
                        ])
                    </div>
                </div>
                @if ($repartoTexto !== '' || $periodoTexto !== '' || $tieneSortColumna)
                    <div class="px-3 py-2 text-muted small border-bottom">
                        @if ($periodoTexto !== '')
                            <i class="fa fa-calendar-alt"></i> Per&iacute;odo: <strong>{{ $periodoTexto }}</strong>
                        @endif
                        @if ($repartoTexto !== '')
                            · <i class="fa fa-truck"></i> {{ $repartoTexto }}
                        @endif
                        · Orden: <strong>{{ FacturaListadoFiltros::formatearOrdenTexto($filtros ?? []) }}</strong>
                    </div>
                @endif
                <style>
                    .lw-workbench.factura-index-grilla .tabla-ancha-wrap {
                        max-height: none;
                        overflow-y: visible;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th.lw-col,
                    .lw-workbench.factura-index-grilla #tabla-paginada td.lw-col {
                        max-width: none !important;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th[data-col-key="moneda"],
                    .lw-workbench.factura-index-grilla #tabla-paginada td[data-col-key="moneda"] {
                        width: 3.25rem;
                        min-width: 3.25rem;
                        max-width: 3.5rem !important;
                        padding-left: 0.25rem;
                        padding-right: 0.25rem;
                        text-align: center;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th[data-col-key="total"],
                    .lw-workbench.factura-index-grilla #tabla-paginada td[data-col-key="total"] {
                        width: 7.5rem;
                        min-width: 7.5rem;
                        text-overflow: clip;
                        overflow: visible;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th.lw-col-acciones,
                    .lw-workbench.factura-index-grilla #tabla-paginada td.lw-col-acciones {
                        width: auto;
                        min-width: 9rem;
                        max-width: none;
                        overflow: visible;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada .lw-sort-link {
                        color: inherit;
                        text-decoration: none;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada .lw-sort-icon {
                        margin-left: 0.2rem;
                        opacity: 0.85;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada .lw-sort-muted {
                        opacity: 0.45;
                    }
                    #tabla-paginada tr.factura-subtotal-reparto,
                    #tabla-paginada tr.factura-subtotal-reparto td {
                        background-color: #F9E79F !important;
                        color: #17202A;
                        font-weight: 700;
                    }
                    #tabla-paginada tr.factura-total-rango,
                    #tabla-paginada tr.factura-total-rango td {
                        background-color: #D5F5E3 !important;
                        color: #17202A;
                        font-weight: 700;
                    }
                </style>
                @php
                    $retornoImpresionPath = FacturaListadoSupport::pathRetornoIndex($filtrosQuery ?? []);
                @endphp
                <div class="tabla-ancha-grilla" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden>
                        <div class="tabla-ancha-scroll-top-inner"></div>
                    </div>
                    <div class="tabla-ancha-wrap">
                        <table class="table table-striped table-bordered table-hover table-sm mb-0 tabla-ancha" id="tabla-paginada" style="font-size: 0.8125rem;">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    @foreach ($columnasVisibles as $keyColumna)
                                        @include('ventas.factura.partials.workbench_th', ['key' => $keyColumna])
                                    @endforeach
                                    <th class="lw-col-acciones" data-orderable="false">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ventas as $comprobante)
                                    @php $totales = FacturaListadoSupport::totalesFactura($comprobante); @endphp
                                    <tr data-entry-id="{{ $comprobante->id }}">
                                        @foreach ($columnasVisibles as $keyColumna)
                                            @include('ventas.factura.partials.workbench_celda', [
                                                'key' => $keyColumna,
                                                'comprobante' => $comprobante,
                                                'totales' => $totales,
                                                'puedeVerCliente' => $puedeVerCliente,
                                                'puedeVerFactura' => $puedeVerFactura,
                                                'puedeVerTransporte' => $puedeVerTransporte,
                                            ])
                                        @endforeach
                                        @include('ventas.factura.partials.workbench_acciones', [
                                            'comprobante' => $comprobante,
                                            'retornoImpresionPath' => $retornoImpresionPath,
                                        ])
                                    </tr>
                                    @if (FacturaListadoSupport::esCierreReparto($comprobante, $totalesPorReparto ?? []))
                                        @include('ventas.factura.partials.fila_subtotal_reparto', [
                                            'metaReparto' => FacturaListadoSupport::metaReparto($comprobante, $totalesPorReparto ?? []),
                                            'conAcciones' => true,
                                            'filtros' => $filtros ?? [],
                                            'columnasVisibles' => $columnasVisibles,
                                        ])
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="{{ max(1, $colspanGrilla) }}" class="text-center text-muted py-3">No se encontraron comprobantes con los filtros aplicados.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if (($ventas ?? collect())->count() > 0)
                                <tfoot>
                                    @include('ventas.factura.partials.fila_total_rango', [
                                        'totalesRango' => $totalesRango ?? null,
                                        'conAcciones' => true,
                                        'columnasVisibles' => $columnasVisibles,
                                    ])
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
{{ $ventas->appends($filtrosQuery ?? [])->links() }}
@include('includes.listado.workbench_columnas_dnd', [
    'rutaGuardarColumnasDnd' => 'guardar_columnas_listado_factura',
    'paraQueryStringDnd' => [FacturaListadoFiltros::class, 'paraQueryString'],
    'filtrosDnd' => $filtros ?? [],
])
@include('ventas.factura.partials.workbench_modales', [
    'rutaGuardarColumnas' => 'guardar_columnas_listado_factura',
])
@include('includes.ventas.modalconsultatransporte')
@endsection
