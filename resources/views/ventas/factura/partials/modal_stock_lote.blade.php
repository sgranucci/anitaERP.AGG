@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
<style>
	#modalFacturaStockLote .modal-dialog { max-width: 980px; }
	#modalFacturaStockLote .factura-sl-codigo { max-width: 6.5rem; flex: 0 0 6.5rem; }
	#modalFacturaStockLote .factura-sl-lote { max-width: 9rem; flex: 0 0 9rem; }
	#modalFacturaStockLote #factura_sl_tabla_lotes th,
	#modalFacturaStockLote #factura_sl_tabla_lotes td { vertical-align: middle; }
	#modalFacturaStockLote #factura_sl_tabla_talles { table-layout: auto; width: 100%; }
	#modalFacturaStockLote #factura_sl_tabla_talles th,
	#modalFacturaStockLote #factura_sl_tabla_talles td { vertical-align: middle; }
	#modalFacturaStockLote #factura_sl_tabla_talles .factura-sl-curva-lbl {
		width: 6.2rem;
		min-width: 6.2rem;
		font-weight: 600;
		white-space: nowrap;
		background: #f4f6f7;
	}
	#modalFacturaStockLote #factura_sl_tabla_talles .factura-sl-talle-col {
		min-width: 4.8rem;
		width: 4.8rem;
	}
	#modalFacturaStockLote #factura_sl_tabla_talles .sl-cant-talle {
		display: block;
		width: 100%;
		min-width: 4.4rem;
		height: 2.25rem;
		margin: 0 auto;
		padding: .3rem .4rem;
		font-size: 1.05rem;
		font-weight: 600;
	}
</style>
<div class="modal fade" id="modalFacturaStockLote" tabindex="-1" role="dialog" aria-labelledby="modalFacturaStockLoteLabel" aria-hidden="true">
	<div class="modal-dialog modal-xl" role="document">
		<div class="modal-content">
			<div class="modal-header py-2">
				<h5 class="modal-title" id="modalFacturaStockLoteLabel">Stock: combinaci&oacute;n, lote y curva</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body">
				<p class="mb-2 font-weight-bold" id="factura_stock_lote_articulo_txt">Eleg&iacute; primero el art&iacute;culo en el rengl&oacute;n.</p>
				<div class="form-group row mb-2 align-items-center">
					<label class="col-sm-2 control-label text-right pr-2 mb-0">Combinaci&oacute;n</label>
					<div class="col-sm-10">
						<div class="tm-combinacion-campo input-group">
							<input type="hidden" class="combinacion_id" id="factura_sl_combinacion_id" value="">
							<input type="hidden" class="ot-combinacion-todas" value="0">
							<input type="text" class="form-control codigocombinacion factura-sl-codigo" id="factura_sl_combinacion_codigo" placeholder="C&oacute;d." autocomplete="off" title="F1 consulta combinaciones">
							<div class="input-group-append">
								<button type="button" class="btn btn-outline-secondary consultacombinacion" title="Consulta combinaciones (F1)">
									<i class="fa fa-search"></i>
								</button>
							</div>
							<input type="text" class="form-control descripcioncombinacion" id="factura_sl_combinacion_nombre" readonly placeholder="Descripci&oacute;n" tabindex="-1">
						</div>
					</div>
				</div>
				<div class="form-group row mb-2 align-items-center">
					<label class="col-sm-2 control-label text-right pr-2 mb-0" for="factura_sl_lote">Lote / OT</label>
					<div class="col-sm-10">
						<div class="input-group">
							<input type="hidden" id="factura_sl_ordentrabajo_id" value="">
							<input type="hidden" id="factura_sl_deposito_id" value="">
							<input type="hidden" id="factura_sl_modulo_id" value="">
							<input type="text" class="form-control factura-sl-lote" id="factura_sl_lote" placeholder="F1 consulta stock" autocomplete="off" title="F1 consulta lotes con saldo">
							<div class="input-group-append">
								<button type="button" class="btn btn-outline-secondary" id="factura_sl_consulta_lote" title="Consulta lotes de stock (F1)">
									<i class="fa fa-search"></i>
								</button>
							</div>
							<input type="text" class="form-control" id="factura_sl_lote_detalle" readonly placeholder="M&oacute;dulo y dep&oacute;sito" tabindex="-1">
						</div>
					</div>
				</div>
				<p class="small text-muted mb-2" id="factura_sl_deposito_txt"></p>
				<div class="table-responsive mb-3">
					<table class="table table-sm table-bordered mb-0" id="factura_sl_tabla_lotes">
						<thead style="background:#85C1E9;color:#17202A;">
							<tr>
								<th>Lote / OT</th>
								<th>M&oacute;dulo</th>
								<th>Medidas</th>
								<th>Dep&oacute;sito</th>
								<th class="text-right">Saldo</th>
								<th class="text-center" style="width:1%;">Acciones</th>
							</tr>
						</thead>
						<tbody id="factura_sl_tbody_lotes">
							<tr><td colspan="6" class="text-muted">Eleg&iacute; la combinaci&oacute;n para ver el stock de f&aacute;brica.</td></tr>
						</tbody>
					</table>
				</div>
				<div class="table-responsive mb-2">
					<table class="table table-bordered mb-0" id="factura_sl_tabla_talles">
						<thead style="background:#85C1E9;color:#17202A;">
							<tr id="factura_sl_thead_talles">
								<th class="factura-sl-curva-lbl">Talle</th>
								<th class="text-muted">Eleg&iacute; el lote para ver la curva.</th>
							</tr>
						</thead>
						<tbody>
							<tr id="factura_sl_row_saldos">
								<td class="factura-sl-curva-lbl">Saldo</td>
								<td class="text-muted">Eleg&iacute; el lote para ver el saldo.</td>
							</tr>
							<tr id="factura_sl_row_cantidades">
								<td class="factura-sl-curva-lbl">Cantidad</td>
								<td class="text-muted"></td>
							</tr>
						</tbody>
					</table>
				</div>
				<div class="d-flex align-items-center flex-wrap" style="gap:.75rem;">
					<label class="mb-0 font-weight-bold" for="factura_sl_tot_pares">Total pares</label>
					<input type="text" id="factura_sl_tot_pares" class="form-control text-right font-weight-bold" style="width:5.5rem;height:2.25rem;" readonly value="0">
					<small class="text-muted" id="factura_sl_aviso_precio"></small>
				</div>
				<p class="small text-muted mb-0 mt-2">Al confirmar, los talles del mismo precio quedan en un rengl&oacute;n. El stock sale del lote al facturar.</p>
			</div>
			<div class="modal-footer py-2">
				<button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
				<button type="button" class="btn btn-primary btn-sm" id="factura_sl_confirmar">Confirmar</button>
			</div>
		</div>
	</div>
</div>
@include('includes.stock.modalconsultalotesstockpicking')
@endif
