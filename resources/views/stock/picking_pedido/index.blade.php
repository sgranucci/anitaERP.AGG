@extends("theme.$theme.layout")
@section('titulo')
    Picking pedidos
@endsection

@section('scripts')
@include('includes.ventas.cliente_politica_contexto', ['contextoPoliticaCliente' => 'consultar'])
<script>
    var CLIENTE_STOCK_ID = "{{ config('cliente.CLIENTE_STOCK_ID') }}";
    window.clienteConsultaModoFiltro = true;
</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/ordentrabajo/factura_cliente.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/ordentrabajo/factura_cliente.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/picking_pedido/index.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/picking_pedido/index.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $colLabel = 'col-lg-2 control-label text-right pr-2';
    $colInput = 'col-lg-4';
    $estadoPickingFacturado = \App\Support\Ventas\PedidoPickingFerliSupport::FACTURADO;
    $estadoFiltro = $estado ?? \App\Support\Ventas\PedidoPickingFerliSupport::ESTADO_PENDIENTES;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">
                    Picking pedidos
                    @if (! empty($picking_actual))
                        <span class="badge badge-warning ml-2" title="Las tareas que se preparen sin elegir otro n&uacute;mero entran ac&aacute;">Picking actual #{{ $picking_actual->codigo }}</span>
                    @else
                        <span class="badge badge-light ml-2">Sin picking actual</span>
                    @endif
                </h3>
                <div class="card-tools">
                    @include('includes.stock.boton-manual-stock-ferli')
                    <a href="{{ route('pedido') }}" class="btn btn-light btn-sm" title="Volver al listado de pedidos">
                        <i class="fa fa-reply-all"></i> Pedidos
                    </a>
                    <button type="button" class="btn btn-light btn-sm js-nuevo-picking" id="btn-nuevo-picking" title="Crear picking con n&uacute;mero nuevo">
                        <i class="fa fa-plus"></i> Nuevo picking
                    </button>
                    <a href="{{ route('picking_pedido') }}" class="btn btn-light btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('picking_pedido') }}" class="mb-0" id="form-picking-pedido">
                <input type="hidden" name="consultar" value="1">
                <input type="hidden" name="picking_id" id="picking_id" value="{{ (int) ($picking_id ?? 0) }}">
                <div class="card-body pb-2">
                    <div class="form-group row">
                        <label class="{{ $colLabel }}">Estado</label>
                        <div class="{{ $colInput }}">
                            <input type="hidden" name="estado" id="estado" value="{{ $estadoFiltro }}">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de estado">
                                <button type="button"
                                        class="btn picking-estado-etiq {{ $estadoFiltro === 'pendientes' ? 'btn-warning' : 'btn-outline-warning' }}"
                                        data-estado="pendientes">Pendientes</button>
                                <button type="button"
                                        class="btn picking-estado-etiq {{ $estadoFiltro === 'facturados' ? 'btn-success' : 'btn-outline-success' }}"
                                        data-estado="facturados">Facturados</button>
                                <button type="button"
                                        class="btn picking-estado-etiq {{ $estadoFiltro === 'todos' ? 'btn-primary' : 'btn-outline-primary' }}"
                                        data-estado="todos">Todos</button>
                            </div>
                        </div>
                        <label for="picking_codigo" class="{{ $colLabel }}">N&deg; Picking</label>
                        <div class="{{ $colInput }}">
                            <div class="input-group">
                                <input type="text" name="picking_codigo" id="picking_codigo" class="form-control"
                                       value="{{ $picking_codigo ?? '' }}"
                                       placeholder="Vac&iacute;o = todos los del estado"
                                       title="Vac&iacute;o lista todos los del estado. F1 o lupa: modal de consulta">
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-outline-secondary" id="btn-consulta-pickings-dia" title="Consultar pickings (F1)">
                                        <i class="fa fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row tm-cliente-campo gastro-campo-consulta">
                        <label for="codigocliente" class="{{ $colLabel }}">Cliente</label>
                        <div class="{{ $colInput }}">
                            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
                                <input type="hidden" name="cliente_id" id="cliente_id" class="cliente_id"
                                       value="{{ (int) $cliente_id > 0 ? (int) $cliente_id : '' }}">
                                <button type="button" title="Consulta clientes (F1)" class="btn-accion-tabla consultacliente flex-shrink-0">
                                    <i class="fa fa-search text-primary"></i>
                                </button>
                                <input type="text" class="form-control codigocliente" id="codigocliente"
                                       value="{{ $cliente_codigo ?? '' }}" placeholder="C&oacute;d." autocomplete="off"
                                       title="C&oacute;digo de cliente. F1 = consulta, Enter = resolver"
                                       style="width: 5.5rem; flex-shrink: 0;">
                                <input type="text" class="form-control nombrecliente text-truncate" id="nombrecliente"
                                       value="{{ $cliente_nombre ?? '' }}" placeholder="Todos" readonly
                                       style="min-width: 0; flex: 1 1 auto;">
                            </div>
                            <small class="form-text text-muted">Vac&iacute;o = todos. F1 o lupa consulta; Enter resuelve por c&oacute;digo.</small>
                        </div>
                        <label for="deposito_id" class="{{ $colLabel }}">Dep&oacute;sito</label>
                        <div class="{{ $colInput }}">
                            <select name="deposito_id" id="deposito_id" class="form-control" title="Solo dep&oacute;sitos de f&aacute;brica (sin locales)">
                                <option value="0">-- Todos (f&aacute;brica) --</option>
                                @foreach ($deposito_query as $dep)
                                    <option value="{{ $dep->id }}" @if ((int) $deposito_id === (int) $dep->id) selected @endif>
                                        {{ trim(($dep->codigo ?? '').'-'.($dep->nombre ?? ''), '-') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="lote_desde" class="{{ $colLabel }}">Lote / OT desde</label>
                        <div class="col-lg-2">
                            <input type="text" name="lote_desde" id="lote_desde" class="form-control" value="{{ $lote_desde }}">
                        </div>
                        <label for="lote_hasta" class="col-lg-1 control-label text-right pr-2">hasta</label>
                        <div class="col-lg-1">
                            <input type="text" name="lote_hasta" id="lote_hasta" class="form-control" value="{{ $lote_hasta }}">
                        </div>
                    </div>
                    <p class="text-muted small mb-1 pl-2">
                        Un picking puede mezclar varios clientes. Al facturar, eleg&iacute; l&iacute;neas del <strong>mismo cliente</strong>.
                        Los art&iacute;culos no se cargan en esta pantalla: se preparan en el <a href="{{ route('pedido') }}">pedido</a>
                        (lote/OT + <strong>Preparar</strong>) y entran al picking actual.
                    </p>
                    <div class="alert alert-warning py-1 px-2 mb-0 small ml-2 mr-2" role="status">
                        <i class="fa fa-info-circle"></i>
                        Las l&iacute;neas <strong>Preparadas</strong> ya descontaron stock del lote/OT. Al facturar no se vuelve a descontar.
                        Si se equivocaron, us&aacute; <strong>Quitar</strong> en la l&iacute;nea o <strong>Borrar picking</strong> (solo si a&uacute;n no facturaron).
                    </div>
                </div>
                <div class="card-footer d-flex flex-wrap align-items-center">
                    <a href="{{ route('pedido') }}" class="btn btn-outline-info btn-sm mr-2" title="Volver al listado de pedidos">
                        <i class="fa fa-reply-all"></i> Pedidos
                    </a>
                    <button type="button" class="btn btn-primary btn-sm mr-2 js-nuevo-picking" title="Crear picking con n&uacute;mero nuevo. Las tareas que se preparen despu&eacute;s entran ah&iacute;.">
                        <i class="fa fa-plus"></i> Nuevo picking
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm mr-2">
                        <i class="fa fa-search"></i> Consultar
                    </button>
                    @if ($consultar)
                        <a href="{{ route('exportar_picking_pedido', request()->query()) }}"
                           class="btn btn-success btn-sm mr-2"
                           id="btn-excel-picking"
                           title="Exporta solo las l&iacute;neas tildadas">
                            <i class="fa fa-file-excel"></i> Excel seleccionados
                        </a>
                        <a href="{{ route('prefactura_picking_pedido') }}"
                           class="btn btn-primary btn-sm mr-2"
                           id="btn-prefactura-picking"
                           title="Imprime la pre-factura de las l&iacute;neas tildadas, el mismo formato del pedido">
                            <i class="fa fa-print"></i> Pre-Factura
                        </a>
                        @if ($puede_facturar)
                            <button type="button" class="btn btn-warning btn-sm mr-2" id="btn-facturar-picking">
                                <i class="fa fa-file-invoice"></i> Facturar seleccionados
                            </button>
                        @endif
                        <button type="button" class="btn btn-outline-primary btn-sm mr-2" id="btn-cambiar-picking-sel" title="Pasa las l&iacute;neas tildadas a otro picking abierto. No mueve el stock.">
                            <i class="fa fa-exchange"></i> Cambiar picking
                        </button>
                        @if (! empty($puede_borrar_picking) && (int) ($picking_id ?? 0) > 0)
                            <button type="button"
                                    class="btn btn-outline-danger btn-sm"
                                    id="btn-borrar-picking"
                                    data-picking-id="{{ (int) $picking_id }}"
                                    data-picking-codigo="{{ (int) ($picking_codigo ?? 0) }}"
                                    title="Quita todas las l&iacute;neas preparadas, devuelve stock y elimina el picking">
                                <i class="fa fa-trash"></i> Borrar picking
                            </button>
                        @endif
                    @endif
                </div>
            </form>
        </div>

        @if ($consultar)
            <div class="card card-info">
                <div class="card-header">
                    <h3 class="card-title">
                        L&iacute;neas ({{ $lineas->count() }})
                        @if (! empty($picking_codigo))
                            — Picking #{{ $picking_codigo }}
                            @if (! empty($picking_no_encontrado))
                                <span class="badge badge-warning ml-1">No existe</span>
                            @endif
                        @endif
                    </h3>
                </div>
                <div class="card-body table-responsive p-0">
                    <div id="datosfactura"
                        data-puntoventa="{{ $puntoventa_query }}"
                        data-tipotransaccion="{{ $tipotransaccion_query }}"
                        data-incoterm="{{ $incoterm_query }}"
                        data-formapago="{{ $formapago_query }}"
                        data-transporte="{{ $transporte_query }}">
                    </div>
                    <input type="hidden" id="csrf_token" value="{{ csrf_token() }}">
                    <input type="hidden" id="puntoventadefault_id" value="{{ optional($puntoventa_query->first())->id ?? '' }}">
                    <input type="hidden" id="puntoventaremitodefault_id" value="{{ optional($puntoventa_query->first())->id ?? '' }}">
                    <input type="hidden" id="tipotransacciondefault_id" value="{{ optional($tipotransaccion_query->first())->id ?? '' }}">

                    <table class="table table-sm table-bordered table-hover mb-0" id="tabla-picking-pedido">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th style="width:2%;">
                                    <input type="checkbox" id="check-all-picking" title="Seleccionar todos">
                                </th>
                                <th>N&deg; Pick.</th>
                                <th>Pedido</th>
                                <th>Cliente</th>
                                <th>L&iacute;nea</th>
                                <th>Art&iacute;culo</th>
                                <th>Combinaci&oacute;n</th>
                                <th class="text-right">Cant.</th>
                                <th class="text-right">Precio</th>
                                <th>Lote / OT</th>
                                <th>Dep&oacute;sito</th>
                                <th>Factura</th>
                                <th>Marcado</th>
                                <th style="width:1%;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($lineas as $linea)
                                @php
                                    // Depósito real (incluye LOCAL si se marcó mal); no limitar al combo de fábrica.
                                    $depTxt = '';
                                    $dep = $linea->pickingDeposito;
                                    if (! $dep && $linea->picking_deposito_id) {
                                        $dep = $deposito_query->firstWhere('id', $linea->picking_deposito_id);
                                    }
                                    if ($dep) {
                                        $depTxt = trim(($dep->codigo ?? '').'-'.($dep->nombre ?? ''), '-');
                                    }
                                    $nroPicking = optional($linea->pickingCabecera)->codigo;
                                    $facturada = ($linea->picking_facturado ?? '') === $estadoPickingFacturado;
                                    $etiquetaFactura = \App\Support\Ventas\PedidoPickingFerliSupport::etiquetaFacturaDesdeVenta($linea->pickingVenta);
                                @endphp
                                <tr data-pedido-combinacion-id="{{ $linea->id }}">
                                    <td>
                                        <input type="checkbox" class="check-picking-linea"
                                            value="{{ $linea->id }}"
                                            data-ot="{{ (int) ($linea->ot_id ?? 0) }}"
                                            data-cliente="{{ (int) ($linea->pedidos->cliente_id ?? 0) }}"
                                            data-facturada="{{ $facturada ? 1 : 0 }}">
                                    </td>
                                    <td class="picking-nro-celda">{{ $nroPicking ?? '—' }}</td>
                                    <td>{{ $linea->pedidos->codigo ?? $linea->pedido_id }}</td>
                                    <td>{{ $linea->pedidos->clientes->nombre ?? '' }}</td>
                                    <td>{{ $linea->articulos->lineas->nombre ?? '' }}</td>
                                    <td>{{ $linea->articulos->sku ?? '' }}</td>
                                    <td>{{ $linea->combinaciones->nombre ?? '' }}</td>
                                    <td class="text-right">{{ number_format((float) $linea->cantidad, 0, ',', '.') }}</td>
                                    @php
                                        $curvasPrecio = \App\Support\Ventas\PedidoPickingFerliSupport::preciosPorCurva($linea);
                                    @endphp
                                    <td class="text-right">
                                        @if (count($curvasPrecio) > 1)
                                            @foreach ($curvasPrecio as $curvaPrecio)
                                                <div class="text-nowrap" title="Talles {{ implode(', ', $curvaPrecio['talles']) }}">
                                                    <small class="text-muted">{{ implode('-', [reset($curvaPrecio['talles']), end($curvaPrecio['talles'])]) }}:</small>
                                                    {{ number_format($curvaPrecio['precio'], 2, ',', '.') }}
                                                </div>
                                            @endforeach
                                        @else
                                            {{ number_format(\App\Support\Ventas\PedidoPickingFerliSupport::precioUnitarioLinea($linea), 2, ',', '.') }}
                                        @endif
                                    </td>
                                    <td>{{ $linea->picking_lote_codigo }}</td>
                                    <td>{{ $depTxt }}</td>
                                    <td>{{ $etiquetaFactura !== '' ? $etiquetaFactura : ($facturada ? 'Facturada' : '') }}</td>
                                    <td>{{ optional($linea->picking_at)->format('d/m/Y H:i') }}</td>
                                    <td class="text-nowrap">
                                        @if (! $facturada)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary btn-cambiar-picking-linea"
                                                    data-id="{{ $linea->id }}"
                                                    data-picking-id="{{ (int) ($linea->picking_id ?? 0) }}"
                                                    title="Pasar esta l&iacute;nea a otro picking. No mueve el stock.">
                                                <i class="fa fa-exchange"></i> Cambiar
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary btn-quitar-picking-linea"
                                                    data-id="{{ $linea->id }}"
                                                    title="Quitar preparaci&oacute;n y devolver stock al lote/OT">
                                                <i class="fa fa-undo"></i> Quitar
                                            </button>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="14" class="text-center text-muted py-4">
                                        @if (! empty($picking_codigo) && empty($picking_no_encontrado))
                                            El picking #{{ $picking_codigo }} todav&iacute;a no tiene l&iacute;neas preparadas.
                                            Abr&iacute; el <a href="{{ route('pedido') }}" class="text-primary">pedido</a>,
                                            en cada art&iacute;culo eleg&iacute; lote/OT (F1) y puls&aacute; <strong>Preparar</strong>.
                                        @else
                                            No hay l&iacute;neas con los filtros indicados.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>

@include('includes.stock.modalconsultapickingsdia')
<div class="modal fade" id="modal-cambiar-picking" role="dialog" aria-labelledby="modal-cambiar-picking-label" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-cambiar-picking-label">Cambiar de picking</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="modal-cambiar-picking-ayuda">
                    Eleg&iacute; el picking abierto que va a quedar con estas l&iacute;neas. El stock no se mueve.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>N&deg;</th>
                                <th>Fecha</th>
                                <th class="text-right">L&iacute;neas pendientes</th>
                                <th>Clientes</th>
                                <th style="width:1%;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="modal-cambiar-picking-filas"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cierra</button>
            </div>
        </div>
    </div>
</div>
@include('ventas.ordentrabajo_ferli.modalfacturaordentrabajo')
@include('includes.ventas.modalconsultacliente')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'picking-factura-overlay',
    'tituloId' => 'picking-factura-titulo',
    'subtituloId' => 'picking-factura-subtitulo',
    'titulo' => 'Emitiendo factura…',
    'subtitulo' => 'Puede demorar según ARCA. No cierre la página.',
])
@endsection
