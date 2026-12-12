function empresaIdConsultaCuentacaja() {
    if (typeof window.empresaIdConsultaCuentacajaOverride === 'function') {
        var over = window.empresaIdConsultaCuentacajaOverride();
        if (over !== undefined && over !== null) {
            return String(over);
        }
    }
    var $emp = $('#empresa_id');
    if (!$emp.length || String($emp.val() || '').trim() === '') {
        $emp = $('#wz_empresa_id');
    }
    if (typeof window.GASTRONOMIA !== 'undefined' && window.GASTRONOMIA.empresaId) {
        return String(window.GASTRONOMIA.empresaId);
    }
    if (typeof window.ESTACIONAMIENTO !== 'undefined' && window.ESTACIONAMIENTO.empresaId) {
        return String(window.ESTACIONAMIENTO.empresaId);
    }
    if (typeof window.FACTURACION_LOCAL !== 'undefined' && window.FACTURACION_LOCAL.empresaId) {
        return String(window.FACTURACION_LOCAL.empresaId);
    }
    if (!$emp.length) {
        return '';
    }
    var v = parseInt(String($emp.val() || '0'), 10);
    return v > 0 ? String(v) : '';
}

function htmlFilasConsultaCuentacaja(respuesta) {
    if (respuesta && typeof respuesta === 'object') {
        return respuesta.data || '';
    }
    var resp = String(respuesta || '').trim();
    if (resp === '') {
        return '';
    }
    try {
        var parsed = JSON.parse(resp);
        return (parsed && parsed.data) ? parsed.data : '';
    } catch (e) {
        if (resp.indexOf('<tr') >= 0) {
            return resp;
        }
        return '';
    }
}

function buscar_datos_cuentacaja(consulta) {
    var empresa_id = empresaIdConsultaCuentacaja();
    var usocuentacaja_id = '';
    if (typeof window.GASTRONOMIA !== 'undefined' && parseInt(window.GASTRONOMIA.usocuentacajaGastronomiaId, 10) > 0) {
        usocuentacaja_id = parseInt(window.GASTRONOMIA.usocuentacajaGastronomiaId, 10);
    }
    if (typeof window.ESTACIONAMIENTO !== 'undefined' && parseInt(window.ESTACIONAMIENTO.usocuentacajaEstacionamientoId, 10) > 0) {
        usocuentacaja_id = parseInt(window.ESTACIONAMIENTO.usocuentacajaEstacionamientoId, 10);
    }
    if (typeof window.FACTURACION_LOCAL !== 'undefined' && parseInt(window.FACTURACION_LOCAL.usocuentacajaLocalId, 10) > 0) {
        usocuentacaja_id = parseInt(window.FACTURACION_LOCAL.usocuentacajaLocalId, 10);
    }

    $('#datoscuentacaja').html('<tr><td colspan="10" class="text-muted">Buscando…</td></tr>');
    $.ajax({
        url: carpetaBase + '/caja/cuentacaja/consultacuentacaja',
        type: 'POST',
        dataType: 'json',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: {
            consulta: consulta || '',
            empresa_id: empresa_id,
            usocuentacaja_id: usocuentacaja_id,
            excluir_cuentas_solo_automaticas:
                typeof window.GASTRONOMIA !== 'undefined' || typeof window.ESTACIONAMIENTO !== 'undefined' ? 1 : 0,
            solo_tarjeta: window.consultaCuentacajaSoloTarjeta ? 1 : 0,
        },
    })
        .done(function (respuesta) {
            var html = htmlFilasConsultaCuentacaja(respuesta);
            if (!html) {
                html = '<tr><td colspan="10" class="text-muted">Sin resultados'
                    + (empresa_id ? ' para la empresa seleccionada' : '')
                    + '</td></tr>';
            }
            $('#datoscuentacaja').html(html);
        })
        .fail(function () {
            $('#datoscuentacaja').html('<tr><td colspan="10" class="text-danger">Error al consultar cuentas de caja</td></tr>');
        });
}

$('input').keydown(function (e) {
    var keyCode = e.which;
    if (keyCode == 13) {
        if ($(this).closest('#cuenta-table').length
            || $(this).closest('#cheque-emitido-table').length
            || $(this).closest('#fl-modal-var').length
            || $(this).closest('#tbody-fl-cuenta-table').length
            || $(this).is('#consultacuentacaja')
            || $(this).is('#consultapuntoventa')
            || $(this).is('#consultadeposito')
            || $(this).is('#consultatipotransaccionventa')
            || $(this).is('#consultalistaprecio')
            || $(this).is('#consultacuentacontable')
            || $(this).is('#consultatalle')
            || $(this).is('#consultacolor')
            || $(this).is('#consultacombinacion')
            || $(this).hasClass('codigopuntoventa')
            || $(this).hasClass('codigodeposito')
            || $(this).hasClass('codigocuentacaja')
            || $(this).hasClass('codigolistaprecio')
            || $(this).hasClass('abreviaturatipotransaccionventa')
            || $(this).hasClass('codigocuentacontable')
            || $(this).hasClass('codigotalle')
            || $(this).hasClass('codigocolor')
            || $(this).hasClass('codigocombinacion')
            || $(this).hasClass('codigocliente')) {
            return;
        }
        e.preventDefault();
        return false;
    }
});

function elegirPrimeraCuentacajaDelModal() {
    var $btn = $('#datoscuentacaja .eligeconsultacuentacaja').first();
    if ($btn.length) {
        $btn.trigger('click');
        return true;
    }
    return false;
}

/** Enter en el buscador: elige solo si la búsqueda dejó una única cuenta. */
function elegirUnicaCuentacajaDelModal() {
    var $btns = $('#datoscuentacaja .eligeconsultacuentacaja');
    if ($btns.length !== 1) {
        return false;
    }
    return elegirPrimeraCuentacajaDelModal();
}

$(document).on('keyup', '#consultacuentacaja', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
        return;
    }
    buscar_datos_cuentacaja(String($(this).val() || '').trim());
});

$(document).on('keydown', '#consultacuentacaja', function (e) {
    if (e.which !== 13 && e.key !== 'Enter') {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    if (!elegirUnicaCuentacajaDelModal()) {
        buscar_datos_cuentacaja(String($(this).val() || '').trim());
    }
});

$(document).on('submit', '#consultacuentacajaModal form', function (e) {
    e.preventDefault();
    elegirPrimeraCuentacajaDelModal();
});

$(document)
    .off('click.filaConsultaCuentacaja', '#datoscuentacaja tr')
    .on('click.filaConsultaCuentacaja', '#datoscuentacaja tr', function (event) {
        if ($(event.target).closest('a, button, input, label').length) {
            return;
        }
        var $btn = $(this).find('.eligeconsultacuentacaja').first();
        if (!$btn.length) {
            return;
        }
        event.preventDefault();
        $btn.trigger('click');
    });

$('#consultacuentacajaModal')
    .off('shown.bs.modal.consultaCaja')
    .on('shown.bs.modal.consultaCaja', function () {
        var input = document.getElementById('consultacuentacaja');
        window.setTimeout(function () {
            var modal = document.getElementById('consultacuentacajaModal');
            if (!modal || !modal.classList.contains('show') || !input || input.disabled) {
                return;
            }
            input.focus();
            if (input.value && typeof input.select === 'function') {
                input.select();
            }
        }, 0);
        buscar_datos_cuentacaja(String(input ? input.value : '').trim());
    });

$('#aceptaconsultacuentacajaModal').on('click', function () {
    if (!elegirPrimeraCuentacajaDelModal()) {
        $('#consultacuentacajaModal').modal('hide');
    }
});

var ptrCuentacaja_id;
var ptrCodigoCuentacaja;
var ptrDescripcionCuentacaja;

function usocuentacajaIdConsulta() {
    if (typeof window.GASTRONOMIA !== 'undefined' && parseInt(window.GASTRONOMIA.usocuentacajaGastronomiaId, 10) > 0) {
        return parseInt(window.GASTRONOMIA.usocuentacajaGastronomiaId, 10);
    }
    if (typeof window.ESTACIONAMIENTO !== 'undefined' && parseInt(window.ESTACIONAMIENTO.usocuentacajaEstacionamientoId, 10) > 0) {
        return parseInt(window.ESTACIONAMIENTO.usocuentacajaEstacionamientoId, 10);
    }
    if (typeof window.FACTURACION_LOCAL !== 'undefined' && parseInt(window.FACTURACION_LOCAL.usocuentacajaLocalId, 10) > 0) {
        return parseInt(window.FACTURACION_LOCAL.usocuentacajaLocalId, 10);
    }
    return 0;
}

function actualizarLinkEditarCuentacaja($ctx, cuentaId) {
    if (!$ctx || !$ctx.length) {
        return;
    }
    var $link = $ctx.find('.btn-link-editar-cuentacaja');
    if (!$link.length) {
        return;
    }
    var id = parseInt(cuentaId, 10) || 0;
    if (id > 0) {
        $link.attr(
            'href',
            carpetaBase + '/caja/cuentacaja/' + id + '/editar?origen=modal_consulta&vista=consulta'
        ).removeClass('d-none');
    } else {
        $link.attr('href', '#').addClass('d-none');
    }
}

function asignarCuentacajaConsulta($ctx, data) {
    if (!$ctx || !$ctx.length || !data) {
        return;
    }
    $ctx.find('.cuentacaja_id').val(data.id || '');
    $ctx.find('.codigocuentacaja').val(data.codigo || '').removeAttr('data-cuentacaja-invalido');
    $ctx.find('.descripcioncuentacaja').val(data.nombre || '');
    if (data.moneda_id) {
        $ctx.closest('tr').find('.ri-medio-moneda').val(data.moneda_id);
    }
    actualizarLinkEditarCuentacaja($ctx, data.id);
    $ctx.find('.cuentacaja_id').trigger('change');
}

function limpiarCuentacajaConsulta($ctx, mantenerCodigo) {
    if (!$ctx || !$ctx.length) {
        return;
    }
    $ctx.find('.cuentacaja_id').val('').trigger('change');
    if (!mantenerCodigo) {
        $ctx.find('.codigocuentacaja').val('');
    }
    $ctx.find('.descripcioncuentacaja').val('');
    actualizarLinkEditarCuentacaja($ctx, 0);
}

function contextoCampoConsultaCuentacaja($el) {
    var $ctx = $($el).closest('.tm-cuentacaja-campo');
    if ($ctx.length) {
        return $ctx;
    }
    return $($el).closest('tr');
}

function leerCuentacajaPorCodigoConsulta(codigo, $ctx) {
    var cod = String(codigo || '').trim();
    if (!cod) {
        limpiarCuentacajaConsulta($ctx, false);
        return;
    }
    var empresaId = empresaIdConsultaCuentacaja();
    var usoId = usocuentacajaIdConsulta();
    var params = {};
    if (empresaId) {
        params.empresa_id = empresaId;
    }
    if (usoId > 0) {
        params.usocuentacaja_id = usoId;
    }

    $.ajax({
        url: carpetaBase + '/caja/cuentacaja/leercuentacajaporcodigo/' + encodeURIComponent(cod),
        type: 'GET',
        dataType: 'json',
        data: params,
    })
        .done(function (data) {
            if (data && parseInt(data.id, 10) > 0) {
                asignarCuentacajaConsulta($ctx, {
                    id: data.id,
                    codigo: data.codigo,
                    nombre: data.nombre,
                    moneda_id: data.moneda_id,
                });
                return;
            }
            $ctx.find('.codigocuentacaja').attr('data-cuentacaja-invalido', '1');
            limpiarCuentacajaConsulta($ctx, true);
        })
        .fail(function () {
            $ctx.find('.codigocuentacaja').attr('data-cuentacaja-invalido', '1');
            limpiarCuentacajaConsulta($ctx, true);
        });
}

/**
 * Lupa / F1 / elegir / blur-código para .tm-cuentacaja-campo (REX, POS local, etc.).
 * Idempotente: se puede llamar al agregar filas.
 */
function activa_eventos_consultacuentacaja() {
    $(document)
        .off('click.consultaCuentacaja', '.consultacuentacaja')
        .on('click.consultaCuentacaja', '.consultacuentacaja', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $ctx = contextoCampoConsultaCuentacaja(this);
            ptrCuentacaja_id = $ctx.find('.cuentacaja_id');
            ptrCodigoCuentacaja = $ctx.find('.codigocuentacaja');
            ptrDescripcionCuentacaja = $ctx.find('.descripcioncuentacaja');
            $('#consultacuentacajaModal').modal('show');
        });

    $(document)
        .off('click.eligeConsultaCuentacaja', '.eligeconsultacuentacaja')
        .on('click.eligeConsultaCuentacaja', '.eligeconsultacuentacaja', function (e) {
            if (!ptrCuentacaja_id || !ptrCuentacaja_id.length) {
                return;
            }
            e.preventDefault();
            var $tr = $(this).closest('tr');
            var $ctx = ptrCuentacaja_id.closest('.tm-cuentacaja-campo, tr');
            asignarCuentacajaConsulta($ctx, {
                id: $tr.find('.cuentacaja_id').text().trim(),
                codigo: $tr.find('.codigo').text().trim(),
                nombre: $tr.find('.nombre').text().trim(),
                moneda_id: $tr.find('.moneda_id').text().trim(),
            });
            $('#consultacuentacajaModal').modal('hide');
        });

    $(document)
        .off('keydown.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja')
        .on('keydown.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja', function (e) {
            if (e.key === 'F1' || e.keyCode === 112) {
                e.preventDefault();
                $(this).closest('.tm-cuentacaja-campo').find('.consultacuentacaja').trigger('click');
                return;
            }
            if (e.which === 13 || e.key === 'Enter') {
                // Enter avanza (enter-campos); el blur resuelve en silencio.
                return;
            }
        });

    $(document)
        .off('blur.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja')
        .on('blur.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja', function () {
            if ($('#consultacuentacajaModal').hasClass('show')) {
                return;
            }
            var $ctx = contextoCampoConsultaCuentacaja(this);
            var idActual = parseInt(String($ctx.find('.cuentacaja_id').val() || '0'), 10) || 0;
            if (idActual > 0) {
                return;
            }
            leerCuentacajaPorCodigoConsulta($(this).val(), $ctx);
        });

    $(document)
        .off('input.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja')
        .on('input.consultaCuentacajaCod', '.tm-cuentacaja-campo .codigocuentacaja', function () {
            var $ctx = contextoCampoConsultaCuentacaja(this);
            $ctx.find('.cuentacaja_id').val('');
            $ctx.find('.descripcioncuentacaja').val('');
            $(this).removeAttr('data-cuentacaja-invalido');
            actualizarLinkEditarCuentacaja($ctx, 0);
        });
}

window.activa_eventos_consultacuentacaja = activa_eventos_consultacuentacaja;
