(function () {
    'use strict';

    function checks() {
        return document.querySelectorAll('.op-pdf-check');
    }

    function conteo() {
        var lista = checks();
        var n = document.querySelectorAll('.op-pdf-check:checked').length;
        var el = document.getElementById('op-pdf-conteo');
        if (el) {
            el.textContent = String(n);
        }
        var todas = document.getElementById('op-pdf-todas');
        if (todas) {
            todas.checked = lista.length > 0 && n === lista.length;
            todas.indeterminate = n > 0 && n < lista.length;
        }
        document.querySelectorAll('.js-op-pdf-marcados-label').forEach(function (nodo) {
            nodo.textContent = n > 0 ? ('marcadas (' + n + ')') : 'marcadas';
        });
    }

    function syncIdsAlForm(form) {
        if (!form) {
            return;
        }
        form.querySelectorAll('input[name="ids[]"]').forEach(function (nodo) {
            nodo.remove();
        });
        document.querySelectorAll('.op-pdf-check:checked').forEach(function (check) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = check.value;
            form.appendChild(input);
        });
    }

    function mostrarOverlay(titulo, subtitulo) {
        var overlay = document.getElementById('pagoproveedor-pdf-lote-overlay');
        if (!overlay) {
            return;
        }
        var t = document.getElementById('pagoproveedor-pdf-lote-titulo');
        var s = document.getElementById('pagoproveedor-pdf-lote-subtitulo');
        if (t && titulo) {
            t.textContent = titulo;
        }
        if (s && subtitulo) {
            s.textContent = subtitulo;
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.style.pointerEvents = 'all';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultarOverlay() {
        var overlay = document.getElementById('pagoproveedor-pdf-lote-overlay');
        if (!overlay) {
            return;
        }
        overlay.classList.add('d-none');
        overlay.style.display = 'none';
        overlay.style.pointerEvents = 'none';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function modoActual() {
        var activo = document.querySelector('.op-pdf-modo-card.op-pdf-modo-activo');
        return (activo && activo.getAttribute('data-modo')) || 'pdf';
    }

    function elegirModo(modo) {
        document.querySelectorAll('.op-pdf-modo-card').forEach(function (card) {
            var activo = card.getAttribute('data-modo') === modo;
            card.classList.toggle('op-pdf-modo-activo', activo);
            var radio = card.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = activo;
            }
        });
        var modoInput = document.getElementById('op-pdf-modo');
        if (modoInput) {
            modoInput.value = modo;
        }
    }

    document.querySelectorAll('.op-pdf-modo-card').forEach(function (card) {
        card.addEventListener('click', function () {
            elegirModo(card.getAttribute('data-modo') || 'pdf');
        });
    });

    var todas = document.getElementById('op-pdf-todas');
    if (todas) {
        todas.addEventListener('change', function () {
            var marcar = todas.checked;
            checks().forEach(function (el) {
                el.checked = marcar;
            });
            conteo();
        });
    }
    checks().forEach(function (el) {
        el.addEventListener('change', conteo);
    });
    conteo();

    var formConsulta = document.getElementById('form-pagoproveedor-pdf-lote');
    if (formConsulta) {
        formConsulta.addEventListener('submit', function () {
            mostrarOverlay('Buscando órdenes de pago…', 'Armando el listado del rango indicado.');
        });
    }

    document.querySelectorAll('.js-op-pdf-descargar').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            var form = document.getElementById('form-op-pdf-descarga');
            if (!form) {
                return;
            }
            var soloMarcadas = btn.getAttribute('data-solo-marcadas') === '1';
            var modo = modoActual();
            if (soloMarcadas) {
                var n = document.querySelectorAll('.op-pdf-check:checked').length;
                if (n === 0) {
                    e.preventDefault();
                    window.alert('Marque al menos una orden de pago.');
                    return;
                }
                syncIdsAlForm(form);
            } else {
                form.querySelectorAll('input[name="ids[]"]').forEach(function (nodo) {
                    nodo.remove();
                });
            }
            elegirModo(modo);
            mostrarOverlay(
                modo === 'zip' ? 'Armando ZIP de OP…' : 'Armando PDF único…',
                'Puede demorar si el rango es amplio. No cierre la página.'
            );
            form.submit();
        });
    });

    window.addEventListener('pageshow', ocultarOverlay);
    ocultarOverlay();
})();
