$(function () {
    var $form = $('#form-comprobante-proveedor');
    var $box = $('#cp-leyenda-sugerencia');
    if (!$form.length || !$box.length) {
        return;
    }

    var url = String($form.attr('data-sugerir-leyenda-oc-url') || '').trim();
    var ocId = parseInt($form.attr('data-ordencompra-id') || '0', 10) || 0;
    var $leyenda = $('#leyenda');
    var $texto = $('#cp-leyenda-sugerencia-texto');
    var $acciones = $('#cp-leyenda-sugerencia-acciones');
    if (!url || ocId <= 0 || !$leyenda.length) {
        return;
    }
    if ($leyenda.prop('readonly') || $leyenda.prop('disabled')) {
        return;
    }
    if ($.trim($leyenda.val() || '') !== '') {
        return;
    }

    var sugerida = '';
    var decidio = false;

    function ocultar() {
        $box.addClass('d-none');
    }

    function mostrarCarga() {
        $texto.text('Armando sugerencia a partir de la OC…');
        $acciones.addClass('d-none');
        $box.removeClass('d-none');
    }

    $leyenda.on('input.cpLeyendaOc', function () {
        if (decidio) {
            return;
        }
        if ($.trim($leyenda.val() || '') !== '') {
            decidio = true;
            ocultar();
        }
    });

    $('#cp-leyenda-sugerencia-incluir').on('click', function () {
        if (!sugerida) {
            return;
        }
        decidio = true;
        $leyenda.val(sugerida);
        ocultar();
        $leyenda.trigger('focus');
    });

    $('#cp-leyenda-sugerencia-dejar').on('click', function () {
        decidio = true;
        ocultar();
        $leyenda.trigger('focus');
    });

    mostrarCarga();

    $.ajax({
        url: url,
        method: 'GET',
        dataType: 'json',
        timeout: 45000,
        data: { ordencompra_id: ocId }
    }).done(function (resp) {
        if (decidio) {
            return;
        }
        sugerida = $.trim((resp && resp.leyenda) ? String(resp.leyenda) : '');
        if (!sugerida) {
            ocultar();
            return;
        }
        $texto.text(sugerida);
        $acciones.removeClass('d-none');
        $box.removeClass('d-none');
    }).fail(function () {
        if (!decidio) {
            ocultar();
        }
    });
});
