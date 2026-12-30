@extends("theme.$theme.layout")
@section('titulo')
    Grupos de centros de costo
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/centrocosto_grupo/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/centrocosto_grupo/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@php
    use App\Support\Contable\CentrocostoGrupoListadoFiltros;
@endphp

@section('contenido')
@php
    $retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $limpiarUrl = route('centrocosto_grupo', ['limpiar_filtros' => 1]);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Grupos de centros de costo</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-centrocosto-grupo',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => CentrocostoGrupoListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => $limpiarUrl,
                        'placeholder' => 'Búsqueda rápida (tolera errores de tipeo)…',
                        'toggleTarget' => '#panel-filtros-centrocosto-grupo',
                        'toggleId' => 'btn-toggle-filtros-centrocosto-grupo',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_centrocosto_grupo', $retornoListadoQuery),
                        'nuevoRegistroCan' => 'crear-centrocosto-grupo',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('centrocosto_grupo') }}" id="form-filtros-centrocosto-grupo" class="mb-0">
                @include('contable.centrocosto_grupo.partials.filtros_listado', [
                    'limpiarUrl' => $limpiarUrl,
                ])
            </form>
            <div class="card-body table-responsive p-0">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_centrocosto_grupo',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <table class="table table-sm table-striped table-bordered table-hover mb-0" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th style="width:4rem;">ID</th>
                            <th style="width:7rem;">Código</th>
                            <th>Nombre</th>
                            <th class="text-right" style="width:8rem;">Centros</th>
                            <th class="width80" data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{ $data->id }}</td>
                            <td>{{ $data->codigo }}</td>
                            <td>{{ $data->nombre }}</td>
                            <td class="text-right">{{ (int) ($data->cantidad_centros ?? 0) }}</td>
                            <td>
                                @if (can('editar-centrocosto-grupo', false))
                                    <a href="{{ route('editar_centrocosto_grupo', ['id' => $data->id] + $retornoListadoQuery) }}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                @endif
                                @if (can('borrar-centrocosto-grupo', false))
                                <form action="{{ route('eliminar_centrocosto_grupo', ['id' => $data->id]) }}" class="d-inline form-eliminar" method="POST">
                                    @csrf @method("delete")
                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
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
