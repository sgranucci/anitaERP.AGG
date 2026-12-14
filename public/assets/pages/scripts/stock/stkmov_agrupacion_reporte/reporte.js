(function () {
    var overlay = document.getElementById('stkmov-agr-overlay');
    var exportAbort = null;

    function mostrar(titulo, subtitulo) {
        if (!overlay) {
            return;
        }
        var t = document.getElementById('stkmov-agr-titulo');
        var s = document.getElementById('stkmov-agr-subtitulo');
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

    var form = document.getElementById('form-stkmov-agrupacion');
    if (form) {
        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) {
                return;
            }
            if (!form.querySelector('.js-comprobante-agrupacion:checked')) {
                e.preventDefault();
                alert('Indique al menos un comprobante.');
                return;
            }
            mostrar('Consultando movimientos…', 'Lee el ERP y, si hace falta, Anita. Puede demorar. No cierre la página.');
        });
    }

    document.querySelectorAll('a.js-export-tabla, a[href*="listar-reporte-stkmov-agrupacion"]').forEach(function (a) {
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
                        filename: nombreArchivo(res.headers.get('Content-Disposition'), 'movimientos_stock_agrupacion.xlsx')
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
