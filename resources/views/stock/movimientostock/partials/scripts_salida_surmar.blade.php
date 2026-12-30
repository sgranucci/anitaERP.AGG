<script>
window.MS_SURMAR_SALIDA = {
    urlSalida: @json(route('buscar_salida', ['programa' => \App\Support\Configuracion\SeteoSalidaProgramaSupport::STOCK_ETIQUETA_SURMAR_MOVIMIENTO])),
    urlImprimir: @json(route('movimientostock_imprimir_etiquetas_surmar')),
    token: @json(csrf_token())
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/movimientostock/surmar_salida.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/movimientostock/surmar_salida.js')) ?: time() }}" type="text/javascript"></script>
