@extends("theme.$theme.layout")
@section('titulo')
Comprobantes de Venta
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/includes/listado-filtros.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/factura/filtro.js")}}" type="text/javascript"></script>
@endsection

<?php
use App\Helpers\biblioteca;
use App\Models\Ventas\VentaAnitaReplica;
use App\Support\Ventas\FacturaListadoFiltros;
use App\Support\Ventas\FacturaListadoSupport;
use App\Support\Ventas\PedidoListadoSupport;
use App\Support\Ventas\VentasListadoEtiquetasSupport;
?>

@section('contenido')
@php
    $periodoTexto = FacturaListadoFiltros::formatearPeriodoTexto($filtros ?? []);
    $repartoTexto = FacturaListadoFiltros::formatearRepartoTexto($filtros ?? []);
    $ordenActual = FacturaListadoFiltros::normalizarOrden($filtros['orden'] ?? null);
    $qsOrdenReparto = FacturaListadoFiltros::paraQueryString(
        FacturaListadoFiltros::conOrden($filtros ?? [], FacturaListadoFiltros::ORDEN_REPARTO)
    );
    $qsOrdenId = FacturaListadoFiltros::paraQueryString(
        FacturaListadoFiltros::conOrden($filtros ?? [], FacturaListadoFiltros::ORDEN_ID)
    );
    $etiqTransporte = VentasListadoEtiquetasSupport::etiquetaTransporte();
    $etiqCantidad = VentasListadoEtiquetasSupport::etiquetaCantidad();
    $etiqTransporteLc = mb_strtolower($etiqTransporte);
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
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Comprobantes de venta</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    <div class="btn-group btn-group-sm mr-2 mb-1" role="group" aria-label="Orden del listado">
                        <a href="{{ route('factura', $qsOrdenReparto) }}"
                           class="btn {{ $ordenActual === FacturaListadoFiltros::ORDEN_REPARTO ? 'btn-warning' : 'btn-outline-light' }}"
                           title="Agrupar por código de {{ $etiqTransporteLc }} (mayor a menor)">
                            <i class="fa fa-truck"></i> {{ VentasListadoEtiquetasSupport::porTransporte() }}
                        </a>
                        <a href="{{ route('factura', $qsOrdenId) }}"
                           class="btn {{ $ordenActual === FacturaListadoFiltros::ORDEN_ID ? 'btn-warning' : 'btn-outline-light' }}"
                           title="Últimas facturas primero (ID mayor a menor)">
                            <i class="fa fa-sort-numeric-down"></i> Por ID
                        </a>
                    </div>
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
                @include('ventas.factura.partials.filtros_listado')
            </form>
            @include('ventas.factura.partials.filtros_externos')
            <div class="card-body table-responsive p-0">
                @if ($repartoTexto !== '' || $periodoTexto !== '')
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
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'listar_factura',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                @php
                    $retornoImpresionPath = FacturaListadoSupport::pathRetornoIndex($filtrosQuery ?? []);
                @endphp
                <table class="table table-striped table-bordered table-hover table-sm" id="tabla-paginada" style="font-size: 0.8125rem;">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th class="width20">ID</th>
                            <th>Fecha</th>
							<th>Comprobante</th>
							<th>Cliente</th>
							<th>Empresa</th>
                            @include('ventas.factura.partials.thead_cantidades', ['etiqCantidad' => $etiqCantidad])
                            <th>{{ $etiqTransporte }}</th>
                            <th>Moneda</th>
							<th class="text-right">Total</th>
                            <th data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
						@forelse($ventas as $comprobante)
                            @php $totales = FacturaListadoSupport::totalesFactura($comprobante); @endphp
    						<tr data-entry-id="{{ $comprobante->id }}">
        						<td>{{ $comprobante->id ?? '' }}</td>
								<td>{{ $comprobante->fecha ? date("d/m/Y", strtotime($comprobante->fecha)) : '' }}</td>
								<td>
									{{ $comprobante->tipotransacciones->nombre ?? '' }}&nbsp;
									{{ $comprobante->clientes->condicionivas->letra ?? '' }}
									{{ $comprobante->puntoventas->codigo ?? '' }}-{{ $comprobante->numerocomprobante }}
                                    @php
                                        $anitaEstado = ($anitaReplicaPorVenta ?? [])[(int) $comprobante->id] ?? null;
                                    @endphp
                                    @if ($anitaEstado === VentaAnitaReplica::ESTADO_ERROR)
                                        <span class="badge badge-danger ml-1" title="Fall&oacute; la r&eacute;plica a Anita; se reintentar&aacute;">Anita error</span>
                                    @elseif ($anitaEstado === VentaAnitaReplica::ESTADO_PENDIENTE)
                                        <span class="badge badge-warning ml-1" title="Pendiente de grabar en Anita">Anita pend.</span>
                                    @endif
        						</td>
        						<td>{{ \App\Support\Ventas\GastronomiaVentaDisplaySupport::nombreReceptorFactura($comprobante) }}</td>
								<td>{{ $comprobante->puntoventas->empresas->nombre ?? '' }}</td>
                                @include('ventas.factura.partials.celdas_cantidades', ['totales' => $totales])
                                <td>{{ FacturaListadoSupport::etiquetaReparto($comprobante) }}</td>
                                <td>{{ FacturaListadoSupport::etiquetaMoneda($comprobante) }}</td>
								<td class="text-right">{{ number_format($comprobante->total, 2, ',', '.') }}</td>
        						<td>
                       			@if (can('editar-factura', false))
                                	<a href="{{route('editar_factura', ['id' => $comprobante->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                   	<i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('generar-nota-de-credito', false)
									&& \App\Support\Ventas\NotaDebitoReversionNotaCreditoSupport::esNotaCreditoReversible($comprobante)
									&& empty($idsNcPos[(int) $comprobante->id]))
									@php
										$ndReversionCodigo = $ndPorNotaCredito[(int) $comprobante->id] ?? '';
									@endphp
									@if ($ndReversionCodigo !== '')
										<span class="btn-accion-tabla tooltipsC" title="Ya revertida por {{ $ndReversionCodigo }}">
											<i class="fa fa-plus text-muted"></i>
										</span>
									@else
										<a href="{{ route('generar_notadebito', ['id' => $comprobante->id]) }}" class="btn-accion-tabla tooltipsC" title="Generar nota de débito (reversión total)">
											<i class="fa fa-plus text-primary"></i>
										</a>
									@endif
								@endif
                       			@php
										$esRin = \App\Support\Ventas\RinBorradoFisicoSupport::es($comprobante);
										$puedeBorrarRin = $esRin && (can('editar-factura', false) || can('generar-nota-de-credito', false));
									@endphp
                       			@if (can('generar-nota-de-credito', false) && ! $esRin)
									@if ($comprobante->total > 0)
										@php
											$ncCompletaCodigo = $ncCompletaPorFactura[(int) $comprobante->id] ?? '';
											$clienteAutorizaNc = \App\Support\Ventas\NotaCreditoClienteAprobacionSupport::habilitadaParaCliente(
												$comprobante->clientes->emitenotadecredito ?? null
											);
										@endphp
										@if ($ncCompletaCodigo !== '')
											<span class="btn-accion-tabla tooltipsC" title="Ya tiene nota de crédito completa {{ $ncCompletaCodigo }}">
												<i class="fa fa-undo text-muted"></i>
											</span>
										@elseif (! $clienteAutorizaNc)
											<span class="btn-accion-tabla tooltipsC" title="{{ \App\Support\Ventas\NotaCreditoClienteAprobacionSupport::mensaje() }}">
												<i class="fa fa-undo text-muted"></i>
											</span>
										@else
                                		<a href="{{route('generar_notadecredito', ['id' => $comprobante->id])}}" class="btn-accion-tabla tooltipsC" title="Generar nota de crédito">
                                   		<i class="fa fa-undo text-danger"></i>
                                		</a>
										@endif
										@if (\App\Support\Ventas\ComprobanteAjustePercepcionSupport::esFacturaAjustable($comprobante))
											<a href="{{ route('ajuste_percepcion_factura', ['id' => $comprobante->id]) }}"
											   class="btn-accion-tabla tooltipsC"
											   title="Ajuste fiscal de percepción (NC/ND)">
												<i class="fa fa-percent text-info"></i>
											</a>
										@endif
									@endif
								@endif
								@if ($puedeBorrarRin)
									<form action="{{ route('eliminar_factura', ['id' => $comprobante->id]) }}" method="POST" class="d-inline form-eliminar">
										@csrf
										@method('DELETE')
										<button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Borrar este remito interno. Libera la orden para facturarla. Queda en la auditoría.">
											<i class="fa fa-times-circle text-danger"></i>
										</button>
									</form>
								@endif
                       			@if (can('listar-factura', false))
                                	<a href="{{route('lista_una_factura', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath]))}}" class="btn-accion-tabla tooltipsC" title="Listar el comprobante por impresora">
                                   	<i class="fa fa-print"></i>
                                	</a>
                                	<a href="{{route('lista_una_factura_pdf', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath]))}}" class="btn-accion-tabla tooltipsC" title="Listar el comprobante en PDF">
                                   	<i class="fas fa-file-pdf text-danger"></i>
                                	</a>
                                	<a href="{{route('lista_una_factura_copias', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath]))}}" class="btn-accion-tabla tooltipsC" title="Imprimir eligiendo copias">
                                   	<i class="fa fa-copy"></i>
                                	</a>
                                	@if (can('enviar-factura-mail', false))
                                	<form action="{{ route('enviar_factura_mail', $comprobante->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Enviar la factura por mail al cliente?');">
                                		@csrf
                                		<button type="submit" class="btn-accion-tabla tooltipsC" title="Enviar factura por mail" style="border:0;background:transparent;padding:0;">
                                			<i class="fa fa-envelope text-primary"></i>
                                		</button>
                                	</form>
                                	@endif
								@endif
                            	</td>
                        	</tr>
                            @if (FacturaListadoSupport::esCierreReparto($comprobante, $totalesPorReparto ?? []))
                                @include('ventas.factura.partials.fila_subtotal_reparto', [
                                    'metaReparto' => FacturaListadoSupport::metaReparto($comprobante, $totalesPorReparto ?? []),
                                    'conAcciones' => true,
                                    'filtros' => $filtros ?? [],
                                ])
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ VentasListadoEtiquetasSupport::colspanTablaConAcciones() }}" class="text-center text-muted py-3">No se encontraron comprobantes con los filtros aplicados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (($ventas ?? collect())->count() > 0)
                        <tfoot>
                            @include('ventas.factura.partials.fila_total_rango', [
                                'totalesRango' => $totalesRango ?? null,
                                'conAcciones' => true,
                            ])
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>
{{ $ventas->appends($filtrosQuery ?? [])->links() }}
@endsection
