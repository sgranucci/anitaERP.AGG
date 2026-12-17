@extends("theme.$theme.layout")
@section('titulo')
Listas de precio
@endsection

@section("scripts")
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/listaprecio/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/listaprecio/filtro.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
@endsection

@php
    use App\Support\Listado\QueryRetornoListado;
    use App\Support\Stock\ListaprecioListadoFiltros;
    $retornoListadoQuery = QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $limpiarUrl = route('listaprecio', ['filtro_limpiar' => 1]);
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title mb-0">Listas de precio</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-listaprecio',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => ListaprecioListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => $limpiarUrl,
                        'placeholder' => 'Nombre, código o fórmula…',
                        'toggleTarget' => '#panel-filtros-listaprecio',
                        'toggleId' => 'btn-toggle-filtros-listaprecio',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_listaprecio', $retornoListadoQuery),
                        'nuevoRegistroCan' => 'crear-listaprecio',
                        'nuevoRegistroLabel' => 'Nueva lista',
                    ])
                </div>
            </div>
            <form method="get" action="{{ route('listaprecio') }}" id="form-filtros-listaprecio" class="mb-0">
                @include('stock.listaprecio.partials.filtros_listado', [
                    'limpiarUrl' => $limpiarUrl,
                ])
            </form>
            <div class="card-body p-0">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_listaprecio',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <div class="tabla-ancha-grilla" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden>
                        <div class="tabla-ancha-scroll-top-inner"></div>
                    </div>
                    <div class="tabla-ancha-wrap">
                        <table class="table table-sm table-bordered table-hover mb-0 tabla-ancha" id="tabla-paginada">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th class="width20">ID</th>
                                    <th>Nombre</th>
                                    <th>Fórmula</th>
                                    <th>Incluye impuesto</th>
                                    <th>Código</th>
                                    @if (!empty($esFerli))
                                        <th>Desde talle</th>
                                        <th>Hasta talle</th>
                                        <th>Tipo numeración</th>
                                    @endif
                                    <th class="text-nowrap" data-orderable="false">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($datas as $data)
                                <tr>
                                    <td>{{ $data->id }}</td>
                                    <td>{{ $data->nombre }}</td>
                                    <td>{{ $data->formula }}</td>
                                    <td>{{ (string) $data->incluyeimpuesto === '1' ? 'S' : 'N' }}</td>
                                    <td>{{ $data->codigo }}</td>
                                    @if (!empty($esFerli))
                                        <td>{{ $data->desdetalle }}</td>
                                        <td>{{ $data->hastatalle }}</td>
                                        <td>{{ $data->tiposnumeracion->nombre ?? '' }}</td>
                                    @endif
                                    <td class="text-nowrap">
                                        @if (can('editar-listaprecio', false))
                                            <a href="{{ route('editar_listaprecio', ['id' => $data->id] + $retornoListadoQuery) }}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                        @endif
                                        @if (can('borrar-listaprecio', false))
                                            <form action="{{ route('eliminar_listaprecio', ['id' => $data->id]) }}" class="d-inline form-eliminar" method="POST">
                                                @csrf @method("delete")
                                                <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                                    <i class="fa fa-times-circle text-danger"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="{{ !empty($esFerli) ? 9 : 6 }}" class="text-center text-muted">No hay listas para los filtros seleccionados.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @if (method_exists($datas, 'links'))
            <div class="card-footer">
                {{ $datas->appends($filtrosQuery ?? [])->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
