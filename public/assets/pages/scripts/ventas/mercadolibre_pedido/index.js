(function () {
    'use strict';

    var formSync = document.getElementById('form-ml-sync');
    var formMasivo = document.getElementById('form-ml-masivo');
    var overlay = document.getElementById('ml-proceso-overlay');
    var titulo = document.getElementById('ml-proceso-titulo');
    var subtitulo = document.getElementById('ml-proceso-subtitulo');
    var desde = document.querySelector('#form-ml-filtros input[name="desde"]');
    var hasta = document.querySelector('#form-ml-filtros input[name="hasta"]');
    var syncDesde = document.querySelector('#form-ml-sync input[name="desde"]');
    var syncHasta = document.querySelector('#form-ml-sync input[name="hasta"]');
    var checkAll = document.getElementById('ml-check-all-listos');
    var countBadge = document.getElementById('ml-masivo-count');
    var btnMasivo = document.getElementById('btn-ml-masivo');
    var btnSync = document.getElementById('btn-ml-sync');

    function mostrarOverlay(tit, sub) {
        if (!overlay) return;
        if (titulo && tit) titulo.textContent = tit;
        if (subtitulo && sub) subtitulo.textContent = sub;
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultarOverlay() {
        if (!overlay) return;
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function checks() {
        return Array.prototype.slice.call(document.querySelectorAll('.ml-check-pedido'));
    }

    function actualizarContador() {
        var n = checks().filter(function (c) { return c.checked; }).length;
        if (countBadge) countBadge.textContent = String(n);
        if (btnMasivo) btnMasivo.disabled = n === 0;
    }

    function tokenSync() {
        var input = formSync ? formSync.querySelector('input[name="_token"]') : null;
        return input ? input.value : '';
    }

    function sincronizarHastaTerminar() {
        var desdeVal = desde ? desde.value : '';
        var hastaVal = hasta ? hasta.value : '';
        if (syncDesde) syncDesde.value = desdeVal;
        if (syncHasta) syncHasta.value = hastaVal;

        var offset = 0;
        var creados = 0;
        var actualizados = 0;
        var vueltas = 0;
        var advertencias = [];

        mostrarOverlay('Sincronizando pedidos…', 'Sigue solo hasta terminar el rango. No cierre la página.');

        function paso() {
            var body = new FormData();
            body.append('_token', tokenSync());
            body.append('desde', desdeVal);
            body.append('hasta', hastaVal);
            body.append('offset', String(offset));

            return fetch(formSync.action, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (res) {
                return res.json().then(function (data) {
                    if (!res.ok || !data || data.ok === false) {
                        throw new Error((data && data.error) ? data.error : ('HTTP ' + res.status));
                    }
                    return data;
                });
            }).then(function (data) {
                creados += parseInt(data.creados || 0, 10);
                actualizados += parseInt(data.actualizados || 0, 10);
                if (data.advertencias) advertencias.push(data.advertencias);
                var total = parseInt(data.total || 0, 10);
                var siguiente = parseInt(data.offset || 0, 10);
                var avance = total > 0 ? Math.min(siguiente, total) + ' de ' + total : String(siguiente);
                mostrarOverlay('Sincronizando pedidos…', avance + ' órdenes. Sigue solo hasta terminar el rango.');

                if (!data.incompleto) {
                    var msg = 'Sync OK: ' + creados + ' nuevos, ' + actualizados + ' actualizados.';
                    if (advertencias.length) msg += ' ' + advertencias.slice(0, 3).join(' ');
                    try { sessionStorage.setItem('ml-sync-mensaje', msg); } catch (e) {}
                    window.location.reload();
                    return;
                }
                if (siguiente <= offset) {
                    throw new Error('La sincronización no avanzó. Reintentá el mismo rango.');
                }
                offset = siguiente;
                vueltas++;
                if (vueltas >= 200) {
                    throw new Error('El rango es demasiado largo para una sola corrida. Volvé a sincronizar.');
                }
                return paso();
            });
        }

        paso().catch(function (err) {
            ocultarOverlay();
            alert(err && err.message ? err.message : 'No se pudo sincronizar.');
        });
    }

    if (formSync && btnSync) {
        formSync.addEventListener('submit', function (e) {
            e.preventDefault();
            sincronizarHastaTerminar();
        });
        btnSync.addEventListener('click', function () {
            if (syncDesde && desde) syncDesde.value = desde.value;
            if (syncHasta && hasta) syncHasta.value = hasta.value;
        });
    }

    try {
        var msgSync = sessionStorage.getItem('ml-sync-mensaje');
        if (msgSync) {
            sessionStorage.removeItem('ml-sync-mensaje');
            window.alert(msgSync);
        }
    } catch (e) {}

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            checks().forEach(function (c) { c.checked = checkAll.checked; });
            actualizarContador();
        });
    }

    document.addEventListener('change', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('ml-check-pedido')) {
            actualizarContador();
        }
    });

    if (formMasivo) {
        formMasivo.addEventListener('submit', function (e) {
            var n = checks().filter(function (c) { return c.checked; }).length;
            if (n === 0) {
                e.preventDefault();
                alert('Seleccione al menos un pedido listo.');
                return;
            }
            if (!confirm('¿Facturar ' + n + ' pedido(s) listo(s)? Las órdenes del mismo pack se agrupan en una sola factura.')) {
                e.preventDefault();
                return;
            }
            mostrarOverlay('Facturando pedidos…', 'Emitiendo en ARCA uno por uno. No cierre la página.');
        });
    }

    actualizarContador();
    window.addEventListener('pageshow', ocultarOverlay);
})();
