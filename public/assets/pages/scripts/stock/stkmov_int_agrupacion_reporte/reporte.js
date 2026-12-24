(function () {
    var overlay = document.getElementById('stkmov-int-agr-overlay');
    var exportAbort = null;

    function mostrar(titulo, subtitulo) {
        if (!overlay) {
            return;
        }
        var t = document.getElementById('stkmov-int-agr-titulo');
        var s = document.getElementById('stkmov-int-agr-subtitulo');
        if (titulo && t) {
            t.textContent = titulo;
        }
        if (subtitulo && s) {
            s.textContent = subtitulo;
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultar() {
        if (!overlay) {
            return;
        }
        if (exportAbort) {
            exportAbort.abort();
            exportAbort = null;
        }
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function nombreArchivo(disposition, fallback) {
        if (!disposition) {
            return fallback;
        }
        var match = /filename\*=UTF-8''([^;]+)|filename="([^"]+)"|filename=([^;]+)/i.exec(disposition);
        if (!match) {
            return fallback;
        }
        var raw = (match[1] || match[2] || match[3] || '').trim();
        try {
            return decodeURIComponent(raw.replace(/['"]/g, ''));
        } catch (e) {
            return raw.replace(/['"]/g, '') || fallback;
        }
    }

    function textoConsulta(linea) {
        if (linea === 'bierzo') {
            return 'Lee Anita Bierzo.';
        }
        if (linea === 'villafranca') {
            return 'Lee Anita Villafranca.';
        }

        return 'Lee Anita Villafranca y Bierzo.';
    }

    var form = document.getElementById('form-stkmov-int-agrupacion');
    if (form) {
        form.addEventListener('submit', function () {
            if (!form.checkValidity()) {
                return;
            }
            var linea = (document.getElementById('linea') || {}).value || 'todos';
            mostrar('Consultando movimientos…', textoConsulta(linea) + ' Puede demorar. No cierre la página.');
        });
    }

    document.querySelectorAll('a.js-chip-linea').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            e.preventDefault();
            var linea = a.getAttribute('data-linea') || 'todos';
            var hidden = document.getElementById('linea');
            if (hidden) {
                hidden.value = linea;
            }
            var params = new URLSearchParams();
            var desde = document.getElementById('fecha_desde');
            var hasta = document.getElementById('fecha_hasta');
            var dto = document.getElementById('dto_cobro');
            if (desde && desde.value) {
                params.set('fecha_desde', desde.value);
            }
            if (hasta && hasta.value) {
                params.set('fecha_hasta', hasta.value);
            }
            if (dto && dto.value) {
                params.set('dto_cobro', dto.value);
            }
            params.set('linea', linea);
            if (a.getAttribute('data-consultado') === '1') {
                params.set('consultar', '1');
                mostrar('Consultando movimientos…', textoConsulta(linea) + ' Puede demorar. No cierre la página.');
            }
            var destino = new URL(a.href, window.location.origin);
            destino.search = params.toString();
            window.location.href = destino.toString();
        });
    });

    document.querySelectorAll('a.js-export-tabla, a[href*="listar-reporte-stkmov-int-agrupacion"]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            e.preventDefault();
            mostrar('Exportando…', 'Generando el archivo. Pulse Esc para cancelar.');
            exportAbort = new AbortController();
            fetch(a.href, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: exportAbort.signal
            }).then(function (res) {
                if (!res.ok) {
                    throw new Error('No se pudo exportar (' + res.status + ').');
                }
                return res.blob().then(function (blob) {
                    return {
                        blob: blob,
                        filename: nombreArchivo(res.headers.get('Content-Disposition'), 'kilos_vendidos_totales.xlsx')
                    };
                });
            }).then(function (pack) {
                var url = URL.createObjectURL(pack.blob);
                var link = document.createElement('a');
                link.href = url;
                link.download = pack.filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
                exportAbort = null;
                ocultar();
            }).catch(function (err) {
                exportAbort = null;
                ocultar();
                if (err && err.name === 'AbortError') {
                    return;
                }
                alert(err.message || 'No se pudo exportar');
            });
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            ocultar();
        }
    });
    window.addEventListener('pageshow', ocultar);
})();
