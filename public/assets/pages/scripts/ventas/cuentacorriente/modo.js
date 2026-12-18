$(function () {
    const modoCuentaCorriente = 'cuenta_corriente';
    const modoDeuda = 'deuda';
    const $form = $('#form-cuentacorriente-filtros');
    const $modoInput = $('#modo_vista');
    const $switch = $('#switch-modo-vista');
    const $label = $('#label-modo-vista');

    function actualizarEtiquetaModo() {
        if ($switch.is(':checked')) {
            $label.text('Deuda (facturas impagas)');
            $modoInput.val(modoDeuda);
        } else {
            $label.text('Cuenta corriente (Debe / Haber)');
            $modoInput.val(modoCuentaCorriente);
        }
    }

    actualizarEtiquetaModo();

    $switch.on('change', function () {
        actualizarEtiquetaModo();
        $form.trigger('submit');
    });

    $('#switch-cheques-cartera').on('change', function () {
        $form.trigger('submit');
    });
});
