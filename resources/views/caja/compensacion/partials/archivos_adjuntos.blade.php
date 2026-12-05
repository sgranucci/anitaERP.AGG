@php
    $ocultarInputsConservar = $ocultarInputsConservar ?? true;
    $archivos = $data->archivos ?? collect();
@endphp
@if ($archivos->isEmpty())
    <div class="text-center text-muted py-3 bg-light rounded mb-0">No hay archivos adjuntos.</div>
@else
    <div class="row">
        @foreach ($archivos as $arch)
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card card-outline card-secondary h-100">
                    <div class="card-body py-2">
                        <div class="text-truncate mb-2" title="{{ $arch->nombrearchivo }}">{{ $arch->nombrearchivo }}</div>
                        <a class="btn btn-sm btn-outline-primary"
                           href="{{ route('descargar_compensacion_archivo', [$data->id, $arch->id]) }}">
                            Descargar
                        </a>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="{{ route('descargar_compensacion_archivo', [$data->id, $arch->id]) }}"
                           target="_blank" rel="noopener noreferrer">
                            Abrir
                        </a>
                        @if (! $ocultarInputsConservar)
                            <input type="hidden" name="nombresanteriores[]" value="{{ $arch->nombrearchivo }}">
                            <button type="button" class="btn btn-sm btn-outline-danger js-quitar-archivo-existente" title="Quitar">
                                Quitar
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
