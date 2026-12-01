@if (($funcion ?? '') === 'crear' && empty($flGeneraNotaDeCredito) && empty($flGeneraNotaDeDebito) && empty($modoNc))
<button type="button" id="factura_copiar_items_abrir" class="btn btn-outline-info btn-sm factura-carga-bloqueable" title="Copiar los art&iacute;culos de otro comprobante">
	<i class="fa fa-clone"></i> Copiar art&iacute;culos de otro comprobante
</button>
@endif
