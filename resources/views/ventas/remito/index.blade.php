@extends("theme.$theme.layout")
@section('titulo')
Remitos de Clientes
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/listado-filtros.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/filtros_reparto_fecha_entrega.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/remito/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/remito/filtro.js')) ?: time() }}" type="text/javascript"></script>
@if (\App\Services\Ventas\RemitoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-remito-anita', false))
<script src="{{ asset('assets/pages/scripts/ventas/remito/importar_anita_index.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/remito/importar_anita_index.js')) ?: time() }}" type="text/javascript"></script>
@endif
<script>
function eliminarRemito(event) {
  if(!confirm("Desea eliminar el remito?")) {
    event.preventDefault();
  }
}
</script>
@endsection

<?php
use App\Support\Ventas\RemitoListadoFiltros;
use App\Support\Ventas\RemitoListadoSupport;
?>

@section('contenido')
@php
    $retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $retornoImpresionPath = RemitoListadoSupport::pathRetornoIndex($filtrosQuery ?? []);
@endphp
<meta name="csrf-token" content="{{ csrf_token() }}" />
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Remitos de clientes</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @include('includes.listado.filtros_toolbar', [
                        'formId' => 'form-filtros-remito',
                        'filtroValor' => $filtros['valor'] ?? '',
                        'tieneCriterios' => RemitoListadoFiltros::tieneCriteriosAplicados($filtros ?? []),
                        'limpiarUrl' => route('remito'),
                        'placeholder' => 'Búsqueda rápida (tolera errores de tipeo)…',
                        'toggleTarget' => '#panel-filtros-remito',
                        'toggleId' => 'btn-toggle-filtros-remito',
                        'inputId' => 'filtro_valor',
                        'nuevoRegistroUrl' => route('crear_remito', $retornoListadoQuery),
                        'nuevoRegistroCan' => 'crear-remitos',
                    ])
                    <form method="get" action="{{ route('remito') }}" id="form-traer-remito" class="d-inline-flex align-items-center ml-1 mb-0">
                        <input type="text"
                               name="numero_remito"
                               id="numero_remito"
                               class="form-control form-control-sm{{ RemitoListadoFiltros::esBusquedaSoloNumero($filtros ?? []) ? ' listado-filtros-input-activo' : '' }}"
                               style="width: 130px;"
                               value="{{ $filtros['numero_remito'] ?? '' }}"
                               placeholder="N&ordm; remito"
                               autocomplete="off"
                               title="N&uacute;mero o c&oacute;digo del remito. No usa fechas, repartos ni otros filtros.">
                        <button type="submit"
                                class="btn btn-warning btn-sm ml-1 text-dark font-weight-bold"
                                title="Trae un remito por n&uacute;mero, sin fechas ni otros filtros">
                            <i class="fa fa-search"></i> Traer remito
                        </button>
                    </form>
                    @include('includes.ventas.link_mi_impresora', ['claseBtnMiImpresora' => 'btn btn-outline-secondary btn-sm ml-1'])
                    @if (\App\Services\Ventas\RemitoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-remito-anita', false))
                        <button type="button"
                                class="btn btn-outline-light btn-sm ml-1"
                                data-toggle="modal"
                                data-target="#modalImportarRemitoAnita"
                                title="Importar remitos Anita Bierzo (REM R 1) o Surmar (REM R 6) por fecha">
                            <i class="fa fa-fw fa-download"></i> Importar Anita
                        </button>
                    @endif
                </div>
            </div>
            <form method="get" action="{{ route('remito') }}" id="form-filtros-remito" class="mb-0">
                    @include('ventas.partials.filtros_reparto_fecha_entrega')
                    <div class="border-bottom">
                        <div class="card-body bg-white py-2 text-body">
                            <div class="form-row align-items-center">
                                <div class="form-group col-md-auto mb-0">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox"
                                               class="custom-control-input"
                                               name="solo_huerfanos"
                                               id="solo_huerfanos"
                                               value="1"
                                               form="form-filtros-remito"
                                               {{ !empty($filtros['solo_huerfanos']) ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="solo_huerfanos">
                                            Solo huérfanos (sin factura)
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group col-md-auto mb-0 ml-3">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox"
                                               class="custom-control-input"
                                               name="solo_remitos_z"
                                               id="solo_remitos_z"
                                               value="1"
                                               form="form-filtros-remito"
                                               {{ !empty($filtros['solo_remitos_z']) ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="solo_remitos_z">
                                            Solo remitos Z (F5)
                                        </label>
                                    </div>
                                </div>
                                @if (can('listar-asignacion-remito-factura', false))
                                    <div class="form-group col-md-auto mb-0 ml-auto">
                                        <a href="{{ route('asignacion_remito_factura') }}" class="btn btn-outline-primary btn-sm">
                                            <i class="fa fa-link"></i> Asignar a facturas
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @include('ventas.remito.partials.filtros_listado', [
                    'limpiarUrl' => route('remito'),
                ])
            </form>
            @if (RemitoListadoFiltros::esBusquedaSoloNumero($filtros ?? []))
                <div class="alert alert-warning mb-0 rounded-0 border-left-0 border-right-0">
                    <i class="fa fa-search"></i>
                    Mostrando remito
                    <strong>{{ $filtros['numero_remito'] }}</strong>
                    sin fechas, repartos ni otros filtros.
                    @if ($remitos->total() === 0)
                        No se encontr&oacute; ning&uacute;n remito con ese n&uacute;mero.
                    @endif
                    <a href="{{ route('remito') }}" class="alert-link ml-1">Volver al listado de hoy</a>
                </div>
            @endif
            <div class="card-body table-responsive p-0">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_remito',
                    'queryparams' => $filtrosQuery ?? [],
                ])
                <table class="table table-striped table-bordered table-hover" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th class="width20">ID</th>
                            <th>Código</th>
                            <th>Fecha</th>
                            <th>Fecha entrega</th>
                            <th class="width50">Cliente</th>
                            <th>Cajas</th>
                            <th>Piezas</th>
                            <th>Kilos</th>
                            <th>Reparto</th>
                            <th class="width60">Estado</th>
                            <th class="width40" data-orderable="false">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($remitos as $remito)
                            @php
                                $totales = RemitoListadoSupport::totalesRemito($remito);
                                $clienteIdRemito = (int) ($remito['cliente_id'] ?? $remito->cliente_id ?? 0);
                                $nombreClienteRemito = (string) ($remito['nombrecliente'] ?? '');
                                $puedeAbrirCliente = $clienteIdRemito > 0
                                    && (can('editar-clientes', false) || can('listar-clientes', false));
                                $estadoRemito = (string) ($remito['estado'] ?? '');
                                $ventaIdVisible = RemitoListadoSupport::ventaIdVisibleParaIndex($remito);
                            @endphp
                            <tr data-entry-id="{{ $remito['id'] }}">
                                <td>{{ $remito['id'] ?? '' }}</td>
                                <td>{{ $remito['codigo'] ?? '' }}</td>
                                <td>{{ date('d-m-Y', strtotime($remito['fecha'] ?? '')) }}</td>
                                <td>{{ date('d-m-Y', strtotime($remito['fechaentrega'] ?? '')) }}</td>
                                <td>
                                    @if ($puedeAbrirCliente)
                                        <a href="{{ route('editar_cliente', [
                                                'id' => $clienteIdRemito,
                                                'origen' => 'modal_consulta',
                                                'vista' => 'consulta',
                                            ]) }}"
                                           class="text-primary font-weight-bold"
                                           target="_blank"
                                           rel="noopener"
                                           title="Abrir cliente (cambiar pol&iacute;tica / estado)">
                                            {{ $nombreClienteRemito }}
                                        </a>
                                    @else
                                        <b>{{ $nombreClienteRemito }}</b>
                                    @endif
                                    @include('ventas.remito.partials.cliente_politica_badge', ['remito' => $remito])
                                </td>
                                <td>{{ RemitoListadoSupport::formatearTotal($totales['caja']) }}</td>
                                <td>{{ RemitoListadoSupport::formatearTotal($totales['pieza']) }}</td>
                                <td>{{ RemitoListadoSupport::formatearTotal($totales['kilo']) }}</td>
                                <td>{{ $remito->nombretransporte ?? '' }}</td>
                                <td>
                                    @if ($estadoRemito === 'Facturado')
                                        <span class="badge badge-success font-weight-bold">Facturado</span>
                                    @else
                                        {{ $estadoRemito }}
                                    @endif
                                    @if (\App\Support\Ventas\RemitoZSupport::esOrigen($remito['origen'] ?? null))
                                        <span class="badge badge-secondary" title="Remito Z (asignar kilos F5)">Z</span>
                                    @endif
                                    @if (empty($remito['venta_id']))
                                        <span class="badge badge-warning">Sin factura</span>
                                    @endif
                                </td>
                                <td>
                                    @if (can('editar-remitos', false))
                                        <a href="{{ route('editar_remito', ['id' => $remito['id']] + $retornoListadoQuery) }}"
                                           class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                            <i class="fa fa-edit"></i>
                                        </a>
                                    @endif
                                    @if (RemitoListadoSupport::puedeFacturarDesdeIndex($remito))
                                        <a href="{{ route('editar_remito', ['id' => $remito['id'], 'facturar' => 1] + $retornoListadoQuery) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Facturar remito">
                                            <i class="fas fa-file-invoice text-success"></i>
                                        </a>
                                    @elseif ($avisoFacturar = RemitoListadoSupport::avisoNoFacturableDesdeIndex($remito))
                                        <span class="btn-accion-tabla tooltipsC text-muted"
                                              title="{{ $avisoFacturar }}">
                                            <i class="fas fa-file-invoice text-warning"></i>
                                        </span>
                                    @endif
                                    @if ($ventaIdVisible)
                                        <a href="{{ route('lista_una_factura', array_filter(['id' => $ventaIdVisible, 'retorno' => $retornoImpresionPath])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Imprimir factura"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fas fa-file-invoice text-primary"></i>
                                        </a>
                                    @endif
                                    @if (can('borrar-remitos', false) && $estadoRemito === 'Pendiente')
                                        <form action="{{ route('eliminar_remito', ['id' => $remito['id']]) }}"
                                              class="d-inline form-eliminar" method="POST">
                                            @csrf @method('delete')
                                            <button type="submit" onclick="eliminarRemito(event)"
                                                    class="btn-accion-tabla eliminar tooltipsC"
                                                    title="Eliminar este registro">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if (can('listar-remitos', false))
                                        <a href="{{ route('listar_remito', array_filter(['id' => $remito['id'], 'retorno' => $retornoImpresionPath ?? null])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Imprimir remito">
                                            <i class="fa fa-print text-primary"></i>
                                        </a>
                                        <a href="{{ route('listar_remito_pdf', array_filter(['id' => $remito['id'], 'retorno' => $retornoImpresionPath ?? null])) }}"
                                           class="btn-accion-tabla tooltipsC"
                                           title="Descargar remito en PDF (sin imprimir)"
                                           target="_blank"
                                           rel="noopener">
                                            <i class="fas fa-file-pdf text-danger"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">Sin remitos</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
{{ $remitos->appends($filtrosQuery ?? [])->links() }}

@if (\App\Services\Ventas\RemitoImportarDesdeAnitaService::esElBierzo() && can('ejecutar-importar-remito-anita', false))
    @include('ventas.remito.partials.modal_importar_anita')
@endif
@include('includes.ventas.modalconsultatransporte')
@endsection
