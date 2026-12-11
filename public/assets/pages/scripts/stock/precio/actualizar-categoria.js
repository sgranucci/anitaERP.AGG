$(function () {
    var $form = $('#form-ajuste-precios');
    var form = $form.get(0);
    if (!form) {
        return;
    }

    var $modal = $('#modal-ajuste-precios');
    var $preview = $('#ajuste-preview');
    var $resumen = $('#ajuste-preview-resumen');
    var $body = $('#ajuste-preview-body');
    var $nota = $('#ajuste-preview-nota');
    var $btnAplicar = $('#btn-ajuste-aplicar');
    var $lista = $('#ajuste-lista-codigos');
    var previewUrl = carpetaBase + '/stock/precio/actualizar-por-categoria/preview';
    var aplicarUrl = carpetaBase + '/stock/precio/actualizar-por-categoria';
    var alcancePrevio = 'categoria';
    var filaSeq = 0;
    var articuloElegido = false;
    var referenciaVista = $('#ajuste_fecha_referencia').val() || '';

    if ($modal.length && $modal.parent()[0] !== document.body) {
        $modal.appendTo('body');
    }
    if (typeof activa_eventos_consultacategoria === 'function') {
        activa_eventos_consultacategoria();
    }
    if (typeof activa_eventos_consultalistaprecio === 'function') {
        activa_eventos_consultalistaprecio();
    }
    if (typeof activa_eventos_consultaarticulo === 'function') {
        activa_eventos_consultaarticulo();
    }

    function alcance() {
        return $('#ajuste-alcance').val() || 'categoria';
    }

    function criterio() {
        return $('#ajuste-criterio').val() || 'rango';
    }

    function token() {
        return $('meta[name="csrf-token"]').attr('content') || $form.find('[name="_token"]').val();
    }

    function invalidarPreview() {
        $btnAplicar.prop('disabled', true);
        $preview.addClass('d-none');
    }

    function mostrarEspera(titulo, subtitulo) {
        var overlay = document.getElementById('ajuste-precios-overlay');
        if (!overlay) {
            return;
        }
        var t = document.getElementById('ajuste-precios-titulo');
        var s = document.getElementById('ajuste-precios-subtitulo');
        if (t && titulo) {
            t.textContent = titulo;
        }
        if (s && subtitulo) {
            s.textContent = subtitulo;
        }
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
    }

    function ocultarEspera() {
        var overlay = document.getElementById('ajuste-precios-overlay');
        if (!overlay) {
            return;
        }
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }

    function setPanel(sel, visible) {
        var el = document.querySelector(sel);
        if (!el) {
            return;
        }
        el.classList.toggle('d-none', !visible);
        el.classList.toggle('is-off', !visible);
        el.querySelectorAll('input, button').forEach(function (nodo) {
            if (nodo.classList.contains('ajuste-pill')) {
                return;
            }
            nodo.disabled = !visible;
        });
    }

    function idUnico(prefijo) {
        filaSeq += 1;
        return prefijo + '-' + filaSeq;
    }

    function agregarFila(enfocar) {
        if ($lista.find('.ajuste-codigo-fila').length >= 200) {
            return;
        }
        var tplId = alcance() === 'articulo' ? 'tpl-ajuste-articulo' : 'tpl-ajuste-categoria';
        var tpl = document.getElementById(tplId);
        if (!tpl || !tpl.content) {
            return;
        }
        var nodo = tpl.content.firstElementChild.cloneNode(true);
        var codigo = nodo.querySelector('.codigocategoria, .codigoarticulo');
        if (codigo) {
            codigo.id = idUnico(alcance() === 'articulo' ? 'ajuste-sku' : 'ajuste-cat');
        }
        $lista.append(nodo);
        cadenaCodigos();
        if (enfocar && codigo) {
            codigo.focus();
        }
    }

    function asegurarFila() {
        if (!$lista.find('.ajuste-codigo-fila').length) {
            agregarFila(false);
        }
    }

    function cadenaCodigos() {
        var codigos = [];
        if (criterio() === 'rango' && alcance() === 'categoria') {
            codigos.push(document.getElementById('ajuste_categoria_desde_id_codigo'));
            codigos.push(document.getElementById('ajuste_categoria_hasta_id_codigo'));
        } else if (criterio() === 'rango') {
            codigos.push(document.getElementById('ajuste_articulo_desde_id_codigo'));
            codigos.push(document.getElementById('ajuste_articulo_hasta_id_codigo'));
        } else {
            $lista.find('.codigocategoria, .codigoarticulo').each(function () {
                codigos.push(this);
            });
        }
        var $agregar = $('#btn-ajuste-agregar-codigo');
        if ($('#ajuste-lista').hasClass('is-off')) {
            $agregar.prop('disabled', true);
        } else {
            $agregar.prop('disabled', $lista.find('.ajuste-codigo-fila').length >= 200);
        }
        var listaDesde = document.getElementById('ajuste_listaprecio_desde_id_codigo');
        var listaHasta = document.getElementById('ajuste_listaprecio_hasta_id_codigo');
        codigos.forEach(function (input, indice) {
            if (!input) {
                return;
            }
            var siguiente = codigos[indice + 1] || listaDesde;
            if (siguiente && siguiente.id) {
                input.setAttribute('data-siguiente', '#' + siguiente.id);
            }
        });
        if (listaDesde && listaHasta) {
            listaDesde.setAttribute('data-siguiente', '#' + listaHasta.id);
        }
        if (listaHasta) {
            listaHasta.setAttribute('data-siguiente', '#ajuste_porcentaje');
        }
        var ayuda = document.getElementById('ajuste-criterio-ayuda');
        if (ayuda) {
            ayuda.textContent = criterio() === 'lista'
                ? 'Agregá los códigos uno por uno. Enter valida y pasa al siguiente.'
                : 'Un extremo vacío no limita de ese lado. Hace falta al menos uno.';
        }
    }

    function aplicarModo() {
        var ahora = alcance();
        if (ahora !== alcancePrevio) {
            $lista.empty();
            alcancePrevio = ahora;
        }
        var rango = criterio() === 'rango';
        setPanel('#ajuste-rango-categoria', rango && ahora === 'categoria');
        setPanel('#ajuste-rango-articulo', rango && ahora === 'articulo');
        setPanel('#ajuste-lista', !rango);
        if (!rango) {
            asegurarFila();
        }
        cadenaCodigos();
        invalidarPreview();
    }

    function activarPill(btn) {
        var grupo = btn.closest('[data-ajuste-pills]');
        if (!grupo) {
            return;
        }
        grupo.querySelectorAll('.ajuste-pill').forEach(function (pill) {
            var activo = pill === btn;
            pill.classList.toggle('is-activa', activo);
            pill.setAttribute('aria-pressed', activo ? 'true' : 'false');
            pill.tabIndex = activo ? 0 : -1;
        });
        var hidden = form.querySelector('[name="' + grupo.getAttribute('data-ajuste-pills') + '"]');
        if (hidden) {
            hidden.value = btn.getAttribute('data-value') || '';
        }
        aplicarModo();
    }

    function enfocarPrimerCodigo() {
        var el = form.querySelector('.ajuste-panel:not(.is-off) .codigocategoria, .ajuste-panel:not(.is-off) .codigoarticulo');
        if (el && !el.disabled) {
            el.focus();
            if (typeof el.select === 'function') {
                el.select();
            }
        }
    }

    function enfocarSiguiente(input) {
        if (!input) {
            return;
        }
        var sel = input.getAttribute('data-siguiente');
        if (!sel) {
            return;
        }
        var el = document.querySelector(sel);
        if (el && !el.disabled) {
            el.focus();
            if (typeof el.select === 'function' && (el.type || '') !== 'date') {
                try {
                    el.select();
                } catch (error) {
                    return;
                }
            }
        }
    }

    function resolverArticulo($campo, alertar, alTerminar) {
        var $sku = $campo.find('.codigoarticulo');
        var sku = $.trim($sku.val());
        if (sku === '') {
            $campo.find('.articulo_id').val('');
            $campo.find('.descripcionarticulo').val('');
            if (typeof actualizarLinkEditarArticulo === 'function') {
                actualizarLinkEditarArticulo($campo, '');
            }
            if (alTerminar) {
                alTerminar(true);
            }
            return;
        }
        var url = typeof urlLeerArticuloPorSku === 'function'
            ? urlLeerArticuloPorSku(sku, 'solo_facturable=1')
            : (carpetaBase + '/stock/leerunarticuloporsku/' + encodeURIComponent(sku) + '?solo_facturable=1');
        $.get(url).done(function (data) {
            if ($.trim($sku.val()) !== sku) {
                if (alTerminar) {
                    alTerminar(false);
                }
                return;
            }
            if (data && data.id) {
                $campo.find('.articulo_id').val(data.id);
                $campo.find('.descripcionarticulo').val(data.descripcion || '');
                $sku.val(data.sku || sku);
                if (typeof actualizarLinkEditarArticulo === 'function') {
                    actualizarLinkEditarArticulo($campo, data.id);
                }
                if (alTerminar) {
                    alTerminar(true);
                }
                return;
            }
            $campo.find('.articulo_id').val('');
            $campo.find('.descripcionarticulo').val('');
            if (typeof actualizarLinkEditarArticulo === 'function') {
                actualizarLinkEditarArticulo($campo, '');
            }
            if (alertar) {
                window.alert('No se encontró un artículo facturable con ese SKU.');
                $sku.trigger('focus');
            }
            if (alTerminar) {
                alTerminar(false);
            }
        }).fail(function () {
            if (alertar) {
                window.alert('No se pudo validar el artículo.');
            }
            if (alTerminar) {
                alTerminar(false);
            }
        });
    }

    function idPositivo(selector) {
        var n = parseInt($(selector).val(), 10);
        return n > 0 ? n : '';
    }

    function datos() {
        var data = {
            _token: token(),
            alcance: alcance(),
            criterio: criterio(),
            listaprecio_desde_id: idPositivo('#ajuste_listaprecio_desde_id'),
            listaprecio_hasta_id: idPositivo('#ajuste_listaprecio_hasta_id'),
            porcentaje: $('#ajuste_porcentaje').val(),
            fecha_referencia: $('#ajuste_fecha_referencia').val(),
            nueva_fechavigencia: $('#ajuste_nueva_fechavigencia').val()
        };
        if (criterio() === 'rango') {
            if (alcance() === 'categoria') {
                data.categoria_desde_id = idPositivo('#ajuste_categoria_desde_id');
                data.categoria_hasta_id = idPositivo('#ajuste_categoria_hasta_id');
            } else {
                data.articulo_desde_id = idPositivo('#ajuste_articulo_desde_id');
                data.articulo_hasta_id = idPositivo('#ajuste_articulo_hasta_id');
            }
            return data;
        }
        var ids = [];
        var selector = alcance() === 'categoria'
            ? '#ajuste-lista-codigos .categoria_id'
            : '#ajuste-lista-codigos .articulo_id';
        $(selector).each(function () {
            var id = parseInt($(this).val(), 10);
            if (id > 0 && ids.indexOf(id) < 0) {
                ids.push(id);
            }
        });
        if (alcance() === 'categoria') {
            data.categoria_ids = ids;
        } else {
            data.articulo_ids = ids;
        }
        Object.keys(data).forEach(function (clave) {
            if (data[clave] === '' || data[clave] === null) {
                delete data[clave];
            }
        });
        return data;
    }

    function camposPendientes() {
        var lista = [];
        $form.find('.ajuste-panel:not(.is-off) .tm-categoria-campo, .ajuste-panel:not(.is-off) .tm-articulo-campo, .tm-listaprecio-campo').each(function () {
            var $campo = $(this);
            var codigo = $.trim($campo.find('.codigocategoria, .codigoarticulo, .codigolistaprecio').first().val());
            var id = parseInt($campo.find('.categoria_id, .articulo_id, .listaprecio_id').first().val(), 10);
            if (codigo !== '' && !(id > 0)) {
                lista.push($campo);
            }
        });
        return lista;
    }

    function resolverCampo($campo, listo) {
        if ($campo.hasClass('tm-articulo-campo')) {
            resolverArticulo($campo, true, listo);
            return;
        }
        if ($campo.hasClass('tm-categoria-campo') && typeof resolverPorCodigoCategoria === 'function') {
            resolverPorCodigoCategoria($campo.find('.codigocategoria').val(), $campo, {
                silencioso: false,
                avanzar: false,
                mensajeNoEncontrada: form.getAttribute('data-categoria-no-encontrada') || '',
                onDone: function (data) {
                    listo(!!(data && data.id));
                }
            });
            return;
        }
        if ($campo.hasClass('tm-listaprecio-campo') && typeof resolverPorCodigoListaprecio === 'function') {
            resolverPorCodigoListaprecio($campo.find('.codigolistaprecio').val(), $campo, {
                notificar: false,
                silencioso: false,
                avanzar: false,
                onDone: function (data) {
                    listo(!!(data && data.id));
                }
            });
            return;
        }
        listo(false);
    }

    function resolverPendientes(listo) {
        var campos = camposPendientes();
        var indice = 0;
        function paso() {
            if (indice >= campos.length) {
                listo(true);
                return;
            }
            resolverCampo(campos[indice], function (ok) {
                if (!ok) {
                    listo(false);
                    return;
                }
                indice += 1;
                paso();
            });
        }
        paso();
    }

    function mensajeError(xhr) {
        if (xhr.responseJSON && xhr.responseJSON.message) {
            return xhr.responseJSON.message;
        }
        if (xhr.responseJSON && xhr.responseJSON.errors) {
            return Object.values(xhr.responseJSON.errors).flat().join(' ');
        }
        return 'No se pudo completar el ajuste de precios.';
    }

    function formatoMoneda(valor) {
        var n = parseFloat(valor);
        if (isNaN(n)) {
            return '';
        }
        return n.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function sincronizarFechas() {
        var fecha = $('#fecha_vigencia_toolbar').val();
        if (!fecha) {
            return;
        }
        var $ref = $('#ajuste_fecha_referencia');
        var $nueva = $('#ajuste_nueva_fechavigencia');
        if ($nueva.val() === '' || $nueva.val() === $ref.val() || $nueva.val() === referenciaVista) {
            $nueva.val(fecha);
        }
        $ref.val(fecha);
        referenciaVista = fecha;
    }

    function abrirModal() {
        sincronizarFechas();
        $modal.modal('show');
    }

    form.addEventListener('keydown', function (e) {
        var t = e.target;
        if (!t || !t.classList || !form.contains(t)) {
            return;
        }
        var esEnter = e.key === 'Enter' || e.which === 13;
        var esF1 = e.key === 'F1' || e.keyCode === 112;
        if (t.classList.contains('ajuste-pill') && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
            var pills = Array.prototype.slice.call(t.parentElement.querySelectorAll('.ajuste-pill'));
            var indice = pills.indexOf(t);
            var destino = e.key === 'ArrowRight' ? pills[indice + 1] : pills[indice - 1];
            if (!destino) {
                return;
            }
            e.preventDefault();
            activarPill(destino);
            destino.focus();
            return;
        }
        if (!esEnter && !esF1) {
            return;
        }
        if (t.disabled || (t.closest && t.closest('.is-off'))) {
            return;
        }
        if (t.classList.contains('ajuste-pill')) {
            if (!esEnter) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            var grupo = t.closest('[data-ajuste-pills]');
            if (grupo && grupo.getAttribute('data-ajuste-pills') === 'alcance') {
                var criterioPill = form.querySelector('[data-ajuste-pills="criterio"] .ajuste-pill.is-activa');
                if (criterioPill) {
                    criterioPill.focus();
                }
            } else {
                enfocarPrimerCodigo();
            }
            return;
        }
        if (t.classList.contains('codigocategoria')) {
            e.preventDefault();
            e.stopPropagation();
            if (esF1) {
                if (typeof abrirModalConsultaCategoriaDesdeInput === 'function') {
                    abrirModalConsultaCategoriaDesdeInput($(t));
                }
                return;
            }
            if (typeof resolverPorCodigoCategoria === 'function') {
                resolverPorCodigoCategoria(t.value, $(t).closest('.tm-categoria-campo'), {
                    silencioso: false,
                    avanzar: true,
                    mensajeNoEncontrada: form.getAttribute('data-categoria-no-encontrada') || ''
                });
            }
            return;
        }
        if (t.classList.contains('codigoarticulo')) {
            e.preventDefault();
            e.stopPropagation();
            var $campo = $(t).closest('.tm-articulo-campo');
            if (esF1) {
                window.__ajusteCampoArticulo = $campo;
                t.setAttribute('data-ajuste-abriendo', '1');
                var btn = $campo.find('.consultaarticulo').get(0);
                if (btn) {
                    btn.click();
                }
                return;
            }
            resolverArticulo($campo, true, function (ok) {
                if (ok) {
                    enfocarSiguiente(t);
                }
            });
        }
    }, true);

    $form.on('click', '.ajuste-pill', function () {
        activarPill(this);
        this.focus();
    });

    $('#btn-ajuste-agregar-codigo').on('click', function () {
        agregarFila(true);
    });

    $lista.on('click', '.ajuste-quitar-codigo', function () {
        var $fila = $(this).closest('.ajuste-codigo-fila');
        if ($lista.find('.ajuste-codigo-fila').length <= 1) {
            $fila.find('input').val('');
            $fila.find('.btn-link-editar-categoria, .btn-link-articulo').addClass('d-none').attr('href', '#');
        } else {
            $fila.remove();
        }
        cadenaCodigos();
        invalidarPreview();
    });

    $form.on('input change', 'input, select', function () {
        invalidarPreview();
    });

    function pedirPreview() {
        $btnAplicar.prop('disabled', true);
        $preview.addClass('d-none');
        mostrarEspera('Previsualizando…', 'Busca los precios vigentes de la selección.');
        $.ajax({
            url: previewUrl,
            method: 'POST',
            dataType: 'json',
            data: datos()
        }).done(function (data) {
            var listaTxt = data.listas_texto || data.listaprecio_nombre || 'Todas las listas';
            $resumen.empty();
            $resumen.append(document.createTextNode(data.seleccion_texto || ''));
            $resumen.append(document.createTextNode(' · ' + listaTxt));
            $resumen.append(document.createTextNode(' · Ajuste: ' + data.porcentaje + '%'));
            $resumen.append(document.createTextNode(' · Artículos facturables: ' + data.articulos_facturables));
            $resumen.append(document.createTextNode(' · Precios a actualizar: '));
            $resumen.append($('<strong>').text(String(data.precios_a_actualizar)));
            $body.empty();
            if (!data.muestra || data.muestra.length === 0) {
                $body.append($('<tr>').append(
                    $('<td>', { colspan: 5, class: 'text-center text-muted' }).text('No hay precios vigentes para los criterios indicados.')
                ));
            } else {
                data.muestra.forEach(function (fila) {
                    $body.append($('<tr>')
                        .append($('<td>').append($('<small>').text(fila.sku || '')))
                        .append($('<td>').append($('<small>').text(fila.descripcion || '')))
                        .append($('<td>').append($('<small>').text(fila.listaprecio_nombre || '')))
                        .append($('<td>', { class: 'text-right' }).append($('<small>').text(formatoMoneda(fila.precio_actual))))
                        .append($('<td>', { class: 'text-right' }).append($('<small>').text(formatoMoneda(fila.precio_nuevo))))
                    );
                });
            }
            if (data.precios_a_actualizar > (data.muestra || []).length) {
                $nota.text('Muestra de ' + data.muestra.length + ' registros. Se actualizarán ' + data.precios_a_actualizar + ' en total.');
            } else {
                $nota.text('');
            }
            $preview.removeClass('d-none');
            if (data.precios_a_actualizar > 0) {
                $btnAplicar.prop('disabled', false);
            }
        }).fail(function (xhr) {
            window.alert(mensajeError(xhr));
        }).always(function () {
            ocultarEspera();
        });
    }

    $form.on('submit', function (e) {
        e.preventDefault();
        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }
        resolverPendientes(function (ok) {
            if (ok) {
                pedirPreview();
            }
        });
    });

    $btnAplicar.on('click', function () {
        if ($btnAplicar.prop('disabled')) {
            return;
        }
        if (!window.confirm('¿Confirma registrar los nuevos precios con la vigencia indicada?')) {
            return;
        }
        resolverPendientes(function (ok) {
            if (!ok) {
                return;
            }
            enviarAplicacion();
        });
    });

    function enviarAplicacion() {
        mostrarEspera('Actualizando precios…', 'Puede demorar según la cantidad de artículos. No cierre la página.');
        $.ajax({
            url: aplicarUrl,
            method: 'POST',
            dataType: 'json',
            headers: { 'Accept': 'application/json' },
            data: datos()
        }).done(function (data) {
            if (data && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            ocultarEspera();
            window.alert((data && data.mensaje) || 'Precios actualizados.');
        }).fail(function (xhr) {
            ocultarEspera();
            window.alert(mensajeError(xhr));
        });
    }

    $('#btn-abrir-ajuste-precios').on('click', function (e) {
        e.preventDefault();
        abrirModal();
    });

    $modal.on('shown.bs.modal.ajuste', function () {
        var pill = form.querySelector('[data-ajuste-pills="alcance"] .ajuste-pill.is-activa');
        if (pill) {
            pill.focus();
        }
    });

    var tituloCategoriaOriginal = null;
    $('#consultacategoriaModal').on('show.bs.modal.ajusteCatTitulo', function () {
        if (typeof ptrCategoriaContext === 'undefined' || !ptrCategoriaContext || !ptrCategoriaContext.closest('#form-ajuste-precios').length) {
            return;
        }
        var titulo = document.getElementById('consultacategoriaModalLabel');
        var plural = form.getAttribute('data-categoria-plural');
        if (!titulo || !plural || titulo.textContent === plural) {
            return;
        }
        tituloCategoriaOriginal = titulo.textContent;
        titulo.textContent = plural;
    });

    $('#consultacategoriaModal').on('hidden.bs.modal.ajusteCat', function () {
        var titulo = document.getElementById('consultacategoriaModalLabel');
        if (titulo && tituloCategoriaOriginal !== null) {
            titulo.textContent = tituloCategoriaOriginal;
            tituloCategoriaOriginal = null;
        }
        if (typeof ptrCategoriaContext === 'undefined' || !ptrCategoriaContext || !ptrCategoriaContext.length) {
            return;
        }
        if (!ptrCategoriaContext.closest('#form-ajuste-precios').length) {
            return;
        }
        invalidarPreview();
        var id = ptrCategoriaContext.find('.categoria_id').val();
        var sig = ptrCategoriaContext.find('.codigocategoria').attr('data-siguiente');
        if (id && sig) {
            window.setTimeout(function () {
                var el = document.querySelector(sig);
                if (el) {
                    el.focus();
                }
            }, 0);
        }
    });

    $('#consultaarticuloModal').on('hidden.bs.modal.ajusteArt', function () {
        if (!articuloElegido) {
            return;
        }
        articuloElegido = false;
        var $campo = window.__ajusteCampoArticulo;
        if (!$campo || !$campo.length || !$campo.closest('#form-ajuste-precios').length) {
            return;
        }
        invalidarPreview();
        var sku = $campo.find('.codigoarticulo').get(0);
        window.setTimeout(function () {
            enfocarSiguiente(sku);
        }, 0);
    });

    $(document).on('click.ajusteArtElige', '.eligeconsultaarticulo', function () {
        if (window.__ajusteCampoArticulo && window.__ajusteCampoArticulo.closest('#form-ajuste-precios').length) {
            articuloElegido = true;
        }
    });

    $(document).on('mousedown.ajusteArtLupa', '#form-ajuste-precios .consultaarticulo', function () {
        var $campo = $(this).closest('.tm-articulo-campo');
        window.__ajusteCampoArticulo = $campo;
        $campo.find('.codigoarticulo').attr('data-ajuste-abriendo', '1');
    });

    $form.on('focusout', '.codigoarticulo', function () {
        var input = this;
        if (input.getAttribute('data-ajuste-abriendo') === '1') {
            input.removeAttribute('data-ajuste-abriendo');
            return;
        }
        var modalArt = document.getElementById('consultaarticuloModal');
        if (modalArt && modalArt.classList.contains('show')) {
            return;
        }
        resolverArticulo($(input).closest('.tm-articulo-campo'), false);
    });

    $('#consultalistaprecioModal').on('hidden.bs.modal.ajusteLista', function () {
        if (typeof ptrListaprecioContext === 'undefined' || !ptrListaprecioContext || !ptrListaprecioContext.length) {
            return;
        }
        if (!ptrListaprecioContext.closest('#form-ajuste-precios').length) {
            return;
        }
        invalidarPreview();
        var id = ptrListaprecioContext.find('.listaprecio_id').val();
        var sig = ptrListaprecioContext.find('.codigolistaprecio').attr('data-siguiente');
        if (id && sig) {
            window.setTimeout(function () {
                var el = document.querySelector(sig);
                if (el) {
                    el.focus();
                }
            }, 0);
        }
    });

    window.addEventListener('pageshow', ocultarEspera);
    aplicarModo();

    if ($modal.attr('data-abrir') === '1') {
        abrirModal();
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('abrir_ajuste_precios');
            window.history.replaceState({}, '', url.toString());
        }
    }
});
