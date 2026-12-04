/**
 * Búsqueda de combinaciones por foto (cámara PC/celular o archivo).
 */
(function (window, $) {
    'use strict';

    if (!$) {
        return;
    }

    var videoStream = null;
    var archivoActual = null;
    var objectUrlActual = null;

    function csrf() {
        return $('meta[name="csrf-token"]').attr('content')
            || $('input[name="_token"]').val()
            || '';
    }

    function setFeedback(texto, esError) {
        var $f = $('#cbf_feedback');
        $f.text(texto || '');
        $f.toggleClass('text-danger', !!esError);
        $f.toggleClass('text-success', !esError && !!texto);
    }

    function setCamaraFeedback(texto, esError) {
        var $f = $('#cbf_camara_feedback');
        $f.text(texto || '');
        $f.toggleClass('text-danger', !!esError);
        $f.toggleClass('text-success', !esError && !!texto);
    }

    function mostrarOverlay(titulo) {
        var el = document.getElementById('cbf-proceso-overlay');
        if (!el) {
            return;
        }
        if (titulo) {
            var t = document.getElementById('cbf-proceso-titulo');
            if (t) {
                t.textContent = titulo;
            }
        }
        el.classList.remove('d-none');
        el.style.display = 'flex';
        el.setAttribute('aria-hidden', 'false');
    }

    function ocultarOverlay() {
        var el = document.getElementById('cbf-proceso-overlay');
        if (!el) {
            return;
        }
        el.classList.add('d-none');
        el.style.display = '';
        el.setAttribute('aria-hidden', 'true');
    }

    function puedeCamaraViva() {
        return !!(window.isSecureContext
            && navigator.mediaDevices
            && typeof navigator.mediaDevices.getUserMedia === 'function');
    }

    function liberarPreview() {
        if (objectUrlActual) {
            try {
                URL.revokeObjectURL(objectUrlActual);
            } catch (e) {
                // ignore
            }
            objectUrlActual = null;
        }
    }

    function fijarArchivo(file) {
        archivoActual = file || null;
        liberarPreview();
        if (!archivoActual) {
            $('#cbf_preview_wrap').addClass('d-none');
            $('#cbf_btn_buscar').prop('disabled', true);
            return;
        }
        objectUrlActual = URL.createObjectURL(archivoActual);
        $('#cbf_preview').attr('src', objectUrlActual);
        $('#cbf_preview_wrap').removeClass('d-none');
        $('#cbf_btn_buscar').prop('disabled', false);
        setFeedback('Foto lista. Pulsá Buscar o Capturar.', false);
    }

    function urlPlantilla(plantilla, id) {
        return String(plantilla || '').replace('__ID__', String(id));
    }

    function renderResultados(resp) {
        var $box = $('#cbf_resultados');
        var $vacio = $('#cbf_vacio');
        $box.empty();
        $vacio.addClass('d-none');

        var filas = (resp && resp.resultados) ? resp.resultados : [];
        if (!filas.length) {
            $vacio.removeClass('d-none');
            setFeedback(resp && resp.mensaje ? resp.mensaje : 'Sin coincidencias.', true);
            return;
        }

        setFeedback(
            filas.length + ' coincidencia(s) sobre '
                + (resp.indice_cantidad || '?')
                + ' indexadas.',
            false
        );

        var urls = window.CBF_URLS || {};
        filas.forEach(function (r) {
            var pct = Math.round((parseFloat(r.score) || 0) * 100);
            var foto = r.foto_url
                ? '<img src="' + r.foto_url + '" alt="">'
                : '<div class="d-flex align-items-center justify-content-center bg-light" style="height:160px;"><i class="fa fa-image fa-2x text-muted"></i></div>';
            var hrefCombo = urlPlantilla(urls.editarCombinacion, r.combinacion_id);
            var hrefArt = urlPlantilla(urls.editarArticulo, r.articulo_id);
            var html = ''
                + '<div class="col-md-4 col-lg-3 mb-3">'
                + '<div class="card card-outline card-secondary h-100 cbf-resultado-card">'
                + foto
                + '<div class="card-body p-2">'
                + '<div class="cbf-score">' + pct + '% similitud</div>'
                + '<div><strong>' + escapeHtml(r.sku || '') + '</strong>'
                + (r.codigo ? ' · ' + escapeHtml(r.codigo) : '')
                + '</div>'
                + '<div class="small text-muted">' + escapeHtml(r.nombre || '') + '</div>'
                + '<div class="mt-2">'
                + '<a class="btn btn-sm btn-warning mr-1" href="' + hrefCombo + '" target="_blank" rel="noopener">Combinación</a>'
                + '<a class="btn btn-sm btn-outline-primary" href="' + hrefArt + '" target="_blank" rel="noopener">Artículo</a>'
                + '</div>'
                + '</div></div></div>';
            $box.append(html);
        });
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function buscarConArchivo(file) {
        var url = window.CBF_URLS && window.CBF_URLS.buscar;
        if (!url || !file) {
            setFeedback('Falta la foto o la URL de búsqueda.', true);
            return;
        }
        var data = new FormData();
        data.append('foto', file, file.name || 'consulta.jpg');
        data.append('_token', csrf());
        mostrarOverlay('Buscando combinaciones…');
        setFeedback('Comparando…', false);
        $.ajax({
            url: url,
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
        }).done(function (resp) {
            renderResultados(resp || {});
        }).fail(function (xhr) {
            var msg = 'No se pudo buscar.';
            if (xhr.responseJSON) {
                if (xhr.responseJSON.mensaje) {
                    msg = xhr.responseJSON.mensaje;
                } else if (xhr.responseJSON.errors && xhr.responseJSON.errors.foto) {
                    msg = xhr.responseJSON.errors.foto[0];
                } else if (xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
            }
            setFeedback(msg, true);
            $('#cbf_resultados').empty();
            $('#cbf_vacio').addClass('d-none');
        }).always(function () {
            ocultarOverlay();
        });
    }

    function detenerStream() {
        if (videoStream) {
            videoStream.getTracks().forEach(function (track) {
                track.stop();
            });
            videoStream = null;
        }
        $('#cbf_camara_reader video').remove();
    }

    function cerrarCamara() {
        detenerStream();
        $('#cbf_camara_overlay').removeClass('cbf-camara-visible');
        setCamaraFeedback('');
    }

    function abrirCamaraViva() {
        if (!puedeCamaraViva()) {
            document.getElementById('cbf_foto_input').click();
            setFeedback('Este navegador no permite cámara en vivo. Usá Archivo.', true);
            return;
        }
        detenerStream();
        var $reader = $('#cbf_camara_reader');
        $reader.empty();
        var video = document.createElement('video');
        video.setAttribute('playsinline', 'true');
        video.setAttribute('autoplay', 'true');
        video.setAttribute('muted', 'true');
        video.muted = true;
        $reader.append(video);

        $('#cbf_camara_overlay').addClass('cbf-camara-visible');
        setCamaraFeedback('Apuntá al calzado y capturá…', false);

        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        }).then(function (stream) {
            videoStream = stream;
            video.srcObject = stream;
            return video.play();
        }).catch(function () {
            cerrarCamara();
            document.getElementById('cbf_foto_input').click();
            setFeedback('No se pudo abrir la cámara. Probá con Archivo.', true);
        });
    }

    function capturarFrame() {
        var video = document.querySelector('#cbf_camara_reader video');
        if (!video || !video.videoWidth) {
            setCamaraFeedback('La cámara todavía no tiene imagen.', true);
            return;
        }
        var canvas = document.createElement('canvas');
        var maxLado = 1280;
        var vw = video.videoWidth;
        var vh = video.videoHeight;
        var escala = Math.min(1, maxLado / Math.max(vw, vh));
        canvas.width = Math.max(1, Math.round(vw * escala));
        canvas.height = Math.max(1, Math.round(vh * escala));
        var ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(function (blob) {
            if (!blob) {
                setCamaraFeedback('No se pudo capturar el frame.', true);
                return;
            }
            var file = new File([blob], 'camara-combinacion.jpg', { type: 'image/jpeg' });
            fijarArchivo(file);
            cerrarCamara();
            buscarConArchivo(file);
        }, 'image/jpeg', 0.85);
    }

    $(function () {
        $('#cbf_btn_camara').on('click', function () {
            abrirCamaraViva();
        });
        $('#cbf_btn_archivo').on('click', function () {
            document.getElementById('cbf_foto_input').click();
        });
        $('#cbf_foto_input').on('change', function () {
            var file = this.files && this.files[0] ? this.files[0] : null;
            fijarArchivo(file);
            if (file) {
                buscarConArchivo(file);
            }
            this.value = '';
        });
        $('#cbf_btn_buscar').on('click', function () {
            if (archivoActual) {
                buscarConArchivo(archivoActual);
            }
        });
        $('#cbf_camara_cerrar').on('click', cerrarCamara);
        $('#cbf_camara_capturar').on('click', capturarFrame);
        window.addEventListener('pageshow', ocultarOverlay);
        window.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && $('#cbf_camara_overlay').hasClass('cbf-camara-visible')) {
                cerrarCamara();
            }
        });
    });
})(window, window.jQuery);
