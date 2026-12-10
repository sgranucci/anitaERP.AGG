(function ($) {
    'use strict';

    if (typeof window.carpetaBase === 'undefined') {
        var __locCb = window.location.pathname || '';
        var __mCb = __locCb.match(/^(.*\/public)(?:\/|$)/);
        window.carpetaBase = __mCb ? __mCb[1] : '';
    }

    var clienteIdActivo = 0;
    var maxCantidad = 100;
    var ajaxImpresionActiva = null;
    var overlayTimer = null;
    var overlayId = 'cliente-etiqueta-imprimiendo-overlay';

    function mostrarError(msg) {
        $('#modalEtiquetaClienteBierzoError').removeClass('d-none').text(msg || 'Error al imprimir.');
    }

    function limpiarError() {
        $('#modalEtiquetaClienteBierzoError').addClass('d-none').text('');
    }

    function leerCantidad() {
        var raw = $.trim($('#modalEtiquetaClienteBierzoCantidad').val());
        if (raw === '' || !/^\d+$/.test(raw)) {
            return null;
        }
        return parseInt(raw, 10);
    }

    function toast(msg, type) {
        var t = type || 'info';
        if (window.toastr) {
            var opts =
                t === 'success'
                    ? { timeOut: 4500, progressBar: true }
                    : { timeOut: 9000, extendedTimeOut: 4000, closeButton: true, progressBar: true };
            toastr[t](msg, '', opts);
        } else {
            alert(msg);
        }
    }

    function mostrarOverlay(titulo) {
        var $ov = $('#' + overlayId);
        if (!$ov.length) {
            return;
        }
        $('#cliente-etiqueta-imprimiendo-titulo').text(titulo || 'Imprimiendo etiqueta…');
        $ov.removeClass('d-none').css('display', 'flex').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
    }

    function ocultarOverlay() {
        if (overlayTimer) {
            clearInterval(overlayTimer);
            overlayTimer = null;
        }
        var $ov = $('#' + overlayId);
        if ($ov.length) {
            $ov.addClass('d-none').css('display', '').attr('aria-hidden', 'true');
        }
        $('body').css('overflow', '');
    }

    function iniciarOverlayAnimado() {
        ocultarOverlay();
        var mensajes = [
            'Imprimiendo etiqueta…',
            'Armando EPL…',
            'Enviando a la impresora…',
            'Espere un momento…',
        ];
        var idx = 0;
        mostrarOverlay(mensajes[0]);
        overlayTimer = setInterval(function () {
            idx = (idx + 1) % mensajes.length;
            $('#cliente-etiqueta-imprimiendo-titulo').text(mensajes[idx]);
        }, 2200);
    }

    function urlImprimir(clienteId, cantidad, villa) {
        return (
            carpetaBase +
            '/ventas/cliente/' +
            encodeURIComponent(clienteId) +
            '/etiqueta?cantidad=' +
            encodeURIComponent(cantidad) +
            '&villa=' +
            encodeURIComponent(villa)
        );
    }

    $(document).on('click', '.btn-imprimir-etiqueta-cliente-bierzo', function () {
        clienteIdActivo = parseInt($(this).data('cliente-id'), 10) || 0;
        var codigo = $(this).data('cliente-codigo') || '';
        var nombre = $(this).data('cliente-nombre') || '';
        var fuerzaVilla = String($(this).data('fuerza-villa') || '0') === '1';
        maxCantidad =
            parseInt($(this).data('max-cantidad'), 10) ||
            parseInt($('#modalEtiquetaClienteBierzoCantidad').attr('max'), 10) ||
            100;

        var subtitulo = codigo;
        if (nombre) {
            subtitulo += ' — ' + nombre;
        }
        $('#modalEtiquetaClienteBierzoSubtitulo').text(subtitulo);
        $('#modalEtiquetaClienteBierzoCantidad').val('1').attr('max', maxCantidad);
        $('#modalEtiquetaClienteBierzoVilla').val('1');

        if (fuerzaVilla) {
            $('#modalEtiquetaClienteBierzoVilla').prop('disabled', true).val('1');
            $('#modalEtiquetaClienteBierzoVillaAyuda').text(
                'Este cliente usa SENASA especial; Villafranca queda en Bierzo solo (como Anita).'
            );
        } else {
            $('#modalEtiquetaClienteBierzoVilla').prop('disabled', false);
            $('#modalEtiquetaClienteBierzoVillaAyuda').text(
                'Define qué números SENASA se imprimen (solo en el modelo grande).'
            );
        }

        limpiarError();
        $('#modalEtiquetaClienteBierzo').modal('show');
        setTimeout(function () {
            $('#modalEtiquetaClienteBierzoCantidad').trigger('focus').select();
        }, 300);
    });

    $('#modalEtiquetaClienteBierzoCantidad').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#modalEtiquetaClienteBierzoImprimir').trigger('click');
        }
    });

    $('#modalEtiquetaClienteBierzoImprimir').on('click', function () {
        var cantidad = leerCantidad();
        if (cantidad === null || cantidad < 1) {
            mostrarError('Indique una cantidad válida (entero mayor o igual a 1).');
            return;
        }
        if (cantidad > maxCantidad) {
            mostrarError('La cantidad máxima por impresión es ' + maxCantidad + ' etiquetas.');
            return;
        }
        if (!clienteIdActivo) {
            mostrarError('Cliente inválido.');
            return;
        }

        var villa = parseInt($('#modalEtiquetaClienteBierzoVilla').val(), 10) || 1;
        limpiarError();
        $('#modalEtiquetaClienteBierzo').modal('hide');

        if (ajaxImpresionActiva) {
            ajaxImpresionActiva.abort();
        }

        iniciarOverlayAnimado();
        ajaxImpresionActiva = $.ajax({
            url: urlImprimir(clienteIdActivo, cantidad, villa),
            method: 'GET',
            dataType: 'json',
            timeout: 90000,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
        })
            .always(function () {
                ajaxImpresionActiva = null;
                ocultarOverlay();
            })
            .done(function (data) {
                if (data && data.ok) {
                    toast(data.mensaje || 'Etiqueta impresa con éxito.', 'success');
                    return;
                }
                var err =
                    data && data.errores && data.errores.length
                        ? data.errores.join(' ')
                        : (data && data.mensaje) || 'No se pudo imprimir la etiqueta.';
                toast(err, 'warning');
            })
            .fail(function (xhr, textStatus) {
                if (textStatus === 'abort') {
                    return;
                }
                var msg = 'No se pudo imprimir la etiqueta.';
                if (textStatus === 'timeout') {
                    msg =
                        'La impresión tardó demasiado. Verifique si la etiqueta salió en la impresora.';
                } else if (xhr.responseJSON) {
                    if (xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                        msg = xhr.responseJSON.errores.join(' ');
                    } else if (xhr.responseJSON.mensaje) {
                        msg = xhr.responseJSON.mensaje;
                    }
                }
                toast(msg, 'warning');
            });
    });

    window.addEventListener('pageshow', ocultarOverlay);
})(jQuery);
