@extends("theme.$theme.layout")
@section('titulo')
    Clientes Congelados
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $ocultarVolver = $ocultarVolver ?? false;
    $soloConsulta = $soloConsulta ?? false;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar Cliente Congelado</h3>
                <div class="card-tools">
                    @if (! $ocultarVolver)
                        <a href="{{route('consulta_cliente_congelado_uif')}}" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{route('actualiza_cliente_congelado_uif', ['id' => $data->id])}}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off"
                @if ($ocultarVolver)
                    data-origen-modal-consulta="1"
                @endif
            >
                @csrf @method("put")
                @if ($ocultarVolver)
                    <input type="hidden" name="origen" value="modal_consulta">
                    <input type="hidden" name="vista" value="consulta">
                @endif
                <div class="card-body {{ $soloConsulta ? 'pe-none' : '' }}">
                    @include('uif.cliente_congelado_uif.form')
                </div>
            </form>
            <div class="card-footer">
                <div class="row">
                    <div class="col-lg-3"></div>
                    <div class="col-lg-6">
                        @if (! $soloConsulta)
                            <button type="submit" form="form-general" class="btn botonsubmit btn-success">Actualizar</button>
                        @endif
                        @if ($ocultarVolver)
                            @include('includes.boton-form-consulta-modal')
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
