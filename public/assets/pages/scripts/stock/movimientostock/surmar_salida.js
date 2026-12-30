/**
 * Impresora de etiquetas de Movimientos Surmar (seteosalida por usuario):
 * muestra la elegida y envía las etiquetas a la Zebra desde el servidor.
 */
(function ($) {
    'use strict';

    var cfg = window.MS_SURMAR_SALIDA || {};
    var imprimiendo = false;
    var refrescarAlVolver = false;

    function refrescarNombre() {
        var $nombre = $('#ms-surmar-salida-nombre');
        if (!$nombre.length) {
            return;
        }
        $.ajax({ url: cfg.urlSalida, dataType: 'json', cache: false })
            .done(function (data) {
                var salida = data && data.salidas;
                $nombre.text((salida && salida.nombre) || 'Sin impresora seteada');
            })
            .fail(function () {
                $nombre.text('no se pudo consultar');
            });
    }

    /**
     * @param {number[]} ids
     * @param {function(boolean, string)} alTerminar
     * @param {number} [copias] Copias de cada etiqueta (1 a 10)
     */
    window.msSurmarImprimirEtiquetas = function (ids, alTerminar, copias) {
        if (imprimiendo) {
            return;
        }
        imprimiendo = true;
        $.ajax({
            url: cfg.urlImprimir,
            method: 'POST',
            dataType: 'json',
            data: { _token: cfg.token, ids: ids, copias: copias || 1 }
        }).done(function (resp) {
            if (typeof alTerminar === 'function') {
                alTerminar(!!(resp && resp.ok), (resp && resp.mensaje) || 'Respuesta inválida al imprimir.');
            }
        }).fail(function (xhr) {
            if (typeof alTerminar === 'function') {
                alTerminar(false, (xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo enviar a la impresora.');
            }
        }).always(function () {
            imprimiendo = false;
        });
    };

    $(function () {
        refrescarNombre();
        $('#ms-surmar-configura-salida').on('click', function () {
            refrescarAlVolver = true;
        });
        $(window).on('focus', function () {
            if (refrescarAlVolver) {
                refrescarNombre();
            }
        });
    });
})(jQuery);
