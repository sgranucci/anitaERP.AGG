<template id="template-renglon-vendedor-asociado">
	<tr class="item-vendedor-asociado">
		<td>
			<div class="tm-vendedor-campo d-flex align-items-center flex-wrap">
				<input type="hidden" name="vendedorasociado[]" class="iivendedorasociado" value="" />
				<input type="hidden" class="vendedor_id" name="vendedor_ids[]" value="">
				<input type="hidden" class="vendedor_id_previo" name="vendedor_id_previo[]" value="">
				<button type="button" title="Consulta vendedores (F1)" class="btn-accion-tabla consultavendedor tooltipsC flex-shrink-0">
					<i class="fa fa-search text-primary"></i>
				</button>
				<input type="text" class="form-control form-control-sm codigovendedor ml-1" style="max-width: 110px;"
					name="codigovendedores[]" value="" placeholder="Cód." title="Código Anita. F1 consulta.">
			</div>
		</td>
		<td>
			<input type="text" class="form-control form-control-sm nombrevendedor" name="nombrevendedores[]" value="" readonly>
		</td>
		<td>
			<button type="button" title="Quitar renglón" class="btn-accion-tabla eliminar_vendedorasociado tooltipsC">
				<i class="fa fa-times-circle text-danger"></i>
			</button>
		</td>
	</tr>
</template>
