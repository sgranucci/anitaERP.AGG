@extends("theme.$theme.layout")
@section('titulo')
    Editar ajuste TITO #{{ $ajuste->id }}
@endsection

@section('contenido')
@php
    use App\Services\Contable\AjusteCostoTitoService;
@endphp
<div class="row">
    <div class="col-lg-8">
        @include('includes.mensaje')
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar observación — ajuste #{{ $ajuste->id }}</h3>
            </div>
            <form method="POST" action="{{ route('actualizar_ajuste_costo_tito', $ajuste->id) }}" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    <p class="small text-muted">
                        Los importes, COM y TRA no se editan acá. Para corregir montos:
                        <strong>anule</strong> el ajuste y cree uno nuevo.
                        Estado: <strong>{{ $ajuste->estado }}</strong> —
                        {{ optional($ajuste->fecha)->format('d/m/Y') }} —
                        {{ $ajuste->articulo->sku ?? '' }} —
                        $ {{ number_format((float) $ajuste->importe, 2, ',', '.') }}
                    </p>
                    <div class="form-group">
                        <label for="observacion" class="control-label">Observación</label>
                        <input type="text" name="observacion" id="observacion" class="form-control"
                               maxlength="255" value="{{ old('observacion', $ajuste->observacion) }}">
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fa fa-save"></i> Actualizar
                    </button>
                    <a href="{{ route('ver_ajuste_costo_tito', $ajuste->id) }}" class="btn btn-outline-info btn-sm">
                        Ver
                    </a>
                    <a href="{{ route('ajuste_costo_tito') }}" class="btn btn-outline-secondary btn-sm">
                        Listado
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
