@extends("theme.$theme.layout")
@section('titulo')
    Movimientos de stock por agrupación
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
                <h3 class="card-title mb-0">Movimientos de stock por agrupación</h3>
                <div class="card-tools ml-auto">
                    @if (! empty($puede_configurar))
                        <a href="{{ route('configuracion_stkmov_agrupacion') }}" class="btn btn-outline-light btn-sm">
                            <i class="fa fa-cog"></i> Comprobantes
                        </a>
                    @endif
                    <a href="{{ route('reporte_stkmov_agrupacion') }}" class="btn btn-outline-light btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('reporte_stkmov_agrupacion') }}" id="form-stkmov-agrupacion" class="mb-0">
                <input type="hidden" name="consultar" value="1">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Totales por agrupación de venta (00G0 a 00G9), en kilos. Toma la facturación Bierzo del ERP y completa con Anita
                        los comprobantes que acá todavía no están. La factura y la nota de débito suman.
                        La nota de crédito resta. No entran Villafranca, el PV de prueba ni los SKU genéricos.
                    </p>
                    @if (! empty($error))
                        <div class="alert alert-warning">{{ $error }}</div>
                    @endif
                    @if (! empty($aviso))
                        <div class="alert alert-warning">{{ $aviso }}</div>
                    @endif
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
                        <label class="col-lg-2 control-label text-right pr-2">Comprobantes</label>
                        <div class="col-lg-10">
                            <input type="hidden" name="comprobantes_envio" value="1">
                            <div class="d-flex flex-wrap align-items-center" style="gap:.35rem 1.1rem;">
                                @foreach ($catalogo as $opcion)
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox"
                                               class="custom-control-input js-comprobante-agrupacion"
                                               id="comp-{{ $opcion['codigo'] }}"
                                               name="comprobantes[]"
                                               value="{{ $opcion['codigo'] }}"
                                               @checked(in_array($opcion['codigo'], $filtros['comprobantes'] ?? [], true))>
                                        <label class="custom-control-label" for="comp-{{ $opcion['codigo'] }}"
                                               title="{{ (int) $opcion['signo'] < 0 ? 'Resta kilos' : 'Suma kilos' }}">
                                            {{ $opcion['codigo'] }}
                                            @if ($opcion['nombre'] !== '')
                                                <span class="text-muted">{{ $opcion['nombre'] }}</span>
                                            @endif
                                        </label>
                                    </div>
                                @endforeach
                            </div>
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
                            <span class="badge badge-info mr-1">Artículos: {{ (int) ($totales['articulos'] ?? 0) }}</span>
                            <span class="badge badge-dark mr-1">Saldo kg: {{ number_format((float) ($totales['saldo'] ?? 0), 1, ',', '.') }}</span>
                            <span class="badge badge-secondary mr-1">Comprobantes ERP: {{ (int) ($totales['comprobantes_erp'] ?? 0) }}</span>
                            <span class="badge badge-secondary mr-1">Renglones Anita: {{ (int) ($totales['lineas_anita'] ?? 0) }}</span>
                            <span class="badge badge-light">Ya estaban en el ERP: {{ (int) ($totales['lineas_anita_omitidas'] ?? 0) }}</span>
                        </div>
                    @endif

                    @include('includes.exportar-tabla-queryparams', [
                        'ruta' => 'listar_reporte_stkmov_agrupacion',
                        'queryparams' => $filtrosQuery ?? [],
                        'variant' => 'compact',
                    ])

                    <div class="tabla-ancha-grilla mt-2" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            @include('stock.stkmov_agrupacion_reporte.partials.tabla_datos', [
                                'filas' => $filas,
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
    'overlayId' => 'stkmov-agr-overlay',
    'tituloId' => 'stkmov-agr-titulo',
    'subtituloId' => 'stkmov-agr-subtitulo',
    'titulo' => 'Consultando movimientos…',
    'subtitulo' => 'Lee el ERP y, si hace falta, Anita. Puede demorar. No cierre la página.',
])
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/stkmov_agrupacion_reporte/reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/stkmov_agrupacion_reporte/reporte.js')) ?: time() }}"></script>
@endsection
