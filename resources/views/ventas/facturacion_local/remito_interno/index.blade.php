@extends("theme.$theme.layout")
@section('titulo')
    Remitos internos
@endsection
@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/facturacion_local/remito_interno/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/facturacion_local/remito_interno/filtro.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
@if (can('cambiar-medio-pago-facturacion-local', false))
    <script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}"></script>
    @include('ventas.facturacion_local.remito_interno.partials.script_cambiar_medio_pago')
@endif
@endsection

@php
    use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoFiltros;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoPresentacionSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoMedioPagoUiSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
    $limpiarUrl = route('facturacion_local_remitos_internos');
    $tiposRemito = $tiposRemito ?? RemitoInternoTiposSupport::opcionesSelect();
    $puedeNuevoPos = can('usar-remito-interno-pos-facturacion-local', false)
        || can('crear-remito-interno-facturacion-local', false);
    $nuevoPosQuery = array_filter([
        'local_id' => (int) ($filtros['local_venta_id'] ?? 0) ?: null,
        'tipo' => in_array((string) ($filtros['tipo'] ?? ''), ['RIN', 'REX'], true)
            ? (string) $filtros['tipo']
            : null,
    ], static fn ($v) => $v !== null && $v !== '');
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Remitos internos</h3>
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-ri',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => RemitoInternoListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => $limpiarUrl,
                        'placeholder' => 'Búsqueda rápida…',
                        'toggleTarget' => '#panel-filtros-ri',
                        'toggleId' => 'btn-toggle-filtros-ri',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => $puedeNuevoPos
                            ? route('facturacion_local_remito_interno_pos', $nuevoPosQuery)
                            : null,
                        'nuevoRegistroCan' => $puedeNuevoPos
                            ? (can('usar-remito-interno-pos-facturacion-local', false)
                                ? 'usar-remito-interno-pos-facturacion-local'
                                : 'crear-remito-interno-facturacion-local')
                            : '',
                        'nuevoRegistroLabel' => 'Nuevo remito',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('facturacion_local_remitos_internos') }}" id="form-filtros-ri" class="mb-0">
                @include('ventas.facturacion_local.remito_interno.partials.filtros_listado', [
                    'limpiarUrl' => $limpiarUrl,
                ])
            </form>
            @php
                $qSinEstado = $filtrosQuery ?? [];
                unset($qSinEstado['filtro_estado']);
                $qSinLocal = $filtrosQuery ?? [];
                unset($qSinLocal['filtro_local_venta_id']);
                $qSinTipo = $filtrosQuery ?? [];
                unset($qSinTipo['filtro_tipo']);
                $estadoActivo = (string) ($filtros['estado'] ?? '');
                $localActivo = (int) ($filtros['local_venta_id'] ?? 0);
                $tipoActivo = (string) ($filtros['tipo'] ?? '');
            @endphp
            <div class="px-3 py-2 border-bottom bg-light">
                <div class="d-flex flex-wrap align-items-end mb-2">
                    <span class="small text-muted mr-2 mb-1">Día</span>
                    <div class="mr-2 mb-1">
                        <label class="small mb-0 d-block" for="filtro_fecha_desde">Desde</label>
                        <input type="date" name="filtro_fecha_desde" id="filtro_fecha_desde"
                               form="form-filtros-ri" class="form-control form-control-sm"
                               value="{{ $filtros['fecha_desde'] ?? '' }}">
                    </div>
                    <div class="mr-2 mb-1">
                        <label class="small mb-0 d-block" for="filtro_fecha_hasta">Hasta</label>
                        <input type="date" name="filtro_fecha_hasta" id="filtro_fecha_hasta"
                               form="form-filtros-ri" class="form-control form-control-sm"
                               value="{{ $filtros['fecha_hasta'] ?? '' }}">
                    </div>
                    <button type="submit" form="form-filtros-ri" class="btn btn-sm btn-primary mb-1 mr-2"
                            data-aplicar-filtros-panel="1">
                        Aplicar día
                    </button>
                    <span class="small text-muted mb-1">Para un solo día, completá Desde o repetí la misma fecha.</span>
                </div>
                <div class="d-flex flex-wrap align-items-center mb-2">
                    <span class="small text-muted mr-2">Tipo</span>
                    <a href="{{ route('facturacion_local_remitos_internos', $qSinTipo) }}"
                       class="btn btn-sm mr-1 {{ $tipoActivo === '' ? 'btn-dark' : 'btn-outline-dark' }}">Todos</a>
                    @foreach ($tiposRemito as $tipoKey => $tipoLabel)
                        <a href="{{ route('facturacion_local_remitos_internos', array_merge($qSinTipo, ['filtro_tipo' => $tipoKey])) }}"
                           class="btn btn-sm mr-1 {{ $tipoActivo === $tipoKey ? 'btn-dark' : 'btn-outline-dark' }}">
                            {{ $tipoKey }}
                        </a>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap align-items-center mb-2">
                    <span class="small text-muted mr-2">Estado</span>
                    <a href="{{ route('facturacion_local_remitos_internos', $qSinEstado) }}"
                       class="btn btn-sm mr-1 {{ $estadoActivo === '' ? 'btn-primary' : 'btn-outline-primary' }}">Todos</a>
                    @foreach ($estados as $estKey => $estLabel)
                        @php
                            $claseEstado = match ($estKey) {
                                RemitoInternoEstadosSupport::BORRADOR => $estadoActivo === $estKey ? 'btn-warning' : 'btn-outline-warning',
                                RemitoInternoEstadosSupport::CONFIRMADO => $estadoActivo === $estKey ? 'btn-success' : 'btn-outline-success',
                                RemitoInternoEstadosSupport::ANULADO => $estadoActivo === $estKey ? 'btn-danger' : 'btn-outline-danger',
                                default => $estadoActivo === $estKey ? 'btn-secondary' : 'btn-outline-secondary',
                            };
                        @endphp
                        <a href="{{ route('facturacion_local_remitos_internos', array_merge($qSinEstado, ['filtro_estado' => $estKey])) }}"
                           class="btn btn-sm mr-1 {{ $claseEstado }}">{{ $estLabel }}</a>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap align-items-center">
                    <span class="small text-muted mr-2">Local</span>
                    <a href="{{ route('facturacion_local_remitos_internos', $qSinLocal) }}"
                       class="btn btn-sm mr-1 mb-1 {{ $localActivo === 0 ? 'btn-info' : 'btn-outline-info' }}">Todos</a>
                    @foreach ($locales as $loc)
                        <a href="{{ route('facturacion_local_remitos_internos', array_merge($qSinLocal, ['filtro_local_venta_id' => $loc->id])) }}"
                           class="btn btn-sm mr-1 mb-1 {{ $localActivo === (int) $loc->id ? 'btn-info' : 'btn-outline-info' }}">
                            {{ $loc->codigo }} — {{ $loc->nombre }}
                        </a>
                    @endforeach
                    <span class="ml-auto mb-1">
                        @include('includes.exportar-tabla-queryparams', [
                            'ruta' => 'lista_remito_interno',
                            'queryparams' => $filtrosQuery ?? [],
                            'variant' => 'compact',
                        ])
                    </span>
                </div>
            </div>
            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden>
                    <div class="tabla-ancha-scroll-top-inner"></div>
                </div>
                <div class="tabla-ancha-wrap card-body table-responsive p-0">
                    <table class="table table-striped table-bordered table-hover tabla-ancha mb-0" id="tabla-paginada">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>Tipo</th>
                                <th>Nº</th>
                                <th>Fecha</th>
                                <th>Estado</th>
                                <th>Local</th>
                                <th>Destinatario</th>
                                <th>Depósito</th>
                                <th>Artículos</th>
                                <th>Forma de pago</th>
                                <th class="text-right">Total</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($datas as $data)
                            <tr>
                                <td>{{ RemitoInternoTiposSupport::normalizar((string) $data->tipo) }}</td>
                                <td>{{ $data->numero }}</td>
                                <td class="text-nowrap">{{ RemitoInternoListadoPresentacionSupport::fechaConHora($data) }}</td>
                                <td>{{ RemitoInternoEstadosSupport::etiqueta($data->estado) }}</td>
                                <td>{{ trim(($data->localVenta->codigo ?? '').' '.($data->localVenta->nombre ?? '')) }}</td>
                                <td>{{ $data->destinatario ?: '—' }}</td>
                                <td>{{ trim(($data->deposito->codigo ?? '').' '.($data->deposito->nombre ?? '')) }}</td>
                                <td class="small">
                                    @include('ventas.facturacion_local.remito_interno.partials.export_items_detalle', [
                                        'data' => $data,
                                        'separator' => '<br>',
                                    ])
                                </td>
                                <td class="small">{{ RemitoInternoListadoPresentacionSupport::textoFormaPago($data) }}</td>
                                <td class="text-right text-nowrap">{{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}</td>
                                <td class="text-nowrap">
                                    @if (can('ver-remito-interno-facturacion-local', false))
                                        <a href="{{ route('editar_remito_interno', $data->id) }}" class="btn-accion-tabla tooltipsC" title="Abrir remito">
                                            <i class="fa fa-edit"></i>
                                        </a>
                                    @endif
                                    @if (RemitoInternoMedioPagoUiSupport::puedeCambiarMedioPago($data))
                                        <button type="button"
                                            class="btn-accion-tabla tooltipsC js-ri-cambiar-medio-pago"
                                            data-remito-id="{{ $data->id }}"
                                            title="Cambiar medio de pago">
                                            <i class="fa fa-exchange-alt text-warning"></i>
                                        </button>
                                    @endif
                                    @if ($data->estado !== RemitoInternoEstadosSupport::BORRADOR && can('pdf-remito-interno-facturacion-local', false))
                                        <a href="{{ route('pdf_remito_interno', $data->id) }}" class="btn-accion-tabla tooltipsC" title="PDF" target="_blank" rel="noopener">
                                            <i class="fa fa-file-pdf-o text-danger"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">Sin remitos internos.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer">
                {{ $datas->appends($filtrosQuery ?? [])->links() }}
            </div>
        </div>
    </div>
</div>
@if (can('cambiar-medio-pago-facturacion-local', false))
    @include('ventas.facturacion_local.remito_interno.partials.modal_cambiar_medio_pago')
    @include('includes.caja.modalconsultacuentacaja')
@endif
@endsection
