@extends("theme.$theme.layout")

@section('titulo')
    Estadística de ventas por línea y artículos
@endsection

@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/linea/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/linea/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/mventa/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/mventa/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/estadistica_ventas_linea_articulos/reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/estadistica_ventas_linea_articulos/reporte.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('includes.form-error')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Estadística de ventas por línea y artículos</h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('estadistica_ventas_linea_articulos') }}" class="btn btn-outline-light btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('estadistica_ventas_linea_articulos') }}" id="form-estadistica-ventas-linea" class="mb-0">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Totales de ventas (facturas menos notas de crédito) agrupados por línea y artículo.
                        Separá fábrica, locales físicos y tiendas online/marketplaces. El importe es
                        <strong>neto gravado</strong> (sin IVA; exentos en 0).
                        Desde el 01/10/2026 los datos salen de anitaERP. Antes de esa fecha se leen las facturas
                        y los pares en Anita, clasificando el canal por punto de venta.
                    </p>

                    <div class="form-group row">
                        <label for="fecha_desde" class="col-lg-2 control-label text-right pr-2 requerido">Desde</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                value="{{ $filtros['fecha_desde'] ?? '' }}" required>
                        </div>
                        <label for="fecha_hasta" class="col-lg-2 control-label text-right pr-2 requerido">Hasta</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                value="{{ $filtros['fecha_hasta'] ?? '' }}" required>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right pr-2">Origen</label>
                        <div class="col-lg-8">
                            @php
                                $origenesMarcados = $filtros['origenes'] ?? ['fabrica', 'locales', 'tiendas'];
                            @endphp
                            @foreach ($origenes as $op)
                                @if ($op['valor'] !== 'todos')
                                    <div class="custom-control custom-checkbox custom-control-inline">
                                        <input type="checkbox" class="custom-control-input js-origen-estadistica"
                                            id="origen_{{ $op['valor'] }}" name="origenes[]" value="{{ $op['valor'] }}"
                                            @checked(in_array($op['valor'], $origenesMarcados, true))>
                                        <label class="custom-control-label" for="origen_{{ $op['valor'] }}">{{ $op['etiqueta'] }}</label>
                                    </div>
                                @endif
                            @endforeach
                            <small class="form-text text-muted">Marcá uno o varios. Con más de un origen, cada artículo muestra fábrica, locales y tiendas en columnas.</small>
                        </div>
                    </div>

                    @include('stock.partials.campo_consulta_mventa', [
                        'prefix' => 'est_mventa',
                        'label' => 'Marca',
                        'inputName' => 'mventa_id',
                        'inputId' => 'mventa_id',
                        'mventaId' => (int) ($filtros['mventa_id'] ?? 0) ?: '',
                        'codigo' => $filtros['mventa_codigo'] ?? '',
                        'nombre' => $filtros['mventa_nombre'] ?? '',
                        'required' => false,
                        'col_label' => 'col-lg-2 control-label text-right pr-2',
                        'col_input' => 'col-lg-6',
                        'ayuda' => 'Vacío = todas las marcas.',
                    ])

                    @include('stock.partials.campo_consulta_linea', [
                        'prefix' => 'est_linea_desde',
                        'label' => 'Línea desde',
                        'inputName' => 'linea_desde_id',
                        'inputId' => 'linea_desde_id',
                        'lineaId' => (int) ($filtros['linea_desde_id'] ?? 0) ?: '',
                        'codigo' => $filtros['linea_desde_codigo'] ?? '',
                        'nombre' => $filtros['linea_desde_nombre'] ?? '',
                        'required' => false,
                        'col_label' => 'col-lg-2 control-label text-right pr-2',
                        'col_input' => 'col-lg-6',
                        'siguiente' => 'linea_hasta_id_codigo',
                    ])

                    @include('stock.partials.campo_consulta_linea', [
                        'prefix' => 'est_linea_hasta',
                        'label' => 'Línea hasta',
                        'inputName' => 'linea_hasta_id',
                        'inputId' => 'linea_hasta_id',
                        'lineaId' => (int) ($filtros['linea_hasta_id'] ?? 0) ?: '',
                        'codigo' => $filtros['linea_hasta_codigo'] ?? '',
                        'nombre' => $filtros['linea_hasta_nombre'] ?? '',
                        'required' => false,
                        'col_label' => 'col-lg-2 control-label text-right pr-2',
                        'col_input' => 'col-lg-6',
                        'ayuda' => 'Vacío en ambas = todas las líneas.',
                    ])

                    <div class="form-group row mb-0">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <input type="hidden" name="consultar" value="1">
                            <button type="submit" class="btn btn-primary btn-sm" id="btn-consultar-estadistica-ventas">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            @if ($consultado ?? false)
                <div class="card-body p-0 border-top">
                    <div class="px-3 py-2 border-bottom bg-light">
                        <p class="mb-0 small">
                            @if (($resultado['nombreempresa'] ?? '') !== '')
                                <strong>Empresa:</strong> {{ $resultado['nombreempresa'] }}
                                ·
                            @endif
                            <strong>Período:</strong> {{ $periodo_texto ?? '' }}
                            · <strong>Origen:</strong> {{ $resultado['origen_texto'] ?? '' }}
                            @if (! empty($resultado['fuente_texto']))
                                · {{ $resultado['fuente_texto'] }}
                            @endif
                            @if (! empty($resultado))
                                · <strong>Artículos:</strong> {{ (int) ($resultado['totales']['cantidad_detalle'] ?? 0) }}
                            @endif
                        </p>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="mb-1 mb-md-0">
                            @include('includes.exportar-tabla-queryparams', [
                                'ruta' => 'listar_estadistica_ventas_linea_articulos',
                                'queryparams' => $filtrosQuery ?? [],
                            ])
                        </div>
                        @if (! empty($resultado['totales']))
                            <div class="small mb-1 mb-md-0 text-md-right">
                                <span class="text-muted">Totales filtro:</span>
                                Cant. <strong>{{ number_format((float) ($resultado['totales']['cantidad'] ?? 0), 0, ',', '.') }}</strong>
                                · Neto gravado <strong>$ {{ number_format((float) ($resultado['totales']['neto_gravado'] ?? 0), 2, ',', '.') }}</strong>
                            </div>
                        @endif
                    </div>

                    @if (($resultado['modo'] ?? '') === 'comparado' && ! empty($resultado['totales_por_origen']))
                        <div class="px-3 py-2 border-bottom">
                            <div class="d-flex flex-wrap" style="gap: .75rem;">
                                @foreach ($resultado['origenes_columnas'] as $origenResumen)
                                    @php $totOri = $resultado['totales_por_origen'][$origenResumen] ?? []; @endphp
                                    <div class="small border rounded px-2 py-1 bg-white">
                                        <strong>{{ \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origenResumen) }}</strong>
                                        · Cant. {{ number_format((float) ($totOri['cantidad'] ?? 0), 0, ',', '.') }}
                                        · $ {{ number_format((float) ($totOri['neto_gravado'] ?? 0), 2, ',', '.') }}
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="tabla-ancha-grilla px-2 pb-2" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            <table class="table table-sm table-bordered table-striped mb-0 tabla-ancha" id="tabla-paginada">
                                @include('ventas.estadistica_ventas_linea_articulos.partials.tabla_datos', [
                                    'filas' => $filas_vista ?? [],
                                    'puede_ver_articulo' => $puede_ver_articulo ?? false,
                                    'puede_ver_linea' => $puede_ver_linea ?? false,
                                    'modo' => $resultado['modo'] ?? 'simple',
                                    'origenes_columnas' => $resultado['origenes_columnas'] ?? [],
                                ])
                            </table>
                        </div>
                    </div>

                    @if ($filas_pag ?? null)
                        <div class="px-3 py-2 border-top d-flex flex-wrap align-items-center justify-content-between">
                            <div class="small text-muted mb-1 mb-md-0">
                                @if ($filas_pag->total() > 0)
                                    Mostrando {{ $filas_pag->firstItem() }}–{{ $filas_pag->lastItem() }}
                                    de {{ $filas_pag->total() }} filas
                                @endif
                            </div>
                            <div>
                                {{ $filas_pag->links() }}
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'estadistica-ventas-linea-overlay',
    'tituloId' => 'estadistica-ventas-linea-titulo',
    'subtituloId' => 'estadistica-ventas-linea-subtitulo',
    'titulo' => 'Consultando…',
    'subtitulo' => 'Puede demorar según el período, sobre todo si incluye fechas anteriores al 01/10/2026. No cierre la página.',
])
@include('includes.stock.modalconsultalinea')
@include('includes.stock.modalconsultamventa')
@endsection
