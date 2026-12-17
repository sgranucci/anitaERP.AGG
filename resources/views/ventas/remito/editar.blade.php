@extends("theme.$theme.layout")
@section('titulo')
    Remitos de clientes
@endsection

@section("scripts")
<script>window.VALIDACION_PADRON_POST_CARGA = true;</script>
<script>window.abrirFacturaRemitoAlCargar = @json(!empty($abrirFacturaRemitoAlCargar));</script>
@php
    $requiereValidacionApocOperacion = filter_var(config('arca_wsapoc.validar_factura_cliente', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('arca_wsapoc.habilitado', true), FILTER_VALIDATE_BOOLEAN);
@endphp
<script>window.REQUIERE_VALIDACION_APOC_OPERACION = @json($requiereValidacionApocOperacion);</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@php
    $politicaCliente = isset($remito) && $remito->clientes
        ? \App\Support\Ventas\ClientePoliticaComercialSupport::payload($remito->clientes)
        : null;
@endphp
@include('includes.ventas.cliente_politica_contexto', ['contextoPoliticaCliente' => 'boleta', 'politicaCliente' => $politicaCliente])
<script src="{{asset("assets/pages/scripts/ventas/cliente/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/articulo/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/transporte/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/zonavta/consulta.js")}}" type="text/javascript"></script>
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
@include('includes.ventas.cliente_despacho_js')
<script src="{{ asset('assets/pages/scripts/ventas/tipo_comprobante_preview.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/tipo_comprobante_preview.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/remito/crear.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/remito/crear.js')) ?: time() }}" type="text/javascript"></script>

<script>
    var CLIENTE_STOCK_ID = "{{ config('cliente.CLIENTE_STOCK_ID') }}";
    var PROFORMA = "{{ config('cliente.PROFORMA') }}";
    var MOROSO = "{{ config('cliente.MOROSO') }}";
    var NO_FACTURAR = "{{ config('cliente.NO_FACTURAR') }}";
    window.remitoPuedeModificarPrecio = @json($puedeModificarPrecioRemito ?? false);

	function sub()
	{
        if (window.AnitaGrabacion && window.AnitaGrabacion.enCurso()) {
            return false;
        }

        if ($('#formgeneral').hasClass('pedido-bloqueado-padron')) {
            if (typeof window.notificarBloqueoPadronCliente === 'function') {
                window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede guardar el remito con este cliente.');
            } else {
                alert('Problemas en ARCA: no puede guardar el remito con este cliente.');
            }
            return false;
        }

        if (typeof validarLugarEntregaAntesGuardar === 'function' && !validarLugarEntregaAntesGuardar()) {
            return false;
        }

        if (typeof validarListaprecioLineasFormularioVentas === 'function'
            && !validarListaprecioLineasFormularioVentas('#tbody-tabla tr')) {
            return false;
        }

        var form = document.getElementById('formgeneral');
        $('.remito-carga-bloqueable').filter('button, input[type="submit"]').prop('disabled', true);
        if (window.AnitaGrabacion && typeof window.AnitaGrabacion.enviar === 'function') {
            window.AnitaGrabacion.enviar(form);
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
            setTimeout(() => { muestraTipoSuspension(); }, 1500);
    	});
		$("#divlugar").show();
        var cliente_id = $("#cliente_id").val();
        if (cliente_id > 0) {
            completarCliente_Entrega(cliente_id, false);
            asignaDatosCliente(cliente_id, false);
        }
        setTimeout(() => { muestraTipoSuspension(); }, 1000);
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
                <h3 class="card-title">Editar remito · ID {{ $remito->id }} · {{ $remito->codigo }}</h3>
                <div class="card-tools d-flex flex-wrap align-items-center" style="gap: 4px;">
                    @include('includes.ventas.link_mi_impresora')
                    @if (!empty($mostrarFacturarRemito))
                        <button type="button" onclick="generaFactura()" class="btn btn-success btn-sm" data-padron-accion-factura="1">
                            <i class="fa fa-fw fa-file-invoice"></i> Facturar
                        </button>
                    @endif
                    @php
                        $ventaRemitoVisible = $remito->estadoremito == 'Facturado'
                            && $remito->venta_id
                            && \App\Support\Ventas\PedidoFacturaAnitaArchivosSupport::esVentaVisible($remito->ventas);
                    @endphp
                    @if ($ventaRemitoVisible && can('listar-factura', false))
                        <a href="{{ route('lista_una_factura', array_filter([
                                'id' => $remito->venta_id,
                                'retorno' => \App\Support\Ventas\RemitoListadoSupport::pathRetornoIndex($filtrosQuery ?? []),
                            ])) }}"
                           class="btn btn-outline-primary btn-sm"
                           title="Listar la factura"
                           target="_blank"
                           rel="noopener">
                            <i class="fas fa-file-invoice"></i> Factura
                        </a>
                    @endif
                    @php
                        $retornoImpresionRemito = \App\Support\Ventas\RemitoListadoSupport::pathRetornoIndex($filtrosQuery ?? []);
                    @endphp
                    <a href="{{ route('listar_remito', array_filter(['id' => $remito->id, 'retorno' => $retornoImpresionRemito])) }}"
                       class="btn btn-outline-primary btn-sm"
                       title="Imprimir remito">
                        <i class="fa fa-print"></i> Remito
                    </a>
                    <a href="{{ route('listar_remito_pdf', array_filter(['id' => $remito->id, 'retorno' => $retornoImpresionRemito])) }}"
                       class="btn btn-outline-danger btn-sm"
                       title="Descargar remito en PDF (sin imprimir)"
                       target="_blank"
                       rel="noopener">
                        <i class="fas fa-file-pdf"></i> PDF
                    </a>
                    @if (can('listar-cuentacorriente-cliente', false))
                        <a href="{{ route('listar_cuentacorriente_cliente', ['id' => $remito->cliente_id]) }}"
                           target="_blank"
                           rel="noopener"
                           class="btn btn-outline-secondary btn-sm"
                           title="Cuenta Corriente">
                            <i class="fa fa-folder-open"></i> Cta. cte.
                        </a>
                    @endif
                    @if (empty($ocultarVolver))
                    <a href="{{ route('remito', $filtrosQuery ?? []) }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_remito', ['id' => $remito->id] + ($filtrosQuery ?? [])) }}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-articulo-solo-facturable="1" data-restringe-articulo-cliente="1" data-mensaje-grabacion="Grabando remito…" onsubmit="return typeof validarLugarEntregaAntesGuardar !== 'function' || validarLugarEntregaAntesGuardar();">
                @csrf @method("put")
                @if (!empty($soloConsulta))
                    <input type="hidden" name="origen" value="modal_consulta">
                    <input type="hidden" name="vista" value="consulta">
                @endif
                <div class="card-body">
        			<input type="hidden" id="codigo" name="codigo" value="{{$remito->codigo}}" >
        			<input type="hidden" id="remito_id" name="remito_id" value="{{$remito->id}}" >
                    @php $datos = ["funcion" => "editar"]; @endphp
                    @include('ventas.remito.form', $datos)
                </div>
                <div class="card-footer">
                    @if ($remito->estadoremito != "Facturado")
                        <div class="row">
                            <div class="col-lg-6">
                                @if (!empty($puedeActualizarRemito))
                                    <button type="submit" onclick="return sub()" class="btn btn-success btn-sm remito-carga-bloqueable">
                                        <i class="fa fa-save"></i> Guardar
                                    </button>
                                @endif
                                @if (!empty($soloConsulta))
                                    <button type="button" class="btn btn-secondary btn-sm @if(!empty($puedeActualizarRemito)) ml-2 @endif" onclick="window.close()">Cerrar solapa</button>
                                @endif
                            </div>
                        </div>
                    @elseif (!empty($soloConsulta))
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="window.close()">Cerrar solapa</button>
                        </div>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.compras.arca_apoc_validacion_modal')
@endsection
