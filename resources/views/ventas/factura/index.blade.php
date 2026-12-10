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
use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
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
                    <form method="get" action="{{ route('factura') }}" id="form-traer-comprobante" class="d-inline-flex align-items-center ml-1 mb-0">
                        <input type="text"
                               name="numero_comprobante"
                               id="numero_comprobante"
                               class="form-control form-control-sm{{ FacturaListadoFiltros::esBusquedaSoloNumero($filtros ?? []) ? ' listado-filtros-input-activo' : '' }}"
                               style="width: 140px;"
                               value="{{ $filtros['numero_comprobante'] ?? '' }}"
                               placeholder="N&ordm; comprobante"
                               autocomplete="off"
                               title="N&uacute;mero o c&oacute;digo del comprobante. No usa fechas, empresa ni otros filtros.">
                        <button type="submit"
                                class="btn btn-warning btn-sm ml-1 text-dark font-weight-bold"
                                title="Trae un comprobante por n&uacute;mero, sin fechas ni otros filtros">
                            <i class="fa fa-search"></i> Traer comprobante
                        </button>
                    </form>
                </div>
            </div>
            <form method="get" action="{{ route('factura') }}" id="form-filtros-factura" class="mb-0">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @include('ventas.factura.partials.filtros_listado')
            </form>
            @include('ventas.factura.partials.filtros_externos')
            @if (FacturaListadoFiltros::esBusquedaSoloNumero($filtros ?? []))
                <div class="alert alert-warning mb-0 rounded-0 border-left-0 border-right-0">
                    <i class="fa fa-search"></i>
                    Mostrando comprobante
                    <strong>{{ $filtros['numero_comprobante'] }}</strong>
                    sin fechas, empresa ni otros filtros.
                    @if ($ventas->total() === 0)
                        No se encontr&oacute; ning&uacute;n comprobante con ese n&uacute;mero.
                    @endif
                    <a href="{{ route('factura', ['limpiar_filtros' => 1]) }}" class="alert-link ml-1">Volver al listado de hoy</a>
                </div>
            @endif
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
                @if (! FacturaListadoFiltros::esBusquedaSoloNumero($filtros ?? []) && ($repartoTexto !== '' || $periodoTexto !== '' || $tieneSortColumna))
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
                    /*
                     * Fit al 100% (artículos/clientes). Acciones con ancho fijo
                     * centrado — no width:1% (el fit clippea los íconos).
                     */
                    .lw-workbench.factura-index-grilla {
                        --factura-acciones-ancho: 11.25rem;
                    }
                    .lw-workbench.factura-index-grilla .lw-table-fit {
                        overflow-x: auto;
                    }
                    .lw-workbench.factura-index-grilla .lw-table-fit .tabla-ancha {
                        width: 100% !important;
                        min-width: 100% !important;
                        max-width: 100%;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th.lw-col-acciones,
                    .lw-workbench.factura-index-grilla #tabla-paginada td.lw-col-acciones {
                        width: var(--factura-acciones-ancho) !important;
                        min-width: var(--factura-acciones-ancho) !important;
                        max-width: var(--factura-acciones-ancho) !important;
                        white-space: nowrap;
                        overflow: visible;
                        text-align: center !important;
                        vertical-align: middle;
                        padding-left: 0.1rem;
                        padding-right: 0.1rem;
                        box-sizing: border-box;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada .lw-acciones-inner {
                        display: flex;
                        flex-direction: row;
                        flex-wrap: nowrap;
                        align-items: center;
                        justify-content: center;
                        gap: 0;
                        width: 100%;
                        max-width: 100%;
                        margin: 0 auto;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada .lw-acciones-inner .btn-accion-tabla {
                        padding: 0 0.05rem;
                        min-width: 1.35rem;
                        flex: 0 0 auto;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th[data-col-key="id"],
                    .lw-workbench.factura-index-grilla #tabla-paginada td[data-col-key="id"] {
                        white-space: nowrap;
                        word-break: normal;
                        overflow: visible;
                        text-overflow: clip;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th[data-col-key="moneda"],
                    .lw-workbench.factura-index-grilla #tabla-paginada td[data-col-key="moneda"] {
                        text-align: center;
                        padding-left: 0.15rem;
                        padding-right: 0.15rem;
                        white-space: nowrap;
                    }
                    .lw-workbench.factura-index-grilla #tabla-paginada th[data-col-key="total"],
                    .lw-workbench.factura-index-grilla #tabla-paginada td[data-col-key="total"] {
                        white-space: nowrap;
                        word-break: normal;
                        overflow: visible;
                        text-overflow: clip;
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
                    $layoutPantalla = LwGrilla::escalarAnchosParaPantalla($grillaLayout ?? []);
                    // ID sin wrap; Mon./Unidades compactas; Empresa gana lo que suelta Acciones.
                    foreach ($layoutPantalla as $i => $filaP) {
                        $keyP = (string) ($filaP['key'] ?? '');
                        if ($keyP === 'id') {
                            $layoutPantalla[$i]['ancho'] = max((int) ($filaP['ancho'] ?? 0), 96);
                        } elseif ($keyP === 'moneda') {
                            $layoutPantalla[$i]['ancho'] = 40;
                        } elseif ($keyP === 'total') {
                            // Totales de rango tipo 411.784.018,23 no deben wrappear.
                            $layoutPantalla[$i]['ancho'] = max((int) ($filaP['ancho'] ?? 0), 140);
                        } elseif ($keyP === 'empresa') {
                            $layoutPantalla[$i]['ancho'] = max((int) ($filaP['ancho'] ?? 0), 140);
                        }
                    }
                    $layoutPantallaPorKey = [];
                    foreach ($layoutPantalla as $filaP) {
                        $layoutPantallaPorKey[$filaP['key']] = $filaP;
                    }
                    $sumaAnchosPantalla = max(1, LwGrilla::sumaAnchosVisibles($layoutPantalla));
                    // Vista estándar: fit (no scroll H). Scroll solo si el diseñador suma muchas columnas.
                    $usaScrollHorizontal = count($columnasVisibles) > 12
                        || LwGrilla::debeUsarScrollHorizontal(
                            $grillaLayout ?? [],
                            LwGrilla::ANCHO_PRESUPUESTO_PANTALLA + 280
                        );
                    // ~7 íconos compactos; fijo + centrado (mismo patrón que artículos).
                    $anchoAcciones = 180;
                    $pctDatosDisponible = $usaScrollHorizontal
                        ? 100.0
                        : round(100 * $sumaAnchosPantalla / ($sumaAnchosPantalla + $anchoAcciones), 2);
                    $styleAcciones = 'width:'.$anchoAcciones.'px;min-width:'.$anchoAcciones.'px;max-width:'.$anchoAcciones.'px;';
                @endphp
                <div class="tabla-ancha-grilla" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden>
                        <div class="tabla-ancha-scroll-top-inner"></div>
                    </div>
                    <div class="tabla-ancha-wrap lw-table-wrap {{ $usaScrollHorizontal ? 'table-responsive lw-table-scroll' : 'lw-table-fit' }}">
                        <table class="table table-striped table-bordered table-hover table-sm mb-0 tabla-ancha lw-tabla-grilla" id="tabla-paginada" style="font-size: 0.8125rem;">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    @foreach ($columnasVisibles as $keyColumna)
                                        @php
                                            $cfgPantalla = $layoutPantallaPorKey[$keyColumna] ?? ($layoutPorKey[$keyColumna] ?? null);
                                            $ancho = (int) ($cfgPantalla['ancho'] ?? 100);
                                            $tituloCol = $etiquetasColumnas[$keyColumna] ?? ($catalogoColumnas[$keyColumna]['label'] ?? $keyColumna);
                                            if ($usaScrollHorizontal) {
                                                $minLegible = LwGrilla::anchoMinimoLegible(
                                                    $keyColumna,
                                                    $catalogoColumnas[$keyColumna] ?? [],
                                                    $tituloCol
                                                );
                                                $styleCol = 'width:'.$ancho.'px;min-width:'.$minLegible.'px;';
                                            } else {
                                                $pct = round(($ancho / $sumaAnchosPantalla) * $pctDatosDisponible, 2);
                                                $styleCol = 'width:'.$pct.'%;min-width:0;';
                                            }
                                        @endphp
                                        @include('ventas.factura.partials.workbench_th', [
                                            'key' => $keyColumna,
                                            'styleCol' => $styleCol,
                                        ])
                                    @endforeach
                                    <th class="lw-col-acciones" data-orderable="false" style="{{ $styleAcciones }}">Acciones</th>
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
                                            'styleAcciones' => $styleAcciones,
                                        ])
                                    </tr>
                                    @if (FacturaListadoSupport::esCierreReparto($comprobante, $totalesPorReparto ?? []))
                                        @include('ventas.factura.partials.fila_subtotal_reparto', [
                                            'metaReparto' => FacturaListadoSupport::metaReparto($comprobante, $totalesPorReparto ?? []),
                                            'conAcciones' => true,
                                            'filtros' => $filtros ?? [],
                                            'columnasVisibles' => $columnasVisibles,
                                            'styleAcciones' => $styleAcciones,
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
                                        'styleAcciones' => $styleAcciones,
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
