<template id="template-renglon-cuenta">
    <tr class="item-cuenta">
        <td>
            <div class="form-group row" id="cuenta">
                <input type="hidden" name="cuentacaja[]" class="form-control iicuenta" readonly value="1" />
                <input type="hidden" class="cuentacaja_id" name="cuentacaja_ids[]" value="" >
                <input type="hidden" class="cuentacaja_id_previa" name="cuentacaja_id_previa[]" value="" >
                <button type="button" title="Consulta cuentas (F1)" style="padding:1;" class="btn-accion-tabla consultacuentacaja tooltipsC">
                        <i class="fa fa-search text-primary"></i>
                </button>
                <input type="text" style="WIDTH: 100px;HEIGHT: 38px" class="codigo form-control" name="codigos[]" value="" title="C&oacute;digo: Enter valida; vac&iacute;o borra la l&iacute;nea; F1 consulta" autocomplete="off">
                <input type="hidden" class="codigo_previo" name="codigo_previos[]" value="" >
            </div>
        </td>							
        <td>
            <input type="text" style="WIDTH: 250px; HEIGHT: 38px" class="nombre form-control" name="nombres[]" value="" readonly >
        </td>
        <td>
            <input type="hidden" class="moneda_id_cuenta" name="moneda_ids[]" value="">
            <select data-placeholder="Moneda" class="moneda form-control" disabled data-fouc>
                <option value="">-- Seleccionar --</option>
                @foreach($moneda_query as $key => $value)
                    <option value="{{ $value->id }}">{{ $value->abreviatura }}</option>    
                @endforeach
            </select>
        </td>
        <td>
            <input type="text" inputmode="decimal" name="montos[]" class="form-control text-right monto" data-decimales="6" value="" autocomplete="off">
        </td>
        <td>
            <input type="text" inputmode="decimal" name="cotizaciones[]" class="form-control text-right cotizacion" value="0" autocomplete="off">
        </td>
        <td>
            <input type="text" name="observaciones[]" class="form-control observacion" value="">
        </td>
        <td>
            <button style="width: 7%;" type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_cuenta tooltipsC">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>