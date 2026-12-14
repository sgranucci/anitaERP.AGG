@extends("theme.$theme.layout")
@section('titulo')
    Comprobantes del reporte por agrupación
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-8">
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title mb-0">Comprobantes que entran al reporte</h3>
                <a href="{{ route('reporte_stkmov_agrupacion') }}" class="btn btn-outline-light btn-sm">
                    <i class="fa fa-reply-all"></i> Volver al reporte
                </a>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    En el reporte se elige qué comprobantes entran. Acá se define si un código suma o resta
                    cuando el criterio tiene que ser distinto al del tipo de transacción: salida suma, entrada resta.
                    Factura suma. Nota de crédito resta. Para un código que no está en el maestro, cárguelo acá.
                </p>
                <table class="table table-sm table-bordered">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>Código</th>
                            <th>Efecto en el saldo</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr>
                                <td>{{ $fila->codigo }}</td>
                                <td>{{ $fila->signo === 'R' ? 'Resta (entrada)' : 'Suma (salida)' }}</td>
                                <td>
                                    @if (! empty($puede_actualizar))
                                        <form method="POST" action="{{ route('borrar_stkmov_agrupacion_comprobante', $fila->id) }}" class="d-inline"
                                              onsubmit="return confirm('¿Quitar {{ $fila->codigo }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-accion-tabla" title="Quitar">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3">No hay comprobantes. El reporte no va a devolver filas hasta que cargue al menos uno.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if (! empty($puede_actualizar))
            <div class="card card-outline card-info">
                <div class="card-header">
                    <h3 class="card-title mb-0">Agregar comprobante</h3>
                </div>
                <form method="POST" action="{{ route('guardar_stkmov_agrupacion_comprobante') }}" data-enter-campos="1">
                    @csrf
                    <div class="card-body">
                        @include('includes.form-error')
                        <div class="form-group row">
                            <label for="codigo" class="col-lg-4 control-label text-right pr-2">Código</label>
                            <div class="col-lg-4">
                                <input type="text" name="codigo" id="codigo" class="form-control text-uppercase" maxlength="3"
                                       value="{{ old('codigo') }}" placeholder="FCE" required autocomplete="off">
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="signo" class="col-lg-4 control-label text-right pr-2">Efecto en el saldo</label>
                            <div class="col-lg-6">
                                <select name="signo" id="signo" class="form-control">
                                    <option value="S" @selected(old('signo', 'S') === 'S')>Suma (salida, como FAC)</option>
                                    <option value="R" @selected(old('signo') === 'R')>Resta (entrada, como NCD)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn-primary btn-sm">Agregar</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
