@extends("theme.$theme.layout")
@section('titulo')
    Libro de viajantes
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
    #tabla-libro-viajantes { font-size: 0.75rem; }
</style>
@endsection

@section('scripts')
<meta name="csrf-token" content="{{ csrf_token() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/vendedor/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/vendedor/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/libro_viajantes/reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/libro_viajantes/reporte.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'libro-viajantes-overlay',
    'tituloId' => 'libro-viajantes-titulo',
    'subtituloId' => 'libro-viajantes-subtitulo',
    'titulo' => 'Consultando libro de viajantes…',
    'subtitulo' => 'Puede demorar según el período y la lectura Anita. No cierre la página.',
])
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title mb-0">Libro de viajantes — Ley 14546 Art.10</h3>
                <div class="card-tools">
                    <a href="{{ route('libro_viajantes') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('libro_viajantes') }}" id="form-libro-viajantes" class="mb-0">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Informe legal de comisiones por viajante (Anita <code>l-viajante.c</code>).
                        Datos del ERP primero; Anita completa las claves faltantes.
                        Las cobranzas anticipadas (<strong>COA</strong>) no se incluyen.
                    </p>

                    @php
                        $colLabel = 'col-lg-2 control-label text-right pr-2';
                        $colInput = 'col-lg-4';
                        $empresasDisponibles = collect($empresa_query ?? []);
                        $fuente = \App\Support\Ventas\LibroViajantesListadoFiltros::normalizarFuente($filtros['fuente'] ?? null);
                        $puedeVerVendedor = $puede_ver_vendedor ?? false;
                        $vendDesdeId = (int) ($filtros['vendedor_desde_id'] ?? 0);
                        $vendHastaId = (int) ($filtros['vendedor_hasta_id'] ?? 0);
                    @endphp

                    <div class="form-group row">
                        <label for="empresa_id" class="{{ $colLabel }} requerido">Empresa</label>
                        <div class="{{ $colInput }}">
                            @if ($empresasDisponibles->count() > 1)
                                <select name="empresa_id" id="empresa_id" class="form-control" required>
                                    <option value="">Seleccione…</option>
                                    @foreach ($empresasDisponibles as $emp)
                                        <option value="{{ $emp->id }}" @selected((int) ($filtros['empresa_id'] ?? 0) === (int) $emp->id)>
                                            {{ $emp->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            @elseif ($empresasDisponibles->count() === 1)
                                <input type="hidden" name="empresa_id" id="empresa_id" value="{{ (int) $empresasDisponibles->first()->id }}">
                                <span class="form-control-plaintext">{{ $empresasDisponibles->first()->nombre }}</span>
                            @else
                                <p class="text-danger small mb-0">Sin empresas asignadas.</p>
                            @endif
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="fecha_desde" class="{{ $colLabel }} requerido">Desde fecha</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                value="{{ $filtros['fecha_desde'] ?? date('Y-m-01') }}" required>
                        </div>
                        <label for="fecha_hasta" class="{{ $colLabel }} requerido">Hasta fecha</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                value="{{ $filtros['fecha_hasta'] ?? date('Y-m-d') }}" required>
                        </div>
                    </div>

                    <div class="form-group row tm-vendedor-campo">
                        <label for="vendedor_desde_codigo" class="{{ $colLabel }}">Desde vendedor</label>
                        <div class="col-lg-8">
                            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
                                <input type="hidden" class="vendedor_id" name="vendedor_desde_id" value="{{ $vendDesdeId ?: '' }}">
                                <button type="button" title="Consulta vendedores (F1)" class="btn-accion-tabla consultavendedor tooltipsC flex-shrink-0">
                                    <i class="fa fa-search text-primary"></i>
                                </button>
                                @if ($puedeVerVendedor)
                                    <a href="{{ $vendDesdeId > 0 ? route('editar_vendedor', ['id' => $vendDesdeId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) : '#' }}"
                                        target="_blank" rel="noopener"
                                        class="btn-accion-tabla btn-link-editar-vendedor tooltipsC flex-shrink-0 {{ $vendDesdeId > 0 ? '' : 'd-none' }}"
                                        title="Consultar vendedor en ABM">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                @endif
                                <input type="text" class="form-control codigovendedor flex-shrink-0" id="vendedor_desde_codigo" name="vendedor_desde_codigo"
                                    value="{{ $filtros['vendedor_desde_codigo'] ?? '' }}"
                                    placeholder="Cód." title="Código; Enter valida; F1 consulta" autocomplete="off" style="width: 5.5rem;">
                                <input type="text" class="form-control nombrevendedor text-truncate" name="vendedor_desde_nombre"
                                    value="{{ $filtros['vendedor_desde_nombre'] ?? '' }}"
                                    placeholder="Descripción" readonly style="min-width: 0; flex: 1 1 auto;">
                            </div>
                            <p class="text-muted small mb-0 mt-1">Vacío = desde el primero.</p>
                        </div>
                    </div>

                    <div class="form-group row tm-vendedor-campo">
                        <label for="vendedor_hasta_codigo" class="{{ $colLabel }}">Hasta vendedor</label>
                        <div class="col-lg-8">
                            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
                                <input type="hidden" class="vendedor_id" name="vendedor_hasta_id" value="{{ $vendHastaId ?: '' }}">
                                <button type="button" title="Consulta vendedores (F1)" class="btn-accion-tabla consultavendedor tooltipsC flex-shrink-0">
                                    <i class="fa fa-search text-primary"></i>
                                </button>
                                @if ($puedeVerVendedor)
                                    <a href="{{ $vendHastaId > 0 ? route('editar_vendedor', ['id' => $vendHastaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) : '#' }}"
                                        target="_blank" rel="noopener"
                                        class="btn-accion-tabla btn-link-editar-vendedor tooltipsC flex-shrink-0 {{ $vendHastaId > 0 ? '' : 'd-none' }}"
                                        title="Consultar vendedor en ABM">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                @endif
                                <input type="text" class="form-control codigovendedor flex-shrink-0" id="vendedor_hasta_codigo" name="vendedor_hasta_codigo"
                                    value="{{ $filtros['vendedor_hasta_codigo'] ?? '' }}"
                                    placeholder="Cód." title="Código; Enter valida; F1 consulta" autocomplete="off" style="width: 5.5rem;">
                                <input type="text" class="form-control nombrevendedor text-truncate" name="vendedor_hasta_nombre"
                                    value="{{ $filtros['vendedor_hasta_nombre'] ?? '' }}"
                                    placeholder="Descripción" readonly style="min-width: 0; flex: 1 1 auto;">
                            </div>
                            <p class="text-muted small mb-0 mt-1">Vacío = hasta el último.</p>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="moneda_id" class="{{ $colLabel }}">Moneda</label>
                        <div class="{{ $colInput }}">
                            <select name="moneda_id" id="moneda_id" class="form-control">
                                @foreach ($moneda_query ?? [] as $mon)
                                    <option value="{{ $mon->id }}" @selected((int) ($filtros['moneda_id'] ?? 1) === (int) $mon->id)>
                                        {{ $mon->nombre ?? $mon->codigo ?? $mon->id }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-4 pt-2">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" name="moneda_origen" id="moneda_origen" value="1"
                                    @checked(! empty($filtros['moneda_origen']))>
                                <label class="custom-control-label" for="moneda_origen">Solo moneda de origen</label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="{{ $colLabel }}">Fuente</label>
                        <div class="col-lg-8 pt-1">
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" class="custom-control-input" name="fuente" id="fuente_ambos" value="ambos"
                                    @checked($fuente === 'ambos')>
                                <label class="custom-control-label" for="fuente_ambos">ERP + Anita (faltantes)</label>
                            </div>
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" class="custom-control-input" name="fuente" id="fuente_erp" value="erp"
                                    @checked($fuente === 'erp')>
                                <label class="custom-control-label" for="fuente_erp">Solo ERP</label>
                            </div>
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" class="custom-control-input" name="fuente" id="fuente_anita" value="anita"
                                    @checked($fuente === 'anita')>
                                <label class="custom-control-label" for="fuente_anita">Solo Anita</label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <input type="hidden" name="consultar" value="1">
                            <button type="submit" class="btn btn-primary btn-sm" id="btn-consultar">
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
                            <strong>Empresa:</strong> {{ $empresa_texto ?? '' }}
                            · <strong>Período:</strong> {{ $periodo_texto ?? '' }}
                            · <strong>{{ $vendedor_texto ?? '' }}</strong>
                            · <strong>{{ $fuente_texto ?? '' }}</strong>
                            · <strong>Sin COA</strong>
                        </p>
                    </div>

                    @foreach ($errores ?? [] as $err)
                        <div class="alert alert-danger mb-0 rounded-0">{{ $err }}</div>
                    @endforeach
                    @foreach ($avisos ?? [] as $aviso)
                        <div class="alert alert-warning mb-0 rounded-0">{{ $aviso }}</div>
                    @endforeach

                    @if (! empty($totales))
                        <div class="px-3 py-3 border-bottom" style="background:#F4F9FC;">
                            <div class="row">
                                <div class="col-6 col-md-3 mb-2 mb-md-0">
                                    <div class="small text-muted">Movimientos</div>
                                    <div class="h5 mb-0">{{ (int) ($totales['cantidad_detalle'] ?? 0) }}</div>
                                </div>
                                <div class="col-6 col-md-3 mb-2 mb-md-0">
                                    <div class="small text-muted">Viajantes</div>
                                    <div class="h5 mb-0">{{ (int) ($totales['cantidad_vendedores'] ?? 0) }}</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="small text-muted">Gravado</div>
                                    <div class="h5 mb-0">{{ number_format((float) ($totales['gravado'] ?? 0), 2, ',', '.') }}</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="small text-muted">Comisión</div>
                                    <div class="h5 mb-0 text-primary">{{ number_format((float) ($totales['comision'] ?? 0), 2, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="mb-1 mb-md-0">
                            @include('includes.exportar-tabla-queryparams', [
                                'ruta' => 'listar_libro_viajantes',
                                'queryparams' => $filtrosQuery ?? [],
                            ])
                        </div>
                        @if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                            <div class="small text-muted">
                                {{ $filas->firstItem() }}–{{ $filas->lastItem() }} de {{ $filas->total() }}
                            </div>
                        @endif
                    </div>

                    <div class="tabla-ancha-grilla" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            <table id="tabla-libro-viajantes" class="table table-striped table-bordered table-hover table-sm mb-0 tabla-ancha">
                                @include('ventas.libro_viajantes.partials.tabla_datos', [
                                    'filas' => $filasVista ?? [],
                                    'puede_ver_venta' => $puede_ver_venta ?? false,
                                    'puede_ver_cliente' => $puede_ver_cliente ?? false,
                                    'puede_ver_cobranza' => $puede_ver_cobranza ?? false,
                                    'puede_ver_vendedor' => $puede_ver_vendedor ?? false,
                                ])
                            </table>
                        </div>
                    </div>

                    @if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                        <div class="px-3 py-2">
                            {{ $filas->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@include('includes.ventas.modalconsultavendedor')
@endsection
