@extends("theme.$theme.layout")
@section('titulo')
    Comprobante de Ventas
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
@php
    $layoutItemsPedido = $layoutItemsPedido ?? facturaUsaLayoutItemsPedido();
@endphp
<script>
    window.FL_FACTURA_LAYOUT_PEDIDO = @json($layoutItemsPedido);
    window.FACTURA_CONCEPTO_OBLIGATORIO_SIN_ARTICULO = @json((bool) config('facturacion.CONCEPTO_OBLIGATORIO_SIN_ARTICULO', false));
    window.NOTA_CREDITO_CLIENTE = @json(\App\Support\Ventas\NotaCreditoClienteAprobacionSupport::payloadFrontend());
    window.facturaPuedeModificarPrecioNc = @json(! empty($puedeModificarPrecioNc));
    window.facturaPermisoModificarPrecioNc = @json(! empty($puedeModificarPrecioNc));
    window.facturaPuedeModificarPrecioFactura = @json(! empty($puedeModificarPrecioFactura));
    window.facturaPermisoModificarPrecioFactura = @json(! empty($permisoModificarPrecioFactura));
</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/padron-operacion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/padron-operacion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@php
    $politicaCliente = isset($data) && isset($data->clientes)
        ? \App\Support\Ventas\ClientePoliticaComercialSupport::payload($data->clientes)
        : null;
    $avisosCliente = isset($data) && isset($data->clientes)
        ? \App\Support\Ventas\ClienteAvisoSupport::payloadVigentes($data->clientes)
        : [];
@endphp
@include('includes.ventas.cliente_politica_contexto', [
    'contextoPoliticaCliente' => 'factura',
    'politicaCliente' => $politicaCliente,
    'avisosCliente' => $avisosCliente,
])
@include('includes.ventas.preferencias_facturacion_scripts')
@include('includes.ventas.facturacion_circuito_scripts')
<script src="{{ asset('assets/pages/scripts/ventas/tipotransaccion/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/tipotransaccion/consulta.js')) ?: time() }}" type="text/javascript"></script>
@include('ventas.partials.aviso_deposito_facturacion')
<script src="{{asset("assets/pages/scripts/ventas/factura/crear.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/crear.js')) ?: time() }}" type="text/javascript"></script>
@include('ventas.factura.partials.ot_pedido_scripts')
@include('ventas.factura.partials.picking_pedido_scripts')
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
<script src="{{ asset('assets/pages/scripts/stock/depmae/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/contable/cuentacontable/consulta.js")}}" type="text/javascript"></script>
@include('includes.contable.asiento_montos_formato_js')
<script src="{{asset("assets/pages/scripts/contable/asiento/asiento_externo.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/contable/asiento/asiento_externo.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cliente/consulta.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/vendedor/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/transporte/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/transporte/consulta.js')) ?: time() }}" type="text/javascript"></script>

<script>
	function sub()
	{
        if (typeof window.formularioVentasBloqueadoPorPadron === 'function' && window.formularioVentasBloqueadoPorPadron()) {
            if (typeof window.notificarBloqueoPadronCliente === 'function') {
                window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede operar con este cliente.');
            } else {
                alert('Problemas en ARCA: no puede operar con este cliente.');
            }
            return false;
        }

        if (typeof window.clienteEsDespacho === 'function' && window.clienteEsDespacho($('#cliente_id').val())) {
            alert(typeof window.mensajeClienteDespachoNoFacturable === 'function'
                ? window.mensajeClienteDespachoNoFacturable()
                : 'El cliente DESPACHO no se factura. Use Transferir al despacho.');
            return false;
        }

        // onsubmit → padrón + overlay AJAX (no llamar enviar directo: reentraba padrón).
        $('#formgeneral').trigger('submit');
        return false;
    }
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
		if (cliente_id > 0) {
        	completarCliente_Entrega(cliente_id);
			if (typeof asignaDatosCliente === 'function') {
				asignaDatosCliente(cliente_id, false);
			}
		}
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
                @if (! empty($flGeneraNotaDeDebito))
                    <h3 class="card-title">Generar nota de d&eacute;bito</h3>
                @elseif (isset($flGeneraNotaDeCredito))
                    <h3 class="card-title">Generar nota de cr&eacute;dito</h3>
                @else
                    <h3 class="card-title">Editar comprobante de venta</h3>
                @endif
                <span class="ml-2">ID {{ $data->id }} — {{ $data->codigo }}</span>
                <div class="card-tools">
                    @include('includes.ventas.link_mi_impresora')
                    @php
                        $enSolapaEmbed = request()->boolean('embed');
                        $paramsImpresionFactura = ['id' => $data->id];
                        if ($enSolapaEmbed) {
                            $paramsImpresionFactura['retorno'] = parse_url(route('cerrar_solapa_impresion_embed'), PHP_URL_PATH);
                        }
                    @endphp
                    @if (can('listar-factura', false))
                        <a href="{{ route('lista_una_factura', $paramsImpresionFactura) }}" class="btn btn-outline-light btn-sm" title="Listar el comprobante por impresora">
                            <i class="fa fa-print"></i> Impresora
                        </a>
                        <a href="{{ route('lista_una_factura_pdf', $paramsImpresionFactura) }}" class="btn btn-outline-light btn-sm" title="Listar el comprobante en PDF">
                            <i class="fas fa-file-pdf"></i> PDF
                        </a>
                        <a href="{{ route('lista_una_factura_copias', $paramsImpresionFactura) }}" class="btn btn-outline-light btn-sm" title="Imprimir eligiendo copias">
                            <i class="fa fa-copy"></i> Copias
                        </a>
                        @if (can('enviar-factura-mail', false))
                        <form action="{{ route('enviar_factura_mail', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Enviar la factura por mail al cliente?');">
                            @csrf
                            <button type="submit" class="btn btn-outline-light btn-sm" title="Enviar factura por mail">
                                <i class="fa fa-envelope"></i> Mail
                            </button>
                        </form>
                        @endif
                    @endif
                    @if ($enSolapaEmbed)
                        <button type="button" class="btn btn-outline-info btn-sm" onclick="if (window.parent && window.parent !== window) { window.parent.postMessage({ type: 'erp-workspace-close' }, '*'); } else { window.location.href = '{{ route('factura') }}'; }">
                            <i class="fa fa-times"></i> Cerrar solapa
                        </button>
                    @else
                        <a href="{{ isset($urlOrigen) ? 'javascript:history.back()' : route('factura') }}" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> {{ isset($urlOrigen) ? 'Volver atrás' : 'Volver al listado' }}
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{route('grabar_comprobante')}}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-articulo-solo-facturable="1" data-restringe-articulo-cliente="{{ ! empty($flGeneraNotaDeDebito) || ! isset($flGeneraNotaDeCredito) ? '1' : '0' }}" data-factura-proceso="{{ ! empty($flGeneraNotaDeDebito) ? 'nd' : (isset($flGeneraNotaDeCredito) ? 'nc' : 'factura') }}" data-sin-bloqueo-grabacion="1" data-factura-redirect="{{ route('factura') }}" onsubmit="return typeof validarSubmitFacturaConOverlay === 'function' ? validarSubmitFacturaConOverlay(event) : (typeof validarPadronOperacionAntesSubmitForm === 'function' ? validarPadronOperacionAntesSubmitForm(event) : true);">
                @csrf @method("put")
                @include('includes.tabs-activas-estilos')
                <div class="tabs-activas px-3 pt-2">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" href="#" id="botonform1" role="tab">
                                <i class="fa fa-file-invoice"></i> Datos principales
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#" id="botonform2" role="tab">
                                <i class="fa fa-copy"></i> Asiento contable
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
        			<input type="hidden" id="codigo" name="codigo" value="{{$data->codigo}}" >
        			<input type="hidden" id="venta_id" name="venta_id" value="{{$data->id??''}}" >
                    @php $datos = ['funcion' => 'editar', 'consultaFacturasDia' => $consultaFacturasDia ?? false]; @endphp
                    @include('ventas.factura.form', $datos)
                    @include('includes.contable.formasientoexterno')
                </div>
                <div class="card-footer">
                    @if (! empty($flGeneraNotaDeDebito))
                        <button type="button" onclick="sub()" class="btn btn-success factura-carga-bloqueable" data-padron-accion-factura="1">
                            <i class="fa fa-plus"></i> Generar nota de d&eacute;bito
                        </button>
                        <span class="text-muted small ml-2">Copia total de la nota de cr&eacute;dito. Si no tiene percepci&oacute;n, la nota de d&eacute;bito sale igual.</span>
                    @elseif (isset($flGeneraNotaDeCredito))
                        <button type="button" onclick="sub()" class="btn btn-success factura-carga-bloqueable" data-padron-accion-factura="1">
                            <i class="fa fa-undo"></i> Generar nota de cr&eacute;dito
                        </button>
                    @elseif (! empty($asientoCuentasPuedeGuardar))
                        <button type="submit" form="form-asiento-factura" class="btn btn-success">
                            <i class="fa fa-save"></i> Actualizar asiento contable
                        </button>
                        <span class="text-muted small ml-2">Solo cuentas del asiento. Requiere per&iacute;odo contable abierto (o permiso de per&iacute;odo cerrado).</span>
                    @endif
                </div>
            </form>
            @if (! empty($asientoCuentasPuedeGuardar))
            <form id="form-asiento-factura" action="{{ route('actualizar_asiento_factura', ['id' => $data->id]) }}" method="POST" class="d-none">
                @csrf @method('put')
                @if (! empty($data->asientos->id))
                    <input type="hidden" name="asiento_version" value="{{ \App\Support\Contable\AsientoVersionGrabacionSupport::actual((int) $data->asientos->id) }}">
                @endif
                <input type="hidden" name="confirmar_cambio_imputacion" id="confirmar_cambio_imputacion" value="">
            </form>
            <script>
                (function () {
                    var formAsiento = document.getElementById('form-asiento-factura');
                    var formGeneral = document.getElementById('formgeneral');
                    if (!formAsiento || !formGeneral) {
                        return;
                    }
                    var cuentasOriginales = [];
                    formGeneral.querySelectorAll('[name="cuentacontable_ids[]"]').forEach(function (el) {
                        if (String(el.value || '').trim() !== '') {
                            cuentasOriginales.push(String(el.value));
                        }
                    });
                    cuentasOriginales.sort();

                    function lineasActualesAsiento() {
                        var lineas = [];
                        formGeneral.querySelectorAll('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').forEach(function (tr) {
                            var cuentaId = String((tr.querySelector('[name="cuentacontable_ids[]"]') || {}).value || '').trim();
                            if (!cuentaId) {
                                return;
                            }
                            var debe = String((tr.querySelector('[name="debeasientos[]"]') || {}).value || '').trim();
                            var haber = String((tr.querySelector('[name="haberasientos[]"]') || {}).value || '').trim();
                            if (!debe && !haber) {
                                return;
                            }
                            lineas.push({
                                cuenta_id: cuentaId,
                                cuenta: String((tr.querySelector('[name="codigoasientos[]"]') || {}).value || ''),
                                nombre: String((tr.querySelector('[name="nombrecuentacontables[]"]') || {}).value || ''),
                                centrocosto: String((tr.querySelector('[name="centrocostoasiento_ids[]"]') || {}).value || ''),
                                debe: debe,
                                haber: haber
                            });
                        });
                        return lineas;
                    }

                    function pideConfirmacionAsiento() {
                        var actuales = lineasActualesAsiento();
                        var ids = actuales.map(function (l) { return l.cuenta_id; }).sort();
                        return actuales.length < cuentasOriginales.length || ids.join(',') !== cuentasOriginales.join(',');
                    }

                    formAsiento.addEventListener('submit', function (ev) {
                        if (formAsiento.getAttribute('data-imputacion-confirmada') !== '1' && pideConfirmacionAsiento()) {
                            ev.preventDefault();
                            var originales = window.asientoFacturaLineasOriginales || [];
                            var despues = lineasActualesAsiento();
                            var idsAntes = originales.map(function (l) { return l.cuenta_id; }).sort().join(',');
                            var idsDespues = despues.map(function (l) { return l.cuenta_id; }).sort().join(',');
                            var motivos = [];
                            if (despues.length < originales.length) {
                                motivos.push('Se quitaron renglones (antes ' + originales.length + ', ahora ' + despues.length + ').');
                            }
                            if (idsAntes !== idsDespues) {
                                motivos.push('Cambió la cuenta de uno o más renglones.');
                            }
                            var $motivos = $('#confirmacion-imputacion-motivos');
                            $motivos.empty();
                            motivos.forEach(function (motivo) { $motivos.append($('<li>').text(motivo)); });
                            function filas(lineas) {
                                var html = '';
                                (lineas || []).forEach(function (linea) {
                                    var cuenta = (linea.cuenta || '') + (linea.nombre ? ' — ' + linea.nombre : '');
                                    html += '<tr><td>' + $('<div>').text(cuenta).html() + '</td><td>'
                                        + $('<div>').text(linea.centrocosto || '').html() + '</td><td class="text-right">'
                                        + $('<div>').text(linea.debe || '').html() + '</td><td class="text-right">'
                                        + $('<div>').text(linea.haber || '').html() + '</td></tr>';
                                });
                                return html || '<tr><td colspan="4" class="text-muted">Sin renglones</td></tr>';
                            }
                            $('#confirmacion-imputacion-antes').html(filas(originales));
                            $('#confirmacion-imputacion-despues').html(filas(despues));
                            $('#confirmacionImputacionModal').modal('show');
                            return;
                        }
                        formAsiento.querySelectorAll('[data-asiento-clone="1"]').forEach(function (n) {
                            n.parentNode.removeChild(n);
                        });
                        var names = [
                            'tipoasiento_id', 'fechaasiento', 'observacionasiento', 'numeroasiento', 'idasiento',
                            'cuentacontable_ids[]', 'codigoasientos[]', 'nombrecuentacontables[]',
                            'carga_cuentacontable_manuales[]', 'centrocostoasiento_ids[]', 'monedaasiento_ids[]',
                            'debeasientos[]', 'haberasientos[]', 'cotizacionasientos[]', 'observacionasientos[]'
                        ];
                        names.forEach(function (name) {
                            formGeneral.querySelectorAll('[name="' + name + '"]').forEach(function (el) {
                                var clone = el.cloneNode(true);
                                clone.removeAttribute('id');
                                clone.setAttribute('data-asiento-clone', '1');
                                if (clone.disabled) {
                                    clone.disabled = false;
                                }
                                if (el.tagName === 'SELECT') {
                                    clone.value = el.value;
                                }
                                formAsiento.appendChild(clone);
                            });
                        });
                    });
                })();
            </script>
            @include('contable.asiento.partials.modal_confirmacion_imputacion')
            <script>
                (function () {
                    var originales = [];
                    document.querySelectorAll('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').forEach(function (tr) {
                        var cuentaId = String((tr.querySelector('[name="cuentacontable_ids[]"]') || {}).value || '').trim();
                        if (!cuentaId) {
                            return;
                        }
                        originales.push({
                            cuenta_id: cuentaId,
                            cuenta: String((tr.querySelector('[name="codigoasientos[]"]') || {}).value || ''),
                            nombre: String((tr.querySelector('[name="nombrecuentacontables[]"]') || {}).value || ''),
                            centrocosto: String((tr.querySelector('.centrocostoasiento_id_previo') || {}).value || ''),
                            debe: String((tr.querySelector('[name="debeasientos[]"]') || {}).value || ''),
                            haber: String((tr.querySelector('[name="haberasientos[]"]') || {}).value || '')
                        });
                    });
                    window.asientoFacturaLineasOriginales = originales;
                    $('#acepta-confirmacion-imputacion').on('click', function () {
                        var formAsiento = document.getElementById('form-asiento-factura');
                        $('#confirmar_cambio_imputacion').val('1');
                        formAsiento.setAttribute('data-imputacion-confirmada', '1');
                        $('#confirmacionImputacionModal').modal('hide');
                        if (typeof formAsiento.requestSubmit === 'function') {
                            formAsiento.requestSubmit();
                        } else {
                            $(formAsiento).trigger('submit');
                        }
                    });
                })();
            </script>
            @endif
        </div>
    </div>
</div>
@include('includes.compras.arca_apoc_validacion_modal')
@include('includes.ventas.modalconsultatipotransaccion')
@include('includes.contable.modalconsultacuentacontable')
@include('includes.proceso-overlay-factura')
@endsection
