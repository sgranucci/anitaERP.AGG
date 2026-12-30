@extends("theme.$theme.layout")
@section('titulo')
    Grupos de centros de costo
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/centrocosto/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/centrocosto_grupo/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/centrocosto_grupo/form.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('centrocosto_grupo', $filtrosQuery ?? []);
    $enConsulta = ! empty($consulta);
@endphp
@include('includes.tabs-activas-estilos')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">{{ ! empty($soloConsulta) ? 'Consultar' : 'Editar' }} grupo de centros de costo</h3>
                <div class="card-tools">
                    @if (! $enConsulta)
                    <a href="{{ $volverListadoUrl }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_centrocosto_grupo', ['id' => $data->id] + ($filtrosQuery ?? [])) }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1" @if(! empty($soloConsulta)) onsubmit="return false;" @endif>
                @csrf @method("put")
                @if ($enConsulta)
                    <input type="hidden" name="origen" value="modal_consulta">
                    <input type="hidden" name="vista" value="consulta">
                @endif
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
                                    <span class="badge badge-info">{{ (int) ($cantidadCentros ?? 0) }}</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="tab-content pt-3">
                        <div class="tab-pane fade show active" id="tab-datos-grupo" role="tabpanel">
                            <div @if(! empty($soloConsulta)) class="pe-none" @endif>
                                @include('contable.centrocosto_grupo.form')
                            </div>
                        </div>
                        <div class="tab-pane fade" id="tab-centros-grupo" role="tabpanel">
                            @include('contable.centrocosto_grupo.partials.solapa_centros')
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-3"></div>
                        <div class="col-lg-6">
                            @if (empty($soloConsulta) && can('actualizar-centrocosto-grupo', false))
                                @include('includes.boton-form-editar')
                            @endif
                            @if ($enConsulta)
                                <button type="button" class="btn btn-secondary" onclick="window.close()">Cerrar solapa</button>
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.contable.modalconsultacentrocosto')
@endsection
