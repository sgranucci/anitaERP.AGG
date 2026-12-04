(function () {
    'use strict';

    var cfg = window.flConsultaCfg || {};
    if (!cfg.formId || !cfg.urlConsulta) {
        return;
    }

    var form = document.getElementById(cfg.formId);
    if (!form) {
        return;
    }

    var selectLocal = document.getElementById(cfg.formId + '-local');
    var inputId = document.getElementById(cfg.formId + '-articulo_id');
    var inputCodigo = document.getElementById(cfg.formId + '-codigo');
    var inputDesc = document.getElementById(cfg.formId + '-descripcion');
    var btn = document.getElementById(cfg.formId + '-btn');
    var lupa = document.getElementById(cfg.formId + '-lupa');
    var listaChip = document.getElementById(cfg.formId + '-lista-chip');
    var resultado = document.getElementById(cfg.resultadoId);
    var vacio = document.getElementById(cfg.vacioId);
    var vacioTxt = document.getElementById(cfg.vacioTxtId);
    var overlay = document.getElementById(cfg.overlayId);
    var consultando = false;
    var ultimaConsultaKey = '';

    function token() {
        var el = document.querySelector('input[name="_token"]');
        return el ? el.value : '';
    }

    function esTeclaF1(e) {
        return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
    }

    function modalAbierto(selector) {
        var m = document.querySelector(selector);
        return !!(m && m.classList.contains('show'));
    }

    function mostrarOverlay(titulo) {
        if (!overlay) {
            return;
        }
        var t = document.getElementById(cfg.overlayId.replace(/-overlay$/, '-overlay-titulo'));
        if (titulo && t) {
            t.textContent = titulo;
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultarOverlay() {
        if (!overlay) {
            return;
        }
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function fmtNum(n, dec) {
        var v = Number(n || 0);
        return v.toLocaleString('es-AR', {
            minimumFractionDigits: dec,
            maximumFractionDigits: dec
        });
    }

    function etiquetaMedida(m) {
        if (String(m) === '48' || Number(m) === 48) {
            return 'UN';
        }
        return String(m);
    }

    function mostrarVacio(mensaje, tipo) {
        if (resultado) {
            resultado.style.display = 'none';
        }
        if (!vacio) {
            return;
        }
        vacio.style.display = 'block';
        vacio.className = 'fl-empty-state' + (tipo === 'warn' ? ' is-warn' : (tipo === 'error' ? ' is-error' : ''));
        if (vacioTxt) {
            vacioTxt.textContent = mensaje || 'Sin resultados.';
        } else {
            vacio.textContent = mensaje || 'Sin resultados.';
        }
    }

    function ocultarVacio() {
        if (vacio) {
            vacio.style.display = 'none';
        }
    }

    function listaDelLocal() {
        if (!selectLocal || !selectLocal.selectedOptions || !selectLocal.selectedOptions[0]) {
            return { id: 0, nombre: '' };
        }
        var opt = selectLocal.selectedOptions[0];
        return {
            id: parseInt(opt.getAttribute('data-listaprecio-id') || '0', 10) || 0,
            nombre: (opt.getAttribute('data-lista-nombre') || '').trim()
        };
    }

    function etiquetaOrigen(json) {
        var origen = (json && json.origen) ? String(json.origen) : 'erp';
        var detalle = (json && json.origen_stock) ? String(json.origen_stock) : '';
        if (origen === 'erp') {
            return 'Origen: ERP' + (detalle ? ' (' + detalle + ')' : ' · articulo_movimiento');
        }
        return 'Origen: Anita Local' + (detalle ? ' (' + detalle + ')' : '');
    }

    function textoSaldoHint(json) {
        var origen = (json && json.origen) ? String(json.origen) : 'erp';
        if (origen !== 'erp') {
            return 'Unidades en Anita Local';
        }
        if (json && json.alcance_depositos === 'uno' && json.deposito) {
            var cod = json.deposito.codigo || '';
            var nom = json.deposito.nombre || '';
            return 'Unidades en ERP (depósito ' + cod + (nom ? ' — ' + nom : '') + ')';
        }
        var etiqueta = (json && json.depositos_alcance) ? String(json.depositos_alcance) : (window.flDepositosAlcance || '');
        return etiqueta
            ? ('Unidades en depósitos del local (' + etiqueta + ')')
            : 'Unidades en depósitos del local';
    }

    function escHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function textoDeposito(f) {
        var cod = String((f && f.deposito) || '');
        var nom = String((f && f.deposito_nombre) || '');
        return nom ? (cod + ' — ' + nom) : cod;
    }

    function depositoSeleccionado() {
        var el = document.getElementById(cfg.formId + '-deposito_id');
        var id = el ? parseInt(el.value || '0', 10) : 0;
        return id > 0 ? String(id) : '';
    }

    function depositoDelLocalSeleccionado() {
        if (!selectLocal || !selectLocal.selectedOptions || !selectLocal.selectedOptions[0]) {
            return { id: 0, codigo: '', nombre: '' };
        }
        var opt = selectLocal.selectedOptions[0];
        return {
            id: parseInt(opt.getAttribute('data-deposito-id') || '0', 10) || 0,
            codigo: (opt.getAttribute('data-deposito-codigo') || '').trim(),
            nombre: (opt.getAttribute('data-deposito-nombre') || '').trim()
        };
    }

    function claveMemoria() {
        return 'fl-consulta-seleccion-' + (cfg.modo || 'stock');
    }

    function leerMemoria() {
        try {
            var raw = window.localStorage.getItem(claveMemoria());
            if (!raw) {
                return null;
            }
            var data = JSON.parse(raw);
            return data && typeof data === 'object' ? data : null;
        } catch (e) {
            return null;
        }
    }

    function recordarSeleccion() {
        if (!selectLocal) {
            return;
        }
        var elId = document.getElementById(cfg.formId + '-deposito_id');
        var elCod = document.getElementById(cfg.formId + '-deposito_id_codigo');
        var elNom = document.getElementById(cfg.formId + '-deposito_id_descripcion');
        var payload = {
            local_id: parseInt(selectLocal.value || '0', 10) || 0,
            deposito_id: elId ? (parseInt(elId.value || '0', 10) || 0) : 0,
            deposito_codigo: elCod ? String(elCod.value || '').trim() : '',
            deposito_nombre: elNom ? String(elNom.value || '').trim() : ''
        };
        try {
            window.localStorage.setItem(claveMemoria(), JSON.stringify(payload));
        } catch (e) {}
    }

    function aplicarDepositoCampos(dep) {
        var elId = document.getElementById(cfg.formId + '-deposito_id');
        var elCod = document.getElementById(cfg.formId + '-deposito_id_codigo');
        var elNom = document.getElementById(cfg.formId + '-deposito_id_descripcion');
        if (!elId) {
            return;
        }
        dep = dep || { id: 0, codigo: '', nombre: '' };
        if (dep.id > 0) {
            elId.value = String(dep.id);
            if (elCod) {
                elCod.value = dep.codigo || '';
            }
            if (elNom) {
                elNom.value = dep.nombre || '';
            }
        } else {
            elId.value = '';
            if (elCod) {
                elCod.value = '';
            }
            if (elNom) {
                elNom.value = '';
            }
        }
    }

    function aplicarDepositoDelLocal() {
        aplicarDepositoCampos(depositoDelLocalSeleccionado());
    }

    function restaurarSeleccionGuardada() {
        var mem = leerMemoria();
        if (!mem || !selectLocal) {
            aplicarDepositoDelLocal();
            return;
        }
        var localId = parseInt(mem.local_id || '0', 10) || 0;
        if (localId > 0 && selectLocal.querySelector('option[value="' + localId + '"]')) {
            selectLocal.value = String(localId);
        }
        var depLocal = depositoDelLocalSeleccionado();
        var depId = parseInt(mem.deposito_id || '0', 10) || 0;
        // Solo reusa el depósito guardado si es el del local actual.
        // Evita Pinamar + Lugano por memoria vieja.
        if (depId > 0 && depLocal.id > 0 && depId === depLocal.id) {
            aplicarDepositoCampos({
                id: depId,
                codigo: String(mem.deposito_codigo || depLocal.codigo),
                nombre: String(mem.deposito_nombre || depLocal.nombre)
            });
        } else if (depId === 0 && Object.prototype.hasOwnProperty.call(mem, 'deposito_id')
            && localId === (parseInt(selectLocal.value || '0', 10) || 0)
            && mem.local_id !== undefined && parseInt(mem.local_id, 10) === localId) {
            // Vacío guardado a propósito para ese local (todos los locales).
            aplicarDepositoCampos({ id: 0, codigo: '', nombre: '' });
        } else {
            aplicarDepositoDelLocal();
        }
    }

    function actualizarChipLista() {
        if (!listaChip) {
            return;
        }
        var lista = listaDelLocal();
        var txt = listaChip.querySelector('.fl-consulta-lista-chip-txt');
        if (lista.id > 0 && lista.nombre) {
            listaChip.classList.remove('is-empty');
            if (txt) {
                txt.textContent = 'Lista: ' + lista.nombre;
            }
        } else {
            listaChip.classList.add('is-empty');
            if (txt) {
                txt.textContent = 'Sin lista de precios en el local';
            }
        }
        if (lupa) {
            if (lista.id > 0) {
                lupa.setAttribute('data-listaprecio-id', String(lista.id));
                lupa.setAttribute('data-listaprecio-nombre', lista.nombre);
            } else {
                lupa.removeAttribute('data-listaprecio-id');
                lupa.removeAttribute('data-listaprecio-nombre');
            }
        }
    }

    function articuloQuery() {
        var id = inputId ? String(inputId.value || '').trim() : '';
        var sku = inputCodigo ? String(inputCodigo.value || '').trim() : '';
        if (id && parseInt(id, 10) > 0) {
            return { articulo_id: id, q: sku || id };
        }
        return { articulo_id: '', q: sku };
    }

    function claseSaldo(n) {
        var v = Number(n || 0);
        if (v < 0) {
            return 'is-saldo-neg';
        }
        if (v === 0) {
            return 'is-saldo-cero';
        }
        return 'is-saldo-pos';
    }

    function claseCantidad(c) {
        if (c === 0) {
            return 'cant-cero';
        }
        if (c < 0) {
            return 'cant-neg';
        }
        if (c >= 10) {
            return 'cant-hot';
        }
        return 'cant-pos';
    }

    function consultar(opts) {
        opts = opts || {};
        var art = articuloQuery();
        if (!art.q && !art.articulo_id) {
            mostrarVacio('Ingresá un artículo (SKU + Enter, F1 o lupa).', 'warn');
            if (inputCodigo) {
                inputCodigo.focus();
            }
            return;
        }
        if (!selectLocal || !selectLocal.value) {
            mostrarVacio('Seleccioná un local.', 'warn');
            return;
        }

        var depId = depositoSeleccionado();
        var key = String(selectLocal.value) + '|' + (art.articulo_id || art.q) + '|' + depId + '|erp';
        if (consultando && key === ultimaConsultaKey && !opts.force) {
            return;
        }
        consultando = true;
        ultimaConsultaKey = key;
        ocultarVacio();
        mostrarOverlay(cfg.modo === 'precios' ? 'Consultando ERP…' : 'Consultando stock ERP…');
        recordarSeleccion();

        var params = new URLSearchParams();
        params.set('local_id', selectLocal.value);
        // Siempre manda depósito: vacío = 0 (todos los locales); con valor = solo ese.
        params.set('deposito_id', depId || '0');
        if (art.articulo_id) {
            params.set('articulo_id', art.articulo_id);
        }
        if (art.q) {
            params.set('q', art.q);
        }

        fetch(cfg.urlConsulta + '?' + params.toString(), {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token()
            },
            credentials: 'same-origin'
        })
            .then(function (r) {
                return r.json().then(function (json) {
                    return { okHttp: r.ok, json: json };
                });
            })
            .then(function (pack) {
                consultando = false;
                ocultarOverlay();
                var json = pack.json || {};
                if (!json.ok) {
                    mostrarVacio(json.error || 'Sin resultados.', 'warn');
                    return;
                }
                ocultarVacio();
                if (cfg.modo === 'precios') {
                    renderPrecios(json);
                } else {
                    renderStock(json);
                }
                if (resultado) {
                    resultado.style.display = 'block';
                }
                if (inputCodigo) {
                    inputCodigo.focus();
                    inputCodigo.select();
                }
            })
            .catch(function (err) {
                consultando = false;
                ocultarOverlay();
                mostrarVacio('Error de consulta: ' + (err && err.message ? err.message : 'red'), 'error');
            });
    }

    function renderStock(json) {
        var art = json.articulo || {};
        var precio = json.precio || {};
        var saldo = Number(json.saldo_total || 0);

        document.getElementById('fl-stock-sku').textContent = art.sku || '—';
        document.getElementById('fl-stock-desc').textContent = (art.descripcion || '')
            + (art.nofacturable ? ' · No facturable' : '');
        document.getElementById('fl-stock-precio').textContent = '$ ' + fmtNum(precio.valor, 2);
        document.getElementById('fl-stock-lista').textContent = precio.lista
            ? ('Lista del local: ' + precio.lista + (precio.origen ? ' · ' + precio.origen : ''))
            : (precio.origen === 'sin_precio' ? 'Sin precio configurado' : '');
        var elSaldo = document.getElementById('fl-stock-saldo');
        elSaldo.textContent = fmtNum(saldo, 0);
        elSaldo.className = 'fl-kpi-value ' + claseSaldo(saldo);
        var hint = document.getElementById('fl-stock-saldo-hint');
        if (hint) {
            hint.textContent = textoSaldoHint(json);
        }
        document.getElementById('fl-stock-origen').textContent = etiquetaOrigen(json);

        var medidas = json.medidas || [];
        var thead = document.getElementById('fl-stock-thead');
        var tbody = document.getElementById('fl-stock-tbody');
        var headHtml = '<tr><th>Dp</th><th>Color</th>';
        medidas.forEach(function (m) {
            headHtml += '<th class="text-right">' + etiquetaMedida(m) + '</th>';
        });
        headHtml += '<th class="text-right">Tot</th></tr>';
        thead.innerHTML = headHtml;

        var filas = json.filas || [];
        var countBadge = document.getElementById('fl-stock-filas-count');
        if (countBadge) {
            countBadge.textContent = filas.length + (filas.length === 1 ? ' fila' : ' filas');
        }

        if (!filas.length) {
            var vacioTxt = (json.origen === 'erp') ? 'Sin stock en ERP' : 'Sin stock en Anita Local';
            tbody.innerHTML = '<tr><td colspan="' + (medidas.length + 3) + '" class="text-center text-muted py-4">' + vacioTxt + '</td></tr>';
            return;
        }

        var body = '';
        filas.forEach(function (f) {
            var colorTxt = (f.color || '') + (f.color_desc ? ' ' + f.color_desc : '');
            body += '<tr><td>' + escHtml(textoDeposito(f)) + '</td><td>' + escHtml(colorTxt) + '</td>';
            medidas.forEach(function (m) {
                var c = Number((f.cantidades && f.cantidades[String(m)]) || 0);
                var cls = claseCantidad(c);
                body += '<td class="text-right ' + cls + '">' + (c === 0 ? '' : fmtNum(c, 0)) + '</td>';
            });
            body += '<td class="text-right fl-row-total">' + fmtNum(f.total, 0) + '</td></tr>';
        });
        tbody.innerHTML = body;
    }

    function renderPrecios(json) {
        var art = json.articulo || {};
        var precio = json.precio || {};
        var saldo = Number(json.saldo_total || 0);
        var listaLocalId = Number(precio.listaprecio_id || 0) || listaDelLocal().id;

        document.getElementById('fl-precios-sku').textContent = art.sku || '—';
        document.getElementById('fl-precios-desc').textContent = (art.descripcion || '')
            + (art.nofacturable ? ' · No facturable' : '');
        document.getElementById('fl-precios-precio').textContent = '$ ' + fmtNum(precio.valor, 2);
        document.getElementById('fl-precios-lista').textContent = precio.lista
            ? ('Lista del local: ' + precio.lista)
            : 'Sin lista / sin precio';
        var elSaldo = document.getElementById('fl-precios-saldo');
        elSaldo.textContent = fmtNum(saldo, 0);
        elSaldo.className = 'fl-kpi-value ' + claseSaldo(saldo);
        var hintPrecios = document.getElementById('fl-precios-saldo-hint');
        if (hintPrecios) {
            hintPrecios.textContent = textoSaldoHint(json);
        }
        document.getElementById('fl-precios-origen').textContent = etiquetaOrigen(json);

        var tbodyStock = document.getElementById('fl-precios-tbody-stock');
        var filas = json.filas || [];
        var stockCount = document.getElementById('fl-precios-stock-count');
        if (stockCount) {
            stockCount.textContent = filas.length + (filas.length === 1 ? ' línea' : ' líneas');
        }
        if (!filas.length) {
            tbodyStock.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Sin stock</td></tr>';
        } else {
            var body = '';
            filas.forEach(function (f) {
                var colorTxt = (f.color || '') + (f.color_desc ? ' ' + f.color_desc : '');
                var c = Number(f.cantidad || 0);
                body += '<tr>'
                    + '<td>' + escHtml(textoDeposito(f)) + '</td>'
                    + '<td>' + escHtml(colorTxt) + '</td>'
                    + '<td>' + etiquetaMedida(f.medida) + '</td>'
                    + '<td class="text-right ' + claseCantidad(c) + '">' + fmtNum(c, 0) + '</td>'
                    + '</tr>';
            });
            tbodyStock.innerHTML = body;
        }

        var tbodyListas = document.getElementById('fl-precios-tbody-listas');
        var listas = json.precios_listas || [];
        var badge = document.getElementById('fl-precios-lista-activa-badge');
        var hayActiva = false;
        if (!listas.length) {
            tbodyListas.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-4">Sin precios ERP</td></tr>';
        } else {
            var lb = '';
            listas.forEach(function (p) {
                var activa = listaLocalId > 0 && Number(p.listaprecio_id || 0) === listaLocalId;
                if (activa) {
                    hayActiva = true;
                }
                lb += '<tr class="' + (activa ? 'lista-activa' : '') + '">'
                    + '<td>' + (p.lista || '') + '</td>'
                    + '<td class="text-right">$ ' + fmtNum(p.precio, 2) + '</td>'
                    + '<td>' + (p.fechavigencia || '') + '</td>'
                    + '</tr>';
            });
            tbodyListas.innerHTML = lb;
        }
        if (badge) {
            badge.style.display = hayActiva ? 'inline-block' : 'none';
        }
    }

    function abrirModalArticulo() {
        if (modalAbierto('#consultaarticuloModal')) {
            return;
        }
        if (lupa) {
            lupa.click();
        }
    }

    if (typeof window.jQuery !== 'undefined') {
        window.jQuery(function ($) {
            // Canal LOCAL en cada apertura (F1/lupa y blur SKU). Si queda deposito_id
            // en el modal, consulta.js manda eso y no el canal → aparecen fondos/fábrica.
            function forzarCanalLocalArticulo() {
                var $modal = window.jQuery('#consultaarticuloModal');
                $modal.data('articuloCanal', 'LOCAL');
                $modal.data('articuloOcultarPrecio', true);
                $modal.removeData('articuloDepositoId');
            }
            forzarCanalLocalArticulo();
            window.jQuery('#consultaarticuloModal')
                .off('show.bs.modal.flConsultaCanal')
                .on('show.bs.modal.flConsultaCanal', forzarCanalLocalArticulo);
            if (typeof window.activa_eventos_consultaarticulo === 'function') {
                window.activa_eventos_consultaarticulo();
            }
            if (typeof window.activa_eventos_consultadeposito === 'function') {
                window.activa_eventos_consultadeposito();
            }
            // Igual que Caballito: F1 respeta depósitos autorizados del usuario (sin omitir).
            window.payloadExtraConsultaDeposito = function () {
                return {};
            };
            window.jQuery('#' + cfg.formId).on('change', '.deposito_id', function () {
                recordarSeleccion();
                var art = articuloQuery();
                if (art.q || art.articulo_id) {
                    consultar({ force: true });
                }
            });

            window.onArticuloSeleccionado = function (data) {
                if (!data || !data.id) {
                    return;
                }
                if (inputId) {
                    inputId.value = data.id;
                }
                if (inputCodigo && data.sku) {
                    inputCodigo.value = data.sku;
                }
                if (inputDesc && data.descripcion) {
                    inputDesc.value = data.descripcion;
                }
                setTimeout(function () {
                    consultar({ force: true });
                }, 0);
            };
        });
    }

    if (btn) {
        btn.addEventListener('click', function () {
            consultar({ force: true });
        });
    }

    if (selectLocal) {
        selectLocal.addEventListener('change', function () {
            aplicarDepositoDelLocal();
            actualizarChipLista();
            recordarSeleccion();
            var art = articuloQuery();
            if (art.q || art.articulo_id) {
                consultar({ force: true });
            }
        });
    }

    if (inputCodigo) {
        inputCodigo.addEventListener('keydown', function (ev) {
            if (esTeclaF1(ev)) {
                ev.preventDefault();
                ev.stopPropagation();
                abrirModalArticulo();
                return;
            }
            if (ev.key === 'Enter') {
                ev.preventDefault();
                var sku = (inputCodigo.value || '').trim();
                if (!sku) {
                    mostrarVacio('Ingresá un SKU.', 'warn');
                    return;
                }
                var prevId = inputId ? inputId.value : '';
                if (window.jQuery) {
                    window.jQuery(inputCodigo).trigger('change');
                }
                setTimeout(function () {
                    var newId = inputId ? inputId.value : '';
                    if (newId && newId === prevId) {
                        consultar({ force: true });
                    } else if (!newId) {
                        consultar({ force: true });
                    }
                    // Si newId cambió, onArticuloSeleccionado ya disparó la consulta.
                }, 400);
            }
        });
    }

    document.addEventListener('keydown', function (ev) {
        if (!esTeclaF1(ev)) {
            return;
        }
        var target = ev.target;
        if (!form.contains(target)) {
            return;
        }
        if (target.classList && target.classList.contains('codigoarticulo')) {
            if (modalAbierto('#consultaarticuloModal')) {
                return;
            }
            ev.preventDefault();
            ev.stopPropagation();
            abrirModalArticulo();
        }
    }, true);

    window.addEventListener('pageshow', ocultarOverlay);
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            ocultarOverlay();
        }
    });

    restaurarSeleccionGuardada();
    actualizarChipLista();
    recordarSeleccion();
    mostrarVacio(
        'Elegí un local y un artículo (F1 / Enter). El depósito del local se completa solo; vacío muestra todos los locales'
            + (window.flDepositosAlcance ? ' (' + window.flDepositosAlcance + ')' : '')
            + '.',
        ''
    );
})();
