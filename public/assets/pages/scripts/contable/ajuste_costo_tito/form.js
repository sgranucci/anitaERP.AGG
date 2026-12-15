(function ($) {
    'use strict';

    var previewListo = false;

    function overlayShow(titulo) {
        var el = document.getElementById('ajuste-costo-tito-overlay');
        if (!el) return;
        if (titulo) {
            var t = document.getElementById('ajuste-costo-tito-titulo');
            if (t) t.textContent = titulo;
        }
        el.classList.remove('d-none');
        el.style.display = 'flex';
        el.setAttribute('aria-hidden', 'false');
    }

    function overlayHide() {
        var el = document.getElementById('ajuste-costo-tito-overlay');
        if (!el) return;
        el.classList.add('d-none');
        el.style.display = '';
        el.setAttribute('aria-hidden', 'true');
    }

    function fmt(n, d) {
        d = typeof d === 'number' ? d : 2;
        var x = Number(n);
        if (!isFinite(x)) return '';
        return x.toLocaleString('es-AR', { minimumFractionDigits: d, maximumFractionDigits: d });
    }

    function token() {
        return $('#form-ajuste-costo-tito input[name="_token"]').val();
    }

    function payloadBase() {
        var comIds = [];
        $('#act-com-tbody input.act-com-check:checked').each(function () {
            comIds.push($(this).val());
        });
        var traIds = [];
        $('#act-tra-tbody input.act-tra-check:checked').each(function () {
            traIds.push($(this).val());
        });
        return {
            _token: token(),
            empresa_id: $('#empresa_id').val() || $('select[name="empresa_id"]').val(),
            articulo_id: $('#articulo_id').val(),
            fecha: $('#fecha').val(),
            importe: $('#importe').val(),
            sentido: $('#sentido').val(),
            cuentacontable_debe_id: $('#cuentacontable_debe_id').val(),
            cuentacontable_haber_id: $('#cuentacontable_haber_id').val(),
            observacion: $('#observacion').val(),
            com_linea_ids: comIds,
            tra_linea_ids: traIds
        };
    }

    function showError(msg) {
        var $e = $('#act-error');
        if (!msg) {
            $e.addClass('d-none').text('');
            return;
        }
        $e.removeClass('d-none').text(msg);
        try {
            $e[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (e) { /* ignore */ }
    }

    function marcarPreviewListo(ok) {
        previewListo = !!ok;
        var $hint = $('#act-aplicar-hint');
        if (ok) {
            $hint.text('Preview listo: revise COM/TRA y Aplicar.');
        } else {
            $hint.text('Primero Previsualizar; después Aplicar.');
        }
    }

    function validarCabecera() {
        var p = payloadBase();
        if (!p.empresa_id) {
            return 'Elija la empresa.';
        }
        if (!p.articulo_id) {
            return 'Resuelva el artículo TITO (SKU + Enter, F1 o lupa). El campo no puede quedar solo con texto.';
        }
        if (!p.fecha) {
            return 'Indique la fecha del ajuste.';
        }
        var importe = parseFloat(String(p.importe || '').replace(',', '.'));
        if (!(importe > 0)) {
            return 'Indique un importe mayor a cero.';
        }
        if (!p.cuentacontable_debe_id) {
            return 'Resuelva la cuenta Debe (código + Enter, F1 o lupa).';
        }
        if (!p.cuentacontable_haber_id) {
            return 'Resuelva la cuenta Haber (código + Enter, F1 o lupa).';
        }
        return '';
    }

    function renderComs(preview) {
        var $tb = $('#act-com-tbody').empty();
        (preview.coms || []).forEach(function (c) {
            var tr = $('<tr/>');
            tr.append(
                $('<td/>').append(
                    $('<input type="checkbox" class="act-com-check" name="com_linea_ids[]"/>')
                        .val(c.linea_id)
                        .prop('checked', !!c.seleccionada)
                )
            );
            tr.append($('<td/>').text(c.fecha || ''));
            tr.append($('<td/>').text(c.com || ''));
            tr.append($('<td class="text-right"/>').text(fmt(c.cantidad, 0)));
            tr.append($('<td class="text-right"/>').text(fmt(c.precio_unitario_pesos_antes, 4)));
            tr.append($('<td class="text-right text-danger"/>').text(fmt(c.importe_ajuste, 2)));
            tr.append($('<td class="text-right"/>').text(fmt(c.precio_unitario_pesos_despues, 4)));
            tr.append($('<td class="text-right"/>').text(fmt(c.importe_pesos_despues, 2)));
            $tb.append(tr);
        });
        $('#act-bloque-com').removeClass('d-none');

        var pa = preview.promedio_antes || {};
        var pd = preview.promedio_despues || {};
        $('#act-promedio-resumen').html(
            'Promedio 3 compras: <strong>' + fmt(pa.precio, 4) + '</strong> → <strong>' +
            fmt(pd.precio, 4) + '</strong>'
        );
    }

    function renderTras(preview) {
        var $tb = $('#act-tra-tbody').empty();
        var tras = preview.tras || [];
        var rango = preview.tra_rango || {};
        $('#act-tra-rango').text(
            (rango.desde || '') + ' … ' + (rango.hasta || '')
        );
        $('#act-tra-aviso').text(preview.aviso_mes_cerrado || '');
        if (tras.length === 0) {
            $('#act-tra-vacio').text('No hay TRA confirmadas de este artículo en el mes de la fecha.');
        } else {
            $('#act-tra-vacio').text('');
        }
        tras.forEach(function (t) {
            var tr = $('<tr/>');
            if (t.requiere_cambio) {
                tr.addClass('table-warning');
            }
            tr.append(
                $('<td/>').append(
                    $('<input type="checkbox" class="act-tra-check" name="tra_linea_ids[]"/>')
                        .val(t.linea_id)
                        .prop('checked', !!t.seleccionada)
                        .attr('data-requiere', t.requiere_cambio ? '1' : '0')
                )
            );
            tr.append($('<td/>').text(t.fecha || ''));
            tr.append($('<td/>').text(t.numero || t.tm_id || ''));
            tr.append($('<td class="text-right"/>').text(fmt(t.cantidad, 0)));
            tr.append($('<td class="text-right"/>').text(fmt(t.precio_antes, 4)));
            tr.append($('<td class="text-right"/>').text(fmt(t.precio_despues, 4)));
            tr.append($('<td class="text-right"/>').text(fmt(t.importe_despues, 2)));
            $tb.append(tr);
        });
        $('#act-bloque-tra').removeClass('d-none');
    }

    function renderAsiento(preview) {
        var $tb = $('#act-asiento-tbody').empty();
        ((preview.asiento || {}).lineas || []).forEach(function (l) {
            var cuenta = l.cuenta || {};
            var label = (cuenta.codigo || '') + ' — ' + (cuenta.nombre || '');
            var tr = $('<tr/>');
            tr.append($('<td/>').text(l.d_h || ''));
            tr.append($('<td/>').text(label));
            tr.append($('<td class="text-right"/>').text(fmt(l.importe, 2)));
            $tb.append(tr);
        });
        $('#act-bloque-asiento').removeClass('d-none');
    }

    function invalidarPreviewPorCambioCabecera() {
        if (!previewListo) return;
        marcarPreviewListo(false);
        showError('');
        $('#act-preview-hint').text('Cambió la cabecera: vuelva a Previsualizar antes de aplicar.');
    }

    function correrPreview() {
        showError('');
        var err = validarCabecera();
        if (err) {
            marcarPreviewListo(false);
            showError(err);
            return;
        }
        overlayShow('Previsualizando…');
        $.ajax({
            url: (window.ajusteCostoTitoUrls || {}).preview,
            method: 'POST',
            data: payloadBase(),
            dataType: 'json'
        }).done(function (resp) {
            if (!resp || !resp.ok) {
                marcarPreviewListo(false);
                showError((resp && resp.error) || 'No se pudo previsualizar.');
                return;
            }
            renderComs(resp.preview);
            renderTras(resp.preview);
            renderAsiento(resp.preview);
            marcarPreviewListo(true);
            $('#act-preview-hint').text('Preview listo. Revise COM / TRA y aplique.');
        }).fail(function (xhr) {
            marcarPreviewListo(false);
            var msg = (xhr.responseJSON && xhr.responseJSON.error) || xhr.statusText || 'Error al previsualizar';
            showError(msg);
        }).always(overlayHide);
    }

    function sugerirCuentasSiVacias() {
        var empresaId = $('#empresa_id').val() || $('select[name="empresa_id"]').val();
        var articuloId = $('#articulo_id').val();
        if (!empresaId || !articuloId) return;
        var debeVacio = !$('#cuentacontable_debe_id').val();
        var haberVacio = !$('#cuentacontable_haber_id').val();
        if (!debeVacio && !haberVacio) return;

        $.ajax({
            url: (window.ajusteCostoTitoUrls || {}).sugerirCuentas,
            method: 'POST',
            data: { _token: token(), empresa_id: empresaId, articulo_id: articuloId },
            dataType: 'json'
        }).done(function (resp) {
            if (!resp || !resp.ok || !resp.cuentas) return;
            var d = resp.cuentas.debe;
            var h = resp.cuentas.haber;
            if (debeVacio && d) {
                $('#cuentacontable_debe_id').val(d.id);
                $('#cuentacontable_debe_id').closest('.tm-cuentacontable-campo')
                    .find('.codigocuentacontable').val(d.codigo);
                $('#cuentacontable_debe_id').closest('.tm-cuentacontable-campo')
                    .find('.nombrecuentacontable').val(d.nombre);
            }
            if (haberVacio && h) {
                $('#cuentacontable_haber_id').val(h.id);
                $('#cuentacontable_haber_id').closest('.tm-cuentacontable-campo')
                    .find('.codigocuentacontable').val(h.codigo);
                $('#cuentacontable_haber_id').closest('.tm-cuentacontable-campo')
                    .find('.nombrecuentacontable').val(h.nombre);
            }
        });
    }

    $(function () {
        if (typeof window.activa_eventos_consultaarticulo === 'function') {
            window.activa_eventos_consultaarticulo();
        }
        if (typeof window.activa_eventos_consultacuentacontable === 'function') {
            window.activa_eventos_consultacuentacontable();
        }

        $('#btn-preview-ajuste-costo-tito, #btn-preview-ajuste-costo-tito-footer').on('click', function () {
            correrPreview();
        });

        $('#articulo_id').on('change', function () {
            invalidarPreviewPorCambioCabecera();
            sugerirCuentasSiVacias();
        });
        $(document).on('articulo:elegido', function () {
            invalidarPreviewPorCambioCabecera();
            sugerirCuentasSiVacias();
        });

        $('#importe, #fecha, #sentido, #empresa_id, #cuentacontable_debe_id, #cuentacontable_haber_id')
            .on('change input', invalidarPreviewPorCambioCabecera);

        $('#act-com-todas').on('click', function () {
            $('#act-com-tbody .act-com-check').prop('checked', true);
        });
        $('#act-com-ninguna').on('click', function () {
            $('#act-com-tbody .act-com-check').prop('checked', false);
        });
        $('#act-tra-todas').on('click', function () {
            $('#act-tra-tbody .act-tra-check').prop('checked', true);
        });
        $('#act-tra-ninguna').on('click', function () {
            $('#act-tra-tbody .act-tra-check').prop('checked', false);
        });
        $('#act-tra-cambios').on('click', function () {
            $('#act-tra-tbody .act-tra-check').each(function () {
                $(this).prop('checked', $(this).attr('data-requiere') === '1');
            });
        });

        $('#form-ajuste-costo-tito').on('submit', function (ev) {
            showError('');
            var err = validarCabecera();
            if (err) {
                ev.preventDefault();
                showError(err);
                return false;
            }
            if (!previewListo) {
                ev.preventDefault();
                showError('Primero pulse Previsualizar y revise las COM. Después Aplicar ajuste.');
                return false;
            }
            var comN = $('#act-com-tbody input.act-com-check:checked').length;
            if (comN < 1) {
                ev.preventDefault();
                showError('Marque al menos una COM en el preview.');
                return false;
            }
            if (!window.confirm('¿Aplicar el ajuste? Se actualizarán COM, asiento y TRA marcadas.')) {
                ev.preventDefault();
                return false;
            }
            overlayShow('Aplicando ajuste…');
            return true;
        });

        window.addEventListener('pageshow', overlayHide);
    });
})(jQuery);
