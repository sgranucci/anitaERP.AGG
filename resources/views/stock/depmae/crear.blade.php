@extends("theme.$theme.layout")
@section('titulo')
    Depósitos
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/depmae/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/form.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('depmae', $filtrosQuery ?? []);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Nuevo depósito</h3>
                <div class="card-tools ml-auto">
                    <a href="{{ $volverListadoUrl }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_depmae', $filtrosQuery ?? []) }}" id="form-general" class="form-horizontal" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                <div class="card-body">
                    @include('stock.depmae.form')
                </div>
                <div class="card-footer">
                    @include('includes.boton-form-crear')
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
