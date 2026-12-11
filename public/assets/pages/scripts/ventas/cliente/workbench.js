(function ($) {
    'use strict';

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
                if (!name) {
                    return;
                }
                $(this).attr('name', name.replace(/grilla\[\d+]/, 'grilla[' + i + ']'));
            });
        });
    }

    function cloneGrillaIntoVistaForm() {
        var $box = $('#lw-grilla-vista-clone').empty();
        $('#lw-grilla-config-tbody tr.lw-grilla-fila').each(function (i) {
            var $tr = $(this);
            var key = $tr.data('key');
            var titulo = $tr.find('input[name*="[titulo]"]').val() || '';
            var visible = $tr.find('input[type=checkbox][name*="[visible]"]').is(':checked') ? '1' : '0';
            var ancho = $tr.find('input[name*="[ancho]"]').val() || '120';
            var alinea = $tr.find('select[name*="[alinea]"]').val() || 'izquierda';
            $box.append('<input type="hidden" name="grilla[' + i + '][key]" value="' + $('<div/>').text(key).html() + '">');
            $box.append('<input type="hidden" name="grilla[' + i + '][titulo]" value="' + $('<div/>').text(titulo).html() + '">');
            $box.append('<input type="hidden" name="grilla[' + i + '][visible]" value="' + visible + '">');
            $box.append('<input type="hidden" name="grilla[' + i + '][ancho]" value="' + ancho + '">');
            $box.append('<input type="hidden" name="grilla[' + i + '][alinea]" value="' + alinea + '">');
            $box.append('<input type="hidden" name="grilla[' + i + '][orden]" value="' + i + '">');
        });
        // Reemplazar sort del request anterior por el panel actual (filtros + orden en la vista).
        $('#form-lw-grilla-vista').find('input[name^="sort["]').remove();
        var si = 0;
        $('#lw-orden-criterios .lw-orden-chip').each(function () {
            var campo = $(this).find('.lw-orden-campo').val() || '';
            var dir = $(this).find('.lw-orden-dir').val() || 'asc';
            if (!campo) {
                return;
            }
            $box.append('<input type="hidden" name="sort[' + si + '][campo]" value="' + $('<div/>').text(campo).html() + '">');
            $box.append('<input type="hidden" name="sort[' + si + '][dir]" value="' + $('<div/>').text(dir).html() + '">');
            si++;
        });
        // QBE actual del panel (grupos), no los hiddens stale de filtrosHidden.
        $('#form-lw-grilla-vista').find('[name^="qbe["]').remove();
        if (typeof window.lwQbeReindex === 'function') {
            window.lwQbeReindex();
        }
        $('#lw-qbe-panel').find('input[name^="qbe["], select[name^="qbe["]').each(function () {
            var $el = $(this);
            var name = $el.attr('name');
            if (!name || name.indexOf('__g__') >= 0 || name.indexOf('__i__') >= 0) {
                return;
            }
            if ($el.closest('template').length) {
                return;
            }
            if ($el.is(':checkbox') && !$el.prop('checked')) {
                return;
            }
            var val = $el.val();
            if (val === null || typeof val === 'undefined') {
                val = '';
            }
            $box.append($('<input type="hidden">').attr('name', name).val(val));
        });
        if (typeof window.lwGroupCloneInto === 'function') {
            window.lwGroupCloneInto($box);
        }
    }

    $(function () {
        if (!$('#form-filtros-cliente').length || !$('.lw-workbench').length) {
            return;
        }

        var debounceNombre = null;
        var ultimoNombreEnviado = String($('#filtro_nombre').val() || '');
        var fetchNombreAbort = null;
        var fetchNombreSeq = 0;

        function enfocarFiltroNombreAnita() {
            var $input = $('#filtro_nombre');
            if (!$input.length) {
                return;
            }
            $input.trigger('focus');
            var el = $input.get(0);
            if (el && typeof el.setSelectionRange === 'function') {
                var len = String($input.val() || '').length;
                try {
                    el.setSelectionRange(len, len);
                } catch (err) {
                    // ignore
                }
            }
        }

        function urlFiltroNombreAnita() {
            var $form = $('#form-filtros-cliente');
            // No mezclar con la búsqueda rápida genérica.
            $('#filtro_busqueda_rapida').val('');
            if (($('#filtro_modo').val() || '') === 'todos' && !$('#lw-search-rapida').val()) {
                $('#filtro_valor').val('');
            }
            syncColumnasHidden();
            var action = $form.attr('action') || window.location.pathname;
            var params = $form.serialize();
            return action + (action.indexOf('?') >= 0 ? '&' : '?') + params;
        }

        function reemplazarNodoDesdeDoc(doc, selector) {
            var nuevo = doc.querySelector(selector);
            var actual = document.querySelector(selector);
            if (nuevo && actual) {
                actual.innerHTML = nuevo.innerHTML;
                return;
            }
            if (!nuevo && actual) {
                actual.innerHTML = '';
                return;
            }
            if (nuevo && !actual) {
                var form = document.querySelector('#form-filtros-cliente');
                if (form) {
                    form.appendChild(document.importNode(nuevo, true));
                }
            }
        }

        function aplicarHtmlListadoCliente(html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var nuevaTabla = doc.querySelector('#tabla-paginada');
            var tablaActual = document.querySelector('#tabla-paginada');
            if (nuevaTabla && tablaActual) {
                var nuevoBody = nuevaTabla.querySelector('tbody');
                var bodyActual = tablaActual.querySelector('tbody');
                if (nuevoBody && bodyActual) {
                    bodyActual.innerHTML = nuevoBody.innerHTML;
                }
            }
            var nuevaPag = doc.querySelector('#cliente-listado-paginacion');
            var pagActual = document.querySelector('#cliente-listado-paginacion');
            if (nuevaPag && pagActual) {
                pagActual.innerHTML = nuevaPag.innerHTML;
            }
            // Limpiar filtros / Orden estándar: viven en el toolbar y hay que sincronizarlos.
            reemplazarNodoDesdeDoc(doc, '#lw-acciones-filtro-dinamicas');
            reemplazarNodoDesdeDoc(doc, '#lw-chips-cliente');
            // Si la respuesta no trae chips, sacar el bloque viejo.
            if (!doc.querySelector('#lw-chips-cliente')) {
                var chipsViejos = document.querySelector('#lw-chips-cliente');
                if (chipsViejos) {
                    chipsViejos.remove();
                }
            }
        }

        function enviarFiltroNombreAnita() {
            var $input = $('#filtro_nombre');
            if (!$input.length) {
                return;
            }
            var valor = String($input.val() || '');
            if (valor === ultimoNombreEnviado) {
                return;
            }
            ultimoNombreEnviado = valor;

            var url = urlFiltroNombreAnita();
            if (fetchNombreAbort) {
                try {
                    fetchNombreAbort.abort();
                } catch (err) {
                    // ignore
                }
            }
            var seq = ++fetchNombreSeq;
            var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            fetchNombreAbort = controller;
            $input.addClass('lw-filtro-nombre-cargando');

            fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html'
                },
                signal: controller ? controller.signal : undefined
            }).then(function (resp) {
                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }
                return resp.text();
            }).then(function (html) {
                if (seq !== fetchNombreSeq) {
                    return;
                }
                aplicarHtmlListadoCliente(html);
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', url);
                }
            }).catch(function (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                // Fallback: navegación completa si el fetch falla.
                window.location.href = url;
            }).finally(function () {
                if (seq === fetchNombreSeq) {
                    $input.removeClass('lw-filtro-nombre-cargando');
                    enfocarFiltroNombreAnita();
                }
            });
        }

        $('#filtro_codigo').on('keydown', function (e) {
            if (e.key !== 'Enter') {
                return;
            }
            e.preventDefault();
            syncColumnasHidden();
            $('#form-filtros-cliente').trigger('submit');
        });

        // Anita: tipeo en vivo sin recargar la página (fetch + AbortController).
        $('#filtro_nombre').on('input', function () {
            clearTimeout(debounceNombre);
            debounceNombre = setTimeout(enviarFiltroNombreAnita, 420);
        }).on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(debounceNombre);
                enviarFiltroNombreAnita();
                return;
            }
            if (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112) {
                e.preventDefault();
            }
        });

        // F1 en el index enfoca el box de consulta por nombre (estilo Anita).
        $(document).on('keydown.clienteIndexF1', function (e) {
            if (!(e.key === 'F1' || e.code === 'F1' || e.keyCode === 112)) {
                return;
            }
            if ($(e.target).closest('.modal').length) {
                return;
            }
            e.preventDefault();
            enfocarFiltroNombreAnita();
        });

        if ($('#filtro_nombre').length && String($('#filtro_nombre').val() || '') !== '') {
            enfocarFiltroNombreAnita();
        }

        $('#lw-search-rapida').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#filtro_busqueda_rapida').val('1');
                $('#filtro_modo').val('todos');
                $('#filtro_valor').val($(this).val());
                syncColumnasHidden();
                $('#form-filtros-cliente').trigger('submit');
            }
        });

        $('#btn-lw-buscar-rapida').on('click', function () {
            $('#filtro_busqueda_rapida').val('1');
            $('#filtro_modo').val('todos');
            $('#filtro_valor').val($('#lw-search-rapida').val());
            syncColumnasHidden();
            $('#form-filtros-cliente').trigger('submit');
        });

        $('#btn-lw-aplicar-qbe').on('click', function () {
            $('#filtro_modo').val('qbe');
            $('#filtro_busqueda_rapida').val('');
            $('#lw-aplicar-qbe').val('1');
            syncColumnasHidden();
        });

        $('#lw-qbe-panel').on('keydown', 'input, select', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#filtro_modo').val('qbe');
                $('#filtro_busqueda_rapida').val('');
                $('#lw-aplicar-qbe').val('1');
                syncColumnasHidden();
                $('#form-filtros-cliente').trigger('submit');
            }
        });

        $('#lw-vista-select').on('change', function () {
            var id = $(this).val();
            var base = $(this).data('base-url') || window.location.pathname;
            if (!id) {
                // Forzar Vista estándar (no re-aplicar la vista marcada como default).
                window.location = base + (base.indexOf('?') >= 0 ? '&' : '?') + 'vista_estandar=1';
                return;
            }
            window.location = base + (base.indexOf('?') >= 0 ? '&' : '?') + 'vista_id=' + encodeURIComponent(id);
        });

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
            syncColumnasHidden();
            var n = $('#lw-grilla-config-tbody input[type=checkbox][name*="[visible]"]:checked').length;
            if (n < 1) {
                alert('Deje al menos una columna visible.');
                return false;
            }
        });

        $('#form-lw-grilla-vista').on('submit', function () {
            if (typeof window.lwOrdenEnsureInForm === 'function') {
                window.lwOrdenEnsureInForm();
            }
            reindexGrillaRows();
            cloneGrillaIntoVistaForm();
            var n = $('#lw-grilla-config-tbody input[type=checkbox][name*="[visible]"]:checked').length;
            if (n < 1) {
                alert('Deje al menos una columna visible antes de guardar la vista.');
                return false;
            }
        });

        $('#btn-lw-eliminar-vista-ref').on('click', function () {
            if (confirm('¿Eliminar esta vista?')) {
                $('#form-lw-eliminar-vista').trigger('submit');
            }
        });

        $('#form-filtros-cliente').on('submit', function () {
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
            var hay = typeof window.lwQbeBeforeSubmit === 'function'
                ? window.lwQbeBeforeSubmit()
                : false;
            if (hay && $('#filtro_busqueda_rapida').val() !== '1') {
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
