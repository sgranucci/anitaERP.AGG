/**
 * Modal + campo consulta cliente congelado UIF.
 * Uso: activa_eventos_consultacliente_congelado_uif();
 * Callback opcional: window.onClienteCongeladoUifElegido = function(prefix, data) {}
 */
var ptrClienteCongeladoUifCampo = null;
var consultaclienteCongeladoUifModalAbriendo = false;

function csrfTokenClienteCongeladoUif() {
    return $('meta[name="csrf-token"]').attr('content')
        || $('input[name="_token"]').first().val()
        || '';
}

function buscar_datos_cliente_congelado_uif(consulta) {
    $.ajax({
        url: carpetaBase + '/uif/consultacliente_congelado_uif',
        type: 'POST',
        dataType: 'HTML',
        headers: {
            'X-CSRF-TOKEN': csrfTokenClienteCongeladoUif()
        },
        data: {
            consulta: consulta || '',
            _token: csrfTokenClienteCongeladoUif()
        }
    })
    .done(function (respuesta) {
        var resp = String(respuesta || '').replace(/\\/g, '');
        try {
            var parsed = JSON.parse(resp);
            resp = (parsed && parsed.data != null) ? parsed.data : resp;
        } catch (e) {
            // HTML crudo
        }
        $('#datoscliente_congelado_uif').html(resp || '');
    })
    .fail(function () {
        $('#datoscliente_congelado_uif').html(
            '<tr><td colspan="6" class="text-center text-danger">Error al consultar</td></tr>'
        );
    });
}

function campoClienteCongeladoUifPorPrefix(prefix) {
    var $wrap = $('#tm_cliente_congelado_uif_' + prefix);
    if (!$wrap.length) {
        $wrap = $('.tm-cliente-congelado-uif-campo[data-prefix="' + prefix + '"]').first();
    }
    return {
        wrap: $wrap,
        id: $wrap.find('.cliente_congelado_uif_id'),
        codigo: $wrap.find('.codigocliente_congelado_uif'),
        descripcion: $wrap.find('.nombrecliente_congelado_uif'),
        link: $wrap.find('.btn-link-editar-cliente-congelado-uif'),
        prefix: prefix
    };
}

function aplicarClienteCongeladoUifEnCampo(campo, data) {
    if (!campo || !data) {
        return;
    }
    campo.id.val(data.id);
    campo.codigo.val(data.id);
    campo.descripcion.val(data.nombre || '');
    if (campo.link && campo.link.length) {
        var url = carpetaBase + '/uif/cliente_congelado_uif/' + data.id
            + '/editar?origen=modal_consulta&vista=consulta';
        campo.link.attr('href', url).removeClass('d-none');
    }
    if (typeof window.onClienteCongeladoUifElegido === 'function') {
        window.onClienteCongeladoUifElegido(campo.prefix, data);
    }
}

function limpiarClienteCongeladoUifCampo(campo) {
    if (!campo) {
        return;
    }
    campo.id.val('');
    campo.codigo.val('');
    campo.descripcion.val('');
    if (campo.link && campo.link.length) {
        campo.link.attr('href', '#').addClass('d-none');
    }
    if (typeof window.onClienteCongeladoUifElegido === 'function') {
        window.onClienteCongeladoUifElegido(campo.prefix, null);
    }
}

function resolverClienteCongeladoUifPorId(campo, id, avisar) {
    if (!campo) {
        return;
    }
    id = String(id || '').trim();
    if (!id || !$.isNumeric(id)) {
        limpiarClienteCongeladoUifCampo(campo);
        return;
    }

    $.get(carpetaBase + '/uif/leeruncliente_congelado_uif/' + encodeURIComponent(id))
        .done(function (data) {
            if (data && data.id) {
                aplicarClienteCongeladoUifEnCampo(campo, data);
            } else {
                limpiarClienteCongeladoUifCampo(campo);
                if (avisar) {
                    setTimeout(function () {
                        alert('Cliente congelado UIF no encontrado.');
                    }, 0);
                }
            }
        })
        .fail(function () {
            limpiarClienteCongeladoUifCampo(campo);
            if (avisar) {
                setTimeout(function () {
                    alert('Cliente congelado UIF no encontrado.');
                }, 0);
            }
        });
}

function abrirModalConsultaClienteCongeladoUif(prefix) {
    ptrClienteCongeladoUifCampo = prefix
        ? campoClienteCongeladoUifPorPrefix(prefix)
        : null;
    consultaclienteCongeladoUifModalAbriendo = true;
    $('#consultacliente_congelado_uif').val('');
    $('#datoscliente_congelado_uif').html('');
    $('#consultacliente_congelado_uifModal').modal('show');
    buscar_datos_cliente_congelado_uif('');
    setTimeout(function () {
        consultaclienteCongeladoUifModalAbriendo = false;
    }, 400);
}

function activa_eventos_consultacliente_congelado_uif() {
    $(document)
        .off('click.consultacliente_congelado_uif', '.consultacliente_congelado_uif')
        .on('click.consultacliente_congelado_uif', '.consultacliente_congelado_uif', function (e) {
            e.preventDefault();
            var prefix = $(this).data('prefix')
                || $(this).closest('.tm-cliente-congelado-uif-campo').data('prefix')
                || '';
            abrirModalConsultaClienteCongeladoUif(prefix || 'cliente_congelado_uif');
        });

    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        window.ConsultaModalUx.activar({
            ns: 'cliente_congelado_uif',
            modalSelector: '#consultacliente_congelado_uifModal',
            buscadorSelector: '#consultacliente_congelado_uif',
            tbodySelector: '#datoscliente_congelado_uif',
            eligeSelector: '.eligeconsultacliente_congelado_uif',
            aceptaSelector: '#aceptaconsultacliente_congelado_uifModal',
            buscar: buscar_datos_cliente_congelado_uif,
            liveSearch: true,
        });
    }

    $(document)
        .off('click.eligeconsultacliente_congelado_uif', '.eligeconsultacliente_congelado_uif')
        .on('click.eligeconsultacliente_congelado_uif', '.eligeconsultacliente_congelado_uif', function (e) {
            e.preventDefault();
            var $tr = $(this).closest('tr');
            var id = $.trim($tr.find('.id').first().text());
            var nombre = $.trim($tr.find('.nombre').first().text());
            if (!id) {
                return;
            }
            $('#consultacliente_congelado_uifModal').modal('hide');

            if (ptrClienteCongeladoUifCampo && ptrClienteCongeladoUifCampo.wrap && ptrClienteCongeladoUifCampo.wrap.length) {
                aplicarClienteCongeladoUifEnCampo(ptrClienteCongeladoUifCampo, { id: id, nombre: nombre });
                return;
            }

            // Index / consulta rápida sin campo: abrir ABM en solapa.
            if (typeof window.onClienteCongeladoUifElegido === 'function') {
                window.onClienteCongeladoUifElegido(null, { id: id, nombre: nombre });
                return;
            }
            var url = carpetaBase + '/uif/cliente_congelado_uif/' + id
                + '/editar?origen=modal_consulta&vista=consulta';
            window.open(url, '_blank', 'noopener');
        });

    $(document)
        .off('keydown.consultacliente_congelado_uif_f1', '.codigocliente_congelado_uif')
        .on('keydown.consultacliente_congelado_uif_f1', '.codigocliente_congelado_uif', function (e) {
            if (e.which === 112) {
                e.preventDefault();
                $(this).closest('.tm-cliente-congelado-uif-campo').find('.consultacliente_congelado_uif').trigger('click');
                return;
            }
            if (e.which === 13) {
                e.preventDefault();
                var prefix = $(this).data('prefix')
                    || $(this).closest('.tm-cliente-congelado-uif-campo').data('prefix');
                var campo = campoClienteCongeladoUifPorPrefix(prefix);
                resolverClienteCongeladoUifPorId(campo, $(this).val(), true);
            }
        });

    $(document)
        .off('blur.consultacliente_congelado_uif', '.codigocliente_congelado_uif')
        .on('blur.consultacliente_congelado_uif', '.codigocliente_congelado_uif', function () {
            if (consultaclienteCongeladoUifModalAbriendo
                || $('#consultacliente_congelado_uifModal').hasClass('show')) {
                return;
            }
            var prefix = $(this).data('prefix')
                || $(this).closest('.tm-cliente-congelado-uif-campo').data('prefix');
            var campo = campoClienteCongeladoUifPorPrefix(prefix);
            var valor = $.trim($(this).val());
            if (!valor) {
                limpiarClienteCongeladoUifCampo(campo);
                return;
            }
            if (String(campo.id.val()) === valor && campo.descripcion.val()) {
                return;
            }
            resolverClienteCongeladoUifPorId(campo, valor, false);
        });

    $(document)
        .off('input.consultacliente_congelado_uif', '.codigocliente_congelado_uif')
        .on('input.consultacliente_congelado_uif', '.codigocliente_congelado_uif', function () {
            var prefix = $(this).data('prefix')
                || $(this).closest('.tm-cliente-congelado-uif-campo').data('prefix');
            var campo = campoClienteCongeladoUifPorPrefix(prefix);
            if (String(campo.id.val()) !== String($(this).val())) {
                campo.id.val('');
                campo.descripcion.val('');
                if (campo.link && campo.link.length) {
                    campo.link.addClass('d-none');
                }
            }
        });
}
