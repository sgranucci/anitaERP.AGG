(function ($) {
    'use strict';

    function reindexFirmantes() {
        $('#tbody-firmantes-cmp tr.fila-firmante-cmp').each(function (idx) {
            $(this).find('input, select, button').each(function () {
                var $el = $(this);
                var name = $el.attr('name');
                if (name) {
                    $el.attr('name', name.replace(/firmantes\[\d+]/, 'firmantes[' + idx + ']'));
                }
            });
            var $orden = $(this).find('input[name*="[orden]"]');
            if ($orden.length && (!$orden.val() || $orden.val() === '0')) {
                $orden.val(idx + 1);
            }
        });
    }

    function activarConsultaUsuario() {
        if (typeof window.activa_eventos_consultausuario === 'function') {
            window.activa_eventos_consultausuario();
        }
    }

    $(function () {
        activarConsultaUsuario();

        $('#btn-agregar-firmante-cmp').on('click', function () {
            var tpl = document.getElementById('template-firmante-cmp');
            if (!tpl) {
                return;
            }
            var idx = $('#tbody-firmantes-cmp tr.fila-firmante-cmp').length;
            var html = tpl.innerHTML
                .replace(/__IDX__/g, String(idx))
                .replace(/__ORDEN__/g, String(idx + 1));
            $('#tbody-firmantes-cmp').append(html);
            reindexFirmantes();
            activarConsultaUsuario();
        });

        $('#tbody-firmantes-cmp').on('click', '.js-quitar-firmante-cmp', function () {
            var $rows = $('#tbody-firmantes-cmp tr.fila-firmante-cmp');
            if ($rows.length <= 1) {
                var $row = $rows.first();
                $row.find('.usuario_id_arbol').val('');
                $row.find('.usuario_codigo_arbol').val('');
                $row.find('.nombreusuario').val('');
                $row.find('select[name*="[activo]"]').val('1');
                return;
            }
            $(this).closest('tr').remove();
            reindexFirmantes();
        });
    });
})(jQuery);
