@extends("theme.$theme.layout")
@section('titulo')
    Movimientos de stock
@endsection

@section("scripts")
<script>
    window.movimientoStockModoFerli = @json($movimientoStockModoFerli ?? false);
    window.msPermiteSaldosNegativos = @json((bool) config('stock.permite_saldos_negativos'));
    window.movimientoStockPreviewConversionFormulaUrl = @json(route('preview_conversion_formula_movimientostock'));
    window.movimientoStockSaldoOrigenUrl = @json(route('movimientostock_saldo_articulo'));
    window.movimientoStockAvisoConsumoOtUrl = @json(route('movimientostock_aviso_consumo_ot'));
    window.movimientoStockPrecioLineaUrl = @json(route('movimientostock_precio_linea'));
    window.movimientoStockSugerirTipoTransferenciaContableUrl = @json(route('movimientostock_sugerir_tipo_transferencia_contable'));
    window.movimientoStockResolverNpuUrl = @json(route('movimientostock_resolver_npu_baja'));
    window.movimientoStockConsultaNpuUrl = @json(route('movimientostock_consulta_npu_baja'));
    window.movimientoStockCatalogoArticulosUrl = @json(route('movimientostock_catalogo_articulos'));
    window.movimientoStockCanalCatalogo = @json($movimientoStockCanalCatalogo ?? 'FABRICA');
    window.movimientoStockAmbitoCatalogo = @json($movimientoStockAmbitoCatalogo ?? 'FABRICA');
    window.msColoresOpciones = @json(($color_query ?? collect())->map(fn ($c) => ['id' => (int) $c->id, 'nombre' => $c->nombre])->values());
    window.msTallesOpciones = @json(($talle_query ?? collect())->map(fn ($t) => ['id' => (int) $t->id, 'nombre' => $t->nombre])->values());
    window.MS_TRANSFERENCIA_URLS = {
        destinatarios: @json(route('transferencia_mercaderia_destinatarios')),
        validarDestinatario: @json(route('transferencia_mercaderia_validar_destinatario')),
    };
    @if($movimientoStockModoFerli ?? false)
    $(function () {
        $('#consultaarticulo-th-precio').addClass('d-none');
    });
    @endif
</script>
<script src="{{ asset('assets/pages/scripts/admin/usuario/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/crear.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/crear.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-items.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-items.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-catalogo-ferli.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-catalogo-ferli.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-color-talle.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-color-talle.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-asiento.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-tipo-transaccion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-tipo-transaccion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-canje.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-canje.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/tipotransaccion_stock/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/tipotransaccion_stock/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/depmae/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/depmae/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/transferencia/aviso-modal.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/transferencia/aviso-modal.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-transferencia.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-transferencia.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/atajos-consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/atajos-consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-formula-conversion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-formula-conversion.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-saldo-origen.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/form-saldo-origen.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/pedido/proceso-overlay.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/pedido/proceso-overlay.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-baja-npu.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-alta-npu.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/consulta-npu-baja.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-grabando.js') }}" type="text/javascript"></script>
@if (! empty($modo_surmar))
    @include('stock.movimientostock.partials.scripts_salida_surmar')
@endif
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/surmar_etiquetas.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/surmar_etiquetas.js')) ?: time() }}" type="text/javascript"></script>
@if(\App\Support\Stock\MovimientosArticuloDepositoSupport::puedeConsultar())
<script src="{{ asset('assets/pages/scripts/stock/recuento/movimientos_articulo.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/form-kardex-linea.js') }}" type="text/javascript"></script>
@endif
<script>
    function sub()
	{
        subm();
	}
</script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-danger">
            <div class="card-header">
                <h3 class="card-title">
                    @if (! empty($modo_surmar))
                        Crear Movimiento Surmar
                    @else
                        Crear Movimientos de Stock
                    @endif
                </h3>
                <div class="card-tools">
                    @if (! empty($modo_surmar))
                        @include('stock.movimientostock.partials.boton_salida_surmar')
                    @endif
                    @if (can('listar-transferencias-pendientes', false))
                        <a href="{{ url('mis-aprobaciones') }}?fuente=transferencia" class="btn btn-warning btn-sm mr-1" title="Transferencias pendientes de recepci&oacute;n">
                            <i class="fa fa-inbox"></i> Pendientes TRA
                        </a>
                    @endif
                    <a href="{{ route($ruta_index_movimientostock ?? 'movimientostock') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{ route($ruta_guardar_movimientostock ?? 'guardar_movimientostock') }}" id="formgeneral" class="form-horizontal form--label-right" method="POST" autocomplete="off"
                data-preview-url="{{ route('preview_asiento_movimientostock_nuevo') }}"
                data-tiene-asiento-grabado="0">
                @csrf
                @if (! empty($modo_surmar))
                    <input type="hidden" name="modo_surmar" value="1">
                @endif
                <div class="card-body">
                    @php $datos = ["funcion" => "crear"]; @endphp
                    @include('stock.movimientostock.form', $datos)
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-6">
							<button type="submit" onclick="subm()" class="btn btn-success">Guardar</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.proceso-overlay-pedido')
@include('includes.admin.modalconsultausuario')
@endsection
