var abriendoModalFacturaReferencia = false;
var facturaReferenciaInvalidaMarcada = false;
var buscaFacturaReferenciaTimer = null;

function esTeclaF1FacturaReferencia(e) {
    return e.key === 'F1' || e.code === 'F1' || e.keyCode === 112;
}

function modalConsultaFacturaReferenciaAbierto() {
    var $m = $('#consultafacturareferenciaModal');
    return $m.length && ($m.hasClass('show') || abriendoModalFacturaReferencia);
}

function parsearHtmlConsultaFacturaReferencia(respuesta) {
    var resp = String(respuesta || '').replace(/\\/g, '');
    try {
        var parsed = JSON.parse(resp);
        return parsed.data || '';
    } catch (e) {
        return resp;
    }
}

function clienteIdFacturaReferencia() {
    return parseInt($('#cliente_id').val() || '0', 10) || 0;
}

function empresaIdFacturaReferencia() {
    return parseInt($('#empresa_id').val() || '0', 10) || 0;
}

function preferirSoloFceReferencia() {
    var $wrap = $('#fce-nc-mostrador-wrap');
    if ($wrap.length && String($wrap.attr('data-nc-origen-fce') || '0') === '1') {
        return true;
    }
    var $meta = (window.metaTipotransaccionVenta)
        ? window.metaTipotransaccionVenta($('#tipotransaccion_id'))
        : $('#tipotransaccion_id option:selected');
    var abr = String($meta.attr('data-abreviatura') || '').toUpperCase();
    return abr.indexOf('FCE') >= 0 || abr.indexOf('NCE') >= 0;
}

function buscarDatosFacturaReferencia(consulta) {
    var clienteId = clienteIdFacturaReferencia();
    if (clienteId <= 0) {
        $('#datos-factura-referencia').html('<tr><td colspan="5" class="text-muted">Seleccione un cliente primero.</td></tr>');
        return;
    }
    $.ajax({
        url: carpetaBase + '/ventas/factura/consulta-referencia',
        type: 'POST',
        dataType: 'HTML',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: {
            consulta: consulta || '',
            cliente_id: clienteId,
            empresa_id: empresaIdFacturaReferencia(),
            solo_fce: $('#consulta-factura-referencia-solo-fce').is(':checked') ? 1 : 0
        }
    })
        .done(function (respuesta) {
            $('#datos-factura-referencia').html(parsearHtmlConsultaFacturaReferencia(respuesta));
        })
        .fail(function () {
            $('#datos-factura-referencia').html('<tr><td colspan="5">Error al consultar comprobantes</td></tr>');
        });
}

function aplicarFacturaReferencia(codigo) {
    facturaReferenciaInvalidaMarcada = false;
    $('#fce_comprobante_referenciado')
        .removeAttr('data-factura-referencia-invalida')
        .val($.trim(codigo || ''));
    if (typeof window.actualizarFceNcMostrador === 'function') {
        window.actualizarFceNcMostrador();
    }
    $('#fce_anulacion').focus();
}

function ncMostradorVisibleFacturaReferencia() {
    var $wrap = $('#fce-nc-mostrador-wrap');
    return $wrap.length > 0 && !$wrap.hasClass('d-none');
}

/**
 * Ya hay renglones / importe en esta NC (texto, parcial, etc.): no ofrecer NC total
 * sobre la factura de Anita; solo asociar el comprobante referenciado.
 */
function formularioNcYaTieneDatosCargados() {
    var tieneRenglon = false;
    $('#tbody-tabla tr.item-pedido, #tbody-tabla tr.item-factura').each(function () {
        var $tr = $(this);
        var articuloId = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
        var conceptoId = parseInt($tr.find('.concepto_venta_id').val() || '0', 10) || 0;
        var codigoArt = $.trim($tr.find('.codigoarticulo').val() || '');
        var detalle = $.trim($tr.find('.descripcionarticulo, .detalle, .descripcion').first().val() || '');
        var precio = parseFloat(String($tr.find('.precio, .preciounitario').first().val() || '0').replace(',', '.'));
        var importe = parseFloat(String($tr.find('.importe, .importeitem').first().val() || '0').replace(',', '.'));
        if (articuloId > 0 || conceptoId > 0 || codigoArt !== '' || detalle !== ''
            || (!isNaN(precio) && Math.abs(precio) > 0.00001)
            || (!isNaN(importe) && Math.abs(importe) > 0.00001)) {
            tieneRenglon = true;
            return false;
        }
    });
    if (tieneRenglon) {
        return true;
    }
    var total = parseFloat(String($('#total, #totalfactura, input[name="total"]').first().val() || '0').replace(',', '.'));
    return !isNaN(total) && Math.abs(total) > 0.00001;
}

/**
 * Factura que solo está en Anita: se ofrece traerla al ERP y abrir la NC total (igual que el botón del index)
 * solo si esta pantalla está vacía. Si ya hay datos (NCG de texto / parcial), solo referencia.
 */
function importarFacturaAnitaParaNc(codigo) {
    var $campo = $('#fce_comprobante_referenciado');
    $campo.prop('disabled', true);
    $('body').css('cursor', 'wait');
    $.ajax({
        url: carpetaBase + '/ventas/factura/importar-anita-para-nc',
        type: 'POST',
        dataType: 'json',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: {
            codigo: codigo,
            cliente_id: clienteIdFacturaReferencia(),
            empresa_id: empresaIdFacturaReferencia()
        }
    })
        .done(function (resp) {
            if (resp && resp.ok && resp.url) {
                window.location.href = resp.url;
                return;
            }
            $('body').css('cursor', '');
            $campo.prop('disabled', false);
            setTimeout(function () {
                alert((resp && resp.mensaje) || 'No se pudo traer la factura de Anita.');
                $campo.focus();
            }, 0);
        })
        .fail(function () {
            $('body').css('cursor', '');
            $campo.prop('disabled', false);
            setTimeout(function () {
                alert('Error al traer la factura de Anita.');
                $campo.focus();
            }, 0);
        });
}

function elegirFacturaReferencia(codigo, origen) {
    if (String(origen || '') === 'Anita' && ncMostradorVisibleFacturaReferencia()) {
        // NCG/NCE ya armada (texto, monto mínimo, parcial): solo asociar para ARCA.
        if (formularioNcYaTieneDatosCargados()) {
            aplicarFacturaReferencia(codigo);
            return;
        }
        var traer = confirm(
            'La factura ' + codigo + ' está solo en Anita.\n\n' +
            'Aceptar: traerla al ERP y abrir la nota de crédito TOTAL de esa factura (reemplaza esta pantalla).\n' +
            'Cancelar: usarla solo como comprobante referenciado (sigue con esta NC).'
        );
        if (traer) {
            importarFacturaAnitaParaNc(codigo);
            return;
        }
    }
    aplicarFacturaReferencia(codigo);
}

function abrirModalFacturaReferencia() {
    var clienteId = clienteIdFacturaReferencia();
    if (clienteId <= 0) {
        alert('Seleccione el cliente antes de consultar el comprobante referenciado.');
        $('#codigocliente').focus();
        return;
    }
    abriendoModalFacturaReferencia = true;
    var nombre = $.trim($('#nombrecliente').val() || '');
    var codigoCli = $.trim($('#codigocliente').val() || '');
    $('#consulta-factura-referencia-cliente').text(
        'Cliente: ' + (codigoCli ? codigoCli + ' — ' : '') + (nombre || ('#' + clienteId))
    );
    $('#consulta-factura-referencia-solo-fce').prop('checked', preferirSoloFceReferencia());
    $('#consulta-factura-referencia').val('');
    buscarDatosFacturaReferencia('');
    var $modal = $('#consultafacturareferenciaModal');
    $modal.one('shown.bs.modal', function () {
        abriendoModalFacturaReferencia = false;
        $('#consulta-factura-referencia').focus();
    });
    $modal.one('hidden.bs.modal', function () {
        abriendoModalFacturaReferencia = false;
    });
    $modal.modal('show');
}

function resolverFacturaReferenciaPorCodigo(avisar) {
    if (modalConsultaFacturaReferenciaAbierto()) {
        return;
    }
    var codigo = $.trim($('#fce_comprobante_referenciado').val() || '');
    // 0 es «sin comprobante», igual que dejar el campo vacío.
    if (codigo === '' || /^0+$/.test(codigo)) {
        facturaReferenciaInvalidaMarcada = false;
        $('#fce_comprobante_referenciado').val('').removeAttr('data-factura-referencia-invalida');
        return;
    }
    if ($('#fce_comprobante_referenciado').attr('data-factura-referencia-invalida') === codigo) {
        return;
    }
    var clienteId = clienteIdFacturaReferencia();
    if (clienteId <= 0) {
        if (avisar) {
            alert('Seleccione el cliente antes de indicar el comprobante referenciado.');
            $('#codigocliente').focus();
        }
        return;
    }
    $.ajax({
        url: carpetaBase + '/ventas/factura/resolver-referencia',
        type: 'GET',
        dataType: 'json',
        data: {
            valor: codigo,
            cliente_id: clienteId,
            empresa_id: empresaIdFacturaReferencia()
        }
    })
        .done(function (resp) {
            if (resp && resp.ok && resp.item && resp.item.codigo) {
                elegirFacturaReferencia(resp.item.codigo, resp.item.origen);
                return;
            }
            if (avisar) {
                var msg = (resp && resp.mensaje) || 'Comprobante no encontrado para el cliente.';
                if ($('#consultafacturareferenciaModal').hasClass('show')) {
                    $('#consultafacturareferenciaModal').modal('hide');
                }
                setTimeout(function () {
                    alert(msg);
                    $('#fce_comprobante_referenciado').focus();
                }, 0);
            }
            facturaReferenciaInvalidaMarcada = true;
            $('#fce_comprobante_referenciado').attr('data-factura-referencia-invalida', codigo);
        })
        .fail(function () {
            if (avisar) {
                setTimeout(function () {
                    alert('Error al resolver el comprobante referenciado.');
                    $('#fce_comprobante_referenciado').focus();
                }, 0);
            }
        });
}

function activa_eventos_consultafacturareferencia() {
    $(document).off('click.fceRef', '.consultafacturareferencia').on('click.fceRef', '.consultafacturareferencia', function (e) {
        e.preventDefault();
        abrirModalFacturaReferencia();
    });

    $(document).off('keydown.fceRef', '#fce_comprobante_referenciado').on('keydown.fceRef', '#fce_comprobante_referenciado', function (e) {
        if (esTeclaF1FacturaReferencia(e)) {
            e.preventDefault();
            abrirModalFacturaReferencia();
            return;
        }
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            resolverFacturaReferenciaPorCodigo(true);
        }
    });

    $(document).off('input.fceRef', '#fce_comprobante_referenciado').on('input.fceRef', '#fce_comprobante_referenciado', function () {
        $(this).removeAttr('data-factura-referencia-invalida');
        facturaReferenciaInvalidaMarcada = false;
    });

    $(document).off('blur.fceRef', '#fce_comprobante_referenciado').on('blur.fceRef', '#fce_comprobante_referenciado', function () {
        if (modalConsultaFacturaReferenciaAbierto()) {
            return;
        }
        resolverFacturaReferenciaPorCodigo(false);
    });

    $(document).off('input.fceRefBuscar', '#consulta-factura-referencia').on('input.fceRefBuscar', '#consulta-factura-referencia', function () {
        var v = $(this).val() || '';
        clearTimeout(buscaFacturaReferenciaTimer);
        buscaFacturaReferenciaTimer = setTimeout(function () {
            buscarDatosFacturaReferencia(v);
        }, 250);
    });

    $(document).off('keydown.fceRefBuscar', '#consulta-factura-referencia').on('keydown.fceRefBuscar', '#consulta-factura-referencia', function (e) {
        if (e.key !== 'Enter' && e.keyCode !== 13) {
            return;
        }
        e.preventDefault();
        var $first = $('#datos-factura-referencia .eligeconsultafacturareferencia').first();
        if ($first.length) {
            $first.trigger('click');
        }
    });

    $(document).off('change.fceRefSoloFce', '#consulta-factura-referencia-solo-fce').on('change.fceRefSoloFce', '#consulta-factura-referencia-solo-fce', function () {
        buscarDatosFacturaReferencia($('#consulta-factura-referencia').val() || '');
    });

    $(document).off('click.fceRefElige', '.eligeconsultafacturareferencia').on('click.fceRefElige', '.eligeconsultafacturareferencia', function (e) {
        e.preventDefault();
        var $tr = $(this).closest('tr');
        var codigo = $.trim($tr.find('.venta_codigo').first().text());
        var origen = $.trim($tr.attr('data-origen') || '');
        if ($('#consultafacturareferenciaModal').hasClass('show')) {
            $('#consultafacturareferenciaModal').modal('hide');
        }
        setTimeout(function () {
            elegirFacturaReferencia(codigo, origen);
        }, 0);
    });

    $(document).off('change.fceRefCliente', '#cliente_id').on('change.fceRefCliente', '#cliente_id', function () {
        var $wrap = $('#fce-nc-mostrador-wrap');
        if (!$wrap.length || $wrap.hasClass('d-none')) {
            return;
        }
        var origenFce = String($wrap.attr('data-nc-origen-fce') || '0') === '1';
        if (origenFce) {
            return;
        }
        $('#fce_comprobante_referenciado').val('').removeAttr('data-factura-referencia-invalida');
        if (typeof window.actualizarFceNcMostrador === 'function') {
            window.actualizarFceNcMostrador();
        }
    });
}

$(function () {
    if ($('#fce-nc-mostrador-wrap').length || $('.consultafacturareferencia').length) {
        activa_eventos_consultafacturareferencia();
    }
});
