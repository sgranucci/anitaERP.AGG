@extends("theme.$theme.layout")
@section('titulo')
    Agrupación libro diario
@endsection

@section('contenido')
@include('includes.form-error')
@include('includes.mensaje')

<div class="card card-primary">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-object-group"></i> Criterios de agrupación virtual (libro diario)</h3>
        <div class="card-tools">
            <a href="{{ route('libro_diario') }}" class="btn btn-outline-info btn-sm">
                <i class="fa fa-reply-all"></i> Volver al libro diario
            </a>
        </div>
    </div>

    <form method="get" action="{{ route('libro_diario_agrupacion') }}" class="border-bottom px-3 pt-3" data-enter-campos="1">
        <div class="form-group row">
            <label class="col-lg-3 control-label text-right pr-2">Alcance</label>
            <div class="col-lg-6">
                <select name="empresa_id" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="0" {{ (int) $empresa_id === 0 ? 'selected' : '' }}>Default global (todas las empresas)</option>
                    @foreach ($empresa_query as $empresa)
                        <option value="{{ $empresa->id }}" {{ (int) $empresa_id === (int) $empresa->id ? 'selected' : '' }}>
                            {{ $empresa->nombre }}
                        </option>
                    @endforeach
                </select>
                <small class="text-muted">Si hay fila por empresa, pisa el default global solo para esa empresa.</small>
            </div>
        </div>
    </form>

    <form method="post" action="{{ route('actualizar_libro_diario_agrupacion') }}" id="form-general" class="form-horizontal" data-enter-campos="1">
        @csrf
        @method('put')
        <input type="hidden" name="empresa_id" value="{{ (int) $empresa_id }}">
        <div class="card-body">
            <div class="alert alert-info py-2">
                La agrupación es <strong>solo para imprimir</strong> el libro diario: no modifica los asientos físicos.
                Resumido mensual/anual consolida por cuenta y usa como fecha el último día del período.
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>Módulo</th>
                            <th>Modo</th>
                            <th class="text-center">Separar por moneda</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $fila)
                            <tr>
                                <td>{{ $fila->etiqueta }}</td>
                                <td>
                                    <select name="modo[{{ $fila->modulo }}]" class="form-control form-control-sm">
                                        <option value="por_operacion" {{ $fila->modo === 'por_operacion' ? 'selected' : '' }}>Por operación</option>
                                        <option value="resumido_mensual" {{ $fila->modo === 'resumido_mensual' ? 'selected' : '' }}>Resumido mensual</option>
                                        <option value="resumido_anual" {{ $fila->modo === 'resumido_anual' ? 'selected' : '' }}>Resumido anual</option>
                                    </select>
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" name="separar_por_moneda[{{ $fila->modulo }}]" value="1"
                                        {{ $fila->separar_por_moneda ? 'checked' : '' }}>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fa fa-save"></i> Guardar criterios
            </button>
        </div>
    </form>
</div>
@endsection
