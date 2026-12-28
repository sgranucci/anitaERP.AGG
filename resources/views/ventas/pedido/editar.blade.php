@extends("theme.$theme.layout")
@section('titulo')
    Pedidos de clientes
@endsection

@section("scripts")
@php
    $requiereValidacionApocOperacion = filter_var(config('arca_wsapoc.validar_factura_cliente', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('arca_wsapoc.habilitado', true), FILTER_VALIDATE_BOOLEAN);
@endphp
<script>window.VALIDACION_PADRON_POST_CARGA = true;</script>
<script>window.pedidoRetornoIndexUrl = @json(route('pedido', $filtrosQuery ?? []));</script>
<script>window.abrirFacturaPedidoAlCargar = @json(!empty($abrirFacturaPedidoAlCargar));</script>
<script>window.REQUIERE_VALIDACION_APOC_OPERACION = @json($requiereValidacionApocOperacion);</script>
@if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
<script>window.pedidoCargaEnPiezas = true;</script>
@endif
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@php
    $politicaCliente = isset($pedido) && $pedido->clientes
        ? \App\Support\Ventas\ClientePoliticaComercialSupport::payload($pedido->clientes)
        : null;
    $avisosCliente = isset($pedido) && $pedido->clientes
        ? \App\Support\Ventas\ClienteAvisoSupport::payloadVigentes($pedido->clientes)
        : [];
@endphp
@include('includes.ventas.cliente_politica_contexto', [
    'contextoPoliticaCliente' => 'pedido',
    'politicaCliente' => $politicaCliente,
    'avisosCliente' => $avisosCliente,
])
<script src="{{asset("assets/pages/scripts/ventas/cliente/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/transporte/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/zonavta/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/zonavta/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/proceso-overlay.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/proceso-overlay.js')) ?: time() }}" type="text/javascript"></script>
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
@include('ventas.partials.aviso_deposito_facturacion')
@include('includes.ventas.cliente_despacho_js')
<script src="{{ asset('assets/pages/scripts/ventas/tipo_comprobante_preview.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/tipo_comprobante_preview.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/pedido/crear.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/crear.js')) ?: time() }}" type="text/javascript"></script>
@if (!empty($pedidoOrigenAnita))
<script src="{{ asset('assets/pages/scripts/ventas/pedido/origen-anita.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/origen-anita.js')) ?: time() }}" type="text/javascript"></script>
@endif

<script>
    var CLIENTE_STOCK_ID = "{{ config('cliente.CLIENTE_STOCK_ID') }}";
    var PROFORMA = "{{ config('cliente.PROFORMA') }}";
    var MOROSO = "{{ config('cliente.MOROSO') }}";
    var NO_FACTURAR = "{{ config('cliente.NO_FACTURAR') }}";

	function sub()
	{
        if (window.AnitaGrabacion && window.AnitaGrabacion.enCurso()) {
            return false;
        }

        if ($('#formgeneral').hasClass('pedido-bloqueado-padron')) {
            if (typeof window.notificarBloqueoPadronCliente === 'function') {
                window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede guardar el pedido con este cliente.');
            } else {
                alert('Problemas en ARCA: no puede guardar el pedido con este cliente.');
            }
            return false;
        }

        if (typeof validarRepartoAntesGuardar === 'function' && !validarRepartoAntesGuardar()) {
            return false;
        }

        if (typeof validarLugarEntregaAntesGuardar === 'function' && !validarLugarEntregaAntesGuardar()) {
            return false;
        }

        if (typeof validarListaprecioLineasFormularioVentas === 'function'
            && !validarListaprecioLineasFormularioVentas('#tbody-tabla tr')) {
            return false;
        }

        if (typeof window.sincronizarDescuentoAnteriorPedido === 'function') {
            window.sincronizarDescuentoAnteriorPedido();
        }

        var form = document.getElementById('formgeneral');
        if (window.AnitaGrabacion && typeof window.AnitaGrabacion.enviar === 'function') {
            if (!window.AnitaGrabacion.enviar(form)) {
                return false;
            }
        } else if (form) {
            form.submit();
        }
        return false;
    }

    $(function () {
        $("#cliente_id").change(function(){
            var cliente_id = $(this).val();
            completarCliente_Entrega(cliente_id, true);

            asignaDatosCliente(cliente_id, true);

            setTimeout(() => {
                muestraTipoSuspension();			
            }, 1500);
    	});
       
		$("#divlugar").show();

        var cliente_id = $("#cliente_id").val();
        if (cliente_id > 0) {
            completarCliente_Entrega(cliente_id, false);
            asignaDatosCliente(cliente_id, false);
        }

        setTimeout(() => {
            muestraTipoSuspension();
        }, 1000);

		setTimeout(function () {
			$('#codigocliente').trigger('focus');
		}, 0);
	  });
</script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        @if (!empty($pedidoOrigenAnita))
            <div class="alert alert-warning py-2 mb-2">
                <i class="fa fa-fw fa-lock"></i>
                <strong>Pedido del sistema viejo (Anita).</strong>
                En el ERP solo se cambian <strong>reparto</strong>, <strong>fecha de entrega</strong> y <strong>cajas reales</strong>.
                Renglones, kilos y pesada se modifican en el sistema viejo y se traen con «Traer pedidos de Anita».
            </div>
        @endif
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar pedido · ID {{ $pedido->id }} · {{ $pedido->codigo }}</h3>
                <div class="card-tools d-flex flex-wrap align-items-center" style="gap: 4px;">
                    @include('includes.ventas.link_mi_impresora')
                    @if (empty($pedidoTransferido) && empty($pedidoCerradoComoFacturado) && empty($pedidoOrigenAnita))
					<button type="button" onclick="pesada()" class="btn btn-success btn-sm" title="Pesada por lectura QR de cajas">
                    	<i class="fa fa-fw fa-check"></i> Pesada
					</button>
					<button type="button" id="btn-pesada-manual" onclick="pesadaManual()" class="btn btn-success btn-sm" title="F12: foco en la primera pesada · Enter: siguiente · F2: guardar · Esc: salir">
						<i class="fa fa-fw fa-balance-scale"></i> Pesada manual
						<small class="ml-1">(F12)</small>
					</button>
                    @endif
                    @if (!empty($mostrarTransferirDespacho))
                        <button type="button" onclick="transferirPedidoDespacho()" class="btn btn-success btn-sm">
                            <i class="fa fa-fw fa-exchange-alt"></i> Transferir al despacho
                        </button>
                    @endif
                    @if (!empty($pedidoTransferido) && !empty($pedido->transferencia_mercaderia_id) && can('crear-transferencia-mercaderia', false))
                        <a href="{{ route('transferencia_mercaderia') }}" class="btn btn-outline-success btn-sm" title="Ver transferencias de mercadería" target="_blank" rel="noopener">
                            <i class="fa fa-fw fa-exchange-alt"></i> TM #{{ $pedido->transferencia_mercaderia_id }}
                        </a>
                    @endif
                    @if (!empty($mostrarFacturarPedido) && $pedido->estadopedido != "Suspendido")
                        @if (!empty($puedeFacturarPedido))
                        <button type="button" onclick="generaFactura()" class="btn btn-primary btn-sm" data-padron-accion-factura="1">
                            <i class="fa fa-fw fa-print"></i> Factura
                        </button>
                        @endif
                        @if (can('crear-remitos', false))
                        <button type="button" onclick="generaRemito()" class="btn btn-info btn-sm" data-padron-accion-factura="1">
                            <i class="fa fa-fw fa-truck"></i> Remito
                        </button>
                        @endif
                    @endif
                    @if (empty($pedidoCerradoComoFacturado) && empty($pedidoTransferido) && empty($pedidoOrigenAnita))
                        <button type="button" onclick="suspendePedido()" id="suspendepedido" class="btn btn-warning btn-sm">
                            <i class="fa fa-fw fa-ban"></i> Suspender
                        </button>
                    @else
                        <input type="hidden" id="suspendepedido" value="">
                    @endif
                    @php
                        $ventasPedido = \App\Support\Ventas\PedidoFacturaAnitaArchivosSupport::ventasVisiblesEnPedido($pedido->ventas ?? []);
                        $remitosPedido = $pedido->remitos ?? collect();
                    @endphp
                    @if ($ventasPedido->isNotEmpty() && can('listar-factura', false))
                        @foreach ($ventasPedido as $ventaPedido)
                            <a href="{{ route('lista_una_factura', array_filter(['id' => $ventaPedido->id, 'retorno' => \App\Support\Ventas\PedidoListadoSupport::pathRetornoIndex($filtrosQuery ?? [])])) }}" class="btn btn-outline-primary btn-sm" title="Listar {{ $ventaPedido->codigo }}" target="_blank" rel="noopener">
                                <i class="fas fa-file-pdf"></i> {{ $ventaPedido->codigo }}
                            </a>
                        @endforeach
                    @endif
                    @if ($remitosPedido->isNotEmpty() && can('listar-remitos', false))
                        @php
                            $retornoImpresionPedido = \App\Support\Ventas\PedidoListadoSupport::pathRetornoIndex($filtrosQuery ?? []);
                        @endphp
                        @foreach ($remitosPedido as $remitoPedido)
                            <a href="{{ route('listar_remito', array_filter(['id' => $remitoPedido->id, 'pack' => 1, 'retorno' => $retornoImpresionPedido])) }}"
                               class="btn btn-outline-primary btn-sm"
                               title="Imprimir remito {{ $remitoPedido->codigo }}">
                                <i class="fa fa-print"></i> {{ $remitoPedido->codigo ?: 'Remito' }}
                            </a>
                            <a href="{{ route('listar_remito_pdf', array_filter(['id' => $remitoPedido->id, 'pack' => 1, 'retorno' => $retornoImpresionPedido])) }}"
                               class="btn btn-outline-danger btn-sm"
                               title="Descargar PDF remito {{ $remitoPedido->codigo }} (sin imprimir)"
                               target="_blank"
                               rel="noopener">
                                <i class="fas fa-file-pdf"></i> PDF
                            </a>
                        @endforeach
                    @endif
                    <a href="{{ route('listar_pedido_pdf', array_filter(['id' => $pedido['id'], 'retorno' => \App\Support\Ventas\PedidoListadoSupport::pathRetornoIndex($filtrosQuery ?? [])])) }}" class="btn btn-outline-primary btn-sm" title="Listar el pedido en PDF">
                        <i class="fas fa-file-pdf"></i> Pedido
                    </a>
                    @if (can('listar-cuentacorriente-cliente', false))
                        <a href="{{route('listar_cuentacorriente_cliente', ['id' => $pedido->cliente_id])}}" target="_blank" class="btn btn-outline-primary btn-sm" title="Cuenta Corriente">
                            <i class="fa fa-folder-open"></i> CC
                        </a>
                    @endif
                    @if (empty($ocultarVolver))
                    <a href="{{ route('pedido', $filtrosQuery ?? []) }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_pedido', ['id' => $pedido->id] + ($filtrosQuery ?? [])) }}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-articulo-solo-facturable="1" data-restringe-articulo-cliente="1" data-pedido-origen-anita="{{ !empty($pedidoOrigenAnita) ? '1' : '0' }}" data-mensaje-grabacion="Grabando pedido…" onsubmit="return (typeof validarRepartoAntesGuardar !== 'function' || validarRepartoAntesGuardar()) && (typeof validarLugarEntregaAntesGuardar !== 'function' || validarLugarEntregaAntesGuardar());">
                @csrf @method("put")
                @if (!empty($soloConsulta))
                    <input type="hidden" name="origen" value="modal_consulta">
                    <input type="hidden" name="vista" value="consulta">
                @endif
                <div class="card-body">
        			<input type="hidden" id="codigo" name="codigo" value="{{$pedido->codigo}}" >
        			<input type="hidden" id="pedido_id" name="pedido_id" value="{{$pedido->id}}" >
                    @php $datos = ["funcion" => "editar"]; @endphp
                    @include('ventas.pedido.form', $datos)
                </div>
                <div class="card-footer">
                    @if (empty($pedidoCerradoComoFacturado) && empty($pedidoTransferido))
                        @if (!empty($puedeActualizarPedido))
                            <button type="submit" onclick="return sub()" class="btn btn-success btn-sm pedido-carga-bloqueable">
								<i class="fa fa-save"></i> Guardar
							</button>
                        @endif
                        @if (!empty($soloConsulta))
                            <button type="button" class="btn btn-secondary btn-sm @if(!empty($puedeActualizarPedido)) ml-2 @endif" onclick="window.close()">Cerrar solapa</button>
                        @endif
                    @elseif (!empty($soloConsulta))
                        <button type="button" class="btn btn-secondary btn-sm" onclick="window.close()">Cerrar solapa</button>
                    @endif
                </div>
            </form>
            @if (!empty($mostrarTransferirDespacho))
            <form id="form-transferir-despacho" action="{{ route('transferir_pedido_despacho', $pedido->id) }}" method="POST" class="d-none">
                @csrf
            </form>
            @endif
        </div>
    </div>
</div>
@include('includes.compras.arca_apoc_validacion_modal')
@endsection
