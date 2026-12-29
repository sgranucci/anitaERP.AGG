/* Producción y venta de secos: recalcula S/A, S/T y totales de la fila mientras se carga. */
(function () {
    var form = document.getElementById('form-secos');
    var overlay = document.getElementById('secos-overlay');
    var hayCambios = false;

    function numero(campo) {
        var texto = campo.value.trim().replace(',', '.');
        var valor = texto === '' ? NaN : Number(texto);
        return isNaN(valor) ? null : valor;
    }

    function pintar(celda, valor) {
        celda.textContent = valor === null ? '' : String(Math.round(valor * 1000) / 1000).replace('.', ',');
        celda.classList.toggle('pp-negativo', valor !== null && valor < 0);
    }

    function recalcular(fila) {
        var parte = function (nombre) {
            return fila.querySelectorAll('[data-secos="' + nombre + '"]');
        };
        var stock = numero(parte('inicial')[0]);
        var disponibles = parte('sa');
        var ventas = parte('venta');
        var producciones = parte('produccion');
        var totales = parte('st');
        var sumaVenta = null;
        var sumaProduccion = null;

        for (var i = 0; i < ventas.length; i++) {
            var venta = numero(ventas[i]);
            var produccion = numero(producciones[i]);
            var cargado = stock !== null && (venta !== null || produccion !== null);
            var disponible = stock === null ? null : stock - (venta || 0);
            stock = disponible === null ? null : disponible + (produccion || 0);
            pintar(disponibles[i], cargado ? disponible : null);
            pintar(totales[i], cargado ? stock : null);
            if (venta !== null) {
                sumaVenta = (sumaVenta || 0) + venta;
            }
            if (produccion !== null) {
                sumaProduccion = (sumaProduccion || 0) + produccion;
            }
        }
        pintar(parte('total-produccion')[0], sumaProduccion);
        pintar(parte('total-venta')[0], sumaVenta);
    }

    function ocultar() {
        if (overlay) {
            overlay.classList.add('d-none');
            overlay.style.display = '';
            overlay.setAttribute('aria-hidden', 'true');
        }
    }

    if (form) {
        form.addEventListener('input', function (evento) {
            hayCambios = true;
            var fila = evento.target.closest('tr[data-secos-fila]');
            if (fila) {
                recalcular(fila);
            }
        });
        form.addEventListener('submit', function () {
            hayCambios = false;
        });
        window.addEventListener('beforeunload', function (evento) {
            if (hayCambios) {
                evento.preventDefault();
                evento.returnValue = '';
            }
        });
    }

    document.querySelectorAll('form.js-secos-anita').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            var pregunta = formulario.getAttribute('data-confirmar');
            if (hayCambios) {
                pregunta = 'Hay números sin guardar y se van a perder. ' + (pregunta || '¿Seguir?');
            }
            if (pregunta && !window.confirm(pregunta)) {
                evento.preventDefault();
                return;
            }
            hayCambios = false;
            if (overlay) {
                overlay.classList.remove('d-none');
                overlay.style.display = 'flex';
                overlay.setAttribute('aria-hidden', 'false');
            }
        });
    });
    window.addEventListener('pageshow', ocultar);
})();
