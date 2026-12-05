(function ($) {
    'use strict';

    function form() {
        return $('#form-filtros-compensacion');
    }

    function syncColumnasHidden() {
        var keys = [];
        $('#lw-grilla-config-tbody tr.lw-grilla-fila').each(function () {
            var $tr = $(this);
            if ($tr.find('input[type=checkbox][name*="[visible]"]').is(':checked')) {
                keys.push($tr.data('key'));
            }
        });
        $('#lw_columnas_csv').val(keys.join(','));
    }

    function reindexGrillaRows() {
        $('#lw-grilla-config-tbody tr.lw-grilla-fila').each(function (i) {
            var $tr = $(this);
            $tr.find('.lw-grilla-orden-num').text(i + 1);
            $tr.find('.lw-grilla-orden').val(i);
            $tr.find('input, select').each(function () {
                var name = $(this).attr('name');
                if (name) {
                    $(this).attr('name', name.replace(/grilla\[\d+]/, 'grilla[' + i + ']'));
                }
            });
        });
    }

    function cloneGrillaIntoVistaForm() {
        var $box = $('#lw-grilla-vista-clone').empty();
        $('#lw-grilla-config-tbody tr.lw-grilla-fila').each(function (i) {
            var $tr = $(this);
            var values = {
                key: $tr.data('key'),
                titulo: $tr.find('input[name*="[titulo]"]').val() || '',
                visible: $tr.find('input[type=checkbox][name*="[visible]"]').is(':checked') ? '1' : '0',
                ancho: $tr.find('input[name*="[ancho]"]').val() || '120',
                alinea: $tr.find('select[name*="[alinea]"]').val() || 'izquierda',
                orden: i
            };
            $.each(values, function (campo, valor) {
                $box.append($('<input type="hidden">').attr('name', 'grilla[' + i + '][' + campo + ']').val(valor));
            });
        });

        $('#form-lw-grilla-vista').find('[name^="qbe["], [name^="sort["], [name^="group["]').remove();
        if (typeof window.lwQbeReindex === 'function') {
            window.lwQbeReindex();
        }
        $('#lw-qbe-panel').find('input[name^="qbe["], select[name^="qbe["]').each(function () {
            var $el = $(this);
            var name = $el.attr('name');
            if (!name || name.indexOf('__g__') >= 0 || name.indexOf('__i__') >= 0 || $el.closest('template').length) {
                return;
            }
            if ($el.is(':checkbox') && !$el.prop('checked')) {
                return;
            }
            $box.append($('<input type="hidden">').attr('name', name).val($el.val() || ''));
        });
        if (typeof window.lwOrdenEnsureInForm === 'function') {
            window.lwOrdenEnsureInForm();
        }
        $('#lw-orden-criterios .lw-orden-chip').each(function (i) {
            $box.append($('<input type="hidden">').attr('name', 'sort[' + i + '][campo]').val($(this).find('.lw-orden-campo').val() || ''));
            $box.append($('<input type="hidden">').attr('name', 'sort[' + i + '][dir]').val($(this).find('.lw-orden-dir').val() || 'asc'));
        });
        if (typeof window.lwGroupCloneInto === 'function') {
            window.lwGroupCloneInto($box);
        }
    }

    function externosQuery() {
        var params = [];
        form().find('input[name="empresa_id"], input[name="empresa_todas"], input[name="filtro_estado"]').each(function () {
            if ($(this).val() !== '') {
                params.push(encodeURIComponent($(this).attr('name')) + '=' + encodeURIComponent($(this).val()));
            }
        });
        return params.length ? '&' + params.join('&') : '';
    }

    $(function () {
        if (!form().length || !$('.lw-workbench').length) {
            return;
        }

        $('#lw-search-rapida').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#filtro_busqueda_rapida').val('1');
                $('#filtro_modo').val('todos');
                $('#filtro_valor').val($(this).val());
                form().trigger('submit');
            }
        });
        $('#btn-lw-buscar-rapida').on('click', function () {
            $('#filtro_busqueda_rapida').val('1');
            $('#filtro_modo').val('todos');
            $('#filtro_valor').val($('#lw-search-rapida').val());
            form().trigger('submit');
        });
        $('#btn-lw-aplicar-qbe').on('click', function () {
            $('#filtro_modo').val('qbe');
            $('#filtro_busqueda_rapida').val('');
            $('#lw-aplicar-qbe').val('1');
        });
        $('#lw-qbe-panel').on('keydown', 'input, select', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#filtro_modo').val('qbe');
                $('#filtro_busqueda_rapida').val('');
                $('#lw-aplicar-qbe').val('1');
                form().trigger('submit');
            }
        });
        $('#lw-vista-select').on('change', function () {
            var base = $(this).data('base-url') || window.location.pathname;
            var id = $(this).val();
            window.location = base + (base.indexOf('?') >= 0 ? '&' : '?')
                + (id ? 'vista_id=' + encodeURIComponent(id) : 'vista_estandar=1')
                + externosQuery();
        });
        $(document).on('click', '.lw-grilla-up', function () {
            var $tr = $(this).closest('tr');
            if ($tr.prev('tr').length) {
                $tr.insertBefore($tr.prev('tr'));
                reindexGrillaRows();
            }
        });
        $(document).on('click', '.lw-grilla-down', function () {
            var $tr = $(this).closest('tr');
            if ($tr.next('tr').length) {
                $tr.insertAfter($tr.next('tr'));
                reindexGrillaRows();
            }
        });
        $('#form-lw-grilla-aplicar').on('submit', function () {
            reindexGrillaRows();
            if ($('#lw-grilla-config-tbody input[type=checkbox][name*="[visible]"]:checked').length < 1) {
                alert('Deje al menos una columna visible.');
                return false;
            }
        });
        $('#form-lw-grilla-vista').on('submit', function () {
            reindexGrillaRows();
            cloneGrillaIntoVistaForm();
            if ($('#lw-grilla-config-tbody input[type=checkbox][name*="[visible]"]:checked').length < 1) {
                alert('Deje al menos una columna visible antes de guardar la vista.');
                return false;
            }
        });
        $('#btn-lw-eliminar-vista-ref').on('click', function () {
            if (confirm('¿Eliminar esta vista?')) {
                $('#form-lw-eliminar-vista').trigger('submit');
            }
        });
        form().on('submit', function () {
            syncColumnasHidden();
            if (typeof window.lwOrdenEnsureInForm === 'function') {
                window.lwOrdenEnsureInForm();
            }
            if (typeof window.lwOrdenReindex === 'function') {
                window.lwOrdenReindex();
            }
            if (typeof window.lwGroupEnsureInForm === 'function') {
                window.lwGroupEnsureInForm();
            }
            if (typeof window.lwGroupBeforeSubmit === 'function') {
                window.lwGroupBeforeSubmit();
            }
            if (typeof window.lwQbeBeforeSubmit === 'function' && window.lwQbeBeforeSubmit() && $('#filtro_busqueda_rapida').val() !== '1') {
                $('#filtro_modo').val('qbe');
            }
        });

        if (typeof window.initListadoQbeGrupos === 'function') {
            window.initListadoQbeGrupos();
        }
        if (typeof window.initListadoOrden === 'function') {
            window.initListadoOrden();
        }
        if (typeof window.initListadoAgrupacion === 'function') {
            window.initListadoAgrupacion();
        }
        if (typeof window.initListadoDisenadorPreview === 'function') {
            window.initListadoDisenadorPreview();
        }
    });
})(jQuery);
