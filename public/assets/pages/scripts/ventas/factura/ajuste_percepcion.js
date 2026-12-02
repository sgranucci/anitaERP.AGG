(function ($) {
    'use strict';

    function meta() {
        return window.AJUSTE_PERCEPCION || {};
    }

    function avisarEmiteNcAjuste() {
        var venta = meta().venta || {};
        var data = {
            id: venta.cliente_id || 0,
            codigo: venta.cliente_codigo || '',
            nombre: venta.cliente || ''
        };
        if (typeof window.avisarClienteSinEmiteNc === 'function') {
            window.avisarClienteSinEmiteNc(data, 'ajuste-percepcion-' + (data.id || '0'));
            return;
        }
        var url = meta().url_editar_cliente || '';
        if (url) {
            window.open(url, '_blank', 'noopener');
        }
        window.alert((window.NOTA_CREDITO_CLIENTE || {}).mensaje
            || 'Este cliente no está autorizado a nota de crédito. Hay que habilitar «Emite NC» en la ficha del cliente.');
    }

    function filasSeleccionadas() {
        var filas = [];
        $('#tabla-ajuste-percepcion tbody tr').each(function () {
            var $tr = $(this);
            var $check = $tr.find('.ajuste-fila-check');
            if (!$check.length || !$check.is(':checked') || $check.is(':disabled')) {
                return;
            }
            var importe = parseFloat($tr.find('.ajuste-importe').val() || '0');
            if (!(importe > 0.009)) {
                return;
            }
            filas.push({
                concepto: $tr.find('.ajuste-concepto').val() || '',
                tasa: parseFloat($tr.find('.ajuste-tasa').val() || '0') || 0,
                baseimponible: parseFloat($tr.find('.ajuste-base').val() || '0') || 0,
                importe: Math.round(importe * 100) / 100,
                impuesto_id: $tr.find('.ajuste-impuesto-id').val() || null,
                provincia_id: $tr.find('.ajuste-provincia-id').val() || null,
                jurisdiccion: $tr.find('.ajuste-jurisdiccion').val() || null,
                tipo: $tr.find('.ajuste-tipo').val() || ''
            });
        });
        return filas;
    }

    function formatoImporte(total) {
        return total.toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function tiposParaAccion(accion) {
        var m = meta();
        return accion === 'cobrar' ? (m.tipos_nd || []) : (m.tipos_nc || []);
    }

    function etiquetaDesdeOption($opt) {
        if (!$opt || !$opt.length) {
            return '';
        }
        return $.trim($opt.text() || '');
    }

    function etiquetaTipo() {
        var $sel = $('#ajuste_tipotransaccion_id');
        var texto = etiquetaDesdeOption($sel.find('option:selected'));
        if (texto) {
            return texto;
        }
        var accion = $('#ajuste_accion').val();
        return accion === 'cobrar' ? 'Nota de débito' : 'Nota de crédito';
    }

    function repoblarTipos(preferirId) {
        var accion = $('#ajuste_accion').val();
        var tipos = tiposParaAccion(accion);
        var $sel = $('#ajuste_tipotransaccion_id');
        // null = cambiar de familia (NC↔ND): no conservar id anterior.
        // undefined = primera carga / old(): usar data-selected si existe.
        var selectedPrev = '';
        if (preferirId === null) {
            selectedPrev = '';
        } else if (preferirId !== undefined && preferirId !== '') {
            selectedPrev = String(preferirId);
        } else {
            selectedPrev = String($sel.data('selected') || $sel.val() || '');
        }
        $sel.empty();
        if (!tipos.length) {
            $sel.append($('<option/>', {
                value: '',
                text: accion === 'cobrar'
                    ? 'No hay ND compatible'
                    : 'No hay NC compatible'
            }));
            $sel.prop('disabled', true);
            return;
        }
        $sel.prop('disabled', false);
        var matched = false;
        tipos.forEach(function (tipo) {
            var id = String(tipo.id || '');
            var abr = tipo.abreviatura || '';
            var nombre = tipo.nombre || '';
            var label = abr && nombre ? (abr + ' — ' + nombre) : (abr || nombre || ('#' + id));
            var $opt = $('<option/>', { value: id, text: label });
            if (selectedPrev && selectedPrev === id) {
                $opt.prop('selected', true);
                matched = true;
            }
            $sel.append($opt);
        });
        if (!matched) {
            $sel.find('option').first().prop('selected', true);
        }
        $sel.data('selected', $sel.val() || '');
    }

    function pintarTotal() {
        var total = 0;
        filasSeleccionadas().forEach(function (f) {
            total += f.importe;
        });
        var texto = formatoImporte(total);
        $('#ajuste-total').text(texto);
        $('#ajuste-total-cabecera').text('$ ' + texto);
        $('#ajuste-tipo-label').text(etiquetaTipo());
        var accion = $('#ajuste_accion').val();
        $('#ajuste-total-ayuda').text(
            accion === 'cobrar'
                ? 'Importe de la nota de débito (solo percepciones seleccionadas).'
                : 'Importe de la nota de crédito (solo percepciones seleccionadas).'
        );
        var tieneTipo = !!$('#ajuste_tipotransaccion_id').val();
        $('#ajuste-submit').prop('disabled', !(total > 0.009) || !tieneTipo);
    }

    function syncAccion(preserveSelected) {
        var accion = $('#ajuste_accion').val();
        var cobrar = accion === 'cobrar';
        $('#ajuste-cobrar-extra').prop('hidden', !cobrar);
        $('#tabla-ajuste-percepcion tbody tr').each(function () {
            var $tr = $(this);
            var $check = $tr.find('.ajuste-fila-check');
            if (!$check.length) {
                return;
            }
            // Bloqueo de negocio (p. ej. CABA fuera de plazo): no rehabilitar.
            if ($tr.attr('data-bloqueada') === '1') {
                return;
            }
            var disponible = parseFloat($tr.find('.ajuste-disponible').val() || '0');
            var $importe = $tr.find('.ajuste-importe');
            if (cobrar) {
                $check.prop('disabled', false);
                $importe.prop('disabled', false).prop('max', '');
                var cobrarVal = parseFloat($tr.find('.ajuste-importe-cobrar').val() || '0');
                if (cobrarVal > 0.009) {
                    $importe.val(cobrarVal.toFixed(2));
                }
            } else {
                var sinSaldo = !(disponible > 0.009);
                if (sinSaldo) {
                    $check.prop('checked', false).prop('disabled', true);
                    $importe.prop('disabled', true);
                } else {
                    $check.prop('disabled', false);
                    $importe.prop('disabled', false).attr('max', disponible);
                    var devolverVal = parseFloat($tr.find('.ajuste-importe-devolver').val() || '0');
                    if (devolverVal > 0.009) {
                        $importe.val(devolverVal.toFixed(2));
                    }
                }
            }
        });
        // Al cambiar devolver/cobrar, no conservar un id de la otra familia.
        repoblarTipos(preserveSelected ? undefined : null);
        pintarTotal();
    }

    function volcarHidden(filas) {
        var $box = $('#ajuste-filas-hidden').empty();
        filas.forEach(function (fila, i) {
            Object.keys(fila).forEach(function (key) {
                var val = fila[key];
                if (val === null || val === undefined) {
                    return;
                }
                $('<input>', {
                    type: 'hidden',
                    name: 'filas[' + i + '][' + key + ']',
                    value: val
                }).appendTo($box);
            });
        });
    }

    function agregarFilaManual() {
        var concepto =($.trim($('#ajuste_nuevo_concepto').val() || ''));
        var tasa = parseFloat($('#ajuste_nuevo_tasa').val() || '0') || 0;
        var base = parseFloat($('#ajuste_nuevo_base').val() || '0') || 0;
        var importe = parseFloat($('#ajuste_nuevo_importe').val() || '0') || 0;
        if (!concepto || !(importe > 0.009)) {
            window.alert('Completá concepto e importe de la percepción a cobrar.');
            return;
        }
        var tipo = concepto.toLowerCase().indexOf('iva') >= 0 ? 'piva' : 'iibb';
        var $tbody = $('#tabla-ajuste-percepcion tbody');
        $tbody.find('td[colspan]').closest('tr').remove();
        var $tr = $('<tr/>');
        $tr.append('<td class="text-center"><input type="checkbox" class="ajuste-fila-check" checked></td>');
        var $td = $('<td/>');
        $td.append(document.createTextNode(concepto));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-concepto', value: concepto }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-tasa', value: tasa }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-base', value: base }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-impuesto-id', value: '' }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-provincia-id', value: '' }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-jurisdiccion', value: '' }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-tipo', value: tipo }));
        $td.append($('<input>', { type: 'hidden', class: 'ajuste-disponible', value: importe }));
        $tr.append($td);
        $tr.append('<td class="text-right">' + tasa.toFixed(2).replace('.', ',') + '</td>');
        $tr.append('<td class="text-right">' + base.toFixed(2).replace('.', ',') + '</td>');
        $tr.append('<td class="text-right">—</td>');
        $tr.append('<td class="text-right">—</td>');
        $tr.append(
            $('<td/>').append(
                $('<input>', {
                    type: 'number',
                    step: '0.01',
                    min: '0.01',
                    class: 'form-control form-control-sm text-right ajuste-importe',
                    value: importe.toFixed(2)
                })
            )
        );
        $tbody.append($tr);
        $('#ajuste_nuevo_concepto').val('');
        $('#ajuste_nuevo_importe').val('0');
        pintarTotal();
    }

    function mostrarOverlay() {
        var overlay = document.getElementById('ajuste-percepcion-overlay');
        if (!overlay) {
            return;
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    $(function () {
        var oldTipo = meta().tipotransaccion_id_old;
        if (oldTipo) {
            $('#ajuste_tipotransaccion_id').data('selected', String(oldTipo));
        }
        // Primera carga: respetar old() / default preferido de la familia actual.
        syncAccion(true);
        $('#ajuste_accion').on('change', function () {
            syncAccion(false);
        });
        $('#ajuste_tipotransaccion_id').on('change', function () {
            $(this).data('selected', $(this).val() || '');
            pintarTotal();
        });
        $('#tabla-ajuste-percepcion').on('change input', '.ajuste-fila-check, .ajuste-importe', pintarTotal);
        $('#ajuste_agregar_fila').on('click', agregarFilaManual);
        $('#form-ajuste-percepcion').on('submit', function (e) {
            var filas = filasSeleccionadas();
            if (!filas.length) {
                e.preventDefault();
                window.alert('Elegí al menos una percepción con importe mayor a cero.');
                return false;
            }
            if (!$('#ajuste_tipotransaccion_id').val()) {
                e.preventDefault();
                window.alert('Elegí el tipo de comprobante a emitir.');
                return false;
            }
            var accion = $('#ajuste_accion').val();
            if (accion === 'devolver') {
                // No cortar acá por Emite NC: el flag de la página puede quedar viejo
                // si lo habilitaron en la ficha. El servidor valida al emitir.
                var ok = true;
                $('#tabla-ajuste-percepcion tbody tr').each(function () {
                    var $tr = $(this);
                    var $check = $tr.find('.ajuste-fila-check');
                    if (!$check.is(':checked') || $check.is(':disabled')) {
                        return;
                    }
                    var disponible = parseFloat($tr.find('.ajuste-disponible').val() || '0');
                    var importe = parseFloat($tr.find('.ajuste-importe').val() || '0');
                    if (importe - disponible > 0.009) {
                        ok = false;
                    }
                });
                if (!ok) {
                    e.preventDefault();
                    window.alert('Al devolver, el importe no puede superar el disponible de la factura.');
                    return false;
                }
            }
            volcarHidden(filas);
            mostrarOverlay();
            return true;
        });

        // Si el servidor devolvió el rechazo de Emite NC, abrir el mismo modal de mostrador.
        var msgEmite = ((window.NOTA_CREDITO_CLIENTE || {}).mensaje || '').toLowerCase();
        if (msgEmite) {
            $('.alert-danger, .alert-warning').each(function () {
                var texto = $.trim($(this).text() || '').toLowerCase();
                if (texto.indexOf('emite nc') !== -1 || (msgEmite && texto.indexOf(msgEmite.slice(0, 40)) !== -1)) {
                    avisarEmiteNcAjuste();
                    return false;
                }
            });
        }

        window.addEventListener('pageshow', function () {
            var overlay = document.getElementById('ajuste-percepcion-overlay');
            if (!overlay) {
                return;
            }
            overlay.classList.add('d-none');
            overlay.style.display = '';
            overlay.setAttribute('aria-hidden', 'true');
        });
    });
})(jQuery);
