(function () {
    'use strict';

    var CFG = window.RI_POS || {};
    var cart = [];
    var pendingArticulo = null;
    var pendingVariantes = null;
    var cuentacajaxcodigo = null;
    var netoActual = 0;

    function $(id) { return document.getElementById(id); }

    function money(n) {
        return '$ ' + (Number(n) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function esTeclaF1(e) {
        return e.key === 'F1' || e.code === 'F1' || e.keyCode === 112;
    }

    function esRex() {
        return String(CFG.tipo || 'RIN').toUpperCase() === 'REX';
    }

    function overlay(show, txt) {
        var el = $('fl-overlay');
        if (!el) return;
        if (txt) {
            var t = $('fl-overlay-txt');
            if (t) t.textContent = txt;
        }
        el.classList.toggle('show', !!show);
    }

    function msg(text, ok) {
        var el = $('ri-msg');
        if (!el) return;
        el.className = 'fl-msg mt-2 ' + (ok ? 'ok' : 'err');
        el.textContent = text || '';
    }

    var MSG_SESION = 'Sesión vencida. Iniciá sesión en otra pestaña y volvé a intentar acá: lo cargado no se pierde.';
    var csrfRefreshPromise = null;

    function esTokenVencido(status) {
        return status === 419 || status === 401;
    }

    function csrfRefreshUrl() {
        if (CFG.urls && CFG.urls.csrf) {
            return CFG.urls.csrf;
        }
        var base = (typeof carpetaBase !== 'undefined' && carpetaBase) ? String(carpetaBase).replace(/\/$/, '') : '';
        return base + '/csrf-token';
    }

    function aplicarCsrf(token) {
        if (!token) {
            return;
        }
        CFG.csrf = token;
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }
    }

    function refrescarCsrf() {
        if (csrfRefreshPromise) {
            return csrfRefreshPromise;
        }
        csrfRefreshPromise = fetch(csrfRefreshUrl(), {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (r) {
            var ct = (r.headers.get('content-type') || '').toLowerCase();
            if (!r.ok || ct.indexOf('json') === -1) {
                return false;
            }
            return r.json().then(function (j) {
                var token = j && j.token ? String(j.token) : '';
                if (!token) {
                    return false;
                }
                aplicarCsrf(token);
                return true;
            });
        }).catch(function () {
            return false;
        }).then(function (ok) {
            csrfRefreshPromise = null;
            return ok;
        });
        return csrfRefreshPromise;
    }

    function respuestaSesion(status) {
        return { status: status || 419, body: { error: MSG_SESION } };
    }

    function conReintentoCsrf(ejecutar) {
        return ejecutar().then(function (res) {
            if (!esTokenVencido(res.status)) {
                return res;
            }
            return refrescarCsrf().then(function (ok) {
                if (!ok) {
                    return respuestaSesion(res.status);
                }
                return ejecutar().then(function (res2) {
                    if (esTokenVencido(res2.status)) {
                        return respuestaSesion(res2.status);
                    }
                    return res2;
                });
            });
        });
    }

    function parseJsonResponse(r) {
        var ct = (r.headers.get('content-type') || '').toLowerCase();
        if (ct.indexOf('json') === -1) {
            return r.text().then(function () {
                // Solo rechazos previos a ejecutar la acción: reintentar no puede duplicar una emisión.
                if (esTokenVencido(r.status)) {
                    return respuestaSesion(r.status);
                }
                if (r.redirected && /\/seguridad\/login/.test(r.url || '')) {
                    return respuestaSesion(419);
                }
                throw new Error(r.status === 403
                    ? 'Sin permiso'
                    : 'Respuesta inválida del servidor (' + r.status + ')');
            });
        }
        return r.json().then(function (j) {
            j = j || {};
            if (esTokenVencido(r.status) && !j.error) {
                j.error = MSG_SESION;
            }
            return { status: r.status, body: j };
        }).catch(function () {
            if (esTokenVencido(r.status)) {
                return respuestaSesion(r.status);
            }
            throw new Error('Respuesta inválida del servidor (' + r.status + ')');
        });
    }

    function post(url, body) {
        return conReintentoCsrf(function () {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CFG.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(Object.assign({ _token: CFG.csrf }, body || {}))
            }).then(parseJsonResponse);
        });
    }

    function get(url) {
        return conReintentoCsrf(function () {
            return fetch(url, {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': CFG.csrf
                }
            }).then(parseJsonResponse);
        });
    }

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function htmlIconoMedio(cuenta) {
        var icono = (cuenta && cuenta.icono) || 'fa fa-wallet';
        if (icono === 'fl-icon-mercadopago' || icono === 'gastro-icon-mercadopago') {
            return '<span class="fl-medio-icon fl-icon-mercadopago" aria-hidden="true"></span>';
        }
        return '<span class="fl-medio-icon" aria-hidden="true"><i class="' + escapeHtml(icono) + '"></i></span>';
    }

    function etiquetaMedio(cuenta) {
        if (cuenta && cuenta.etiqueta_boton) return cuenta.etiqueta_boton;
        var nombre = String((cuenta && cuenta.nombre) || '').trim();
        if (nombre) return nombre;
        return String((cuenta && cuenta.codigo) || 'Medio');
    }

    function temaMedio(cuenta) {
        var tema = String((cuenta && cuenta.tema) || '').trim();
        return tema !== '' ? tema : 'default';
    }

    function importeLinea(line) {
        var cant = Number(line.cantidad) || 0;
        var precio = Number(line.precio) || 0;
        var dto = Number(line.descuento) || 0;
        var dtoImp = Math.abs(Number(line.descuento_importe) || 0);
        var bruto = Math.round(Math.abs(cant) * precio * (1 - dto / 100) * 100) / 100;
        var neto = dtoImp > 0.00001 ? Math.max(0, Math.round((bruto - dtoImp) * 100) / 100) : bruto;
        return cant < 0 ? -neto : neto;
    }

    function recalcularTotal() {
        var total = 0;
        cart.forEach(function (line) {
            total += importeLinea(line);
        });
        netoActual = Math.round(total * 100) / 100;
        var el = $('ri-totales');
        if (el) {
            el.childNodes[0].textContent = money(netoActual);
            var det = $('ri-totales-detalle');
            if (det) {
                det.textContent = cart.length
                    ? (cart.length + ' línea' + (cart.length === 1 ? '' : 's'))
                    : 'Sin líneas';
            }
        }
        sincronizarMontosAutomaticos();
        return netoActual;
    }

    function aCobrarActual() {
        return esRex() ? Math.max(0, netoActual) : 0;
    }

    /* ——— Carrito ——— */
    function renderCart() {
        var tb = $('ri-cart-body');
        if (!tb) return;
        tb.innerHTML = '';
        var showPrecio = esRex();
        document.querySelectorAll('.ri-col-precio, .ri-col-importe, .ri-col-dto, .ri-bloque-total').forEach(function (el) {
            el.style.display = showPrecio ? '' : 'none';
        });
        var ayuda = $('ri-ayuda-rex');
        if (ayuda) ayuda.style.display = showPrecio ? '' : 'none';
        cart.forEach(function (line, idx) {
            var tr = document.createElement('tr');
            var varLabel = line.modo === 'sin_variante'
                ? '—'
                : (line.modo === 'color_talle'
                    ? ((line.color_nombre || ('C' + (line.color_id || ''))) + ' / ' + (line.talle_nombre || line.talle_id))
                    : ((line.combinacion_nombre || ('Comb ' + line.combinacion_id)) + ' / ' + (line.talle_nombre || line.talle_id)));
            var importe = importeLinea(line);
            var cantAttrs = showPrecio
                ? 'step="1" data-i="' + idx + '" class="ri-cant" value="' + line.cantidad + '" title="Negativo = cambio/devolución"'
                : 'step="1" min="1" data-i="' + idx + '" class="ri-cant" value="' + line.cantidad + '"';
            tr.innerHTML =
                '<td><strong>' + escapeHtml(line.sku) + '</strong><br><span style="color:#5d6d7e;font-size:12px;">' + escapeHtml(line.descripcion) + '</span></td>' +
                '<td style="font-size:12px;">' + escapeHtml(varLabel) + '</td>' +
                '<td><input type="number" ' + cantAttrs + '></td>' +
                '<td class="ri-col-precio"' + (showPrecio ? '' : ' style="display:none"') + '>' +
                '<input type="number" step="0.01" min="0" data-i="' + idx + '" class="ri-precio" value="' + (line.precio || 0) + '"></td>' +
                '<td class="ri-col-dto"' + (showPrecio ? '' : ' style="display:none"') + '>' +
                '<input type="number" step="0.01" min="0" data-i="' + idx + '" class="ri-dto" value="' + (line.descuento || 0) + '" title="Porcentaje"></td>' +
                '<td class="ri-col-dto"' + (showPrecio ? '' : ' style="display:none"') + '>' +
                '<input type="number" step="0.01" min="0" data-i="' + idx + '" class="ri-dto-imp" value="' + (line.descuento_importe || 0) + '" title="Importe en pesos (redondeo)"></td>' +
                '<td class="ri-col-importe"' + (showPrecio ? '' : ' style="display:none"') + '>' + money(importe) + '</td>' +
                '<td><button type="button" class="fl-btn fl-btn-ghost ri-del" data-i="' + idx + '">×</button></td>';
            tb.appendChild(tr);
        });
        function aplicarCantidadDesdeInput(inp) {
            var i = +inp.dataset.i;
            if (!cart[i]) return;
            var raw = parseFloat(inp.value);
            if (!isFinite(raw) || raw === 0) {
                cart[i].cantidad = esRex() ? 0 : 1;
            } else if (esRex()) {
                cart[i].cantidad = raw;
            } else {
                cart[i].cantidad = Math.max(0.0001, raw);
            }
            renderCart();
        }

        function aplicarPrecioDesdeInput(inp) {
            var i = +inp.dataset.i;
            if (!cart[i]) return;
            cart[i].precio = Math.max(0, parseFloat(inp.value) || 0);
            renderCart();
        }

        function enterEnCeldaCarrito(e, aplicar) {
            if (e.key !== 'Enter' && e.keyCode !== 13) return;
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();
            aplicar(e.target);
            var q = $('ri-q');
            if (q) q.focus();
        }

        tb.querySelectorAll('.ri-cant').forEach(function (inp) {
            inp.addEventListener('change', function () { aplicarCantidadDesdeInput(inp); });
            inp.addEventListener('keydown', function (e) { enterEnCeldaCarrito(e, aplicarCantidadDesdeInput); });
        });
        tb.querySelectorAll('.ri-precio').forEach(function (inp) {
            inp.addEventListener('change', function () { aplicarPrecioDesdeInput(inp); });
            inp.addEventListener('keydown', function (e) { enterEnCeldaCarrito(e, aplicarPrecioDesdeInput); });
        });
        tb.querySelectorAll('.ri-dto').forEach(function (inp) {
            inp.addEventListener('change', function () {
                cart[+inp.dataset.i].descuento = Math.max(0, parseFloat(inp.value) || 0);
                renderCart();
            });
            inp.addEventListener('keydown', function (e) {
                enterEnCeldaCarrito(e, function (el) {
                    cart[+el.dataset.i].descuento = Math.max(0, parseFloat(el.value) || 0);
                    renderCart();
                });
            });
        });
        tb.querySelectorAll('.ri-dto-imp').forEach(function (inp) {
            inp.addEventListener('change', function () {
                cart[+inp.dataset.i].descuento_importe = Math.abs(parseFloat(inp.value) || 0);
                renderCart();
            });
            inp.addEventListener('keydown', function (e) {
                enterEnCeldaCarrito(e, function (el) {
                    cart[+el.dataset.i].descuento_importe = Math.abs(parseFloat(el.value) || 0);
                    renderCart();
                });
            });
        });
        tb.querySelectorAll('.ri-del').forEach(function (btn) {
            btn.addEventListener('click', function () {
                cart.splice(+btn.dataset.i, 1);
                renderCart();
            });
        });
        recalcularTotal();
    }

    function sincronizarMontosAutomaticos() {
        if (!esRex()) return;
        var filas = document.querySelectorAll('#tbody-ri-cuenta-table tr');
        var autos = [];
        var otros = 0;
        filas.forEach(function (row) {
            var monto = row.querySelector('.monto');
            var id = +((row.querySelector('.cuentacaja_id') || {}).value || 0);
            if (!monto) return;
            if (monto.dataset.auto === '1' && id > 0) {
                autos.push(monto);
                return;
            }
            otros += parseFloat(monto.value) || 0;
        });
        if (autos.length !== 1) return;
        var resto = Math.max(0, aCobrarActual() - otros);
        autos[0].value = resto.toFixed(2);
    }

    /* ——— Cobranza ——— */
    function filaCobranzaDesdeTemplate() {
        var tpl = $('ri-template-renglon-cuenta');
        if (!tpl || !tpl.content) return null;
        return tpl.content.firstElementChild.cloneNode(true);
    }

    function agregarRenglonCobranza(monto, enfocar) {
        var tbody = $('tbody-ri-cuenta-table');
        if (!tbody) return null;
        var tr = filaCobranzaDesdeTemplate();
        if (!tr) return null;
        tbody.appendChild(tr);
        if (monto != null && monto !== '') {
            var m = tr.querySelector('.monto');
            if (m) m.value = Number(monto).toFixed(2);
        }
        if (enfocar) {
            var cod = tr.querySelector('.codigocuentacaja');
            if (cod) cod.focus();
        }
        return tr;
    }

    function asignarCuentaEnFila(tr, cuenta) {
        if (!tr || !cuenta) return;
        var idInp = tr.querySelector('.cuentacaja_id');
        var cod = tr.querySelector('.codigocuentacaja');
        var nom = tr.querySelector('.nombre');
        if (idInp) idInp.value = cuenta.id || '';
        if (cod) cod.value = cuenta.codigo || '';
        if (nom) nom.value = cuenta.nombre || '';
        var monto = tr.querySelector('.monto');
        if (monto && (!monto.value || Number(monto.value) === 0)) {
            var aCobrar = aCobrarActual();
            if (aCobrar > 0) {
                var ya = totalCobrado();
                var resto = Math.max(0, aCobrar - (ya - (parseFloat(monto.value) || 0)));
                monto.value = resto.toFixed(2);
                monto.dataset.auto = '1';
            }
        }
        actualizarCampoCupon(tr, cuenta);
    }

    function cuentaPideCupon(cuenta) {
        if (!cuenta) return false;
        if (typeof cuenta.pide_cupon === 'boolean') return cuenta.pide_cupon;
        if (typeof cuenta.es_tarjeta === 'boolean') return cuenta.es_tarjeta;
        var conocida = (CFG.cuentas || []).find(function (c) {
            return String(c.id) === String(cuenta.id);
        });
        if (conocida && typeof conocida.pide_cupon === 'boolean') return conocida.pide_cupon;
        if (conocida && typeof conocida.es_tarjeta === 'boolean') return conocida.es_tarjeta;
        return false;
    }

    function actualizarCampoCupon(tr, cuenta) {
        if (!tr) return;
        var cupon = tr.querySelector('.numerocupon');
        if (!cupon) return;
        if (cuentaPideCupon(cuenta)) {
            cupon.classList.remove('d-none');
            cupon.required = true;
        } else {
            cupon.classList.add('d-none');
            cupon.required = false;
            cupon.value = '';
        }
    }

    function filaCuponPendiente() {
        var filas = document.querySelectorAll('#tbody-ri-cuenta-table tr');
        for (var i = 0; i < filas.length; i++) {
            var cupon = filas[i].querySelector('.numerocupon');
            var id = +(filas[i].querySelector('.cuentacaja_id').value || 0);
            var monto = parseFloat(filas[i].querySelector('.monto').value) || 0;
            if (!cupon || cupon.classList.contains('d-none') || id <= 0 || monto === 0) continue;
            if (!String(cupon.value || '').trim()) return cupon;
        }
        return null;
    }

    function totalCobrado() {
        var t = 0;
        document.querySelectorAll('#tbody-ri-cuenta-table .monto').forEach(function (inp) {
            t += parseFloat(inp.value) || 0;
        });
        return t;
    }

    function renderMediosRapidos() {
        var wrap = $('ri-medios-rapidos');
        if (!wrap) return;
        wrap.innerHTML = '';
        var lista = CFG.cuentas || [];
        if (!lista.length || !esRex()) {
            wrap.classList.add('d-none');
            return;
        }
        wrap.classList.remove('d-none');
        lista.forEach(function (cuenta) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'fl-medio-rapido fl-medio-tema-' + temaMedio(cuenta);
            btn.title = (cuenta.codigo ? cuenta.codigo + ' — ' : '') + (cuenta.nombre || etiquetaMedio(cuenta));
            btn.dataset.cuentacajaId = String(cuenta.id);
            btn.innerHTML = htmlIconoMedio(cuenta)
                + '<span class="fl-medio-nombre">' + escapeHtml(etiquetaMedio(cuenta)) + '</span>';
            btn.addEventListener('click', function () {
                seleccionarMedioRapido(cuenta);
            });
            wrap.appendChild(btn);
        });
    }

    function enfocarFilaCobranza(tr) {
        if (!tr) return;
        var cupon = tr.querySelector('.numerocupon');
        if (cupon && !cupon.classList.contains('d-none')) {
            cupon.focus();
            return;
        }
        var monto = tr.querySelector('.monto');
        if (monto) monto.focus();
    }

    /**
     * Medio rápido:
     * - Si ya está esa cuenta → solo enfoca (no duplica).
     * - Fila vacía → la usa.
     * - Una sola fila automática (efectivo default sin editar) → la reemplaza (cambio de medio).
     * - Si ya hay monto manual o más de un renglón → agrega otro con el resto (mitad y mitad).
     */
    function seleccionarMedioRapido(cuenta) {
        if (!esRex() || !cuenta) return;
        var tbody = $('tbody-ri-cuenta-table');
        if (!tbody) return;

        var filas = tbody.querySelectorAll('tr');
        var misma = Array.prototype.find.call(filas, function (row) {
            return String((row.querySelector('.cuentacaja_id') || {}).value || '') === String(cuenta.id);
        });
        if (misma) {
            enfocarFilaCobranza(misma);
            return;
        }

        var tr = Array.prototype.find.call(filas, function (row) {
            return !(row.querySelector('.cuentacaja_id').value || '').trim();
        });

        if (!tr && filas.length === 1) {
            var unica = filas[0];
            var montoUnica = unica.querySelector('.monto');
            if (montoUnica && montoUnica.dataset.auto === '1') {
                tr = unica;
                montoUnica.value = '';
                delete montoUnica.dataset.auto;
                var cuponUnica = unica.querySelector('.numerocupon');
                if (cuponUnica) {
                    cuponUnica.value = '';
                    cuponUnica.classList.add('d-none');
                    cuponUnica.required = false;
                }
            }
        }

        if (!tr) {
            tr = agregarRenglonCobranza(0, false);
        }
        if (!tr) return;
        asignarCuentaEnFila(tr, cuenta);
        enfocarFilaCobranza(tr);
    }

    function mediosPago() {
        var out = [];
        document.querySelectorAll('#tbody-ri-cuenta-table tr').forEach(function (row) {
            var id = +(row.querySelector('.cuentacaja_id').value || 0);
            var monto = parseFloat(row.querySelector('.monto').value) || 0;
            if (id > 0 && monto !== 0) {
                var cuponInp = row.querySelector('.numerocupon');
                var cupon = cuponInp && !cuponInp.classList.contains('d-none')
                    ? String(cuponInp.value || '').trim()
                    : '';
                out.push({ cuentacaja_id: id, moneda_id: 1, monto: monto, numerocupon: cupon });
            }
        });
        return out;
    }

    function limpiarCobranza() {
        var tbody = $('tbody-ri-cuenta-table');
        if (tbody) tbody.innerHTML = '';
    }

    function toggleCobroUi() {
        renderCart();
        var status = $('ri-tipo-status');
        if (status) {
            status.textContent = esRex() ? 'REX — Remito externo' : 'RIN — Remito interno';
            status.className = 'fl-status ' + (esRex() ? 'ok' : 'off');
        }
        var bloque = $('ri-bloque-cobro');
        if (bloque) bloque.style.display = esRex() ? '' : 'none';
        var btnEmitir = $('ri-emitir');
        if (btnEmitir) {
            btnEmitir.textContent = 'Emitir (F2)';
        }
        renderMediosRapidos();
        if (esRex()) {
            asegurarMedioEfectivoDefault();
        } else {
            limpiarCobranza();
        }
    }

    function cuentaEfectivoDefault() {
        var id = +((CFG.efectivoRex && CFG.efectivoRex.id) || CFG.efectivoId || 0);
        var lista = CFG.cuentas || [];
        if (id > 0) {
            var encontrada = lista.find(function (c) { return +c.id === id; });
            if (encontrada) return encontrada;
            if (CFG.efectivoRex && CFG.efectivoRex.id) return CFG.efectivoRex;
        }
        return lista.find(function (c) { return (c.tema || '') === 'efectivo'; }) || lista[0] || null;
    }

    function asegurarMedioEfectivoDefault() {
        if (!esRex()) return;
        var tbody = $('tbody-ri-cuenta-table');
        if (!tbody) return;
        if (tbody.querySelectorAll('tr').length > 0) {
            sincronizarMontosAutomaticos();
            return;
        }
        var cuenta = cuentaEfectivoDefault();
        if (!cuenta) return;
        var tr = agregarRenglonCobranza(aCobrarActual(), false);
        if (!tr) return;
        asignarCuentaEnFila(tr, cuenta);
        var monto = tr.querySelector('.monto');
        if (monto) monto.dataset.auto = '1';
        sincronizarMontosAutomaticos();
    }

    function mediosEfectivoAutomaticos() {
        var cuenta = cuentaEfectivoDefault();
        var monto = aCobrarActual();
        if (!cuenta || !cuenta.id || monto <= 0) return [];
        return [{ cuentacaja_id: +cuenta.id, moneda_id: 1, monto: monto, numerocupon: '' }];
    }

    function initCobranza() {
        renderMediosRapidos();

        var addBtn = $('ri-add-medio');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                if (!esRex()) return;
                agregarRenglonCobranza(0, true);
            });
        }

        document.addEventListener('input', function (e) {
            var t = e.target;
            if (!t || !t.classList || !t.classList.contains('monto')) return;
            if (!t.closest('#tbody-ri-cuenta-table')) return;
            delete t.dataset.auto;
        });

        document.addEventListener('click', function (e) {
            var rm = e.target.closest('#tbody-ri-cuenta-table .fl-eliminar-cuenta');
            if (rm) {
                var tr = rm.closest('tr');
                if (tr) tr.remove();
                sincronizarMontosAutomaticos();
                return;
            }
            var lupa = e.target.closest('#tbody-ri-cuenta-table .consultacuentacaja');
            if (lupa) {
                e.preventDefault();
                cuentacajaxcodigo = lupa.closest('tr').querySelector('.cuentacaja_id');
                if (window.jQuery) {
                    window.jQuery('#consultacuentacaja').val('');
                    window.jQuery('#consultacuentacajaModal').modal('show');
                }
            }
        });

        document.addEventListener('keydown', function (e) {
            var t = e.target;
            if (!t || !t.classList.contains('codigocuentacaja')) return;
            if (!t.closest('#tbody-ri-cuenta-table')) return;
            if (esTeclaF1(e)) {
                e.preventDefault();
                e.stopPropagation();
                var btn = t.closest('tr').querySelector('.consultacuentacaja');
                if (btn) btn.click();
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                resolverCodigoCuenta(t.closest('tr'), true);
            }
        }, true);

        document.addEventListener('blur', function (e) {
            var t = e.target;
            if (!t || !t.classList.contains('codigocuentacaja')) return;
            if (!t.closest('#tbody-ri-cuenta-table')) return;
            if (window.jQuery && window.jQuery('#consultacuentacajaModal').hasClass('show')) return;
            resolverCodigoCuenta(t.closest('tr'), false);
        }, true);

        if (window.jQuery) {
            window.jQuery(document)
                .off('click.riCuentaElige', '.eligeconsultacuentacaja')
                .on('click.riCuentaElige', '.eligeconsultacuentacaja', function () {
                    if (!cuentacajaxcodigo) return;
                    var trModal = window.jQuery(this).parents('tr');
                    var cuenta = {
                        id: parseInt(trModal.find('.cuentacaja_id').html(), 10),
                        nombre: trModal.find('.nombre').html(),
                        codigo: trModal.find('.codigo').html()
                    };
                    var tr = cuentacajaxcodigo.closest('tr');
                    asignarCuentaEnFila(tr, cuenta);
                    window.jQuery('#consultacuentacajaModal').modal('hide');
                    cuentacajaxcodigo = null;
                });
        }

        if (typeof window.activa_eventos_consultacuentacaja === 'function') {
            window.activa_eventos_consultacuentacaja();
        }

        if (esRex()) {
            asegurarMedioEfectivoDefault();
        }
    }

    function resolverCodigoCuenta(tr, avisar) {
        if (!tr) return;
        var codInp = tr.querySelector('.codigocuentacaja');
        var codigo = String((codInp && codInp.value) || '').trim();
        if (!codigo) {
            tr.querySelector('.cuentacaja_id').value = '';
            tr.querySelector('.nombre').value = '';
            actualizarCampoCupon(tr, null);
            return;
        }
        var cuenta = (CFG.cuentas || []).find(function (c) {
            return String(c.codigo).toLowerCase() === codigo.toLowerCase()
                || String(c.id) === codigo;
        });
        if (cuenta) {
            asignarCuentaEnFila(tr, cuenta);
            return;
        }
        tr.querySelector('.cuentacaja_id').value = '';
        tr.querySelector('.nombre').value = '';
        actualizarCampoCupon(tr, null);
        if (avisar) {
            setTimeout(function () {
                alert('Cuenta no habilitada en este local: ' + codigo);
                if (codInp) codInp.focus();
            }, 0);
        }
    }

    /* ——— Artículos ——— */
    function modalArticuloAbierto() {
        var m = $('consultaarticuloModal');
        return !!(m && m.classList.contains('show'));
    }

    function abrirModalArticulo() {
        if (modalArticuloAbierto()) return;
        var lupa = $('ri-q-lupa-modal');
        if (lupa) {
            lupa.click();
            return;
        }
        buscar();
    }

    function forzarCanalLocalArticulo() {
        if (!window.jQuery) return;
        var $modal = window.jQuery('#consultaarticuloModal');
        $modal.data('articuloCanal', 'LOCAL');
        $modal.data('articuloOcultarPrecio', true);
        $modal.removeData('articuloDepositoId');
    }

    function initConsultaArticuloModal() {
        if (!window.jQuery) return;
        forzarCanalLocalArticulo();
        window.jQuery('#consultaarticuloModal')
            .off('show.bs.modal.riArtCanal')
            .on('show.bs.modal.riArtCanal', forzarCanalLocalArticulo);
        if (typeof window.activa_eventos_consultaarticulo === 'function') {
            window.activa_eventos_consultaarticulo();
        }
        window.onArticuloSeleccionado = function (data) {
            if (!data || !data.id) return;
            elegirArticulo({
                id: +data.id,
                sku: data.sku || data.codigo || '',
                descripcion: data.descripcion || data.nombre || '',
                modo_variante: data.modo_variante || null
            });
        };
    }

    function buscar() {
        var q = ($('ri-q') && $('ri-q').value || '').trim();
        var box = $('ri-results');
        if (!box) return;
        if (q.length < 2) {
            box.innerHTML = '<div class="fl-empty">Escribí al menos 2 caracteres · F1 abre la consulta</div>';
            return;
        }
        box.innerHTML = '<div class="fl-empty">Buscando…</div>';
        get(CFG.urls.buscar + '?q=' + encodeURIComponent(q) + '&local_id=' + (CFG.localId || ''))
            .then(function (res) {
                var j = res.body || {};
                box.innerHTML = '';
                if (res.status >= 400) {
                    box.innerHTML = '<div class="fl-err">' + escapeHtml(j.error || 'No se pudo buscar') + '</div>';
                    return;
                }
                (j.data || []).forEach(function (a) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.textContent = a.sku + ' — ' + a.descripcion;
                    btn.addEventListener('click', function () { elegirArticulo(a); });
                    box.appendChild(btn);
                });
                if (!(j.data || []).length) {
                    box.innerHTML = '<div class="fl-empty">Sin resultados en canal Local</div>';
                }
            })
            .catch(function (e) {
                box.innerHTML = '<div class="fl-err">' + escapeHtml(e.message || 'Error de red') + '</div>';
            });
    }

    function limpiarCampoVariante(prefix) {
        var id = $('ri-var-' + prefix + '-id');
        var cod = $('ri-var-' + prefix + '-codigo');
        var nom = $('ri-var-' + prefix + '-nombre');
        if (id) id.value = '';
        if (cod) cod.value = '';
        if (nom) nom.value = '';
    }

    function stockDeCombinacion(c) {
        if (!c) return { total: 0, talles: {} };
        if (c.stock_talles || typeof c.stock_total === 'number') {
            return { total: +c.stock_total || 0, talles: c.stock_talles || {} };
        }
        var mapa = (pendingVariantes && pendingVariantes.stock && pendingVariantes.stock.por_combinacion) || {};
        return mapa[String(c.id)] || { total: 0, talles: {} };
    }

    function stockDeTalle(talle, tallesMapa) {
        var mapa = tallesMapa || ((pendingVariantes && pendingVariantes.stock && pendingVariantes.stock.por_talle) || {});
        if (mapa[String(talle.id)] != null) return +mapa[String(talle.id)] || 0;
        var claves = [
            String(talle.codigo || '').trim(),
            String(talle.nombre || '').trim(),
            String(talle.codigo || '').replace(/^0+/, ''),
            String(talle.nombre || '').replace(/^0+/, '')
        ];
        for (var i = 0; i < claves.length; i++) {
            if (claves[i] !== '' && mapa[claves[i]] != null) return +mapa[claves[i]] || 0;
        }
        return 0;
    }

    function actualizarLblStockDeposito() {
        var lbl = $('ri-stock-deposito-lbl');
        if (!lbl) return;
        var st = pendingVariantes && pendingVariantes.stock;
        if (!st || !st.ok) {
            lbl.textContent = 'Stock no disponible para el depósito del local';
            return;
        }
        var dep = st.deposito || {};
        var cod = dep.codigo || '';
        var nom = dep.nombre || '';
        var txt = 'Depósito';
        if (cod || nom) txt += ' ' + [cod, nom].filter(Boolean).join(' — ');
        txt += ' · saldo art. ' + formatNum(st.saldo_total || 0, 0);
        lbl.textContent = txt;
    }

    function formatNum(n, dec) {
        var x = Number(n);
        if (!isFinite(x)) return '0';
        if (dec === 0) return String(Math.round(x));
        return x.toFixed(dec == null ? 2 : dec);
    }

    function soloConStockActivo() {
        return !!($('ri-comb-solo-stock') && $('ri-comb-solo-stock').checked);
    }

    function renderCombinacionGrilla() {
        var wrap = $('ri-comb-grilla');
        if (!wrap) return;
        wrap.innerHTML = '';
        actualizarLblStockDeposito();
        var lista = ((pendingVariantes && pendingVariantes.combinaciones) || []).slice();
        lista.sort(function (a, b) {
            var sa = stockDeCombinacion(a).total;
            var sb = stockDeCombinacion(b).total;
            if (sb !== sa) return sb - sa;
            return String(a.codigo || '').localeCompare(String(b.codigo || ''));
        });
        var soloStock = soloConStockActivo();
        if (soloStock) {
            lista = lista.filter(function (c) { return stockDeCombinacion(c).total > 0; });
        }
        if (!lista.length) {
            wrap.innerHTML = '<div class="text-muted small">'
                + (soloStock ? 'Ninguna combinación con stock en el depósito. Desmarcá “Solo con stock”.' : 'Sin combinaciones activas')
                + '</div>';
            renderTalleChips();
            return;
        }
        var selId = String(($('ri-var-comb-id') && $('ri-var-comb-id').value) || '');
        lista.forEach(function (c, idx) {
            var stock = stockDeCombinacion(c);
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ri-comb-tarjeta'
                + (String(c.id) === selId ? ' seleccionada' : '')
                + (stock.total <= 0 ? ' sin-stock' : '');
            btn.dataset.id = String(c.id);
            btn.dataset.codigo = c.codigo || '';
            btn.dataset.nombre = c.nombre || '';
            var fotoHtml = c.foto_url
                ? '<img class="ri-comb-foto" src="' + escapeHtml(c.foto_url) + '" alt="' + escapeHtml(c.nombre || c.codigo || '') + '" loading="lazy">'
                : '<span class="ri-comb-sinfoto" aria-hidden="true"><i class="fa fa-shoe-prints"></i></span>';
            var badge = '<span class="ri-comb-stock' + (stock.total <= 0 ? ' sin-stock' : '') + '">'
                + formatNum(stock.total, 0) + '</span>';
            btn.innerHTML = fotoHtml + badge
                + '<span class="ri-comb-codigo">' + escapeHtml(c.codigo || ('#' + (idx + 1))) + '</span>'
                + '<span class="ri-comb-nombre">' + escapeHtml(c.nombre || '') + '</span>';
            btn.addEventListener('click', function () {
                aplicarCombLocal(c);
                wrap.querySelectorAll('.ri-comb-tarjeta').forEach(function (el) {
                    el.classList.toggle('seleccionada', el.dataset.id === String(c.id));
                });
                renderTalleChips();
                var chipFoco = document.querySelector('#ri-talle-chips .ri-talle-chip:not(.sin-stock)')
                    || document.querySelector('#ri-talle-chips .ri-talle-chip');
                if (chipFoco) chipFoco.focus();
                else focoCantidadVariante();
            });
            wrap.appendChild(btn);
        });
        renderTalleChips();
    }

    function renderTalleChips() {
        var wrap = $('ri-talle-chips');
        var titulo = $('ri-curva-titulo');
        if (!wrap) return;
        wrap.innerHTML = '';
        var lista = (pendingVariantes && pendingVariantes.talles) || [];
        var selId = String(($('ri-var-talle-id') && $('ri-var-talle-id').value) || '');
        var modoComb = pendingArticulo && pendingArticulo.modo !== 'color_talle' && pendingArticulo.modo !== 'sin_variante';
        var combId = String(($('ri-var-comb-id') && $('ri-var-comb-id').value) || '');
        var tallesMapa = null;
        var soloStock = soloConStockActivo();

        if (modoComb) {
            if (!combId) {
                if (titulo) {
                    titulo.textContent = 'Elegí una combinación para ver la curva de talles';
                    titulo.classList.remove('d-none');
                }
                wrap.innerHTML = '<div class="text-muted small">La curva aparece al elegir la foto.</div>';
                return;
            }
            var comb = ((pendingVariantes && pendingVariantes.combinaciones) || []).find(function (c) {
                return String(c.id) === combId;
            });
            var stockComb = stockDeCombinacion(comb);
            tallesMapa = stockComb.talles || {};
            if (titulo) {
                var num = (pendingVariantes && pendingVariantes.numeracion) || null;
                var rangoTxt = num ? (' · núm. ' + (num.desde || '') + '–' + (num.hasta || '')) : '';
                titulo.textContent = 'Curva · ' + (comb ? ((comb.codigo || '') + (comb.nombre ? ' — ' + comb.nombre : '')) : '')
                    + rangoTxt + ' · stock ' + formatNum(stockComb.total, 0);
                titulo.classList.remove('d-none');
            }
        } else {
            tallesMapa = (pendingVariantes && pendingVariantes.stock && pendingVariantes.stock.por_talle) || {};
            if (titulo) {
                titulo.textContent = 'Curva de talles (stock del depósito)';
                titulo.classList.remove('d-none');
            }
        }

        var ordenados = lista.slice().map(function (t) {
            return { t: t, stock: stockDeTalle(t, tallesMapa) };
        });
        ordenados.sort(function (a, b) {
            var na = parseFloat(String(a.t.nombre || a.t.codigo || '')) || 0;
            var nb = parseFloat(String(b.t.nombre || b.t.codigo || '')) || 0;
            if (na && nb && na !== nb) return na - nb;
            return String(a.t.nombre || '').localeCompare(String(b.t.nombre || ''));
        });

        if (soloStock) {
            ordenados = ordenados.filter(function (row) { return row.stock > 0; });
        }

        if (selId) {
            var selSigueVisible = ordenados.some(function (row) {
                return String(row.t.id) === selId;
            });
            if (!selSigueVisible) {
                limpiarCampoVariante('talle');
                selId = '';
            }
        }

        if (!ordenados.length) {
            wrap.innerHTML = '<div class="text-muted small">'
                + (soloStock
                    ? 'Ningún talle con stock. Desmarcá “Solo con stock” para facturar sin saldo.'
                    : 'Sin talles en la curva')
                + '</div>';
            return;
        }

        ordenados.forEach(function (row) {
            var t = row.t;
            var stock = row.stock;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ri-talle-chip'
                + (String(t.id) === selId ? ' seleccionada' : '')
                + (stock <= 0 ? ' sin-stock' : '');
            btn.title = stock <= 0
                ? 'Sin stock en depósito — se puede agregar igual'
                : ('Stock: ' + formatNum(stock, 0));
            btn.innerHTML = '<span>' + escapeHtml(t.nombre || t.codigo || String(t.id)) + '</span>'
                + '<span class="ri-talle-stock">' + formatNum(stock, 0) + '</span>';
            btn.addEventListener('click', function () {
                aplicarTalleLocal(t);
                wrap.querySelectorAll('.ri-talle-chip').forEach(function (el) {
                    el.classList.toggle('seleccionada', el === btn);
                });
                focoCantidadVariante();
            });
            wrap.appendChild(btn);
        });
    }

    function elegirArticulo(a) {
        pendingArticulo = a;
        var url = CFG.urls.variantes + '/' + a.id + '?local_id=' + encodeURIComponent(CFG.localId || '');
        get(url).then(function (res) {
            var v = res.body || {};
            if (res.status >= 400) {
                msg(v.error || 'No se pudieron cargar variantes', false);
                return;
            }
            pendingVariantes = v;
            $('ri-modal-var-title').textContent = a.sku + ' — ' + a.descripcion;
            limpiarCampoVariante('talle');
            limpiarCampoVariante('color');
            limpiarCampoVariante('comb');
            pendingArticulo.modo = v.modo;
            var aviso = $('ri-var-aviso');
            if (aviso) {
                aviso.classList.add('d-none');
                aviso.textContent = '';
            }
            var ayuda = $('ri-var-ayuda');
            if (v.modo === 'sin_variante') {
                $('ri-var-talle-wrap').style.display = 'none';
                $('ri-var-color-wrap').style.display = 'none';
                $('ri-var-comb-wrap').style.display = 'none';
                if (ayuda) ayuda.textContent = 'Enter en cantidad agrega al carrito';
            } else if (v.modo === 'color_talle') {
                $('ri-var-talle-wrap').style.display = '';
                $('ri-var-color-wrap').style.display = '';
                $('ri-var-comb-wrap').style.display = 'none';
                if (ayuda) ayuda.innerHTML = 'Elegí talle (con stock) · color (F1) · cantidad';
                renderTalleChips();
            } else {
                $('ri-var-talle-wrap').style.display = '';
                $('ri-var-color-wrap').style.display = 'none';
                $('ri-var-comb-wrap').style.display = '';
                if (ayuda) ayuda.innerHTML = 'Elegí combinación (foto + stock) · curva de talles · cantidad';
                var combs = v.combinaciones || [];
                if (!combs.length && aviso) {
                    aviso.textContent = 'El artículo no tiene combinaciones activas.';
                    aviso.classList.remove('d-none');
                }
                renderCombinacionGrilla();
                renderTalleChips();
            }
            $('ri-var-cant').value = '1';
            window.jQuery('#ri-modal-var').modal('show');
        }).catch(function (e) {
            msg(e.message || 'Error al cargar variantes', false);
        });
    }

    function focoTalleVariante() {
        var t = $('ri-var-talle-codigo');
        if (!t) return;
        t.focus();
        if (typeof t.select === 'function') t.select();
    }

    function focoSiguienteTrasTalle() {
        if (!pendingArticulo) return;
        if (pendingArticulo.modo === 'color_talle') {
            var c = $('ri-var-color-codigo');
            if (c) { c.focus(); if (c.select) c.select(); }
            return;
        }
        var comb = $('ri-var-comb-codigo');
        if (comb) { comb.focus(); if (comb.select) comb.select(); }
    }

    function focoCantidadVariante() {
        var cant = $('ri-var-cant');
        if (!cant) return;
        cant.focus();
        if (typeof cant.select === 'function') cant.select();
    }

    function modalVarianteVisible() {
        var m = $('ri-modal-var');
        return !!(m && m.classList.contains('show'));
    }

    function buscarEnLista(lista, codigo) {
        var q = String(codigo || '').trim().toLowerCase();
        if (!q || !Array.isArray(lista)) return null;
        var exacto = lista.find(function (r) {
            return String(r.codigo || '').toLowerCase() === q
                || String(r.nombre || '').toLowerCase() === q
                || String(r.id) === q;
        });
        if (exacto) return exacto;
        var parcial = lista.filter(function (r) {
            return String(r.codigo || '').toLowerCase().indexOf(q) >= 0
                || String(r.nombre || '').toLowerCase().indexOf(q) >= 0;
        });
        return parcial.length === 1 ? parcial[0] : null;
    }

    function aplicarTalleLocal(row) {
        if (!row) return false;
        var codigo = String(row.codigo || '').trim() || String(row.nombre || '');
        if ($('ri-var-talle-id')) $('ri-var-talle-id').value = row.id;
        if ($('ri-var-talle-codigo')) $('ri-var-talle-codigo').value = codigo;
        if ($('ri-var-talle-nombre')) $('ri-var-talle-nombre').value = row.nombre || '';
        return true;
    }

    function aplicarColorLocal(row) {
        if (!row) return false;
        var codigo = String(row.codigo || '').trim() || String(row.nombre || '');
        if ($('ri-var-color-id')) $('ri-var-color-id').value = row.id;
        if ($('ri-var-color-codigo')) $('ri-var-color-codigo').value = codigo;
        if ($('ri-var-color-nombre')) $('ri-var-color-nombre').value = row.nombre || '';
        return true;
    }

    function aplicarCombLocal(row) {
        if (!row) return false;
        if ($('ri-var-comb-id')) $('ri-var-comb-id').value = row.id;
        if ($('ri-var-comb-codigo')) $('ri-var-comb-codigo').value = row.codigo || '';
        if ($('ri-var-comb-nombre')) $('ri-var-comb-nombre').value = row.nombre || '';
        return true;
    }

    function enterEnCampoVariante(e) {
        if (e.key !== 'Enter' && e.keyCode !== 13) return;
        if (!modalVarianteVisible()) return;
        if (document.querySelector('#consultacolorModal.show')) return;
        var t = e.target;
        if (!t || !t.closest || !t.closest('#ri-modal-var')) return;

        e.preventDefault();
        e.stopPropagation();
        if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();

        if (t.id === 'ri-var-color-codigo' || t.classList.contains('codigocolor')) {
            var color = buscarEnLista((pendingVariantes && pendingVariantes.colores) || [], t.value);
            if (!color) {
                if ($('ri-var-color-id')) $('ri-var-color-id').value = '';
                if ($('ri-var-color-nombre')) $('ri-var-color-nombre').value = '';
                msg('Color no encontrado. Usá F1.', false);
                t.focus();
                return;
            }
            aplicarColorLocal(color);
            focoCantidadVariante();
            return;
        }

        if (t.id === 'ri-var-cant' || t.id === 'ri-var-ok') {
            confirmarVariante();
        }
    }

    function initVarianteTeclado() {
        var modal = $('ri-modal-var');
        if (!modal) return;
        modal.removeEventListener('keydown', enterEnCampoVariante, true);
        modal.addEventListener('keydown', enterEnCampoVariante, true);

        if (window.jQuery) {
            var $jq = window.jQuery;
            $jq('#ri-modal-var')
                .off('shown.bs.modal.riVarFoco')
                .on('shown.bs.modal.riVarFoco', function () {
                    setTimeout(function () {
                        if (pendingArticulo && pendingArticulo.modo === 'sin_variante') {
                            focoCantidadVariante();
                            return;
                        }
                        if (pendingArticulo && pendingArticulo.modo === 'color_talle') {
                            var chip = document.querySelector('#ri-talle-chips .ri-talle-chip');
                            if (chip) chip.focus();
                            return;
                        }
                        var tarjeta = document.querySelector('#ri-comb-grilla .ri-comb-tarjeta');
                        if (tarjeta) tarjeta.focus();
                    }, 30);
                });
        }
    }

    window.payloadExtraConsultaTalle = function () {
        if (!pendingVariantes || !Array.isArray(pendingVariantes.talles)) return { ids: [] };
        return { ids: pendingVariantes.talles.map(function (t) { return +t.id; }).filter(Boolean) };
    };
    window.payloadExtraConsultaColor = function () {
        if (!pendingVariantes || !Array.isArray(pendingVariantes.colores)) return { ids: [] };
        return { ids: pendingVariantes.colores.map(function (c) { return +c.id; }).filter(Boolean) };
    };

    function confirmarVariante() {
        if (!pendingArticulo) return;
        var sinVariante = pendingArticulo.modo === 'sin_variante';
        var talleId = sinVariante ? 0 : +(($('ri-var-talle-id') && $('ri-var-talle-id').value) || 0);
        var talleNombre = sinVariante ? '' : (($('ri-var-talle-nombre') && $('ri-var-talle-nombre').value) || '');
        var talleCodigo = sinVariante ? '' : (($('ri-var-talle-codigo') && $('ri-var-talle-codigo').value) || '');
        if (!sinVariante && !talleId) {
            msg('Elegí el talle (F1 / código + Enter)', false);
            if ($('ri-var-talle-codigo')) $('ri-var-talle-codigo').focus();
            return;
        }
        var colorId = null;
        var colorNombre = '';
        var combinacionId = null;
        var combinacionNombre = '';
        if (!sinVariante && pendingArticulo.modo === 'color_talle') {
            colorId = +(($('ri-var-color-id') && $('ri-var-color-id').value) || 0) || null;
            colorNombre = ($('ri-var-color-nombre') && $('ri-var-color-nombre').value) || '';
            if (!colorId) {
                msg('Elegí el color (F1 / código + Enter)', false);
                if ($('ri-var-color-codigo')) $('ri-var-color-codigo').focus();
                return;
            }
        } else if (!sinVariante) {
            combinacionId = +(($('ri-var-comb-id') && $('ri-var-comb-id').value) || 0) || null;
            combinacionNombre = ($('ri-var-comb-nombre') && $('ri-var-comb-nombre').value)
                || (($('ri-var-comb-codigo') && $('ri-var-comb-codigo').value) || '');
            if (!combinacionId) {
                msg('Elegí la combinación (F1 / código + Enter)', false);
                if ($('ri-var-comb-codigo')) $('ri-var-comb-codigo').focus();
                return;
            }
        }
        var cant = parseFloat($('ri-var-cant').value) || 0;
        if (esRex()) {
            if (!isFinite(cant) || cant === 0) {
                msg('Cantidad inválida (usá +N o −N para cambio)', false);
                return;
            }
        } else if (cant <= 0) {
            msg('Cantidad inválida', false);
            return;
        }
        overlay(true, 'Precio…');
        get(CFG.urls.precio + '?articulo_id=' + pendingArticulo.id +
            '&combinacion_id=' + (combinacionId || 0) +
            '&talle_id=' + talleId +
            '&local_id=' + CFG.localId
        ).then(function (res) {
            var p = res.body || {};
            cart.push({
                articulo_id: pendingArticulo.id,
                sku: pendingArticulo.sku,
                descripcion: pendingArticulo.descripcion,
                modo: pendingArticulo.modo,
                talle_id: talleId,
                talle_nombre: talleNombre || talleCodigo,
                color_id: colorId,
                color_nombre: colorNombre,
                combinacion_id: combinacionId,
                combinacion_nombre: combinacionNombre,
                cantidad: cant,
                precio: +(p.precio || 0),
                descuento: 0,
                descuento_importe: 0
            });
            pendingArticulo = null;
            pendingVariantes = null;
            window.jQuery('#ri-modal-var').modal('hide');
            $('ri-results').innerHTML = '';
            $('ri-q').value = '';
            renderCart();
            overlay(false);
            $('ri-q').focus();
        }).catch(function (e) {
            overlay(false);
            msg(e.message || 'No se pudo obtener precio', false);
        });
    }

    function pintarContexto(ctx) {
        if (!ctx) return;
        CFG.contexto = ctx;
        var pv = $('ri-ctx-pv');
        if (pv) {
            pv.textContent = ctx.puntoventa_codigo
                ? (ctx.puntoventa_codigo + ' — ' + (ctx.puntoventa_nombre || ''))
                : '—';
        }
        var dep = $('ri-ctx-dep');
        if (dep) {
            dep.textContent = ctx.deposito_codigo
                ? (ctx.deposito_codigo + ' — ' + (ctx.deposito_nombre || ''))
                : '—';
        }
        var prox = $('ri-ctx-prox-val');
        if (prox) prox.textContent = ctx.proxima_etiqueta || '—';
        var lista = $('ri-ctx-lista');
        if (lista && ctx.listaprecio_codigo) {
            lista.textContent = ctx.listaprecio_codigo + ' — ' + (ctx.listaprecio_nombre || '');
        }
    }

    function refrescarContexto() {
        if (!CFG.urls.contextoPos || !CFG.localId) return;
        get(CFG.urls.contextoPos + '?local_id=' + CFG.localId + '&tipo=' + encodeURIComponent(CFG.tipo || 'RIN'))
            .then(function (res) {
                if (res.status < 400 && res.body && res.body.contexto) {
                    pintarContexto(res.body.contexto);
                }
            })
            .catch(function () {});
    }

    function imprimirPdf(url) {
        if (!url) return;
        var iframe = $('ri-iframe-impresion');
        if (!iframe) {
            window.open(url, '_blank');
            return;
        }
        iframe.src = url;
    }

    function limpiarTodo() {
        cart = [];
        limpiarCobranza();
        renderCart();
        if (esRex()) {
            asegurarMedioEfectivoDefault();
        }
        if ($('ri-destinatario')) $('ri-destinatario').value = '';
        if ($('ri-leyenda')) $('ri-leyenda').value = '';
        if ($('ri-observacion')) $('ri-observacion').value = '';
        if ($('ri-q')) $('ri-q').value = '';
        if ($('ri-results')) $('ri-results').innerHTML = '';
        msg('', true);
    }

    function emitir() {
        if (!CFG.localId) {
            msg('Elegí un local', false);
            return;
        }
        if (!cart.length) {
            msg('Agregá al menos un artículo', false);
            return;
        }
        var lineasValidas = cart.filter(function (l) {
            return Math.abs(Number(l.cantidad) || 0) >= 0.0001;
        });
        if (!lineasValidas.length) {
            msg('Agregá al menos una línea con cantidad distinta de 0', false);
            return;
        }
        var medios = [];
        if (esRex()) {
            if (netoActual < -0.009) {
                msg('El total no puede ser negativo (devoluciones > ventas)', false);
                return;
            }
            medios = mediosPago();
            if (aCobrarActual() > 0.009 && !medios.length) {
                medios = mediosEfectivoAutomaticos();
            }
            if (aCobrarActual() > 0.009 && !medios.length) {
                msg('Indicá al menos un medio de pago (efectivo, transferencia o LISTO)', false);
                return;
            }
            if (aCobrarActual() > 0.009) {
                var cobrado = medios.reduce(function (s, m) { return s + (Number(m.monto) || 0); }, 0);
                if (Math.abs(cobrado - aCobrarActual()) > 0.05) {
                    msg('La suma de medios ($ ' + cobrado.toFixed(2) + ') no coincide con el total ($ ' + aCobrarActual().toFixed(2) + ')', false);
                    return;
                }
            }
            var cuponPend = filaCuponPendiente();
            if (cuponPend) {
                msg('Completá el nº de cupón del medio seleccionado', false);
                cuponPend.focus();
                return;
            }
        }

        overlay(true, 'Emitiendo remito…');
        msg('', true);
        post(CFG.urls.emitir, {
            tipo: CFG.tipo || 'RIN',
            local_id: CFG.localId,
            local_venta_id: CFG.localId,
            fecha: (new Date()).toISOString().slice(0, 10),
            destinatario: ($('ri-destinatario') && $('ri-destinatario').value) || '',
            leyenda: ($('ri-leyenda') && $('ri-leyenda').value) || '',
            observacion: ($('ri-observacion') && $('ri-observacion').value) || '',
            lineas: lineasValidas,
            medios: medios
        }).then(function (res) {
            overlay(false);
            var b = res.body || {};
            if (res.status >= 400 || !b.ok) {
                var err = b.error || (b.errors && Object.values(b.errors).flat().join(' ')) || 'No se pudo emitir';
                msg(err, false);
                return;
            }
            msg(b.mensaje || 'Remito emitido', true);
            if (b.pdf_url) {
                imprimirPdf(b.pdf_url);
            }
            limpiarTodo();
            if (b.contexto) {
                pintarContexto(b.contexto);
            } else {
                refrescarContexto();
            }
            if ($('ri-q')) $('ri-q').focus();
        }).catch(function (e) {
            overlay(false);
            msg(e.message || 'Error de red', false);
        });
    }

    function refrescarPreciosCarrito() {
        if (!esRex() || !cart.length || !CFG.localId) {
            renderCart();
            return;
        }
        overlay(true, 'Actualizando precios…');
        var pendientes = cart.map(function (line, idx) {
            return get(CFG.urls.precio + '?articulo_id=' + line.articulo_id +
                '&combinacion_id=' + (line.combinacion_id || 0) +
                '&talle_id=' + (line.talle_id || 0) +
                '&local_id=' + CFG.localId
            ).then(function (res) {
                var p = (res.body || {});
                if (res.status < 400) {
                    cart[idx].precio = +(p.precio || 0);
                }
            }).catch(function () {});
        });
        Promise.all(pendientes).then(function () {
            overlay(false);
            renderCart();
        });
    }

    function cambiarTipo(tipo) {
        tipo = String(tipo || 'RIN').toUpperCase();
        if (tipo !== 'RIN' && tipo !== 'REX') return;
        if (tipo === CFG.tipo) return;
        CFG.tipo = tipo;
        var hidden = $('ri-tipo-hidden');
        if (hidden) hidden.value = tipo;
        document.querySelectorAll('#ri-form-cabecera [data-tipo]').forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-tipo') === tipo);
        });
        if (!esRex()) {
            cart.forEach(function (line) { line.precio = 0; });
            toggleCobroUi();
        } else {
            toggleCobroUi();
            refrescarPreciosCarrito();
        }
        refrescarContexto();
        if (CFG.urls.pos) {
            var url = CFG.urls.pos + '?tipo=' + encodeURIComponent(tipo) + '&local_id=' + (CFG.localId || '');
            fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }
            }).catch(function () {});
        }
    }

    function bind() {
        if (!CFG.localId) return;

        toggleCobroUi();
        initCobranza();
        initVarianteTeclado();

        initConsultaArticuloModal();

        if ($('ri-buscar')) $('ri-buscar').addEventListener('click', buscar);
        if ($('ri-q-lupa')) $('ri-q-lupa').addEventListener('click', function (e) {
            e.preventDefault();
            abrirModalArticulo();
        });
        if ($('ri-q')) {
            $('ri-q').addEventListener('keydown', function (e) {
                if (esTeclaF1(e)) {
                    e.preventDefault();
                    e.stopPropagation();
                    abrirModalArticulo();
                    return;
                }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    buscar();
                }
            });
        }
        if ($('ri-var-ok')) $('ri-var-ok').addEventListener('click', confirmarVariante);
        if ($('ri-emitir')) $('ri-emitir').addEventListener('click', emitir);
        if ($('ri-comb-solo-stock')) {
            $('ri-comb-solo-stock').addEventListener('change', function () {
                if (pendingVariantes) {
                    renderCombinacionGrilla();
                }
            });
        }

        document.querySelectorAll('#ri-form-cabecera [data-tipo]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                cambiarTipo(btn.getAttribute('data-tipo'));
            });
        });

        document.addEventListener('keydown', function (e) {
            if (modalVarianteVisible() || modalArticuloAbierto()) return;
            if (document.querySelector('.modal.show')) return;
            if (esTeclaF1(e)) {
                var t = e.target;
                if (t && (t.id === 'ri-q' || (t.classList && t.classList.contains('fl-sku-input')))) {
                    e.preventDefault();
                    e.stopPropagation();
                    abrirModalArticulo();
                    return;
                }
            }
            if (e.key === 'F2' || e.keyCode === 113) {
                e.preventDefault();
                emitir();
                return;
            }
            if (e.key === 'Escape') {
                if (cart.length && confirm('¿Limpiar el remito en curso?')) {
                    limpiarTodo();
                }
            }
        }, true);

        refrescarContexto();
        if ($('ri-q')) $('ri-q').focus();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();
