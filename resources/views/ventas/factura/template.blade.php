<template id="template-renglon">
	<tr class="item-pedido">
		<td class="factura-col-item">
			<input type="text" name="items[]" class="form-control item" value="1" readonly>
			<input type="hidden" name="listasprecios_id[]" class="form-control listaprecio_id" readonly value="" />
			<input type="hidden" name="monedas_id[]" class="form-control moneda_id" readonly value="" />
			<input type="hidden" name="incluyeimpuestos[]" class="form-control incluyeimpuesto" readonly value="" />
			<input type="hidden" name="ids[]" class="form-control ids" value="" />
			<input type="hidden" name="loteids[]" class="form-control loteids" value="" />
			@include('ventas.factura.partials.ot_pedido_campos', [
				'otIdLinea' => '',
				'pedidoCombinacionIdLinea' => '',
				'otGrupoIndiceLinea' => '',
				'pickingPedidoCombinacionIdLinea' => '',
				'pickingGrupoIndiceLinea' => '',
			])
		</td>
		<td class="factura-col-articulo">
			<div class="factura-sku-campo" id="articulo">
				<input type="hidden" name="articulo[]" class="form-control iiarticulo" readonly value="" />
				<input type="hidden" class="articulo_id" name="articulo_ids[]" value="" >
				<input type="hidden" class="concepto_venta_id" name="concepto_venta_ids[]" value="" >
				<input type="hidden" class="contrato_venta_id" name="contrato_venta_ids[]" value="" >
				<input type="hidden" class="concepto_tag_json" name="concepto_tag_json[]" value="" >
				<input type="hidden" class="concepto_periodo_desde" name="concepto_periodo_desde[]" value="" >
				<input type="hidden" class="concepto_periodo_hasta" name="concepto_periodo_hasta[]" value="" >
				<input type="hidden" class="articulo_id_previo" name="articulo_id_previo[]" value="" >
				<input type="hidden" class="categoria_id" name="categoria_ids[]" value="" >
				<input type="hidden" class="subcategoria_id" name="subcategoria_ids[]" value="" >
				<button type="button" title="Consulta art&iacute;culos (F1)" class="btn-accion-tabla consultaarticulo tooltipsC" data-solo-facturable="1">
						<i class="fa fa-search text-primary"></i>
				</button>
				<button type="button" title="Concepto sin artículo (F1). Después complete el detalle y el precio." class="btn-accion-tabla consultaconceptoventa tooltipsC">
						<i class="fa fa-file-text-o text-info"></i>
				</button>
				<input type="text" class="codigoarticulo codigoarticulolocal form-control" name="codigoarticulos[]" value="" >
				<input type="hidden" class="codigo_previo_articulo" name="codigo_previo_articulos[]" value="" >
			</div>
		</td>		
		<td class="factura-col-detalle">
			<input type="text" class="descripcionarticulo form-control" name="descripcionarticulos[]" value="">
			<textarea name="leyendas_linea[]" class="d-none factura-ta-leyenda-linea" aria-hidden="true"></textarea>
			<div class="factura-leyenda-badge"></div>
			<div class="factura-ot-badge"></div>
		</td>
		<td class="factura-col-iva">
			@include('ventas.factura.partials.select_iva_linea')
		</td>
		<td class="factura-col-cantidad">
			<input type="text" name="cantidades[]" class="form-control cantidad" value="" />
		</td>	
		<td class="factura-col-descuento">
			<input type="text" name="descuentos[]" class="form-control descuento" value="" />
		</td>			
		<td class="factura-col-precio">
			<input type="text" style="text-align: right;" name="precios[]" class="form-control precio{{ ! empty($puedeModificarPrecioFactura) ? ' precio-factura-editable' : '' }}" value="" @if (empty($puedeModificarPrecioFactura) && empty($puedeModificarPrecioNc)) readonly @endif />
		</td>	
        <td class="text-nowrap factura-col-acciones">
			<button type="button" title="Leyenda / comentario de la l&iacute;nea" class="btn-accion-tabla factura-abrir-leyenda-linea tooltipsC">
				<i class="fa fa-align-left"></i>
			</button>
			@include('ventas.factura.partials.boton_ot_pedido')
			@include('ventas.factura.partials.boton_picking_pedido')
			@include('ventas.factura.partials.boton_stock_lote')
			@include('ventas.factura.partials.boton_nc_sin_factura')
			<button type="button" title="Elimina esta l&iacute;nea" class="btn-accion-tabla eliminar tooltipsC">
        		<i class="fa fa-times-circle text-danger"></i>
			</button>
        </td>
	</tr>
</template>
