(function ($) {
    'use strict';

    var ptrCondicionventaId = $();
    var ptrCodigo = $();
    var ptrNombre = $();
    var modalAbriendo = false;

    function carpeta() {
        return (typeof carpetaBase !== 'undefined' && carpetaBase) ? carpetaBase : '';
    }

    function csrf() {
        return $('meta[name="csrf-token"]').attr('content')
            || $('input[name="_token"]').first().val()
            || '';
    }

    function apuntarDesde(el) {
        var $ctx = $(el).closest('.tm-condicionventa-campo');
        ptrCondicionventaId = $ctx.find('.condicionventa_id');
        ptrCodigo = $ctx.find('.codigocondicionventa');
        ptrNombre = $ctx.find('.nombrecondicionventa');
        return $ctx;
    }

    function aplicar(id, codigo, nombre, abreCobranza) {
        if (!ptrCondicionventaId.length) {
            return;
        }
        ptrCondicionventaId.val(id || '');
        ptrCondicionventaId.attr('data-abre-cobranza', abreCobranza ? '1' : '0');
        ptrCodigo.val(codigo || '');
        ptrNombre.val(nombre || '');
        var $link = ptrCondicionventaId.closest('.tm-condicionventa-campo').find('.btn-link-editar-condicionventa');
        if (id) {
            var base = carpeta() + '/ventas/condicionventa/' + id + '/editar?origen=modal_consulta&vista=consulta';
            $link.attr('href', base).removeClass('d-none');
        } else {
            $link.attr('href', '#').addClass('d-none');
        }
        ptrCondicionventaId.trigger('change');
    }

    function buscar(consulta) {
        $.ajax({
            url: carpeta() + '/ventas/condicionventa/consulta',
            type: 'POST',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': csrf() },
            data: { consulta: consulta || '', _token: csrf() },
        })
            .done(function (r) {
                $('#datoscondicionventa').html((r && r.data) || '');
            })
            .fail(function () {
                $('#datoscondicionventa').html('<tr><td colspan="5">Error al consultar condiciones de venta</td></tr>');
            });
    }

    function resolverPorCodigo(codigo) {
        if (modalAbriendo || $('#consultacondicionventaModal').hasClass('show')) {
            return;
        }
        codigo = String(codigo || '').trim();
        if (!codigo) {
            aplicar('', '', '', false);
            return;
        }
        $.get(carpeta() + '/ventas/condicionventa/leer-por-codigo/' + encodeURIComponent(codigo))
            .done(function (data) {
                if (data && data.id) {
                    aplicar(data.id, data.codigo || codigo, data.nombre || '', !!data.abre_cobranza);
                } else {
                    aplicar('', codigo, '', false);
                }
            })
            .fail(function () {
                aplicar('', codigo, '', false);
            });
    }

    window.aplicarCondicionventaCampos = function (id, codigo, nombre, abreCobranza) {
        var $campo = $('.tm-condicionventa-campo').first();
        if (!$campo.length) {
            return;
        }
        ptrCondicionventaId = $campo.find('.condicionventa_id');
        ptrCodigo = $campo.find('.codigocondicionventa');
        ptrNombre = $campo.find('.nombrecondicionventa');
        aplicar(id, codigo, nombre, abreCobranza);
    };

    window.activa_eventos_consultacondicionventa = function () {
        $(document)
            .off('click.consultaCondicionventa', '.consultacondicionventa')
            .on('click.consultaCondicionventa', '.consultacondicionventa', function (e) {
                e.preventDefault();
                modalAbriendo = true;
                apuntarDesde(this);
                $('#consultacondicionventa').val('');
                buscar('');
                $('#consultacondicionventaModal').modal('show');
            });

        $(document)
            .off('keydown.consultaCondicionventaF1', '.codigocondicionventa')
            .on('keydown.consultaCondicionventaF1', '.codigocondicionventa', function (e) {
                if (e.key === 'F1' || e.which === 112) {
                    e.preventDefault();
                    $(this).closest('.tm-condicionventa-campo').find('.consultacondicionventa').trigger('click');
                }
            });

        $(document)
            .off('blur.consultaCondicionventa', '.codigocondicionventa')
            .on('blur.consultaCondicionventa', '.codigocondicionventa', function () {
                apuntarDesde(this);
                resolverPorCodigo($(this).val());
            });

        $(document)
            .off('click.eligeCondicionventa', '.eligeconsultacondicionventa')
            .on('click.eligeCondicionventa', '.eligeconsultacondicionventa', function () {
                var $tr = $(this).closest('tr');
                aplicar(
                    $tr.data('id'),
                    $tr.data('codigo'),
                    $tr.data('nombre'),
                    String($tr.data('abre-cobranza')) === '1'
                );
                $('#consultacondicionventaModal').modal('hide');
            });

        $('#consultacondicionventa')
            .off('keyup.consultaCondicionventa')
            .on('keyup.consultaCondicionventa', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    var $first = $('#datoscondicionventa .eligeconsultacondicionventa').first();
                    if ($first.length) {
                        $first.trigger('click');
                    }
                    return;
                }
                buscar($(this).val());
            });

        $('#aceptaconsultacondicionventaModal')
            .off('click.aceptaCondicionventa')
            .on('click.aceptaCondicionventa', function () {
                $('#datoscondicionventa .eligeconsultacondicionventa').first().trigger('click');
            });

        $('#consultacondicionventaModal')
            .off('shown.bs.modal.condicionventa')
            .on('shown.bs.modal.condicionventa', function () {
                modalAbriendo = false;
                $('#consultacondicionventa').trigger('focus');
            })
            .off('hidden.bs.modal.condicionventa')
            .on('hidden.bs.modal.condicionventa', function () {
                modalAbriendo = false;
            });
    };

    $(function () {
        if (typeof window.activa_eventos_consultacondicionventa === 'function') {
            window.activa_eventos_consultacondicionventa();
        }
    });
})(jQuery);
