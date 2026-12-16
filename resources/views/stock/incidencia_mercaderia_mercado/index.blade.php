@extends("theme.$theme.layout")
@section('titulo')
    Incidencia de mercadería en el mercado
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
    .incidencia-merc-tabla { font-size: 12px; }
    .incidencia-merc-tabla th, .incidencia-merc-tabla td { white-space: nowrap; padding: 3px 5px; }
</style>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Incidencia de mercadería en el mercado</h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('reporte_incidencia_mercaderia_mercado') }}" class="btn btn-outline-light btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('reporte_incidencia_mercaderia_mercado') }}" id="form-incidencia-mercaderia" class="mb-0">
                <input type="hidden" name="consultar" value="1">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Clientes activos del período que compraron cada artículo (facturas).
                        Toma la facturación del ERP y completa con Anita los comprobantes que acá todavía no están.
                    </p>
                    @if (! empty($error))
                        <div class="alert alert-warning">{{ $error }}</div>
                    @endif
                    @if (! empty($aviso))
                        <div class="alert alert-warning">{{ $aviso }}</div>
                    @endif
                    <div class="form-group row">
                        <label for="tipo_listado" class="col-lg-2 control-label text-right pr-2">Tipo listado</label>
                        <div class="col-lg-4">
                            <select name="tipo_listado" id="tipo_listado" class="form-control">
                                @foreach ($tiposListado as $valor => $etiqueta)
                                    <option value="{{ $valor }}" @selected((int) ($filtros['tipo_listado'] ?? 1) === (int) $valor)>
                                        {{ $etiqueta }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="fecha_desde" class="col-lg-2 control-label text-right pr-2">Desde fecha</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                   value="{{ $filtros['fecha_desde'] ?? '' }}" required>
                        </div>
                        <label for="fecha_hasta" class="col-lg-2 control-label text-right pr-2">Hasta fecha</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                   value="{{ $filtros['fecha_hasta'] ?? '' }}" required>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="articulo_desde" class="col-lg-2 control-label text-right pr-2">Desde artículo</label>
                        <div class="col-lg-3">
                            <input type="text" name="articulo_desde" id="articulo_desde" class="form-control"
                                   value="{{ $filtros['articulo_desde'] ?? '' }}" placeholder="Vacío = todos">
                        </div>
                        <label for="articulo_hasta" class="col-lg-2 control-label text-right pr-2">Hasta artículo</label>
                        <div class="col-lg-3">
                            <input type="text" name="articulo_hasta" id="articulo_hasta" class="form-control"
                                   value="{{ $filtros['articulo_hasta'] ?? '' }}" placeholder="Vacío = todos">
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="vendedor_desde" class="col-lg-2 control-label text-right pr-2">Desde vendedor</label>
                        <div class="col-lg-3">
                            <input type="text" name="vendedor_desde" id="vendedor_desde" class="form-control"
                                   value="{{ $filtros['vendedor_desde'] ?? '' }}" inputmode="numeric">
                        </div>
                        <label for="vendedor_hasta" class="col-lg-2 control-label text-right pr-2">Hasta vendedor</label>
                        <div class="col-lg-3">
                            <input type="text" name="vendedor_hasta" id="vendedor_hasta" class="form-control"
                                   value="{{ $filtros['vendedor_hasta'] ?? '' }}" inputmode="numeric">
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="reparto_desde" class="col-lg-2 control-label text-right pr-2">Desde reparto</label>
                        <div class="col-lg-3">
                            <input type="text" name="reparto_desde" id="reparto_desde" class="form-control"
                                   value="{{ $filtros['reparto_desde'] ?? '' }}" inputmode="numeric">
                        </div>
                        <label for="reparto_hasta" class="col-lg-2 control-label text-right pr-2">Hasta reparto</label>
                        <div class="col-lg-3">
                            <input type="text" name="reparto_hasta" id="reparto_hasta" class="form-control"
                                   value="{{ $filtros['reparto_hasta'] ?? '' }}" inputmode="numeric">
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="provincia_desde" class="col-lg-2 control-label text-right pr-2">Desde provincia</label>
                        <div class="col-lg-3">
                            <input type="text" name="provincia_desde" id="provincia_desde" class="form-control"
                                   value="{{ $filtros['provincia_desde'] ?? '' }}" inputmode="numeric">
                        </div>
                        <label for="provincia_hasta" class="col-lg-2 control-label text-right pr-2">Hasta provincia</label>
                        <div class="col-lg-3">
                            <input type="text" name="provincia_hasta" id="provincia_hasta" class="form-control"
                                   value="{{ $filtros['provincia_hasta'] ?? '' }}" inputmode="numeric">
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
                            <span class="badge badge-info mr-1">Clientes activos: {{ (int) ($totales['clientes_activos'] ?? 0) }}</span>
                            <span class="badge badge-dark mr-1">Artículos: {{ (int) ($totales['articulos'] ?? 0) }}</span>
                            <span class="badge badge-secondary mr-1">Comprobantes ERP: {{ (int) ($totales['comprobantes_erp'] ?? 0) }}</span>
                            <span class="badge badge-secondary mr-1">Renglones Anita: {{ (int) ($totales['lineas_anita'] ?? 0) }}</span>
                            <span class="badge badge-light">Ya estaban en el ERP: {{ (int) ($totales['lineas_anita_omitidas'] ?? 0) }}</span>
                        </div>
                    @endif

                    @include('includes.exportar-tabla-queryparams', [
                        'ruta' => 'listar_reporte_incidencia_mercaderia_mercado',
                        'queryparams' => $filtrosQuery ?? [],
                        'variant' => 'compact',
                    ])

                    <div class="tabla-ancha-grilla mt-2" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            @include('stock.incidencia_mercaderia_mercado.partials.tabla_datos', [
                                'filas' => $filas,
                                'columnas' => $columnas ?? [],
                                'totales' => $totales,
                                'puede_ver_articulo' => $puede_ver_articulo ?? false,
                            ])
                        </div>
                    </div>

                    @if ($filas)
                        <div class="mt-2 d-flex flex-wrap align-items-center justify-content-between">
                            <div class="text-muted small">
                                @if ($filas->total() > 0)
                                    {{ $filas->firstItem() }}–{{ $filas->lastItem() }} de {{ $filas->total() }}
                                @endif
                            </div>
                            {{ $filas->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'incidencia-merc-overlay',
    'tituloId' => 'incidencia-merc-titulo',
    'subtituloId' => 'incidencia-merc-subtitulo',
    'titulo' => 'Consultando…',
    'subtitulo' => 'Puede demorar según el período. No cierre la página.',
])
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/incidencia_mercaderia_mercado/reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/incidencia_mercaderia_mercado/reporte.js')) ?: time() }}"></script>
@endsection
