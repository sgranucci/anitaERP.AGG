var ptrDescuento_id;
var ptrCodigoDescuento_id;
var ptrNombreDescuento;

function mostrarPanelClienteInternoDescuento(visible) {
    var panel = document.getElementById('panel-cliente-descuento');
    if (panel) {
        panel.classList.toggle('d-none', !visible);
    }
}

function aplicarClienteInternoDescuentoEnPantalla(cli) {
    $('#cliente_descuento_id').val(cli && cli.id ? cli.id : '');
    $('#codigocliente_descuento').val(cli && cli.codigo != null ? String(cli.codigo) : '');
    $('#nombrecliente_descuento').val(cli ? cli.nombre || '' : '');
    if (typeof window.gastroOnClienteInternoDescuentoElegido === 'function') {
        window.gastroOnClienteInternoDescuentoElegido(cli || null);
    }
}

/** @deprecated use aplicarClienteInternoDescuentoEnPantalla */
function aplicarClienteDescuentoEnPantalla(data) {
    var cli = data && data.cliente ? data.cliente : data;
    aplicarClienteInternoDescuentoEnPantalla(cli && cli.id ? cli : null);
}

function pintarDescuentoEnPantalla(data) {
    if (!data || !data.id) {
        $('#descuento_gastronomia_id').val('');
        $('#nombredescuento').val('');
        $('#codigodescuento').val('');
        aplicarClienteInternoDescuentoEnPantalla(null);
        mostrarPanelClienteInternoDescuento(false);
        return;
    }
    $('#descuento_gastronomia_id').val(data.id);
    $('#nombredescuento').val(data.nombre || '');
    $('#codigodescuento').val(data.codigo != null ? String(data.codigo) : '');
    mostrarPanelClienteInternoDescuento(true);
    var cliActual = ($('#cliente_descuento_id').val() || '').trim();
    if (!cliActual && data.cliente && data.cliente.id) {
        aplicarClienteInternoDescuentoEnPantalla(data.cliente);
    }
}

function buscar_datos_descuento(consulta) {
    $.ajax({
        url: carpetaBase + '/ventas/descuento-gastronomia/consultadescuento',
        type: 'POST',
        dataType: 'HTML',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
        },
        data: {
            consulta: consulta || '',
        },
    })
        .done(function (respuesta) {
            var html = '';
            if (typeof respuesta === 'string') {
                try {
                    html = JSON.parse(respuesta).data || '';
                } catch (e) {
                    html = respuesta.replace(/\\/g, '');
                }
            } else if (respuesta && typeof respuesta.data === 'string') {
                html = respuesta.data;
            }
            $('#datosdescuento').html(html);
        })
        .fail(function () {
            console.log('error consulta descuento');
        });
}

$('input').keydown(function (e) {
    var keyCode = e.which;
    if (keyCode == 13) {
        e.preventDefault();
        return false;
    }
});

function activa_eventos_consultadescuento() {
    $('.consultadescuento').off('click.consultaDescuento').on('click.consultaDescuento', function () {
        var $btn = $(this);
        var $ctx = $btn.closest('tr, .gc-campo-consulta, .gastro-campo-consulta, .form-group, .tm-descuento-campo');
        ptrDescuento_id = $ctx.find('.descuento_gastronomia_id').first();
        if (!ptrDescuento_id.length) {
            ptrDescuento_id = $('#descuento_gastronomia_id');
        }
        ptrCodigoDescuento_id = $ctx.find('.codigodescuento').first();
        if (!ptrCodigoDescuento_id.length) {
            ptrCodigoDescuento_id = $('#codigodescuento');
        }
        ptrNombreDescuento = $ctx.find('.nombredescuento').first();
        if (!ptrNombreDescuento.length) {
            ptrNombreDescuento = $('#nombredescuento');
        }

        $('#consultadescuentoModal').modal('show');
    });

    // Carga el listado al abrir; foco, Enter, Acepta, click fila y live search: ConsultaModalUx.
    $('#consultadescuentoModal').off('shown.bs.modal.consultaDescuentoGastro').on('shown.bs.modal.consultaDescuentoGastro', function () {
        buscar_datos_descuento($('#consultadescuento').val());
    });

    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        window.ConsultaModalUx.activar({
            ns: 'descuento_gastronomia',
            modalSelector: '#consultadescuentoModal',
            buscadorSelector: '#consultadescuento',
            tbodySelector: '#datosdescuento',
            eligeSelector: '.eligeconsultadescuento',
            aceptaSelector: '#aceptaconsultadescuentoModal',
            buscar: buscar_datos_descuento,
            liveSearch: true,
        });
    }

    $(document).on('click', '.eligeconsultadescuento', function () {
        var seleccion = $(this).parents('tr').find('.id').html();
        var nombre = $(this).parents('tr').find('.nombre').html();
        var codigo = $(this).parents('tr').find('.codigo').html();
        var clienteTxt = $(this).parents('tr').find('.cliente_descuento').html() || '';

        if (ptrDescuento_id && ptrDescuento_id.length) {
            ptrDescuento_id.val(seleccion);
        }
        if (ptrCodigoDescuento_id && ptrCodigoDescuento_id.length) {
            ptrCodigoDescuento_id.val(codigo);
        }
        if (ptrNombreDescuento && ptrNombreDescuento.length) {
            ptrNombreDescuento.val(nombre);
        }

        $('#descuento_gastronomia_id').val(seleccion);
        $('#nombredescuento').val(nombre);
        $('#codigodescuento').val(codigo);

        leerDescuentoPorCodigo(codigo, null, true);
        $('#consultadescuentoModal').modal('hide');
    });

    $('#codigodescuento').on('change', function (event) {
        event.preventDefault();
        leerDescuentoPorCodigo($('#codigodescuento').val(), null);
    });

    $('.codigodescuento').on('change', function (event) {
        event.preventDefault();
        leerDescuentoPorCodigo($(this).val(), $(this));
    });
}

function leerDescuentoPorCodigo(codigo, ptrrenglon, silencioso) {
    var cod = (codigo || '').trim();
    if (!cod) {
        pintarDescuentoEnPantalla(null);
        return;
    }

    var url_res = carpetaBase + '/ventas/descuento-gastronomia/leer/' + encodeURIComponent(cod);

    if (ptrrenglon) {
        $(ptrrenglon).parents('tr').find('.descuento_gastronomia_id').val('');
        $(ptrrenglon).parents('tr').find('.codigodescuento').val('');
        $(ptrrenglon).parents('tr').find('.nombredescuento').val('');
    } else {
        $('#descuento_gastronomia_id').val('');
        $('#nombredescuento').val('');
    }
    mostrarPanelClienteInternoDescuento(false);
    aplicarClienteInternoDescuentoEnPantalla(null);

    $.get(url_res, function (data) {
        if (!data || !data.id) {
            if (!silencioso) {
                pintarDescuentoEnPantalla(null);
            }
            return;
        }
        if (ptrrenglon) {
            $(ptrrenglon).parents('tr').find('.descuento_gastronomia_id').val(data.id);
            $(ptrrenglon).parents('tr').find('.codigodescuento').val(data.codigo);
            $(ptrrenglon).parents('tr').find('.nombredescuento').val(data.nombre);
        }
        pintarDescuentoEnPantalla(data);
    }).fail(function () {
        if (!silencioso) {
            pintarDescuentoEnPantalla(null);
        }
    });
}
