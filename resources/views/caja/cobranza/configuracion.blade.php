@extends("theme.$theme.layout")

@section('titulo')
    Configuración de cobranzas
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var empresa = document.getElementById('empresa_id');
    if (!empresa || empresa.tagName !== 'SELECT') {
        return;
    }
    empresa.addEventListener('change', function () {
        if (!empresa.value) {
            return;
        }
        window.location = @json(route('editar_configuracion_cobranza')) + '?empresa_id=' + encodeURIComponent(empresa.value);
    });
});
</script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Configuración de cobranzas</h3>
                <div class="card-tools ml-auto">
                    @if (can('listar-cobranza', false))
                        <a href="{{ route('cobranza') }}" class="btn btn-outline-light btn-sm">
                            <i class="fa fa-reply-all"></i> Volver
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_configuracion_cobranza') }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $empresa_id,
                        'solo_lectura' => false,
                        'col_label' => 'col-lg-4 control-label text-right pr-2',
                        'col_input' => 'col-lg-4',
                    ])

                    @if (! $empresa_id)
                        <div class="alert alert-warning">
                            Seleccione una empresa para editar la configuración.
                        </div>
                    @else
                        <div class="form-group row">
                            <label for="grabacion" class="col-lg-4 control-label text-right pr-2">Al grabar</label>
                            <div class="col-lg-4">
                                @php $modo = old('grabacion', $grabacion ?? 'CON_PRECARGA'); @endphp
                                <select class="form-control" name="grabacion" id="grabacion" required>
                                    <option value="CON_PRECARGA" @selected($modo === 'CON_PRECARGA')>Con precarga</option>
                                    <option value="SIN_PRECARGA" @selected($modo === 'SIN_PRECARGA')>Confirmada al grabar</option>
                                </select>
                                <small class="form-text text-muted">
                                    Con precarga la cobranza queda en PRE CARGA y el asiento se genera al confirmar.
                                    Confirmada al grabar deja la cobranza en CONFIRMADA y genera el asiento en el alta.
                                    Vale solo para esta empresa.
                                </small>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-6">
                            @if ($empresa_id && can('actualizar-configuracion-cobranza', false))
                                @include('includes.boton-form-editar')
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
