@extends("theme.$theme.layout")
@section('titulo')
    Ajuste costo TITO
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    use App\Support\Contable\AjusteCostoTitoListadoFiltros;
    use App\Services\Contable\AjusteCostoTitoService;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Ajustes de costo TITO</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-ajuste-costo-tito',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => AjusteCostoTitoListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => route('ajuste_costo_tito', ['limpiar_filtros' => 1]),
                        'placeholder' => 'SKU, artículo, observación…',
                        'toggleTarget' => '#panel-filtros-ajuste-costo-tito',
                        'toggleId' => 'btn-toggle-filtros-ajuste-costo-tito',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_ajuste_costo_tito'),
                        'nuevoRegistroCan' => 'ejecutar-ajuste-costo-tito',
                        'nuevoRegistroLabel' => 'Nuevo ajuste',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('ajuste_costo_tito') }}" id="form-filtros-ajuste-costo-tito" class="mb-0">
                <div class="collapse" id="panel-filtros-ajuste-costo-tito">
                    <div class="card-body border-bottom py-2">
                        <div class="form-row align-items-end">
                            @include('includes.listado.filtro_empresa_asignada', [
                                'empresa_query' => $empresa_query,
                                'empresa_id' => $filtros['empresa_id'] ?? null,
                                'col_class' => 'col-md-3 mb-2',
                            ])
                            <div class="form-group col-md-2 mb-2">
                                <label class="small mb-0" for="filtro_estado">Estado</label>
                                <select name="filtro_estado" id="filtro_estado" class="form-control form-control-sm">
                                    <option value="">Todos</option>
                                    <option value="{{ AjusteCostoTitoService::ESTADO_APLICADO }}" @selected(($filtros['estado'] ?? '') === AjusteCostoTitoService::ESTADO_APLICADO)>Aplicado</option>
                                    <option value="{{ AjusteCostoTitoService::ESTADO_ANULADO }}" @selected(($filtros['estado'] ?? '') === AjusteCostoTitoService::ESTADO_ANULADO)>Anulado</option>
                                </select>
                            </div>
                            <div class="form-group col-md-2 mb-2">
                                <label class="small mb-0" for="fecha_desde">Fecha desde</label>
                                <input type="date" name="fecha_desde" id="fecha_desde" class="form-control form-control-sm"
                                       value="{{ $filtros['fecha_desde'] ?? '' }}">
                            </div>
                            <div class="form-group col-md-2 mb-2">
                                <label class="small mb-0" for="fecha_hasta">Fecha hasta</label>
                                <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control form-control-sm"
                                       value="{{ $filtros['fecha_hasta'] ?? '' }}">
                            </div>
                            <div class="form-group col-md-2 mb-2">
                                <button type="submit" class="btn btn-primary btn-sm">Aplicar filtros</button>
                            </div>
                        </div>
                        <input type="hidden" name="filtro_valor" id="filtro_valor_panel" value="{{ $filtros['valor'] ?? '' }}">
                    </div>
                </div>
            </form>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped table-bordered table-hover table-sm mb-0" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>ID</th>
                            <th>Fecha</th>
                            <th>Empresa</th>
                            <th>Artículo</th>
                            <th class="text-right">Importe</th>
                            <th>Sentido</th>
                            <th>Estado</th>
                            <th>Asiento</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($coleccion as $row)
                            <tr class="{{ $row->estado === AjusteCostoTitoService::ESTADO_ANULADO ? 'table-secondary' : '' }}">
                                <td>{{ $row->id }}</td>
                                <td>{{ optional($row->fecha)->format('d/m/Y') }}</td>
                                <td>{{ $row->empresa->nombre ?? '' }}</td>
                                <td>
                                    <span class="font-weight-bold">{{ $row->articulo->sku ?? '' }}</span>
                                    <span class="text-muted small">{{ $row->articulo->descripcion ?? '' }}</span>
                                </td>
                                <td class="text-right">{{ number_format((float) $row->importe, 2, ',', '.') }}</td>
                                <td>{{ $row->sentido === 'alta' ? 'Alta' : 'Baja' }}</td>
                                <td>
                                    @if ($row->estado === AjusteCostoTitoService::ESTADO_ANULADO)
                                        <span class="badge badge-secondary">Anulado</span>
                                    @else
                                        <span class="badge badge-success">Aplicado</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->asiento_id)
                                        <a class="text-primary" target="_blank" rel="noopener"
                                           href="{{ route('editar_asiento', ['id' => $row->asiento_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                                            {{ $row->asiento->numeroasiento ?? $row->asiento_id }}
                                        </a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <a href="{{ route('ver_ajuste_costo_tito', $row->id) }}"
                                       class="btn-accion-tabla tooltipsC" title="Ver">
                                        <i class="fa fa-eye"></i>
                                    </a>
                                    @if (can('actualizar-ajuste-costo-tito', false))
                                        <a href="{{ route('editar_ajuste_costo_tito', $row->id) }}"
                                           class="btn-accion-tabla tooltipsC" title="Editar observación">
                                            <i class="fa fa-edit"></i>
                                        </a>
                                    @endif
                                    @if ($row->estado === AjusteCostoTitoService::ESTADO_APLICADO && can('anular-ajuste-costo-tito', false))
                                        <form action="{{ route('anular_ajuste_costo_tito', $row->id) }}" method="POST" class="d-inline"
                                              onsubmit="return confirm('¿Anular el ajuste #{{ $row->id }}? Restaura COM/TRA y elimina el asiento.');">
                                            @csrf
                                            <button type="submit" class="btn-accion-tabla tooltipsC border-0 bg-transparent p-0" title="Anular">
                                                <i class="fa fa-ban text-warning"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($row->estado === AjusteCostoTitoService::ESTADO_ANULADO && can('borrar-ajuste-costo-tito', false))
                                        <form action="{{ route('eliminar_ajuste_costo_tito', $row->id) }}" method="POST" class="d-inline"
                                              onsubmit="return confirm('¿Eliminar definitivamente el ajuste #{{ $row->id }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-accion-tabla tooltipsC border-0 bg-transparent p-0" title="Eliminar">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No hay ajustes.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (method_exists($coleccion, 'links'))
                <div class="card-footer clearfix">
                    <div class="float-left">
                        @if ($coleccion->total() > 0)
                            {{ $coleccion->firstItem() }}–{{ $coleccion->lastItem() }} de {{ $coleccion->total() }}
                        @endif
                    </div>
                    <div class="float-right">
                        {{ $coleccion->appends($filtrosQuery ?? [])->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
