@extends("theme.$theme.layout")
@section('titulo')
    Pedidos de clientes
@endsection

@section("scripts")
<script>window.VALIDACION_PADRON_POST_CARGA = true;</script>
<script>window.pedidoRetornoIndexUrl = @json(route('pedido', $filtrosQuery ?? []));</script>
@php
    $requiereValidacionApocOperacion = filter_var(config('arca_wsapoc.validar_factura_cliente', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('arca_wsapoc.habilitado', true), FILTER_VALIDATE_BOOLEAN);
@endphp
<script>window.REQUIERE_VALIDACION_APOC_OPERACION = @json($requiereValidacionApocOperacion);</script>
@if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
<script>window.pedidoCargaEnPiezas = true;</script>
@endif
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@include('includes.ventas.cliente_politica_contexto', ['contextoPoliticaCliente' => 'pedido'])
<script src="{{asset("assets/pages/scripts/ventas/cliente/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/transporte/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/zonavta/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/zonavta/consulta.js')) ?: time() }}" type="text/javascript"></script>
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
@include('ventas.partials.aviso_deposito_facturacion')
@include('includes.ventas.cliente_despacho_js')
<script src="{{ asset('assets/pages/scripts/ventas/tipo_comprobante_preview.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/tipo_comprobante_preview.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/pedido/crear.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/crear.js')) ?: time() }}" type="text/javascript"></script>
<script>
    var CLIENTE_STOCK_ID = "{{ config('cliente.CLIENTE_STOCK_ID') }}";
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

        // Cuenta los articulos para validar cantidad maxima
        var cantidadArticulo = 0;

        $("#tbody-tabla .articulo").each(function(index) {
            cantidadArticulo = cantidadArticulo + 1;
        });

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

        if (cantidadArticulo > 42)
        {
            alert("No puede generar pedidos con mas de 42 ítems");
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
		if (cliente_id > 0)
        	completarCliente_Entrega(cliente_id, false);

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
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Crear pedido de cliente</h3>
                <div class="card-tools">
                    @include('includes.ventas.link_mi_impresora')
                    <a href="{{ route('pedido', $filtrosQuery ?? []) }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_pedido', $filtrosQuery ?? []) }}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-articulo-solo-facturable="1" data-restringe-articulo-cliente="1" data-mensaje-grabacion="Grabando pedido…" onsubmit="return (typeof validarRepartoAntesGuardar !== 'function' || validarRepartoAntesGuardar()) && (typeof validarLugarEntregaAntesGuardar !== 'function' || validarLugarEntregaAntesGuardar());">
                @csrf
                <div class="card-body">
                    @php $datos = ["funcion" => "crear"]; @endphp
                    @include('ventas.pedido.form', $datos)
                </div>
                <div class="card-footer">
                    <button type="submit" onclick="return sub()" class="btn btn-success btn-sm pedido-carga-bloqueable">
						<i class="fa fa-save"></i> Guardar
					</button>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.compras.arca_apoc_validacion_modal')
@endsection
