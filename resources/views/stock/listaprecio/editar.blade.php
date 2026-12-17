@extends("theme.$theme.layout")
@section('titulo')
    Listas de precios
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    use App\Support\Navegacion\RetornoLlamadorSupport;
    $soloConsulta = ! empty($soloConsulta);
    $puedeActualizar = ! empty($puedeActualizar);
    $urlRetorno = $urlRetorno ?? '';
    $volverListadoUrl = route('listaprecio', $filtrosQuery ?? []);
    $tituloCard = ($soloConsulta && ! $puedeActualizar) ? 'Consultar lista de precio' : 'Editar lista de precio';
    $etiquetaRetorno = $urlRetorno !== '' ? RetornoLlamadorSupport::etiqueta($urlRetorno) : '';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $tituloCard }}</h3>
                <div class="card-tools ml-auto">
                    @if ($soloConsulta)
                        @if ($urlRetorno !== '')
                            <a href="{{ $urlRetorno }}" class="btn btn-outline-light btn-sm" data-modo-consulta-omitir="1">
                                <i class="fa fa-reply-all"></i> {{ $etiquetaRetorno }}
                            </a>
                        @endif
                        <button type="button" class="btn btn-outline-light btn-sm ml-1" onclick="window.close();">
                            <i class="fa fa-times"></i> Cerrar solapa
                        </button>
                    @else
                        <a href="{{ $volverListadoUrl }}" class="btn btn-outline-light btn-sm">
                            <i class="fa fa-reply-all"></i> Volver al listado
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_listaprecio', ['id' => $data->id] + ($filtrosQuery ?? [])) }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1" @if($soloConsulta && ! $puedeActualizar) onsubmit="return false;" @endif>
                @csrf
                @method('PUT')
                @if ($soloConsulta)
                    <input type="hidden" name="origen" value="modal_consulta">
                    <input type="hidden" name="vista" value="consulta">
                    @if ($urlRetorno !== '')
                        <input type="hidden" name="retorno" value="{{ $urlRetorno }}">
                    @endif
                @endif
                <div class="card-body @if($soloConsulta && ! $puedeActualizar) pe-none @endif" @if($soloConsulta && ! $puedeActualizar) style="opacity:.92" @endif>
                    @include('stock.listaprecio.form')
                </div>
                <div class="card-footer">
                    @if (! $soloConsulta || $puedeActualizar)
                        @include('includes.boton-form-editar')
                    @endif
                    @if ($soloConsulta)
                        @if ($urlRetorno !== '')
                            <a href="{{ $urlRetorno }}" class="btn btn-outline-secondary btn-sm @if(! $soloConsulta || $puedeActualizar) ml-2 @endif" data-modo-consulta-omitir="1">
                                <i class="fa fa-reply-all"></i> {{ $etiquetaRetorno }}
                            </a>
                        @endif
                        <button type="button" class="btn btn-secondary btn-sm ml-2" onclick="window.close();">Cerrar solapa</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
