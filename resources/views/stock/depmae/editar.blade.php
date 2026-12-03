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
    $soloConsulta = ! empty($soloConsulta);
    $puedeActualizar = ! empty($puedeActualizarDeposito);
    $tituloCard = ($soloConsulta && ! $puedeActualizar) ? 'Consultar depósito' : 'Editar depósito';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $tituloCard }}</h3>
                <div class="card-tools ml-auto">
                    @if (empty($ocultarVolver))
                    <a href="{{ $volverListadoUrl }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_depmae', ['id' => $data->id] + ($filtrosQuery ?? [])) }}" id="form-general" class="form-horizontal" method="POST" autocomplete="off" data-enter-campos="1" @if($soloConsulta && ! $puedeActualizar) onsubmit="return false;" @endif>
                @csrf
                @method('PUT')
                @if ($soloConsulta)
                    <input type="hidden" name="origen" value="modal_consulta">
                @endif
                <div class="card-body @if($soloConsulta && ! $puedeActualizar) pe-none @endif" @if($soloConsulta && ! $puedeActualizar) style="opacity:.92" @endif>
                    @include('stock.depmae.form')
                </div>
                <div class="card-footer">
                    @if (! $soloConsulta)
                        @include('includes.boton-form-editar')
                    @else
                        @if ($puedeActualizar)
                            @include('includes.boton-form-editar')
                        @endif
                        <button type="button" class="btn btn-secondary @if($puedeActualizar) ml-2 @endif" onclick="window.close()">Cerrar solapa</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
