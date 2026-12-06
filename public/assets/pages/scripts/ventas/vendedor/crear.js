$(function () {
    $('#agrega_renglon_vendedorasociado').on('click', agregaRenglon);
    $(document).on('click', '.eliminar_vendedorasociado', borraRenglon);

    $('#tabs-vendedor a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
        if ($(e.target).attr('href') === '#tab-asociados') {
            if ($('.item-vendedor-asociado').length === 0) {
                agregaRenglon(e.originalEvent || e);
            }
        }
    });

    activa_eventos(true);
});

function agregaRenglon(event) {
    if (event && event.preventDefault) {
        event.preventDefault();
    }
    var renglon = $('#template-renglon-vendedor-asociado').html();

    $("#tbody-vendedor-asociado-table").append(renglon);

    activa_eventos(false);

    $('#vendedor-asociado-table').find('tr').last().find('.codigovendedor').focus();
}

function borraRenglon(event) {
    event.preventDefault();
    $(this).parents('tr').remove();
}

function activa_eventos(flInicio) {
    if (!flInicio) {
        desactiva_eventos_consulta_vendedor();
        $(document).off('click', '.eliminar_vendedorasociado');
        $('.codigovendedor').off('change.vendedorAsociadoDup');
    }

    activa_eventos_consultavendedor();

    $(document).on('click', '.eliminar_vendedorasociado', borraRenglon);

    $(".codigovendedor").off('change.vendedorAsociadoDup').on('change.vendedorAsociadoDup', function () {
        setTimeout(() => {
            let codigovendedor = $(this).parents("tr").find('.codigovendedor').val();
            let ptrActual = this;

            $("#tbody-vendedor-asociado-table .codigovendedor").each(function () {
                let codigoVendedorTabla = $(this).val();

                if (codigoVendedorTabla == codigovendedor && this != ptrActual && codigoVendedorTabla !== '') {
                    alert("Vendedor ya cargado");

                    $(ptrActual).parents("tr").find('.codigovendedor').val('');
                    $(ptrActual).parents("tr").find('.nombrevendedor').val('');
                    $(ptrActual).parents("tr").find('.vendedor_id').val('');
                }
            });
        }, 300);
    });
}

function enviaFormulario() {
    $('#form-general').submit();
}
