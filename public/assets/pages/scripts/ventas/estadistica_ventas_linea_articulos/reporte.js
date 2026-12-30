(function () {
    var overlay = document.getElementById('estadistica-ventas-linea-overlay');
    var exportSafetyTimer = null;
    var exportAbort = null;

    function mostrar(titulo, subtitulo) {
        if (!overlay) {
            return;
        }
        if (titulo) {
            var t = document.getElementById('estadistica-ventas-linea-titulo');
            if (t) {
                t.textContent = titulo;
            }
        }
        if (subtitulo) {
            var s = document.getElementById('estadistica-ventas-linea-subtitulo');
            if (s) {
                s.textContent = subtitulo;
            }
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultar() {
        if (!overlay) {
            return;
        }
        if (exportSafetyTimer) {
            clearTimeout(exportSafetyTimer);
            exportSafetyTimer = null;
        }
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function nombreArchivoDesdeDisposition(disposition, fallback) {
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

    function dispararDescargaBlob(blob, filename) {
        var url = window.URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename || 'estadistica_ventas_linea_articulos';
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.setTimeout(function () {
            window.URL.revokeObjectURL(url);
        }, 1500);
    }

    function descargarExportacion(href) {
        var lower = String(href).toLowerCase();
        var formato = 'archivo';
        var fallback = 'estadistica_ventas_linea_articulos';
        if (lower.indexOf('/excel') !== -1) {
            formato = 'Excel';
            fallback += '.xlsx';
        } else if (lower.indexOf('/pdf') !== -1) {
            formato = 'PDF';
            fallback += '.pdf';
        } else if (lower.indexOf('/csv') !== -1) {
            formato = 'CSV';
            fallback += '.csv';
        }

        mostrar(
            'Exportando…',
            'Generando ' + formato + '… Puede demorar según el volumen. Pulse Esc para cerrar este aviso.'
        );

        if (exportAbort) {
            try {
                exportAbort.abort();
            } catch (e) {}
        }
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        exportAbort = controller;

        if (exportSafetyTimer) {
            clearTimeout(exportSafetyTimer);
        }
        exportSafetyTimer = setTimeout(function () {
            ocultar();
        }, 600000);

        var opts = {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        };
        if (controller) {
            opts.signal = controller.signal;
        }

        fetch(href, opts)
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.blob().then(function (blob) {
                    return {
                        blob: blob,
                        filename: nombreArchivoDesdeDisposition(
                            res.headers.get('Content-Disposition'),
                            fallback
                        ),
                    };
                });
            })
            .then(function (pack) {
                dispararDescargaBlob(pack.blob, pack.filename);
                ocultar();
            })
            .catch(function (err) {
                ocultar();
                if (err && err.name === 'AbortError') {
                    return;
                }
                alert((err && err.message) || 'No se pudo exportar');
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof activa_eventos_consultalinea === 'function') {
            activa_eventos_consultalinea();
        }
        if (typeof activa_eventos_consultamventa === 'function') {
            activa_eventos_consultamventa();
        }

        var form = document.getElementById('form-estadistica-ventas-linea');
        if (form) {
            form.addEventListener('submit', function () {
                var origenes = form.querySelectorAll('.js-origen-estadistica');
                var alguno = false;
                origenes.forEach(function (chk) {
                    if (chk.checked) {
                        alguno = true;
                    }
                });
                if (!alguno) {
                    origenes.forEach(function (chk) {
                        chk.checked = true;
                    });
                }
                if (form.checkValidity && !form.checkValidity()) {
                    return;
                }
                mostrar(
                    'Consultando…',
                    'Puede demorar según el período. No cierre la página.'
                );
            });
        }

        document.querySelectorAll('a[href*="listar-estadistica-ventas-linea-articulos"]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                descargarExportacion(a.href);
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && overlay && !overlay.classList.contains('d-none')) {
                if (exportAbort) {
                    try {
                        exportAbort.abort();
                    } catch (err) {}
                }
                ocultar();
            }
        });

        window.addEventListener('pageshow', ocultar);
        window.addEventListener('pagehide', ocultar);
    });
})();
