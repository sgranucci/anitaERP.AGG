(function ($) {
    'use strict';

    var cargado = false;

    function token() {
        return $('#form-general input[name="_token"]').val() || $('meta[name="csrf-token"]').attr('content') || '';
    }

    function host() {
        return $('#host-set-conceptos');
    }

    function pintar(resp) {
        if (resp && resp.html) {
            var $p = host().find('#set-conceptos-panel');
            if ($p.length) {
                $p.replaceWith(resp.html);
            } else {
                host().html(resp.html);
            }
        }
        if (resp && resp.mensaje) {
            var $box = $('<div class="alert alert-success alert-dismissible py-1 px-2 small">' + resp.mensaje +
                '<button type="button" class="close" data-dismiss="alert">&times;</button></div>');
            host().prepend($box);
            setTimeout(function () { $box.alert('close'); }, 3000);
        }
    }

    function cargar() {
        var url = host().data('url');
        if (!url) return;
        $.get(url).done(function (resp) {
            host().html(resp.html || '');
        }).fail(function () {
            host().html('<div class="alert alert-danger">No se pudo cargar el set de conceptos.</div>');
        });
    }

    $(document).on('shown.bs.tab', 'a[href="#tab-bases"]', function () {
        if (!cargado) {
            cargado = true;
            cargar();
        }
    });

    $(document).on('change', '#sin-grupo-esperar', function () {
        var url = $('#sin-grupo-modo-box').data('url');
        if (!url) return;
        var modo = $(this).is(':checked') ? 'novedades' : 'elegibilidad';
        $.post(url, { _token: token(), sin_grupo_modo: modo }).done(pintar)
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar el modo';
                alert(msg);
            });
    });

    function alertarError(xhr, porDefecto) {
        var msg = (xhr.responseJSON && xhr.responseJSON.mensaje) ||
            (xhr.responseJSON && xhr.responseJSON.message) || porDefecto;
        alert(msg);
    }

    $(document).on('submit', '#form-empleado-agregar-grupo', function (e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({ name: '_token', value: token() });
        $.post($(this).data('url'), data).done(pintar)
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.mensaje) ||
                    (xhr.responseJSON && xhr.responseJSON.message) || 'Error al agregar grupo';
                if (xhr.responseJSON && xhr.responseJSON.html) {
                    pintar(xhr.responseJSON);
                }
                alert(msg);
            });
    });

    $(document).on('click', '.btn-del-grupo-concepto', function () {
        if (!confirm('¿Quitar este grupo del legajo?')) return;
        $.ajax({
            url: $(this).data('url'),
            method: 'POST',
            data: { _token: token(), _method: 'DELETE' }
        }).done(pintar).fail(function (xhr) {
            alertarError(xhr, 'No se pudo quitar el grupo');
        });
    });

    $(document).on('click', '.btn-edit-grupo-concepto', function () {
        var $btn = $(this);
        var $td = $btn.closest('tr').find('td.celda-grupo');
        var actual = String($btn.data('grupo'));
        var $sel = $('#tpl-grupo-cambio').clone().removeAttr('id').removeClass('d-none')
            .addClass('form-control form-control-sm mb-1');
        $sel.find('option[data-asignado="1"]').not('[value="' + actual + '"]').remove();
        $sel.val(actual);
        $td.data('original', $td.html());
        $td.empty().append($sel).append(
            $('<div class="text-nowrap"></div>')
                .append($('<button type="button" class="btn btn-success btn-sm mr-1 btn-guardar-cambio-grupo"><i class="fa fa-check"></i> Guardar</button>')
                    .data('url', $btn.data('url')))
                .append('<button type="button" class="btn btn-secondary btn-sm btn-cancelar-cambio-grupo">Cancelar</button>')
        );
    });

    $(document).on('click', '.btn-cancelar-cambio-grupo', function () {
        var $td = $(this).closest('td');
        $td.html($td.data('original'));
    });

    $(document).on('click', '.btn-guardar-cambio-grupo', function () {
        var $btn = $(this);
        var val = $btn.closest('td').find('select').val();
        if (!val) return;
        $.ajax({
            url: $btn.data('url'),
            method: 'POST',
            data: { _token: token(), _method: 'PUT', grupo_concepto_id: val }
        }).done(pintar).fail(function (xhr) {
            alertarError(xhr, 'No se pudo cambiar el grupo');
        });
    });

    $(document).on('submit', '#form-empleado-concepto-explicito', function (e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({ name: '_token', value: token() });
        $.post($(this).data('url'), data).done(function (resp) {
            pintar(resp);
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Error al guardar';
            if (xhr.responseJSON && xhr.responseJSON.errors) {
                msg = Object.values(xhr.responseJSON.errors).flat().join(' ');
            }
            alert(msg);
        });
    });

    $(document).on('click', '.btn-del-explicito', function () {
        if (!confirm('¿Quitar esta asignación?')) return;
        $.ajax({
            url: $(this).data('url'),
            method: 'POST',
            data: { _token: token(), _method: 'DELETE' }
        }).done(pintar).fail(function (xhr) {
            alertarError(xhr, 'No se pudo quitar la asignación');
        });
    });
})(jQuery);
