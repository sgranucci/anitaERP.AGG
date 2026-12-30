@extends("theme.$theme.layout")
@section('titulo')
    Comprobantes de venta
@endsection

@section("scripts")
<script>window.VALIDACION_PADRON_POST_CARGA = true;</script>
<script>window.REQUIERE_VALIDACION_PADRON_OPERACION = true;</script>
@include('includes.ventas.cliente_despacho_js', ['clienteDespachoNoFacturar' => true])
@php
    $requiereValidacionApocOperacion = filter_var(config('arca_wsapoc.validar_factura_cliente', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('arca_wsapoc.habilitado', true), FILTER_VALIDATE_BOOLEAN);
@endphp
<script>window.REQUIERE_VALIDACION_APOC_OPERACION = @json($requiereValidacionApocOperacion);</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@include('includes.ventas.cliente_politica_contexto', ['contextoPoliticaCliente' => 'factura'])
@php
    $layoutItemsPedido = $layoutItemsPedido ?? facturaUsaLayoutItemsPedido();
@endphp
<script>
    window.FL_FACTURA_LAYOUT_PEDIDO = @json($layoutItemsPedido);
    window.FACTURA_CONCEPTO_OBLIGATORIO_SIN_ARTICULO = @json((bool) config('facturacion.CONCEPTO_OBLIGATORIO_SIN_ARTICULO', false));
    window.NOTA_CREDITO_CLIENTE = @json(\App\Support\Ventas\NotaCreditoClienteAprobacionSupport::payloadFrontend());
    window.facturaPuedeModificarPrecioNc = @json(! empty($puedeModificarPrecioNc));
    window.facturaPermisoModificarPrecioNc = @json(! empty($permisoModificarPrecioNc));
    window.facturaPuedeModificarPrecioFactura = @json(! empty($puedeModificarPrecioFactura));
    window.facturaPermisoModificarPrecioFactura = @json(! empty($permisoModificarPrecioFactura));
    window.FACTURA_URLS = {
        preferencias: @json(route('factura_preferencias'))
    };
</script>
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
<script src="{{ asset('assets/pages/scripts/ventas/tipotransaccion/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/tipotransaccion/consulta.js')) ?: time() }}" type="text/javascript"></script>
@include('ventas.partials.aviso_deposito_facturacion')
<script src="{{asset("assets/pages/scripts/ventas/factura/crear.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/crear.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/condicionventa/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/condicionventa/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/banco/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/banco/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/factura/cobranza_contado.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/cobranza_contado.js')) ?: time() }}" type="text/javascript"></script>
@include('ventas.factura.partials.ot_pedido_scripts')
@include('ventas.factura.partials.picking_pedido_scripts')
@include('ventas.factura.partials.copiar_items_scripts')
@include('ventas.factura.partials.nc_sin_factura_scripts')
@include('ventas.factura.partials.stock_lote_scripts')
<script src="{{asset("assets/pages/scripts/ventas/factura/consulta_referencia.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/consulta_referencia.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/factura/nc_devolucion.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/nc_devolucion.js')) ?: time() }}" type="text/javascript"></script>
@if (\App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport::habilitado())
<script src="{{asset("assets/pages/scripts/ventas/factura/nc_motivo_fabrica.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/nc_motivo_fabrica.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if ($layoutItemsPedido)
<script src="{{asset("assets/pages/scripts/ventas/factura/crear-bierzo-items.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/crear-bierzo-items.js')) ?: time() }}" type="text/javascript"></script>
@endif
<script src="{{asset("assets/pages/scripts/stock/articulo/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/concepto_venta/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/concepto_venta/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/contable/cuentacontable/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/contable/cuentacontable/consulta.js')) ?: time() }}" type="text/javascript"></script>
@include('includes.contable.asiento_montos_formato_js')
<script src="{{asset("assets/pages/scripts/contable/asiento/asiento_externo.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/contable/asiento/asiento_externo.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/depmae/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cliente/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/vendedor/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/transporte/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/transporte/consulta.js')) ?: time() }}" type="text/javascript"></script>

<script>
    $(function () {
        $("#cliente_id").change(function(){
            var cliente_id = $(this).val();
            completarCliente_Entrega(cliente_id);
            asignaDatosCliente(cliente_id, true);
            var $link = $('#link-editar-cliente-factura');
            if ($link.length) {
                if (parseInt(cliente_id, 10) > 0) {
                    $link.attr('href', carpetaBase + '/ventas/cliente/' + cliente_id + '/editar?origen=modal_consulta&vista=consulta').removeClass('d-none');
                } else {
                    $link.attr('href', '#').addClass('d-none');
                }
            }
            setTimeout(() => {
                muestraTipoSuspension();			
            }, 1500);
        });

		$("#divlugar").show();
		$("#divcodigoentrega").hide();

        var cliente_id = $("#cliente_id").val();
		if (cliente_id > 0)
        	completarCliente_Entrega(cliente_id);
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
                <h3 class="card-title">{{ ! empty($modoNc) ? 'Crear nota de crédito' : 'Crear comprobante de venta' }}</h3>
                <div class="card-tools">
                    @include('includes.ventas.link_mi_impresora')
                    <a href="{{route('factura')}}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{route('guardar_factura')}}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-articulo-solo-facturable="1" data-restringe-articulo-cliente="{{ empty($modoNc) ? '1' : '0' }}" data-factura-proceso="{{ ! empty($modoNc) ? 'nc' : 'factura' }}" data-sin-bloqueo-grabacion="1" data-factura-redirect="{{ route('factura') }}" onsubmit="return typeof validarSubmitFacturaConOverlay === 'function' ? validarSubmitFacturaConOverlay(event) : (typeof validarPadronOperacionAntesSubmitForm === 'function' ? validarPadronOperacionAntesSubmitForm(event) : true);">
                @csrf
                @include('includes.tabs-activas-estilos')
                <div class="tabs-activas px-3 pt-2">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" href="#" id="botonform1" role="tab">
                                <i class="fa fa-file-invoice"></i> Datos principales
                            </a>
                        </li>
                        <li class="nav-item d-none" id="solapa-asiento-mostrador">
                            <a class="nav-link" href="#" id="botonform2" role="tab">
                                <i class="fa fa-copy"></i> Asiento contable
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    @php $datos = ["funcion" => "crear", "layoutItemsPedido" => $layoutItemsPedido, "modoNc" => ! empty($modoNc)]; @endphp
                    @include('ventas.factura.form', $datos)
                    <input type="hidden" name="asiento_mostrador_activo" id="asiento_mostrador_activo" value="0">
                    <div class="alert alert-light border py-2 mb-2 formasientoexterno" style="display:none">
                        Se asumen cliente, IVA y el concepto que ya tiene cuenta. Los netos sin cuenta se completan en esta solapa.
                        <div id="asiento-mostrador-aviso" class="text-danger mt-1" style="display:none"></div>
                    </div>
                    @include('includes.contable.formasientoexterno')
                </div>
                <div class="card-footer d-flex flex-wrap align-items-center" style="gap:0.5rem;">
                    <button type="button" id="btn-guardar-factura-mostrador" onclick="subm()"
                        class="btn btn-success factura-carga-bloqueable" data-padron-accion-factura="1"
                        data-modo-guardar="1">
                        <i class="fa fa-save js-fm-btn-icon"></i>
                        <span class="js-fm-btn-texto">Guardar</span>
                    </button>
                    <span id="fm-aviso-pasa-cobranza" class="small text-muted d-none">
                        Condición al contado: primero carga la cobranza y recién ahí se emite la factura.
                    </span>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.compras.arca_apoc_validacion_modal')
@include('includes.ventas.modalconsultatipotransaccion')
@include('includes.ventas.modalconsultacondicionventa')
@include('includes.caja.modalconsultacuentacaja')
@include('includes.caja.modalconsultabanco')
@include('ventas.factura.partials.modal_cobranza_contado')
@include('includes.contable.modalconsultacuentacontable')
@include('includes.proceso-overlay-factura')
@endsection
