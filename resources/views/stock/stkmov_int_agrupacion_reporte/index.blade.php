@extends("theme.$theme.layout")
@section('titulo')
    Kilos vendidos totales
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
    .stkmov-agr-tabla { font-size: 12px; }
    .stkmov-agr-tabla th, .stkmov-agr-tabla td { white-space: nowrap; padding: 3px 5px; }
    .stkmov-agr-corte td { background: #EAF2F8; }
    .stkmov-agr-total td { background: #D4E6F1; font-weight: 600; }
</style>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Kilos vendidos totales</h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('reporte_stkmov_int_agrupacion') }}" class="btn btn-outline-light btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('reporte_stkmov_int_agrupacion') }}" id="form-stkmov-int-agrupacion" class="mb-0">
                <input type="hidden" name="consultar" value="1">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Mismo listado que Anita (l-stkmovint, x agrupación). Entran todas las facturas y notas de crédito.
                        La línea elige si se lee Bierzo, Villafranca o ambos.
                    </p>
                    @include('stock.stkmov_int_agrupacion_reporte.partials.chips_linea')
                    @if (! empty($error))
                        <div class="alert alert-warning">{{ $error }}</div>
                    @endif
                    @if (! empty($aviso))
                        <div class="alert alert-warning">{{ $aviso }}</div>
                    @endif
                    <input type="hidden" name="linea" id="linea" value="{{ $filtros['linea'] ?? 'todos' }}">
                    <div class="form-group row">
                        <label for="fecha_desde" class="col-lg-2 control-label text-right pr-2">Desde</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                   value="{{ $filtros['fecha_desde'] ?? '' }}" required>
                        </div>
                        <label for="fecha_hasta" class="col-lg-2 control-label text-right pr-2">Hasta</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                   value="{{ $filtros['fecha_hasta'] ?? '' }}" required>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="dto_cobro" class="col-lg-2 control-label text-right pr-2">Dto. x cobro %</label>
                        <div class="col-lg-2">
                            <input type="number" name="dto_cobro" id="dto_cobro" class="form-control"
                                   step="0.01" min="0" max="100"
                                   value="{{ number_format((float) ($filtros['dto_cobro'] ?? 5), 2, '.', '') }}">
                        </div>
                    </div>
                    <div class="form-group row mb-0">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            @if ($consultado)
                <div class="card-body pt-0">
                    @if ($totales)
                        <div class="mb-2">
                            <span class="badge badge-info mr-1">Línea: {{ \App\Support\Stock\StkmovIntAgrupacionReporteFiltros::etiquetaLinea($filtros['linea'] ?? null) }}</span>
                            <span class="badge badge-info mr-1">Artículos: {{ (int) ($totales['articulos'] ?? 0) }}</span>
                            <span class="badge badge-dark mr-1">Saldo kg: {{ number_format((float) ($totales['saldo'] ?? 0), 2, ',', '.') }}</span>
                            <span class="badge badge-secondary mr-1">Total: {{ number_format((float) ($totales['total'] ?? 0), 2, ',', '.') }}</span>
                        </div>
                    @endif

                    @include('includes.exportar-tabla-queryparams', [
                        'ruta' => 'listar_reporte_stkmov_int_agrupacion',
                        'queryparams' => $filtrosQuery ?? [],
                        'variant' => 'compact',
                    ])

                    <div class="tabla-ancha-grilla mt-2" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            @include('stock.stkmov_int_agrupacion_reporte.partials.tabla_datos', [
                                'filas' => $filas,
                                'totales' => $totales,
                                'puede_ver_articulo' => $puede_ver_articulo ?? false,
                            ])
                        </div>
                    </div>

                    @if ($filas instanceof \Illuminate\Pagination\LengthAwarePaginator)
                        <div class="mt-2">
                            Mostrando {{ $filas->firstItem() }}&ndash;{{ $filas->lastItem() }} de {{ $filas->total() }}
                            {{ $filas->appends($filtrosQuery ?? [])->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'stkmov-int-agr-overlay',
    'tituloId' => 'stkmov-int-agr-titulo',
    'subtituloId' => 'stkmov-int-agr-subtitulo',
    'titulo' => 'Consultando movimientos…',
    'subtitulo' => 'Lee Anita según la línea elegida. Puede demorar. No cierre la página.',
])
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/stkmov_int_agrupacion_reporte/reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/stkmov_int_agrupacion_reporte/reporte.js')) ?: time() }}"></script>
@endsection
