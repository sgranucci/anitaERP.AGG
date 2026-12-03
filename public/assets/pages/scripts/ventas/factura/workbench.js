/**
 * Diseñador de columnas del index de facturación (reordenar en modal + validar).
 */
(function ($) {
    'use strict';

    function reindexGrillaRows() {
        $('#lw-grilla-config-tbody tr.lw-grilla-fila').each(function (i) {
            var $tr = $(this);
            $tr.find('.lw-grilla-orden-num').text(i + 1);
            $tr.find('.lw-grilla-orden').val(i);
            $tr.find('input, select').each(function () {
                var name = $(this).attr('name');
                if (!name) {
                    return;
                }
                $(this).attr('name', name.replace(/grilla\[\d+]/, 'grilla[' + i + ']'));
            });
        });
    }

    $(function () {
        if (!$('#form-filtros-factura').length || !$('.lw-workbench').length) {
            return;
        }

        $(document).on('click', '.lw-grilla-up', function () {
            var $tr = $(this).closest('tr');
            var $prev = $tr.prev('tr');
            if ($prev.length) {
                $tr.insertBefore($prev);
                reindexGrillaRows();
            }
        });

        $(document).on('click', '.lw-grilla-down', function () {
            var $tr = $(this).closest('tr');
            var $next = $tr.next('tr');
            if ($next.length) {
                $tr.insertAfter($next);
                reindexGrillaRows();
            }
        });

        $('#form-lw-grilla-aplicar').on('submit', function () {
            reindexGrillaRows();
            var n = $('#lw-grilla-config-tbody input[type=checkbox][name*="[visible]"]:checked').length;
            if (n < 1) {
                alert('Deje al menos una columna visible.');
                return false;
            }
        });
    });
})(jQuery);
