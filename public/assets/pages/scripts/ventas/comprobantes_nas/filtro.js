(function () {
    'use strict';

    var form = document.getElementById('form-comprobantes-nas');
    var overlay = document.getElementById('comprobantes-nas-overlay');

    function mostrarOverlay() {
        if (!overlay) {
            return;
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

    if (form) {
        form.addEventListener('submit', function (ev) {
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }
            mostrarOverlay();
        });
    }

    window.addEventListener('pageshow', ocultarOverlay);
})();
