/**
 * Alta de cheque propio por conceptos varios.
 * Reutiliza las filas de cheque emitido de Ingresos/Egresos (ingresoegreso/cheques.js) y graba
 * una operación I/E (egreso) con su asiento.
 */
var flModificaAsiento = true; // true = el asiento hay que (re)armarlo desde el formulario
var ceAsientoGenerado = false;
var idMoneda = [];
var descripcionMoneda = [];
(window.ceMonedas || []).forEach(function (m) {
    idMoneda.push(m.id);
    descripcionMoneda[m.id] = m.abreviatura;
});

/** asiento_externo.js lo usa al agregar renglones: opciones de moneda de la fila. */
function armaSelectMoneda(ptrrenglon) {
    var select = $(ptrrenglon).find('.monedaasiento');
    var monedaId = $(ptrrenglon).find('.monedaasiento_id_previo').val();
    select.empty();
    select.append('<option value="">-- Seleccionar --</option>');
    idMoneda.forEach(function (moneda) {
        var selected = String(moneda) === String(monedaId) ? ' selected' : '';
        select.append('<option value="' + moneda + '"' + selected + '>' + descripcionMoneda[moneda] + '</option>');
    });
    if (monedaId !== '' && monedaId != null) {
        select.val(String(monedaId));
    }
}

function ceFormatoImporte(valor) {
    var n = parseFloat(valor) || 0;
    return n.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/** cheques.js la invoca al cambiar monto, moneda o cotización. */
function sumaMonto() {
    var porMoneda = {};
    $('#tbody-cheque-emitido-table tr.item-cheque-emitido').each(function () {
        var $tr = $(this);
        var monto = parseFloat($tr.find('.montocheque_emitido').val()) || 0;
        if (monto <= 0) {
            return;
        }
        var etiqueta = $.trim($tr.find('.moneda_emitido_id option:selected').text()) || '';
        porMoneda[etiqueta] = (porMoneda[etiqueta] || 0) + monto;
    });
    var partes = [];
    Object.keys(porMoneda).forEach(function (m) {
        partes.push((m ? m + ' ' : '') + ceFormatoImporte(porMoneda[m]));
    });
    $('#ce-total').text(partes.length ? partes.join(' · ') : '0,00');
}

function ceMostrarErrores(mensaje) {
    var $e = $('#ce-errores');
    if (!mensaje) {
        $e.addClass('d-none').text('');
        return;
    }
    $e.removeClass('d-none').text(mensaje);
    $('html, body').animate({ scrollTop: $e.offset().top - 80 }, 200);
}

function ceMensajeDeError(xhr, porDefecto) {
    var j = xhr && xhr.responseJSON;
    if (j) {
        if (typeof j.errores === 'string') {
            return j.errores;
        }
        if (j.message) {
            return j.message;
        }
        if (j.errors) {
            var primero = Object.keys(j.errors)[0];
            if (primero) {
                return [].concat(j.errors[primero])[0];
            }
        }
    }
    return porDefecto;
}

function ceMostrarPanel(panel) {
    $('.ce-panel').addClass('d-none');
    $(panel).removeClass('d-none');
    if (panel === '#ce-panel-asiento') {
        $('.formasientoexterno').show();
    } else {
        $('.formasientoexterno').hide();
    }
    $('#ce-tabs .nav-link').removeClass('active');
    $('#ce-tabs .nav-link[data-panel="' + panel + '"]').addClass('active');
}

function ceEscapar(valor) {
    return $('<div>').text(valor == null ? '' : String(valor)).html().replace(/"/g, '&quot;');
}

function ceFilaAsientoHtml(l) {
    var cuentaId = ceEscapar(l.cuentacontable_id);
    var codigo = ceEscapar(l.codigo);
    return '<tr class="item-cuenta-asiento">'
        + '<td><div class="form-group row" id="cuentacontable">'
        + '<input type="hidden" name="cuenta[]" class="form-control iicuentacontable" readonly value="1" />'
        + '<input type="hidden" class="cuentacontable_id" name="cuentacontable_ids[]" value="' + cuentaId + '">'
        + '<input type="hidden" class="cuentacontable_id_previa" name="cuentacontable_id_previa[]" value="' + cuentaId + '">'
        + '<button type="button" title="Consulta cuentas (F1)" style="padding:1;" class="btn-accion-tabla consultacuenta tooltipsC"><i class="fa fa-search text-primary"></i></button>'
        + '<input type="text" style="WIDTH: 100px;HEIGHT: 38px" class="codigoasiento form-control" name="codigoasientos[]" value="' + codigo + '" title="C&oacute;digo: Enter valida, F1 consulta" autocomplete="off">'
        + '<input type="hidden" class="codigo_previo_cuentacontable" name="codigo_previo_cuentacontables[]" value="' + codigo + '">'
        + '<input type="hidden" class="carga_cuentacontable_manual" name="carga_cuentacontable_manuales[]" value="' + ceEscapar(l.carga_cuentacontable_manual || 'N') + '">'
        + '</div></td>'
        + '<td><input type="text" style="WIDTH: 250px;HEIGHT: 38px" class="nombrecuentacontable form-control" name="nombrecuentacontables[]" value="' + ceEscapar(l.nombre) + '" readonly></td>'
        + '<td><select name="centrocostoasiento_ids[]" data-placeholder="Centro de costo" class="centrocostoasiento form-control" data-fouc></select>'
        + '<input type="hidden" class="centrocostoasiento_id_previo" name="centrocostoasiento_id_previo[]" value="' + ceEscapar(l.centrocosto_id || 0) + '"></td>'
        + '<td><select name="monedaasiento_ids[]" data-placeholder="Moneda" class="monedaasiento form-control required" required data-fouc></select>'
        + '<input type="hidden" class="monedaasiento_id_previo" name="monedaasiento_id_previo[]" value="' + ceEscapar(l.moneda_id) + '"></td>'
        + '<td><input type="text" inputmode="decimal" name="debeasientos[]" class="form-control text-right debeasiento" value="' + ceEscapar(l.debe) + '"></td>'
        + '<td><input type="text" inputmode="decimal" name="haberasientos[]" class="form-control text-right haberasiento" value="' + ceEscapar(l.haber) + '"></td>'
        + '<td><input type="text" inputmode="decimal" name="cotizacionasientos[]" class="form-control text-right cotizacionasiento" value="' + ceEscapar(l.cotizacion) + '"></td>'
        + '<td><input type="text" name="observacionasientos[]" class="form-control observacionasiento" value="' + ceEscapar(l.observacion) + '"></td>'
        + '<td><button type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_cuenta_asiento tooltipsC"><i class="fa fa-times-circle text-danger"></i></button></td>'
        + '</tr>';
}

/**
 * Arma el asiento en la grilla desde el servidor (cheque al Haber; el resto lo completa el usuario).
 * callback(true|false); con false deja el motivo en #ce-asiento-aviso.
 */
function ceGenerarAsiento(callback) {
    var $aviso = $('#ce-asiento-aviso');
    $aviso.addClass('d-none').text('');
    var $body = $('#tbody-cuenta-asiento-table');

    $.ajax({
        type: 'POST',
        url: urlAsientoChequeEmitido,
        data: $('#form-general').serialize(),
        dataType: 'json',
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').first().val() }
    }).done(function (resp) {
        var lineas = (resp && resp.asiento) || [];
        $body.empty();
        lineas.forEach(function (l) {
            $body.append(ceFilaAsientoHtml(l));
        });

        var promesas = [];
        $body.find('tr.item-cuenta-asiento').each(function () {
            armaSelectMoneda(this);
            var $tr = $(this);
            var cuentaId = parseInt($tr.find('.cuentacontable_id').val() || '0', 10) || 0;
            var ccPrevio = parseInt($tr.find('.centrocostoasiento_id_previo').val() || '0', 10) || 0;
            if (cuentaId > 0 && typeof completarCentroCostoAsiento === 'function') {
                promesas.push(completarCentroCostoAsiento($tr.find('.codigoasiento'), cuentaId, ccPrevio));
            }
        });

        if (window.AsientoMontosFormato && typeof AsientoMontosFormato.initEnContenedor === 'function') {
            AsientoMontosFormato.initEnContenedor('#tbody-cuenta-asiento-table');
        }
        $.when.apply($, promesas).always(function () {
            if (typeof sumaMontoAsiento === 'function') {
                sumaMontoAsiento();
            }
            flModificaAsiento = false;
            ceAsientoGenerado = true;
            if (callback) {
                callback(true);
            }
        });
    }).fail(function (xhr) {
        $aviso.removeClass('d-none').text(ceMensajeDeError(xhr, 'No se pudo armar el asiento.'));
        if (callback) {
            callback(false, ceMensajeDeError(xhr, 'No se pudo armar el asiento.'));
        }
    });
}

/** Rearma el asiento solo si cambió algo desde la última vez (no pisa lo editado a mano). */
function ceAsegurarAsiento(callback) {
    if (ceAsientoGenerado && !flModificaAsiento) {
        callback(true);
        return;
    }
    ceGenerarAsiento(callback);
}

function ceValidarAsientoGrilla() {
    if (typeof validarLineasAsientoSinDebeYHaber === 'function') {
        var v = validarLineasAsientoSinDebeYHaber();
        if (!v.ok) {
            return v.mensaje;
        }
    }
    var debe = $('#totaldebeasiento').val();
    var haber = $('#totalhaberasiento').val();
    if (!debe || debe !== haber) {
        return 'El asiento no balancea (Debe ' + (debe || '0,00') + ' / Haber ' + (haber || '0,00') + ').';
    }
    return '';
}

function ceAplicarCuentaElegida($btn) {
    var $tr = $btn.closest('tr');
    var data = {
        id: $tr.find('.cuentacaja_id').text() || $tr.children().first().text(),
        nombre: $tr.find('.nombre').text(),
        codigo: $tr.find('.codigo').text(),
        moneda_id: $tr.find('.moneda_id').html()
    };
    var $trE = cuentacajaxcodigoEmitido;
    if (typeof aplicarCuentaChequeEmitido === 'function') {
        aplicarCuentaChequeEmitido($trE, data, false);
    }
    if (typeof cargarEmisionChequeEmitido === 'function') {
        cargarEmisionChequeEmitido($trE, { forzarNumero: true });
    }
    cuentacajaxcodigoEmitido = null;
    $('#consultacuentacajaModal').modal('hide');
    sumaMonto();
}

/** exigirNumero=false alcanza para armar el asiento; al guardar el número es obligatorio. */
function ceValidarDatos(exigirNumero) {
    if (!$('#empresa_id').val()) {
        return 'Debe ingresar empresa.';
    }
    if (!$('#fecha').val()) {
        return 'Ingrese la fecha.';
    }
    var conCheque = false;
    var error = '';
    $('#tbody-cheque-emitido-table tr.item-cheque-emitido').each(function (i) {
        var $tr = $(this);
        var cuenta = $tr.find('.cuentacaja_emitido_id').val();
        var nro = $.trim($tr.find('.numerocheque_emitido').val() || '');
        var monto = parseFloat($tr.find('.montocheque_emitido').val()) || 0;
        if (!cuenta && !nro && monto <= 0) {
            return;
        }
        conCheque = true;
        if (!cuenta) {
            error = 'Elija la cuenta de caja del cheque (renglón ' + (i + 1) + ').';
        } else if (exigirNumero && !nro) {
            error = 'Ingrese el número de cheque (renglón ' + (i + 1) + ').';
        } else if (monto <= 0) {
            error = 'Ingrese el monto del cheque (renglón ' + (i + 1) + ').';
        }
        if (error) {
            return false;
        }
    });
    if (error) {
        return error;
    }
    if (!conCheque) {
        return 'Cargue al menos un cheque con cuenta, número y monto.';
    }
    return '';
}

function ceValidarDatosParaAsiento() {
    return ceValidarDatos(false);
}

function ceValidar() {
    return ceValidarDatos(true);
}

$(function () {
    if (typeof activaEventosChequesIngresoEgreso === 'function') {
        activaEventosChequesIngresoEgreso();
    }
    if (typeof activa_eventos_consultaconceptogasto === 'function') {
        activa_eventos_consultaconceptogasto();
    }

    $('#tbody-cheque-emitido-table .fechapago_emitido').each(function () {
        if (!$(this).val()) {
            $(this).val($('#fecha').val());
        }
    });

    $('#consultacuentacajaModal').off('shown.bs.modal.ceCuenta').on('shown.bs.modal.ceCuenta', function () {
        $(this).find('#consultacuentacaja, [autofocus]').first().focus();
    });
    $('#aceptaconsultacuentacajaModal').off('click.ceCuenta').on('click.ceCuenta', function () {
        $('#consultacuentacajaModal').modal('hide');
    });
    $(document).off('click.ceCuentaElige', '.eligeconsultacuentacaja').on('click.ceCuentaElige', '.eligeconsultacuentacaja', function () {
        if (typeof cuentacajaxcodigoEmitido !== 'undefined' && cuentacajaxcodigoEmitido && cuentacajaxcodigoEmitido.length) {
            ceAplicarCuentaElegida($(this));
        }
    });

    $('#ce-tabs .nav-link').on('click', function (e) {
        e.preventDefault();
        var panel = $(this).data('panel');
        if (panel === '#ce-panel-asiento') {
            var error = ceValidarDatosParaAsiento();
            if (error) {
                ceMostrarPanel('#ce-panel-datos');
                ceMostrarErrores(error);
                return;
            }
            ceMostrarErrores('');
            ceMostrarPanel(panel);
            ceAsegurarAsiento();
            return;
        }
        ceMostrarPanel(panel);
    });

    $(document).on('change input', '.montocheque_emitido, .cotizacioncheque_emitido', sumaMonto);

    // Lo que alimenta el asiento: si cambia, hay que rearmarlo antes de grabar.
    $('#empresa_id, #fecha, #conceptogasto_id, #detalle, #centrocosto_id').on('change', function () {
        flModificaAsiento = true;
    });
    $(document).on('change', '#tbody-cheque-emitido-table select, #tbody-cheque-emitido-table input', function () {
        flModificaAsiento = true;
    });
    $(document).on('click', '#agrega_renglon_cheque_emitido, .eliminar_cheque_emitido', function () {
        flModificaAsiento = true;
    });
    $(document).on('click', '.eliminar_cheque_emitido', function () {
        setTimeout(sumaMonto, 0);
    });

    $('#form-general').on('submit', function (e) {
        e.preventDefault();
        ceMostrarErrores('');
        var error = ceValidar();
        if (error) {
            ceMostrarPanel('#ce-panel-datos');
            ceMostrarErrores(error);
            return;
        }
        var $btn = $('#ce-guardar');
        var form = this;
        $btn.prop('disabled', true);
        $('#ce-guardando').removeClass('d-none');

        function liberar() {
            $btn.prop('disabled', false);
            $('#ce-guardando').addClass('d-none');
        }

        ceAsegurarAsiento(function (ok, motivo) {
            if (!ok) {
                liberar();
                ceMostrarPanel('#ce-panel-datos');
                ceMostrarErrores(motivo || 'No se pudo armar el asiento.');
                return;
            }
            var errorAsiento = ceValidarAsientoGrilla();
            if (errorAsiento) {
                liberar();
                ceMostrarPanel('#ce-panel-asiento');
                ceMostrarErrores(errorAsiento);
                return;
            }
            ceEnviar(form, liberar);
        });
    });

    function ceEnviar(form, liberar) {
        $.ajax({
            type: 'POST',
            url: $(form).attr('action'),
            data: new FormData(form),
            processData: false,
            contentType: false,
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').first().val() }
        }).done(function (resp) {
            if (resp && resp.mensaje === 'ok') {
                window.location.href = resp.redirect_url || (carpetaBase + '/caja/cheque');
                return;
            }
            liberar();
            ceMostrarPanel('#ce-panel-datos');
            ceMostrarErrores((resp && resp.errores) || 'No se pudo grabar el cheque.');
        }).fail(function (xhr) {
            liberar();
            ceMostrarPanel('#ce-panel-datos');
            ceMostrarErrores(ceMensajeDeError(xhr, 'No se pudo grabar el cheque.'));
        });
    }

    sumaMonto();
});
