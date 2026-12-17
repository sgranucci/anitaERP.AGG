@extends("theme.$theme.layout")
@section('titulo')
	Precios
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/includes/listado-filtros.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/listaprecio/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/mventa/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/categoria/consulta.js') }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/precio/filtro.js")}}" type="text/javascript"></script>
@if (can('actualizar-precios', false))
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/precio/actualizar-categoria.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/precio/actualizar-categoria.js')) ?: time() }}" type="text/javascript"></script>
@endif
<script src="{{ asset('assets/pages/scripts/stock/precio/emitir-lista.js') }}" type="text/javascript"></script>
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<style>
    .precio-index-toolbar {
        flex-wrap: wrap;
        gap: 0.25rem;
        max-width: 100%;
    }
    .precio-index-toolbar .precio-toolbar-label {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.75);
        white-space: nowrap;
        margin: 0;
    }
    .precio-index-toolbar .precio-toolbar-fecha {
        width: 6.25rem;
        min-width: 6.25rem;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
        font-size: 0.8rem;
    }
    .precio-index-toolbar .precio-toolbar-lista.tm-listaprecio-campo {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        max-width: 14rem;
    }
    .precio-index-toolbar .precio-toolbar-lista .codigolistaprecio {
        width: 3.75rem;
        min-width: 3.75rem;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
        font-size: 0.8rem;
    }
    .precio-index-toolbar .precio-toolbar-lista .nombrelistaprecio {
        width: 7rem;
        min-width: 4rem;
        max-width: 7rem;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
        font-size: 0.75rem;
    }
    .precio-index-toolbar .precio-toolbar-lista .btn-accion-tabla {
        color: #fff;
    }
    .precio-index-toolbar #filtro_valor {
        width: 8.5rem;
        max-width: 8.5rem;
    }
    .precio-index-toolbar .btn,
    .precio-index-toolbar .form-control {
        vertical-align: middle;
    }
    @media (max-width: 1400px) {
        .precio-index-toolbar {
            flex-wrap: wrap;
            justify-content: flex-end;
        }
    }
    #tabla-paginada .col-fecha-vigencia {
        width: 5rem;
        max-width: 5rem;
        white-space: nowrap;
        padding-left: 0.35rem;
        padding-right: 0.35rem;
        font-size: 0.8rem;
    }
    #tabla-paginada th.col-acciones-precio,
    #tabla-paginada td.col-acciones-precio {
        width: 4.5rem;
        min-width: 4.5rem;
        white-space: nowrap;
        text-align: center;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
    }
</style>
@endsection

@php
    use App\Support\Stock\PrecioListadoFiltros;
    $fechaVigenciaFiltro = $filtros['fecha_vigencia'] ?? date('Y-m-d');
    $listaprecioIdFiltro = $filtros['listaprecio_id'] ?? null;
    $ocultarPrecioCero = (bool) ($filtros['ocultar_precio_cero'] ?? true);
    $listaFiltroCodigo = '';
    $listaFiltroNombre = '';
    if ($listaprecioIdFiltro !== null && (int) $listaprecioIdFiltro > 0) {
        $listaSeleccionada = collect($listasPrecio ?? [])->first(function ($lista) use ($listaprecioIdFiltro) {
            return (int) $lista->id === (int) $listaprecioIdFiltro;
        });
        if ($listaSeleccionada) {
            $listaFiltroCodigo = (string) ($listaSeleccionada->codigo ?? '');
            $listaFiltroNombre = (string) ($listaSeleccionada->nombre ?? '');
        }
    }
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title mb-0">Precios de venta</h3>
                <div class="card-tools">
                    @php
                        $queryMostrarCero = array_merge($filtrosQuery ?? [], ['ocultar_precio_cero' => 0]);
                        $queryOcultarCero = array_merge($filtrosQuery ?? [], ['ocultar_precio_cero' => 1]);
                    @endphp
                    <div class="d-flex align-items-center justify-content-end precio-index-toolbar">
                        <label class="precio-toolbar-label mr-1" for="fecha_vigencia_toolbar">Vig. al</label>
                        <input type="date" id="fecha_vigencia_toolbar" name="fecha_vigencia" form="form-filtros-precio"
                            value="{{ $fechaVigenciaFiltro }}" class="form-control form-control-sm precio-toolbar-fecha"
                            title="Fecha de vigencia de referencia">
                        <label class="precio-toolbar-label ml-1 mr-1" for="codigolistaprecio">Lista</label>
                        <div class="tm-listaprecio-campo precio-toolbar-lista" title="Lista de precios: c&oacute;digo + Enter / F1 / lupa">
                            <input type="hidden" name="listaprecio_id" form="form-filtros-precio"
                                id="listaprecio_id" class="listaprecio_id"
                                value="{{ $listaprecioIdFiltro !== null ? (int) $listaprecioIdFiltro : '' }}">
                            <button type="button" class="btn-accion-tabla consultalistaprecio tooltipsC"
                                title="Consultar listas (F1)">
                                <i class="fa fa-search"></i>
                            </button>
                            <input type="text" class="form-control form-control-sm codigolistaprecio" id="codigolistaprecio"
                                value="{{ $listaFiltroCodigo }}" placeholder="C&oacute;d." autocomplete="off"
                                title="C&oacute;digo de lista (Enter / F1). Vac&iacute;o = todas">
                            <input type="text" class="form-control form-control-sm nombrelistaprecio" id="nombrelistaprecio"
                                value="{{ $listaFiltroNombre }}" placeholder="Todas" readonly tabindex="-1"
                                title="{{ $listaFiltroNombre !== '' ? $listaFiltroNombre : 'Todas las listas' }}">
                        </div>
                        @include('includes.listado.filtros_toolbar', [
                            'formId' => 'form-filtros-precio',
                            'filtroValor' => $filtros['valor'] ?? '',
                            'tieneCriterios' => PrecioListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                            'limpiarUrl' => route('precio'),
                            'placeholder' => 'Búsqueda …',
                            'toggleTarget' => '#panel-filtros-precio',
                            'toggleId' => 'btn-toggle-filtros-precio',
                            'inputId' => 'filtro_valor',
                            'nuevoRegistroUrl' => route('crear_precio'),
                            'nuevoRegistroCan' => 'crear-precios',
                            'nuevoRegistroLabel' => 'Nuevo',
                        ])
                        @if ($ocultarPrecioCero)
                            <a href="{{ route('precio', $queryMostrarCero) }}" class="btn btn-warning btn-sm" title="Mostrar también registros con precio 0">
                                <i class="fa fa-filter"></i> Sin $0
                            </a>
                        @else
                            <a href="{{ route('precio', $queryOcultarCero) }}" class="btn btn-outline-light btn-sm" title="Ocultar registros con precio 0">
                                <i class="fa fa-filter"></i> + $0
                            </a>
                        @endif
                        @if (can('actualizar-precios', false))
                            <a href="{{ route('precio_actualizar_categoria', ['fecha_referencia' => $fechaVigenciaFiltro]) }}" class="btn btn-outline-warning btn-sm" id="btn-abrir-ajuste-precios" title="Actualizar precios por porcentaje, por artículo o {{ \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo() ? 'grupo' : 'categoría' }}">
                                <i class="fa fa-percent"></i>
                            </a>
                        @endif
                        @if (can('crear-precios', false))
                            <a href="{{ route('crear_importacion_precio') }}" class="btn btn-outline-light btn-sm" title="Importar Excel">
                                <i class="fa fa-upload"></i> Excel
                            </a>
                            @if (\App\Support\Configuracion\EntornoEmpresaSupport::esInterforming())
                                <a href="{{ route('precio_importar_lista_archivo') }}" class="btn btn-warning btn-sm" title="Importar lista PDF/DOCX (formato est&aacute;ndar Interforming)">
                                    <i class="fa fa-file-pdf"></i> Importar PDF/DOCX
                                </a>
                            @endif
                        @endif
                        <button type="button" class="btn btn-outline-light btn-sm" id="btn-emitir-lista-vigente" title="Emitir la lista vigente en Excel, PDF o CSV">
                            <i class="fa fa-file-export"></i> Emitir
                        </button>
                    </div>
                </div>
            </div>
            <form method="get" action="{{ route('precio') }}" id="form-filtros-precio" class="mb-0">
                <input type="hidden" name="ocultar_precio_cero" value="{{ $ocultarPrecioCero ? 1 : 0 }}">
                @include('stock.precio.partials.filtros_listado', [
                    'limpiarUrl' => route('precio'),
                    'listasPrecio' => $listasPrecio,
                ])
            </form>
            <div class="card-body p-2">
                <div class="alert alert-light border small mb-0 py-2">
                    Solo se administran precios de <strong>artículos facturables</strong>.
                    @if ($ocultarPrecioCero)
                        Por defecto se ocultan los registros con <strong>precio en 0</strong> (use el botón del encabezado para incluirlos).
                    @else
                        Se están mostrando también los registros con <strong>precio en 0</strong>.
                    @endif
                    Lista: escriba el <strong>código</strong> (ej. 162) y pulse <kbd>Enter</kbd> o <kbd>F1</kbd> / lupa para el modal.
                    Use <strong>Filtros</strong> para criterios avanzados por campo (opcional).
                    <strong>Emitir</strong> abre la lista vigente (marca, categor&iacute;a, lista) y la baja en Excel, PDF o CSV.
                </div>
            </div>
            <div class="card-body p-0 border-top-0 pt-0">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'listar_precio',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <div class="tabla-ancha-grilla" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden>
                        <div class="tabla-ancha-scroll-top-inner"></div>
                    </div>
                    <div class="tabla-ancha-wrap">
                <table class="table table-sm table-bordered table-hover mb-0 tabla-ancha" id="tabla-paginada">
                    <thead style="background-color: #85C1E9; color: #17202A;">
                        <tr>
                            <th class="width20">ID</th>
                            <th>SKU</th>
                            <th>Descripción</th>
                            <th>Categoría</th>
                            <th>Lista</th>
                            <th class="col-fecha-vigencia">Vigencia</th>
                            <th>Moneda</th>
                            <th class="text-right">Precio</th>
                            <th class="text-right">Prec. ant.</th>
                            <th class="col-acciones-precio" data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
						@forelse($datas as $precio)
    						<tr data-entry-id="{{ $precio->id }}">
        						<td>{{ $precio->id }}</td>
        						<td><small>{{ $precio->sku }}</small></td>
        						<td><small>{{ $precio->articulo_descripcion }}</small></td>
        						<td><small>{{ $precio->categoria_nombre }}</small></td>
        						<td><small>{{ $precio->listaprecio_nombre }}</small></td>
        						<td class="col-fecha-vigencia"><small>{{ $precio->fechavigencia ? date('d/m/Y', strtotime($precio->fechavigencia)) : '' }}</small></td>
        						<td><small>{{ $precio->moneda_nombre }}</small></td>
        						<td class="text-right"><small>{{ number_format((float) $precio->precio, 2, ',', '.') }}</small></td>
        						<td class="text-right"><small>{{ number_format((float) $precio->precioanterior, 2, ',', '.') }}</small></td>
        						<td class="col-acciones-precio">
                       			@if (can('editar-precios', false))
                                	<a href="{{route('editar_precio', ['id' => $precio->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                   	<i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('borrar-precios', false))
                                	<form action="{{route('eliminar_precio', ['id' => $precio->id])}}" class="d-inline form-eliminar" method="POST">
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
                            <td colspan="10" class="text-center text-muted">No hay precios para los filtros seleccionados.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
                    </div>
                </div>
            </div>
            @if(method_exists($datas, 'links'))
            <div class="card-footer">
                {{ $datas->appends($filtrosQuery ?? [])->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@include('includes.stock.modalconsultalistaprecio')
@include('includes.stock.modalconsultamventa')
@include('includes.stock.modalconsultacategoria')
@if (can('actualizar-precios', false))
    @include('stock.precio.partials.modal_actualizar_precios')
    @include('includes.stock.modalconsultaarticulo')
    @include('includes.proceso_overlay_aviso', [
        'overlayId' => 'ajuste-precios-overlay',
        'tituloId' => 'ajuste-precios-titulo',
        'subtituloId' => 'ajuste-precios-subtitulo',
        'titulo' => 'Actualizando precios…',
        'subtitulo' => 'Puede demorar según la cantidad de artículos. No cierre la página.',
    ])
@endif
@include('stock.precio.partials.modal_emitir_lista')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'emitir-lista-overlay',
    'tituloId' => 'emitir-lista-overlay-titulo',
    'subtituloId' => 'emitir-lista-overlay-subtitulo',
    'titulo' => 'Generando lista…',
    'subtitulo' => 'Puede demorar según la cantidad de artículos.',
])
@endsection
