@extends("theme.$theme.layout")
@section('titulo')
    Diferencias de costo de compra
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/stock/diferencias_costo/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/diferencias_costo/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'dcc-overlay',
    'tituloId' => 'dcc-overlay-titulo',
    'subtituloId' => 'dcc-overlay-subtitulo',
    'titulo' => 'Consultando diferencias…',
    'subtitulo' => 'Puede demorar según el período. No cierre la página.',
])
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title"><i class="fa fa-balance-scale"></i> Diferencias de costo de compra</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    <a href="{{ route('reporte_diferencias_costo') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('reporte_diferencias_costo') }}" class="mb-0" id="form-diferencias-costo">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Mismo control que el auditor diario de costos: precios de recepción vs OC e historia,
                        unidades sin conversión, cambios de maestro, costo destino de transferencias
                        y recetas con costo mayor o igual al precio de venta.
                        Disponible a demanda: elegí el período y consultá.
                    </p>

                    @php
                        $colLabel = 'col-lg-2 control-label text-right pr-2';
                        $colInput = 'col-lg-4';
                    @endphp

                    <div class="form-group row">
                        <label for="fecha_desde" class="{{ $colLabel }} requerido">Desde fecha</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_desde" id="fecha_desde"
                                class="form-control" style="max-width: 11.5rem;"
                                value="{{ $filtros['fecha_desde'] ?? '' }}" required>
                        </div>
                        <label for="fecha_hasta" class="{{ $colLabel }} requerido">Hasta fecha</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_hasta" id="fecha_hasta"
                                class="form-control" style="max-width: 11.5rem;"
                                value="{{ $filtros['fecha_hasta'] ?? '' }}" required>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="tipo" class="{{ $colLabel }}">Tipo de diferencia</label>
                        <div class="{{ $colInput }}">
                            <select name="tipo" id="tipo" class="form-control">
                                <option value="">Todas</option>
                                @foreach ($tipos as $valor => $etiqueta)
                                    <option value="{{ $valor }}" @selected(($filtros['tipo'] ?? '') === $valor)>
                                        {{ $etiqueta }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <label for="buscar" class="{{ $colLabel }}">Buscar</label>
                        <div class="{{ $colInput }}">
                            <input type="text" name="buscar" id="buscar" class="form-control"
                                placeholder="SKU, proveedor, documento o texto"
                                value="{{ $filtros['buscar'] ?? '' }}">
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="{{ $colLabel }}">Alcance</label>
                        <div class="col-lg-10 pt-1">
                            <div class="custom-control custom-checkbox custom-control-inline">
                                <input type="hidden" name="incluir_recetas" value="0">
                                <input type="checkbox" class="custom-control-input" name="incluir_recetas" id="incluir_recetas" value="1"
                                    @checked(! empty($filtros['incluir_recetas']))>
                                <label class="custom-control-label" for="incluir_recetas">
                                    Incluir recetas con costo ≥ precio
                                </label>
                            </div>
                            <div class="custom-control custom-checkbox custom-control-inline">
                                <input type="hidden" name="solo_diferencias" value="0">
                                <input type="checkbox" class="custom-control-input" name="solo_diferencias" id="solo_diferencias" value="1"
                                    @checked(! empty($filtros['solo_diferencias']))>
                                <label class="custom-control-label" for="solo_diferencias">
                                    Solo diferencias (ocultar errores técnicos)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <input type="hidden" name="consultar" value="1">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            @if ($consultado ?? false)
                <div class="card-body p-0 border-top">
                    <div class="px-3 py-2 border-bottom bg-light">
                        <p class="mb-0 small">{{ $subtitulo ?? '' }}</p>
                        @php $tot = $resultado['totales'] ?? []; @endphp
                        <p class="mb-0 small text-muted">
                            Recepciones auditadas: {{ (int) ($tot['lineas_recepcion'] ?? 0) }}
                            · Transferencias: {{ (int) ($tot['lineas_transferencia'] ?? 0) }}
                            · Recetas: {{ (int) ($tot['recetas_auditadas'] ?? 0) }}
                            · Umbral ×{{ number_format((float) ($tot['umbral_ratio'] ?? 0), 2, ',', '.') }}
                        </p>
                        <p class="mb-0 small">
                            <span class="@if(($tot['desfasajes'] ?? 0) > 0) text-danger font-weight-bold @else text-success @endif">
                                Desfasajes: {{ (int) ($tot['desfasajes'] ?? 0) }}
                            </span>
                            ·
                            <span class="@if(($tot['recetas_alerta'] ?? 0) > 0) text-danger font-weight-bold @else text-success @endif">
                                Recetas alerta: {{ (int) ($tot['recetas_alerta'] ?? 0) }}
                            </span>
                            · Filas mostradas: {{ (int) ($tot['filas_mostradas'] ?? 0) }}
                            @if (($tot['errores'] ?? 0) > 0)
                                · <span class="text-warning">Errores: {{ (int) $tot['errores'] }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="mb-1 mb-md-0">
                            @include('includes.exportar-tabla-queryparams', [
                                'ruta' => 'listar_reporte_diferencias_costo',
                                'queryparams' => $filtrosQuery ?? [],
                            ])
                        </div>
                    </div>

                    <div class="table-responsive px-3 pb-2">
                        @include('stock.diferencias_costo.partials.tabla_datos', [
                            'filas' => $filas,
                            'totales' => $resultado['totales'] ?? [],
                            'puede_ver_recepcion' => $puede_ver_recepcion ?? false,
                        ])
                    </div>

                    @if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                        <div class="px-3 py-2">
                            Mostrando {{ $filas->firstItem() }}&ndash;{{ $filas->lastItem() }} de {{ $filas->total() }}
                            {{ $filas->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
