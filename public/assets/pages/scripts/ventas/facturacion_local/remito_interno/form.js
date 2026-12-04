/**
 * Remito interno FL: líneas + precios REX + medios de pago.
 */
(function () {
    'use strict';

    var CFG = window.RI_CFG || {};
    var buscaTimers = new WeakMap();

    function get(url) {
        return fetch(url, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': CFG.csrf || ''
            }
        }).then(function (r) {
            return r.json().then(function (j) {
                return { status: r.status, body: j };
            });
        });
    }

    function esRex() {
        var sel = document.getElementById('tipo');
        return sel && String(sel.value || '').toUpperCase() === 'REX';
    }

    function fmtNum(n) {
        var v = Number(n) || 0;
        return v.toFixed(2).replace('.', ',');
    }

    function reindexLineas() {
        var rows = document.querySelectorAll('#ri-lineas-tbody .ri-linea-row');
        rows.forEach(function (row, idx) {
            row.querySelectorAll('[name^="lineas["]').forEach(function (el) {
                el.name = el.name.replace(/lineas\[\d+|__IDX__]/, 'lineas[' + idx);
            });
        });
    }

    function reindexMedios() {
        var rows = document.querySelectorAll('#ri-medios-tbody .ri-medio-row');
        rows.forEach(function (row, idx) {
            row.querySelectorAll('[name^="medios["]').forEach(function (el) {
                el.name = el.name.replace(/medios\[\d+|__IDX__]/, 'medios[' + idx);
            });
        });
    }

    function recalcularFila(row) {
        var cantEl = row.querySelector('.ri-cantidad');
        var precEl = row.querySelector('.ri-precio');
        var impEl = row.querySelector('.ri-importe');
        if (!cantEl || !precEl || !impEl) return;
        var cant = parseFloat(cantEl.value) || 0;
        var prec = parseFloat(precEl.value) || 0;
        impEl.value = (cant * prec).toFixed(2);
        recalcularTotal();
    }

    function recalcularTotal() {
        var total = 0;
        document.querySelectorAll('#ri-lineas-tbody .ri-linea-row').forEach(function (row) {
            var imp = row.querySelector('.ri-importe');
            total += parseFloat(imp && imp.value ? imp.value : 0) || 0;
        });
        var t = total.toFixed(2);
        var elTotal = document.getElementById('ri-total');
        var elLineas = document.getElementById('ri-total-lineas');
        var elCobro = document.getElementById('ri-total-cobro');
        if (elTotal) elTotal.value = t;
        if (elLineas) elLineas.textContent = fmtNum(total);
        if (elCobro) elCobro.textContent = fmtNum(total);
        recalcularSumaMedios();
    }

    function recalcularSumaMedios() {
        var suma = 0;
        document.querySelectorAll('#ri-medios-tbody .ri-medio-monto').forEach(function (inp) {
            suma += parseFloat(inp.value) || 0;
        });
        var el = document.getElementById('ri-suma-medios');
        if (el) el.textContent = fmtNum(suma);
    }

    function toggleRexUi() {
        var rex = esRex();
        document.querySelectorAll('.ri-tab-cobro, .ri-tab-cobro-pane, .ri-bloque-total').forEach(function (el) {
            el.classList.toggle('d-none', !rex);
        });
        document.querySelectorAll('.ri-col-precio, .ri-col-importe').forEach(function (el) {
            el.style.display = rex ? '' : 'none';
        });
        if (!rex) {
            document.querySelectorAll('#ri-lineas-tbody .ri-precio').forEach(function (inp) {
                inp.value = '';
            });
            document.querySelectorAll('#ri-lineas-tbody .ri-importe').forEach(function (inp) {
                inp.value = '';
            });
            recalcularTotal();
        }
    }

    function limpiarVariantes(row) {
        var comb = row.querySelector('.ri-combinacion-id');
        var color = row.querySelector('.ri-color-id');
        var talle = row.querySelector('.ri-talle-id');
        var selV = row.querySelector('.ri-variante-select');
        var selT = row.querySelector('.ri-talle-select');
        if (comb) comb.value = '';
        if (color) color.value = '';
        if (talle) talle.value = '';
        if (selV) selV.innerHTML = '<option value="">—</option>';
        if (selT) selT.innerHTML = '<option value="">—</option>';
    }

    function cargarPrecio(row) {
        if (!esRex() || !CFG.urls || !CFG.urls.precio) return;
        var artId = row.querySelector('.ri-articulo-id');
        var comb = row.querySelector('.ri-combinacion-id');
        var talle = row.querySelector('.ri-talle-id');
        var local = document.getElementById('local_venta_id');
        var fecha = document.getElementById('fecha');
        if (!artId || !artId.value || !local || !local.value) return;
        var qs = 'local_venta_id=' + encodeURIComponent(local.value)
            + '&articulo_id=' + encodeURIComponent(artId.value)
            + '&combinacion_id=' + encodeURIComponent((comb && comb.value) || '0')
            + '&talle_id=' + encodeURIComponent((talle && talle.value) || '0');
        if (fecha && fecha.value) qs += '&fecha=' + encodeURIComponent(fecha.value);
        get(CFG.urls.precio + '?' + qs).then(function (res) {
            if (res.status !== 200 || !res.body) return;
            var precEl = row.querySelector('.ri-precio');
            if (precEl) {
                precEl.value = Number(res.body.precio || 0).toFixed(2);
            }
            recalcularFila(row);
        }).catch(function () { /* silencioso */ });
    }

    function aplicarArticulo(row, articulo) {
        var idEl = row.querySelector('.ri-articulo-id');
        var codEl = row.querySelector('.ri-articulo-codigo');
        var descEl = row.querySelector('.ri-descripcion');
        if (idEl) idEl.value = articulo.id;
        if (codEl) codEl.value = articulo.sku || '';
        if (descEl) descEl.value = articulo.descripcion || '';
        limpiarVariantes(row);
        cargarVariantes(row, articulo.id);
    }

    function cargarVariantes(row, articuloId) {
        if (!articuloId || !CFG.urls || !CFG.urls.variantes) return;
        get(CFG.urls.variantes + '/' + articuloId).then(function (res) {
            if (res.status !== 200 || !res.body) return;
            var modo = res.body.modo || 'combinacion';
            var selV = row.querySelector('.ri-variante-select');
            var selT = row.querySelector('.ri-talle-select');
            if (!selV || !selT) return;
            row.dataset.modoVariante = modo;

            if (modo === 'sin_variante') {
                selV.innerHTML = '<option value="">No aplica</option>';
                selT.innerHTML = '<option value="">No aplica</option>';
                selV.disabled = true;
                selT.disabled = true;
                var comb0 = row.querySelector('.ri-combinacion-id');
                var color0 = row.querySelector('.ri-color-id');
                var talle0 = row.querySelector('.ri-talle-id');
                if (comb0) comb0.value = '';
                if (color0) color0.value = '';
                if (talle0) talle0.value = '';
                cargarPrecio(row);
                return;
            }
            selV.disabled = false;
            selT.disabled = false;

            selV.innerHTML = '<option value="">Seleccione…</option>';
            if (modo === 'color_talle') {
                (res.body.colores || []).forEach(function (c) {
                    var opt = document.createElement('option');
                    opt.value = 'col:' + c.id;
                    opt.textContent = (c.codigo ? c.codigo + ' — ' : '') + (c.nombre || '');
                    selV.appendChild(opt);
                });
            } else {
                (res.body.combinaciones || []).forEach(function (c) {
                    var opt = document.createElement('option');
                    opt.value = 'c:' + c.id;
                    opt.textContent = (c.codigo ? c.codigo + ' — ' : '') + (c.nombre || '');
                    selV.appendChild(opt);
                });
            }

            selT.innerHTML = '<option value="">Seleccione…</option>';
            (res.body.talles || []).forEach(function (t) {
                var opt = document.createElement('option');
                opt.value = String(t.id);
                opt.textContent = t.nombre || t.codigo || t.id;
                selT.appendChild(opt);
            });

            var combId = row.querySelector('.ri-combinacion-id');
            var colorId = row.querySelector('.ri-color-id');
            var talleId = row.querySelector('.ri-talle-id');
            if (combId && combId.value) {
                selV.value = 'c:' + combId.value;
            } else if (colorId && colorId.value) {
                selV.value = 'col:' + colorId.value;
            }
            if (talleId && talleId.value) {
                selT.value = String(talleId.value);
            }
        }).catch(function () { /* silencioso */ });
    }

    function sincronizarVarianteHidden(row) {
        var selV = row.querySelector('.ri-variante-select');
        var selT = row.querySelector('.ri-talle-select');
        var comb = row.querySelector('.ri-combinacion-id');
        var color = row.querySelector('.ri-color-id');
        var talle = row.querySelector('.ri-talle-id');
        if (!selV || !comb || !color) return;
        var v = selV.value || '';
        comb.value = '';
        color.value = '';
        if (v.indexOf('c:') === 0) {
            comb.value = v.slice(2);
        } else if (v.indexOf('col:') === 0) {
            color.value = v.slice(4);
        }
        if (talle && selT) {
            talle.value = selT.value || '';
        }
    }

    function ocultarSugerencias(row) {
        var box = row.querySelector('.ri-sugerencias');
        if (box) {
            box.classList.add('d-none');
            box.innerHTML = '';
        }
    }

    function mostrarSugerencias(row, items) {
        var box = row.querySelector('.ri-sugerencias');
        if (!box) return;
        if (!items || !items.length) {
            ocultarSugerencias(row);
            return;
        }
        box.innerHTML = '';
        items.forEach(function (a) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action py-1 px-2';
            btn.textContent = (a.sku || '') + ' — ' + (a.descripcion || '');
            btn.addEventListener('click', function () {
                aplicarArticulo(row, a);
                ocultarSugerencias(row);
                var cant = row.querySelector('.ri-cantidad');
                if (cant) cant.focus();
            });
            box.appendChild(btn);
        });
        box.classList.remove('d-none');
    }

    function buscarArticulo(row, q, autoElegir) {
        if (!CFG.urls || !CFG.urls.buscar || q.length < 2) {
            ocultarSugerencias(row);
            return;
        }
        get(CFG.urls.buscar + '?q=' + encodeURIComponent(q)).then(function (res) {
            var data = (res.body && res.body.data) || [];
            if (autoElegir && data.length === 1) {
                aplicarArticulo(row, data[0]);
                ocultarSugerencias(row);
                return;
            }
            mostrarSugerencias(row, data);
        }).catch(function () {
            ocultarSugerencias(row);
        });
    }

    function bindRow(row) {
        if (!CFG.editable) return;
        var codigo = row.querySelector('.ri-articulo-codigo');
        var selV = row.querySelector('.ri-variante-select');
        var selT = row.querySelector('.ri-talle-select');
        var cant = row.querySelector('.ri-cantidad');
        var prec = row.querySelector('.ri-precio');

        if (codigo) {
            codigo.addEventListener('input', function () {
                var idEl = row.querySelector('.ri-articulo-id');
                if (idEl) idEl.value = '';
                limpiarVariantes(row);
                var q = codigo.value.trim();
                clearTimeout(buscaTimers.get(row));
                var t = setTimeout(function () {
                    buscarArticulo(row, q, false);
                }, 280);
                buscaTimers.set(row, t);
            });
            codigo.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    buscarArticulo(row, codigo.value.trim(), true);
                }
            });
            codigo.addEventListener('blur', function () {
                setTimeout(function () { ocultarSugerencias(row); }, 200);
            });
        }
        if (selV) {
            selV.addEventListener('change', function () {
                sincronizarVarianteHidden(row);
                cargarPrecio(row);
            });
        }
        if (selT) {
            selT.addEventListener('change', function () {
                sincronizarVarianteHidden(row);
                cargarPrecio(row);
            });
        }
        if (cant) {
            cant.addEventListener('input', function () { recalcularFila(row); });
        }
        if (prec) {
            prec.addEventListener('input', function () { recalcularFila(row); });
        }

        var artId = row.querySelector('.ri-articulo-id');
        if (artId && artId.value) {
            cargarVariantes(row, artId.value);
        }
        recalcularFila(row);
    }

    function bindMedio(row) {
        if (!CFG.editable) return;
        var monto = row.querySelector('.ri-medio-monto');
        if (monto) {
            monto.addEventListener('input', recalcularSumaMedios);
        }
        if (typeof window.activa_eventos_consultacuentacaja === 'function') {
            window.activa_eventos_consultacuentacaja();
        }
    }

    function refrescarDeposito() {
        var sel = document.getElementById('local_venta_id');
        var out = document.getElementById('ri-deposito');
        if (!sel || !out || sel.disabled) {
            return;
        }
        var opt = sel.options[sel.selectedIndex];
        out.value = opt ? (opt.getAttribute('data-deposito-label') || '') : '';
        syncEmpresaHidden();
    }

    function syncEmpresaHidden() {
        var sel = document.getElementById('local_venta_id');
        var hid = document.getElementById('empresa_id');
        if (!sel || !hid) return;
        var opt = sel.options[sel.selectedIndex];
        hid.value = opt ? (opt.getAttribute('data-empresa') || '') : '';
    }

    function validarMediosAlConfirmar(form) {
        if (!esRex()) return true;
        recalcularTotal();
        var total = parseFloat((document.getElementById('ri-total') || {}).value || 0) || 0;
        if (total <= 0) {
            alert('El REX debe tener total > 0. Cargue precios en las líneas.');
            return false;
        }
        var suma = 0;
        var tiene = false;
        document.querySelectorAll('#ri-medios-tbody .ri-medio-row').forEach(function (row) {
            var id = row.querySelector('.ri-medio-cuentacaja-id');
            var monto = row.querySelector('.ri-medio-monto');
            var cid = id ? parseInt(id.value, 10) || 0 : 0;
            var m = monto ? parseFloat(monto.value) || 0 : 0;
            if (cid > 0 && m > 0) {
                tiene = true;
                suma += m;
            }
        });
        if (!tiene) {
            alert('Indique al menos un medio de pago en la solapa Cobro.');
            return false;
        }
        if (Math.abs(suma - total) > 0.05) {
            alert('La suma de medios ($' + fmtNum(suma) + ') no coincide con el total ($' + fmtNum(total) + ').');
            return false;
        }
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        window.FACTURACION_LOCAL = window.FACTURACION_LOCAL || {};
        if (CFG.usocuentacajaLocalId) {
            window.FACTURACION_LOCAL.usocuentacajaLocalId = CFG.usocuentacajaLocalId;
        }

        if (!document.getElementById('empresa_id')) {
            var hid = document.createElement('input');
            hid.type = 'hidden';
            hid.id = 'empresa_id';
            hid.name = 'empresa_id_ui';
            var form = document.getElementById('form-remito-interno');
            if (form) form.appendChild(hid);
        }
        syncEmpresaHidden();

        var selTipo = document.getElementById('tipo');
        if (selTipo) {
            selTipo.addEventListener('change', toggleRexUi);
        }
        toggleRexUi();

        var selLocal = document.getElementById('local_venta_id');
        if (selLocal && !selLocal.disabled) {
            selLocal.addEventListener('change', function () {
                refrescarDeposito();
                if (esRex()) {
                    document.querySelectorAll('#ri-lineas-tbody .ri-linea-row').forEach(cargarPrecio);
                }
            });
            if (!document.getElementById('ri-deposito').value) {
                refrescarDeposito();
            }
        }

        var tbody = document.getElementById('ri-lineas-tbody');
        var btnAdd = document.getElementById('ri-agregar-linea');
        var tpl = document.getElementById('ri-template-linea');

        if (tbody) {
            tbody.querySelectorAll('.ri-linea-row').forEach(bindRow);
            tbody.addEventListener('click', function (ev) {
                var btn = ev.target.closest('.ri-quitar-linea');
                if (!btn) return;
                var row = btn.closest('tr');
                if (!row) return;
                row.remove();
                reindexLineas();
                recalcularTotal();
            });
        }

        if (btnAdd && tbody && tpl) {
            btnAdd.addEventListener('click', function () {
                var idx = tbody.querySelectorAll('.ri-linea-row').length;
                var html = tpl.innerHTML.replace(/__IDX__/g, String(idx));
                tbody.insertAdjacentHTML('beforeend', html);
                var rows = tbody.querySelectorAll('.ri-linea-row');
                bindRow(rows[rows.length - 1]);
                toggleRexUi();
            });
        }

        var tbodyMedios = document.getElementById('ri-medios-tbody');
        var btnAddMedio = document.getElementById('ri-agregar-medio');
        var tplMedio = document.getElementById('ri-template-medio');
        if (tbodyMedios) {
            tbodyMedios.querySelectorAll('.ri-medio-row').forEach(bindMedio);
            tbodyMedios.addEventListener('click', function (ev) {
                var btn = ev.target.closest('.ri-quitar-medio');
                if (!btn) return;
                var row = btn.closest('tr');
                if (!row) return;
                row.remove();
                reindexMedios();
                recalcularSumaMedios();
            });
        }
        if (btnAddMedio && tbodyMedios && tplMedio) {
            btnAddMedio.addEventListener('click', function () {
                var idx = tbodyMedios.querySelectorAll('.ri-medio-row').length;
                var html = tplMedio.innerHTML.replace(/__IDX__/g, String(idx));
                tbodyMedios.insertAdjacentHTML('beforeend', html);
                var rows = tbodyMedios.querySelectorAll('.ri-medio-row');
                bindMedio(rows[rows.length - 1]);
            });
        }

        var formMain = document.getElementById('form-remito-interno');
        if (formMain) {
            formMain.addEventListener('submit', function (ev) {
                if (tbody) {
                    tbody.querySelectorAll('.ri-linea-row').forEach(sincronizarVarianteHidden);
                }
                // Filas de cobro vacías no deben llevar 0 (min=0.01 bloquearía el submit en solapa oculta).
                document.querySelectorAll('#ri-medios-tbody .ri-medio-row').forEach(function (row) {
                    var cid = row.querySelector('.ri-medio-cuentacaja-id');
                    var monto = row.querySelector('.ri-medio-monto');
                    if (!monto) return;
                    var tieneCuenta = cid && parseInt(cid.value, 10) > 0;
                    var m = parseFloat(monto.value);
                    if (!tieneCuenta || !isFinite(m) || m <= 0) {
                        monto.value = '';
                    }
                });
                reindexLineas();
                reindexMedios();
                if (typeof formMain.checkValidity === 'function' && !formMain.checkValidity()) {
                    ev.preventDefault();
                    var invalido = formMain.querySelector(':invalid');
                    if (invalido) {
                        var pane = invalido.closest('.tab-pane');
                        if (pane && pane.id) {
                            var tab = document.querySelector('#tabs-ri a[href="#' + pane.id + '"]');
                            if (tab && typeof window.jQuery !== 'undefined') {
                                window.jQuery(tab).tab('show');
                            }
                        }
                        if (typeof invalido.reportValidity === 'function') {
                            window.setTimeout(function () { invalido.reportValidity(); }, 50);
                        }
                    }
                }
            });
        }

        var btnConfirmar = document.getElementById('ri-btn-confirmar');
        if (btnConfirmar && formMain && CFG.urls && CFG.urls.actualizar && CFG.urls.confirmar) {
            btnConfirmar.addEventListener('click', function () {
                if (tbody) {
                    tbody.querySelectorAll('.ri-linea-row').forEach(sincronizarVarianteHidden);
                }
                reindexLineas();
                reindexMedios();
                if (!validarMediosAlConfirmar(formMain)) {
                    return;
                }
                var msg = btnConfirmar.getAttribute('data-confirm') || '¿Confirmar remito?';
                if (!window.confirm(msg)) {
                    return;
                }
                btnConfirmar.disabled = true;
                var fd = new FormData(formMain);
                fetch(CFG.urls.actualizar, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                        'X-CSRF-TOKEN': CFG.csrf || ''
                    },
                    body: fd,
                    redirect: 'follow'
                }).then(function () {
                    var f = document.createElement('form');
                    f.method = 'POST';
                    f.action = CFG.urls.confirmar;
                    var tok = document.createElement('input');
                    tok.type = 'hidden';
                    tok.name = '_token';
                    tok.value = CFG.csrf || '';
                    f.appendChild(tok);
                    document.body.appendChild(f);
                    f.submit();
                }).catch(function () {
                    btnConfirmar.disabled = false;
                    alert('No se pudo guardar el borrador antes de confirmar. Intente Actualizar y luego Confirmar.');
                });
            });
        }

        if (typeof window.activa_eventos_consultacuentacaja === 'function') {
            window.activa_eventos_consultacuentacaja();
        }

        recalcularTotal();
    });
})();
