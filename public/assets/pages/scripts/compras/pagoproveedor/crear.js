var cuentacajaxcodigo;
var nombrexcodigo;
var codigoxcodigo;
var totalDebeAsiento = 0;
var totalHaberAsiento = 0;
var idMoneda = [];
var descripcionMoneda = [];
var flModificaAsiento = false;

(function ($) {
    'use strict';

    function ocultarForms() {
        $('.form1, .form2, .form3, .form4, .form5, .form7, .formasientoexterno').hide();
    }

    function armaSelectMoneda(ptrrenglon) {
        var select = $(ptrrenglon).find('.monedaasiento');
        var moneda_id = $(ptrrenglon).find('.monedaasiento_id_previo').val();
        select.empty();
        select.append('<option value="">-- Seleccionar --</option>');
        idMoneda.forEach(function (moneda) {
            if (String(moneda) !== String(moneda_id)) {
                select.append('<option value="' + moneda + '">' + descripcionMoneda[moneda] + '</option>');
            } else {
                select.append('<option value="' + moneda + '" selected>' + descripcionMoneda[moneda] + '</option>');
            }
        });
    }

    function agregaUnRenglon() {
        var renglon = $('#template-renglon-cuenta').html();
        $('#tbody-cuenta-table').append(renglon);
        actualizaRenglonesCuenta();
        $('#tbody-cuenta-table tr:last').find('.codigo').focus();
        activaEventosCuentas(false);
        precargarMontoRestanteEnFila($('#tbody-cuenta-table tr:last'), true);
        flModificaAsiento = true;
    }

    function actualizaRenglonesCuenta() {
        var item = 1;
        $('#tbody-cuenta-table .iicuenta').each(function () {
            $(this).val(item++);
        });
    }

    function filaCuentaPagoproveedorConDatos($tr) {
        if (!$tr || !$tr.length) {
            return false;
        }
        var codigo = String($tr.find('.codigo').val() || '').trim();
        var id = String($tr.find('.cuentacaja_id').val() || '').trim();
        var monto = Math.abs(parseFloat(String($tr.find('.monto').val() || '').replace(',', '.')) || 0);
        return id !== '' || codigo !== '' || monto > 0.000001;
    }

    function totalMediosPagoproveedor() {
        var total = 0;
        $('#tbody-cuenta-table tr').each(function () {
            var $tr = $(this);
            if (!filaCuentaPagoproveedorConDatos($tr)) {
                return;
            }
            total += Math.abs(parseFloat(String($tr.find('.monto').val()).replace(',', '.')) || 0);
        });
        if (typeof sumaMontosChequesIngresoEgreso === 'function') {
            try {
                var extra = sumaMontosChequesIngresoEgreso();
                total += Math.abs(extra.extraHaber || 0) + Math.abs(extra.extraDebe || 0);
            } catch (e) {
                // coef/moneda aún no listos
            }
        }
        return Math.round(total * 100) / 100;
    }

    function sumaMonto() {
        var total = totalMediosPagoproveedor();
        window.ppTotalMedios = total;
        var aplicado = (window.ppResumenDeuda && window.ppResumenDeuda.equiv) ? window.ppResumenDeuda.equiv : 0;
        var dif = Math.round((total - aplicado) * 100) / 100;
        $('.totales-pagoproveedor').html(
            '<div class="col-6 col-md-4 mb-1">' +
            '<div class="border rounded px-2 py-1" style="background:#eaf2f8;">' +
            '<div class="small text-muted text-right">Total medios</div>' +
            '<div class="font-weight-bold text-right text-nowrap">' +
            total.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
            '</div></div></div>' +
            '<div class="col-6 col-md-4 mb-1">' +
            '<div class="border rounded px-2 py-1" style="background:#eaf2f8;">' +
            '<div class="small text-muted text-right">Aplicado deuda</div>' +
            '<div class="font-weight-bold text-right text-nowrap">' +
            aplicado.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
            '</div></div></div>' +
            '<div class="col-6 col-md-4 mb-1">' +
            '<div class="border rounded px-2 py-1" style="background:#eaf2f8;">' +
            '<div class="small text-muted text-right">Dif.</div>' +
            '<div class="font-weight-bold text-right text-nowrap">' +
            dif.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
            '</div></div></div>'
        );
        if (typeof window.pintarResumenDesembolso === 'function') {
            window.pintarResumenDesembolso();
        }
        pintarTotalChequesRecibidos();
    }

    function pintarTotalChequesRecibidos() {
        var $total = $('#pp-total-cheques-recibidos');
        if (!$total.length) {
            return;
        }
        var total = 0;
        var cant = 0;
        $('#tbody-cheque-recibido-table tr.item-cheque-recibido').each(function () {
            var monto = parseFloat(String($(this).find('.montocheque_recibido').val() || '').replace(',', '.')) || 0;
            if (monto <= 0) {
                return;
            }
            total += Math.round(monto * 100) / 100;
            cant++;
        });
        total = Math.round(total * 100) / 100;
        $total.text(total.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        var $cant = $('#pp-total-cheques-recibidos-cant');
        if (cant === 0) {
            $cant.text('');
        } else if (cant === 1) {
            $cant.text('1 cheque');
        } else {
            $cant.text(cant + ' cheques');
        }
    }

    window.sumaMonto = sumaMonto;
    window.totalMediosPagoproveedor = totalMediosPagoproveedor;

    function montoRestanteCaja($trExcluir) {
        var aplicado = (window.ppResumenDeuda && window.ppResumenDeuda.equiv) ? window.ppResumenDeuda.equiv : 0;
        var retenciones = Number(window.ppTotalRetenciones || 0);
        var caja = 0;
        $('#tbody-cuenta-table tr').each(function () {
            if ($trExcluir && this === $trExcluir[0]) {
                return;
            }
            caja += parseFloat($(this).find('.monto').val()) || 0;
        });
        var cheques = 0;
        if (typeof sumaMontosChequesIngresoEgreso === 'function') {
            var extra = sumaMontosChequesIngresoEgreso();
            cheques = (extra.extraHaber || 0) + (extra.extraDebe || 0);
        }
        if ($trExcluir && $trExcluir.closest('#tbody-cheque-emitido-table').length) {
            cheques -= importeChequeEmitidoEnMonedaPago($trExcluir);
        }
        var resto = Math.round((aplicado - retenciones - caja - cheques) * 100) / 100;
        return resto > 0 ? resto : 0;
    }

    function importeChequeEmitidoEnMonedaPago($tr) {
        var monto = parseFloat($tr.find('.montocheque_emitido').val()) || 0;
        if (monto <= 0) {
            return 0;
        }
        var monedaDefault = $('#tbody-cuenta-table').children(':first').find('.moneda').val()
            || $('#moneda_id').val()
            || 1;
        var moneda = $tr.find('.moneda_emitido_id').val();
        var cot = $tr.find('.cotizacioncheque_emitido').val();
        var coef = 1;
        if (typeof calculaCoeficienteMoneda === 'function') {
            coef = calculaCoeficienteMoneda(monedaDefault, moneda, cot) || 1;
        }
        return monto * coef;
    }

    function precargarMontoRestanteEnCheque($tr, forzar) {
        if (!$tr || !$tr.length) {
            return;
        }
        var $monto = $tr.find('.montocheque_emitido');
        if (!$monto.length) {
            return;
        }
        var actual = parseFloat($monto.val()) || 0;
        if (!forzar && actual > 0) {
            return;
        }
        var resto = montoRestanteCaja($tr);
        if (resto > 0) {
            $monto.val(resto.toFixed(2));
            sumaMonto();
        }
    }

    function sugerirMontoChequeDesdeAplicado() {
        var $filas = $('#tbody-cheque-emitido-table tr');
        var $vacia = $filas.filter(function () {
            return !(parseFloat($(this).find('.montocheque_emitido').val()) > 0);
        }).first();
        if ($vacia.length) {
            precargarMontoRestanteEnCheque($vacia, true);
        }
    }

    function precargarMontoRestanteEnFila($tr, forzar) {
        if (!$tr || !$tr.length) {
            return;
        }
        var $monto = $tr.find('.monto');
        if (!$monto.length) {
            return;
        }
        var actual = parseFloat($monto.val()) || 0;
        if (!forzar && actual > 0) {
            return;
        }
        var resto = montoRestanteCaja($tr);
        if (resto > 0) {
            $monto.val(resto.toFixed(2));
            sumaMonto();
        }
    }

    function sugerirMontoCajaDesdeAplicado() {
        var $filas = $('#tbody-cuenta-table tr');
        if (!$filas.length) {
            agregaUnRenglon();
            $filas = $('#tbody-cuenta-table tr');
        }
        var $vacia = $filas.filter(function () {
            return !(parseFloat($(this).find('.monto').val()) > 0);
        }).first();
        if ($vacia.length) {
            precargarMontoRestanteEnFila($vacia, true);
        }
    }

    function enfocarCampoPp(el) {
        if (!el) {
            return;
        }
        setTimeout(function () {
            el.focus();
            if (typeof el.select === 'function' && el.tagName === 'INPUT' && el.type !== 'hidden') {
                el.select();
            }
        }, 0);
    }

    function empresaIdPagoproveedorActual() {
        var v = parseInt(String($('#empresa_id').val() || '0'), 10) || 0;
        if (v > 0) {
            return v;
        }
        return parseInt(String($('input[name="empresa_id"]').first().val() || '0'), 10) || 0;
    }

    /** Al abrir crear/editar: empresa ya elegida → código proveedor; si no → select empresa. */
    function enfocarInicioPagoproveedor() {
        window.setTimeout(function () {
            var el = empresaIdPagoproveedorActual() > 0
                ? document.getElementById('codigoproveedor')
                : document.getElementById('empresa_id');
            if (!el || el.disabled || el.readOnly) {
                return;
            }
            try {
                el.focus({ preventScroll: true });
            } catch (e) {
                el.focus();
            }
            if (typeof el.select === 'function' && el.tagName === 'INPUT' && el.type !== 'hidden') {
                el.select();
            }
        }, 150);
    }

    function limpiarCuentaEnFila($tr) {
        $tr.find('.cuentacaja_id, .cuentacaja_id_previa').val('');
        $tr.find('.codigo, .codigo_previo, .nombre').val('');
        $tr.find('.moneda').val('');
        $tr.find('.cotizacion').val('0');
    }

    function leeCotizacionFila($tr, done) {
        var fecha = $('#fecha').val();
        var monedaId = parseInt($tr.find('.moneda').val() || '0', 10);
        var $cot = $tr.find('.cotizacion');
        var terminar = function () {
            if (typeof done === 'function') {
                done();
            }
        };
        if (!(monedaId > 0) || !fecha) {
            if (!(parseFloat($cot.val()) > 0)) {
                $cot.val('1');
            }
            terminar();
            return;
        }
        $.get(carpetaBase + '/configuracion/leercotizacion/' + encodeURIComponent(fecha) + '/' + monedaId)
            .done(function (data) {
                var cot = data && (data.cotizacionventa != null ? data.cotizacionventa : data.cotizacion);
                if (cot != null && cot !== '' && parseFloat(cot) > 0) {
                    $cot.val(cot);
                } else if (!(parseFloat($cot.val()) > 0)) {
                    $cot.val('1');
                }
                sumaMonto();
            })
            .fail(function () {
                if (!(parseFloat($cot.val()) > 0)) {
                    $cot.val('1');
                }
            })
            .always(terminar);
    }

    function cuentaSinRetencionesPorId(id) {
        var n = parseInt(id, 10) || 0;
        if (n <= 0) {
            return null;
        }
        var lista = window.ppCuentasSinRetenciones || [];
        for (var i = 0; i < lista.length; i++) {
            if (parseInt(lista[i].id, 10) === n) {
                return lista[i];
            }
        }
        return null;
    }

    function etiquetaCuentaSinRetenciones(c) {
        return $.trim((c.codigo || '') + ' ' + (c.nombre || ''));
    }

    function idsCuentasEnPantalla($trExcluir) {
        var ids = [];
        $('#tbody-cuenta-table tr').each(function () {
            if ($trExcluir && this === $trExcluir[0]) {
                return;
            }
            var id = parseInt($(this).find('.cuentacaja_id').val() || '0', 10) || 0;
            if (id > 0) {
                ids.push(id);
            }
        });
        return ids;
    }

    function cuentaSinRetencionesEnPantalla($trExcluir) {
        var ids = idsCuentasEnPantalla($trExcluir);
        $('#tbody-cheque-emitido-table .cuentacaja_emitido_id').each(function () {
            var id = parseInt($(this).val() || '0', 10) || 0;
            if (id > 0) {
                ids.push(id);
            }
        });
        for (var i = 0; i < ids.length; i++) {
            var c = cuentaSinRetencionesPorId(ids[i]);
            if (c) {
                return c;
            }
        }
        return null;
    }

    function hayChequesEnPantalla() {
        var hay = false;
        $('#tbody-cheque-emitido-table .montocheque_emitido, #tbody-cheque-recibido-table .montocheque_recibido').each(function () {
            if (Math.abs(parseFloat(String($(this).val() || '').replace(',', '.')) || 0) > 0.000001) {
                hay = true;
                return false;
            }
        });
        return hay;
    }

    // Mensaje de error si la cuenta no se puede usar en esta fila por la regla "sin retenciones"; '' si se puede.
    function motivoRechazoCuentaSinRetenciones($tr, cuentaId) {
        var id = parseInt(cuentaId, 10) || 0;
        var existente = cuentaSinRetencionesEnPantalla($tr);
        if (existente && parseInt(existente.id, 10) !== id) {
            return 'Esta orden de pago se paga con la cuenta ' + etiquetaCuentaSinRetenciones(existente)
                + ', que no genera retenciones.\n\n'
                + 'Con esa cuenta el pago es solo por esa cuenta: no se pueden agregar otras cuentas de caja.';
        }
        var nueva = cuentaSinRetencionesPorId(id);
        if (!nueva) {
            return '';
        }
        var otras = idsCuentasEnPantalla($tr).filter(function (x) { return x !== id; });
        if (otras.length) {
            return 'La cuenta ' + etiquetaCuentaSinRetenciones(nueva) + ' paga sin retenciones '
                + '(no genera Ganancias, IIBB, IVA ni SUSS) y la orden de pago tiene que salir solo por esa cuenta.\n\n'
                + 'Quite primero las otras cuentas de caja de esta solapa.';
        }
        if (hayChequesEnPantalla()) {
            return 'La cuenta ' + etiquetaCuentaSinRetenciones(nueva) + ' paga sin retenciones '
                + '(no genera Ganancias, IIBB, IVA ni SUSS) y la orden de pago tiene que salir solo por esa cuenta.\n\n'
                + 'Quite primero los cheques de la solapa Cheques.';
        }
        return '';
    }

    var BOTONES_BLOQUEADOS_SIN_RET = '#agrega_renglon_cuenta, #agrega_renglon_cheque_emitido, #agrega_renglon_cheque_recibido, #agrega_renglon_cheque_cartera';
    var ultimaCuentaSinRetencionesId = null;

    function pintarAvisoSinRetenciones(cuenta) {
        var $aviso = $('#pp-aviso-sin-retenciones');
        $aviso.toggleClass('d-none', !cuenta);
        $aviso.find('.pp-aviso-sin-retenciones-texto').text(
            cuenta ? 'Se paga con la cuenta de caja ' + etiquetaCuentaSinRetenciones(cuenta) + '.' : ''
        );
        $(BOTONES_BLOQUEADOS_SIN_RET).each(function () {
            var $b = $(this);
            if (cuenta && !$b.prop('disabled')) {
                $b.prop('disabled', true)
                    .attr('data-pp-bloqueo-sin-ret', '1')
                    .attr('title', 'Pago sin retenciones: solo se paga con ' + etiquetaCuentaSinRetenciones(cuenta));
            } else if (!cuenta && $b.attr('data-pp-bloqueo-sin-ret') === '1') {
                $b.prop('disabled', false).removeAttr('data-pp-bloqueo-sin-ret').removeAttr('title');
            }
        });
    }

    // Repinta el aviso y, si se puso o se sacó la cuenta sin retenciones, recalcula retenciones y asiento.
    function refrescarSinRetenciones($trMonto, recalcular) {
        var cuenta = cuentaSinRetencionesEnPantalla();
        pintarAvisoSinRetenciones(cuenta);
        var id = cuenta ? parseInt(cuenta.id, 10) : null;
        if (id === ultimaCuentaSinRetencionesId) {
            return;
        }
        ultimaCuentaSinRetencionesId = id;
        if (recalcular === false) {
            return;
        }
        flModificaAsiento = true;
        if (typeof window.calcularRetencionesPagoproveedor !== 'function') {
            return;
        }
        window.calcularRetencionesPagoproveedor().always(function () {
            if (cuenta && $trMonto && $trMonto.length && $('#tbody-cuenta-table tr').length === 1) {
                precargarMontoRestanteEnFila($trMonto, true);
            }
            sumaMonto();
        });
    }

    window.ppRefrescarSinRetenciones = refrescarSinRetenciones;

    function aplicarCuentaEnFila($tr, data) {
        if (!$tr || !$tr.length || !data || !(parseInt(data.id, 10) > 0)) {
            return false;
        }
        var rechazo = motivoRechazoCuentaSinRetenciones($tr, data.id);
        if (rechazo) {
            alert(rechazo);
            limpiarCuentaEnFila($tr);
            refrescarSinRetenciones(null);
            return false;
        }
        $tr.find('.cuentacaja_id').val(data.id);
        $tr.find('.cuentacaja_id_previa').val(data.id);
        if (data.codigo != null) {
            $tr.find('.codigo').val(data.codigo);
            $tr.find('.codigo_previo').val(data.codigo);
        }
        $tr.find('.nombre').val(data.nombre || '');
        if (data.moneda_id) {
            $tr.find('.moneda').val(data.moneda_id);
        }
        flModificaAsiento = true;
        precargarMontoRestanteEnFila($tr, false);
        leeCotizacionFila($tr);
        sumaMonto();
        refrescarSinRetenciones($tr);
        return true;
    }

    function eliminarRenglonCuentaVacio($tr) {
        if (!$tr || !$tr.length) {
            return;
        }
        var $filas = $('#tbody-cuenta-table tr');
        if ($filas.length <= 1) {
            limpiarCuentaEnFila($tr);
            $tr.find('.monto, .observacion').val('');
            enfocarCampoPp($tr.find('.codigo')[0]);
            sumaMonto();
            return;
        }
        var $sig = $tr.next('tr');
        var $prev = $tr.prev('tr');
        $tr.remove();
        actualizaRenglonesCuenta();
        sumaMonto();
        flModificaAsiento = true;
        refrescarSinRetenciones(null);
        var $foco = $sig.length ? $sig : $prev;
        if ($foco.length) {
            enfocarCampoPp($foco.find('.codigo')[0]);
        }
    }

    function avisoCuentaInexistente(xhr) {
        if (window.__ppAvisoCuenta) {
            return;
        }
        window.__ppAvisoCuenta = true;
        alert((xhr && xhr.responseJSON && xhr.responseJSON.error) || 'No existe la cuenta de caja para esa empresa');
        setTimeout(function () {
            window.__ppAvisoCuenta = false;
        }, 400);
    }

    function buscarCuentaPorCodigo($input, onOk) {
        var $tr = $input.closest('tr');
        var codigoNuevo = String($input.val() || '').trim();
        var empresaId = parseInt($('#empresa_id').val() || '0', 10);
        if (!codigoNuevo) {
            if (typeof onOk === 'function') {
                onOk(false);
            }
            return;
        }
        if (!empresaId) {
            alert('Debe ingresar empresa');
            if (typeof onOk === 'function') {
                onOk(false);
            }
            return;
        }
        if ($input.data('pp-buscando')) {
            return;
        }
        $input.data('pp-buscando', 1);
        $.get(
            carpetaBase + '/caja/cuentacaja/leercuentacajaporcodigo/' + encodeURIComponent(codigoNuevo),
            { empresa_id: empresaId }
        ).done(function (data) {
            if (data && parseInt(data.id, 10) > 0) {
                var aplicada = aplicarCuentaEnFila($tr, data);
                if (typeof onOk === 'function') {
                    onOk(aplicada);
                }
                return;
            }
            avisoCuentaInexistente();
            if (typeof onOk === 'function') {
                onOk(false);
            }
        }).fail(function (xhr) {
            avisoCuentaInexistente(xhr);
            if (typeof onOk === 'function') {
                onOk(false);
            }
        }).always(function () {
            $input.data('pp-buscando', 0);
        });
    }

    function activarTecladoCuentasPp() {
        if (window.__ppCuentaTecladoActivo) {
            return;
        }
        window.__ppCuentaTecladoActivo = true;
        document.addEventListener('keydown', function (e) {
            var target = e.target;
            if (!target || !target.closest || !target.closest('#cuenta-table')) {
                return;
            }
            var $t = $(target);
            var $tr = $t.closest('tr');

            if (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112) {
                if (!$t.is('.codigo, .nombre')) {
                    return;
                }
                var $modal = $('#consultacuentacajaModal');
                if ($modal.length && ($modal.hasClass('show') || $modal.is(':visible'))) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                if (typeof e.stopImmediatePropagation === 'function') {
                    e.stopImmediatePropagation();
                }
                $tr.find('.consultacuentacaja').trigger('click');
                return;
            }

            if (e.key !== 'Enter' && e.which !== 13) {
                return;
            }
            if (!$t.is('.codigo, .monto, .cotizacion, .observacion')) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') {
                e.stopImmediatePropagation();
            }

            if ($t.hasClass('codigo')) {
                if (!String($t.val() || '').trim()) {
                    eliminarRenglonCuentaVacio($t.closest('tr'));
                    return;
                }
                buscarCuentaPorCodigo($t, function (ok) {
                    if (ok) {
                        enfocarCampoPp($t.closest('tr').find('.monto')[0]);
                    } else {
                        enfocarCampoPp(target);
                    }
                });
                return;
            }

            if ($t.hasClass('monto')) {
                var monto = parseFloat(String(target.value || '').replace(',', '.'));
                if (isNaN(monto) || Math.abs(monto) < 0.000001) {
                    alert('Ingrese un monto');
                    enfocarCampoPp(target);
                    return;
                }
                sumaMonto();
                flModificaAsiento = true;
                leeCotizacionFila($t.closest('tr'), function () {
                    enfocarCampoPp($t.closest('tr').find('.cotizacion')[0]);
                });
                return;
            }

            if ($t.hasClass('cotizacion')) {
                var cot = parseFloat(String(target.value || '').replace(',', '.'));
                if (isNaN(cot) || cot <= 0) {
                    alert('Ingrese la cotización');
                    enfocarCampoPp(target);
                    return;
                }
                sumaMonto();
                flModificaAsiento = true;
                enfocarCampoPp($t.closest('tr').find('.observacion')[0]);
                return;
            }

            if ($t.hasClass('observacion')) {
                var $tr = $t.closest('tr');
                if ($tr.next('tr').length) {
                    enfocarCampoPp($tr.next('tr').find('.codigo')[0]);
                } else {
                    agregaUnRenglon();
                }
            }
        }, true);
    }

    function activaEventosCuentas(flInicio) {
        if (!flInicio) {
            $('.consultacuentacaja').off('click.ppCuenta');
            $('.monto, .cotizacion, .moneda').off('change.ppCuenta input.ppCuenta');
        }

        activarTecladoCuentasPp();

        $('.consultacuentacaja').on('click.ppCuenta', function () {
            cuentacajaxcodigo = $(this).parents('tr').find('.cuentacaja_id');
            nombrexcodigo = $(this).parents('tr').find('.nombre');
            codigoxcodigo = $(this).parents('tr').find('.codigo');
            if ($('#empresa_id').val()) {
                $('#consultacuentacajaModal').modal('show');
            } else {
                alert('Debe ingresar empresa');
            }
        });

        $('.monto, .cotizacion').on('change.ppCuenta input.ppCuenta', function () {
            sumaMonto();
            flModificaAsiento = true;
        });

        $('.moneda').on('change.ppCuenta', function () {
            leeCotizacionFila($(this).closest('tr'));
            sumaMonto();
            flModificaAsiento = true;
        });
    }

    function serializarComprobantes() {
        var datos = [];
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            var $chk = $tr.find('.pp-sel-deuda');
            var $monto = $tr.find('.pp-monto-aplicar');
            var monto = parseFloat($monto.val() || '0') || 0;
            if (!$chk.is(':checked') || monto <= 0) {
                return;
            }
            datos.push({
                proveedor_cuentacorriente_ids: $tr.data('cc-id'),
                montos: monto,
                moneda_ids: $monto.data('moneda'),
                cotizaciones: $monto.data('cotizacion'),
                cotizacion_aplicadas: $monto.data('cot-aplicada') || $monto.data('cotizacion'),
                diferencias_cambio: $monto.data('dc') || 0
            });
        });
        return JSON.stringify(datos);
    }

    function serializarRetenciones() {
        var raw = $('#pp-retenciones-json').val();
        if (!raw) {
            return '[]';
        }
        try {
            var res = JSON.parse(raw);
            var out = [];
            ['ganancias', 'iva', 'suss', 'iibb'].forEach(function (k) {
                var r = res[k] || {};
                if (!r.aplica || !(parseFloat(r.importe) > 0)) {
                    return;
                }
                var tipo = { ganancias: 'G', iva: 'I', suss: 'S', iibb: 'B' }[k];
                out.push({
                    tiporetencion: tipo,
                    montos: r.importe,
                    moneda_ids: $('#moneda_id').val() || 1,
                    cotizaciones: $('#cotizacion').val() || 1,
                    provincia_id: r.provincia_id || null
                });
            });
            return JSON.stringify(out);
        } catch (e) {
            return '[]';
        }
    }

    function generaAsientoContable(onDone) {
        var datosCuentasCaja = [];
        $('#tbody-cuenta-table tr').each(function () {
            var $tr = $(this);
            if (!filaCuentaPagoproveedorConDatos($tr)) {
                return;
            }
            var monto = Math.abs(parseFloat($tr.find('.monto').val()) || 0);
            if (monto <= 0) {
                return;
            }
            datosCuentasCaja.push({
                cuentacaja_ids: $tr.find('.cuentacaja_id').val(),
                moneda_ids: $tr.find('.moneda').val(),
                montos: monto,
                cotizaciones: (function () {
                    var cotPago = parseFloat($('#cotizacion').val() || '0') || 0;
                    return cotPago > 0 ? cotPago : 1;
                })(),
                observaciones: $tr.find('.observacion').val()
            });
        });

        var datosCuentasContables = [];
        var preservarAsientoManual = (typeof window.asientoTieneEdicionManual === 'function' && window.asientoTieneEdicionManual())
            || window.flAsientoEditadoManual === true
            || $.trim($('input[name="numeroasiento"]').val() || '') !== '';
        // Si el asiento fue editado a mano o ya está grabado, reenviar esas líneas (no regenerar desde deuda/medios).
        if (!flModificaAsiento || preservarAsientoManual) {
            $('#cuenta-asiento-table .item-cuenta-asiento').each(function () {
                datosCuentasContables.push({
                    cuentacontable_ids: $(this).find('.cuentacontable_id').val(),
                    centrocostoasiento_ids: $(this).find('.centrocostoasiento').val(),
                    monedaasiento_ids: $(this).find('.monedaasiento').val(),
                    debeasientos: $(this).find('.debeasiento').val(),
                    haberasientos: $(this).find('.haberasiento').val(),
                    cotizacionasientos: $(this).find('.cotizacionasiento').val(),
                    observacionasientos: $(this).find('.observacionasiento').val(),
                    carga_cuentacontable_manuales: $(this).find('.carga_cuentacontable_manual').val()
                });
            });
        }

        var wrapper = '#tbody-cuenta-asiento-table';
        $.ajax({
            type: 'POST',
            url: carpetaBase + '/compras/pagoproveedor/api/genera-asiento',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: {
                empresa_id: empresaIdPagoproveedorActual(),
                proveedor_id: $('#proveedor_id').val(),
                fecha: $('#fecha').val(),
                moneda_id: $('#moneda_id').val() || 1,
                cotizacion: $('#cotizacion').val() || 1,
                proveedor_nombre: ($('#nombre').val() || $('#proveedor_nombre').val() || ''),
                numerotransaccion: $('#numerotransaccion').val() || '',
                datoscaja: JSON.stringify(datosCuentasCaja),
                datoscontables: JSON.stringify(datosCuentasContables),
                datoscheques_emitidos: typeof serializarChequesEmitidos === 'function' ? serializarChequesEmitidos() : '[]',
                datoscheques_recibidos: typeof serializarChequesRecibidos === 'function' ? serializarChequesRecibidos() : '[]',
                datoscomprobantes: serializarComprobantes(),
                datosretenciones: serializarRetenciones()
            },
            success: function (data) {
                if (data.mensaje !== 'ok') {
                    alert((data.errores || data.mensaje || 'Error en generación del asiento contable'));
                    if (typeof onDone === 'function') {
                        onDone(false);
                    }
                    return;
                }
                $(wrapper).empty();
                $.each(data.asiento, function (index, value) {
                    $(wrapper).append(
                        '<tr class="item-cuenta-asiento">' +
                        '<td><div class="form-group row" id="cuentacontable">' +
                        '<input type="hidden" name="cuenta[]" class="form-control iicuentacontable" readonly value="' + (index + 1) + '" />' +
                        '<input type="hidden" class="cuentacontable_id" name="cuentacontable_ids[]" value="' + value.cuentacontable_id + '" >' +
                        '<input type="hidden" class="cuentacontable_id_previa" name="cuentacontable_id_previa[]" value="' + value.cuentacontable_id + '" >' +
                        '<button type="button" title="Consulta cuentas (F1)" style="padding:1;" class="btn-accion-tabla consultacuenta tooltipsC">' +
                        '<i class="fa fa-search text-primary"></i></button>' +
                        '<input type="text" style="WIDTH: 100px;HEIGHT: 38px" class="codigoasiento form-control" name="codigoasientos[]" value="' + value.codigo + '" title="Código: Enter valida, F1 consulta" autocomplete="off">' +
                        '<input type="hidden" class="codigo_previo_cuentacontable" name="codigo_previo_cuentacontables[]" value="" >' +
                        '<input type="hidden" class="carga_cuentacontable_manual" name="carga_cuentacontable_manuales[]" value="' + (value.carga_cuentacontable_manual || 'N') + '" >' +
                        '</div></td>' +
                        '<td><input type="text" style="WIDTH: 250px; HEIGHT: 38px" class="nombrecuentacontable form-control" name="nombrecuentacontables[]" value="' + value.nombre + '" readonly></td>' +
                        '<td><select name="centrocostoasiento_ids[]" class="centrocostoasiento form-control"></select>' +
                        '<input type="hidden" class="centrocostoasiento_id_previo" name="centrocostoasiento_id_previo[]" value="' + (value.centrocosto_id || 0) + '" ></td>' +
                        '<td><select name="monedaasiento_ids[]" class="monedaasiento form-control required" required></select>' +
                        '<input type="hidden" class="monedaasiento_id_previo" name="monedaasiento_id_previo[]" value="' + value.moneda_id + '" ></td>' +
                        '<td><input type="text" inputmode="decimal" name="debeasientos[]" class="form-control text-right debeasiento" value="' + fmtLineaAsiento(value.debe) + '"></td>' +
                        '<td><input type="text" inputmode="decimal" name="haberasientos[]" class="form-control text-right haberasiento" value="' + fmtLineaAsiento(value.haber) + '"></td>' +
                        '<td><input type="text" inputmode="decimal" name="cotizacionasientos[]" class="form-control text-right cotizacionasiento" value="' + fmtLineaAsiento(value.cotizacion) + '"></td>' +
                        '<td><input type="text" name="observacionasientos[]" class="form-control observacionasiento" value="' + (value.observacion || '') + '"></td>' +
                        '<td><button type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_cuenta_asiento tooltipsC">' +
                        '<i class="fa fa-times-circle text-danger"></i></button></td>' +
                        '</tr>'
                    );
                });
                $('#cuenta-asiento-table .item-cuenta-asiento').each(function () {
                    armaSelectMoneda(this);
                    if (typeof leeCentroCostoAsiento === 'function') {
                        leeCentroCostoAsiento($(this).find('.codigoasiento'));
                    }
                });
                if (typeof activa_eventosAsiento === 'function') {
                    activa_eventosAsiento(false);
                }
                if (window.AsientoMontosFormato) {
                    AsientoMontosFormato.initEnContenedor('#tbody-cuenta-asiento-table');
                }
                if (typeof sumaMontoAsiento === 'function') {
                    sumaMontoAsiento();
                }
                totalDebeAsiento = parseImporteAsientoUi($('#totaldebeasiento').val());
                totalHaberAsiento = parseImporteAsientoUi($('#totalhaberasiento').val());
                flModificaAsiento = false;
                // Solo limpia marca manual si el API rearma (no vino preservado).
                if (!preservarAsientoManual) {
                    window.flAsientoEditadoManual = false;
                }
                if (typeof onDone === 'function') {
                    onDone(true);
                }
            },
            error: function () {
                alert('Error grave en generación del asiento contable');
                if (typeof onDone === 'function') {
                    onDone(false);
                }
            }
        });
    }

    function fmtLineaAsiento(valor) {
        if (valor === '' || valor == null) {
            return '';
        }
        var n = parseImporteAsientoUi(valor);
        if (!(Math.abs(n) > 0.000001)) {
            return '';
        }
        if (window.AsientoMontosFormato && window.AsientoMontosFormato.fmt) {
            return AsientoMontosFormato.fmt(n);
        }
        return (Math.round(n * 100) / 100).toFixed(2);
    }

    function parseImporteAsientoUi(valor) {
        if (window.AsientoMontosFormato && window.AsientoMontosFormato.parseDecimal) {
            return AsientoMontosFormato.parseDecimal(valor);
        }
        var t = String(valor == null ? '' : valor).trim().replace(/\s/g, '');
        if (t.indexOf(',') >= 0) {
            t = t.replace(/\./g, '').replace(',', '.');
        }
        var n = parseFloat(t);
        return isNaN(n) ? 0 : n;
    }

    function sincronizarTotalesAsientoDesdeTabla() {
        if (typeof sumaMontoAsiento === 'function') {
            sumaMontoAsiento();
        }
        totalDebeAsiento = parseImporteAsientoUi($('#totaldebeasiento').val());
        totalHaberAsiento = parseImporteAsientoUi($('#totalhaberasiento').val());
    }

    function muestraVentanaAsiento() {
        var tieneLineas = $('#cuenta-asiento-table .item-cuenta-asiento').length > 0;
        if (tieneLineas) {
            sincronizarTotalesAsientoDesdeTabla();
        }
        var asientoYaGrabado = $.trim($('input[name="numeroasiento"]').val() || '') !== '';
        var preservar = (typeof window.asientoTieneEdicionManual === 'function' && window.asientoTieneEdicionManual())
            || window.flAsientoEditadoManual === true
            || asientoYaGrabado;
        if (!tieneLineas) {
            generaAsientoContable();
        } else if (flModificaAsiento && !preservar) {
            generaAsientoContable();
        }
        ocultarForms();
        $('.formasientoexterno').show();
    }

    function completarProveedorEmitidos() {
        var $form = $('#form-pagoproveedor');
        $form.find('input[name="proveedor_emitido_ids[]"]').remove();
        var proveedorId = $('#proveedor_id').val() || '';
        $('#tbody-cheque-emitido-table tr').each(function () {
            $form.append($('<input type="hidden" name="proveedor_emitido_ids[]">').val(proveedorId));
        });
    }

    $(function () {
        enfocarInicioPagoproveedor();
        if ($('#cuenta-asiento-table .item-cuenta-asiento').length > 0) {
            sincronizarTotalesAsientoDesdeTabla();
            if ($.trim($('input[name="numeroasiento"]').val() || '') !== '') {
                window.flAsientoEditadoManual = true;
            }
        }

        $('#agrega_renglon_cuenta').on('click', function (e) {
            e.preventDefault();
            agregaUnRenglon();
        });
        $(document).on('click', '.eliminar_cuenta', function (e) {
            e.preventDefault();
            $(this).parents('tr').remove();
            actualizaRenglonesCuenta();
            sumaMonto();
            flModificaAsiento = true;
            refrescarSinRetenciones(null);
        });

        activaEventosCuentas(true);
        if (typeof activaEventosChequesIngresoEgreso === 'function') {
            activaEventosChequesIngresoEgreso();
        }

        $('#botonform1').on('click', function () {
            ocultarForms();
            $('.form1').show();
        });
        $('#botonform2').on('click', function () {
            ocultarForms();
            $('.form2').show();
            var aplicar = function () {
                sugerirMontoCajaDesdeAplicado();
                sumaMonto();
            };
            if (typeof window.calcularRetencionesPagoproveedor === 'function') {
                window.calcularRetencionesPagoproveedor().always(aplicar);
            } else {
                aplicar();
            }
        });
        $(document).on('input', '.montocheque_recibido', function () {
            pintarTotalChequesRecibidos();
        });

        $('#botonform3').on('click', function () {
            ocultarForms();
            $('.form3').show();
            var aplicar = function () {
                sugerirMontoChequeDesdeAplicado();
                sumaMonto();
            };
            if (typeof window.calcularRetencionesPagoproveedor === 'function') {
                window.calcularRetencionesPagoproveedor().always(aplicar);
            } else {
                aplicar();
            }
        });
        $('#botonform4').on('click', function () {
            ocultarForms();
            $('.form4').show();
            if (typeof window.calcularRetencionesPagoproveedor === 'function') {
                window.calcularRetencionesPagoproveedor();
            }
        });
        $('#botonform5').on('click', function () {
            ocultarForms();
            $('.form5').show();
        });
        $('#botonform6').on('click', function () {
            muestraVentanaAsiento();
        });
        $('#botonform7').on('click', function () {
            ocultarForms();
            $('.form7').show();
        });

        $('#op-agrega-renglon-archivo').on('click', function (e) {
            e.preventDefault();
            var tpl = document.getElementById('op-template-renglon-archivo');
            var tbody = document.getElementById('op-tbody-tabla-archivo');
            if (!tpl || !tbody || !tpl.content) {
                return;
            }
            if (tbody.querySelectorAll('tr.item-archivo-op').length >= 10) {
                return;
            }
            tbody.appendChild(document.importNode(tpl.content, true));
        });
        $(document).on('click', '.op-eliminararchivo', function (e) {
            e.preventDefault();
            $(this).closest('tr.item-archivo-op').remove();
        });
        $('#form-pagoproveedor').on('submit', function () {
            $('#op-tbody-tabla-archivo .op-nombrearchivos').each(function () {
                if (!this.files || !this.files.length) {
                    $(this).closest('tr.item-archivo-op').remove();
                }
            });
        });
        $(document).on('click', '.op-quitar-archivo', function () {
            $(this).closest('.op-archivo-item').remove();
        });

        $(document).on('click', '.eligeconsultacuentacaja', function () {
            if (typeof cuentacajaxcodigoEmitido !== 'undefined' && cuentacajaxcodigoEmitido && cuentacajaxcodigoEmitido.length) {
                var $trE = cuentacajaxcodigoEmitido;
                var dataE = {
                    id: $(this).parents('tr').find('.cuentacaja_id').text() || $(this).parents('tr').children().first().text(),
                    nombre: $(this).parents('tr').find('.nombre').text(),
                    codigo: $(this).parents('tr').find('.codigo').text(),
                    moneda_id: $(this).parents('tr').find('.moneda_id').html()
                };
                var cuentaSinRetCheque = cuentaSinRetencionesPorId(dataE.id);
                if (cuentaSinRetCheque) {
                    alert('La cuenta ' + etiquetaCuentaSinRetenciones(cuentaSinRetCheque) + ' paga sin retenciones '
                        + 'y no admite cheques. Cárguela en la solapa Cuentas como único medio de pago.');
                    cuentacajaxcodigoEmitido = null;
                    $('#consultacuentacajaModal').modal('hide');
                    return;
                }
                if (typeof aplicarCuentaChequeEmitido === 'function') {
                    aplicarCuentaChequeEmitido($trE, dataE, false);
                } else {
                    $trE.find('.cuentacaja_emitido_id').val(dataE.id);
                    $trE.find('.codigo_emitido').val(dataE.codigo);
                    $trE.find('.nombre_emitido').val(dataE.nombre);
                    $trE.find('.moneda_emitido_id').val(dataE.moneda_id);
                }
                if (typeof cargarEmisionChequeEmitido === 'function') {
                    cargarEmisionChequeEmitido($trE, { forzarNumero: true });
                }
                cuentacajaxcodigoEmitido = null;
                $('#consultacuentacajaModal').modal('hide');
                flModificaAsiento = true;
                enfocarCampoPp($trE.find('.fechapago_emitido')[0] || $trE.find('.numerocheque_emitido')[0]);
                return;
            }
            var seleccion = $(this).parents('tr').children().html();
            var nombre = $(this).parents('tr').find('.nombre').html();
            var codigo = $(this).parents('tr').find('.codigo').html();
            var moneda = $(this).parents('tr').find('.moneda_id').html();
            var aplicadaModal = false;
            if (cuentacajaxcodigo) {
                var $trModal = cuentacajaxcodigo.parents('tr');
                aplicadaModal = aplicarCuentaEnFila($trModal, {
                    id: seleccion,
                    codigo: codigo,
                    nombre: nombre,
                    moneda_id: moneda
                });
            }
            $('#consultacuentacajaModal').modal('hide');
            flModificaAsiento = true;
            if (cuentacajaxcodigo) {
                enfocarCampoPp(cuentacajaxcodigo.parents('tr').find(aplicadaModal ? '.monto' : '.codigo')[0]);
            }
        });

        $.get(carpetaBase + '/configuracion/leermoneda', function (data) {
            $.each($.map(data, function (v) { return [v]; }), function (i, value) {
                idMoneda.push(value.id);
                descripcionMoneda[value.id] = value.abreviatura;
            });
        });

        $('#botonform0').on('click', function () {
            if (!$('#proveedor_id').val()) {
                alert('Debe seleccionar proveedor');
                return;
            }
            if (!$('#empresa_id').val()) {
                alert('Debe seleccionar empresa');
                return;
            }

            var flErrorMoneda = false;
            $('#tbody-cuenta-table .item-cuenta').each(function () {
                var $trCta = $(this);
                var $monCta = $trCta.find('.moneda');
                if (!filaCuentaPagoproveedorConDatos($trCta)) {
                    $monCta.prop('required', false);
                    return;
                }
                $monCta.prop('required', true);
                if ($monCta.val() === '') {
                    alert('Debe ingresar moneda en la cuenta de caja. Si paga solo con cheque emitido, deje el renglón de cuentas de caja vacío o elimínelo.');
                    flErrorMoneda = true;
                    $monCta.trigger('focus');
                    return false;
                }
            });
            $('#tbody-cheque-emitido-table .item-cheque-emitido').each(function () {
                var $trCh = $(this);
                var montoCh = Math.abs(parseFloat(String($trCh.find('.montocheque_emitido').val() || '').replace(',', '.')) || 0);
                if (!(montoCh > 0.000001)) {
                    return;
                }
                if (!$trCh.find('.moneda_emitido_id').val()) {
                    alert('Debe ingresar moneda en el cheque emitido.');
                    flErrorMoneda = true;
                    return false;
                }
            });
            if (flErrorMoneda) {
                return;
            }

            var cuentaSinRet = cuentaSinRetencionesEnPantalla();
            if (cuentaSinRet) {
                var idSinRet = parseInt(cuentaSinRet.id, 10);
                var otrasCuentas = idsCuentasEnPantalla().filter(function (x) { return x !== idSinRet; });
                if (otrasCuentas.length || hayChequesEnPantalla()) {
                    alert('La cuenta ' + etiquetaCuentaSinRetenciones(cuentaSinRet) + ' paga sin retenciones '
                        + 'y la orden de pago tiene que salir solo por esa cuenta.\n\n'
                        + (otrasCuentas.length
                            ? 'Quite las otras cuentas de caja de la solapa Cuentas.'
                            : 'Quite los cheques de la solapa Cheques.'));
                    return;
                }
                if (Number(window.ppTotalRetenciones || 0) > 0.009) {
                    alert('El pago es con ' + etiquetaCuentaSinRetenciones(cuentaSinRet)
                        + ' (sin retenciones) pero en pantalla quedaron retenciones calculadas. '
                        + 'Se recalculan ahora: revise montos y vuelva a Guardar.');
                    ultimaCuentaSinRetencionesId = null;
                    refrescarSinRetenciones($('#tbody-cuenta-table tr').first());
                    return;
                }
            }

            completarProveedorEmitidos();
            if (typeof window.sincronizarCamposAplicacion === 'function') {
                window.sincronizarCamposAplicacion();
            }
            var sobranteRetencion = typeof window.ppSobranteEsRetencionSinDescontar === 'function'
                ? window.ppSobranteEsRetencionSinDescontar()
                : 0;
            if (sobranteRetencion > 0) {
                alert('Los medios de pago superan lo que hay que desembolsar en '
                    + sobranteRetencion.toFixed(2).replace('.', ',')
                    + ', que es justo el importe retenido.\n\n'
                    + 'Descuente las retenciones del efectivo/transferencia/cheque (a desembolsar = aplicado − retenciones). '
                    + 'Si no, ese importe queda como anticipo y OPA.');
                return;
            }

            function validarAsientoYEnviar() {
                if (typeof sumaMontoAsiento === 'function') {
                    sumaMontoAsiento();
                }
                var td = parseImporteAsientoUi($('#totaldebeasiento').val());
                var th = parseImporteAsientoUi($('#totalhaberasiento').val());
                if ($('#cuenta-asiento-table .item-cuenta-asiento').length === 0 || (td === 0 && th === 0)) {
                    alert('Falta el asiento contable. Abra la pestaña Asiento Contable antes de grabar.');
                    muestraVentanaAsiento();
                    return;
                }
                if (Math.abs(td - th) > 0.02) {
                    alert('El asiento no balancea (Debe ' + td.toFixed(2) + ' vs Haber ' + th.toFixed(2) + '). Revise la pestaña Asiento Contable.');
                    muestraVentanaAsiento();
                    return;
                }
                $('#form-pagoproveedor').trigger('submit');
            }

            var asientoManual = (typeof window.asientoTieneEdicionManual === 'function' && window.asientoTieneEdicionManual())
                || window.flAsientoEditadoManual === true
                || $.trim($('input[name="numeroasiento"]').val() || '') !== '';
            var tieneAsiento = $('#cuenta-asiento-table .item-cuenta-asiento').length > 0;

            // No regenerar si el usuario editó cuentas a mano, ni si el asiento ya está al día.
            if (asientoManual || (tieneAsiento && !flModificaAsiento)) {
                validarAsientoYEnviar();
                return;
            }

            // Deuda/medios cambiaron: rearma asiento automático y graba.
            flModificaAsiento = true;
            generaAsientoContable(function (ok) {
                if (!ok) {
                    return;
                }
                validarAsientoYEnviar();
            });
        });

        $(document).on('click', '#agrega_renglon_cheque_emitido', function () {
            setTimeout(function () {
                var $row = $('#tbody-cheque-emitido-table tr:last');
                var nombre = $('#descripcionproveedor').val() || '';
                $row.find('.anombrede_emitido').val(nombre);
                precargarMontoRestanteEnCheque($row, true);
            }, 50);
        });

        function sincronizarAnombredeChequesEmitidos(forzar) {
            var nombre = String($('#descripcionproveedor').val() || '').trim();
            if (!nombre) {
                return;
            }
            $('#tbody-cheque-emitido-table tr.item-cheque-emitido').each(function () {
                var $inp = $(this).find('.anombrede_emitido');
                if (forzar || !String($inp.val() || '').trim()) {
                    $inp.val(nombre);
                }
            });
        }

        $(document).on('change', '#proveedor_id', function () {
            setTimeout(function () {
                sincronizarAnombredeChequesEmitidos(false);
            }, 80);
        });

        // Al abrir editar/crear: pintar medios ya cargados (cuentas/cheques) en la barra superior.
        setTimeout(function () {
            $('#tbody-cheque-emitido-table tr.item-cheque-emitido').each(function () {
                var $tr = $(this);
                var cid = $tr.find('.cuentacaja_emitido_id').val();
                if (cid && typeof filtrarChequerasChequeEmitido === 'function') {
                    filtrarChequerasChequeEmitido($tr, cid, false);
                }
            });
            sincronizarAnombredeChequesEmitidos(false);
            sumaMonto();
            refrescarSinRetenciones(null, false);
        }, 0);
    });
}(jQuery));
