(function () {
    'use strict';

    var form = document.getElementById('ayuda-buscador');
    if (!form) {
        return;
    }
    var input = document.getElementById('ayuda-buscador-q');
    var lista = document.getElementById('ayuda-buscador-lista');
    var espera = null;
    var pedido = null;
    var activa = -1;

    function cerrar() {
        lista.hidden = true;
        activa = -1;
    }

    function cancelar() {
        clearTimeout(espera);
        if (pedido) {
            pedido.abort();
            pedido = null;
        }
    }

    function nodo(etiqueta, texto) {
        var el = document.createElement(etiqueta);
        el.textContent = texto;
        return el;
    }

    function aviso(texto) {
        var el = nodo('div', texto);
        el.className = 'ab-aviso';
        lista.appendChild(el);
    }

    function mostrar(datos) {
        lista.innerHTML = '';
        activa = -1;
        if (datos.corregida) {
            aviso('Resultados de «' + datos.corregida + '»');
        }
        datos.resultados.forEach(function (r) {
            var a = document.createElement('a');
            a.className = 'ab-opcion';
            a.href = r.url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.setAttribute('role', 'option');
            a.appendChild(nodo('strong', r.titulo));
            a.appendChild(nodo('small', r.manual));
            var extracto = document.createElement('span');
            // Escapado en el servidor; solo trae <mark>.
            extracto.innerHTML = r.extracto;
            a.appendChild(extracto);
            lista.appendChild(a);
        });
        if (datos.resultados.length === 0) {
            aviso('Sin resultados');
        } else if (datos.total > datos.resultados.length) {
            aviso('Enter para ver los ' + datos.total + ' resultados');
        }
        lista.hidden = false;
    }

    function consultar() {
        var q = input.value.trim();
        cancelar();
        if (q.length < 2) {
            cerrar();
            return;
        }
        espera = setTimeout(function () {
            var actual = new AbortController();
            pedido = actual;
            fetch(form.dataset.url + '?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: actual.signal
            }).then(function (r) {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }
                return r.json();
            }).then(function (datos) {
                if (pedido === actual) {
                    mostrar(datos);
                }
            }).catch(function () {
                // Sin sugerencias; Enter y el botón siguen buscando.
                if (pedido === actual) {
                    cerrar();
                }
            });
        }, 200);
    }

    function mover(paso) {
        var opciones = lista.querySelectorAll('.ab-opcion');
        if (lista.hidden || opciones.length === 0) {
            return;
        }
        if (activa >= 0) {
            opciones[activa].classList.remove('activa');
        }
        activa = activa + paso;
        if (activa >= opciones.length) {
            activa = -1;
        } else if (activa < -1) {
            activa = opciones.length - 1;
        }
        if (activa >= 0) {
            opciones[activa].classList.add('activa');
            opciones[activa].scrollIntoView({ block: 'nearest' });
        }
    }

    input.addEventListener('input', consultar);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            mover(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'Escape') {
            cancelar();
            cerrar();
        } else if (e.key === 'Enter' && activa >= 0 && !lista.hidden) {
            e.preventDefault();
            lista.querySelectorAll('.ab-opcion')[activa].click();
        }
    });
    form.addEventListener('submit', cancelar);
    document.addEventListener('click', function (e) {
        if (!form.contains(e.target)) {
            cerrar();
        }
    });
})();
