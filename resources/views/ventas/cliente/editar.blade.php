@extends("theme.$theme.layout")
@section('titulo')
    Clientes
@endsection

@section("scripts")
<meta name="csrf-token" content="{{ csrf_token() }}">
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cliente/domicilio.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/domicilio.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cliente/domicilioentrega.js")}}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/domicilioentrega.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/articulo/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/configuracion/localidad/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/configuracion/provincia/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/zonavta/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/vendedor/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cobrador/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/distribuidor/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/listaprecio/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/cuentacontable/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/cuentacontable/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/transporte/consulta.js")}}" type="text/javascript"></script>
@php
    $clienteModalesAbmJs = public_path('assets/pages/scripts/ventas/cliente/consultas-modales-abm.js');
    $arcaPadronJs = public_path('assets/pages/scripts/ventas/cliente/arca-padron.js');
    $arcaPadronAsyncJs = public_path('assets/pages/scripts/compras/arca-padron-validacion-async.js');
    $arcaValidacionAbmJs = public_path('assets/pages/scripts/ventas/cliente/arca-validacion-abm.js');
    $clienteCrearJs = public_path('assets/pages/scripts/ventas/cliente/crear.js');
@endphp
<script src="{{ asset('assets/pages/scripts/ventas/cliente/consultas-modales-abm.js') }}?v={{ file_exists($clienteModalesAbmJs) ? filemtime($clienteModalesAbmJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/arca-padron.js') }}?v={{ file_exists($arcaPadronJs) ? filemtime($arcaPadronJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-padron-validacion-async.js') }}?v={{ file_exists($arcaPadronAsyncJs) ? filemtime($arcaPadronAsyncJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/arca-validacion-abm.js') }}?v={{ file_exists($arcaValidacionAbmJs) ? filemtime($arcaValidacionAbmJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/arca-apoc-validacion-async.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/arca-apoc-validacion-abm.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/crear.js') }}?v={{ file_exists($clienteCrearJs) ? filemtime($clienteCrearJs) : time() }}" type="text/javascript"></script>
@php
    $clienteAvisosJs = public_path('assets/pages/scripts/ventas/cliente/avisos.js');
@endphp
<script src="{{ asset('assets/pages/scripts/ventas/cliente/avisos.js') }}?v={{ file_exists($clienteAvisosJs) ? filemtime($clienteAvisosJs) : time() }}" type="text/javascript"></script>
@if (config('suitecrm.habilitado'))
@php
    $suitecrmNotasJs = public_path('assets/pages/scripts/ventas/cliente/suitecrm-notas.js');
@endphp
<script src="{{ asset('assets/pages/scripts/ventas/cliente/suitecrm-notas.js') }}?v={{ file_exists($suitecrmNotasJs) ? filemtime($suitecrmNotasJs) : time() }}" type="text/javascript"></script>
@endif
<script src="{{asset("assets/pages/scripts/admin/imprimirHtml.js")}}" type="text/javascript"></script>
<script>
    $(function () {
        $("#botontipoalta").click(function(){
                var tipoalta = 'D';
                
                $("#tipoalta").val(tipoalta);
                $("#botontipoalta").css('visibility', 'hidden');
        });
    });
    function sub()
	{
        
		$('#form-general').submit();
	}
</script>
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('cliente', $filtrosQuery ?? []);
    $retornoCc = \App\Support\Listado\QueryRetornoListado::queryStringDesdeRequestActual();
    $soloConsulta = ! empty($soloConsulta);
    $puedeActualizarCliente = ! empty($puedeActualizarCliente);
    $ocultarVolver = ! empty($ocultarVolver);
    $soloLecturaConsulta = $soloConsulta && ! $puedeActualizarCliente;
    // Emite NC se graba por AJAX con permiso propio: no depende de «actualizar-clientes».
    $puedeModificarEmiteNc = can('modifica-emite-nota-de-credito', false);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        @include('ventas.cliente.partials.arca_impuestos_alerta')
        @include('ventas.cliente.partials.cuit_duplicado_alerta')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title mb-0 d-inline-flex align-items-center flex-wrap">
                    @if ($soloLecturaConsulta)
                        Consultar Cliente
                    @else
                        Editar Cliente
                    @endif
                    @if (!empty($data->nombre))
                        <span class="font-weight-normal">· {{ $data->nombre }}</span>
                    @endif
                    @if (! \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
                        <small class="font-weight-normal">· ID {{ $data->id }}</small>
                    @endif
                    @if ($tipoalta == config('cliente.tipoalta')['PROVISORIO'][0])
                        <span class="badge badge-warning ml-2">Provisorio</span>
                    @endif
                    @include('ventas.cliente.partials.codigo_barra')
                </h3>

                <div class="card-tools">
                    @if ($puedeModificarEmiteNc)
                        <button type="button" id="botonemitenc"
                            class="btn btn-info btn-sm border btn-danger"
                            title="Clic para habilitar o deshabilitar la emisi&oacute;n de notas de cr&eacute;dito (se guarda al instante)">
                            <i id="iconoemitenc" class="fa fa-times"></i> Emite NC
                        </button>
                    @endif
                    @if (! $soloLecturaConsulta && $tipoalta == config('cliente.tipoalta')['PROVISORIO'][0])
                        <button type="button" id="botontipoalta" class="btn btn-info btn-sm">
                            <i class="fa fa-bell"></i> Cambia a DEFINITIVO
                        </button>
                    @endif
                   	@if (! $soloLecturaConsulta && can('suspender-clientes', false))
                        <button type="button" id="botonestado" class="btn btn-info btn-sm">
                            <i class="fa fa-bell"></i> Estado {{ $data->descripcionestado }}
                        </button>
                    @else
                        <button type="button" id="_" class="btn btn-info btn-sm" disabled>
                            <i class="fa fa-bell"></i> Estado {{ $data->descripcionestado }}
                        </button>
                    @endif
                    @if (! $soloLecturaConsulta && \App\Support\Ventas\ClienteRegularizacionAbmSupport::usuarioPuedeRegularizar())
                        <button type="button" id="btn-regularizar-cliente" class="btn btn-warning btn-sm js-btn-regularizar-cliente" title="Regularizado: pedido y facturaci&oacute;n permitidos pese a ARCA/APOC" style="display: {{ $data->estado === 'R' ? 'none' : 'inline-block' }};">
                            <i class="fa fa-check-circle"></i> Regularizar
                        </button>
                    @endif
                    @if (can('listar-cuentacorriente-cliente', false))
                        <a href="{{ route('listar_cuentacorriente_cliente', array_merge(['id' => $data->id], $retornoCc !== '' ? ['retorno' => $retornoCc] : [])) }}" target="_blank" class="btn btn-secondary btn-sm" title="Cuenta Corriente">
                            <i class="fa fa-folder-open">Cuenta Corriente</i>
                        </a>
                    @endif
                    @if (! $ocultarVolver)
                        @if (isset($urlOrigen))
                            <a href="javascript:history.back()" class="btn btn-outline-info btn-sm">
                                <i class="fa fa-fw fa-reply-all"></i> Volver atrás
                            </a>
                        @else
                            <a href="{{ $volverListadoUrl }}" class="btn btn-outline-info btn-sm">
                                <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                            </a>
                        @endif
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_cliente', ['id' => $data->id] + ($filtrosQuery ?? [])) }}" id="form-general" data-consultas-modales-abm="1" class="form-horizontal form--label-right" method="POST" enctype="multipart/form-data" autocomplete="off"
                data-cliente-id="{{ $data->id }}"
                data-puede-habilitar-cliente="{{ \App\Support\Ventas\ClienteHabilitacionAbmSupport::usuarioPuedeHabilitar() ? '1' : '0' }}"
                data-arca-validar-url="{{ route('validar_cliente_arca_padron', ['id' => $data->id]) }}"
                @if ($soloLecturaConsulta) onsubmit="return false;" @endif
            >
                @csrf @method("put")
                @if ($soloConsulta)
                    <input type="hidden" name="origen" value="modal_consulta">
                @endif
                <div class="card-body pt-0 pb-0 @if ($soloLecturaConsulta) pe-none @endif" @if ($soloLecturaConsulta) style="opacity:.92" @endif>
                    <input type="hidden" id="emitenotadecredito" name="emitenotadecredito" value="{{old('emitenotadecredito', $data->emitenotadecredito ?? '')}}" >
                    @include('ventas.cliente.partials.tabs_header', ['mostrarSuitecrm' => config('suitecrm.habilitado')])
                    <div class="tab-content pt-3 px-1">
                        @include('ventas.cliente.form1')
                        @include('ventas.cliente.form2')
                        @include('ventas.cliente.form3')
                        @include('ventas.cliente.form4')
                        @include('ventas.cliente.form5')
                        @include('ventas.cliente.form6')
                        @include('ventas.cliente.form7')
                        @include('ventas.cliente.form8')
                        @include('ventas.cliente.form10')
                        @include('ventas.cliente.form11')
                        @if (config('suitecrm.habilitado'))
                            @include('ventas.cliente.form9')
                        @endif
                        @include('ventas.cliente.suspensionmodal')
                    </div>
                    @include('ventas.cliente.partials.arca_padron_support', ['clienteId' => $data->id])
                    @include('ventas.cliente.partials.arca_apoc_validacion_support', ['clienteId' => $data->id])
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-3"></div>
                        <div class="col-lg-6 text-center">
                            @if (! $soloConsulta)
                                <button type="submit" onclick="sub()" class="btn botonsubmit btn-success">Actualizar</button>
                            @else
                                @if ($puedeActualizarCliente)
                                    <button type="submit" onclick="sub()" class="btn botonsubmit btn-success">Actualizar</button>
                                @endif
                                <button type="button" class="btn btn-secondary @if ($puedeActualizarCliente) ml-2 @endif" onclick="window.close()">Cerrar solapa</button>
                            @endif
                        </div>
                    </div>
                </div>
            </form>
            @include('compras.proveedor.arca-cuit-entry-modal')
            @include('includes.compras.arca_apoc_validacion_modal')
            @include('ventas.cliente.partials.recodificar_modal')
        </div>
    </div>
    @if (config('suitecrm.habilitado'))
        @include('ventas.cliente.suitecrm-nota-modal')
    @endif
</div>
@endsection
