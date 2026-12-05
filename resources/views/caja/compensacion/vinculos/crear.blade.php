@extends("theme.$theme.layout")

@section('titulo')
    Nuevo vínculo compensación
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/compras/proveedor/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/proveedor/consulta.js')) ?: time() }}"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Nuevo vínculo</h3>
                <div class="card-tools">
                    <a href="{{ route('compensacion_vinculos') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_compensacion_vinculo') }}" method="POST" class="form-horizontal form--label-right" id="form-general" data-enter-campos="1" autocomplete="off">
                @csrf
                <div class="card-body">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => old('empresa_id', $empresa_id),
                        'solo_lectura' => false,
                    ])

                    @php
                        $clienteId = old('cliente_id');
                        $cliente = $clienteId ? \App\Models\Ventas\Cliente::query()->find($clienteId) : null;
                        $proveedorId = old('proveedor_id');
                        $proveedor = $proveedorId ? \App\Models\Compras\Proveedor::query()->find($proveedorId) : null;
                    @endphp

                    <div class="form-group row tm-cliente-campo gastro-campo-consulta">
                        <label class="col-lg-4 control-label text-right pr-2 requerido">Cliente</label>
                        <div class="col-lg-7">
                            <div class="d-flex flex-nowrap align-items-center" style="gap:4px;">
                                <input type="hidden" name="cliente_id" id="cliente_id" class="cliente_id" value="{{ $clienteId }}">
                                <button type="button" class="btn-accion-tabla consultacliente" title="Consulta clientes (F1)"><i class="fa fa-search text-primary"></i></button>
                                <input type="text" class="form-control codigocliente" style="width:5.5rem" value="{{ old('cliente_codigo', $cliente->codigo ?? '') }}" placeholder="Cód." autocomplete="off">
                                <input type="text" class="form-control nombrecliente text-truncate" readonly value="{{ old('cliente_nombre', $cliente->nombre ?? '') }}" placeholder="Nombre" style="flex:1">
                            </div>
                        </div>
                    </div>

                    @include('compras.partials.campo_consulta_proveedor', [
                        'prefix' => 'comp',
                        'proveedorId' => $proveedorId,
                        'codigo' => old('proveedor_codigo', $proveedor->codigo ?? ''),
                        'nombre' => old('proveedor_nombre', $proveedor->nombre ?? ''),
                        'required' => true,
                    ])

                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Activo</label>
                        <div class="col-lg-3">
                            <select name="activo" class="form-control">
                                <option value="1" @selected(old('activo', '1') === '1')>Sí</option>
                                <option value="0" @selected(old('activo') === '0')>No</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Observaciones</label>
                        <div class="col-lg-7">
                            <textarea name="observaciones" class="form-control" rows="2">{{ old('observaciones') }}</textarea>
                        </div>
                    </div>

                    <div class="form-group row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-7">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="confirmar_cuit_distinto" name="confirmar_cuit_distinto" value="1" @checked(old('confirmar_cuit_distinto'))>
                                <label class="custom-control-label" for="confirmar_cuit_distinto">
                                    Confirmo el vínculo aunque el CUIT no coincida o falte
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-6">
                            @include('includes.boton-form-crear')
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.ventas.modalconsultacliente')
@include('includes.compras.modalconsultaproveedor')
@endsection
