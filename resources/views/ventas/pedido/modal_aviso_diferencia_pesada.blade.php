{{-- Aviso de diferencia de pesada: validar o modificar.
     El Bierzo: supera el % de Configuración general → Ventas. Resto (atributo vacío): 2 kg o más. --}}
<div class="modal fade" id="modalAvisoDiferenciaPesada" tabindex="-1" role="dialog"
	data-tolerancia-pct="{{ \App\Support\Configuracion\ParametroSistemaSupport::pedidoPesadaToleranciaPct() }}"
	aria-labelledby="modalAvisoDiferenciaPesadaTitulo" aria-hidden="true" data-backdrop="static" data-keyboard="false">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header bg-warning">
				<h5 class="modal-title" id="modalAvisoDiferenciaPesadaTitulo">
					<i class="fa fa-exclamation-triangle"></i> Diferencia de pesada
				</h5>
				<button type="button" class="close" id="btn-aviso-diferencia-pesada-cerrar" aria-label="Cerrar">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="modal-body">
				<p class="mb-2" id="aviso-diferencia-pesada-texto">
					La pesada difiere de los kilos de la línea.
				</p>
				<dl class="row mb-0 small">
					<dt class="col-sm-5">Artículo</dt>
					<dd class="col-sm-7" id="aviso-diferencia-pesada-articulo">—</dd>
					<dt class="col-sm-5">Kilos pedida</dt>
					<dd class="col-sm-7" id="aviso-diferencia-pesada-kilo">—</dd>
					<dt class="col-sm-5">Pesada cargada</dt>
					<dd class="col-sm-7" id="aviso-diferencia-pesada-pesada">—</dd>
					<dt class="col-sm-5">Diferencia</dt>
					<dd class="col-sm-7 font-weight-bold" id="aviso-diferencia-pesada-diff">—</dd>
				</dl>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" id="btn-aviso-diferencia-pesada-modificar">
					<i class="fa fa-edit"></i> Modificar
				</button>
				<button type="button" class="btn btn-success" id="btn-aviso-diferencia-pesada-validar">
					<i class="fa fa-check"></i> Validar pesada
				</button>
			</div>
		</div>
	</div>
</div>
