/**
 * UX compartida de modales de consulta (maestros).
 *
 * Política:
 * - Click en la fila = Elegir (si hay botón elegible).
 * - Enter en el buscador = elige el primero; si no hay filas, busca.
 * - Acepta = igual que Enter (elige el primero; si no hay, cierra).
 * - Modalidad (opcional): genérica / nombre empieza, con localStorage por clave.
 *
 * Uso:
 *   var ux = ConsultaModalUx.activar({
 *     ns: 'cliente',
 *     modalSelector: '#consultaclienteModal',
 *     buscadorSelector: '#consultacliente',
 *     tbodySelector: '#datoscliente',
 *     eligeSelector: '.eligeconsultacliente',
 *     aceptaSelector: '#aceptaconsultaclienteModal',
 *     buscar: function (termino) { buscar_datos_cliente(termino); },
 *     cacheUltimaBusqueda: true,
 *     modalidad: {
 *       selectSelector: '#consulta_cliente_modalidad',
 *       storageKey: 'anitaerp.consulta_cliente_modalidad',
 *       values: ['generica', 'nombre_empieza'],
 *       defaultValue: 'generica',
 *     },
 *     esFilaElegible: function ($tr) { return true; },
 *   });
 *   // en el done del ajax: ux.guardarCache(termino, html);
 */
(function (window, $) {
    'use strict';

    if (!window || !$) {
        return;
    }

    var instances = {};

    /**
     * Namespace jQuery único (un solo token) para no chocar con
     * `.off('shown.bs.modal.linea')` y similares del dominio del módulo.
     */
    function nsSuffix(ns) {
        return 'cMux_' + String(ns || 'default').replace(/[^a-zA-Z0-9_]/g, '_');
    }

    function esEnter(e) {
        return !!(e && (e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13));
    }

    function clickNativo($btn) {
        if (!$btn || !$btn.length) {
            return false;
        }
        var el = $btn.get(0);
        if (el && typeof el.click === 'function') {
            el.click();
        } else {
            $btn.trigger('click');
        }
        return true;
    }

    function botonesElegir($tbody, eligeSelector, esFilaElegible) {
        return $tbody.find(eligeSelector).filter(function () {
            var $tr = $(this).closest('tr');
            if (!$tr.length) {
                return false;
            }
            if (typeof esFilaElegible === 'function' && !esFilaElegible($tr, $(this))) {
                return false;
            }
            return true;
        });
    }

    function elegirPrimero(cfg) {
        var $tbody = $(cfg.tbodySelector);
        if (!$tbody.length) {
            return false;
        }
        var $btn = botonesElegir($tbody, cfg.eligeSelector, cfg.esFilaElegible).first();
        return clickNativo($btn);
    }

    function inyectarEstilosHover(cfg) {
        var id = 'consulta-modal-ux-style-' + cfg.ns;
        if (document.getElementById(id)) {
            return;
        }
        var style = document.createElement('style');
        style.id = id;
        style.type = 'text/css';
        style.appendChild(document.createTextNode(
            cfg.modalSelector + ' ' + cfg.tbodySelector + ' tr:has(' + cfg.eligeSelector + '){cursor:pointer;}'
            + cfg.modalSelector + ' ' + cfg.tbodySelector + ' tr:has(' + cfg.eligeSelector + '):hover>td{background-color:#d6eaf8;}'
        ));
        document.head.appendChild(style);
    }

    function modalidadApi(cfg) {
        if (!cfg.modalidad || !cfg.modalidad.selectSelector) {
            return null;
        }
        var m = cfg.modalidad;
        var key = m.storageKey || '';
        var def = m.defaultValue || 'generica';
        var allowed = m.values && m.values.length ? m.values : ['generica', 'nombre_empieza'];

        function normalizar(valor) {
            var v = String(valor || '').trim();
            return allowed.indexOf(v) >= 0 ? v : def;
        }

        function leer() {
            try {
                if (window.localStorage && key) {
                    return normalizar(localStorage.getItem(key));
                }
            } catch (e) {
                // sin storage
            }
            return def;
        }

        function persistir(valor) {
            var v = normalizar(valor);
            try {
                if (window.localStorage && key) {
                    localStorage.setItem(key, v);
                }
            } catch (e) {
                // sin storage
            }
            return v;
        }

        function actual() {
            var $sel = $(m.selectSelector);
            if (!$sel.length) {
                return leer();
            }
            return normalizar($sel.val() || leer());
        }

        function aplicarEnSelect(valor) {
            var $sel = $(m.selectSelector);
            if ($sel.length) {
                $sel.val(normalizar(valor || leer()));
            }
            return actual();
        }

        return {
            leer: leer,
            persistir: persistir,
            actual: actual,
            aplicarEnSelect: aplicarEnSelect,
            normalizar: normalizar,
        };
    }

    function modalAbierto(modalSelector) {
        var $modal = $(modalSelector);
        return $modal.length > 0 && $modal.hasClass('show');
    }

    /**
     * @param {Object} cfg
     * @returns {Object} api
     */
    function activar(cfg) {
        if (!cfg || !cfg.ns || !cfg.modalSelector || !cfg.buscadorSelector
            || !cfg.tbodySelector || !cfg.eligeSelector || typeof cfg.buscar !== 'function') {
            throw new Error('ConsultaModalUx.activar: configuración incompleta');
        }

        var prev = instances[cfg.ns];
        if (prev && typeof prev.destroy === 'function') {
            prev.destroy();
        }

        inyectarEstilosHover(cfg);

        var mod = modalidadApi(cfg);
        var cache = {
            termino: '',
            html: '',
            modalidad: mod ? mod.leer() : null,
        };
        var ns = nsSuffix(cfg.ns);
        var liveSearch = cfg.liveSearch !== false;

        function guardarCache(termino, html) {
            if (!cfg.cacheUltimaBusqueda) {
                return;
            }
            cache.termino = termino == null ? '' : String(termino);
            cache.html = html == null ? '' : String(html);
            if (mod) {
                cache.modalidad = mod.actual();
                mod.persistir(cache.modalidad);
            }
        }

        function restaurarCache() {
            if (mod) {
                mod.aplicarEnSelect(cache.modalidad || mod.leer());
            }
            if (cfg.cacheUltimaBusqueda && cache.html) {
                $(cfg.buscadorSelector).val(cache.termino);
                $(cfg.tbodySelector).html(cache.html);
                return true;
            }
            return false;
        }

        function enfocarBuscador() {
            var input = $(cfg.buscadorSelector).get(0);
            window.setTimeout(function () {
                if (!input || input.disabled) {
                    return;
                }
                if (!modalAbierto(cfg.modalSelector)) {
                    return;
                }
                input.focus();
                if (input.value && typeof input.select === 'function') {
                    input.select();
                }
            }, 0);
        }

        function manejarEnterBuscador(e) {
            if (!esEnter(e)) {
                return;
            }
            var target = e.target;
            if (!target || !$(target).is(cfg.buscadorSelector)) {
                return;
            }
            if (!modalAbierto(cfg.modalSelector)) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') {
                e.stopImmediatePropagation();
            }
            if (typeof cfg.onEnterBuscador === 'function') {
                var handled = cfg.onEnterBuscador(e, {
                    termino: String(target.value || '').trim(),
                    elegirPrimero: function () {
                        return elegirPrimero(cfg);
                    },
                    buscar: cfg.buscar,
                });
                if (handled === true) {
                    return;
                }
            }
            if (!elegirPrimero(cfg)) {
                cfg.buscar(String(target.value || '').trim());
            }
        }

        function captureEnter(e) {
            manejarEnterBuscador(e);
        }

        document.addEventListener('keydown', captureEnter, true);

        $(document)
            .off('click.' + ns, cfg.tbodySelector + ' tr')
            .on('click.' + ns, cfg.tbodySelector + ' tr', function (event) {
                if ($(event.target).closest('a, button, input, label').length) {
                    return;
                }
                var $tr = $(this);
                if (typeof cfg.esFilaElegible === 'function' && !cfg.esFilaElegible($tr)) {
                    return;
                }
                var $btn = $tr.find(cfg.eligeSelector).first();
                if (!$btn.length) {
                    return;
                }
                event.preventDefault();
                clickNativo($btn);
            });

        $(document)
            .off('keydown.' + ns, cfg.buscadorSelector)
            .on('keydown.' + ns, cfg.buscadorSelector, manejarEnterBuscador);

        if (liveSearch) {
            $(document)
                .off('keyup.' + ns, cfg.buscadorSelector)
                .on('keyup.' + ns, cfg.buscadorSelector, function (e) {
                    if (esEnter(e)) {
                        return;
                    }
                    var valor = String($(this).val() || '').trim();
                    if (cfg.cacheUltimaBusqueda && valor === '' && cache.html) {
                        $(cfg.tbodySelector).html(cache.html);
                        return;
                    }
                    cfg.buscar(valor);
                });
        }

        if (mod) {
            $(document)
                .off('change.' + ns, cfg.modalidad.selectSelector)
                .on('change.' + ns, cfg.modalidad.selectSelector, function () {
                    mod.persistir($(this).val());
                    cache.html = '';
                    var valor = String($(cfg.buscadorSelector).val() || '').trim();
                    cfg.buscar(valor);
                });
            mod.aplicarEnSelect(mod.leer());
        }

        if (cfg.aceptaSelector) {
            $(document)
                .off('click.' + ns, cfg.aceptaSelector)
                .on('click.' + ns, cfg.aceptaSelector, function (e) {
                    e.preventDefault();
                    if (!elegirPrimero(cfg)) {
                        $(cfg.modalSelector).modal('hide');
                    }
                });
        }

        $(cfg.modalSelector + ' form')
            .off('submit.' + ns)
            .on('submit.' + ns, function (e) {
                e.preventDefault();
                if (!elegirPrimero(cfg)) {
                    cfg.buscar(String($(cfg.buscadorSelector).val() || '').trim());
                }
            });

        $(cfg.modalSelector)
            .off('shown.bs.modal.' + ns)
            .on('shown.bs.modal.' + ns, function () {
                if (typeof cfg.onShown === 'function') {
                    cfg.onShown({
                        cache: cache,
                        restaurarCache: restaurarCache,
                        modalidad: mod,
                        enfocarBuscador: enfocarBuscador,
                    });
                } else {
                    if (cfg.cacheUltimaBusqueda) {
                        restaurarCache();
                    }
                    enfocarBuscador();
                }
            });

        var api = {
            elegirPrimero: function () {
                return elegirPrimero(cfg);
            },
            modalidad: mod,
            guardarCache: guardarCache,
            restaurarCache: restaurarCache,
            enfocarBuscador: enfocarBuscador,
            getCache: function () {
                return cache;
            },
            destroy: function () {
                document.removeEventListener('keydown', captureEnter, true);
                $(document).off('.' + ns);
                $(cfg.modalSelector).off('.' + ns);
                $(cfg.modalSelector + ' form').off('.' + ns);
                delete instances[cfg.ns];
            },
        };

        instances[cfg.ns] = api;
        return api;
    }

    window.ConsultaModalUx = {
        activar: activar,
        elegirPrimero: elegirPrimero,
        esEnter: esEnter,
        instancia: function (ns) {
            return instances[ns] || null;
        },
    };
})(window, window.jQuery);
