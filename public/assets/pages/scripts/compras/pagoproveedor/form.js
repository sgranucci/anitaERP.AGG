(function ($) {
    'use strict';

    var $form = $('#form-pagoproveedor');
    if (!$form.length) {
        return;
    }

    var urlDeuda = (typeof carpetaBase !== 'undefined' ? carpetaBase : '') + '/compras/pagoproveedor/api/deuda-proveedor';
    var urlImportarDeudaAnita = (typeof carpetaBase !== 'undefined' ? carpetaBase : '') + '/compras/pagoproveedor/api/importar-deuda-anita';
    var urlRet = (typeof carpetaBase !== 'undefined' ? carpetaBase : '') + '/compras/pagoproveedor/api/calcular-retenciones';
    var urlCot = (typeof carpetaBase !== 'undefined' ? carpetaBase : '') + '/compras/comprobante-proveedor/api/cotizacion-moneda-fecha';
    var monedaLocalId = 1;
    var monedaRefMeId = 2; // DOL: TC de referencia para expresar movimientos MN en ME
    var cotDiaPorMoneda = {};
    var deudaXhr = null;
    var deudaReqSeq = 0;
    var importarDeudaAnitaXhr = null;

    function csrfTokenPp() {
        return $('meta[name="csrf-token"]').attr('content') || $form.find('input[name="_token"]').val() || '';
    }

    /** Lee empresa/proveedor del form de OP (no de otros widgets del layout). */
    function leerContextoDeudaOp() {
        var proveedorId = parseInt(String($form.find('input[name="proveedor_id"]').val() || '0'), 10) || 0;
        var empresaId = parseInt(String($form.find('select[name="empresa_id"]').val() || '0'), 10) || 0;
        if (!empresaId) {
            empresaId = parseInt(String($form.find('input[name="empresa_id"]').val() || '0'), 10) || 0;
        }
        var codigo = String($form.find('#codigoproveedor').val() || '').trim();
        return {
            proveedorId: proveedorId,
            empresaId: empresaId,
            codigo: codigo
        };
    }

    function actualizarBotonImportarDeudaAnita() {
        var $btn = $('#btn-importar-deuda-anita');
        if (!$btn.length) {
            return;
        }
        var ctx = leerContextoDeudaOp();
        var ocupado = !!($btn.data('ocupado'));
        var listo = ctx.proveedorId > 0 && ctx.empresaId > 0;
        $btn.prop('disabled', ocupado || !listo);
        $btn.data('ppProveedorId', ctx.proveedorId);
        $btn.data('ppEmpresaId', ctx.empresaId);
        $btn.data('ppProveedorCodigo', ctx.codigo);
        if (listo) {
            var $box = $('#pp-aviso-importar-deuda-anita');
            if ($box.length && $box.hasClass('alert-warning')) {
                var txt = String($box.text() || '');
                if (txt.indexOf('Seleccione empresa y proveedor') >= 0) {
                    $box.addClass('d-none').hide().text('');
                }
            }
        }
    }

    function setImportarDeudaAnitaOcupado(ocupado, texto) {
        var $btn = $('#btn-importar-deuda-anita');
        if (!$btn.length) {
            return;
        }
        $btn.data('ocupado', ocupado ? 1 : 0);
        if (ocupado) {
            $btn.prop('disabled', true);
            $btn.html('<i class="fa fa-spinner fa-spin"></i> ' + (texto || 'Importando…'));
        } else {
            $btn.html('<i class="fa fa-download"></i> Completar desde Anita');
            actualizarBotonImportarDeudaAnita();
        }
    }

    function mostrarAvisoImportarDeudaAnita(tipo, texto) {
        var $box = $('#pp-aviso-importar-deuda-anita');
        if (!$box.length) {
            $box = $('<div id="pp-aviso-importar-deuda-anita" class="alert py-2 mb-2" role="alert"></div>');
            $('#btn-importar-deuda-anita').closest('.d-flex').after($box);
        }
        $box
            .removeClass('alert-success alert-warning alert-danger alert-info d-none')
            .addClass(tipo === 'ok' ? 'alert-success' : (tipo === 'warn' ? 'alert-warning' : 'alert-danger'))
            .text(texto)
            .show();
    }

    function importarDeudaAnitaYRefrescar() {
        var ctx = leerContextoDeudaOp();
        var $btn = $('#btn-importar-deuda-anita');
        if (ctx.proveedorId <= 0) {
            ctx.proveedorId = parseInt(String($btn.data('ppProveedorId') || '0'), 10) || 0;
        }
        if (ctx.empresaId <= 0) {
            ctx.empresaId = parseInt(String($btn.data('ppEmpresaId') || '0'), 10) || 0;
        }
        if (!ctx.codigo) {
            ctx.codigo = String($btn.data('ppProveedorCodigo') || '').trim();
        }
        if (ctx.proveedorId <= 0 || ctx.empresaId <= 0) {
            var falta = [];
            if (ctx.empresaId <= 0) {
                falta.push('empresa');
            }
            if (ctx.proveedorId <= 0) {
                falta.push('proveedor');
            }
            mostrarAvisoImportarDeudaAnita(
                'warn',
                'Falta seleccionar ' + falta.join(' y ') + ' antes de completar desde Anita.'
            );
            return;
        }
        if (importarDeudaAnitaXhr && importarDeudaAnitaXhr.readyState !== 4) {
            return;
        }

        setImportarDeudaAnitaOcupado(true, 'Importando deuda Anita…');
        mostrarAvisoImportarDeudaAnita('ok', 'Consultando Anita Bridge e importando deuda impaga al ERP…');

        importarDeudaAnitaXhr = $.ajax({
            url: urlImportarDeudaAnita,
            method: 'POST',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': csrfTokenPp() },
            data: {
                _token: csrfTokenPp(),
                proveedor_id: ctx.proveedorId,
                empresa_id: ctx.empresaId,
                proveedor: ctx.codigo
            }
        })
            .done(function (res) {
                if (!res || !res.ok) {
                    mostrarAvisoImportarDeudaAnita('err', (res && res.error) ? res.error : 'No se pudo importar la deuda.');
                    return;
                }
                var msg = res.mensaje || 'Deuda Anita importada.';
                var errores = (res.stats && res.stats.errores) ? res.stats.errores : [];
                if (errores.length) {
                    mostrarAvisoImportarDeudaAnita('warn', msg + ' Avisos: ' + errores.slice(0, 3).join(' | '));
                } else {
                    mostrarAvisoImportarDeudaAnita('ok', msg + ' Actualizando grilla…');
                }
                cargarDeuda();
            })
            .fail(function (xhr) {
                var msg = 'Error al importar deuda Anita.';
                if (xhr && xhr.responseJSON) {
                    msg = xhr.responseJSON.error || xhr.responseJSON.message || msg;
                }
                mostrarAvisoImportarDeudaAnita('err', msg);
            })
            .always(function () {
                setImportarDeudaAnitaOcupado(false);
            });
    }

    function fmt(n) {
        return (Number(n) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function cotNorm(v) {
        var n = Number(v) || 0;
        return n > 0 ? n : 1;
    }

    function esLocal(id) {
        return Number(id) <= monedaLocalId;
    }

    function monedaPagoId() {
        return parseInt($('#moneda_id').val() || '1', 10) || 1;
    }

    function modoCot() {
        return String($('#modo_cotizacion').val() || 'factura');
    }

    function cotPagoODia(monedaDeuda, cotDeuda) {
        var modo = modoCot();
        // Cotización de la factura: siempre la cot de la fila (misma moneda o cruzada).
        // Alineado a PagoproveedorLiquidacionSupport::cotizacionAplicadaDefault.
        if (modo !== 'dia') {
            return cotNorm(cotDeuda);
        }
        // Modo día: header / cot del día (MN→MN usa DOL de referencia).
        var midMe;
        if (esLocal(monedaDeuda) && esLocal(monedaPagoId())) {
            midMe = monedaRefMeId;
        } else {
            midMe = esLocal(monedaDeuda) ? monedaPagoId() : Number(monedaDeuda);
        }
        if (cotDiaPorMoneda[midMe] > 0) {
            return cotDiaPorMoneda[midMe];
        }
        var header = parseFloat($('#cotizacion').val() || '0') || 0;
        if (header > 1) {
            return header;
        }
        return cotNorm(cotDeuda);
    }

    function refrescarCotizacionHeader(forzar) {
        var fecha = $('#fecha').val();
        var $cot = $('#cotizacion');
        if (!fecha || !$cot.length) {
            return;
        }
        var actual = parseFloat($cot.val() || '0') || 0;
        if (!forzar && actual > 1) {
            return;
        }
        var mid = esLocal(monedaPagoId()) ? monedaRefMeId : monedaPagoId();
        $.getJSON(urlCot, { fecha: fecha, moneda_id: mid })
            .done(function (res) {
                var cot = parseFloat(res && res.cotizacion);
                if (cot > 1) {
                    $cot.val(cot);
                    cotDiaPorMoneda[mid] = cot;
                    sincronizarCamposAplicacion();
                }
            });
    }

    function liquidarFila($monto) {
        var monto = parseFloat($monto.val() || '0') || 0;
        var monedaDeuda = parseInt($monto.data('moneda') || '1', 10) || 1;
        var cotDeuda = cotNorm($monto.data('cotizacion'));
        var monedaPago = monedaPagoId();
        var cotApl = cotPagoODia(monedaDeuda, cotDeuda);
        var cruzada = monedaDeuda !== monedaPago;
        if (!cruzada) {
            var dcMisma = Math.round((monto * (cotDeuda - cotApl)) * 10000) / 10000;
            return {
                cot_aplicada: cotApl,
                equivalente: monto,
                dc: Math.abs(dcMisma) < 0.01 ? 0 : dcMisma
            };
        }
        var equiv;
        if (esLocal(monedaDeuda) && !esLocal(monedaPago)) {
            equiv = monto / cotApl;
        } else if (!esLocal(monedaDeuda) && esLocal(monedaPago)) {
            equiv = monto * cotApl;
        } else {
            equiv = (monto * cotApl) / cotNorm($('#cotizacion').val());
        }
        equiv = Math.round(equiv * 10000) / 10000;
        var valorDeuda = esLocal(monedaDeuda) ? monto : monto * cotDeuda;
        var valorPago = esLocal(monedaPago) ? equiv : equiv * cotApl;
        var dc = Math.round((valorDeuda - valorPago) * 10000) / 10000;
        return {
            cot_aplicada: cotApl,
            equivalente: equiv,
            dc: Math.abs(dc) < 0.01 ? 0 : dc
        };
    }

    function hoyYmd() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function fechaAr(ymd) {
        var s = String(ymd || '').slice(0, 10);
        var m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) {
            return s;
        }
        return m[3] + '/' + m[2] + '/' + m[1];
    }

    function signoFila($tr) {
        var s = parseInt($tr.data('signo') || '1', 10);
        return s < 0 ? -1 : 1;
    }

    function calcularResumenDeuda() {
        var saldo = 0;
        var aplicado = 0;
        var equiv = 0;
        var dc = 0;
        var n = 0;
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            var $monto = $tr.find('.pp-monto-aplicar');
            if (!$monto.length) {
                return;
            }
            var signo = signoFila($tr);
            saldo += signo * (parseFloat($monto.data('saldo') || '0') || 0);
            var liq = pintarFila($tr);
            var monto = parseFloat($monto.val() || '0') || 0;
            var chk = $tr.find('.pp-sel-deuda').is(':checked');
            if (chk && monto > 0) {
                aplicado += signo * monto;
                equiv += signo * (liq.equivalente || 0);
                dc += liq.dc || 0;
                n += 1;
            }
        });
        return { saldo: saldo, aplicado: aplicado, equiv: equiv, dc: dc, n: n };
    }

    function actualizarCheckTodas() {
        var $todas = $('#pp-sel-deuda-todas');
        if (!$todas.length) {
            return;
        }
        var $checks = $('#tabla-deuda-proveedor tbody .pp-sel-deuda');
        var n = $checks.length;
        var nChecked = $checks.filter(':checked').length;
        $todas.prop('disabled', n === 0);
        $todas.prop('indeterminate', n > 0 && nChecked > 0 && nChecked < n);
        $todas.prop('checked', n > 0 && nChecked === n);
    }

    function aplicarInclusionFila($tr, checked) {
        var $chk = $tr.find('.pp-sel-deuda');
        var $monto = $tr.find('.pp-monto-aplicar');
        if (!$chk.length) {
            return;
        }
        $chk.prop('checked', checked);
        if (checked && $monto.length) {
            var actual = parseFloat($monto.val() || '0') || 0;
            if (!actual) {
                $monto.val($monto.data('saldo'));
            }
        } else if (!checked && $monto.length) {
            $monto.val('');
        }
    }

    function textoDc(dc) {
        if (Math.abs(dc) < 0.01) {
            return '—';
        }
        return fmt(Math.abs(dc)) + (dc > 0 ? ' pérdida' : ' ganancia');
    }

    function pintarResumenDesembolso() {
        var d = calcularResumenDeuda();
        var medios = typeof window.totalMediosPagoproveedor === 'function'
            ? window.totalMediosPagoproveedor()
            : Number(window.ppTotalMedios || 0);
        window.ppTotalMedios = medios;
        var retenciones = Number(window.ppTotalRetenciones || 0);
        var base = opaRetencionActiva() ? totalOpaRetencion() : d.equiv;
        var desembolsar = Math.round((base - retenciones) * 100) / 100;
        if (desembolsar < 0) {
            desembolsar = 0;
        }
        var dif = Math.round((medios - desembolsar) * 100) / 100;
        window.ppADesembolsar = desembolsar;
        $('#pp-card-saldo, #pp-tfoot-saldo').text(fmt(d.saldo));
        $('#pp-card-aplicado, #pp-tfoot-aplicado').text(fmt(d.aplicado));
        $('#pp-card-equiv, #pp-tfoot-equiv').text(fmt(d.equiv));
        $('#pp-card-dc, #pp-tfoot-dc').text(textoDc(d.dc));
        $('#pp-bar-aplicado').text(fmt(d.equiv));
        $('#pp-bar-retenciones').text(fmt(retenciones));
        $('#pp-bar-desembolsar').text(fmt(desembolsar));
        $('#pp-bar-medios').text(fmt(medios));
        $('#pp-bar-dif').text(fmt(dif));
        $('#pp-bar-dc').text(textoDc(d.dc));
        $('#pp-ref-aplicado-txt').text(fmt(d.equiv));
        $('#pp-ref-retenciones-txt').text(fmt(retenciones));
        $('#pp-ref-desembolsar-txt').text(fmt(desembolsar));
        $('#pp-ref-cuentas-txt').text(fmt(medios));
        $('#pp-ref-falta-txt').text(fmt(dif));
        var $dif = $('#pp-bar-dif, #pp-ref-falta-txt');
        $dif.toggleClass('text-danger', Math.abs(dif) >= 0.01 && dif < 0);
        $dif.toggleClass('text-success', Math.abs(dif) >= 0.01 && dif > 0);
        var hayFilas = $('#tabla-deuda-proveedor tbody .pp-monto-aplicar').length > 0;
        $('.pp-deuda-tfoot').toggle(hayFilas);
        actualizarCheckTodas();
        window.ppResumenDeuda = d;
        var ph = desembolsar > 0 ? desembolsar.toFixed(2) : '';
        $('#tbody-cuenta-table .monto').attr('placeholder', ph);
        $('#tbody-cheque-emitido-table .montocheque_emitido').attr('placeholder', ph);
        return d;
    }

    window.pintarResumenDesembolso = pintarResumenDesembolso;

    function pintarFila($tr) {
        var $monto = $tr.find('.pp-monto-aplicar');
        if (!$monto.length) {
            return { equivalente: 0 };
        }
        var liq = liquidarFila($monto);
        var signo = signoFila($tr);
        var equivMostrar = liq.equivalente * signo;
        $tr.find('.pp-cot-liq').text(liq.cot_aplicada.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 4 }));
        $tr.find('.pp-equiv').text(fmt(equivMostrar)).toggleClass('text-success', signo < 0);
        var $dc = $tr.find('.pp-dc');
        if (Math.abs(liq.dc) < 0.01) {
            $dc.text('—').removeClass('text-danger text-success');
        } else {
            $dc.text(fmt(Math.abs(liq.dc)) + (liq.dc > 0 ? ' pérdida' : ' ganancia'))
                .toggleClass('text-danger', liq.dc > 0)
                .toggleClass('text-success', liq.dc < 0);
        }
        $monto.data('cot-aplicada', liq.cot_aplicada);
        $monto.data('dc', liq.dc);
        $monto.data('equivalente', liq.equivalente);
        return liq;
    }

    function mensajeDeuda(texto) {
        $('#tabla-deuda-proveedor tbody').html(
            '<tr><td colspan="9" class="text-muted text-center">' + $('<div>').text(texto).html() + '</td></tr>'
        );
        pintarResumenDesembolso();
    }

    /** Snapshot de lo que el usuario ya tildó/escribió, para no perderlo si la deuda se recarga. */
    function capturarSeleccionDeuda() {
        var mapa = {};
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            var ccId = parseInt($tr.data('cc-id') || '0', 10);
            if (!ccId) {
                return;
            }
            var $monto = $tr.find('.pp-monto-aplicar');
            mapa[ccId] = {
                checked: $tr.find('.pp-sel-deuda').is(':checked'),
                monto: parseFloat($monto.val() || '0') || 0
            };
        });
        return mapa;
    }

    function cargarDeuda() {
        var ctx = leerContextoDeudaOp();
        var proveedorId = ctx.proveedorId;
        var empresaId = ctx.empresaId;
        var pagoId = parseInt($('#pagoproveedor_id').val() || '0', 10);
        var $tb = $('#tabla-deuda-proveedor tbody');
        actualizarBotonImportarDeudaAnita();
        if (!empresaId) {
            mensajeDeuda(proveedorId ? 'Seleccione empresa para ver la deuda' : 'Seleccione empresa y proveedor');
            return;
        }
        if (!proveedorId) {
            mensajeDeuda('Seleccione proveedor');
            return;
        }

        var seleccionPrevia = capturarSeleccionDeuda();
        // Tras error de grabación: old() de aplicaciones (page reload pierde la grilla).
        // No se descarta hasta pintar, por si hay dos cargas en paralelo.
        if (Object.keys(seleccionPrevia).length === 0 && window.ppOldAplicaciones && window.ppOldAplicaciones.length) {
            window.ppOldAplicaciones.forEach(function (a) {
                var id = parseInt(a.id || a.cc_id || '0', 10);
                var monto = parseFloat(a.monto || '0') || 0;
                if (id > 0 && monto > 0) {
                    seleccionPrevia[id] = { checked: true, monto: monto };
                }
            });
        }
        var reqId = ++deudaReqSeq;
        if (deudaXhr && deudaXhr.readyState !== 4) {
            try {
                deudaXhr.abort();
            } catch (e) { /* ignore */ }
        }

        $tb.html('<tr><td colspan="9" class="text-muted text-center">Cargando deuda…</td></tr>');
        var params = { proveedor_id: proveedorId, empresa_id: empresaId };
        if (pagoId > 0) {
            params.pagoproveedor_id = pagoId;
        }
        deudaXhr = $.getJSON(urlDeuda, params)
            .done(function (res) {
                if (reqId !== deudaReqSeq) {
                    return;
                }
                var filas = res.filas || [];
                if (!filas.length) {
                    mensajeDeuda(res.aviso || 'Sin deuda pendiente');
                    return;
                }
                var html = '';
                var hoy = hoyYmd();
                filas.forEach(function (f) {
                    var esCredito = Number(f.signo) < 0 || f.lado === 'credito';
                    var vencida = !esCredito && f.vencimiento && String(f.vencimiento) < hoy;
                    var aplicadoOp = parseFloat(f.aplicado_op || 0) || 0;
                    var prev = seleccionPrevia[f.id];
                    var montoIni = aplicadoOp > 0 ? aplicadoOp : 0;
                    var checked = aplicadoOp > 0;
                    if (prev) {
                        if (prev.checked || prev.monto > 0) {
                            checked = true;
                            montoIni = prev.monto > 0 ? prev.monto : (aplicadoOp > 0 ? aplicadoOp : (parseFloat(f.saldo) || 0));
                        }
                    }
                    var linkComp = '';
                    if (f.comprobante_url) {
                        var tituloLink = f.es_opa ? 'Ver OPA' : (esCredito ? 'Ver nota de crédito' : 'Ver factura');
                        linkComp = ' <a class="btn-accion-tabla tooltipsC text-primary" href="'
                            + $('<div>').text(f.comprobante_url).html()
                            + '" target="_blank" rel="noopener" title="' + tituloLink + '">'
                            + '<i class="fa fa-edit"></i></a>';
                    }
                    var clases = [];
                    if (vencida) {
                        clases.push('table-danger');
                    } else if (esCredito) {
                        clases.push('pp-fila-credito');
                    }
                    html += '<tr data-cc-id="' + f.id + '" data-signo="' + (esCredito ? '-1' : '1') + '"'
                        + ' data-lado="' + (esCredito ? 'credito' : 'deuda') + '"'
                        + (f.es_opa ? ' data-es-opa="1"' : '')
                        + (clases.length ? ' class="' + clases.join(' ') + '"' : '') + '>'
                        + '<td class="text-center"><input type="checkbox" class="pp-sel-deuda"' + (checked ? ' checked' : '') + '></td>'
                        + '<td>' + $('<div>').text(f.comprobante).html() + linkComp + '</td>'
                        + '<td class="text-nowrap">' + fechaAr(f.vencimiento) + '</td>'
                        + '<td>' + (f.moneda || '') + '</td>'
                        + '<td class="text-right text-nowrap">' + fmt(f.saldo) + '</td>'
                        + '<td class="text-right pp-col-aplicar">'
                        + '<input type="number" step="0.01" min="0" class="form-control form-control-sm text-right pp-monto-aplicar" value="'
                        + montoIni + '"'
                        + ' data-saldo="' + f.saldo + '" data-moneda="' + f.moneda_id + '" data-cotizacion="' + f.cotizacion + '">'
                        + '</td>'
                        + '<td class="text-right pp-cot-liq">—</td>'
                        + '<td class="text-right pp-equiv">—</td>'
                        + '<td class="text-right pp-dc">—</td>'
                        + '</tr>';
                });
                $tb.html(html);
                refrescarCotDia(filas);
                sincronizarCamposAplicacion();
                window.ppOldAplicaciones = null;
                if (window.ppOldRetencionesJson) {
                    try {
                        pintarResumenRetenciones(JSON.parse(window.ppOldRetencionesJson));
                    } catch (e) { /* ignore */ }
                    window.ppOldRetencionesJson = null;
                } else if (typeof window.calcularRetencionesPagoproveedor === 'function') {
                    window.calcularRetencionesPagoproveedor();
                }
            })
            .fail(function (xhr, status) {
                if (status === 'abort' || reqId !== deudaReqSeq) {
                    return;
                }
                mensajeDeuda('No se pudo cargar la deuda del proveedor');
            });
    }

    function refrescarCotDia(filas) {
        var fecha = $('#fecha').val();
        var ids = {};
        (filas || []).forEach(function (f) {
            if (!esLocal(f.moneda_id)) {
                ids[f.moneda_id] = true;
            }
        });
        if (!esLocal(monedaPagoId())) {
            ids[monedaPagoId()] = true;
        } else {
            // Pago MN: igual necesitamos DOL del día para el header / modo día.
            ids[monedaRefMeId] = true;
        }
        Object.keys(ids).forEach(function (mid) {
            if (!fecha) {
                return;
            }
            $.getJSON(urlCot, { fecha: fecha, moneda_id: mid })
                .done(function (res) {
                    var cot = parseFloat(res && res.cotizacion);
                    if (cot > 0) {
                        cotDiaPorMoneda[mid] = cot;
                        if (Number(mid) === monedaRefMeId || Number(mid) === monedaPagoId()) {
                            var actual = parseFloat($('#cotizacion').val() || '0') || 0;
                            if (actual <= 1 && cot > 1) {
                                $('#cotizacion').val(cot);
                            }
                        }
                        sincronizarCamposAplicacion();
                    }
                });
        });
    }

    // OPA sin facturas aplicadas con base de retención informada (solapa Retenciones).
    function hayDeudaAplicada() {
        var hay = false;
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            var monto = parseFloat(String($tr.find('.pp-monto-aplicar').val() || '0').replace(',', '.')) || 0;
            if ($tr.find('.pp-sel-deuda').is(':checked') && monto > 0) {
                hay = true;
                return false;
            }
        });
        return hay;
    }

    function opaRetencionActiva() {
        return $('#pp-ret-opa-activa').is(':checked') && !hayDeudaAplicada();
    }

    function totalOpaRetencion() {
        var n = parseFloat(String($('#pp-ret-opa-total').val() || '0').replace(',', '.')) || 0;
        return Math.round(n * 100) / 100;
    }

    function actualizarBloqueOpaRetencion() {
        var $bloque = $('#pp-ret-opa-bloque');
        if (!$bloque.length) {
            return;
        }
        $bloque.toggleClass('d-none', hayDeudaAplicada());
        var activa = $('#pp-ret-opa-activa').is(':checked');
        $('#pp-ret-opa-cuerpo').toggleClass('d-none', !activa);
        var porMonto = ($('input[name="retencion_modo"]:checked').val() || 'monto') === 'monto';
        $('#pp-ret-opa-neto-wrap').toggleClass('d-none', !porMonto);
        $('#pp-ret-opa-tasa-wrap, #pp-ret-opa-calc-wrap').toggleClass('d-none', porMonto);
        $('#pp-ret-opa-neto').prop('disabled', !porMonto);
        $('#pp-ret-opa-tasa').prop('disabled', porMonto);

        var total = totalOpaRetencion();
        var tasa = parseFloat($('#pp-ret-opa-tasa').val() || '');
        if (!porMonto && !isNaN(tasa) && total > 0) {
            var neto = Math.round((total / (1 + tasa / 100)) * 100) / 100;
            $('#pp-ret-opa-neto-calc').text(fmt(neto));
            $('#pp-ret-opa-iva-calc').text(fmt(Math.round((total - neto) * 100) / 100));
        } else if (!porMonto) {
            $('#pp-ret-opa-neto-calc, #pp-ret-opa-iva-calc').text('—');
        }
    }

    function sincronizarCamposAplicacion() {
        actualizarBloqueOpaRetencion();
        $form.find('input[name="idcuentacorrientes[]"],input[name="montoaplicadocomprobantes[]"],input[name="monedacomprobante_ids[]"],input[name="cotizacioncomprobantes[]"],input[name="cotizacion_aplicada_dia[]"],input[name="diferencias_cambio[]"],input[name="anticipo"],input[name="totalanticipo"]').remove();
        var totalPago = 0;
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            var $chk = $tr.find('.pp-sel-deuda');
            var $monto = $tr.find('.pp-monto-aplicar');
            if (!$monto.length) {
                return;
            }
            var monto = parseFloat($monto.val() || '0') || 0;
            var liq = pintarFila($tr);
            if (!$chk.is(':checked') || monto <= 0) {
                return;
            }
            var ccId = $tr.data('cc-id');
            $form.append($('<input type="hidden" name="idcuentacorrientes[]">').val(ccId));
            $form.append($('<input type="hidden" name="montoaplicadocomprobantes[]">').val(monto));
            $form.append($('<input type="hidden" name="monedacomprobante_ids[]">').val($monto.data('moneda')));
            $form.append($('<input type="hidden" name="cotizacioncomprobantes[]">').val($monto.data('cotizacion')));
            $form.append($('<input type="hidden" name="cotizacion_aplicada_dia[]">').val(liq.cot_aplicada));
            $form.append($('<input type="hidden" name="diferencias_cambio[]">').val(liq.dc));
            totalPago += signoFila($tr) * liq.equivalente;
        });

        // Residuo de medios sin aplicar a deuda = anticipo. Con facturas, el servidor
        // lo graba como OPA aparte; sin facturas, la propia orden pasa a ser OPA.
        var medios = typeof window.totalMediosPagoproveedor === 'function'
            ? window.totalMediosPagoproveedor()
            : Number(window.ppTotalMedios || 0);
        var retenciones = Number(window.ppTotalRetenciones || 0);
        var opaRet = opaRetencionActiva();
        var desembolsar = Math.round((totalPago - retenciones) * 100) / 100;
        if (opaRet) {
            // OPA sin facturas con base informada: lo que sale es el total menos retenciones.
            desembolsar = Math.round((totalOpaRetencion() - retenciones) * 100) / 100;
        }
        if (desembolsar < 0) {
            desembolsar = 0;
        }
        var residual = Math.round((medios - desembolsar) * 100) / 100;
        var montoOp;
        if (opaRet) {
            // Sin facturas, todo el monto de la OPA es anticipo: el total informado más el medio extra.
            montoOp = Math.round((totalOpaRetencion() + (residual > 0.01 ? residual : 0)) * 100) / 100;
            $form.append($('<input type="hidden" name="anticipo">').val(montoOp.toFixed(2)));
            $form.append($('<input type="hidden" name="totalanticipo">').val(montoOp.toFixed(2)));
        } else {
            if (residual > 0.01) {
                $form.append($('<input type="hidden" name="anticipo">').val(residual.toFixed(2)));
                $form.append($('<input type="hidden" name="totalanticipo">').val(residual.toFixed(2)));
            }
            // TOTAL OP: aplicaciones + residual de medios (aunque el asiento sea manual).
            montoOp = totalPago + (residual > 0.01 ? residual : 0);
        }
        $('#monto').val(montoOp.toFixed(2));
        pintarResumenDesembolso();
    }
    window.sincronizarCamposAplicacion = sincronizarCamposAplicacion;

    // Sobrante igual a las retenciones (total o una sola) = medio cargado por el total de la
    // factura sin descontar lo retenido. Devuelve el sobrante o 0 si no es el caso.
    function sobranteEsRetencionSinDescontar() {
        if (!$form.find('input[name="idcuentacorrientes[]"]').length) {
            return 0;
        }
        var sobrante = Math.round((parseFloat($form.find('input[name="anticipo"]').val() || '0') || 0) * 100) / 100;
        if (sobrante < 0.01) {
            return 0;
        }
        var res = window.ppUltimoCalculoRetenciones || {};
        var candidatos = [Number(window.ppTotalRetenciones || 0)];
        ['ganancias', 'iva', 'suss', 'iibb'].forEach(function (k) {
            var r = res[k] || {};
            if (r.aplica) {
                candidatos.push(Number(r.importe) || 0);
            }
        });
        for (var i = 0; i < candidatos.length; i++) {
            var ret = Math.round(candidatos[i] * 100) / 100;
            if (ret > 0 && Math.abs(sobrante - ret) < 0.01) {
                return sobrante;
            }
        }
        return 0;
    }
    window.ppSobranteEsRetencionSinDescontar = sobranteEsRetencionSinDescontar;

    $(document).on('change', '#pp-sel-deuda-todas', function () {
        var checked = this.checked;
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            aplicarInclusionFila($(this), checked);
        });
        sincronizarCamposAplicacion();
        programarCalculoRetenciones();
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    });

    $(document).on('change', '.pp-sel-deuda', function () {
        var $tr = $(this).closest('tr');
        var $monto = $tr.find('.pp-monto-aplicar');
        if (this.checked) {
            if (!parseFloat($monto.val()) || parseFloat($monto.val()) === 0) {
                $monto.val($monto.data('saldo'));
            }
        } else {
            $monto.val('');
        }
        sincronizarCamposAplicacion();
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    });

    $(document).on('input change', '.pp-monto-aplicar', function () {
        var $tr = $(this).closest('tr');
        var monto = parseFloat($(this).val() || '0') || 0;
        $tr.find('.pp-sel-deuda').prop('checked', monto > 0.009);
        sincronizarCamposAplicacion();
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    });

    function limpiarAplicacionesPagoproveedor() {
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            var $tr = $(this);
            if (!$tr.find('.pp-monto-aplicar').length) {
                return;
            }
            $tr.find('.pp-sel-deuda').prop('checked', false);
            $tr.find('.pp-monto-aplicar').val('');
        });
        sincronizarCamposAplicacion();
        if (typeof programarCalculoRetenciones === 'function') {
            programarCalculoRetenciones();
        }
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    }

    function aplicarSecuencialPorMontoPagoproveedor(montoTotal) {
        var restante = Math.round((parseFloat(String(montoTotal || '0').replace(',', '.')) || 0) * 100) / 100;
        limpiarAplicacionesPagoproveedor();
        if (restante <= 0.009) {
            return;
        }
        $('#tabla-deuda-proveedor tbody tr').each(function () {
            if (restante <= 0.009) {
                return false;
            }
            var $tr = $(this);
            var $monto = $tr.find('.pp-monto-aplicar');
            if (!$monto.length) {
                return;
            }
            // Solo deudas (facturas); NC/OPA (signo negativo) se tildan a mano.
            if (signoFila($tr) < 0) {
                return;
            }
            var saldo = parseFloat($monto.data('saldo') || '0') || 0;
            var aplicar = Math.min(saldo, restante);
            if (aplicar <= 0.009) {
                return;
            }
            $monto.val(aplicar.toFixed(2));
            $tr.find('.pp-sel-deuda').prop('checked', true);
            restante = Math.round((restante - aplicar) * 100) / 100;
        });
        sincronizarCamposAplicacion();
        if (typeof programarCalculoRetenciones === 'function') {
            programarCalculoRetenciones();
        }
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    }

    $(document).on('click', '#pp-btn-aplicar-secuencial', function (e) {
        e.preventDefault();
        aplicarSecuencialPorMontoPagoproveedor($('#pp-monto-aplicar-secuencial').val());
    });
    $(document).on('keydown', '#pp-monto-aplicar-secuencial', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            aplicarSecuencialPorMontoPagoproveedor($(this).val());
        }
    });
    $(document).on('click', '#pp-btn-limpiar-aplicaciones', function (e) {
        e.preventDefault();
        limpiarAplicacionesPagoproveedor();
    });

    $('#proveedor_id')
        .off('change.ppDeudaProv')
        .on('change.ppDeudaProv', function () {
            actualizarBotonImportarDeudaAnita();
            cargarDeuda();
        });
    $(document)
        .off('change.cpProveedorCargado.ppDeuda', '#proveedor_id')
        .on('change.cpProveedorCargado.ppDeuda', '#proveedor_id', function () {
            actualizarBotonImportarDeudaAnita();
            cargarDeuda();
        });
    $(document)
        .off('change.ppEmpresaDeuda', '#empresa_id')
        .on('change.ppEmpresaDeuda', '#empresa_id', function () {
            actualizarBotonImportarDeudaAnita();
            cargarDeuda();
            if (typeof window.calcularRetencionesPagoproveedor === 'function') {
                window.calcularRetencionesPagoproveedor();
            }
        });

    $(document)
        .off('click.ppImportarDeudaAnita', '#btn-importar-deuda-anita')
        .on('click.ppImportarDeudaAnita', '#btn-importar-deuda-anita', function (e) {
            e.preventDefault();
            e.stopPropagation();
            importarDeudaAnitaYRefrescar();
        });

    actualizarBotonImportarDeudaAnita();
    $('#moneda_id, #cotizacion, #modo_cotizacion, #fecha').on('change', function () {
        if (this.id === 'fecha' || this.id === 'moneda_id') {
            refrescarCotizacionHeader(true);
            var filas = [];
            $('#tabla-deuda-proveedor tbody .pp-monto-aplicar').each(function () {
                filas.push({ moneda_id: $(this).data('moneda') });
            });
            refrescarCotDia(filas);
        }
        sincronizarCamposAplicacion();
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
    });

    // Alta en PES: precargar TC DOL del día (no dejar el header en 1).
    refrescarCotizacionHeader(false);

    function filaDetalle(label, valor) {
        return '<tr><th class="text-muted" style="width:42%;font-weight:normal;">'
            + $('<div>').text(label).html()
            + '</th><td class="text-right text-nowrap">'
            + valor
            + '</td></tr>';
    }

    function fmtFechaIso(iso) {
        var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1]) : String(iso || '');
    }

    function filasExclusion(det) {
        var exc = det && det.exclusion;
        if (!exc || !(Number(exc.porcentaje) > 0)) {
            return '';
        }
        var html = filaDetalle('Exclusión %', fmt(exc.porcentaje));
        if (exc.desdefecha || exc.hastafecha) {
            html += filaDetalle(
                'Vigencia exclusión',
                fmtFechaIso(exc.desdefecha) + ' → ' + fmtFechaIso(exc.hastafecha)
            );
        }
        if (det.importe_antes_exclusion != null) {
            html += filaDetalle('Antes de exclusión', fmt(det.importe_antes_exclusion));
        }
        return html;
    }

    function etiquetaMotivo(motivo) {
        var map = {
            ok: 'Aplica',
            ok_manual: 'Aplica (manual)',
            no_retiene: 'No retiene',
            sin_regimen: 'Sin régimen',
            retiene_sin_codigo: 'Retiene y Sin código',
            alta_pendiente: 'Alta pendiente',
            bajo_minimo_no_sujeto: 'Bajo mínimo no sujeto',
            bajo_minimo_retencion: 'Bajo mínimo de retención',
            manual_requerido: 'Requiere monto manual',
            no_agente: 'Empresa no es agente',
            sin_tasa: 'Sin tasa',
            bajo_minimo_imponible: 'Bajo mínimo imponible'
        };
        return map[motivo] || String(motivo || '—');
    }

    function origenTasaLabel(origen) {
        var map = { padron: 'Padrón', fallback: 'Condición / paramétrica', override: 'Override manual' };
        return map[origen] || String(origen || '—');
    }

    var RET_META = {
        ganancias: { label: 'Ganancias', short: 'Gan.' },
        iva: { label: 'IVA', short: 'IVA' },
        suss: { label: 'SUSS', short: 'SUSS' },
        iibb: { label: 'IIBB', short: 'IIBB' }
    };

    function baseTxtRetencion(k, r) {
        if (k === 'iva') {
            return 'Neto ' + fmt(r.base_neto) + ' / IVA ' + fmt(r.base_iva);
        }
        if (r.base != null) {
            return fmt(r.base);
        }
        return '—';
    }

    function htmlDetalleTipo(tipo, res) {
        var r = (res && res[tipo]) || {};
        var html = '<div class="table-responsive"><table class="table table-sm table-bordered mb-0"><tbody>';
        if (tipo === 'ganancias') {
            var gd = r.detalle || {};
            var acum = res.acumulado_ganancias || null;
            html += filaDetalle('Estado', etiquetaMotivo(r.motivo));
            html += filaDetalle('Importe a retener', '<strong>' + fmt(r.importe) + '</strong>');
            html += filasExclusion(gd);
            html += filaDetalle('Régimen', (gd.codigo ? gd.codigo + ' — ' : '') + (gd.regimen || '—'));
            html += filaDetalle('Forma / modo', (gd.forma_calculo || '—') + (gd.modo ? ' / ' + gd.modo : ''));
            html += filaDetalle('Inscripto', gd.inscripto === true ? 'Sí' : (gd.inscripto === false ? 'No' : '—'));
            html += filaDetalle('Neto este pago', fmt(gd.neto_pago != null ? gd.neto_pago : r.base));
            html += filaDetalle('Neto acum. previo', fmt(gd.neto_acumulado_previo));
            html += filaDetalle('Neto del período', fmt(gd.neto_periodo != null ? gd.neto_periodo : r.base_periodo));
            html += filaDetalle('Mínimo no sujeto (excedente)', fmt(gd.monto_excedente));
            html += filaDetalle('Base retenible', fmt(gd.base_retenible != null ? gd.base_retenible : r.base_retenible));
            html += filaDetalle(
                gd.modo === 'escala' ? 'Alícuota del tramo %' : 'Alícuota %',
                fmt(r.alicuota)
            );
            if (gd.modo === 'escala' && gd.tramo_hasta != null) {
                var hastaTxt = Number(gd.tramo_hasta) > 0 ? fmt(gd.tramo_hasta) : 'en adelante';
                html += filaDetalle('Tramo', fmt(gd.tramo_desde) + ' a ' + hastaTxt);
            }
            html += filaDetalle('Retención del período', fmt(gd.retencion_periodo));
            html += filaDetalle('Ya retenido (previo)', fmt(gd.retenido_previo));
            html += filaDetalle('Mínimo retención', fmt(gd.minimo_retencion));
            if (gd.retencion_calculada != null) {
                html += filaDetalle('Calculada (bajo mínimo)', fmt(gd.retencion_calculada));
            }
            var integrantes = gd.integrantes || [];
            if (integrantes.length) {
                html += '</tbody></table></div>';
                html += '<div class="mt-2 small"><strong>Por integrante</strong></div>';
                html += '<div class="table-responsive mt-1"><table class="table table-sm table-bordered mb-0"><thead><tr>'
                    + '<th>Persona</th><th>CUIT</th><th class="text-right">%</th>'
                    + '<th class="text-right">Parte del neto</th><th class="text-right">Sujeto</th><th class="text-right">Retención</th>'
                    + '</tr></thead><tbody>';
                integrantes.forEach(function (p) {
                    html += '<tr><td>' + $('<div>').text(p.integrante_nombre || '').html()
                        + '</td><td>' + $('<div>').text(p.integrante_cuit || '').html()
                        + '</td><td class="text-right">' + fmt(p.integrante_porcentaje)
                        + '</td><td class="text-right">' + fmt(p.neto_pago)
                        + '</td><td class="text-right">' + fmt(p.base_retenible)
                        + '</td><td class="text-right">' + fmt(p.importe) + '</td></tr>';
                });
                html += '</tbody></table></div>';
            } else {
                html += '</tbody></table></div>';
            }
            if (acum) {
                html += '<div class="mt-3 small"><strong>Acumulado '
                    + (acum.desde || '') + ' → ' + (acum.hasta || '')
                    + ': neto ' + fmt(acum.neto) + ' / retenido ' + fmt(acum.retenido)
                    + ' (' + (acum.pagos || 0) + ' OP'
                    + ((acum.pagos_anita > 0) ? ', ' + acum.pagos_anita + ' desde Anita' : '')
                    + ')</strong></div>';
                var lista = acum.detalle_pagos || [];
                if (lista.length) {
                    html += '<div class="table-responsive mt-2"><table class="table table-sm table-bordered mb-0"><thead><tr>'
                        + '<th>Fecha</th><th>OP</th><th class="text-right">Neto</th><th class="text-right">Retenido</th>'
                        + '</tr></thead><tbody>';
                    lista.forEach(function (p) {
                        var etiquetaOp = p.nro || ('#' + p.pagoproveedor_id);
                        if (p.origen === 'anita') {
                            etiquetaOp += ' (Anita)';
                        }
                        html += '<tr><td>' + (p.fecha || '—') + '</td><td>'
                            + $('<div>').text(etiquetaOp).html()
                            + '</td><td class="text-right">' + fmt(p.neto)
                            + '</td><td class="text-right">' + fmt(p.retenido) + '</td></tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<div class="text-muted small mt-1">Sin OPs con Ganancias en el período.</div>';
                }
            } else {
                html += '<div class="text-muted small mt-2">El régimen no acumula período (o no hay fecha/régimen).</div>';
            }
            return html;
        }
        if (tipo === 'iibb') {
            var idet = r.detalle || {};
            var jur = r.provincia_nombre || idet.provincia_nombre || idet.jurisdiccion || '—';
            html += filaDetalle('Estado', etiquetaMotivo(r.motivo));
            html += filaDetalle('Importe a retener', '<strong>' + fmt(r.importe) + '</strong>');
            html += filasExclusion(idet);
            html += filaDetalle('Jurisdicción', $('<div>').text(jur).html()
                + (idet.jurisdiccion ? ' <span class="text-muted">(cod. ' + idet.jurisdiccion + ')</span>' : ''));
            html += filaDetalle('Origen de tasa', origenTasaLabel(idet.origen_tasa));
            html += filaDetalle('Base (neto)', fmt(r.base != null ? r.base : idet.neto));
            html += filaDetalle('Alícuota %', fmt(r.alicuota));
            html += filaDetalle('Mínimo imponible', fmt(idet.minimo_imponible));
            html += filaDetalle('Mínimo retención', fmt(idet.minimo_retencion));
            if (idet.retencion_calculada != null) {
                html += filaDetalle('Calculada (bajo mínimo)', fmt(idet.retencion_calculada));
            }
            html += '</tbody></table></div>';
            return html;
        }
        // IVA / SUSS
        html += filaDetalle('Estado', etiquetaMotivo(r.motivo));
        html += filaDetalle('Importe a retener', '<strong>' + fmt(r.importe) + '</strong>');
        html += filasExclusion(r.detalle || {});
        html += filaDetalle('Alícuota %', fmt(r.alicuota));
        if (tipo === 'iva') {
            html += filaDetalle('Base neto', fmt(r.base_neto));
            html += filaDetalle('Base IVA', fmt(r.base_iva));
        } else {
            html += filaDetalle('Base', fmt(r.base));
        }
        html += '</tbody></table></div>';
        return html;
    }

    function abrirModalCalculoRetencion(tipo) {
        var res = window.ppUltimoCalculoRetenciones;
        if (!res) {
            return;
        }
        var meta = RET_META[tipo] || { label: String(tipo || '').toUpperCase() };
        $('#pp-modal-retencion-titulo').text('Cálculo — ' + meta.label);
        $('#pp-modal-retencion-body').html(htmlDetalleTipo(tipo, res));
        $('#pp-modal-calculo-retencion').modal('show');
    }

    function pintarResumenRetenciones(res) {
        window.ppUltimoCalculoRetenciones = res;
        var sinRet = res.sin_retenciones || null;
        var $tb = $('#pp-retenciones-grilla tbody').empty();
        ['ganancias', 'iva', 'suss', 'iibb'].forEach(function (k) {
            var r = res[k] || {};
            var meta = RET_META[k];
            var importe = Number(r.importe) || 0;
            var aplica = !!r.aplica && importe > 0;
            var $tr = $('<tr/>').toggleClass('table-success', aplica).toggleClass('table-warning', !!sinRet);
            $tr.append($('<td/>').text(meta.label));
            $tr.append($('<td/>').text(sinRet
                ? 'No retiene: pago con cuenta ' + $.trim((sinRet.codigo || '') + ' ' + (sinRet.nombre || ''))
                : etiquetaMotivo(r.motivo)));
            $tr.append($('<td class="text-right text-nowrap"/>').text(baseTxtRetencion(k, r)));
            $tr.append($('<td class="text-right text-nowrap"/>').text(fmt(r.alicuota) + '%'));
            $tr.append($('<td class="text-right text-nowrap font-weight-bold"/>').text(fmt(importe)));
            var $btn = $('<button type="button" class="btn btn-sm btn-outline-secondary pp-btn-ver-calculo-ret"/>')
                .attr('data-tipo', k)
                .attr('title', 'Ver cálculo de ' + meta.label)
                .html('<i class="fa fa-calculator"></i> Ver cálculo');
            $tr.append($('<td class="text-nowrap text-center"/>').append($btn));
            $tb.append($tr);
        });
        $('#pp-retenciones-total').text(fmt(res.total));
        var pie = '';
        if (res.bases && res.bases.origen) {
            pie = 'Bases: ' + res.bases.origen;
        if (res.acumulado_ganancias && res.acumulado_ganancias.neto > 0) {
                pie += ' · Acum. Gan. mes neto ' + fmt(res.acumulado_ganancias.neto)
                    + ' / ret. ' + fmt(res.acumulado_ganancias.retenido);
                if (res.acumulado_ganancias.pagos_anita > 0) {
                    pie += ' (incl. Anita)';
                }
            }
        }
        $('#pp-retenciones-pie').text(pie || '');
        var $resumen = $('#pp-retenciones-resumen').removeClass('text-muted alert alert-warning py-2');
        if (sinRet) {
            $resumen.addClass('alert alert-warning py-2').html(
                '<i class="fa fa-exclamation-triangle"></i> <strong>Sin retenciones.</strong> '
                + $('<div>').text(sinRet.mensaje || '').html()
                + ' Total retenciones: <strong>' + fmt(res.total) + '</strong>'
            );
        } else {
            $resumen.html('Total retenciones: <strong>' + fmt(res.total) + '</strong>');
        }
        $('#pp-retenciones-json').val(JSON.stringify(res));
        window.ppTotalRetenciones = Number(res.total) || 0;
        if (typeof flModificaAsiento !== 'undefined') {
            flModificaAsiento = true;
        }
        if (typeof window.pintarResumenDesembolso === 'function') {
            window.pintarResumenDesembolso();
        }
    }

    function calcularRetencionesPagoproveedor() {
        var proveedorId = parseInt($('#proveedor_id').val() || '0', 10);
        if (!proveedorId) {
            return $.Deferred().resolve().promise();
        }
        sincronizarCamposAplicacion();
        return $.ajax({
            url: urlRet,
            type: 'POST',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val() },
            data: {
                proveedor_id: proveedorId,
                empresa_id: $('#empresa_id').val(),
                fecha: $('#fecha').val(),
                moneda_id: $('#moneda_id').val(),
                cotizacion: $('#cotizacion').val(),
                // Excluir esta OP del acumulado Ganancias (RG 830). Sin esto, al reeditar
                // se cuenta el propio certificado y la retención “vuelve a calcular” de más.
                pagoproveedor_id: $('#pagoproveedor_id').val() || $('input[name="pagoproveedor_id"]').val() || '',
                importe_neto: $('#importe_neto_retencion').val(),
                importe_iva: $('#importe_iva_retencion').val(),
                // OPA sin facturas: base informada (neto o tasa) sobre el total de la OPA.
                retencion_activa: opaRetencionActiva() ? 1 : 0,
                retencion_modo: $('input[name="retencion_modo"]:checked').val() || 'monto',
                retencion_neto_gravado: $('#pp-ret-opa-neto').val() || '',
                retencion_tasa_iva: $('#pp-ret-opa-tasa').val() || '',
                monto: totalOpaRetencion(),
                idcuentacorrientes: $form.find('input[name="idcuentacorrientes[]"]').map(function () { return $(this).val(); }).get(),
                montoaplicadocomprobantes: $form.find('input[name="montoaplicadocomprobantes[]"]').map(function () { return $(this).val(); }).get(),
                cotizacion_aplicada_dia: $form.find('input[name="cotizacion_aplicada_dia[]"]').map(function () { return $(this).val(); }).get(),
                cotizacioncomprobantes: $form.find('input[name="cotizacioncomprobantes[]"]').map(function () { return $(this).val(); }).get(),
                monedacomprobante_ids: $form.find('input[name="monedacomprobante_ids[]"]').map(function () { return $(this).val(); }).get(),
                // Una cuenta de caja "sin retenciones" apaga las cuatro retenciones.
                cuentacaja_ids: $('#tbody-cuenta-table .cuentacaja_id').map(function () { return $(this).val(); }).get(),
                cuentacaja_emitido_ids: $('#tbody-cheque-emitido-table .cuentacaja_emitido_id').map(function () { return $(this).val(); }).get()
            }
        }).done(function (res) {
            pintarResumenRetenciones(res);
            if (res && res.bases) {
                if (res.bases.neto_ganancias != null) {
                    $('#importe_neto_retencion').val(Number(res.bases.neto_documental || res.bases.neto_ganancias).toFixed(2));
                }
                if (res.bases.importe_iva != null) {
                    $('#importe_iva_retencion').val(Number(res.bases.importe_iva).toFixed(2));
                }
            }
        }).fail(function (xhr) {
            $('#pp-retenciones-resumen').removeClass('alert alert-warning py-2').addClass('text-muted').text(
                (xhr.responseJSON && xhr.responseJSON.error) || 'No se pudieron calcular retenciones'
            );
            $('#pp-retenciones-grilla tbody').html(
                '<tr><td colspan="6" class="text-muted text-center">Sin cálculo</td></tr>'
            );
            $('#pp-retenciones-total').text('0,00');
            $('#pp-retenciones-pie').text('');
            window.ppUltimoCalculoRetenciones = null;
        });
    }

    window.calcularRetencionesPagoproveedor = calcularRetencionesPagoproveedor;

    var timerRetenciones = null;
    function programarCalculoRetenciones() {
        if (timerRetenciones) {
            clearTimeout(timerRetenciones);
        }
        timerRetenciones = setTimeout(function () {
            timerRetenciones = null;
            calcularRetencionesPagoproveedor();
        }, 350);
    }

    $('#btn-calcular-retenciones').on('click', function () {
        calcularRetencionesPagoproveedor().fail(function (xhr) {
            if (xhr && xhr.responseJSON) {
                alert(xhr.responseJSON.error || 'No se pudo calcular retenciones');
            }
        });
    });

    $(document).on('click', '.pp-btn-ver-calculo-ret', function () {
        abrirModalCalculoRetencion($(this).data('tipo'));
    });

    $(document).on('change.ppRetenciones input.ppRetenciones', '.pp-monto-aplicar, .pp-sel-deuda', programarCalculoRetenciones);

    $form.on('submit', function () {
        sincronizarCamposAplicacion();
    });

    $('#pp-ret-opa-activa, #pp-ret-opa-total, #pp-ret-opa-neto, #pp-ret-opa-tasa, input[name="retencion_modo"]')
        .on('change input', function () {
            sincronizarCamposAplicacion();
            programarCalculoRetenciones();
        });

    actualizarBloqueOpaRetencion();
    actualizarCheckTodas();
    if ($('#proveedor_id').val()) {
        cargarDeuda();
    }
}(jQuery));
