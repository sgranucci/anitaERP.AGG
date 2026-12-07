var ptrVendedor_id;
var ptrCodigoVendedor_id;
var ptrNombreVendedor;

function esTeclaF1Vendedor(e) {
    return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
}

function contextoVendedorDesde($el) {
    var $elJq = $($el);
    var $ctx = $elJq.closest('.tm-vendedor-campo');
    if ($ctx.length) {
        return $ctx;
    }
    $ctx = $elJq.closest('tr.item-vendedor-asociado, tr');
    return $ctx.length ? $ctx : $();
}

function tokenCsrfVendedor() {
    return $('meta[name="csrf-token"]').attr('content')
        || $('input[name="_token"]').first().val()
        || '';
}

function actualizarLinkEditarVendedor($ctx, vendedorId) {
    if (!$ctx || !$ctx.length) {
        return;
    }
    var $link = $ctx.find('.btn-link-editar-vendedor');
    if (!$link.length) {
        return;
    }
    var id = parseInt(vendedorId, 10) || 0;
    if (id > 0) {
        $link.attr('href', carpetaBase + '/ventas/vendedor/' + id + '/editar?origen=modal_consulta&vista=consulta').removeClass('d-none');
    } else {
        $link.attr('href', '#').addClass('d-none');
    }
}

function alcanceCamposVendedor($ctx) {
    if (!$ctx || !$ctx.length) {
        return $();
    }
    if ($ctx.find('.nombrevendedor').length) {
        return $ctx;
    }
    var $fila = $ctx.closest('tr');
    if ($fila.length && $fila.find('.nombrevendedor').length) {
        return $fila;
    }
    return $ctx;
}

function aplicarVendedorEnContexto($ctx, data) {
    if ($ctx && $ctx.length) {
        var $campos = alcanceCamposVendedor($ctx);
        $campos.find('.vendedor_id').val(data.id);
        $campos.find('.codigovendedor').val(data.codigo);
        $campos.find('.nombrevendedor').val(data.nombre);
        actualizarLinkEditarVendedor($campos, data.id);
        return;
    }

    $('#vendedor_id').val(data.id);
    $('#codigovendedor').val(data.codigo);
    $('#nombrevendedor').val(data.nombre);
    actualizarLinkEditarVendedor($('.tm-vendedor-campo').first(), data.id);
}

function htmlFilasConsultaVendedor(respuesta) {
    if (respuesta && typeof respuesta === 'object' && respuesta.data != null) {
        return respuesta.data;
    }
    var texto = String(respuesta || '');
    try {
        var parsed = JSON.parse(texto);
        return parsed && parsed.data != null ? parsed.data : '';
    } catch (e) {
        return texto;
    }
}

function limpiarVendedorEnContexto($ctx) {
    if ($ctx && $ctx.length) {
        var $campos = alcanceCamposVendedor($ctx);
        $campos.find('.vendedor_id').val('');
        $campos.find('.codigovendedor').val('');
        $campos.find('.nombrevendedor').val('');
        actualizarLinkEditarVendedor($campos, 0);
        return;
    }

    $('#vendedor_id').val('');
    $('#codigovendedor').val('');
    $('#nombrevendedor').val('');
    actualizarLinkEditarVendedor($('.tm-vendedor-campo').first(), 0);
}

function buscar_datos_vendedor(consulta) {
    $.ajax({
        url: carpetaBase + '/ventas/vendedor/consultavendedor',
        type: 'POST',
        dataType: 'HTML',
        headers: {
            'X-CSRF-TOKEN': tokenCsrfVendedor()
        },
        data: {
            consulta: consulta || '',
            _token: tokenCsrfVendedor(),
        },
    })
    .done(function (respuesta) {
        $("#datosvendedor").html(htmlFilasConsultaVendedor(respuesta));
    })
    .fail(function () {
        console.log("error");
    });
}

$(document).on('keydown', '#consultavendedor', function (e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        e.stopPropagation();
        buscar_datos_vendedor($(this).val());
    }
});

$(document).on('keyup', '#consultavendedor', function (e) {
    if (e.key === 'Enter') {
        return;
    }
    var valor = $(this).val();
    if (valor != "") {
        buscar_datos_vendedor(valor);
    } else {
        buscar_datos_vendedor('');
    }
});

function resolverPorCodigoVendedor(codigo, $ctx) {
    var urlRes = carpetaBase + '/ventas/leervendedor/' + encodeURIComponent(codigo);
    $.get(urlRes, function (data) {
        if (data && data.id) {
            aplicarVendedorEnContexto($ctx, data);
        } else {
            limpiarVendedorEnContexto($ctx);
        }
    }).fail(function () {
        limpiarVendedorEnContexto($ctx);
    });
}

function abrirModalConsultaVendedorDesde($trigger) {
    var $ctx = contextoVendedorDesde($trigger);
    ptrVendedor_id = $ctx.length ? $ctx.find('.vendedor_id') : null;
    ptrCodigoVendedor_id = $ctx.length ? $ctx.find('.codigovendedor') : null;
    ptrNombreVendedor = $ctx.length ? $ctx.find('.nombrevendedor') : null;

    $("#consultavendedorModal").modal('show');
    buscar_datos_vendedor('');
}

function manejarF1CodigoVendedorCapture(e) {
    if (!esTeclaF1Vendedor(e)) {
        return;
    }
    var target = e.target;
    if (!target || !target.classList || !target.classList.contains('codigovendedor')) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    abrirModalConsultaVendedorDesde(target);
}

if (!window.__vendedorF1CaptureActivo) {
    document.addEventListener('keydown', manejarF1CodigoVendedorCapture, true);
    window.__vendedorF1CaptureActivo = true;
}

function activa_eventos_consultavendedor()
{
    $('.consultavendedor').off('click').on('click', function () {
        abrirModalConsultaVendedorDesde(this);
    });

    $('#consultavendedorModal').off('shown.bs.modal').on('shown.bs.modal', function () {
        $(this).find('[autofocus]').focus();
    });

    $('#aceptaconsultavendedorModal').off('click').on('click', function () {
        $('#consultavendedorModal').modal('hide');
    });

    $(document).off('click.eligeconsultavendedor').on('click.eligeconsultavendedor', '.eligeconsultavendedor', function () {
        var $row = $(this).closest('tr');
        var data = {
            id: $.trim($row.find('.id').text()),
            nombre: $.trim($row.find('.nombre').text()),
            codigo: $.trim($row.find('.codigo').text()),
        };

        if (typeof window.onVendedorElegidoEnConsulta === 'function'
            && window.onVendedorElegidoEnConsulta(data) === true) {
            $('#consultavendedorModal').modal('hide');
            return;
        }

        if (ptrVendedor_id && ptrVendedor_id.length) {
            var $ctxElegido = contextoVendedorDesde(ptrVendedor_id);
            aplicarVendedorEnContexto($ctxElegido.length ? $ctxElegido : null, data);
        } else {
            aplicarVendedorEnContexto($('.tm-vendedor-campo').first(), data);
        }
        $('#consultavendedorModal').modal('hide');
    });

    $(document)
        .off('keydown.consultaVendedorCod', '.codigovendedor')
        .on('keydown.consultaVendedorCod', '.codigovendedor', function (e) {
            if (esTeclaF1Vendedor(e)) {
                e.preventDefault();
                abrirModalConsultaVendedorDesde(this);
            }
        });

    $('.codigovendedor')
        .off('change.consultaVendedor blur.consultaVendedor')
        .on('change.consultaVendedor blur.consultaVendedor', function () {
            var codigo = $.trim($(this).val());
            var $ctx = contextoVendedorDesde(this);
            if (codigo === '') {
                limpiarVendedorEnContexto($ctx.length ? $ctx : null);
                return;
            }
            resolverPorCodigoVendedor(codigo, $ctx.length ? $ctx : null);
        });
}

function desactiva_eventos_consulta_vendedor()
{
    $('.consultavendedor').off('click');
    $('#aceptaconsultavendedorModal').off('click');
    $(document).off('click.eligeconsultavendedor');
    $(document).off('keydown.consultaVendedorCod', '.codigovendedor');
    $('.codigovendedor').off('change.consultaVendedor blur.consultaVendedor');
}
