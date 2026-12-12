var cuentacontablexcodigo;
var nombrexcodigo;
var codigoxcodigo;
var ptrCuentacontableContext;
var consultaCuentaContableTimer = null;
var consultaCuentaContableAjax = null;
var CONSULTA_CUENTACONTABLE_DEBOUNCE_MS = 280;
/** Cache en memoria de centros de costo por cuenta (misma pestaña; evita GET repetidos). */
var cacheCentrosCostoPorCuenta = {};
var abriendoModalCuentaContable = false;
/** Apertura por tipeo en el asiento: no seleccionar el texto (el siguiente número lo pisaría). */
var consultaCuentaContableCaretAlFinal = false;

function cuentaContableEstaInhabilitada(data) {
    if (!data) {
        return false;
    }
    return data.inhabilitada === true || data.inhabilitada === 1 || data.inhabilitada === '1';
}

function mensajeCuentaContableInhabilitada(data) {
    var codigo = data && data.codigo ? String(data.codigo) : '';
    var nombre = data && data.nombre ? String(data.nombre) : '';
    var quien = (codigo + ' ' + nombre).trim();
    return 'La cuenta' + (quien ? ' ' + quien : '') + ' está inhabilitada. No se puede imputar.';
}

function esTeclaF1CuentaContable(e) {
    return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
}

function modalCuentaContableAbierto() {
    var $modal = $('#consultacuentaModal');
    return abriendoModalCuentaContable
        || ($modal.length > 0 && ($modal.hasClass('show') || $modal.hasClass('in') || $modal.is(':visible')));
}

/**
 * El asiento se pinta dos veces (solapa Conceptos y solapa Asiento) con el mismo
 * data-concepto / data-debe-gasto-idx. Si el nodo original ya no está, hay que
 * volver al mismo panel: .first() cae en Conceptos y deja vacía la fila que
 * el operador estaba cargando.
 */
function editorCuentaContableVivoEnPanel($ctx, selector) {
    var $panel = ($ctx && $ctx.length) ? $ctx.closest('.cp-asiento-preview-target') : $();
    var panelId = $panel.attr('id') || '';
    var $candidatos = $(selector).filter(function () {
        return document.contains(this);
    });
    if (panelId) {
        var $enPanel = $candidatos.filter(function () {
            return $(this).closest('.cp-asiento-preview-target').attr('id') === panelId;
        });
        if ($enPanel.length) {
            return $enPanel.first();
        }
    }
    return $candidatos.first();
}

/**
 * Si el preview del asiento reemplazó el DOM mientras el modal estaba abierto,
 * el ptr queda en un nodo muerto: reubicar por data-concepto-ivacompra-id
 * o data-debe-gasto-idx, en el mismo panel.
 */
function contextoCuentaContableVivo($ctx) {
    if ($ctx && $ctx.length && document.contains($ctx.get(0))) {
        return $ctx;
    }
    var conceptoId = 0;
    if ($ctx && $ctx.length) {
        conceptoId = parseInt($ctx.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
        if (conceptoId <= 0) {
            conceptoId = parseInt($ctx.closest('[data-concepto-ivacompra-id]').attr('data-concepto-ivacompra-id') || '0', 10) || 0;
        }
    }
    if (conceptoId <= 0 && $ctx && $ctx.length) {
        conceptoId = parseInt($ctx.closest('tr').attr('data-concepto-id') || '0', 10) || 0;
    }
    if (conceptoId > 0) {
        var $vivo = editorCuentaContableVivoEnPanel(
            $ctx,
            '.cp-asiento-cuenta-editable[data-concepto-ivacompra-id="' + conceptoId + '"]'
        );
        if ($vivo.length) {
            return $vivo;
        }
        var $previewIe = $('#ie-cp-preview-asiento tr.ie-cp-linea-gasto[data-concepto-id="' + conceptoId + '"] .tm-cuentacontable-campo');
        if ($previewIe.length && document.contains($previewIe.get(0))) {
            return $previewIe.first();
        }
    }
    var debeIdx = 0;
    if ($ctx && $ctx.length) {
        debeIdx = parseInt($ctx.attr('data-debe-gasto-idx') || '0', 10) || 0;
        if (debeIdx <= 0) {
            debeIdx = parseInt($ctx.closest('[data-debe-gasto-idx]').attr('data-debe-gasto-idx') || '0', 10) || 0;
        }
    }
    if (debeIdx > 0) {
        var $vivoGasto = editorCuentaContableVivoEnPanel(
            $ctx,
            '.cp-asiento-cuenta-editable[data-debe-gasto-idx="' + debeIdx + '"]'
        );
        if ($vivoGasto.length) {
            return $vivoGasto;
        }
    }
    return ($ctx && $ctx.length) ? $ctx : null;
}

function empresaIdParaConsultaCuentaContable($ctx) {
    var empresaId = 0;

    if ($ctx && $ctx.length) {
        var $tr = $ctx.is('tr') ? $ctx : $ctx.closest('tr');
        if ($tr.length && $tr.find('.empresa').length) {
            empresaId = parseInt($tr.find('.empresa').val(), 10) || 0;
        }
    }

    if (!empresaId && $ctx && $ctx.length) {
        var $bloquePlan = $ctx.closest('.param-cuenta-contable-cfg');
        if ($bloquePlan.length) {
            empresaId = parseInt($bloquePlan.find('.empresa-plan-cuentacontable').val(), 10) || 0;
        }
    }

    if (!empresaId) {
        empresaId = parseInt($('#consultaempresa_id').val(), 10) || 0;
    }
    if (!empresaId) {
        empresaId = parseInt($('#empresa_id').val(), 10) || 0;
    }
    // Clientes / proveedores (y cualquier pantalla): si la empresa viene vacía,
    // usar siempre empresa_id=1. Si el form trae empresa (AGG), esa manda.
    if (!empresaId) {
        empresaId = 1;
    }

    return empresaId;
}

function contextoDesdeInputCodigoCuentaContable($input) {
    var $ctx = $input.closest('.tm-cuentacontable-campo');
    if (!$ctx.length) {
        $ctx = $input.closest('tr');
    }
    return $ctx.length ? $ctx : null;
}

function actualizarLinkEditarCuentaContable($ctx, cuentaId) {
    if (!$ctx || !$ctx.length) {
        return;
    }
    var $link = $ctx.find('.btn-link-editar-cuentacontable');
    if (!$link.length) {
        return;
    }
    var id = parseInt(cuentaId, 10) || 0;
    if (id > 0) {
        $link.attr('href', carpetaBase + '/contable/cuentacontable/' + id + '/editar?origen=modal_consulta&vista=consulta').removeClass('d-none');
    } else {
        $link.attr('href', '#').addClass('d-none');
    }
}

function aplicarCuentaContableEnContexto($ctx, data) {
    $ctx = contextoCuentaContableVivo($ctx);
    if ($ctx && $ctx.length) {
        // Código/nombre antes del change: el preview del CP lee esos campos al sincronizar.
        var $codigoCtx = $ctx.find('.codigocuentacontable').first();
        if (!$codigoCtx.length) {
            $codigoCtx = $ctx.find('.codigoasiento').first();
        }
        $codigoCtx.val(data.codigo);
        $ctx.find('.nombrecuentacontable').first().val(data.nombre).attr('title', data.nombre || '');
        $ctx.find('.cuentacontable_id_previa').val(data.id);
        $ctx.find('.codigo_previo').val(data.codigo);
        $ctx.find('.codigo_previo_cuentacontable').val(data.codigo);
        actualizarLinkEditarCuentaContable($ctx, data.id);
        $ctx.find('.cuentacontable_id').first().val(data.id).trigger('change');
        // Contexto de grilla/campo: no tocar otros .tm-cuentacontable-campo del form.
        return;
    }

    $('#codigocuentacontable').val(data.codigo);
    $('#nombrecuentacontable').val(data.nombre);
    $('#cuentacontable_id').val(data.id).trigger('change');
    actualizarLinkEditarCuentaContable($('.tm-cuentacontable-campo').first(), data.id);
}

function limpiarCuentaContableEnContexto($ctx) {
    if ($ctx && $ctx.length) {
        $ctx.find('.cuentacontable_id').first().val('');
        $ctx.find('.codigocuentacontable').first().val('');
        $ctx.find('.nombrecuentacontable').first().val('').attr('title', '');
        $ctx.find('.cuentacontable_id_previa').val('');
        $ctx.find('.codigo_previo').val('');
        actualizarLinkEditarCuentaContable($ctx, 0);
        return;
    }

    $('#cuentacontable_id').val('');
    $('#codigocuentacontable').val('');
    $('#nombrecuentacontable').val('');
    actualizarLinkEditarCuentaContable($('.tm-cuentacontable-campo').first(), 0);
}

function refrescarCentroCostoTrasCuenta($ctx, data) {
    if (!$ctx || !$ctx.length) {
        return;
    }

    var $tr = $ctx.is('tr') ? $ctx : $ctx.closest('tr');
    var $ccAsiento = $tr.find('.centrocostoasiento');
    var tieneCcAsiento = $ccAsiento.length > 0;
    if (!$tr.length || (!$tr.find('.centrocosto').length && !tieneCcAsiento)) {
        return;
    }

    var $codigo = $tr.find('.codigocuentacontable').first();
    if (!$codigo.length) {
        $codigo = $tr.find('.codigoasiento').first();
    }
    if (!$codigo.length) {
        return;
    }

    var cuentaId = parseInt((data && data.id) || $tr.find('.cuentacontable_id').first().val(), 10) || 0;
    if (cuentaId <= 0) {
        return;
    }

    if (data && data.manejaccosto !== undefined) {
        var manejaCc = data.manejaccosto === 'S' || data.manejaccosto === '1' || data.manejaccosto === 1;
        $tr.attr('data-manejaccosto', manejaCc ? 'S' : 'N');
        if (!manejaCc) {
            if (tieneCcAsiento) {
                $ccAsiento.empty().append('<option value="0" selected>Sin CC</option>').attr('readonly', true);
            } else {
                $tr.find('.centrocosto').empty().append('<option value="0" selected>Sin CC</option>').attr('readonly', true);
                $tr.find('.centrocosto_id_previo').val('0');
            }
            return;
        }
        if (tieneCcAsiento) {
            $ccAsiento.attr('readonly', false);
        } else {
            $tr.find('.centrocosto').attr('readonly', false);
        }
    }

    if (tieneCcAsiento && typeof completarCentroCostoAsiento === 'function') {
        var ccPrevioAsiento = parseInt($tr.find('.centrocostoasiento_id_previo').val() || '0', 10) || 0;
        var esperaAsiento = completarCentroCostoAsiento($codigo.get(0), cuentaId, ccPrevioAsiento);
        if (typeof marcaAsientoLineaManual === 'function') {
            marcaAsientoLineaManual($tr);
        }
        return esperaAsiento;
    }

    if (typeof completarCentroCosto === 'function') {
        return completarCentroCosto($codigo.get(0), cuentaId, 0);
    }

    if (typeof leeCentroCosto === 'function') {
        $tr.find('.codigo_previo').val('');
        leeCentroCosto($codigo.get(0));
    }
}

function sincronizarPrevioCentroCosto($sel, id) {
    var valor = parseInt(id || '0', 10) > 0 ? String(parseInt(id, 10)) : '0';
    $sel.closest('tr').find('.centrocostoasiento_id_previo, .centrocosto_id_previo').val(valor);
}

/**
 * Llena el select con los centros cargados en la cuenta.
 * Si hay uno solo y no había elección, lo deja seleccionado.
 */
function llenarSelectCentrosCostoCuenta($sel, data, centrocostoId) {
    centrocostoId = parseInt(centrocostoId || '0', 10) || 0;
    if (!$sel || !$sel.length) {
        return { maneja: false, id: 0, cantidad: 0, auto: false };
    }

    if (data === 'No maneja centro de costo' || data === 'Cuenta inexistente' || !$.isArray(data)) {
        $sel.empty().append('<option value="0" selected>Sin CC</option>').attr('readonly', true);
        sincronizarPrevioCentroCosto($sel, 0);
        return { maneja: false, id: 0, cantidad: 0, auto: false };
    }

    var reales = [];
    $.each(data, function (_, value) {
        var id = parseInt(value && value.id || '0', 10) || 0;
        if (id > 0) {
            reales.push(value);
        }
    });
    reales.sort(function (a, b) {
        var ca = parseInt(a.codigo, 10) || 0;
        var cb = parseInt(b.codigo, 10) || 0;
        if (ca !== cb) {
            return ca - cb;
        }
        return String(a.nombre || '').localeCompare(String(b.nombre || ''), 'es');
    });

    var elegido = 0;
    var auto = false;
    if (centrocostoId > 0) {
        $.each(reales, function (_, value) {
            if ((parseInt(value.id, 10) || 0) === centrocostoId) {
                elegido = centrocostoId;
            }
        });
    }
    if (elegido <= 0 && reales.length === 1) {
        elegido = parseInt(reales[0].id, 10) || 0;
        auto = elegido > 0;
    }

    $sel.empty().attr('readonly', false);
    if (reales.length !== 1) {
        $sel.append('<option value="">— Seleccione CC —</option>');
    }
    $.each(reales, function (_, value) {
        var id = parseInt(value.id, 10) || 0;
        var texto = $.trim((value.codigo || '') + (value.nombre ? '-' + value.nombre : ''));
        var $opt = $('<option/>').val(String(id)).text(texto || String(id));
        if (id === elegido) {
            $opt.prop('selected', true);
        }
        $sel.append($opt);
    });
    if (elegido <= 0 && centrocostoId > 0) {
        $sel.append($('<option/>').val(String(centrocostoId)).text(String(centrocostoId)).prop('selected', true));
        elegido = centrocostoId;
    }
    if (elegido > 0) {
        $sel.val(String(elegido));
    }
    sincronizarPrevioCentroCosto($sel, elegido);

    return { maneja: true, id: elegido, cantidad: reales.length, auto: auto };
}

function cargarCentrosCostoEnSelect($sel, cuentaId, centrocostoId) {
    var diferido = $.Deferred();
    cuentaId = parseInt(cuentaId || '0', 10) || 0;
    centrocostoId = parseInt(centrocostoId || '0', 10) || 0;
    if (!$sel || !$sel.length || cuentaId <= 0) {
        diferido.resolve({ maneja: false, id: 0, cantidad: 0, auto: false });
        return diferido.promise();
    }

    var cacheKey = String(cuentaId) + '|' + String(centrocostoId > 0 ? centrocostoId : 0);
    if (Object.prototype.hasOwnProperty.call(cacheCentrosCostoPorCuenta, cacheKey)) {
        diferido.resolve(llenarSelectCentrosCostoCuenta($sel, cacheCentrosCostoPorCuenta[cacheKey], centrocostoId));
        return diferido.promise();
    }

    var url = carpetaBase + '/contable/cuentacontable/leercuentacontablecentrocosto/' + cuentaId;
    if (centrocostoId > 0) {
        url += '?incluir=' + centrocostoId;
    }

    $.get(url).done(function (data) {
        cacheCentrosCostoPorCuenta[cacheKey] = data;
        diferido.resolve(llenarSelectCentrosCostoCuenta($sel, data, centrocostoId));
    }).fail(function () {
        diferido.resolve({ maneja: false, id: centrocostoId, cantidad: 0, auto: false });
    });

    return diferido.promise();
}

function abrirListaCentroCosto(el) {
    if (!el) {
        return;
    }
    var $el = $(el);
    setTimeout(function () {
        if ($el.hasClass('select2-hidden-accessible')) {
            try {
                $el.select2('open');
            } catch (errOpen) {
                // ignore
            }
            return;
        }
        try {
            el.focus();
        } catch (errFocus) {
            // ignore
        }
        if (typeof el.showPicker === 'function') {
            try {
                el.showPicker();
            } catch (errPicker) {
                // ignore
            }
        }
    }, 40);
}

window.llenarSelectCentrosCostoCuenta = llenarSelectCentrosCostoCuenta;
window.cargarCentrosCostoEnSelect = cargarCentrosCostoEnSelect;
window.abrirListaCentroCosto = abrirListaCentroCosto;

function buscar_datos(consulta) {
    if (consultaCuentaContableAjax && consultaCuentaContableAjax.readyState !== 4) {
        consultaCuentaContableAjax.abort();
    }

    var empresa_id = empresaIdParaConsultaCuentaContable(ptrCuentacontableContext);
    var texto = (consulta === undefined || consulta === null) ? '' : String(consulta);

    consultaCuentaContableAjax = $.ajax({
        url: carpetaBase+'/contable/cuentacontable/consultacuentacontable',
        type: 'POST',
        dataType: 'json',
	    headers: {
        	'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    	},
        data: {
            consulta: texto,
            empresa_id: empresa_id
        },
    })
    .done(function(respuesta) {
        var html = '';
        if (respuesta && typeof respuesta === 'object' && respuesta.data !== undefined) {
            html = respuesta.data;
        } else if (typeof respuesta === 'string') {
            try {
                var parsed = JSON.parse(respuesta);
                html = parsed.data || '';
            } catch (e) {
                html = respuesta;
            }
        }
        $('#datoscuentas').html(html);
    })
    .fail (function(xhr, status) {
        if (status !== 'abort') {
            console.log("error");
        }
    });
}

function programarBusquedaCuentaContable(consulta) {
    clearTimeout(consultaCuentaContableTimer);
    consultaCuentaContableTimer = setTimeout(function () {
        buscar_datos(consulta);
    }, CONSULTA_CUENTACONTABLE_DEBOUNCE_MS);
}

function resolverPorCodigoCuentaContable(codigo, $ctx, onDone) {
    // Abrir el modal dispara blur del código: no resolver ni limpiar mientras abre/está abierto.
    if (modalCuentaContableAbierto()) {
        if (typeof onDone === 'function') {
            onDone(false, $ctx);
        }
        return;
    }

    $ctx = contextoCuentaContableVivo($ctx);
    var codigoNuevo = $.trim(codigo);
    var empresaId = empresaIdParaConsultaCuentaContable($ctx);
    var codigoAnt = ($ctx && $ctx.length) ? $.trim($ctx.find('.codigo_previo').first().val() || '') : '';

    if (!codigoNuevo) {
        limpiarCuentaContableEnContexto($ctx);
        if (typeof onDone === 'function') {
            onDone(false, $ctx);
        }
        return;
    }

    if (!empresaId) {
        alert('Debe ingresar empresa');
        if (typeof onDone === 'function') {
            onDone(false, $ctx);
        }
        return;
    }

    var urlCta = carpetaBase + '/contable/cuentacontable/leercuentacontableporcodigo/' + empresaId + '/' + encodeURIComponent(codigoNuevo);

    $.get(urlCta, function(data) {
        if (cuentaContableEstaInhabilitada(data)) {
            alert(mensajeCuentaContableInhabilitada(data));
            limpiarCuentaContableEnContexto($ctx);
            if (typeof onDone === 'function') {
                onDone(false, $ctx);
            }
            return;
        }
        if (data && data.id > 0) {
            aplicarCuentaContableEnContexto($ctx, data);

            var esperaCc = (codigoNuevo !== codigoAnt)
                ? refrescarCentroCostoTrasCuenta($ctx, data)
                : null;
            $.when(esperaCc).always(function () {
                if (typeof onDone === 'function') {
                    onDone(true, $ctx);
                }
            });
        } else {
            alert('No existe la cuenta');

            if ($ctx && $ctx.length && $ctx.is('tr') && $ctx.find('.cuentacontable_id_previa').length
                && !($ctx.closest('#cuenta-table').length)) {
                $ctx.remove();
            }

            limpiarCuentaContableEnContexto($ctx);
            if (typeof onDone === 'function') {
                onDone(false, $ctx);
            }
        }
    }).fail(function() {
        limpiarCuentaContableEnContexto($ctx);
        if (typeof onDone === 'function') {
            onDone(false, $ctx);
        }
    });
}

function abrirModalConsultaCuentaContableDesdeContexto($ctx, opciones) {
    $ctx = contextoCuentaContableVivo($ctx);
    ptrCuentacontableContext = $ctx && $ctx.length ? $ctx : null;
    cuentacontablexcodigo = $ctx && $ctx.length ? $ctx.find('.cuentacontable_id').first() : $('#cuentacontable_id');
    nombrexcodigo = $ctx && $ctx.length ? $ctx.find('.nombrecuentacontable').first() : $('#nombrecuentacontable');
    codigoxcodigo = $ctx && $ctx.length ? $ctx.find('.codigocuentacontable').first() : $('#codigocuentacontable');

    var empresaId = empresaIdParaConsultaCuentaContable($ctx);

    if (empresaId > 0) {
        abriendoModalCuentaContable = true;
        consultaCuentaContableCaretAlFinal = !!(opciones && opciones.caretAlFinal);
        $('#consultaempresa_id').val(empresaId);
        // Conservar el último texto de búsqueda y re-filtrar (no dejar texto ≠ grilla).
        clearTimeout(consultaCuentaContableTimer);
        var textoBusqueda = String($('#consultacuentacontable').val() || '').trim();
        $('#consultacuentaModal').modal('show');
        buscar_datos(textoBusqueda);
    } else {
        alert('Debe ingresar empresa');
    }
}

// Si pulsamos Enter en un input no envía el formulario, salvo códigos de consulta operativa.
$(document)
    .off('keydown.noEnterSubmitCuentacontable', 'input')
    .on('keydown.noEnterSubmitCuentacontable', 'input', function (e) {
        if (e.which !== 13 && e.key !== 'Enter') {
            return;
        }
        var $el = $(this);
        // Estos campos validan por código con Enter (handlers en consulta.js).
        if (
            $el.hasClass('codigoproveedor') || $el.is('#codigoproveedor') ||
            $el.hasClass('codigoconcepto_solicitudpago') || $el.is('#concepto_solicitudpago_id_codigo') ||
            $el.hasClass('codigodeposito') ||
            $el.hasClass('sku') || $el.hasClass('codigoarticulo') ||
            $el.hasClass('codigocuentacontable') || $el.is('#codigocuentacontable') ||
            $el.hasClass('codigoasiento') ||
            $el.is('#consultacuentacontable') ||
            $el.is('#consultaproveedor') ||
            $el.is('#consultadeposito, #consultapuntoventa, #consultatipotransaccionventa, #consultacuentacaja, #consultalistaprecio') ||
            $el.hasClass('codigopuntoventa') ||
            $el.hasClass('codigocuentacaja') ||
            $el.hasClass('codigolistaprecio') ||
            $el.hasClass('abreviaturatipotransaccionventa')
        ) {
            return;
        }
        e.preventDefault();
        return false;
    });

// Enter en código cuenta: capture para ganar a bloqueos globales.
document.addEventListener('keydown', function (e) {
    if (!(e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13)) {
        return;
    }
    var target = e.target;
    if (!target || target.readOnly || target.disabled) {
        return;
    }
    if (!target.classList.contains('codigocuentacontable') && target.id !== 'codigocuentacontable') {
        return;
    }
    // La grilla del asiento contable mueve el foco y borra el renglón vacío.
    if (target.closest && target.closest('#cuenta-table')) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    var $input = $(target);
    $input.data('cta-enter-procesado', 1);
    resolverPorCodigoCuentaContable($input.val(), contextoDesdeInputCodigoCuentaContable($input));
}, true);

$(document)
    .off('keydown.ctaCodigoCuentaEnter', '.codigocuentacontable, #codigocuentacontable')
    .on('keydown.ctaCodigoCuentaEnter', '.codigocuentacontable, #codigocuentacontable', function (e) {
        if (e.which !== 13 && e.key !== 'Enter') {
            return;
        }
        if ($(this).closest('#cuenta-table').length) {
            return;
        }
        if ($(this).data('cta-enter-procesado')) {
            e.preventDefault();
            e.stopPropagation();
            return;
        }
        $(this).data('cta-enter-procesado', 1);
        e.preventDefault();
        e.stopPropagation();
        resolverPorCodigoCuentaContable($(this).val(), contextoDesdeInputCodigoCuentaContable($(this)));
    });

document.addEventListener('keydown', function (e) {
    if (!esTeclaF1CuentaContable(e)) {
        return;
    }
    var target = e.target;
    if (!target || (!target.classList.contains('codigocuentacontable') && target.id !== 'codigocuentacontable')) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    if ($('#consultacuentaModal').hasClass('show') || $('#consultacuentaModal').is(':visible')) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    abrirModalConsultaCuentaContableDesdeContexto(contextoDesdeInputCodigoCuentaContable($(target)));
}, true);

$(document).off('keyup.consultactaBuscar input.consultactaBuscar', '#consultacuentacontable')
    .on('keyup.consultactaBuscar input.consultactaBuscar', '#consultacuentacontable', function (e) {
        if (e.which === 13 || e.key === 'Enter') {
            return;
        }
        programarBusquedaCuentaContable($(this).val());
    });

function elegirPrimeraCuentaContableDelModal() {
    var $btn = $('#datoscuentas .eligeconsultacuentacontable').first();
    if (!$btn.length) {
        return false;
    }
    var el = $btn.get(0);
    if (el && typeof el.click === 'function') {
        el.click();
        return true;
    }
    $btn.trigger('click');
    return true;
}

/** Enter en buscador: solo si hay un único resultado. */
function elegirUnicaCuentaContableDelModal() {
    var $btns = $('#datoscuentas .eligeconsultacuentacontable');
    if ($btns.length !== 1) {
        return false;
    }
    return elegirPrimeraCuentaContableDelModal();
}

function manejarEnterBuscadorCuentaContable(e) {
    if (!(e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13)) {
        return;
    }
    var target = e.target;
    if (!target || target.id !== 'consultacuentacontable') {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === 'function') {
        e.stopImmediatePropagation();
    }
    var textoBuscador = String(target.value || '').trim();
    if (textoBuscador === '' && borrarUltimaLineaAsientoSiCuentaVaciaDesdeModal()) {
        return;
    }
    if (!elegirUnicaCuentaContableDelModal()) {
        programarBusquedaCuentaContable(textoBuscador);
    }
}

/** Enter en el buscador vacío: cierra el modal y borra la última línea sin cuenta. */
function borrarUltimaLineaAsientoSiCuentaVaciaDesdeModal() {
    var $ctx = (typeof ptrCuentacontableContext !== 'undefined' && ptrCuentacontableContext)
        ? $(ptrCuentacontableContext)
        : $();
    var desdeAsientoAbm = $ctx.length && $ctx.closest('#cuenta-table').length > 0;
    var desdeAsientoExterno = window.__asientoConsultaCuentaOrigen === true;

    if (!desdeAsientoAbm && !desdeAsientoExterno) {
        return false;
    }

    var borro = false;
    if (desdeAsientoAbm && typeof window.asientoBorrarUltimaLineaSiCuentaVacia === 'function') {
        borro = window.asientoBorrarUltimaLineaSiCuentaVacia() === true;
    } else if (desdeAsientoExterno && typeof window.asientoExternoBorrarUltimaLineaSiCuentaVacia === 'function') {
        borro = window.asientoExternoBorrarUltimaLineaSiCuentaVacia() === true;
    }

    if (!borro) {
        return false;
    }

    $('#consultacuentaModal').modal('hide');
    return true;
}

document.addEventListener('keydown', manejarEnterBuscadorCuentaContable, true);

$(document)
    .off('keydown.consultaCtaEnter', '#consultacuentacontable')
    .on('keydown.consultaCtaEnter', '#consultacuentacontable', manejarEnterBuscadorCuentaContable);

$(document)
    .off('submit.consultaCtaEnter', '#consultacuentaModal form')
    .on('submit.consultaCtaEnter', '#consultacuentaModal form', function (e) {
        e.preventDefault();
        elegirPrimeraCuentaContableDelModal();
        return false;
    });

/**
 * Al tipear en el código abre el modal de consulta (sin F1), igual que el ABM de asiento.
 * Cubre facturas de proveedor, preview IE IVA y cualquier .codigocuentacontable.
 */
function abrirConsultaCuentaContableAlTipear($input) {
    if (!$input || !$input.length) {
        return;
    }
    var el = $input.get(0);
    if (!el || el.readOnly || el.disabled) {
        return;
    }
    var texto = $.trim(el.value || '');
    if (texto === '' || $input.data('cta-pegado-codigo') === 1) {
        return;
    }
    var $ctx = contextoDesdeInputCodigoCuentaContable($input);
    if (!(empresaIdParaConsultaCuentaContable($ctx) > 0)) {
        return;
    }
    $('#consultacuentacontable').val(texto);
    if (modalCuentaContableAbierto()) {
        if (typeof buscar_datos === 'function') {
            buscar_datos(texto);
        }
        return;
    }
    $(document).trigger('cuentacontable:antes-abrir-consulta', [$ctx, $input]);
    abrirModalConsultaCuentaContableDesdeContexto($ctx, { caretAlFinal: true });
}

function activa_eventos_consulta_cuentacontable()
{
    $(document)
        .off('input.consultactaAbre', '.codigocuentacontable, #codigocuentacontable')
        .on('input.consultactaAbre', '.codigocuentacontable, #codigocuentacontable', function () {
            abrirConsultaCuentaContableAlTipear($(this));
        });

    $(document)
        .off('change.consultacta blur.consultacta', '.codigocuentacontable')
        .on('change.consultacta blur.consultacta', '.codigocuentacontable', function (event) {
            var $input = $(this);
            if ($input.data('cta-enter-procesado')) {
                $input.removeData('cta-enter-procesado');
                return;
            }
            if (modalCuentaContableAbierto()) {
                return;
            }

            var pegado = $input.data('cta-pegado-codigo') === 1;
            if (pegado) {
                $input.removeData('cta-pegado-codigo');
            }

            var $ctx = contextoDesdeInputCodigoCuentaContable($input);
            var esCampoTm = $ctx && $ctx.length && $ctx.hasClass('tm-cuentacontable-campo');
            var tipoEvento = event.type;

            // tm-cuentacontable-campo: solo blur (change se ignora para no duplicar).
            if (tipoEvento !== 'blur' && esCampoTm && !pegado) {
                return;
            }

            if ($input.data('cta-validar-pendiente')) {
                return;
            }
            $input.data('cta-validar-pendiente', 1);
            window.setTimeout(function () {
                $input.removeData('cta-validar-pendiente');
                if (!document.contains($input[0])) {
                    return;
                }
                // Alt-tab: el foco vuelve al mismo campo. No validar el código a medio tipear.
                if (!pegado && (!document.hasFocus() || document.activeElement === $input[0])) {
                    return;
                }
                if (modalCuentaContableAbierto()) {
                    return;
                }

                var codigoActual = $.trim($input.val() || '');
                var codigoPrevio = ($ctx && $ctx.length)
                    ? $.trim($ctx.find('.codigo_previo').first().val() || '')
                    : '';

                if (tipoEvento === 'blur') {
                    if (!esCampoTm) {
                        if (!$ctx || !$ctx.length || codigoActual === codigoPrevio) {
                            return;
                        }
                    }
                } else if (esCampoTm && !pegado) {
                    return;
                }

                resolverPorCodigoCuentaContable($input.val(), $ctx);
            }, 0);
        });

    $(document)
        .off('click.consultacta', '.consultacuentacontable')
        .on('click.consultacta', '.consultacuentacontable', function (event) {
            event.preventDefault();
            abriendoModalCuentaContable = true;

            var $ctx = $(this).closest('.tm-cuentacontable-campo');
            if (!$ctx.length) {
                $ctx = $(this).closest('tr');
            }

            abrirModalConsultaCuentaContableDesdeContexto($ctx.length ? $ctx : null);
        });

    $('#consultacuentaModal')
        .off('shown.bs.modal.consultacta')
        .on('shown.bs.modal.consultacta', function () {
            abriendoModalCuentaContable = false;
            var $buscar = $('#consultacuentacontable');
            var texto = String($buscar.val() || '').trim();
            // Reaplicar filtro por si el show llegó antes que el POST.
            buscar_datos(texto);
            var caretAlFinal = consultaCuentaContableCaretAlFinal;
            consultaCuentaContableCaretAlFinal = false;
            setTimeout(function () {
                var el = $buscar.get(0);
                if (!el) {
                    return;
                }
                el.focus();
                if (caretAlFinal) {
                    var len = String(el.value || '').length;
                    try {
                        el.setSelectionRange(len, len);
                    } catch (e) {}
                    return;
                }
                if (String(el.value || '').trim() !== '') {
                    $buscar.trigger('select');
                }
            }, 0);
        })
        .off('hidden.bs.modal.consultacta')
        .on('hidden.bs.modal.consultacta', function () {
            abriendoModalCuentaContable = false;
            clearTimeout(consultaCuentaContableTimer);
            // Conservar texto de búsqueda para la próxima apertura (F1).
        });

    $('#aceptaconsultacuentaModal').off('click.consultacta').on('click.consultacta', function () {
        if (!elegirPrimeraCuentaContableDelModal()) {
            $('#consultacuentaModal').modal('hide');
        }
    });

    $(document)
        .off('click.filaConsultaCuenta', '#datoscuentas tr')
        .on('click.filaConsultaCuenta', '#datoscuentas tr', function (event) {
            if ($(event.target).closest('a, button, input, label').length) {
                return;
            }
            var $btn = $(this).find('.eligeconsultacuentacontable').first();
            if (!$btn.length) {
                return;
            }
            event.preventDefault();
            $btn.get(0).click();
        });

    $(document).off('click.eligeconsultacuentacontable').on('click.eligeconsultacuentacontable', '.eligeconsultacuentacontable', function () {
        var $tr = $(this).closest('tr');
        var data = {
            id: $.trim($tr.find('.cuentacontable_id').first().text()),
            codigo: $.trim($tr.find('.codigocuentacontable').first().text()),
            nombre: $.trim($tr.find('.nombrecuentacontable').first().text()),
        };

        if (window.ptrIeCpFilaCuentaConcepto && window.ptrIeCpFilaCuentaConcepto.length
            && typeof window.ieComprobanteIvaAplicarCuenta === 'function') {
            window.ieComprobanteIvaAplicarCuenta(data.id, data.codigo, data.nombre);
            $('#consultacuentaModal').modal('hide');
            return;
        }

        var $ctx = contextoCuentaContableVivo(ptrCuentacontableContext);
        if (!$ctx || !$ctx.length) {
            $ctx = null;
        }

        // Un solo apply sobre el nodo vivo (evita escribir en DOM reemplazado por el preview).
        if ($ctx && $ctx.length) {
            aplicarCuentaContableEnContexto($ctx, data);
            var esperaCcModal = refrescarCentroCostoTrasCuenta($ctx, data);
            if ($ctx.closest('#cuenta-table').length && typeof window.asientoEnfocarSiguienteTrasCuenta === 'function') {
                $.when(esperaCcModal).always(function () {
                    window.asientoEnfocarSiguienteTrasCuenta($ctx);
                });
            }
            ptrCuentacontableContext = $ctx;
            cuentacontablexcodigo = $ctx.find('.cuentacontable_id').first();
            nombrexcodigo = $ctx.find('.nombrecuentacontable').first();
            codigoxcodigo = $ctx.find('.codigocuentacontable').first();
        } else if (cuentacontablexcodigo && cuentacontablexcodigo.length && document.contains(cuentacontablexcodigo.get(0))) {
            cuentacontablexcodigo.val(data.id);
            if (nombrexcodigo && nombrexcodigo.length) {
                nombrexcodigo.val(data.nombre);
            }
            if (codigoxcodigo && codigoxcodigo.length) {
                codigoxcodigo.val(data.codigo);
            }
            cuentacontablexcodigo.parents('tr').find('.cuentacontable_id_previa').val(data.id);
            cuentacontablexcodigo.parents('tr').find('.codigo_previo').val(data.codigo);
            actualizarLinkEditarCuentaContable(cuentacontablexcodigo.closest('tr'), data.id);
            cuentacontablexcodigo.trigger('change');
        } else {
            $('#codigocuentacontable').val(data.codigo);
            $('#nombrecuentacontable').val(data.nombre);
            $('#cuentacontable_id').val(data.id).trigger('change');
        }

        $('#consultacuentaModal').modal('hide');
    });
}

/** Código copiado de un PDF u otro asiento: 211010-001, con guión tipográfico o salto de línea final. */
function codigoCuentaDesdePegado(texto) {
    var t = String(texto || '')
        .replace(/[\u2010\u2011\u2012\u2013\u2014\u2212]/g, '-')
        .replace(/\u00a0/g, ' ')
        .trim();
    if (t === '' || /[\r\n\t]/.test(t)) {
        return null;
    }
    t = t.replace(/\s+/g, '');
    if (!/^\d{3,}(?:-\d{1,6})?$/.test(t)) {
        return null;
    }
    return t;
}

document.addEventListener('paste', function (e) {
    var target = e.target;
    if (!target || !target.classList) {
        return;
    }
    var esCodigo = target.classList.contains('codigocuentacontable')
        || target.classList.contains('codigoasiento')
        || target.id === 'codigocuentacontable';
    if (!esCodigo || target.readOnly || target.disabled) {
        return;
    }
    var clipboard = e.clipboardData;
    if (!clipboard) {
        return;
    }
    var codigo = codigoCuentaDesdePegado(clipboard.getData('text') || '');
    if (codigo === null) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    target.value = codigo;
    $(target).data('cta-pegado-codigo', 1);
    target.dispatchEvent(new Event('input', { bubbles: true }));
    $(target).trigger('change');
}, true);

// Alias legacy (sin guión bajo) usado por CP / configs.
window.activa_eventos_consulta_cuentacontable = activa_eventos_consulta_cuentacontable;
window.activa_eventos_consultacuentacontable = activa_eventos_consulta_cuentacontable;

$(function () {
    if (typeof activa_eventos_consulta_cuentacontable === 'function') {
        activa_eventos_consulta_cuentacontable();
    }
});
