<template id="template-renglon-ordenventa-concepto">
    <tr class="item-ordenventa-concepto">
        <td>
            <input type="hidden" name="conceptos[]" class="form-control iiconcepto" readonly value="1" />
            <select name="concepto_ordenventa_ids[]" id="concepto_ordenventa_id" data-placeholder="Concepto" class="form-control required concepto_ordenventa_id" data-fouc required>
                @include('ordenventa.ordenventa.partials.opciones_concepto', [
                    'conceptoSelId' => 0,
                ])
            </select>            
        </td>
        <td>
            <input type="text" class="form-control tipoivaconcepto" readonly value="">
        </td>
        <td>
            <textarea id="detalle" name="detalleconceptos[]" class="form-control required" rows="3" required placeholder="Detalle ..."></textarea>
        </td>
        <td>
            <input type="number" name="cantidadconceptos[]" class="form-control cantidadconcepto" value="1">
        </td>
        <td>
            <input type="number" name="montoconceptos[]" class="form-control montoconcepto" value="">
        </td>        
        <td>
            <button style="width: 7%;" type="button" class="btn-accion-tabla eliminar_ordenventa_concepto tooltipsC">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>