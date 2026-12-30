(function () {
    'use strict';

    const input = document.getElementById('mc-search');
    const config = window.mcBuscador;
    if (!input || !config) {
        return;
    }

    const PALABRA = /[\p{L}\p{N}]+/gu;
    const vacias = new Set(config.vacias);
    const terminaciones = Object.entries(config.terminaciones);
    const capitulos = Array.from(document.querySelectorAll('.mc-chapter')).map(function (el) {
        const enlace = Array.from(document.querySelectorAll('.mc-nav a')).find(function (a) {
            return a.getAttribute('href') === '#' + el.id;
        });
        return { el: el, enlace: enlace || null, palabras: null };
    });

    let marcas = [];
    let actual = -1;
    let espera = null;

    const panel = document.createElement('div');
    panel.className = 'mcb-panel';
    panel.hidden = true;
    const fila = document.createElement('div');
    fila.className = 'mcb-fila';
    const estado = document.createElement('span');
    estado.className = 'mcb-estado';
    estado.setAttribute('aria-live', 'polite');
    const anterior = boton('↑', 'Anterior (Mayús + Enter)', -1);
    const siguiente = boton('↓', 'Siguiente (Enter)', 1);
    const todos = document.createElement('a');
    todos.className = 'mcb-todos';
    todos.target = '_blank';
    todos.rel = 'noopener';
    fila.append(estado, anterior, siguiente);
    panel.append(fila, todos);
    input.parentElement.appendChild(panel);

    function boton(texto, titulo, paso) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'mcb-ir';
        b.textContent = texto;
        b.title = titulo;
        b.setAttribute('aria-label', titulo);
        b.addEventListener('click', function () { mover(paso); });
        return b;
    }

    function normalizar(texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    // Misma regla que ManualBusquedaSupport::raiz (anular, anulado, anulación → anul).
    function raiz(palabra) {
        if (/^\d+$/.test(palabra)) {
            return palabra;
        }
        for (const [terminacion, minimo] of terminaciones) {
            if (palabra.length - terminacion.length >= minimo && palabra.endsWith(terminacion)) {
                return palabra.slice(0, -terminacion.length);
            }
        }
        return palabra;
    }

    function palabrasDe(capitulo) {
        if (!capitulo.palabras) {
            const mapa = new Map();
            nodosDeTexto(capitulo.el).forEach(function (nodo) {
                (nodo.data.match(PALABRA) || []).forEach(function (p) {
                    const n = normalizar(p);
                    if (!mapa.has(n)) {
                        mapa.set(n, raiz(n));
                    }
                });
            });
            capitulo.palabras = mapa;
        }
        return capitulo.palabras;
    }

    function nodosDeTexto(el) {
        const recorrido = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        const nodos = [];
        while (recorrido.nextNode()) {
            nodos.push(recorrido.currentNode);
        }
        return nodos;
    }

    /** Un criterio por palabra útil: recibe la palabra normalizada y su raíz. */
    function criterios(consulta) {
        const palabras = (normalizar(consulta).match(PALABRA) || []).filter(function (p) {
            return !vacias.has(p) && (p.length > 1 || /\d/.test(p));
        });
        return Array.from(new Set(palabras)).map(function (q) {
            const r = raiz(q);
            // «OC» es OC y no «ocultar», salvo que esa sigla no esté en el manual.
            const soloEntera = q.length <= 2 && capitulos.some(function (c) { return palabrasDe(c).has(q); });
            return function (palabra, suRaiz) {
                return soloEntera ? palabra === q : suRaiz === r || palabra.startsWith(q);
            };
        });
    }

    function desmarcar() {
        const padres = new Set();
        marcas.forEach(function (m) {
            padres.add(m.parentNode);
            m.replaceWith(document.createTextNode(m.textContent));
        });
        padres.forEach(function (p) { p.normalize(); });
        marcas = [];
        actual = -1;
    }

    function marcar(el, filtros) {
        nodosDeTexto(el).forEach(function (nodo) {
            const texto = nodo.data;
            const partes = document.createDocumentFragment();
            let hasta = 0;
            for (const m of texto.matchAll(PALABRA)) {
                const n = normalizar(m[0]);
                const r = raiz(n);
                if (!filtros.some(function (f) { return f(n, r); })) {
                    continue;
                }
                const marca = document.createElement('mark');
                marca.className = 'mc-mark';
                marca.textContent = m[0];
                partes.append(texto.slice(hasta, m.index), marca);
                marcas.push(marca);
                hasta = m.index + m[0].length;
            }
            if (hasta > 0) {
                partes.append(texto.slice(hasta));
                nodo.replaceWith(partes);
            }
        });
    }

    function mostrar(capitulo, visible) {
        capitulo.el.classList.toggle('mc-hidden', !visible);
        if (capitulo.enlace) {
            capitulo.enlace.classList.toggle('mc-hidden', !visible);
        }
    }

    function ir(indice, comportamiento) {
        if (actual >= 0) {
            marcas[actual].classList.remove('mcb-actual');
        }
        actual = (indice + marcas.length) % marcas.length;
        marcas[actual].classList.add('mcb-actual');
        marcas[actual].scrollIntoView({ block: 'center', inline: 'nearest', behavior: comportamiento });
        estado.textContent = (actual + 1) + ' de ' + marcas.length;
    }

    function mover(paso) {
        if (marcas.length > 0) {
            ir(actual + paso, 'smooth');
        }
    }

    function buscar() {
        clearTimeout(espera);
        espera = null;
        const consulta = input.value.trim();
        const filtros = consulta.length > 1 ? criterios(consulta) : [];
        const leyendo = actual >= 0 ? marcas[actual].closest('.mc-chapter') : null;
        desmarcar();

        if (filtros.length === 0) {
            capitulos.forEach(function (c) { mostrar(c, true); });
            panel.hidden = true;
            if (leyendo) {
                // Al limpiar se sigue en la sección que se estaba leyendo.
                leyendo.scrollIntoView({ block: 'start', behavior: 'instant' });
            }
            return;
        }

        const encontrados = capitulos.filter(function (c) {
            const palabras = Array.from(palabrasDe(c));
            return filtros.every(function (f) {
                return palabras.some(function (p) { return f(p[0], p[1]); });
            });
        });
        // Sin coincidencias el manual queda entero, no una página vacía.
        capitulos.forEach(function (c) { mostrar(c, encontrados.length === 0 || encontrados.includes(c)); });
        encontrados.forEach(function (c) { marcar(c.el, filtros); });

        anterior.disabled = siguiente.disabled = marcas.length < 2;
        todos.href = config.urlTodos + '?q=' + encodeURIComponent(consulta);
        todos.textContent = 'Buscar «' + consulta + '» en todos los manuales';
        panel.hidden = false;
        if (marcas.length > 0) {
            ir(0, 'instant');
        } else {
            estado.textContent = 'Sin resultados en este manual';
        }
    }

    input.addEventListener('input', function () {
        clearTimeout(espera);
        espera = setTimeout(buscar, 150);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (espera !== null) {
                buscar();
            } else {
                mover(e.shiftKey ? -1 : 1);
            }
        } else if (e.key === 'Escape' && input.value !== '') {
            e.preventDefault();
            input.value = '';
            buscar();
        }
    });
    if (input.value.trim() !== '') {
        buscar();
    }
})();
