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
    var consultaToken = null;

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

    function renderDescripcion(resp) {
        var $box = $('#cbf_descripcion_box');
        if (!$box.length) {
            return;
        }
        var d = resp && resp.descripcion ? resp.descripcion : null;
        if (!d) {
            $box.addClass('d-none').empty();
            return;
        }
        var partes = [];
        if (d.descripcion_corta) {
            partes.push('<div class="mb-1"><strong>Lo que veo:</strong> ' + escapeHtml(d.descripcion_corta) + '</div>');
        }
        var meta = [];
        if (d.tipo) { meta.push(escapeHtml(d.tipo)); }
        if (d.color_principal) { meta.push(escapeHtml(d.color_principal)); }
        if (d.genero && d.genero !== 'desconocido') { meta.push(escapeHtml(d.genero)); }
        if (d.marca_visible) { meta.push('marca ' + escapeHtml(d.marca_visible)); }
        if (d.talle_visible) { meta.push('talle ' + escapeHtml(d.talle_visible)); }
        if (meta.length) {
            partes.push('<div class="small text-muted mb-1">' + meta.join(' · ') + '</div>');
        }
        if (resp.sugerencia_busqueda) {
            partes.push('<div class="small"><strong>Buscar en catálogo:</strong> ' + escapeHtml(resp.sugerencia_busqueda) + '</div>');
        }
        if (resp.eleccion && resp.eleccion.motivo && resp.eleccion.es_mismo_producto) {
            partes.push('<div class="small text-success mt-1">' + escapeHtml(resp.eleccion.motivo) + '</div>');
        } else if (resp.eleccion && resp.eleccion.motivo) {
            partes.push('<div class="small text-muted mt-1">' + escapeHtml(resp.eleccion.motivo) + '</div>');
        }
        var avisos = (resp && resp.avisos_sin_foto) ? resp.avisos_sin_foto : [];
        if (avisos.length) {
            var lineas = avisos.map(function (a) {
                return '<li>' + escapeHtml((a.sku || '') + (a.codigo ? '-' + a.codigo : '') + ' '
                    + (a.descripcion || '') + ' / ' + (a.nombre || ''))
                    + botonEsEste(a.combinacion_id, 'py-0 ml-1') + '</li>';
            });
            partes.push(
                '<div class="small mt-2"><strong>Sin foto en servidor</strong> '
                + '(no se pueden comparar visualmente; si es uno de estos, tocá «Es este» y la foto queda como referencia):'
                + '<ul class="mb-0 pl-3">' + lineas.join('') + '</ul>'
                + '</div>'
            );
        }
        $box.html(partes.join('')).removeClass('d-none');
    }

    function botonEsEste(combinacionId, clases) {
        if (!consultaToken || !combinacionId) {
            return '';
        }
        return '<button type="button" class="btn btn-sm btn-success cbf-btn-es-este ' + (clases || '') + '"'
            + ' data-combinacion-id="' + escapeHtml(combinacionId) + '"'
            + ' title="Confirma el producto y guarda esta foto como referencia para próximas búsquedas">'
            + '<i class="fa fa-check"></i> Es este</button>';
    }

    function confirmarEsEste($btn) {
        var url = window.CBF_URLS && window.CBF_URLS.confirmar;
        var combinacionId = $btn.data('combinacion-id');
        if (!url || !consultaToken || !combinacionId) {
            return;
        }
        $('.cbf-btn-es-este').prop('disabled', true);
        $.ajax({
            url: url,
            method: 'POST',
            data: { _token: csrf(), consulta_token: consultaToken, combinacion_id: combinacionId },
        }).done(function (resp) {
            consultaToken = null;
            $btn.removeClass('btn-outline-success').addClass('btn-success')
                .html('<i class="fa fa-check"></i> Confirmado');
            $btn.closest('.cbf-resultado-card').addClass('card-success cbf-elegido');
            setFeedback((resp && resp.mensaje) || 'Foto guardada como referencia.', false);
        }).fail(function (xhr) {
            $('.cbf-btn-es-este').prop('disabled', false);
            var msg = (xhr.responseJSON && (xhr.responseJSON.mensaje || xhr.responseJSON.message)) || 'No se pudo confirmar.';
            setFeedback(msg, true);
        });
    }

    function etiquetaOrigen(r) {
        if (r.es_mismo_producto || r.origen === 'vision_elegido') {
            return '<span class="cbf-badge-elegido mr-1">Más probable</span>';
        }
        if (r.origen === 'vision_candidato') {
            return '<span class="badge badge-info mr-1">Visión</span>';
        }
        if (r.origen === 'catalogo_sin_foto') {
            return '<span class="badge badge-warning mr-1">Sin foto</span>';
        }
        if (r.origen === 'catalogo') {
            return '<span class="badge badge-secondary mr-1">Catálogo</span>';
        }
        return '<span class="badge badge-light mr-1">Aprox.</span>';
    }

    function renderResultados(resp) {
        var $box = $('#cbf_resultados');
        var $vacio = $('#cbf_vacio');
        $box.empty();
        $vacio.addClass('d-none');
        consultaToken = (resp && resp.consulta_token) ? resp.consulta_token : null;
        renderDescripcion(resp || {});

        var filas = (resp && resp.resultados) ? resp.resultados : [];
        if (!filas.length) {
            $vacio.removeClass('d-none');
            setFeedback(resp && resp.mensaje ? resp.mensaje : 'Sin coincidencias.', true);
            return;
        }

        var motor = (resp && resp.motor) ? resp.motor : '';
        var ms = (resp && resp.ms) ? (' · ' + resp.ms + ' ms') : '';
        var tiempos = (resp && resp.tiempos) ? resp.tiempos : null;
        var detalleT = '';
        if (tiempos) {
            detalleT = ' · describir ' + (tiempos.describir || 0) + ' ms'
                + ' · candidatos ' + (tiempos.candidatos || 0) + ' ms'
                + (tiempos.atajo
                    ? ' · atajo visual'
                    : (' · rank ' + (tiempos.rankear || 0) + ' ms'));
        }
        var avisoToken = !consultaToken
            ? ' · (sin «Es este»: no se pudo guardar la foto temporal; avisá a sistemas)'
            : '';
        setFeedback(
            (resp.mensaje ? resp.mensaje + ' ' : '')
                + filas.length + ' candidato(s)'
                + (motor ? ' · motor ' + motor : '')
                + ms
                + detalleT
                + avisoToken,
            !consultaToken
        );

        var urls = window.CBF_URLS || {};
        filas.forEach(function (r) {
            var pct = Math.round((parseFloat(r.score) || 0) * 100);
            var elegido = !!(r.es_mismo_producto || r.origen === 'vision_elegido');
            var foto = r.foto_url
                ? '<img src="' + r.foto_url + '" alt="">'
                : '<div class="d-flex align-items-center justify-content-center bg-light" style="height:160px;"><i class="fa fa-image fa-2x text-muted"></i></div>';
            var hrefCombo = urlPlantilla(urls.editarCombinacion, r.combinacion_id);
            var hrefArt = urlPlantilla(urls.editarArticulo, r.articulo_id);
            var html = ''
                + '<div class="col-md-4 col-lg-3 mb-3">'
                + '<div class="card card-outline '
                + (elegido ? 'card-success cbf-elegido' : 'card-secondary')
                + ' h-100 cbf-resultado-card">'
                + foto
                + '<div class="card-body p-2">'
                + '<div class="mb-1">' + etiquetaOrigen(r)
                + '<span class="cbf-score">' + pct + '%</span></div>'
                + '<div><strong>' + escapeHtml(r.sku || '') + '</strong>'
                + (r.codigo ? ' · ' + escapeHtml(r.codigo) : '')
                + '</div>'
                + (r.descripcion
                    ? '<div class="small">' + escapeHtml(r.descripcion) + '</div>'
                    : '')
                + '<div class="small text-muted">' + escapeHtml(r.nombre || '') + '</div>'
                + (r.es_referencia
                    ? '<div class="small text-info"><i class="fa fa-map-marker"></i> Foto tomada en el local</div>'
                    : '')
                + (r.motivo
                    ? '<div class="small text-muted mt-1">' + escapeHtml(r.motivo) + '</div>'
                    : '')
                + '<div class="mt-2 d-flex flex-wrap" style="gap:.25rem;">'
                + botonEsEste(r.combinacion_id, '')
                + '<a class="btn btn-sm btn-warning" href="' + hrefCombo + '" target="_blank" rel="noopener">Combinación</a>'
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
        var usaVision = !!(window.CBF_CFG && window.CBF_CFG.visionHabilitada);
        mostrarOverlay(usaVision ? 'Reconociendo producto…' : 'Buscando combinaciones…');
        setFeedback(usaVision ? 'Analizando con visión…' : 'Comparando…', false);
        $.ajax({
            url: url,
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            timeout: usaVision ? 120000 : 30000,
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
            } else if (xhr.statusText === 'timeout') {
                msg = 'La búsqueda demoró demasiado. Probá de nuevo.';
            }
            setFeedback(msg, true);
            $('#cbf_resultados').empty();
            $('#cbf_descripcion_box').addClass('d-none').empty();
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
        $(document).on('click', '.cbf-btn-es-este', function () {
            confirmarEsEste($(this));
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
