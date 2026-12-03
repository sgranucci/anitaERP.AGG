@extends("theme.$theme.layout")
@section('titulo')
    Editar motivo de devolución
@endsection
@php
    $muestraNcMotivo = \App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport::habilitado();
@endphp
@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@if ($muestraNcMotivo)
<script src="{{ asset('assets/pages/scripts/stock/depmae/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/consulta.js')) ?: time() }}"></script>
<script>
$(function () {
    if (typeof window.activa_eventos_consultadeposito === 'function') {
        window.activa_eventos_consultadeposito();
    }
});
</script>
@endif
@endsection
@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Editar motivo de devolución</h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('facturacion_local_motivos_devolucion') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <form action="{{ route('actualizar_motivo_devolucion', $data->id) }}" method="POST" id="form-general" class="form-horizontal" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <input type="hidden" id="empresa_id" value="{{ (int) ($data->deposito->empresa_id ?? \App\Models\Configuracion\Empresa::query()->orderBy('id')->value('id') ?? 0) }}">
                <div class="card-body">
                    @include('ventas.facturacion_local.motivo_devolucion.partials.form')
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">Actualizar</button>
                </div>
            </form>
        </div>
    </div>
</div>
@if ($muestraNcMotivo)
@include('includes.stock.modalconsultadeposito')
@endif
@endsection
