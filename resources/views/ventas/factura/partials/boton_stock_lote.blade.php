@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli() && empty($flGeneraNotaDeCredito) && empty($flGeneraNotaDeDebito) && empty($modoNc))
<button type="button" title="Lote de stock y curva" class="btn-accion-tabla factura-abrir-stock-lote tooltipsC">
	<i class="fa fa-cubes"></i>
</button>
@endif
