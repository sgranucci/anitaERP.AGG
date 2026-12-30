@extends("theme.$theme.layout")
@section('titulo')
    Grupos de centros de costo
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('centrocosto_grupo', $filtrosQuery ?? []);
@endphp
@include('includes.tabs-activas-estilos')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Crear grupo de centros de costo</h3>
                <div class="card-tools">
                    <a href="{{ $volverListadoUrl }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_centrocosto_grupo', $filtrosQuery ?? []) }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                <div class="card-body">
                    <div class="tabs-activas">
                        <ul class="nav nav-tabs" id="tabs-centrocosto-grupo" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active" id="tab-datos-grupo-link" data-toggle="tab" href="#tab-datos-grupo" role="tab">
                                    Datos del grupo
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" id="tab-centros-grupo-link" data-toggle="tab" href="#tab-centros-grupo" role="tab">
                                    Centros de costo
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="tab-content pt-3">
                        <div class="tab-pane fade show active" id="tab-datos-grupo" role="tabpanel">
                            @include('contable.centrocosto_grupo.form')
                        </div>
                        <div class="tab-pane fade" id="tab-centros-grupo" role="tabpanel">
                            <p class="text-muted mb-0">Guarde el grupo para asignar centros de costo.</p>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-3"></div>
                        <div class="col-lg-6">
                            @include('includes.boton-form-crear')
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
