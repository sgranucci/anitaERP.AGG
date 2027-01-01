(function ($) {
    'use strict';

    /** @type {Object.<string, Array>} uid → etiquetas */
    var porLinea = {};
    /** @type {Object.<string, Object>} uid → emisión AP {separa_unidadmedida_id, cant_unid_separa, unidades[]} */
    var emisionPorLinea = {};
    var uidActivo = null;
    var uidSeq = 0;
    var apModalUid = null;

    function $panel() {
        return $('#ms-panel-etiquetas-surmar');
    }

    function $workbench() {
        return $('#ms-surmar-workbench');
    }

    function tiposPiqueo() {
        var raw = String($panel().data('tipos') || 'AP,DES,TRA');
        return raw.split(',').map(function (t) { return String(t).trim().toUpperCase(); }).filter(Boolean);
    }

    function empresaEsSurmar() {
        if (String($panel().data('surmar-activo') || '') !== '1') {
            return false;
        }
        var empSurmar = parseInt($panel().data('empresa-surmar'), 10) || 3;
        var emp = parseInt($('#empresa_id').val(), 10) || 0;
        return emp === empSurmar;
    }

    function abreviaturaTipo() {
        if (typeof window.msTipoTransaccionMeta === 'function') {
            return String(window.msTipoTransaccionMeta().abreviatura || '').trim().toUpperCase();
        }
        return String($('#tipotransaccion_stock_id_abreviatura').val() || '').trim().toUpperCase();
    }

    function debeMostrar() {
        return empresaEsSurmar() && tiposPiqueo().indexOf(abreviaturaTipo()) !== -1;
    }

    function setMsg(text, ok) {
        var $m = $('#ms_etiqueta_msg');
        $m.text(text || '');
        $m.removeClass('text-danger text-success');
        if (text) {
            $m.addClass(ok ? 'text-success' : 'text-danger');
        }
    }

    function filasItems() {
        return $('#tabla-items-movimientostock tbody tr.item-pedido');
    }

    function ensureUid($tr) {
        var uid = String($tr.attr('data-ms-uid') || '');
        if (!uid) {
            uidSeq += 1;
            uid = 'msl-n-' + uidSeq + '-' + Date.now();
            $tr.attr('data-ms-uid', uid);
        }
        if (!porLinea[uid]) {
            porLinea[uid] = [];
        }
        return uid;
    }

    function ensureAllUids() {
        filasItems().each(function () {
            ensureUid($(this));
        });
    }

    function etiquetasDe(uid) {
        if (!uid) {
            return [];
        }
        if (!porLinea[uid]) {
            porLinea[uid] = [];
        }
        return porLinea[uid];
    }

    function etiquetasActivas() {
        return etiquetasDe(uidActivo);
    }

    function actualizarBadges() {
        filasItems().each(function () {
            var $tr = $(this);
            var uid = ensureUid($tr);
            var n = etiquetasDe(uid).length;
            $tr.find('.ms-etiq-badge').text(String(n));
            if (n > 0) {
                $tr.find('.ms-etiq-badge').removeClass('badge-secondary').addClass('badge-info');
            } else {
                $tr.find('.ms-etiq-badge').removeClass('badge-info').addClass('badge-secondary');
            }
        });
    }

    function actualizarCtx() {
        var $ctx = $('#ms_etiqueta_linea_ctx');
        if (!uidActivo) {
            $ctx.html('Seleccioná un renglón a la izquierda para piquear sus etiquetas.');
            return;
        }
        var $tr = filasItems().filter('[data-ms-uid="' + uidActivo + '"]').first();
        var nro = $tr.find('.item').val() || '?';
        var sku = String($tr.find('.codigoarticulo').val() || '').trim();
        var desc = String($tr.find('.descripcionarticulo').val() || '').trim();
        var txt = 'Renglón <strong>#' + $('<div>').text(nro).html() + '</strong>';
        if (sku) {
            txt += ' — SKU <code>' + $('<div>').text(sku).html() + '</code>';
        }
        if (desc) {
            txt += ' <span class="text-muted">' + $('<div>').text(desc).html() + '</span>';
        }
        $ctx.html(txt);
    }

    function renderPanel() {
        var $tb = $('#ms-tbody-etiquetas-surmar');
        $tb.empty();
        var etiquetas = etiquetasActivas();
        var total = 0;
        if (!uidActivo) {
            $tb.append('<tr class="ms-etiq-empty"><td colspan="5" class="text-center text-muted">Seleccioná un renglón.</td></tr>');
        } else if (!etiquetas.length) {
            $tb.append('<tr class="ms-etiq-empty"><td colspan="5" class="text-center text-muted">Sin etiquetas en este renglón.</td></tr>');
        } else {
            etiquetas.forEach(function (e) {
                total += parseFloat(e.peso_neto) || 0;
                $tb.append(
                    '<tr data-id="' + e.etiqueta_id + '">' +
                    '<td>' + e.etiqueta_id + '</td>' +
                    '<td>' + $('<div>').text(e.sku || '').html() + '</td>' +
                    '<td class="text-right">' + (parseFloat(e.peso_neto) || 0).toFixed(2) + '</td>' +
                    '<td>' + $('<div>').text(e.lote_proveedor || '—').html() + '</td>' +
                    '<td class="text-center text-nowrap">' +
                    '<button type="button" class="btn-accion-tabla ms-etiq-reimprimir" title="Reimprimir" data-id="' + e.etiqueta_id + '">' +
                    '<i class="fa fa-print"></i></button>' +
                    '<button type="button" class="btn-accion-tabla ms-etiq-quitar" title="Quitar" data-id="' + e.etiqueta_id + '">' +
                    '<i class="fa fa-times-circle text-danger"></i></button></td></tr>'
                );
            });
        }
        $('#ms_etiqueta_total_neto').text(total.toFixed(2));
        actualizarBadges();
        actualizarCtx();
    }

    function syncHiddens() {
        var $h = $('#ms-etiquetas-consumo-hiddens');
        $h.empty();
        if (!debeMostrar()) {
            syncEmisionHiddens();
            return;
        }
        ensureAllUids();
        filasItems().each(function (idx) {
            var uid = ensureUid($(this));
            etiquetasDe(uid).forEach(function (e) {
                $h.append(
                    '<input type="hidden" name="etiquetas_consumo_linea[' + idx + '][]" value="' + e.etiqueta_id + '">'
                );
            });
        });
        syncEmisionHiddens();
    }

    function setScanEnabled(on) {
        $('#ms_etiqueta_scan, #ms_etiqueta_agregar').prop('disabled', !on || !uidActivo);
    }

    function seleccionar($tr, opts) {
        if (!$tr || !$tr.length || !debeMostrar()) {
            return;
        }
        opts = opts || {};
        ensureAllUids();
        uidActivo = ensureUid($tr);
        filasItems().removeClass('ms-linea-activa');
        $tr.addClass('ms-linea-activa');
        setScanEnabled(true);
        renderPanel();
        actualizarEmisionUi();
        setMsg('');
        // El foco del renglón (SKU, kilos, F1) no se mueve al lector.
        // Solo al hacer clic en la fila, fuera de un campo, se prepara el escaneo.
        if (opts.enfocarScan) {
            $('#ms_etiqueta_scan').trigger('focus');
        }
    }

    function seleccionarPrimeraSiHaceFalta() {
        if (!debeMostrar()) {
            return;
        }
        ensureAllUids();
        var $activo = filasItems().filter('.ms-linea-activa').first();
        if ($activo.length) {
            seleccionar($activo);
            return;
        }
        if (uidActivo && filasItems().filter('[data-ms-uid="' + uidActivo + '"]').length) {
            seleccionar(filasItems().filter('[data-ms-uid="' + uidActivo + '"]').first());
            return;
        }
        var $first = filasItems().first();
        if ($first.length) {
            seleccionar($first);
        } else {
            uidActivo = null;
            setScanEnabled(false);
            renderPanel();
        }
    }

    function esAp() {
        return abreviaturaTipo() === 'AP';
    }

    function fechaHoyYmd() {
        var d = new Date();
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var dd = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + mm + '-' + dd;
    }

    function addDaysYmd(ymd, days) {
        if (!ymd || !(Number(days) > 0)) {
            return '';
        }
        var parts = String(ymd).split('-');
        if (parts.length !== 3) {
            return '';
        }
        var d = new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])));
        if (isNaN(d.getTime())) {
            return '';
        }
        d.setUTCDate(d.getUTCDate() + Number(days));
        var mm = String(d.getUTCMonth() + 1).padStart(2, '0');
        var dd = String(d.getUTCDate()).padStart(2, '0');
        return d.getUTCFullYear() + '-' + mm + '-' + dd;
    }

    function calcularFechaVtoDesdeArticulo(vencimientoEnDias) {
        return addDaysYmd(fechaHoyYmd(), vencimientoEnDias);
    }

    function setAyudaFechaVtoAp(dias) {
        var $ayuda = $('#ms_ap_etiq_vto_ayuda');
        if (!$ayuda.length) {
            return;
        }
        if (Number(dias) > 0) {
            $ayuda.text('Calculada con ' + Number(dias) + ' días de vencimiento del artículo. Se puede cambiar.');
        } else {
            $ayuda.text('El artículo no tiene días de vencimiento. Cargá la fecha a mano.');
        }
    }

    function aplicarFechaVtoAp(dias) {
        var vto = calcularFechaVtoDesdeArticulo(dias);
        if (vto) {
            $('#ms_ap_etiq_vto').val(vto);
        }
        setAyudaFechaVtoAp(dias);
    }

    function $trFechaVtoAp() {
        if (!apModalUid) {
            return $();
        }
        return filasItems().filter('[data-ms-uid="' + apModalUid + '"]').first();
    }

    function precargarFechaVtoApModal($tr, emi) {
        var ultima = emi && Array.isArray(emi.unidades) && emi.unidades.length
            ? String(emi.unidades[emi.unidades.length - 1].fecha_vto || '')
            : '';
        if (ultima) {
            $('#ms_ap_etiq_vto').val(ultima);
            setAyudaFechaVtoAp(parseInt($tr.attr('data-vencimientoendia'), 10) || 0);
            return;
        }
        var diasAttr = parseInt($tr.attr('data-vencimientoendia'), 10) || 0;
        if (diasAttr > 0) {
            aplicarFechaVtoAp(diasAttr);
            return;
        }
        var artId = parseInt($tr.find('.articulo_id').val(), 10) || 0;
        if (artId <= 0) {
            aplicarFechaVtoAp(0);
            return;
        }
        var base = window.carpetaBase || '';
        $.getJSON(base + '/stock/leerunarticulo/' + artId)
            .done(function (data) {
                var dias = parseInt(data && data.vencimientoendia, 10) || 0;
                $tr.attr('data-vencimientoendia', String(dias));
                if (!$('#ms_ap_etiq_vto').val()) {
                    aplicarFechaVtoAp(dias);
                }
            })
            .fail(function () {
                aplicarFechaVtoAp(0);
            });
    }

    function toggleLayout(show) {
        var $wb = $workbench();
        var $colItems = $('#ms-surmar-col-items');
        var $colEtiq = $('#ms-surmar-col-etiq');
        var $p = $panel();
        if (show) {
            $wb.addClass('ms-surmar-activo');
            $colItems.removeClass('col-12').addClass('col-12 col-lg-7');
            $colEtiq.show();
            $p.show();
        } else {
            $wb.removeClass('ms-surmar-activo');
            $colItems.removeClass('col-lg-7').addClass('col-12');
            $colEtiq.hide();
            $p.hide();
            filasItems().removeClass('ms-linea-activa');
            uidActivo = null;
        }
        $('#ms-ap-emision-wrap').toggle(show && esAp());
    }

    function togglePanel() {
        var show = debeMostrar();
        if (!$panel().length) {
            return;
        }
        toggleLayout(show);
        renderHijas();
        if (!show) {
            // No borrar piqueo ni emisión: un change de empresa/tipo al abrir
            // la edición dejaba el AP sin las etiquetas ya leídas.
            syncHiddens();
            setMsg('');
            setScanEnabled(false);
            actualizarBadges();
            actualizarEmisionUi();
            return;
        }
        ensureAllUids();
        rehidratarSiMemoriaVacia();
        seleccionarPrimeraSiHaceFalta();
        syncHiddens();
        actualizarEmisionUi();
    }

    function memoriaPiqueoVacia() {
        var vacia = true;
        Object.keys(porLinea).forEach(function (uid) {
            if ((porLinea[uid] || []).length) {
                vacia = false;
            }
        });
        return vacia;
    }

    function memoriaEmisionVacia() {
        var vacia = true;
        Object.keys(emisionPorLinea).forEach(function (uid) {
            var emi = emisionPorLinea[uid];
            if (emi && Array.isArray(emi.unidades) && emi.unidades.length) {
                vacia = false;
            }
        });
        return vacia;
    }

    function rehidratarSiMemoriaVacia() {
        if (memoriaPiqueoVacia()) {
            hidratarInicial();
        }
        if (esAp() && memoriaEmisionVacia()) {
            hidratarEmisionOld();
            if (memoriaEmisionVacia()) {
                aplicarEmisionDesdeHijas(hijasEmitidas);
            }
        }
    }

    function emisionDe(uid) {
        if (!uid) {
            return null;
        }
        return emisionPorLinea[uid] || null;
    }

    function ensureEmision(uid) {
        if (!uid) {
            return null;
        }
        if (!emisionPorLinea[uid]) {
            var defSepara = parseInt($('#ms-ap-separa-default').val(), 10) || 2;
            emisionPorLinea[uid] = {
                separa_unidadmedida_id: defSepara,
                cant_unid_separa: 1,
                unidades: []
            };
        }
        return emisionPorLinea[uid];
    }

    function actualizarEmisionUi() {
        var showAp = debeMostrar() && esAp();
        $('#ms-ap-emision-wrap').toggle(showAp);
        var $btn = $('#ms_ap_abrir_emision');
        $btn.prop('disabled', !showAp || !uidActivo);
        var emi = uidActivo ? emisionDe(uidActivo) : null;
        var n = emi && Array.isArray(emi.unidades) ? emi.unidades.length : 0;
        var cant = emi ? (parseInt(emi.cant_unid_separa, 10) || 0) : 0;
        var txt = '';
        if (showAp && uidActivo) {
            if (n > 0) {
                txt = 'Emisión: ' + n + (cant ? ' / ' + cant : '') + ' unidad(es)';
                var $opt = $('#ms_ap_etiq_separa option[value="' + (emi.separa_unidadmedida_id || '') + '"]');
                var abr = $opt.data('abrev') || $opt.text() || '';
                if (abr) {
                    txt += ' — ' + String(abr).trim();
                }
            } else {
                txt = 'Sin emisión cargada para este renglón.';
            }
        }
        $('#ms_ap_emision_resumen').text(txt);
    }

    function syncEmisionHiddens() {
        var $h = $('#ms-etiquetas-emision-hiddens');
        $h.empty();
        if (!debeMostrar() || !esAp()) {
            return;
        }
        ensureAllUids();
        filasItems().each(function (idx) {
            var uid = ensureUid($(this));
            var emi = emisionDe(uid);
            if (!emi || !Array.isArray(emi.unidades) || !emi.unidades.length) {
                return;
            }
            var base = 'etiquetas_emision_linea[' + idx + ']';
            $h.append('<input type="hidden" name="' + base + '[separa_unidadmedida_id]" value="' + (parseInt(emi.separa_unidadmedida_id, 10) || 0) + '">');
            $h.append('<input type="hidden" name="' + base + '[cant_unid_separa]" value="' + (parseInt(emi.cant_unid_separa, 10) || 1) + '">');
            emi.unidades.forEach(function (u, ui) {
                var ub = base + '[unidades][' + ui + ']';
                $h.append('<input type="hidden" name="' + ub + '[nro_apertura]" value="' + (parseInt(u.nro_apertura, 10) || (ui + 1)) + '">');
                $h.append('<input type="hidden" name="' + ub + '[cant_pieza]" value="' + (parseFloat(u.cant_pieza) || 1) + '">');
                $h.append('<input type="hidden" name="' + ub + '[peso_bruto]" value="' + (parseFloat(u.peso_bruto) || 0) + '">');
                $h.append('<input type="hidden" name="' + ub + '[peso_tara]" value="' + (parseFloat(u.peso_tara) || 0) + '">');
                $h.append('<input type="hidden" name="' + ub + '[peso_neto]" value="' + (parseFloat(u.peso_neto) || 0) + '">');
                $h.append('<input type="hidden" name="' + ub + '[fecha_vto]" value="' + $('<div>').text(u.fecha_vto || '').html() + '">');
            });
        });
    }

    function renderApModalUnidades() {
        var $tb = $('#ms_ap_etiq_tbody_unidades');
        $tb.empty();
        var emi = apModalUid ? emisionDe(apModalUid) : null;
        var unidades = emi && Array.isArray(emi.unidades) ? emi.unidades : [];
        if (!unidades.length) {
            $tb.append('<tr class="ms-ap-etiq-empty"><td colspan="6" class="text-center text-muted">Sin unidades cargadas.</td></tr>');
            return;
        }
        unidades.forEach(function (u, i) {
            $tb.append(
                '<tr data-idx="' + i + '" class="ms-ap-etiq-unidad-fila" title="Clic para corregir esta unidad">' +
                '<td>' + (u.nro_apertura || (i + 1)) + '</td>' +
                '<td class="text-right">' + (parseFloat(u.cant_pieza) || 0).toFixed(2) + '</td>' +
                '<td class="text-right">' + (parseFloat(u.peso_bruto) || 0).toFixed(2) + '</td>' +
                '<td class="text-right">' + (parseFloat(u.peso_neto) || 0).toFixed(2) + '</td>' +
                '<td>' + $('<div>').text(u.fecha_vto || '—').html() + '</td>' +
                '<td class="text-center"><button type="button" class="btn-accion-tabla ms-ap-etiq-quitar-unidad" data-idx="' + i + '" title="Quitar">' +
                '<i class="fa fa-times-circle text-danger"></i></button></td></tr>'
            );
        });
    }

    function cargarUnidadApEnModal(idx) {
        if (!apModalUid) {
            return;
        }
        var emi = ensureEmision(apModalUid);
        var u = emi.unidades[idx];
        if (!u) {
            return;
        }
        $('#ms_ap_etiq_nro').val(idx + 1);
        $('#ms_ap_etiq_piezas').val(parseFloat(u.cant_pieza) || 1);
        $('#ms_ap_etiq_bruto').val((parseFloat(u.peso_bruto) || 0).toFixed(2));
        $('#ms_ap_etiq_tara').val((parseFloat(u.peso_tara) || 0).toFixed(2));
        $('#ms_ap_etiq_neto').val((parseFloat(u.peso_neto) || 0).toFixed(2));
        if (u.fecha_vto) {
            $('#ms_ap_etiq_vto').val(String(u.fecha_vto).substr(0, 10));
        }
    }

    function prepararSiguienteUnidadApModal() {
        if (!apModalUid) {
            return;
        }
        var emi = ensureEmision(apModalUid);
        var cantUnid = Math.max(1, Math.min(50, parseInt($('#ms_ap_etiq_cant_unid').val(), 10) || 1));
        if (emi.unidades.length >= cantUnid && emi.unidades.length > 0) {
            cargarUnidadApEnModal(emi.unidades.length - 1);
            return;
        }
        $('#ms_ap_etiq_nro').val(emi.unidades.length + 1);
    }

    function leerUnidadDesdeModal() {
        var separa = parseInt($('#ms_ap_etiq_separa').val(), 10) || 0;
        if (separa <= 0) {
            setApModalMsg('Elegí en que separa', false);
            $('#ms_ap_etiq_separa').trigger('focus');
            return null;
        }
        recalcularNetoApModal();
        var neto = parseFloat($('#ms_ap_etiq_neto').val()) || 0;
        var bruto = parseFloat($('#ms_ap_etiq_bruto').val()) || 0;
        var tara = parseFloat($('#ms_ap_etiq_tara').val()) || 0;
        var piezas = parseFloat($('#ms_ap_etiq_piezas').val()) || 0;
        if (neto <= 0 && bruto > 0) {
            neto = bruto - tara;
        }
        if (neto <= 0) {
            setApModalMsg('Peso neto inválido', false);
            $('#ms_ap_etiq_neto').trigger('focus');
            return null;
        }
        if (bruto <= 0) {
            bruto = neto + tara;
        }
        if (piezas <= 0) {
            piezas = 1;
        }
        var fechaVto = String($('#ms_ap_etiq_vto').val() || '');
        if (!fechaVto) {
            fechaVto = calcularFechaVtoDesdeArticulo(parseInt($trFechaVtoAp().attr('data-vencimientoendia'), 10) || 0);
            if (fechaVto) {
                $('#ms_ap_etiq_vto').val(fechaVto);
            }
        }
        return {
            separa: separa,
            cant_pieza: piezas,
            peso_bruto: bruto,
            peso_tara: tara,
            peso_neto: neto,
            fecha_vto: fechaVto
        };
    }

    function unidadModalDifiereDe(u) {
        if (!u || !unidadModalTienePesos()) {
            return false;
        }
        var leida = leerUnidadDesdeModal();
        if (!leida) {
            return true;
        }
        return Math.abs((parseFloat(u.cant_pieza) || 0) - leida.cant_pieza) > 0.00015
            || Math.abs((parseFloat(u.peso_bruto) || 0) - leida.peso_bruto) > 0.00015
            || Math.abs((parseFloat(u.peso_tara) || 0) - leida.peso_tara) > 0.00015
            || Math.abs((parseFloat(u.peso_neto) || 0) - leida.peso_neto) > 0.00015
            || String(u.fecha_vto || '').substr(0, 10) !== String(leida.fecha_vto || '').substr(0, 10);
    }

    function indiceUnidadModalEnEdicion(emi) {
        var nro = parseInt($('#ms_ap_etiq_nro').val(), 10) || 0;
        if (nro >= 1 && nro <= emi.unidades.length) {
            return nro - 1;
        }
        return emi.unidades.length ? emi.unidades.length - 1 : -1;
    }

    function recalcularNetoApModal() {
        var bruto = parseFloat($('#ms_ap_etiq_bruto').val()) || 0;
        var tara = parseFloat($('#ms_ap_etiq_tara').val()) || 0;
        if (bruto > 0) {
            $('#ms_ap_etiq_neto').val((bruto - tara).toFixed(2));
        }
    }

    function setApModalMsg(text, ok) {
        var $m = $('#ms_ap_etiq_msg');
        $m.text(text || '');
        $m.removeClass('alert-danger alert-success').toggleClass('d-none', !text);
        if (text) {
            $m.addClass(ok ? 'alert-success' : 'alert-danger');
            if ($m[0] && $m[0].scrollIntoView) {
                $m[0].scrollIntoView({ block: 'nearest' });
            }
        }
    }

    /** Bootstrap ignora show mientras el modal se está cerrando: esperar a que termine. */
    function reabrirModalEmisionConError(msg) {
        var $modal = $('#modalEmisionEtiquetaApSurmar');
        var abrir = function () {
            $modal.one('shown.bs.modal', function () { setApModalMsg(msg, false); });
            $modal.modal('show');
        };
        if ($modal.is(':visible')) {
            $modal.one('hidden.bs.modal', abrir);
            return;
        }
        abrir();
    }

    function abrirModalEmisionAp() {
        if (!esAp() || !uidActivo) {
            setMsg('Seleccioná un renglón AP para emitir', false);
            return;
        }
        // Sin piqueo el movimiento no se puede grabar: avisar antes de cargar los pesos.
        if (!etiquetasActivas().length) {
            avisarFaltaPiqueo(filasItems().filter('[data-ms-uid="' + uidActivo + '"]').first(), []);
            return;
        }
        // Las copias elegidas se conservan solo al volver sobre el mismo renglón sin grabar.
        if (apModalUid !== uidActivo || !emisionSinGrabar) {
            $('#ms_ap_etiq_copias').val(1);
        }
        apModalUid = uidActivo;
        var emi = ensureEmision(apModalUid);
        var $tr = filasItems().filter('[data-ms-uid="' + apModalUid + '"]').first();
        var sku = String($tr.find('.codigoarticulo').val() || '').trim();
        var desc = String($tr.find('.descripcionarticulo').val() || '').trim();
        var nro = $tr.find('.item').val() || '?';
        $('#ms_ap_etiq_ctx').html('Renglón <strong>#' + $('<div>').text(nro).html() + '</strong>' +
            (sku ? ' — SKU <code>' + $('<div>').text(sku).html() + '</code>' : '') +
            (desc ? ' <span class="text-muted">' + $('<div>').text(desc).html() + '</span>' : ''));
        $('#ms_ap_etiq_separa').val(String(emi.separa_unidadmedida_id || $('#ms-ap-separa-default').val() || ''));
        $('#ms_ap_etiq_cant_unid').val(parseInt(emi.cant_unid_separa, 10) || 1);
        $('#ms_ap_etiq_badge').text(emi.unidades.length + ' / ' + (parseInt(emi.cant_unid_separa, 10) || 1)).show();
        $('#ms_ap_etiq_vto').val('');
        precargarFechaVtoApModal($tr, emi);
        var cantUnidApertura = parseInt(emi.cant_unid_separa, 10) || 1;
        var completas = emi.unidades.length > 0 && emi.unidades.length >= cantUnidApertura;
        // Al abrir, pesos y tara en cero: no arrastrar el renglón anterior ni la última unidad.
        // Las unidades ya confirmadas siguen en la tabla; para editarlas se pulsa la fila.
        $('#ms_ap_etiq_nro').val(completas ? emi.unidades.length : ((emi.unidades.length || 0) + 1));
        $('#ms_ap_etiq_bruto').val('');
        $('#ms_ap_etiq_tara').val('0');
        $('#ms_ap_etiq_neto').val('');
        $('#ms_ap_etiq_piezas').val(piezasPendientesLinea($tr, emi));
        if (completas) {
            setApModalMsg('Unidades ya cargadas. Para cambiar una, pulsá la fila. F8 graba e imprime sin tocar esos pesos.', true);
        } else {
            setApModalMsg('');
        }
        renderApModalUnidades();
        // Al terminar la animación Bootstrap enfoca el modal y le saca el foco al campo:
        // enfocar recién en shown, no con un tiempo fijo.
        $('#modalEmisionEtiquetaApSurmar')
            .off('shown.bs.modal.msFocoInicial')
            .one('shown.bs.modal.msFocoInicial', function () {
                $(completas ? '#ms_ap_etiq_bruto' : '#ms_ap_etiq_separa').trigger('focus');
            })
            .modal('show');
    }

    function numeroCampoLinea($tr, selector) {
        return parseFloat(String($tr.find(selector).first().val() || '0').replace(',', '.')) || 0;
    }

    /** Piezas del renglón que todavía no están en una unidad confirmada (1 si no hay dato). */
    function piezasPendientesLinea($tr, emi) {
        var cargadas = emi.unidades.reduce(function (suma, u) {
            return suma + (parseFloat(u.cant_pieza) || 0);
        }, 0);
        var pendientes = Math.round((numeroCampoLinea($tr, '.cant-unidad') - cargadas) * 100) / 100;
        return pendientes > 0 ? pendientes : 1;
    }

    function leerCopias(selector) {
        var $campo = $(selector);
        var copias = Math.max(1, Math.min(10, parseInt($campo.val(), 10) || 1));
        $campo.val(copias);
        return copias;
    }

    function confirmarUnidadApModal() {
        if (!apModalUid) {
            return false;
        }
        var emi = ensureEmision(apModalUid);
        var cantUnid = Math.max(1, Math.min(50, parseInt($('#ms_ap_etiq_cant_unid').val(), 10) || 1));
        var leida = leerUnidadDesdeModal();
        if (!leida) {
            return false;
        }
        var reemplaza = emi.unidades.length >= cantUnid;
        var idx = reemplaza ? indiceUnidadModalEnEdicion(emi) : -1;
        if (reemplaza && idx < 0) {
            setApModalMsg('Ya cargó las ' + cantUnid + ' unidades. Pulse Listo o suba la cantidad que separa.', false);
            return false;
        }
        var nro = reemplaza ? (idx + 1) : (emi.unidades.length + 1);
        emi.separa_unidadmedida_id = leida.separa;
        emi.cant_unid_separa = cantUnid;
        var unidad = {
            nro_apertura: nro,
            cant_pieza: leida.cant_pieza,
            peso_bruto: leida.peso_bruto,
            peso_tara: leida.peso_tara,
            peso_neto: leida.peso_neto,
            fecha_vto: leida.fecha_vto
        };
        if (reemplaza) {
            emi.unidades[idx] = unidad;
        } else {
            emi.unidades.push(unidad);
        }
        $('#ms_ap_etiq_badge').text(emi.unidades.length + ' / ' + cantUnid).show();
        renderApModalUnidades();
        syncEmisionHiddens();
        actualizarEmisionUi();
        emisionSinGrabar = true;
        if (emi.unidades.length >= cantUnid) {
            setApModalMsg(
                reemplaza
                    ? ('Unidad ' + nro + ' actualizada. Enter o F8 graba e imprime la etiqueta nueva.')
                    : ('Completó las ' + cantUnid + ' unidades. Enter o F8 = Listo.'),
                true
            );
            cargarUnidadApEnModal(emi.unidades.length - 1);
            $('#ms_ap_etiq_listo').trigger('focus');
            return true;
        }
        $('#ms_ap_etiq_nro').val(emi.unidades.length + 1);
        setApModalMsg('Unidad ' + nro + ' confirmada', true);
        $('#ms_ap_etiq_piezas').val(piezasPendientesLinea($trFechaVtoAp(), emi));
        $('#ms_ap_etiq_bruto').val('');
        $('#ms_ap_etiq_neto').val('');
        $('#ms_ap_etiq_bruto').trigger('focus');
        return true;
    }

    function modalEmisionAbierto() {
        return $('#modalEmisionEtiquetaApSurmar').hasClass('show');
    }

    function unidadModalTienePesos() {
        recalcularNetoApModal();
        var neto = parseFloat($('#ms_ap_etiq_neto').val()) || 0;
        var bruto = parseFloat($('#ms_ap_etiq_bruto').val()) || 0;
        return neto > 0 || bruto > 0;
    }

    /** Enter final / F8: confirma la unidad en curso y, si ya están todas, da Listo. */
    function enterFinalModalEmision() {
        if (!modalEmisionAbierto() || !apModalUid) {
            return;
        }
        var emi = ensureEmision(apModalUid);
        var cantUnid = Math.max(1, Math.min(50, parseInt($('#ms_ap_etiq_cant_unid').val(), 10) || 1));
        emi.cant_unid_separa = cantUnid;
        if (emi.unidades.length < cantUnid && unidadModalTienePesos()) {
            if (!confirmarUnidadApModal()) {
                return;
            }
            emi = ensureEmision(apModalUid);
        } else if (emi.unidades.length >= cantUnid && unidadModalTienePesos()) {
            var idx = indiceUnidadModalEnEdicion(emi);
            if (idx >= 0 && unidadModalDifiereDe(emi.unidades[idx])) {
                if (!confirmarUnidadApModal()) {
                    return;
                }
                emi = ensureEmision(apModalUid);
            }
        }
        if (emi.unidades.length === cantUnid) {
            listoEmisionApModal();
            return;
        }
        if (emi.unidades.length > cantUnid) {
            setApModalMsg('Hay ' + emi.unidades.length + ' unidades cargadas y separa ' + cantUnid + '. Quitá las que sobran o subí la cantidad.', false);
            return;
        }
        if (emi.unidades.length < cantUnid && !unidadModalTienePesos()) {
            setApModalMsg(
                emi.unidades.length
                    ? 'Faltan ' + (cantUnid - emi.unidades.length) + ' unidad(es). Cargá el peso y Enter para confirmar.'
                    : 'Cargá el peso y Enter para confirmar la unidad. Con todas cargadas, Enter da Listo.',
                false
            );
        }
    }

    function imprimirDesdeAtajo() {
        if (modalEmisionAbierto()) {
            enterFinalModalEmision();
            return;
        }
        // Con pesos cargados y sin grabar, reimprimir sacaría la etiqueta anterior.
        if (emisionSinGrabar && esAp()) {
            abrirModalEmisionAp();
            return;
        }
        if (hijasEmitidas.length) {
            reimprimirIds(idsTodasEmitidas());
            return;
        }
        setMsg('Listo graba el movimiento e imprime. Si ya están grabadas, F8 reimprime todas.', false);
    }

    var grabandoListoAp = false;
    var emisionSinGrabar = false;

    /** Lleva al renglón sin etiqueta leída. Los pesos ya confirmados quedan en memoria. */
    function avisarFaltaPiqueo($tr, faltan) {
        var nro = $tr.find('.item').val() || '?';
        var msg = 'Falta leer la etiqueta de origen del renglón ' + (faltan.length ? faltan.join(', ') : nro) + '. '
            + 'Leela en «Etiquetas» y volvé a emitir con F7.'
            + (emisionSinGrabar ? ' Los pesos que confirmaste se conservan, pero todavía no se grabó ni se imprimió.' : '');
        var mostrar = function () {
            seleccionar($tr);
            setMsg(msg, false);
            window.setTimeout(function () {
                window.alert(msg);
                // El navegador suelta el foco del botón recién ocultado; enfocar después de eso.
                window.setTimeout(function () { $('#ms_etiqueta_scan').trigger('focus'); }, 60);
            }, 0);
        };
        if (modalEmisionAbierto()) {
            $('#modalEmisionEtiquetaApSurmar').one('hidden.bs.modal', mostrar).modal('hide');
            return;
        }
        mostrar();
    }

    function overlayListo(iniciar, titulo) {
        if (!window.PedidoProcesoOverlay) {
            return;
        }
        if (iniciar && typeof PedidoProcesoOverlay.iniciar === 'function') {
            PedidoProcesoOverlay.iniciar(
                ['Grabando movimiento…', 'Emitiendo etiquetas…', 'Enviando a la impresora…'],
                titulo || 'Grabando e imprimiendo…'
            );
            return;
        }
        if (!iniciar && typeof PedidoProcesoOverlay.detener === 'function') {
            PedidoProcesoOverlay.detener();
        }
    }

    function validarPiqueoTodasLasLineas() {
        ensureAllUids();
        syncHiddens();
        var faltan = [];
        var $primera = null;
        filasItems().each(function (idx) {
            var $tr = $(this);
            var artId = parseInt($tr.find('.articulo_id').val(), 10) || 0;
            var cantRaw = $tr.find('.cantidad-stock, .cantidad, input[name="cantidades[]"]').first().val() || '0';
            var cant = parseFloat(String(cantRaw).replace(',', '.')) || 0;
            if (artId <= 0 && Math.abs(cant) < 1e-9) {
                return;
            }
            var uid = ensureUid($tr);
            if (!etiquetasDe(uid).length) {
                faltan.push(String($tr.find('.item').val() || (idx + 1)));
                $primera = $primera || $tr;
            }
        });
        if (faltan.length) {
            avisarFaltaPiqueo($primera, faltan);
            return false;
        }
        return true;
    }

    function idsParaImprimirTrasListo(resp) {
        var nuevas = (resp && resp.hijas_nuevas_ids) || [];
        nuevas = nuevas.map(function (id) { return parseInt(id, 10); }).filter(function (id) { return id > 0; });
        if (nuevas.length) {
            return nuevas;
        }
        var todas = (resp && resp.hijas_ids) || [];
        return todas.map(function (id) { return parseInt(id, 10); }).filter(function (id) { return id > 0; });
    }

    function aplicarHijasTrasGuardado(resp) {
        hijasEmitidas = ((resp && resp.hijas) || []).map(normalizarPayload).filter(Boolean);
        var $json = $('#ms-etiquetas-surmar-hijas');
        if ($json.length) {
            $json.text(JSON.stringify(hijasEmitidas));
        }
        renderHijas();
    }

    function grabarEImprimirDesdeListo() {
        if (grabandoListoAp) {
            return;
        }
        if (!validarPiqueoTodasLasLineas()) {
            return;
        }
        var $form = $('#formgeneral');
        if (!$form.length) {
            setApModalMsg('No está el formulario del movimiento.', false);
            return;
        }
        var copias = leerCopias('#ms_ap_etiq_copias');
        grabandoListoAp = true;
        $('#ms_ap_etiq_listo').prop('disabled', true);
        $('#modalEmisionEtiquetaApSurmar').modal('hide');
        overlayListo(true, 'Grabando e imprimiendo…');

        var $parcial = $('<input type="hidden" name="surmar_emision_ap_parcial" value="1">');
        $form.append($parcial);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
        }).done(function (resp) {
            $parcial.remove();
            if (!resp || !resp.ok) {
                overlayListo(false);
                grabandoListoAp = false;
                $('#ms_ap_etiq_listo').prop('disabled', false);
                reabrirModalEmisionConError((resp && resp.mensaje) || 'No se pudo grabar el movimiento.');
                return;
            }
            emisionSinGrabar = false;
            aplicarHijasTrasGuardado(resp);
            var idsPrint = idsParaImprimirTrasListo(resp);
            var terminar = function (okPrint, msgPrint) {
                overlayListo(false);
                grabandoListoAp = false;
                $('#ms_ap_etiq_listo').prop('disabled', false);
                var texto = (resp.mensaje || 'Movimiento grabado.') + (msgPrint ? ' ' + msgPrint : '');
                setMsg(texto, !!okPrint);
                if (resp.creado && resp.edit_url) {
                    window.location = resp.edit_url;
                    return;
                }
                if (!okPrint) {
                    window.setTimeout(function () {
                        window.alert((msgPrint || 'No se pudo imprimir.') + ' El movimiento ya está grabado: reimprimí desde esta pantalla.');
                    }, 0);
                }
            };
            if (!idsPrint.length) {
                terminar(true, 'Sin etiquetas nuevas para imprimir.');
                return;
            }
            if (typeof window.msSurmarImprimirEtiquetas !== 'function') {
                terminar(false, 'Impresión no disponible. Recargue la pantalla.');
                return;
            }
            window.msSurmarImprimirEtiquetas(idsPrint, terminar, copias);
        }).fail(function (xhr) {
            $parcial.remove();
            overlayListo(false);
            grabandoListoAp = false;
            $('#ms_ap_etiq_listo').prop('disabled', false);
            var msg = (xhr.responseJSON && xhr.responseJSON.mensaje)
                || (xhr.responseJSON && xhr.responseJSON.message)
                || '';
            if (!msg && xhr.responseJSON && xhr.responseJSON.errors) {
                var first = Object.keys(xhr.responseJSON.errors).map(function (k) {
                    return xhr.responseJSON.errors[k];
                })[0];
                msg = Array.isArray(first) ? first[0] : first;
            }
            if (!msg && !xhr.status) {
                msg = 'Se cortó la conexión y no hay confirmación de que se haya grabado. Antes de repetir, revisá en el listado si el movimiento quedó.';
            }
            reabrirModalEmisionConError(msg || 'No se pudo grabar el movimiento.');
        });
    }

    function listoEmisionApModal() {
        if (!apModalUid) {
            $('#modalEmisionEtiquetaApSurmar').modal('hide');
            return;
        }
        var emi = ensureEmision(apModalUid);
        var cantUnid = Math.max(1, Math.min(50, parseInt($('#ms_ap_etiq_cant_unid').val(), 10) || 1));
        var separa = parseInt($('#ms_ap_etiq_separa').val(), 10) || 0;
        emi.separa_unidadmedida_id = separa || emi.separa_unidadmedida_id;
        emi.cant_unid_separa = cantUnid;
        if (!emi.unidades.length) {
            setApModalMsg('Confirmá al menos una unidad', false);
            return;
        }
        if (emi.unidades.length !== cantUnid) {
            setApModalMsg('Cantidad que separa (' + cantUnid + ') ≠ unidades (' + emi.unidades.length + '). Ajustá o seguí confirmando.', false);
            return;
        }
        syncEmisionHiddens();
        actualizarEmisionUi();
        grabarEImprimirDesdeListo();
    }

    function hidratarEmisionOld() {
        var raw = $('#ms-etiquetas-surmar-emision-old').text();
        if (!raw) {
            return;
        }
        var data;
        try {
            data = JSON.parse(raw);
        } catch (e) {
            return;
        }
        if (!data || typeof data !== 'object') {
            return;
        }
        ensureAllUids();
        var $filas = filasItems();
        Object.keys(data).forEach(function (k) {
            var idx = parseInt(k, 10);
            if (isNaN(idx)) {
                return;
            }
            var $tr = $filas.eq(idx);
            if (!$tr.length || !data[k] || typeof data[k] !== 'object') {
                return;
            }
            var uid = ensureUid($tr);
            var emi = data[k];
            emisionPorLinea[uid] = {
                separa_unidadmedida_id: parseInt(emi.separa_unidadmedida_id, 10) || (parseInt($('#ms-ap-separa-default').val(), 10) || 2),
                cant_unid_separa: parseInt(emi.cant_unid_separa, 10) || 1,
                unidades: Array.isArray(emi.unidades) ? emi.unidades.map(function (u, i) {
                    return {
                        nro_apertura: parseInt(u.nro_apertura, 10) || (i + 1),
                        cant_pieza: parseFloat(u.cant_pieza) || 1,
                        peso_bruto: parseFloat(u.peso_bruto) || 0,
                        peso_tara: parseFloat(u.peso_tara) || 0,
                        peso_neto: parseFloat(u.peso_neto) || 0,
                        fecha_vto: String(u.fecha_vto || '')
                    };
                }) : []
            };
        });
    }

    function agregar() {
        if (!debeMostrar()) {
            return;
        }
        if (!uidActivo) {
            seleccionarPrimeraSiHaceFalta();
        }
        if (!uidActivo) {
            setMsg('Seleccioná un renglón de ítem primero', false);
            return;
        }
        setScanEnabled(true);
        var raw = String($('#ms_etiqueta_scan').val() || '').trim();
        if (!raw) {
            setMsg('Ingrese un código de etiqueta', false);
            return;
        }
        var url = $('#ms-resolver-etiqueta-surmar-url').val();
        if (!url) {
            setMsg('URL resolver no configurada', false);
            return;
        }
        setMsg('Resolviendo…', true);
        $.ajax({
            url: url,
            method: 'POST',
            dataType: 'json',
            headers: { Accept: 'application/json' },
            data: {
                _token: $('#csrf_token').val() || $('meta[name="csrf-token"]').attr('content'),
                codigo: raw,
                empresa_id: $('#empresa_id').val() || $panel().data('empresa-surmar'),
                abreviatura: abreviaturaTipo()
            },
            success: function (resp) {
                if (!resp || !resp.ok || !resp.etiqueta) {
                    setMsg((resp && resp.message) || 'No se pudo resolver', false);
                    return;
                }
                var e = resp.etiqueta;
                var yaEnEste = etiquetasActivas().some(function (x) { return x.etiqueta_id === e.etiqueta_id; });
                if (yaEnEste) {
                    setMsg('Etiqueta #' + e.etiqueta_id + ' ya está en este renglón', false);
                    return;
                }
                etiquetasActivas().push(e);
                $('#ms_etiqueta_scan').val('');
                renderPanel();
                syncHiddens();
                setMsg('Etiqueta #' + e.etiqueta_id + ' en renglón activo', true);
                $('#ms_etiqueta_scan').focus();
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && (xhr.responseJSON.message || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0]))) || 'Error al resolver etiqueta';
                var preview = raw.length > 40 ? raw.slice(0, 40) + '…' : raw;
                setMsg(msg + ' [leído: ' + preview + ']', false);
            }
        });
    }

    function liberarOverlaySiHubiera() {
        if (window.PedidoProcesoOverlay && typeof PedidoProcesoOverlay.detener === 'function') {
            PedidoProcesoOverlay.detener();
        }
        $('#formgeneral button[type="submit"]').prop('disabled', false);
        if (typeof window.liberarPantallaModalesBloqueados === 'function') {
            window.liberarPantallaModalesBloqueados();
        }
    }

    /**
     * Aviso sin alert() encima de transición Bootstrap (deja backdrop / modal-open).
     * Si hay modal a abrir, el mensaje va al modal; si no, alert diferido.
     */
    function avisarValidacion(msg, abrirModalFn) {
        setMsg(msg, false);
        liberarOverlaySiHubiera();
        if (typeof abrirModalFn === 'function') {
            window.setTimeout(function () {
                abrirModalFn();
            }, 0);
            return;
        }
        window.setTimeout(function () {
            window.alert(msg);
        }, 0);
    }

    function validarAntesDeSubmit() {
        if (!debeMostrar()) {
            return true;
        }
        ensureAllUids();
        syncHiddens();
        var faltan = [];
        filasItems().each(function (idx) {
            var $tr = $(this);
            var artId = parseInt($tr.find('.articulo_id').val(), 10) || 0;
            var cantRaw = $tr.find('.cantidad-stock, .cantidad, input[name="cantidades[]"]').first().val() || '0';
            var cant = parseFloat(String(cantRaw).replace(',', '.')) || 0;
            if (artId <= 0 && Math.abs(cant) < 1e-9) {
                return;
            }
            var uid = ensureUid($tr);
            if (!etiquetasDe(uid).length) {
                faltan.push(String($tr.find('.item').val() || (idx + 1)));
            }
        });
        if (faltan.length) {
            var msg = 'Surmar ' + abreviaturaTipo() + ': cada ítem debe tener al menos una etiqueta. Faltan renglón(es): ' + faltan.join(', ');
            var $falta = filasItems().filter(function () {
                var n = String($(this).find('.item').val() || '');
                return faltan.indexOf(n) !== -1;
            }).first();
            if ($falta.length) {
                seleccionar($falta);
            }
            avisarValidacion(msg, function () {
                $('#ms_etiqueta_scan').trigger('focus');
            });
            return false;
        }
        if (esAp()) {
            var faltanEmi = [];
            filasItems().each(function (idx) {
                var $tr = $(this);
                var artId = parseInt($tr.find('.articulo_id').val(), 10) || 0;
                var cantRaw = $tr.find('.cantidad-stock, .cantidad, input[name="cantidades[]"]').first().val() || '0';
                var cant = parseFloat(String(cantRaw).replace(',', '.')) || 0;
                if (artId <= 0 && Math.abs(cant) < 1e-9) {
                    return;
                }
                var uid = ensureUid($tr);
                var emi = emisionDe(uid);
                var nUni = emi && Array.isArray(emi.unidades) ? emi.unidades.length : 0;
                var cantUnid = emi ? (parseInt(emi.cant_unid_separa, 10) || 0) : 0;
                if (!emi || nUni <= 0 || nUni !== cantUnid) {
                    faltanEmi.push(String($tr.find('.item').val() || (idx + 1)));
                }
            });
            if (faltanEmi.length) {
                var msgE = 'Surmar AP: cada ítem debe emitir etiquetas (en que separa / cantidad). Faltan renglón(es): ' + faltanEmi.join(', ');
                var $fe = filasItems().filter(function () {
                    var n = String($(this).find('.item').val() || '');
                    return faltanEmi.indexOf(n) !== -1;
                }).first();
                if ($fe.length) {
                    seleccionar($fe);
                }
                // Abrir modal de emisión (sin alert encima): evita pantalla congelada.
                avisarValidacion(msgE, function () {
                    abrirModalEmisionAp();
                    setApModalMsg(msgE, false);
                });
                return false;
            }
        }
        syncEmisionHiddens();
        return true;
    }

    function hidratarInicial() {
        var raw = $('#ms-etiquetas-surmar-inicial').text();
        if (!raw) {
            return;
        }
        var data;
        try {
            data = JSON.parse(raw);
        } catch (e) {
            return;
        }
        if (!data || typeof data !== 'object') {
            return;
        }
        ensureAllUids();
        var $filas = filasItems();
        if (Array.isArray(data)) {
            data.forEach(function (lista, idx) {
                var $tr = $filas.eq(idx);
                if (!$tr.length || !Array.isArray(lista)) {
                    return;
                }
                var uid = ensureUid($tr);
                porLinea[uid] = lista.map(normalizarPayload).filter(Boolean);
            });
        } else {
            Object.keys(data).forEach(function (k) {
                var idx = parseInt(k, 10);
                if (isNaN(idx)) {
                    return;
                }
                var $tr = $filas.eq(idx);
                if (!$tr.length || !Array.isArray(data[k])) {
                    return;
                }
                var uid = ensureUid($tr);
                porLinea[uid] = data[k].map(normalizarPayload).filter(Boolean);
            });
        }
    }

    function normalizarPayload(e) {
        if (e == null) {
            return null;
        }
        if (typeof e === 'number' || typeof e === 'string') {
            var id = parseInt(e, 10);
            if (id <= 0) {
                return null;
            }
            return { etiqueta_id: id, sku: '', peso_neto: 0, lote_proveedor: '' };
        }
        var eid = parseInt(e.etiqueta_id, 10) || 0;
        if (eid <= 0) {
            return null;
        }
        return e;
    }

    var hijasEmitidas = [];

    function reimprimirIds(ids) {
        ids = (ids || []).map(function (id) { return parseInt(id, 10); }).filter(function (id) { return id > 0; });
        if (!ids.length) {
            setMsg('No hay etiquetas para reimprimir', false);
            return;
        }
        if (typeof window.msSurmarImprimirEtiquetas !== 'function') {
            setMsg('Impresión no disponible. Recargue la pantalla.', false);
            return;
        }
        setMsg('Enviando a la impresora…', true);
        $('#ms_etiqueta_reimprimir_msg').text('Enviando a la impresora…').removeClass('text-danger text-success').addClass('text-muted');
        window.msSurmarImprimirEtiquetas(ids, function (ok, mensaje) {
            setMsg(mensaje, ok);
            $('#ms_etiqueta_reimprimir_msg').text(mensaje || '').removeClass('text-muted text-danger text-success')
                .addClass(ok ? 'text-success' : 'text-danger');
            if (!ok) {
                alert(mensaje || 'No se pudo enviar a la impresora.');
            }
        }, leerCopias('#ms_etiqueta_copias'));
    }

    function idsTodasEmitidas() {
        return hijasEmitidas.map(function (x) { return x.etiqueta_id; });
    }

    function idsEmitidasMarcadas() {
        var ids = [];
        $('#ms-tbody-etiquetas-emitidas .ms-etiq-emitida-sel:checked').each(function () {
            var id = parseInt($(this).val(), 10) || 0;
            if (id > 0) {
                ids.push(id);
            }
        });
        return ids;
    }

    function actualizarSeleccionEmitidas() {
        var $checks = $('#ms-tbody-etiquetas-emitidas .ms-etiq-emitida-sel');
        var n = $checks.length;
        var marcadas = $checks.filter(':checked').length;
        var $todas = $('#ms_etiq_emitidas_sel_todas');
        $todas.prop('checked', n > 0 && marcadas === n);
        $todas.prop('indeterminate', marcadas > 0 && marcadas < n);
        var $count = $('#ms_etiq_emitidas_sel_count');
        if (!n) {
            $count.text('');
            return;
        }
        $count.text(marcadas + ' de ' + n + ' marcada' + (n === 1 ? '' : 's'));
        $('#ms_etiqueta_reimprimir_emitidas').prop('disabled', marcadas === 0);
    }

    function renderHijas() {
        var $wrap = $('#ms-etiquetas-emitidas-wrap');
        var $tb = $('#ms-tbody-etiquetas-emitidas');
        if (!$wrap.length) {
            return;
        }
        if (!debeMostrar() || !hijasEmitidas.length) {
            $wrap.hide();
            return;
        }
        var previas = {};
        var habiaTabla = $tb.find('.ms-etiq-emitida-sel').length > 0;
        if (habiaTabla) {
            $tb.find('.ms-etiq-emitida-sel').each(function () {
                previas[String($(this).val())] = $(this).prop('checked');
            });
        }
        $wrap.show();
        $tb.empty();
        hijasEmitidas.forEach(function (e) {
            var id = e.etiqueta_id;
            var marcada = habiaTabla ? previas[String(id)] !== false : true;
            $tb.append(
                '<tr>' +
                '<td class="text-center">' +
                '<input type="checkbox" class="ms-etiq-emitida-sel" value="' + id + '"' +
                (marcada ? ' checked' : '') +
                ' aria-label="Marcar etiqueta ' + id + '">' +
                '</td>' +
                '<td>' + id + '</td>' +
                '<td>' + $('<div>').text(e.sku || '').html() + '</td>' +
                '<td class="text-right">' + (parseFloat(e.peso_neto) || 0).toFixed(2) + '</td>' +
                '<td>' + $('<div>').text(e.lote_proveedor || '—').html() + '</td>' +
                '<td class="text-center text-nowrap">' +
                '<button type="button" class="btn-accion-tabla ms-etiq-reimprimir" title="Reimprimir" data-id="' + id + '">' +
                '<i class="fa fa-print"></i></button>' +
                (puedeAnularHijaAp(e)
                    ? '<button type="button" class="btn-accion-tabla ms-etiq-anular-emitida" title="Anular etiqueta emitida de más" data-id="' + id + '">' +
                      '<i class="fa fa-times-circle text-danger"></i></button>'
                    : '') +
                '</td></tr>'
            );
        });
        actualizarSeleccionEmitidas();
    }

    function hidratarHijas() {
        var raw = $('#ms-etiquetas-surmar-hijas').text();
        hijasEmitidas = [];
        if (!raw) {
            renderHijas();
            return;
        }
        try {
            var data = JSON.parse(raw);
            if (Array.isArray(data)) {
                hijasEmitidas = data.map(normalizarPayload).filter(Boolean);
            }
        } catch (e) {
            hijasEmitidas = [];
        }
        renderHijas();
    }

    function movimientoIdEdicion() {
        return parseInt($panel().data('movimiento-id'), 10) || parseInt($('#movimientostockid').val(), 10) || 0;
    }

    function puedeAnularHijaAp(e) {
        if (!esAp() || movimientoIdEdicion() <= 0) {
            return false;
        }
        var origen = String((e && e.origen_tipo) || 'AP').toUpperCase();
        if (origen && origen !== 'AP') {
            return false;
        }
        var lineaId = parseInt(e && e.origen_linea_id, 10) || 0;
        var n = 0;
        hijasEmitidas.forEach(function (h) {
            if (String(h.origen_tipo || 'AP').toUpperCase() !== 'AP') {
                return;
            }
            if (lineaId > 0 && (parseInt(h.origen_linea_id, 10) || 0) !== lineaId) {
                return;
            }
            n += 1;
        });
        return n > 1;
    }

    function aplicarEmisionDesdeHijas(hijas) {
        if (!esAp()) {
            return;
        }
        ensureAllUids();
        var porLineaId = {};
        (hijas || []).forEach(function (e) {
            var lid = parseInt(e.origen_linea_id, 10) || 0;
            if (lid <= 0) {
                return;
            }
            if (!porLineaId[lid]) {
                porLineaId[lid] = [];
            }
            porLineaId[lid].push(e);
        });
        filasItems().each(function () {
            var $tr = $(this);
            var lid = parseInt($tr.find('.ids').val(), 10) || 0;
            if (lid <= 0 || !porLineaId[lid] || !porLineaId[lid].length) {
                return;
            }
            var lista = porLineaId[lid].slice().sort(function (a, b) {
                return (parseInt(a.anita_nro_apertura, 10) || 0) - (parseInt(b.anita_nro_apertura, 10) || 0);
            });
            var uid = ensureUid($tr);
            var primera = lista[0];
            emisionPorLinea[uid] = {
                separa_unidadmedida_id: parseInt(primera.separa_unidadmedida_id, 10) || (parseInt($('#ms-ap-separa-default').val(), 10) || 2),
                cant_unid_separa: lista.length,
                unidades: lista.map(function (u, i) {
                    var bruto = parseFloat(u.peso_bruto) || 0;
                    var neto = parseFloat(u.peso_neto) || 0;
                    return {
                        nro_apertura: parseInt(u.anita_nro_apertura, 10) || (i + 1),
                        cant_pieza: parseFloat(u.cant_pieza) || 1,
                        peso_bruto: bruto,
                        peso_tara: parseFloat(u.peso_tara) || Math.max(0, bruto - neto),
                        peso_neto: neto,
                        fecha_vto: String(u.fecha_vto || '')
                    };
                })
            };
        });
        var $jsonEmi = $('#ms-etiquetas-surmar-emision-old');
        if ($jsonEmi.length) {
            var data = {};
            filasItems().each(function (idx) {
                var uid = ensureUid($(this));
                if (emisionPorLinea[uid]) {
                    data[idx] = emisionPorLinea[uid];
                }
            });
            $jsonEmi.text(JSON.stringify(data));
        }
    }

    function anularHijaEmitida(etiquetaId) {
        etiquetaId = parseInt(etiquetaId, 10) || 0;
        var movimientoId = movimientoIdEdicion();
        var url = $('#ms-anular-etiqueta-ap-surmar-url').val();
        if (etiquetaId <= 0 || movimientoId <= 0 || !url) {
            setMsg('No se puede anular esta etiqueta desde acá.', false);
            return;
        }
        if (!window.confirm('¿Anular la etiqueta emitida #' + etiquetaId + '? Queda anulada y no se vuelve a usar.')) {
            return;
        }
        setMsg('Anulando etiqueta #' + etiquetaId + '…', true);
        $.ajax({
            url: url,
            method: 'POST',
            dataType: 'json',
            headers: { Accept: 'application/json' },
            data: {
                _token: $('#csrf_token').val() || $('meta[name="csrf-token"]').attr('content'),
                movimiento_id: movimientoId,
                etiqueta_id: etiquetaId
            }
        }).done(function (resp) {
            if (!resp || !resp.ok) {
                setMsg((resp && resp.mensaje) || 'No se pudo anular la etiqueta.', false);
                return;
            }
            hijasEmitidas = ((resp && resp.hijas) || []).map(normalizarPayload).filter(Boolean);
            var $jsonH = $('#ms-etiquetas-surmar-hijas');
            if ($jsonH.length) {
                $jsonH.text(JSON.stringify(hijasEmitidas));
            }
            aplicarEmisionDesdeHijas(hijasEmitidas);
            renderHijas();
            syncHiddens();
            actualizarEmisionUi();
            setMsg(resp.mensaje || ('Etiqueta #' + etiquetaId + ' anulada.'), true);
            $('#ms_etiqueta_reimprimir_msg').text(resp.mensaje || '').removeClass('text-muted text-danger').addClass('text-success');
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && (xhr.responseJSON.mensaje || xhr.responseJSON.message))
                || 'No se pudo anular la etiqueta.';
            setMsg(msg, false);
            $('#ms_etiqueta_reimprimir_msg').text(msg).removeClass('text-muted text-success').addClass('text-danger');
        });
    }

    function limpiarUidEliminado(uid) {
        if (uid && porLinea[uid]) {
            delete porLinea[uid];
        }
        if (uid && emisionPorLinea[uid]) {
            delete emisionPorLinea[uid];
        }
        if (uidActivo === uid) {
            uidActivo = null;
        }
        if (apModalUid === uid) {
            apModalUid = null;
        }
    }

    $(function () {
        if (!$panel().length) {
            return;
        }

        // La columna de etiquetas es position:sticky (crea su propio contexto de apilado):
        // con el modal adentro, el backdrop queda por encima y la pantalla se bloquea.
        // Sus inputs no tienen name; lo que se graba va en los hiddens del formulario.
        $('#modalEmisionEtiquetaApSurmar').appendTo('body');

        hidratarInicial();
        hidratarEmisionOld();
        hidratarHijas();
        togglePanel();
        syncHiddens();
        actualizarEmisionUi();

        $(document).on('change', '#empresa_id, #tipotransaccion_stock_id', togglePanel);
        $(document).on('ms:tipotransaccion-changed', togglePanel);

        $(document).on('click', '#tabla-items-movimientostock tbody tr.item-pedido', function (e) {
            if (!debeMostrar()) {
                return;
            }
            var enCampo = $(e.target).closest('input, select, textarea, button, a, .eliminar, .consultaarticulo, .btn-saldos-articulo-linea').length > 0;
            seleccionar($(this), { enfocarScan: !enCampo });
        });

        $(document).on('focusin', '#tabla-items-movimientostock tbody tr.item-pedido', function () {
            if (!debeMostrar()) {
                return;
            }
            seleccionar($(this), { enfocarScan: false });
        });

        $(document).on('click', '#agrega_renglon', function () {
            setTimeout(function () {
                if (!debeMostrar()) {
                    return;
                }
                ensureAllUids();
                var $last = filasItems().last();
                if ($last.length) {
                    seleccionar($last, { enfocarScan: false });
                    setScanEnabled(true);
                }
                syncHiddens();
            }, 0);
        });

        $(document).on('click', '#tabla-items-movimientostock .eliminar', function () {
            var $tr = $(this).closest('tr.item-pedido');
            var uid = String($tr.attr('data-ms-uid') || '');
            setTimeout(function () {
                limpiarUidEliminado(uid);
                if (debeMostrar()) {
                    seleccionarPrimeraSiHaceFalta();
                    syncHiddens();
                }
            }, 0);
        });

        $('#ms_etiqueta_agregar').on('click', function (e) {
            e.preventDefault();
            agregar();
        });
        $('#ms_etiqueta_scan').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                agregar();
            }
        });
        $('#imprimir_etiquetas_surmar').on('change', function () {
            var url = $('#ms-preferencia-imprimir-etiquetas-surmar-url').val();
            var $msg = $('#ms_imprimir_etiquetas_pref_msg');
            var imprimir = $(this).prop('checked');
            if (!url) {
                return;
            }
            $msg.text('').removeClass('text-danger text-success');
            $.ajax({
                url: url,
                method: 'POST',
                dataType: 'json',
                headers: { Accept: 'application/json' },
                data: {
                    _token: $('#csrf_token').val() || $('meta[name="csrf-token"]').attr('content'),
                    imprimir: imprimir ? 1 : 0
                }
            }).done(function (resp) {
                if (!resp || !resp.ok) {
                    $msg.text((resp && resp.mensaje) || 'No se pudo guardar la preferencia.').addClass('text-danger');
                    return;
                }
                if (!imprimir) {
                    $msg.text('Queda destildado la próxima vez que entres.').addClass('text-success');
                }
            }).fail(function () {
                $msg.text('No se pudo guardar la preferencia. Probá de nuevo.').addClass('text-danger');
            });
        });
        $(document).on('click', '.ms-etiq-reimprimir', function (e) {
            e.preventDefault();
            e.stopPropagation();
            reimprimirIds([$(this).data('id')]);
        });
        $('#ms_etiqueta_reimprimir_emitidas').on('click', function (e) {
            e.preventDefault();
            var ids = idsEmitidasMarcadas();
            if (!ids.length) {
                setMsg('Marcá al menos una etiqueta emitida para reimprimir.', false);
                $('#ms_etiqueta_reimprimir_msg').text('Marcá al menos una etiqueta emitida para reimprimir.')
                    .removeClass('text-muted text-success').addClass('text-danger');
                return;
            }
            reimprimirIds(ids);
        });
        $('#ms_etiqueta_reimprimir_todas').on('click', function (e) {
            e.preventDefault();
            reimprimirIds(idsTodasEmitidas());
        });
        $('#ms_etiq_emitidas_sel_todas').on('change', function () {
            var on = $(this).prop('checked');
            $('#ms-tbody-etiquetas-emitidas .ms-etiq-emitida-sel').prop('checked', on);
            actualizarSeleccionEmitidas();
        });
        $(document).on('change', '.ms-etiq-emitida-sel', function () {
            actualizarSeleccionEmitidas();
        });
        $(document).on('click', '.ms-etiq-anular-emitida', function (e) {
            e.preventDefault();
            e.stopPropagation();
            anularHijaEmitida($(this).data('id'));
        });
        $(document).on('click', '.ms-etiq-quitar', function () {
            if (!uidActivo) {
                return;
            }
            var id = parseInt($(this).data('id'), 10);
            porLinea[uidActivo] = etiquetasActivas().filter(function (x) { return x.etiqueta_id !== id; });
            renderPanel();
            syncHiddens();
            setMsg('Etiqueta quitada', true);
        });

        // Validación canónica: form-grabando.js llama msSurmarValidarAntesDeSubmit
        // ANTES del overlay. Este handler es respaldo si form-grabando no está.
        $('#formgeneral').on('submit.msSurmarEtiquetas', function (e) {
            if (!validarAntesDeSubmit()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                liberarOverlaySiHubiera();
                return false;
            }
        });

        $('#ms_ap_abrir_emision').on('click', function (e) {
            e.preventDefault();
            abrirModalEmisionAp();
        });
        $('#ms_ap_etiq_confirmar_unidad').on('click', function (e) {
            e.preventDefault();
            confirmarUnidadApModal();
        });
        $('#ms_ap_etiq_listo').on('click', function (e) {
            e.preventDefault();
            enterFinalModalEmision();
        });
        $('#ms_ap_etiq_bruto, #ms_ap_etiq_tara').on('input change', recalcularNetoApModal);
        $(document).on('click', '.ms-ap-etiq-quitar-unidad', function (e) {
            e.preventDefault();
            if (!apModalUid) {
                return;
            }
            var idx = parseInt($(this).data('idx'), 10);
            var emi = ensureEmision(apModalUid);
            if (!emi.unidades[idx]) {
                return;
            }
            emi.unidades.splice(idx, 1);
            emi.unidades.forEach(function (u, i) { u.nro_apertura = i + 1; });
            $('#ms_ap_etiq_badge').text(emi.unidades.length + ' / ' + (parseInt(emi.cant_unid_separa, 10) || 1)).show();
            renderApModalUnidades();
            syncEmisionHiddens();
            actualizarEmisionUi();
            emisionSinGrabar = true;
            prepararSiguienteUnidadApModal();
        });
        $(document).on('click', '.ms-ap-etiq-unidad-fila', function (e) {
            if ($(e.target).closest('.ms-ap-etiq-quitar-unidad').length) {
                return;
            }
            var idx = parseInt($(this).data('idx'), 10);
            cargarUnidadApEnModal(idx);
            setApModalMsg('Unidad ' + (idx + 1) + ' cargada. Cambiá los datos y Enter o F8.', true);
            $('#ms_ap_etiq_tara').trigger('focus');
        });
        $('#ms_ap_etiq_cant_unid').on('change', function () {
            if (!apModalUid) {
                return;
            }
            var emi = ensureEmision(apModalUid);
            emi.cant_unid_separa = Math.max(1, Math.min(50, parseInt($(this).val(), 10) || 1));
            $('#ms_ap_etiq_badge').text(emi.unidades.length + ' / ' + emi.cant_unid_separa).show();
            if (emi.unidades.length < emi.cant_unid_separa) {
                $('#ms_ap_etiq_nro').val(emi.unidades.length + 1);
                $('#ms_ap_etiq_bruto').val('');
                $('#ms_ap_etiq_tara').val('0');
                $('#ms_ap_etiq_neto').val('');
                setApModalMsg('Faltan ' + (emi.cant_unid_separa - emi.unidades.length) + ' unidad(es). Cargá el peso y Enter.', false);
            } else if (emi.unidades.length) {
                $('#ms_ap_etiq_nro').val(emi.unidades.length);
                $('#ms_ap_etiq_bruto').val('');
                $('#ms_ap_etiq_tara').val('0');
                $('#ms_ap_etiq_neto').val('');
            }
        });
        // Enter = campo siguiente, igual que el modal de Recepción Surmar.
        // En captura: depmae/consulta.js frena Enter en todos los input y un handler delegado no llega a correr.
        var modalEmision = document.getElementById('modalEmisionEtiquetaApSurmar');
        if (modalEmision) {
            modalEmision.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.keyCode !== 13) {
                    return;
                }
                if (!$(e.target).hasClass('ms-ap-etiq-nav')) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                var $fields = $(modalEmision).find('.ms-ap-etiq-nav:visible:not([readonly]):not([disabled])');
                var $next = $fields.eq($fields.index(e.target) + 1);
                if (!$next.length) {
                    enterFinalModalEmision();
                    return;
                }
                $next.trigger('focus');
                if ($next.is('input')) {
                    try { $next[0].select(); } catch (err) { /* ignore */ }
                }
            }, true);
        }

        // F7 abre emisión AP. F8 = Listo del modal, o reimprime todas las ya grabadas.
        document.addEventListener('keydown', function (e) {
            var esF7 = e.key === 'F7' || e.keyCode === 118;
            var esF8 = e.key === 'F8' || e.keyCode === 119;
            if (!esF7 && !esF8) {
                return;
            }
            if (e.ctrlKey || e.altKey || e.shiftKey || e.metaKey) {
                return;
            }
            if (!debeMostrar()) {
                return;
            }
            if (!modalEmisionAbierto() && ($('body').hasClass('modal-open') || $('.modal.show').length)) {
                return;
            }
            e.preventDefault();
            if (e.repeat) {
                return;
            }
            if (esF7) {
                if (modalEmisionAbierto()) {
                    return;
                }
                var $btn = $('#ms_ap_abrir_emision');
                if ($btn.is(':visible') && !$btn.prop('disabled')) {
                    $btn.trigger('click');
                }
                return;
            }
            imprimirDesdeAtajo();
        }, true);

        // Escape libera overlay/modales huérfanos si la pantalla quedó bloqueada.
        $(document).on('keydown.msSurmarLiberar', function (e) {
            if (e.key === 'Escape' && !$('#modalEmisionEtiquetaApSurmar').hasClass('show')) {
                liberarOverlaySiHubiera();
            }
        });
    });

    window.msSurmarEtiquetasToggle = togglePanel;
    window.msSurmarValidarAntesDeSubmit = validarAntesDeSubmit;
})(jQuery);
