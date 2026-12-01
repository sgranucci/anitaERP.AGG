@if (($funcion ?? 'crear') === 'crear' && empty($flGeneraNotaDeCredito) && empty($flGeneraNotaDeDebito) && empty($modoNc))
<script>
window.FACTURA_COPIAR_ITEMS = {
    listar: @json(route('factura_copiar_items_listar')),
    renglones: @json(route('factura_copiar_items_renglones', ['id' => '__ID__']))
};
</script>
<script src="{{ asset('assets/pages/scripts/ventas/factura/copiar_items.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/copiar_items.js')) ?: time() }}" type="text/javascript"></script>
@endif
