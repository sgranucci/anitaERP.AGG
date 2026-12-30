@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
@php
	$stockLoteModuloId = \App\Support\Ventas\Ferli\FacturaMostradorStockLoteFerliSupport::MODULO_ABIERTO_ID;
@endphp
<script>
window.FACTURA_STOCK_LOTE = {
	activo: true,
	moduloAbiertoId: @json($stockLoteModuloId),
	consultaLotes: @json(route('consulta_factura_lotes_stock')),
	curvaLote: @json(route('consulta_factura_curva_lote_stock')),
	ambitoDeposito: 'FABRICA'
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/combinacion/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/combinacion/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/factura/stock_lote.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/stock_lote.js')) ?: time() }}" type="text/javascript"></script>
@endif
