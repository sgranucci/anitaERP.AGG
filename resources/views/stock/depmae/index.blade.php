@extends("theme.$theme.layout")
@section('titulo')
Depósitos
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/includes/listado-filtros.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/depmae/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@php
use App\Models\Stock\Depmae;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\DepmaeCanalSupport;
use App\Support\Stock\DepmaeListadoFiltros;
$muestraCanal = EntornoEmpresaSupport::esFerli();
$retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Depósitos</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-depmae',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => DepmaeListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => route('depmae'),
                        'placeholder' => 'Búsqueda rápida (tolera errores de tipeo)…',
                        'toggleTarget' => '#panel-filtros-depmae',
                        'toggleId' => 'btn-toggle-filtros-depmae',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_depmae', $retornoListadoQuery),
                        'nuevoRegistroCan' => 'crear-depositos',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('depmae') }}" id="form-filtros-depmae" class="mb-0">
                @include('stock.depmae.partials.filtros_listado', [
                    'limpiarUrl' => route('depmae'),
                ])
            </form>
            <div class="card-body table-responsive p-0">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_depmae',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <table class="table table-sm table-striped table-bordered table-hover mb-0" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th style="width:4rem;">ID</th>
                            <th>Descripción</th>
                            <th>Empresa</th>
                            @if (!empty($esCrown))
                            <th>Sala</th>
                            @endif
                            <th>Tipo de depósito</th>
                            @if ($muestraCanal)
                            <th>Canal</th>
                            @endif
                            <th>Código</th>
                            <th class="text-nowrap" style="width:5rem;" data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($datas as $data)
                        <tr>
                            <td>{{ $data->id }}</td>
                            <td>{{ $data->nombre }}</td>
                            <td>{{ optional($data->empresas)->nombre ?? '—' }}</td>
                            @if (!empty($esCrown))
                            <td>
                                @if ($data->salas)
                                    {{ $data->salas->codigo }} — {{ $data->salas->nombre }}
                                @else
                                    —
                                @endif
                            </td>
                            @endif
                            <td>{{ Depmae::etiquetaTipoDeposito($data->tipodeposito) ?: '—' }}</td>
                            @if ($muestraCanal)
                            <td>{{ DepmaeCanalSupport::etiqueta($data->canal ?? null) }}</td>
                            @endif
                            <td>{{ $data->codigo }}</td>
                            <td class="text-nowrap">
                                @if (can('editar-depositos', false))
                                    <a href="{{ route('editar_depmae', ['id' => $data->id] + $retornoListadoQuery) }}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                @endif
                                @if (can('borrar-depositos', false))
                                <form action="{{ route('eliminar_depmae', ['id' => $data->id]) }}" class="d-inline form-eliminar" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="codigo" value="{{ $data->codigo }}">
                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ 5 + (!empty($esCrown) ? 1 : 0) + ($muestraCanal ? 1 : 0) }}" class="text-center text-muted py-4">
                                No hay depósitos con estos filtros.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (method_exists($datas, 'links'))
                <div class="card-footer clearfix">
                    {{ $datas->appends($filtrosQuery ?? [])->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
