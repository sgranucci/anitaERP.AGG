@extends("theme.$theme.layout")
@section('titulo')
Nueva recepción de proveedor
@endsection

@section("scripts")
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/articulo_proveedor/operativo.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/confirmar.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/confirmar.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/form.js')) ?: time() }}" type="text/javascript"></script>
@if (\App\Support\Stock\RecepcionProveedorRemitoCarneSupport::habilitado())
<script>
window.recepcionRemitoCarne = {
    consultarUrl: @json(route('recepcion_proveedor_remito_carne')),
    entregarUrl: @json(route('recepcion_proveedor_remito_carne_entregado'))
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/remito_carne.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/remito_carne.js')) ?: time() }}" type="text/javascript"></script>
@endif
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/consulta_oc.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/consulta_oc.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/depmae/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/consulta.js')) ?: time() }}" type="text/javascript"></script>
@if (config('recepcion_proveedor.modal_articulo_proveedor_habilitado'))
<script src="{{ asset('assets/pages/scripts/stock/recepcion_proveedor/modal_articulo_proveedor.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/recepcion_proveedor/modal_articulo_proveedor.js')) ?: time() }}" type="text/javascript"></script>
@endif
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('recepcion_proveedor', $filtrosQuery ?? []);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fa fa-truck"></i> Nueva recepción de proveedor</h3>
                <div class="card-tools d-flex flex-wrap align-items-center">
                    @include('stock.recepcion_proveedor.partials.boton_guardar_confirmar', [
                        'claseBoton' => 'btn-success btn-sm mr-2',
                    ])
                    <a href="{{ $volverListadoUrl }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_recepcion_proveedor', $filtrosQuery ?? []) }}" id="form-recepcion-proveedor" class="form-horizontal" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                <div class="card-body">
                    @include('stock.recepcion_proveedor.form', ['modoEdicion' => true, 'recepcion' => null])
                </div>
                <div class="card-footer">
                    <div class="d-flex flex-wrap align-items-center">
                        <button type="submit" class="btn botonsubmit btn-primary btn-sm mr-2 mb-1">
                            <i class="fa fa-save"></i> Guardar
                        </button>
                        @include('stock.recepcion_proveedor.partials.boton_guardar_confirmar', [
                            'claseBoton' => 'btn-success btn-sm mb-1',
                        ])
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@if(!($modoDevolucion ?? false))
@include('stock.recepcion_proveedor.partials.modal_accion_lineas_sin_cantidad')
@endif
@include('includes.stock.modalconsultadeposito')
@include('includes.stock.modalconsultaordencompra_recepcion')
@endsection
