<template id="template-renglon-comprobante">
    <tr class="item-comprobante" data-lado="deuda">
        <td class="text-center align-middle">
            <input name="checkaplicaciones[]" class="checkaplicacion" type="checkbox" autocomplete="off">
            <input type="hidden" class="idcuentacorriente form-control" name="idcuentacorrientes[]" value="" >
            <input type="hidden" class="idventa form-control" name="idventas[]" value="" >
            <input type="hidden" class="descuento_tipo" name="descuento_tipos[]" value="" />
            <input type="hidden" class="descuento_valor" name="descuento_valores[]" value="" />
            <input type="hidden" class="descuento_importe" name="descuento_importes[]" value="" />
            <input type="hidden" class="descuento_venta_origen_id" name="descuento_venta_origen_ids[]" value="" />
            <input type="hidden" class="descuento_cc_origen_id" name="descuento_cc_origen_ids[]" value="" />
            <input type="hidden" class="descuento_leyenda" name="descuento_leyendas[]" value="" />
        </td>
        <td class="cob-col-comprobante">
            <input type="text" class="codigocomprobante form-control" name="codigocomprobantes[]" value="" >
        </td>
        <td class="cob-col-fecha align-middle">
            <input type="hidden" class="fechacomprobante" name="fechacomprobantes[]" value="">
            <span class="cob-fecha-texto"></span>
        </td>
        <td class="cob-col-fecha align-middle">
            <input type="hidden" class="fechavencimientocomprobante" name="fechavencimientocomprobantes[]" value="">
            <span class="cob-fecha-texto"></span>
        </td>
        <td>
            <select name="monedacomprobante_ids[]" data-placeholder="Moneda" class="monedacomprobante form-control" readonly data-fouc>
                <option value="">-- Seleccionar --</option>
                @foreach($moneda_query as $value)
                    <option value="{{ $value->id }}" selected="select">{{ $value->abreviatura }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <input type="number" style="text-align: right;" name="cotizacioncomprobantes[]" class="form-control cotizacioncomprobante" value="0" readonly>
        </td>
        <td>
            <input type="number" style="text-align: right;" name="montocomprobantes[]" class="form-control montocomprobante" value="" readonly>
        </td>
        <td class="cob-col-aplicar">
            <input type="number" name="montoaplicadocomprobantes[]" class="form-control montoaplicadocomprobante cob-monto-aplicar" value="">
        </td>
        <td>
            <input type="number" style="text-align: right;" name="saldocomprobantes[]" class="form-control saldocomprobante" value="" readonly>
        </td>
        <td class="cob-col-acciones align-middle">
            <div class="cob-acciones">
                @if (can('editar-factura', false))
                    <a href="" target="_blank" rel="noopener noreferrer" class="btn-accion-tabla editarfactura tooltipsC" title="Editar factura">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                @if ($puede_descuento_cobranza ?? false)
                    <button type="button" class="btn-accion-tabla tooltipsC btn-descuento-comprobante" title="Descuento (genera NC al confirmar)">
                        <i class="fa fa-percent text-warning"></i>
                    </button>
                @endif
                @if (can('generar-nota-de-credito', false))
                    <a href="" target="_blank" rel="noopener noreferrer" class="btn-accion-tabla generarnotadecredito tooltipsC" title="Generar nota de cr&eacute;dito">
                        <i class="fa fa-undo text-danger"></i>
                    </a>
                @endif
                @if (can('listar-factura', false))
                    <a href="" target="_blank" rel="noopener noreferrer" class="btn-accion-tabla listarfactura tooltipsC" title="Imprimir comprobante">
                        <i class="fa fa-print"></i>
                    </a>
                @endif
            </div>
        </td>
    </tr>
</template>
