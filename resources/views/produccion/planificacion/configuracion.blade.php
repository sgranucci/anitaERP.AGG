@extends("theme.$theme.layout")
@section('titulo')
    Configuración de planificación
@endsection
@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/plan-produccion.css') }}?v={{ @filemtime(public_path('assets/css/plan-produccion.css')) ?: time() }}">
@endsection
@section('contenido')
<div class="card card-primary">
    <div class="card-header"><h3 class="card-title">Planificación de producción</h3></div>
    <form method="post" action="{{ route('guardar_plan_produccion_config') }}" data-enter-campos="1">
        @csrf
        <div class="card-body">
            @include('includes.mensaje')
            <div class="form-group row">
                <label class="col-lg-3 control-label text-right pr-2">Depósitos de stock Anita</label>
                <div class="col-lg-4">
                    <input type="text" name="depositos_stock" class="form-control" value="{{ $depositos }}">
                    <small class="text-muted">Códigos separados por coma. Solo se propone stock si el saldo es positivo.</small>
                </div>
            </div>
            <div class="form-group row">
                <label class="col-lg-3 control-label text-right pr-2">Leer Anita hasta</label>
                <div class="col-lg-4">
                    <input type="date" name="anita_hasta" class="form-control" value="{{ $anitaHasta }}" required>
                    <small class="text-muted">Desde el día siguiente la venta sale del ERP y el stock se carga a mano.</small>
                </div>
            </div>
            <h5>Columnas de la propuesta</h5>
            <table class="table table-sm table-bordered">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr><th>Código</th><th>Nombre</th><th>Kg carro</th><th>% inyección</th><th>Activa</th></tr>
                </thead>
                <tbody>
                @foreach ($columnas as $col)
                    <tr>
                        <td>{{ $col->codigo }}</td>
                        <td><input class="form-control form-control-sm" name="col[{{ $col->id }}][nombre]" value="{{ $col->nombre }}"></td>
                        <td><input class="form-control form-control-sm" name="col[{{ $col->id }}][kg_carro]" value="{{ $col->kg_carro }}"></td>
                        <td><input class="form-control form-control-sm" name="col[{{ $col->id }}][pct_inyeccion]" value="{{ $col->pct_inyeccion }}"></td>
                        <td><input type="checkbox" name="col[{{ $col->id }}][activo]" value="1" @if ($col->activo) checked @endif></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <datalist id="pp-columnas">
                @foreach ($columnas as $col)
                    <option value="{{ $col->codigo }}">{{ $col->nombre }}</option>
                @endforeach
            </datalist>
            <h5>Artículos de la organización</h5>
            <table class="table table-sm table-bordered">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr><th>SKU</th><th>Nombre</th><th>Columna</th><th>Kg unidad</th><th>Cálculo</th><th>Activo</th></tr>
                </thead>
                <tbody>
                @foreach ($catalogo as $art)
                    <tr>
                        <td>{{ $art->sku ?: '—' }}</td>
                        <td><input class="form-control form-control-sm" name="art[{{ $art->id }}][nombre]" value="{{ $art->nombre }}"></td>
                        <td>
                            <input class="form-control form-control-sm" name="art[{{ $art->id }}][columna_codigo]" value="{{ $art->columna_codigo }}" list="pp-columnas">
                        </td>
                        <td><input class="form-control form-control-sm" name="art[{{ $art->id }}][kg_unidad]" value="{{ $art->kg_unidad }}"></td>
                        <td><input type="checkbox" name="art[{{ $art->id }}][abre_calculo]" value="1" @if ($art->abre_calculo) checked @endif></td>
                        <td><input type="checkbox" name="art[{{ $art->id }}][activo]" value="1" @if ($art->activo) checked @endif></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            <button class="btn btn-primary btn-sm" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
