@if (($funcion ?? '') === 'crear' && empty($flGeneraNotaDeCredito) && empty($flGeneraNotaDeDebito) && empty($modoNc))
<div class="modal fade" id="modalFacturaCopiarItems" tabindex="-1" role="dialog" aria-labelledby="modalFacturaCopiarItemsLabel" aria-hidden="true">
	<div class="modal-dialog modal-xl" role="document" style="max-width:96%;">
		<div class="modal-content">
			<div class="modal-header py-2">
				<h5 class="modal-title" id="modalFacturaCopiarItemsLabel">Copiar art&iacute;culos de otro comprobante</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body">
				<div class="row">
					<div class="col-lg-6 mb-2">
						<div class="input-group input-group-sm mb-1">
							<input type="text" id="factura_copiar_items_buscar" class="form-control" placeholder="Comprobante, n&uacute;mero o cliente" autocomplete="off">
							<div class="input-group-append">
								<button type="button" class="btn btn-primary" id="factura_copiar_items_buscar_btn" title="Buscar"><i class="fa fa-search"></i></button>
							</div>
						</div>
						<div class="custom-control custom-checkbox small mb-2">
							<input type="checkbox" class="custom-control-input" id="factura_copiar_items_solo_cliente">
							<label class="custom-control-label" for="factura_copiar_items_solo_cliente">Solo del cliente de esta factura</label>
						</div>
						<div class="table-responsive" style="max-height: 420px;">
							<table class="table table-sm table-bordered table-hover mb-0 small">
								<thead style="background:#85C1E9;color:#17202A;">
									<tr>
										<th class="text-nowrap">Comprobante</th>
										<th class="text-nowrap">Fecha</th>
										<th>Cliente</th>
										<th class="text-right text-nowrap" title="Cantidad de renglones con art&iacute;culo">Cant. renglones</th>
									</tr>
								</thead>
								<tbody id="factura-copiar-items-tbody">
									<tr><td colspan="4" class="text-muted">Cargando&hellip;</td></tr>
								</tbody>
							</table>
						</div>
					</div>
					<div class="col-lg-6">
						<div id="factura-copiar-items-cabecera" class="small font-weight-bold mb-1">Eleg&iacute; un comprobante para ver sus art&iacute;culos.</div>
						<div class="table-responsive" style="max-height: 420px;">
							<table class="table table-sm table-bordered mb-0 small">
								<thead style="background:#85C1E9;color:#17202A;">
									<tr>
										<th style="width:30px;"><input type="checkbox" id="factura_copiar_items_todos" checked title="Marcar / desmarcar todos"></th>
										<th>SKU</th>
										<th>Art&iacute;culo</th>
										<th class="text-right">Cantidad</th>
										<th class="text-right">Precio</th>
										<th class="text-right">Desc. %</th>
									</tr>
								</thead>
								<tbody id="factura-copiar-items-preview">
									<tr><td colspan="6" class="text-muted">&mdash;</td></tr>
								</tbody>
							</table>
						</div>
						<p class="small text-muted mt-2 mb-0" id="factura-copiar-items-ayuda"></p>
					</div>
				</div>
			</div>
			<div class="modal-footer py-2">
				<div class="custom-control custom-checkbox mr-auto small">
					<input type="checkbox" class="custom-control-input" id="factura_copiar_items_reemplazar">
					<label class="custom-control-label" for="factura_copiar_items_reemplazar">Reemplazar los renglones ya cargados</label>
				</div>
				<button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
				<button type="button" class="btn btn-primary btn-sm" id="factura_copiar_items_aplicar" disabled><i class="fa fa-check"></i> Aplicar</button>
			</div>
		</div>
	</div>
</div>
@endif
