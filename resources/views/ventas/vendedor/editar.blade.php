@extends("theme.$theme.layout")
@section('titulo')
    Vendedores
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/vendedor/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/vendedor/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/vendedor/crear.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/vendedor/crear.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $puedeActualizar = can('actualizar-vendedores', false);
    $modoConsulta = request()->query('vista') === 'consulta' || request()->query('origen') === 'modal_consulta';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar vendedor</h3>
                <div class="card-tools">
                    @if ($modoConsulta)
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.close();">
                            Cerrar solapa
                        </button>
                    @elseif (isset($urlOrigen))
                        <a href="javascript:history.back()" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> Volver a consulta
                        </a>
                    @else
                        <a href="{{ route('vendedor') }}" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_vendedor', ['id' => $data->id]) }}" id="form-general"
                class="form-horizontal {{ $modoConsulta && ! $puedeActualizar ? 'pe-none' : '' }}"
                method="POST" autocomplete="off" data-enter-campos="1">
                @csrf @method('put')
                <div class="card-body">
                    @include('includes.tabs-activas-estilos')
                    <div class="tabs-activas">
                        <ul class="nav nav-tabs" id="tabs-vendedor" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active" id="tab-datos-tab" data-toggle="tab" href="#tab-datos" role="tab">
                                    <i class="fa fa-info-circle"></i> Datos principales
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" id="tab-asociados-tab" data-toggle="tab" href="#tab-asociados" role="tab">
                                    <i class="fa fa-users"></i> Vendedores asociados
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="tab-content pt-3">
                        <div class="tab-pane fade show active" id="tab-datos" role="tabpanel">
                            @include('ventas.vendedor.form')
                        </div>
                        <div class="tab-pane fade" id="tab-asociados" role="tabpanel">
                            @include('ventas.vendedor.form2')
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    @if ($modoConsulta)
                        @if ($puedeActualizar)
                            <button type="submit" class="btn btn-success">Actualizar</button>
                        @endif
                        <button type="button" class="btn btn-outline-secondary" onclick="window.close();">Cerrar solapa</button>
                    @else
                        <button type="submit" class="btn btn-success">Actualizar</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.ventas.modalconsultavendedor')
@endsection
