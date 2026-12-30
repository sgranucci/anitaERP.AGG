(function ($, window) {
    'use strict';

    var cfg = null;
    var totalObjetivo = 0;
    var pendienteEmitir = false;
    var conservarPayloadAlCerrar = false;
    var emisionConfirmada = false;
    var TOL = 0.02; // Lo reemplaza la tolerancia configurada de la empresa.

    function carpeta() {
        return (typeof carpetaBase !== 'undefined' && carpetaBase) ? carpetaBase : '';
    }

    function fmt(n) {
        return '$ ' + (Number(n) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function empresaId() {
        return parseInt($('#empresa_id').val() || '0', 10) || 0;
    }

    function condicionventaId() {
        return parseInt($('#condicionventa_id').val() || '0', 10) || 0;
    }

    function parseImporteAr(raw) {
        var s = String(raw || '').trim();
        if (!s) {
            return 0;
        }
        // 1.234,56 → 1234.56 ; también acepta 1234.56
        if (s.indexOf(',') >= 0) {
            s = s.replace(/\./g, '').replace(',', '.');
        }
        var n = parseFloat(s.replace(/[^\d.-]/g, ''));
        return isNaN(n) ? 0 : Math.abs(n);
    }

    function totalFacturaDesdePantalla() {
        var total = 0;
        $('#total-factura-table tr').each(function () {
            var concepto = String($(this).find('.conceptototal').val() || $(this).find('.conceptototal').text() || '').toUpperCase();
            if (concepto.indexOf('TOTAL') >= 0 && concepto.indexOf('SUB') < 0) {
                total = parseImporteAr($(this).find('.importetotal').val() || $(this).find('.importetotal').text());
            }
        });
        if (total > 0) {
            return total;
        }
        var candidatos = ['#totalfinal', '#total_factura', '#totalcomprobante', '[name="total"]'];
        for (var i = 0; i < candidatos.length; i++) {
            var $el = $(candidatos[i]);
            if ($el.length) {
                var v = parseImporteAr($el.val() || $el.text());
                if (v > 0) {
                    return v;
                }
            }
        }
        return 0;
    }

    var ptrCuentaFm = null;

    function cargarConfig(done) {
        $.get(carpeta() + '/ventas/factura/api/cobranza-contado-config', {
            empresa_id: empresaId(),
            puntoventa_id: $('#puntoventa_id').val() || '',
            condicionventa_id: condicionventaId(),
        })
            .done(function (data) {
                cfg = data || {};
                var tol = parseFloat(cfg.tolerancia_redondeo);
                if (!isNaN(tol) && tol >= 0) {
                    TOL = tol;
                    $('#fm-ayuda-redondeo').text(tol > 0
                        ? 'Se admite un redondeo de hasta ' + fmt(tol) + ', que se ajusta en el medio de cobro.'
                        : 'Confirmar solo si cobrado = total.');
                }
                window.FACTURACION_MOSTRADOR = window.FACTURACION_MOSTRADOR || {};
                window.FACTURACION_MOSTRADOR.empresaId = cfg.empresa_id || empresaId();
                window.FACTURACION_MOSTRADOR.usocuentacajaId = cfg.usocuentacaja_id || 0;
                actualizarBotonEmitir();
                if (typeof done === 'function') {
                    done(cfg);
                }
            })
            .fail(function () {
                cfg = { habilitada: false, abre_modal: false, cuentas: [] };
                actualizarBotonEmitir();
                if (typeof done === 'function') {
                    done(cfg);
                }
            });
    }

    function debeAbrirModal() {
        if (String($('#formgeneral').attr('data-factura-proceso') || '') !== 'factura') {
            return false;
        }
        var abreFlag = String($('#condicionventa_id').attr('data-abre-cobranza') || '0') === '1';
        if (!cfg || !cfg.habilitada || !abreFlag) {
            return false;
        }
        return true;
    }

    function actualizarBotonEmitir() {
        var $btn = $('#btn-guardar-factura-mostrador');
        var $aviso = $('#fm-aviso-pasa-cobranza');
        if (!$btn.length) {
            return;
        }
        var pasaCobranza = debeAbrirModal();
        var $icon = $btn.find('.js-fm-btn-icon');
        var $texto = $btn.find('.js-fm-btn-texto');
        if (pasaCobranza) {
            $btn.removeClass('btn-success').addClass('btn-primary')
                .attr('data-modo-guardar', '0')
                .attr('title', 'Abre la cobranza al contado; la factura se emite al confirmar el cobro');
            $icon.removeClass('fa-save').addClass('fa-cash-register');
            $texto.text('Continuar a cobranza');
            $aviso.removeClass('d-none');
        } else {
            $btn.removeClass('btn-primary').addClass('btn-success')
                .attr('data-modo-guardar', '1')
                .attr('title', 'Guardar / emitir el comprobante');
            $icon.removeClass('fa-cash-register').addClass('fa-save');
            $texto.text('Guardar');
            $aviso.addClass('d-none');
        }
    }

    function sumaCuentas() {
        var t = 0;
        $('#fm-tbody-cuenta-table tr.item-cuenta-fm').each(function () {
            t += parseFloat($(this).find('.monto').val()) || 0;
        });
        return t;
    }

    function sumaCheques() {
        var t = 0;
        $('#fm-tbody-cheque-table tr.item-cheque-fm').each(function () {
            t += parseFloat($(this).find('.montocheque').val()) || 0;
        });
        return t;
    }

    function restante() {
        return Math.round((totalObjetivo - sumaCuentas() - sumaCheques()) * 100) / 100;
    }

    // El redondeo se absorbe en un medio de caja; los cheques conservan su importe.
    function cierraCobranza() {
        var rest = restante();
        var cuentas = sumaCuentas();
        if (rest === 0) {
            return true;
        }
        if (!(cuentas > 0)) {
            return Math.abs(rest) <= Math.min(TOL, 0.02);
        }
        return Math.abs(rest) <= TOL && Math.round((cuentas + rest) * 100) > 0;
    }

    function actualizarResumen() {
        var cobrado = sumaCuentas() + sumaCheques();
        var rest = restante();
        var cierra = cierraCobranza();
        var cls = cierra ? 'fm-ok' : 'fm-faltante';
        var detalle = cierra && rest !== 0 ? 'Redondeo ' + fmt(rest) : 'Restante ' + fmt(rest);
        $('#fm-totales-cobranza').html(
            '<span class="' + cls + '">Cobrado ' + fmt(cobrado) + ' · ' + detalle + '</span>'
        );
        $('#fm-cobrar-medios').prop('disabled', !cierra);
    }

    function renderMediosRapidos() {
        var $wrap = $('#fm-medios-rapidos').empty();
        var cuentas = (cfg && cfg.cuentas) || [];
        cuentas.forEach(function (c) {
            var nombre = String(c.nombre || c.etiqueta || '').trim();
            var $btn = $('<button type="button" class="fm-medio-btn"/>')
                .attr('data-id', c.id)
                .attr('data-codigo', c.codigo)
                .attr('data-nombre', c.nombre)
                .attr('data-moneda', c.moneda_id || 1)
                .attr('data-efectivo', c.es_efectivo ? '1' : '0')
                .attr('title', nombre + (c.codigo ? ' (' + c.codigo + ')' : ''))
                .html(
                    '<span class="fm-medio-icon"><i class="' + (c.icono || 'fa fa-cash-register') + ' ' + (c.color || '') + '"></i></span>' +
                    '<span class="fm-medio-etiq">' + nombre + '</span>' +
                    '<span class="fm-medio-cod">' + (c.codigo || '') + '</span>'
                );
            $wrap.append($btn);
        });
    }

    function agregaRenglonCuenta(prefill) {
        var html = $('#fm-template-renglon-cuenta').html();
        var $tr = $(html);
        $('#fm-tbody-cuenta-table').append($tr);
        if (prefill) {
            $tr.find('.cuentacaja_id').val(prefill.id || '');
            $tr.find('.codigo').val(prefill.codigo || '');
            $tr.find('.nombre').val(prefill.nombre || '');
            $tr.find('.moneda_id').val(prefill.moneda_id || 1);
            if (prefill.monto != null) {
                $tr.find('.monto').val(prefill.monto);
            }
        }
        actualizarResumen();
        return $tr;
    }

    function agregaRenglonCheque() {
        var html = $('#fm-template-renglon-cheque').html();
        var $tr = $(html);
        var hoy = new Date().toISOString().slice(0, 10);
        $tr.find('.fechapago').val(hoy);
        var rest = restante();
        if (rest > 0) {
            $tr.find('.montocheque').val(rest.toFixed(2));
        }
        $('#fm-tbody-cheque-table').append($tr);
        if (typeof window.activa_eventos_consultabanco === 'function') {
            window.activa_eventos_consultabanco();
        }
        actualizarResumen();
        window.setTimeout(function () {
            var el = $tr.find('.fechapago').get(0);
            if (el) {
                try {
                    el.focus({ preventScroll: false });
                } catch (e) {
                    el.focus();
                }
                if (typeof el.select === 'function') {
                    el.select();
                }
            }
        }, 0);
        return $tr;
    }

    function limpiarModal() {
        $('#fm-tbody-cuenta-table').empty();
        $('#fm-tbody-cheque-table').empty();
        actualizarResumen();
    }

    function cancelarCobranzaSinGrabar() {
        pendienteEmitir = false;
        conservarPayloadAlCerrar = false;
        $('#formgeneral').find('.js-fm-cobranza-payload').remove();
        limpiarModal();
        $('#fm-modal-cobrar').modal('hide');
    }

    function abrirModal() {
        totalObjetivo = totalFacturaDesdePantalla();
        if (!(totalObjetivo > 0)) {
            alert('No se pudo determinar el total de la factura para cobrar.');
            return false;
        }
        $('#fm-cobro-total').text(fmt(totalObjetivo));
        $('#fm-cobro-cliente').text($('#nombrecliente').val() || $('#nombre').val() || 'Cliente');
        $('#fm-cobro-condicion').text($('#condicionventa_id_nombre').val() || $('#nombrecondicionventa').val() || '');
        renderMediosRapidos();
        limpiarModal();
        $('#fm-modal-cobrar').modal('show');
        return true;
    }

    function recolectarMedios() {
        var medios = [];
        $('#fm-tbody-cuenta-table tr.item-cuenta-fm').each(function () {
            var id = parseInt($(this).find('.cuentacaja_id').val() || '0', 10) || 0;
            var monto = parseFloat($(this).find('.monto').val()) || 0;
            var moneda = parseInt($(this).find('.moneda_id').val() || '1', 10) || 1;
            if (id > 0 && monto > 0) {
                medios.push({
                    cuentacaja_id: id,
                    moneda_id: moneda,
                    monto: monto,
                    cotizacion: 1,
                    observacion: 'Mostrador',
                });
            }
        });
        return medios;
    }

    function recolectarCheques() {
        var out = {
            cheque_ids: [],
            fechapagos: [],
            banco_ids: [],
            numerocheques: [],
            negociables: [],
            cotizacioncheques: [],
            sucursalpagos: [],
            cuentalibradoras: [],
            monedacheque_ids: [],
            montocheques: [],
        };
        $('#fm-tbody-cheque-table tr.item-cheque-fm').each(function () {
            var monto = parseFloat($(this).find('.montocheque').val()) || 0;
            if (monto <= 0) {
                return;
            }
            out.cheque_ids.push('');
            out.fechapagos.push($(this).find('.fechapago').val() || '');
            out.banco_ids.push($(this).find('.banco_id').val() || '');
            out.numerocheques.push($(this).find('.numerocheque').val() || '');
            out.negociables.push($(this).find('.negociable').val() || 'N');
            out.cotizacioncheques.push($(this).find('.cotizacioncheque').val() || 1);
            out.sucursalpagos.push($(this).find('.sucursalpago').val() || '');
            out.cuentalibradoras.push($(this).find('.cuentalibradora').val() || '');
            out.monedacheque_ids.push($(this).find('.monedacheque_id').val() || 1);
            out.montocheques.push(monto);
        });
        return out;
    }

    function anexarAlFormularioYEmitir() {
        var medios = recolectarMedios();
        var cheques = recolectarCheques();
        if (medios.length === 0 && cheques.montocheques.length === 0) {
            alert('Indique al menos un medio de cobro o un cheque.');
            return;
        }
        if (!cierraCobranza()) {
            alert('El total cobrado debe coincidir con el total de la factura (redondeo máximo ' + fmt(TOL) + ').');
            return;
        }

        var $form = $('#formgeneral');
        $form.find('.js-fm-cobranza-payload').remove();
        $('<input type="hidden" class="js-fm-cobranza-payload" name="medios_pago">')
            .val(JSON.stringify(medios))
            .appendTo($form);
        Object.keys(cheques).forEach(function (k) {
            (cheques[k] || []).forEach(function (v) {
                $('<input type="hidden" class="js-fm-cobranza-payload">')
                    .attr('name', k + '[]')
                    .val(v)
                    .appendTo($form);
            });
        });

        conservarPayloadAlCerrar = true;
        pendienteEmitir = false;
        emisionConfirmada = true;
        $('#fm-modal-cobrar').modal('hide');
        if (typeof window.enviarComprobanteFacturaMostradorAjax === 'function') {
            window.enviarComprobanteFacturaMostradorAjax();
        }
    }

    /**
     * Hook desde crear.js. false = se abre el modal y se corta la emisión.
     * El botón «Continuar a cobranza» siempre abre el modal. Solo «Facturar y cobrar»
     * marca emisionConfirmada y deja pasar el POST.
     */
    function antesDeEmitir() {
        if (!debeAbrirModal()) {
            return true;
        }
        pendienteEmitir = true;
        $('#formgeneral').find('.js-fm-cobranza-payload').remove();
        if (!abrirModal()) {
            pendienteEmitir = false;
            return false;
        }
        return false;
    }

    function consumirEmisionConfirmada() {
        if (!emisionConfirmada) {
            return false;
        }
        emisionConfirmada = false;
        return true;
    }

    function anularEmisionConfirmada() {
        emisionConfirmada = false;
    }

    function apilarModalConsultaSobreCobranza(selector) {
        if (!$('#fm-modal-cobrar').hasClass('show')) {
            return;
        }
        var $hijo = $(selector);
        if (!$hijo.length) {
            return;
        }
        var zParent = parseInt($('#fm-modal-cobrar').css('z-index'), 10) || 1050;
        $hijo.css('z-index', zParent + 20);
        window.setTimeout(function () {
            $('.modal-backdrop').last().css('z-index', zParent + 10);
        }, 0);
    }

    function alCerrarModalConsultaSobreCobranza(selector) {
        $(selector).css('z-index', '');
        if ($('#fm-modal-cobrar').hasClass('show')) {
            $('body').addClass('modal-open');
        }
    }

    function bindUi() {
        $('#consultabancoModal, #consultacuentacajaModal')
            .off('shown.bs.modal.fmApilar hidden.bs.modal.fmApilar')
            .on('shown.bs.modal.fmApilar', function () {
                apilarModalConsultaSobreCobranza('#' + this.id);
            })
            .on('hidden.bs.modal.fmApilar', function () {
                alCerrarModalConsultaSobreCobranza('#' + this.id);
            });

        $(document).on('click', '#fm-medios-rapidos .fm-medio-btn', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');
            var nombre = $(this).data('nombre');
            var moneda = $(this).data('moneda') || 1;
            var esEfectivo = String($(this).data('efectivo')) === '1';
            var rest = restante();
            var monto = rest > 0 ? rest : 0;
            agregaRenglonCuenta({
                id: id,
                codigo: codigo,
                nombre: nombre,
                moneda_id: moneda,
                monto: monto > 0 ? monto.toFixed(2) : '',
            });
            if (esEfectivo) {
                actualizarResumen();
            }
        });

        $('#fm-agrega-renglon-cuenta').on('click', function () {
            agregaRenglonCuenta(null);
        });
        $('#fm-agrega-renglon-cheque').on('click', function () {
            agregaRenglonCheque();
        });

        $(document).on('click', '.fm-eliminar-cuenta', function () {
            $(this).closest('tr').remove();
            actualizarResumen();
        });
        $(document).on('click', '.fm-eliminar-cheque', function () {
            $(this).closest('tr').remove();
            actualizarResumen();
        });
        $(document).on('input change', '#fm-modal-cobrar .monto, #fm-modal-cobrar .montocheque', actualizarResumen);

        $(document).on('click', '#fm-cuenta-table .consultacuentacaja', function (e) {
            e.preventDefault();
            ptrCuentaFm = $(this).closest('tr');
            // Forzar filter uso Mostrador en la consulta compartida.
            window.FACTURACION_LOCAL = {
                empresaId: (cfg && cfg.empresa_id) || empresaId(),
                usocuentacajaLocalId: (cfg && cfg.usocuentacaja_id) || 0,
            };
            $('#consultacuentacaja').val('');
            $('#consultacuentacajaModal').modal('show');
        });

        $(document).on('click', '.eligeconsultacuentacaja', function () {
            if (!$('#fm-modal-cobrar').hasClass('show') || !ptrCuentaFm || !ptrCuentaFm.length) {
                return;
            }
            var $src = $(this).closest('tr');
            var id = $src.children().first().text().trim() || $src.find('.cuentacaja_id').text().trim();
            var codigo = $src.find('.codigo').text().trim();
            var nombre = $src.find('.nombre').text().trim();
            var moneda = $src.find('.moneda_id').text().trim() || '1';
            ptrCuentaFm.find('.cuentacaja_id').val(id);
            ptrCuentaFm.find('.codigo').val(codigo);
            ptrCuentaFm.find('.nombre').val(nombre);
            ptrCuentaFm.find('.moneda_id').val(moneda);
            var rest = restante();
            if (rest > 0 && !(parseFloat(ptrCuentaFm.find('.monto').val()) > 0)) {
                ptrCuentaFm.find('.monto').val(rest.toFixed(2));
            }
            actualizarResumen();
        });

        $('#fm-cobrar-medios').on('click', anexarAlFormularioYEmitir);

        $('#fm-volver-factura').on('click', function () {
            cancelarCobranzaSinGrabar();
        });

        $('#fm-modal-cobrar')
            .off('hidden.bs.modal.fmVolver')
            .on('hidden.bs.modal.fmVolver', function () {
                pendienteEmitir = false;
                if (!conservarPayloadAlCerrar) {
                    $('#formgeneral').find('.js-fm-cobranza-payload').remove();
                    limpiarModal();
                }
                conservarPayloadAlCerrar = false;
            });

        $(document).on('change', '#condicionventa_id', function () {
            cargarConfig();
            actualizarBotonEmitir();
        });
        $(document).on('change', '#puntoventa_id, #empresa_id', function () {
            cargarConfig();
        });
    }

    window.FacturaCobranzaContado = {
        cargarConfig: cargarConfig,
        debeAbrirModal: debeAbrirModal,
        abrirModal: abrirModal,
        antesDeEmitir: antesDeEmitir,
        actualizarBotonEmitir: actualizarBotonEmitir,
        consumirEmisionConfirmada: consumirEmisionConfirmada,
        anularEmisionConfirmada: anularEmisionConfirmada,
    };

    $(function () {
        bindUi();
        cargarConfig();
        if (typeof window.activa_eventos_consultacondicionventa === 'function') {
            window.activa_eventos_consultacondicionventa();
        }
    });
})(jQuery, window);
