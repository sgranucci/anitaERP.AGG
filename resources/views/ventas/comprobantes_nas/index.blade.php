@extends("theme.$theme.layout")
@section('titulo')
    Comprobantes en NAS
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/ventas/comprobantes_nas/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/comprobantes_nas/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Comprobantes físicos en NAS</h3>
                <div class="card-tools">
                    <a href="{{ route('comprobantes_nas') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('comprobantes_nas') }}" id="form-comprobantes-nas" class="mb-0">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Busca PDFs archivados en el NAS por CUIT y rango de fechas.
                        Incluye el naming nuevo (CUIT primero) y el histórico Anita (fecha primero).
                    </p>

                    @php
                        $colLabel = 'col-lg-2 control-label text-right pr-2';
                        $colInput = 'col-lg-4';
                    @endphp

                    <div class="form-group row">
                        <label for="cuit" class="{{ $colLabel }} requerido">CUIT</label>
                        <div class="{{ $colInput }}">
                            <input type="text" name="cuit" id="cuit" class="form-control"
                                value="{{ $filtros['cuit'] ?? '' }}"
                                placeholder="30-12345678-9" required autocomplete="off">
                        </div>
                        <label for="tipo" class="{{ $colLabel }}">Tipo</label>
                        <div class="{{ $colInput }}">
                            <select name="tipo" id="tipo" class="form-control">
                                @foreach ($opcionesTipo as $clave => $etiqueta)
                                    <option value="{{ $clave }}" @selected(($filtros['tipo'] ?? 'Facturas') === $clave)>
                                        {{ $etiqueta }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="fecha_desde" class="{{ $colLabel }} requerido">Desde</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                value="{{ $filtros['fecha_desde'] ?? date('Y-m-01') }}" required>
                        </div>
                        <label for="fecha_hasta" class="{{ $colLabel }} requerido">Hasta</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                value="{{ $filtros['fecha_hasta'] ?? date('Y-m-d') }}" required>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="{{ $colLabel }} d-none d-lg-block"></div>
                        <div class="col-lg-10">
                            <input type="hidden" name="consultar" value="1">
                            <button type="submit" class="btn btn-primary btn-sm" id="btn-consultar-nas">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            @include('includes.proceso_overlay_aviso', [
                'overlayId' => 'comprobantes-nas-overlay',
                'tituloId' => 'comprobantes-nas-titulo',
                'subtituloId' => 'comprobantes-nas-subtitulo',
                'titulo' => 'Buscando en el NAS…',
                'subtitulo' => 'Puede demorar según el rango. No cierre la página.',
            ])

            @if ($consultado ?? false)
                <div class="card-body p-0 border-top">
                    @foreach ($avisos ?? [] as $aviso)
                        <div class="alert alert-warning py-2 px-3 mb-0 small rounded-0">
                            <i class="fa fa-exclamation-triangle"></i> {{ $aviso }}
                        </div>
                    @endforeach
                    <div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="small mb-1 mb-md-0">
                            <span class="text-muted">Comprobantes:</span>
                            <strong>{{ $filas ? $filas->total() : 0 }}</strong>
                            · CUIT <strong>{{ $filtros['cuit'] ?? '' }}</strong>
                            · {{ \Carbon\Carbon::parse($filtros['fecha_desde'])->format('d/m/Y') }}
                            al {{ \Carbon\Carbon::parse($filtros['fecha_hasta'])->format('d/m/Y') }}
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover mb-0" id="tabla-paginada">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Fecha</th>
                                    <th>CUIT</th>
                                    <th>Comprobante</th>
                                    <th>Cliente</th>
                                    <th>Tipo</th>
                                    <th>Archivo</th>
                                    <th class="text-center" style="width:70px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse (($filas ?? collect()) as $fila)
                                    <tr>
                                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($fila->fecha)->format('d/m/Y') }}</td>
                                        <td class="text-nowrap">{{ $fila->cuit }}</td>
                                        <td>{{ $fila->codigo }}</td>
                                        <td>{{ $fila->nombre }}</td>
                                        <td>{{ $fila->formulario_etiqueta }}</td>
                                        <td class="small">{{ $fila->archivo }}</td>
                                        <td class="text-center text-nowrap">
                                            @if ($fila->existe)
                                                <a class="btn-accion-tabla tooltipsC" title="Ver PDF"
                                                    href="{{ route('comprobantes_nas_pdf', ['token' => $fila->token]) }}"
                                                    target="_blank" rel="noopener noreferrer">
                                                    <i class="fa fa-file-pdf-o text-danger"></i>
                                                </a>
                                            @else
                                                <span class="text-muted" title="Archivo no encontrado">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            No hay PDFs en el NAS para ese CUIT y rango.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($filas && method_exists($filas, 'links'))
                        <div class="px-3 py-2">
                            {{ $filas->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
