@extends("theme.$theme.layout")
<?php
use App\Support\Ventas\PedidoListadoFiltros;
use App\Support\Ventas\PedidoListadoSupport;
$retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
$retornoImpresionPath = $retornoIndexPath ?? '';
?>
@section('titulo')
Pedidos de Clientes
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/filtro.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/configuracion/salida.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/configuracion/configurar_salida.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/proceso-overlay.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/proceso-overlay.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/imprimir.js') }}" type="text/javascript"></script>
<script>window.pedidoRetornoIndexUrl = @json(route('pedido', $retornoListadoQuery));</script>
<script>window.pedidoRetornoIndexPath = @json($retornoImpresionPath);</script>
@if (!empty($puedeFacturarIndex))
<script>window.pedidoModoIndexFacturacion = true;</script>
<script>window.VALIDACION_PADRON_POST_CARGA = true;</script>
@php
    $requiereValidacionApocOperacionIndex = filter_var(config('arca_wsapoc.validar_factura_cliente', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('arca_wsapoc.habilitado', true), FILTER_VALIDATE_BOOLEAN);
@endphp
<script>window.REQUIERE_VALIDACION_APOC_OPERACION = @json($requiereValidacionApocOperacionIndex);</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
@include('ventas.partials.aviso_deposito_facturacion')
@include('includes.ventas.cliente_despacho_js')
<script src="{{ asset('assets/pages/scripts/ventas/pedido/crear.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/crear.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/facturar_index.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/facturar_index.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (!empty($puedeFacturarReparto))
<script>window.pedidoActividadesArca = @json(collect($actividad_arca_query ?? [])->pluck('nombre', 'id'));</script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/facturar_reparto.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/facturar_reparto.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (\App\Services\Ventas\PedidoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-pedido-anita', false))
<script src="{{ asset('assets/pages/scripts/ventas/pedido/importar_anita_index.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/importar_anita_index.js')) ?: time() }}" type="text/javascript"></script>
@endif

<script>
window.seteoSalidaPrograma = @json(\App\Support\Configuracion\SeteoSalidaProgramaSupport::VENTAS_PEDIDO);

function eliminarPedido(event) {
  var opcion = confirm("Desea eliminar el pedido?");
  if(!opcion) {
    event.preventDefault();
  }
}
</script>
@endsection

@section('contenido')
<meta name="csrf-token" content="{{ csrf_token() }}" />
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Pedidos de clientes</h3>
                @include('includes.configurar-salida')
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-pedido',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => PedidoListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => route('pedido'),
                        'placeholder' => 'Búsqueda rápida (tolera errores de tipeo)…',
                        'toggleTarget' => '#panel-filtros-pedido',
                        'toggleId' => 'btn-toggle-filtros-pedido',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_pedido', $retornoListadoQuery),
                        'nuevoRegistroCan' => 'crear-pedidos',
                    ])
                    <form method="get" action="{{ route('pedido') }}" id="form-traer-pedido" class="d-inline-flex align-items-center ml-1 mb-0">
                        <input type="text"
                               name="numero_pedido"
                               id="numero_pedido"
                               class="form-control form-control-sm{{ PedidoListadoFiltros::esBusquedaSoloNumero($filtros ?? []) ? ' listado-filtros-input-activo' : '' }}"
                               style="width: 130px;"
                               value="{{ $filtros['numero_pedido'] ?? '' }}"
                               placeholder="N&ordm; pedido"
                               autocomplete="off"
                               title="N&uacute;mero o c&oacute;digo del pedido. Enter busca sin fechas, repartos ni otros filtros.">
                        <button type="submit" class="sr-only" tabindex="-1">Traer pedido</button>
                    </form>
                    @if (\App\Services\Ventas\PedidoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-pedido-anita', false))
                        <button type="button"
                                class="btn btn-outline-light btn-sm ml-1"
                                data-toggle="modal"
                                data-target="#modalImportarPedidoAnita"
                                title="Importar pedidos Anita por fecha de entrega y repartos">
                            <i class="fa fa-fw fa-download"></i> Importar Anita
                        </button>
                    @endif
                    @if (can('cierre-de-pedidos', false))
                        <a href="{{ route('cerrar_pedido') }}" class="btn btn-danger btn-sm ml-1">
                            <i class="fa fa-fw fa-times-circle"></i> Cierre de pedidos
                        </a>
                    @endif
                    <a href="#" onclick="return configurarSalida();" class="btn btn-outline-secondary btn-sm ml-1">
                        <i class="fa fa-fw fa-cog"></i> Configura salida
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('pedido') }}" id="form-filtros-pedido" class="mb-0">
                @include('ventas.partials.filtros_reparto_fecha_entrega')
                @include('ventas.pedido.partials.filtros_listado', [
                    'limpiarUrl' => route('pedido'),
                ])
            </form>
            @if (PedidoListadoFiltros::esBusquedaSoloNumero($filtros ?? []))
                <div class="alert alert-warning mb-0 rounded-0 border-left-0 border-right-0">
                    <i class="fa fa-search"></i>
                    Mostrando pedido
                    <strong>{{ $filtros['numero_pedido'] }}</strong>
                    sin fechas, repartos ni otros filtros.
                    @if ($pedidos->total() === 0)
                        No se encontr&oacute; ning&uacute;n pedido con ese n&uacute;mero.
                    @endif
                    <a href="{{ route('pedido') }}" class="alert-link ml-1">Volver al listado de hoy</a>
                </div>
            @endif
            <div class="card-body table-responsive p-0">
                <style>
                    #tabla-paginada tr.pedido-subtotal-reparto,
                    #tabla-paginada tr.pedido-subtotal-reparto td {
                        background-color: #F9E79F !important;
                        color: #17202A;
                        font-weight: 700;
                    }
                </style>
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_pedido',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <table class="table table-striped table-bordered table-hover tabla-acciones-fijas" id="tabla-paginada">
                    <thead>
                        <tr>
                            <th class="text-nowrap">Nº pedido</th>
                            <th>Fecha</th>
                            <th>Fecha entrega</th>
                            <th class="width50">Cliente</th>
                            <th>Cajas</th>
                            <th>Piezas</th>
                            <th>Kilos</th>
                            <th>Pesada</th>
                            <th>Reparto</th>
                            <th class="width60">Estado</th>
                            <th class="text-nowrap col-acciones-tabla" data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pedidos as $pedido)
                            @php $totales = PedidoListadoSupport::totalesPedido($pedido); @endphp
                            <tr data-entry-id="{{ $pedido['id'] }}">
                                <td class="text-nowrap">
                                    {{ PedidoListadoSupport::codigoParaListado($pedido) }}
                                    @if (\App\Support\Ventas\PedidoOrigenSupport::esDeAnitaEnListado($pedido))
                                        <span class="badge badge-warning ml-1"
                                              title="Sistema viejo (Anita): en el ERP solo se cambian reparto, fecha de entrega y cajas reales">Anita</span>
                                    @endif
                                </td>
                                <td>{{ date('d-m-Y', strtotime($pedido['fecha'] ?? '')) }}</td>
                                <td>{{ date('d-m-Y', strtotime($pedido['fechaentrega'] ?? '')) }}</td>
                                <td>
                                    @php
                                        $clienteIdPedido = (int) ($pedido['cliente_id'] ?? $pedido->cliente_id ?? 0);
                                        $nombreClientePedido = (string) ($pedido['nombrecliente'] ?? '');
                                        $puedeAbrirCliente = $clienteIdPedido > 0
                                            && (can('editar-clientes', false) || can('listar-clientes', false));
                                    @endphp
                                    @if ($puedeAbrirCliente)
                                        <a href="{{ route('editar_cliente', [
                                                'id' => $clienteIdPedido,
                                                'origen' => 'modal_consulta',
                                                'vista' => 'consulta',
                                            ]) }}"
                                           class="text-primary font-weight-bold"
                                           target="_blank"
                                           rel="noopener"
                                           title="Abrir cliente (cambiar pol&iacute;tica / estado)">
                                            {{ $nombreClientePedido }}
                                        </a>
                                    @else
                                        <b>{{ $nombreClientePedido }}</b>
                                    @endif
                                    @include('ventas.pedido.partials.cliente_politica_badge', ['pedido' => $pedido])
                                </td>
                                <td>{{ PedidoListadoSupport::formatearTotal($totales['caja']) }}</td>
                                <td>{{ PedidoListadoSupport::formatearTotal($totales['pieza']) }}</td>
                                <td>{{ PedidoListadoSupport::formatearTotal($totales['kilo']) }}</td>
                                <td>{{ PedidoListadoSupport::formatearTotal($totales['pesada']) }}</td>
                                <td>{{ $pedido->nombretransporte ?? '' }}</td>
                                <td>
                                    @php $estadoPedido = (string) ($pedido['estado'] ?? ''); @endphp
                                    @if ($estadoPedido === 'Facturado')
                                        <span class="badge badge-success font-weight-bold">Facturado</span>
                                    @elseif ($estadoPedido === \App\Support\Ventas\PedidoEstadoErpSupport::ETIQUETA_GENERO_REMITO)
                                        <span class="badge badge-primary font-weight-bold">{{ $estadoPedido }}</span>
                                    @else
                                        {{ $estadoPedido }}
                                    @endif
                                </td>
                                <td class="text-nowrap col-acciones-tabla">
                                    @if (can('editar-pedidos', false))
                                        <a href="{{ route('editar_pedido', ['id' => $pedido['id']] + $retornoListadoQuery) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="{{ \App\Support\Ventas\PedidoOrigenSupport::esDeAnitaEnListado($pedido) ? 'Consultar / editar limitado (pedido Anita)' : 'Editar este registro' }}">
                                            <i class="fa fa-edit"></i>
                                        </a>
                                    @endif
                                    @if (can('listar-pedidos', false))
                                        <a href="#"
                                           class="btn-accion-tabla tooltipsC btn-imprimir-pedido-listado"
                                           title="Imprimir pedido en la impresora configurada"
                                           data-pedido-id="{{ $pedido['id'] }}">
                                            <i class="fa fa-print text-primary"></i>
                                        </a>
                                        <a href="{{ route('listar_pedido_pdf', ['id' => $pedido['id']]) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Descargar pedido en PDF"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fas fa-file-pdf text-danger"></i>
                                        </a>
                                    @endif
                                    @if (PedidoListadoSupport::puedeFacturarDesdeIndex($pedido))
                                        <a href="{{ route('editar_pedido', ['id' => $pedido['id'], 'facturar' => 1] + $retornoListadoQuery) }}"
                                           class="btn-accion-tabla tooltipsC btn-facturar-pedido-index"
                                           title="Facturar pedido"
                                           data-pedido-id="{{ $pedido['id'] }}">
                                            <i class="fas fa-file-invoice text-success"></i>
                                        </a>
                                    @elseif ($avisoFacturar = PedidoListadoSupport::avisoNoFacturableDesdeIndex($pedido))
                                        <span class="btn-accion-tabla tooltipsC text-muted"
                                              title="{{ $avisoFacturar }}">
                                            <i class="fas fa-file-invoice text-warning"></i>
                                        </span>
                                    @endif
                                    @foreach (PedidoListadoSupport::ventasVisiblesParaIndex($pedido) as $ventaPedido)
                                        <a href="{{ route('lista_una_factura', array_filter(['id' => $ventaPedido->id, 'retorno' => $retornoImpresionPath])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Imprimir factura {{ $ventaPedido->codigo }}"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fas fa-file-invoice text-primary"></i>
                                        </a>
                                        <a href="{{ route('lista_una_factura_copias', array_filter(['id' => $ventaPedido->id, 'retorno' => $retornoImpresionPath])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Imprimir eligiendo copias {{ $ventaPedido->codigo }}"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fa fa-copy"></i>
                                        </a>
                                    @endforeach
                                    @foreach (PedidoListadoSupport::remitosParaIndex($pedido) as $remitoPedido)
                                        <a href="{{ route('listar_remito', array_filter(['id' => $remitoPedido->id, 'pack' => 1, 'retorno' => $retornoImpresionPath])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Imprimir remito {{ $remitoPedido->codigo }}">
                                            <i class="fa fa-truck text-primary"></i>
                                        </a>
                                        <a href="{{ route('listar_remito_pdf', array_filter(['id' => $remitoPedido->id, 'pack' => 1, 'retorno' => $retornoImpresionPath])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Descargar PDF remito {{ $remitoPedido->codigo }}"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fas fa-file-pdf text-danger"></i>
                                        </a>
                                    @endforeach
                                    @if (can('borrar-pedidos', false) && $pedido['estado'] == 'Pendiente'
                                        && ! \App\Support\Ventas\PedidoOrigenSupport::esDeAnitaEnListado($pedido))
                                        <form action="{{ route('eliminar_pedido', ['id' => $pedido['id']]) }}"
                                              class="d-inline form-eliminar" method="POST">
                                            @csrf @method('delete')
                                            <button type="submit" onclick="eliminarPedido(event)"
                                                    class="btn-accion-tabla eliminar tooltipsC"
                                                    title="Eliminar este registro">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                            @if (PedidoListadoSupport::esCierreReparto($pedido, $totalesPorReparto ?? []))
                                @include('ventas.pedido.partials.fila_subtotal_reparto', [
                                    'metaReparto' => PedidoListadoSupport::metaReparto($pedido, $totalesPorReparto ?? []),
                                    'accionesReparto' => PedidoListadoSupport::accionesReparto($pedido, $accionesPorReparto ?? []),
                                    'conAcciones' => true,
                                    'retornoIndexPath' => $retornoImpresionPath,
                                    'filtrosQuery' => $filtrosQuery ?? [],
                                    'puedeFacturarReparto' => $puedeFacturarReparto ?? false,
                                ])
                            @endif
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">Sin pedidos</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
{{ $pedidos->appends($filtrosQuery ?? [])->links() }}

@include('includes.proceso-overlay-pedido')
@if (!empty($puedeFacturarIndex))
    @include('ventas.pedido.partials.facturar_desde_index')
@endif
@if (!empty($puedeFacturarReparto))
    @include('ventas.pedido.partials.modal_facturar_reparto')
    @include('ventas.pedido.partials.modal_resultado_facturar_reparto')
@endif
@if (\App\Services\Ventas\PedidoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-pedido-anita', false))
    @include('ventas.pedido.partials.modal_importar_anita')
@endif
@include('includes.ventas.modalconsultatransporte')

@endsection
