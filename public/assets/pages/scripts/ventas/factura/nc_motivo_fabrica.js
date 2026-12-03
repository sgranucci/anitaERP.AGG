/**
 * Motivo de devolución en NC de mostrador (flag nc_motivo_devolucion_fabrica).
 * Si el motivo fija depósito, precarga y bloquea el campo; si no, deja el del formulario.
 */
(function (window, $) {
    'use strict';

    var depositoFormBackup = null;

    function esFerliNcMotivoActivo() {
        return !!document.getElementById('nc-motivo-fabrica-wrap');
    }

    function esNotaCredito() {
        if (typeof window.facturaTipoEsNotaCreditoMostrador === 'function') {
            return !!window.facturaTipoEsNotaCreditoMostrador();
        }
        var proceso = ($('#formgeneral').attr('data-factura-proceso') || '').toLowerCase();
        return proceso === 'nc';
    }

    function guardarDepositoFormulario() {
        var $campo = $('.tm-deposito-campo').first();
        if (!$campo.length) {
            return;
        }
        depositoFormBackup = {
            id: String($campo.find('.deposito_id').val() || $('#deposito_id').val() || ''),
            codigo: String($campo.find('.codigodeposito').val() || ''),
            nombre: String($campo.find('.descripciondeposito').val() || '')
        };
    }

    function setDepositoCampo(id, codigo, nombre, bloquear) {
        var $campo = $('.tm-deposito-campo').first();
        if (!$campo.length) {
            return;
        }
        var $hidden = $campo.find('.deposito_id');
        if (!$hidden.length && $('#deposito_id').length) {
            $hidden = $('#deposito_id');
        }
        $hidden.val(id || '');
        $campo.find('.codigodeposito').val(codigo || '');
        $campo.find('.descripciondeposito').val(nombre || '');
        $campo.find('.codigodeposito, .consultadeposito').prop('readonly', !!bloquear).prop('disabled', !!bloquear);
        if (bloquear) {
            $campo.find('.consultadeposito').addClass('disabled').css('pointer-events', 'none');
        } else {
            $campo.find('.consultadeposito').removeClass('disabled').css('pointer-events', '');
        }
    }

    function restaurarDepositoFormulario() {
        if (!depositoFormBackup) {
            setDepositoCampo('', '', '', false);
            return;
        }
        setDepositoCampo(
            depositoFormBackup.id,
            depositoFormBackup.codigo,
            depositoFormBackup.nombre,
            false
        );
    }

    function opcionMotivoSeleccionada() {
        var $opt = $('#motivo_devolucion_id option:selected');
        if (!$opt.length || !$opt.val()) {
            return null;
        }
        var depId = parseInt(String($opt.attr('data-deposito-id') || '0'), 10) || 0;
        return {
            id: parseInt(String($opt.val()), 10) || 0,
            vuelve_stock: String($opt.attr('data-vuelve-stock') || '1') === '1',
            deposito_id: depId > 0 ? depId : null,
            deposito_codigo: String($opt.attr('data-deposito-codigo') || ''),
            deposito_nombre: String($opt.attr('data-deposito-nombre') || '')
        };
    }

    function aplicarMotivoSobreDeposito() {
        if (!esFerliNcMotivoActivo() || !esNotaCredito()) {
            return;
        }
        var motivo = opcionMotivoSeleccionada();
        if (!motivo) {
            restaurarDepositoFormulario();
            return;
        }
        if (motivo.deposito_id) {
            if (!depositoFormBackup) {
                guardarDepositoFormulario();
            }
            setDepositoCampo(
                motivo.deposito_id,
                motivo.deposito_codigo,
                motivo.deposito_nombre,
                true
            );
            return;
        }
        restaurarDepositoFormulario();
    }

    function actualizarVisibilidadMotivoNc() {
        var $wrap = $('#nc-motivo-fabrica-wrap');
        if (!$wrap.length) {
            return;
        }
        var mostrar = esNotaCredito();
        $wrap.toggleClass('d-none', !mostrar);
        $('#motivo_devolucion_id').prop('required', !!mostrar);
        if (!mostrar) {
            restaurarDepositoFormulario();
            return;
        }
        if (!depositoFormBackup) {
            guardarDepositoFormulario();
        }
        aplicarMotivoSobreDeposito();
    }

    window.validarMotivoNcFabricaAntesSubmit = function () {
        if (!esFerliNcMotivoActivo() || !esNotaCredito()) {
            return true;
        }
        var id = parseInt(String($('#motivo_devolucion_id').val() || '0'), 10) || 0;
        if (id <= 0) {
            alert('Elegí el motivo de devolución.');
            $('#motivo_devolucion_id').focus();
            return false;
        }
        return true;
    };

    $(function () {
        if (!esFerliNcMotivoActivo()) {
            return;
        }
        guardarDepositoFormulario();
        $(document).on('change', '#tipotransaccion_id', actualizarVisibilidadMotivoNc);
        $(document).on('change', '#motivo_devolucion_id', aplicarMotivoSobreDeposito);
        actualizarVisibilidadMotivoNc();
    });
})(window, jQuery);
