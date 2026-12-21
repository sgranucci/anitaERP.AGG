var ptrarticulo_id;
var ptrcodigoarticulo;
var ptrnombrearticulo;
var ptrunidadmedida;
var ptrcategoria_id;
var ptrsubcategoria_id;

/** Evita un POST por tecla y cancela respuestas obsoletas al seguir escribiendo */
var consultaArticuloAjax = null;
var consultaArticuloTimer = null;
var CONSULTA_ARTICULO_DEBOUNCE_MS = 280;
var CONSULTA_ARTICULO_MIN_LEN = 2;
var CONSULTA_ARTICULO_URL_EDITAR_QUERY = '?origen=modal_consulta&vista=consulta';

function empresaIdConsultaArticulo() {
    var $emp = $('#empresa_id');
    if (!$emp.length) {
        return '';
    }
    var v = parseInt(String($emp.val() || '0'), 10);
    return v > 0 ? String(v) : '';
}

function consultaArticuloFiltrarDepositosUsuario() {
    if ($('#consultaarticuloModal').data('articuloFiltrarDepositosUsuario')) {
        return true;
    }
    if ($('#form-general').data('articuloFiltrarDepositosUsuario')) {
        return true;
    }
    return false;
}

function consultaArticuloProcesoNotaCredito() {
    var form = document.getElementById('formgeneral');
    if (form && String(form.getAttribute('data-factura-proceso') || '') === 'nc') {
        return true;
    }
    if (typeof window.facturaTipoEsNotaCreditoMostrador === 'function') {
        try {
            if (window.facturaTipoEsNotaCreditoMostrador()) {
                return true;
            }
        } catch (eNc) {
            // El tipo todavía no está resuelto.
        }
    }
    var $tipo = $('#formgeneral #tipotransaccion_id');
    if ($tipo.length && String($tipo.attr('data-operacion') || '').toUpperCase() === 'C') {
        return true;
    }
    return false;
}

function consultaArticuloDebeIncluirInactivos() {
    if ($('#consultaarticuloModal').data('articuloIncluirInactivos')) {
        return true;
    }
    return consultaArticuloProcesoNotaCredito();
}

function urlLeerArticuloPorSku(sku, queryExtra) {
    var url = carpetaBase + '/stock/leerunarticuloporsku/' + encodeURIComponent(sku || '');
    var parts = [];
    if (queryExtra) {
        parts.push(String(queryExtra).replace(/^\?/, ''));
    }
    var empresaId = empresaIdConsultaArticulo();
    if (empresaId !== '') {
        parts.push('empresa_id=' + encodeURIComponent(empresaId));
    }
    if (consultaArticuloFiltrarDepositosUsuario()) {
        parts.push('filtrar_depositos_usuario=1');
    }
    var depositoCatalogo = parseInt($('#consultaarticuloModal').data('articuloDepositoId'), 10) || 0;
    if (depositoCatalogo > 0) {
        parts.push('deposito_id=' + encodeURIComponent(String(depositoCatalogo)));
    } else {
        var canalArticulo = $('#consultaarticuloModal').data('articuloCanal');
        if (typeof canalArticulo === 'string' && canalArticulo.length > 0) {
            parts.push('canal=' + encodeURIComponent(canalArticulo));
        }
    }
    if ($('#consultaarticuloModal').data('articuloOcultarPrecio')) {
        parts.push('ocultar_precio=1');
    }
    if (consultaArticuloDebeIncluirInactivos()) {
        parts.push('incluir_inactivos=1');
    }
    if (parts.length) {
        url += '?' + parts.join('&');
    }
    return url;
}

window.listaprecioIdEsValidoLineaVentas = function (listaprecioId) {
    if (listaprecioId == null || listaprecioId === '') {
        return false;
    }

    return parseInt(listaprecioId, 10) > 0;
};

window.mensajeErrorListaprecioArticuloVentas = function (sku, numeroItem) {
    var etiqueta = (sku || '').trim() || 'seleccionado';
    var sufijo = numeroItem ? ' (ítem ' + numeroItem + ')' : '';

    return 'El artículo ' + etiqueta + sufijo + ' no tiene lista de precios asignada.';
};

/** Si el renglón no trae lista, la busca (cliente y, si no, una lista con precio). No pisa un precio ya cargado. */
window.resolverListaprecioLineaVentas = function ($tr) {
    var diferido = $.Deferred();
    if (!$tr || !$tr.length) {
        diferido.resolve(false);
        return diferido.promise();
    }
    if (window.listaprecioIdEsValidoLineaVentas($tr.find('.listaprecio_id').val())) {
        diferido.resolve(true);
        return diferido.promise();
    }

    var articuloId = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
    var codigoCliente = ($('#codigocliente').val() || '').toString().trim();
    var clienteId = ($('#cliente_id').val() || '').toString().trim();
    var claveCliente = codigoCliente || clienteId;
    if (articuloId <= 0 || !claveCliente) {
        diferido.resolve(false);
        return diferido.promise();
    }

    $.get(carpetaBase + '/stock/asignapreciocliente/' + articuloId + '/' + encodeURIComponent(claveCliente))
        .done(function (data) {
            var lista = 0;
            var precio = null;
            var incluye = '';
            var moneda = '';
            $.each(data || [], function (_, value) {
                lista = value.listaprecio_id;
                precio = value.precio;
                incluye = value.incluyeimpuesto;
                moneda = value.moneda_id;
            });
            if (!window.listaprecioIdEsValidoLineaVentas(lista)) {
                diferido.resolve(false);
                return;
            }
            $tr.find('.listaprecio_id').val(lista);
            var precioActual = $.trim($tr.find('.precio').val() || '');
            if (precioActual === '' && precio != null && precio !== '') {
                var precioNum = parseFloat(precio);
                $tr.find('.precio').val(typeof redondearDecimales === 'function' && !isNaN(precioNum)
                    ? redondearDecimales(precioNum, 2)
                    : precio);
            }
            if ($.trim($tr.find('.incluyeimpuesto').val() || '') === '' && incluye != null && incluye !== '') {
                $tr.find('.incluyeimpuesto').val(incluye);
            }
            if (!window.listaprecioIdEsValidoLineaVentas($tr.find('.moneda_id').val()) && moneda) {
                $tr.find('.moneda_id').val(moneda);
            }
            diferido.resolve(true);
        })
        .fail(function () {
            diferido.resolve(false);
        });

    return diferido.promise();
};

function esLineaFacturaMostrador($tr) {
    return $tr && $tr.length && $tr.closest('#formgeneral[data-factura-proceso]').length > 0;
}

function avisarArticuloSkuNoEncontrado($tr, $skuInput, mensaje) {
    if ($skuInput && $skuInput.length && $skuInput.data('enter-borrar-si-falta')) {
        $skuInput.removeData('enter-borrar-si-falta');
        if ($tr.closest('#tabla-items-movimientostock').length
            && typeof window.msEliminarRenglonArticuloInexistente === 'function') {
            window.msEliminarRenglonArticuloInexistente($tr);
            return;
        }
        if ($tr.closest('#itemspedido-table').length
            && typeof window.facturaEliminarRenglonArticuloInexistente === 'function') {
            window.facturaEliminarRenglonArticuloInexistente($tr);
            return;
        }
    }
    $tr.find('.articulo_id').val('');
    $tr.find('.descripcionarticulo').val('');
    if (esLineaFacturaMostrador($tr)) {
        $tr.find('.codigoarticulo, .codigoarticulolocal').val('');
        $tr.find('.codigo_previo_articulo').val('');
        actualizarLinkEditarArticulo($tr, '');
    }
    alert(mensaje);
    if (esLineaFacturaMostrador($tr)) {
        setTimeout(function () {
            var $sku = $skuInput && $skuInput.length
                ? $skuInput
                : $tr.find('.codigoarticulo, .codigoarticulolocal').first();
            if ($sku.length) {
                $sku.focus();
            }
        }, 0);
    }
}

window.limpiarLineaArticuloSinListaprecio = function ($tr, sku, numeroItem) {
    alert(window.mensajeErrorListaprecioArticuloVentas(sku, numeroItem));
    $tr.find('.articulo_id').val('');
    $tr.find('.codigoarticulo, .codigoarticulolocal').val('');
    $tr.find('.codigo_previo_articulo').val('');
    $tr.find('.descripcionarticulo').val('');
    $tr.find('.listaprecio_id').val('');
    $tr.find('.precio').val('');
    $tr.find('.incluyeimpuesto').val('');
    $tr.find('.moneda_id').val('');
    actualizarLinkEditarArticulo($tr, '');
};

window.validarListaprecioLineasFormularioVentas = function (selectorRenglones) {
    var flError = false;

    $(selectorRenglones || '#tbody-tabla tr').each(function (index) {
        var $tr = $(this);
        var articuloId = ($tr.find('.articulo_id').val() || '').trim();
        if (!articuloId) {
            return;
        }

        var listaprecioId = $tr.find('.listaprecio_id').val();
        if (!window.listaprecioIdEsValidoLineaVentas(listaprecioId)) {
            var sku = ($tr.find('.codigoarticulo, .codigoarticulolocal').first().val() || '').trim();
            alert(window.mensajeErrorListaprecioArticuloVentas(sku, index + 1));
            flError = true;

            return false;
        }
    });

    return !flError;
};

function urlEditarArticuloConsulta(articuloId) {
    var id = parseInt(articuloId, 10) || 0;
    if (id <= 0) {
        return '#';
    }
    return carpetaBase + '/stock/articulo/' + id + '/editar' + CONSULTA_ARTICULO_URL_EDITAR_QUERY;
}

/**
 * Contenedor de la línea de artículo (no el <tr> de semana/tabla ancha).
 * En menús de vianda hay un solo <tr> con todos los días: closest('tr') pisaría todos los SKU.
 */
function consultaArticuloContextoLinea($el) {
    var $ctx = $($el).closest('.tm-articulo-campo, .item-vianda-articulo-dia, .cm-campo-articulo-carga, #cm-campo-articulo-carga');
    if (!$ctx.length) {
        $ctx = $($el).closest('tr');
    }
    return $ctx;
}

function actualizarLinkEditarArticulo($ctx, articuloId) {
    if (!$ctx || !$ctx.length) {
        return;
    }
    var $link = $ctx.find('.btn-link-articulo');
    if (!$link.length) {
        $link = $ctx.find('a[href*="editar_articulo"], a[href*="/stock/articulo/"][href*="/editar"]')
            .not('.btn-link-articulo-destino');
    }
    if (!$link.length) {
        return;
    }
    var id = parseInt(articuloId, 10) || 0;
    if (id > 0) {
        $link.attr('href', urlEditarArticuloConsulta(id)).removeClass('d-none');
    } else {
        $link.attr('href', '#').addClass('d-none');
    }
}

function unidadMedidaEsKilos(unidadmedida) {
    var um = (unidadmedida || '').toString().trim().toUpperCase();
    return um === 'KG' || um === 'KIL' || um === 'KILO' || um === 'KILOS' || um === 'KGS';
}

function pedidoLineaCargaEnPiezas($tr) {
    return !!(window.pedidoCargaEnPiezas && $tr && $tr.closest('#itemspedido-table').length);
}

function resolverInputCantidadLineaArticulo($tr, unidadmedida) {
    if (!$tr || !$tr.length) {
        return $();
    }
    var um = (unidadmedida || '').toString().trim().toUpperCase();
    var $target = $();
    if (pedidoLineaCargaEnPiezas($tr)) {
        $target = um === 'CAJ'
            ? $tr.find('.caja').filter(':visible:not([readonly])')
            : $tr.find('.pieza').filter(':visible:not([readonly])');
    } else if (um === 'CAJ') {
        $target = $tr.find('.caja').filter(':visible:not([readonly])');
    } else if (unidadMedidaEsKilos(um)) {
        $target = $tr.find('.kilo').filter(':visible:not([readonly])');
    } else if (um === 'UN' || um === 'UND' || um === 'UNID') {
        $target = $tr.find('.pieza').filter(':visible:not([readonly])');
    }
    if (!$target.length) {
        $target = $tr.find('.cantidad-stock, .input-cantidad-contada, .cantidad-linea, input.cantidad')
            .filter(':visible:not([readonly])')
            .first();
    }
    return $target.first();
}

function enfocarCantidadLineaArticulo($tr, unidadmedida) {
    var $target = resolverInputCantidadLineaArticulo($tr, unidadmedida);
    if (!$target.length) {
        return false;
    }
    setTimeout(function () {
        $target.trigger('focus');
        if ($target[0] && typeof $target[0].select === 'function') {
            $target[0].select();
        }
    }, 0);
    return true;
}

function abreviaturaUnidadMedidaArticulo(data) {
    if (!data) {
        return '';
    }
    if (data.unidadesdemedidas && data.unidadesdemedidas.abreviatura) {
        return String(data.unidadesdemedidas.abreviatura);
    }
    if (data.unidadmedida && typeof data.unidadmedida === 'object' && data.unidadmedida.abreviatura) {
        return String(data.unidadmedida.abreviatura);
    }
    if (typeof data.unidadmedida === 'string') {
        return data.unidadmedida;
    }
    return '';
}

/**
 * Aplica la UM del artículo al renglón. Si el maestro no tiene UM (casi todo El Bierzo),
 * no deja el select vacío: usa la abreviatura o KG / primera opción.
 */
function aplicarUnidadMedidaLineaArticulo($tr, unidadmedidaId, unidadmedidaAbrev) {
    if (!$tr || !$tr.length) {
        return '';
    }
    var $sel = $tr.find('.unidadmedida_id').first();
    var id = parseInt(unidadmedidaId, 10) || 0;
    var abr = (unidadmedidaAbrev || '').toString().trim();

    function seleccionarPorValor(valor) {
        if (!$sel.length || valor === '' || valor == null) {
            return false;
        }
        var $opt = $sel.find('option').filter(function () {
            return String($(this).val()) === String(valor);
        });
        if (!$opt.length) {
            return false;
        }
        $sel.val(String($opt.first().val()));
        return true;
    }

    function seleccionarPorAbreviatura(texto) {
        var t = (texto || '').toString().trim().toUpperCase();
        if (!$sel.length || !t) {
            return false;
        }
        var $opt = $sel.find('option').filter(function () {
            return $(this).text().trim().toUpperCase() === t;
        }).first();
        if (!$opt.length) {
            return false;
        }
        $sel.val(String($opt.val()));
        return true;
    }

    var ok = false;
    if (id > 0) {
        ok = seleccionarPorValor(id);
    }
    if (!ok) {
        ok = seleccionarPorAbreviatura(abr);
    }
    if (!ok) {
        ok = seleccionarPorAbreviatura('KG');
    }
    if (!ok && $sel.length && !$sel.val()) {
        var $first = $sel.find('option').filter(function () {
            return String($(this).val() || '') !== '';
        }).first();
        if ($first.length) {
            $sel.val(String($first.val()));
        }
    }

    var texto = '';
    if ($sel.length) {
        texto = ($sel.find('option:selected').text() || '').trim();
    }
    if (!texto) {
        texto = abr;
    }
    $tr.find('.unidadmedida').val(texto);
    return texto;
}

function consultaArticuloResolverListaprecio() {
    var modal = $('#consultaarticuloModal');
    var idModal = parseInt(modal.data('articuloListaprecioId'), 10);
    if (idModal > 0) {
        return {
            id: idModal,
            nombre: (modal.data('articuloListaprecioNombre') || '').toString(),
        };
    }
    var def = window.consultaArticuloListaprecioDefault || {};
    return {
        id: parseInt(def.id, 10) || 1,
        nombre: (def.nombre || '').toString(),
    };
}

function consultaArticuloMostrarPrecioLista() {
    return consultaArticuloResolverListaprecio().id > 0;
}

function consultaArticuloColspanTabla() {
    return consultaArticuloMostrarPrecioLista() ? 7 : 6;
}

function actualizarEncabezadoPrecioListaConsulta(meta) {
    var $th = $('#consultaarticulo-th-precio');
    if (!$th.length) {
        return;
    }
    var mostrar = meta && meta.mostrar_precio_lista !== false && consultaArticuloMostrarPrecioLista();
    if (meta && meta.mostrar_precio_lista === false) {
        mostrar = false;
    }
    if (!mostrar) {
        $th.addClass('d-none');
        return;
    }
    $th.removeClass('d-none');
    var nombre = (meta && meta.listaprecio_nombre) ? String(meta.listaprecio_nombre).trim() : '';
    var id = meta && meta.listaprecio_id ? parseInt(meta.listaprecio_id, 10) : consultaArticuloResolverListaprecio().id;
    if (!nombre) {
        nombre = consultaArticuloResolverListaprecio().nombre || '';
    }
    if (nombre) {
        $th.text('Precio ' + nombre);
    } else if (id > 0) {
        $th.text('Precio lista ' + id);
    } else {
        $th.text('Precio');
    }
}

function htmlTablaConsultaArticuloMensaje(texto) {
    return '<tr><td colspan="' + consultaArticuloColspanTabla() + '" class="text-muted">' + texto + '</td></tr>';
}

function consultaArticuloMinLen(valor) {
    var digitos = $('#consultaarticuloModal').data('articuloSkuDigitosFiltro');
    if (digitos > 0 && /^\d+$/.test(String(valor || '').trim())) {
        return 1;
    }
    return CONSULTA_ARTICULO_MIN_LEN;
}

function consultaArticuloMensajeMinLen(minLen) {
    if (minLen === 1) {
        return 'Escriba al menos 1 dígito para buscar.';
    }
    return 'Escriba al menos ' + minLen + ' caracteres para buscar.';
}

function aplicarRespuestaConsultaArticulo(respuesta) {
    var html = '';
    var meta = respuesta;
    if (respuesta && typeof respuesta.data === 'string') {
        html = respuesta.data;
    } else if (typeof respuesta === 'string') {
        try {
            meta = JSON.parse(respuesta);
            html = meta.data || '';
        } catch (e) {
            html = respuesta.replace(/\\/g, '');
            meta = null;
        }
    }
    $("#consultaarticuloModal #datos").html(html || htmlTablaConsultaArticuloMensaje('Sin resultados'));
    if (meta) {
        try {
            actualizarEncabezadoPrecioListaConsulta(meta);
        } catch (e) {
            // El encabezado de precio no debe impedir ver las filas.
        }
    }
}

function consultaArticuloRequiereSoloFacturable($ctx) {
    if ($('#consultaarticuloModal').data('articuloSoloFacturable')) {
        return true;
    }
    if ($ctx && $ctx.length && $ctx.closest('[data-articulo-solo-facturable="1"]').length) {
        return true;
    }
    return false;
}

function consultaArticuloClienteRestriccionId($ctx) {
    var $form = ($ctx && $ctx.length) ? $ctx.closest('form[data-restringe-articulo-cliente="1"]') : $();
    if (!$form.length) {
        return parseInt($('#consultaarticuloModal').data('articuloClienteRestriccionId'), 10) || 0;
    }
    if (($form.attr('data-factura-proceso') || '') === 'nc') {
        return 0;
    }
    return parseInt($form.find('#cliente_id').first().val(), 10) || 0;
}

function rechazarArticuloSuspendidoCliente($trArt) {
    if (String($trArt.attr('data-articulo-suspendido') || '') !== '1') {
        return false;
    }
    var mensaje = $trArt.attr('data-mensaje-suspension') || 'Ese artículo está suspendido para este cliente.';
    $('#consultaarticuloModal').one('hidden.bs.modal.articuloSuspendido', function () {
        window.setTimeout(function () {
            alert(mensaje);
        }, 0);
    });
    $('#consultaarticuloModal').modal('hide');
    return true;
}

function inputConsultaArticuloModal() {
    var modal = document.getElementById('consultaarticuloModal');
    if (!modal) {
        return null;
    }
    return modal.querySelector('input#consulta');
}

function programarBusquedaConsultaArticulo(valorExplicito) {
    var input = inputConsultaArticuloModal();
    var valor = valorExplicito != null
        ? String(valorExplicito)
        : (input ? String(input.value || '') : '');
    valor = valor.trim();
    var minLen = consultaArticuloMinLen(valor);
    clearTimeout(consultaArticuloTimer);
    if (valor.length < minLen) {
        if (consultaArticuloAjax && consultaArticuloAjax.readyState !== 4) {
            consultaArticuloAjax.abort();
        }
        if (valor.length === 0) {
            $("#consultaarticuloModal #datos").html(htmlTablaConsultaArticuloMensaje(consultaArticuloMensajeMinLen(minLen)));
        } else {
            $("#consultaarticuloModal #datos").html(htmlTablaConsultaArticuloMensaje('Ingrese al menos ' + minLen + (minLen === 1 ? ' dígito' : ' caracteres') + ' para buscar.'));
        }
        return;
    }
    consultaArticuloTimer = setTimeout(function () {
        var actual = inputConsultaArticuloModal();
        var vigente = actual ? String(actual.value || '').trim() : valor;
        if (vigente.length < consultaArticuloMinLen(vigente)) {
            return;
        }
        buscar_datos_articulo(vigente);
    }, CONSULTA_ARTICULO_DEBOUNCE_MS);
}

var consultaArticuloUx = null;

function modalidadConsultaArticuloActual() {
    if (consultaArticuloUx && consultaArticuloUx.modalidad) {
        return consultaArticuloUx.modalidad.actual();
    }
    return 'generica';
}

function buscar_datos_articulo(consulta) {
    if (consultaArticuloAjax && consultaArticuloAjax.readyState !== 4) {
        consultaArticuloAjax.abort();
    }
    var postData = {
        consulta: consulta,
        modalidad: modalidadConsultaArticuloActual(),
    };
    var prefFiltro = $('#consultaarticuloModal').data('articuloSkuPrefijoFiltro');
    if (typeof prefFiltro === 'string' && prefFiltro.length > 0) {
        postData.sku_prefijo = prefFiltro;
    }
    var digitosFiltro = $('#consultaarticuloModal').data('articuloSkuDigitosFiltro');
    if (digitosFiltro > 0) {
        postData.sku_digitos_sufijo = digitosFiltro;
    }
    var listaPrecio = consultaArticuloResolverListaprecio();
    if (listaPrecio.id > 0) {
        postData.listaprecio_id = listaPrecio.id;
    }
        if ($('#consultaarticuloModal').data('articuloSoloFacturable')) {
            postData.solo_facturable = 1;
        }
        if ($('#consultaarticuloModal').data('articuloRequierePrecio')) {
            postData.requiere_precio = 1;
        }
    if ($('#consultaarticuloModal').data('articuloSoloInsumoGastronomia')) {
        postData.solo_insumo_gastronomia = 1;
    }
    if ($('#consultaarticuloModal').data('articuloExcluirInsumoVenta')) {
        postData.excluir_insumo_venta = 1;
    }
    if ($('#consultaarticuloModal').data('articuloExcluirSkuCompraAgg')) {
        postData.excluir_sku_compra_agg = 1;
    }
    var clienteRestriccionBusqueda = parseInt($('#consultaarticuloModal').data('articuloClienteRestriccionId'), 10) || 0;
    if (clienteRestriccionBusqueda > 0) {
        postData.cliente_id = clienteRestriccionBusqueda;
    }
    if (consultaArticuloFiltrarDepositosUsuario()) {
        postData.filtrar_depositos_usuario = 1;
    }
    var depositoCatalogo = parseInt($('#consultaarticuloModal').data('articuloDepositoId'), 10) || 0;
    if (depositoCatalogo > 0) {
        postData.deposito_id = depositoCatalogo;
    } else {
        var canalArticulo = $('#consultaarticuloModal').data('articuloCanal');
        if (typeof canalArticulo === 'string' && canalArticulo.length > 0) {
            postData.canal = canalArticulo;
        }
    }
    if ($('#consultaarticuloModal').data('articuloOcultarPrecio')) {
        postData.ocultar_precio = 1;
    }
    if (consultaArticuloDebeIncluirInactivos()) {
        postData.incluir_inactivos = 1;
    }
    var empresaIdConsulta = empresaIdConsultaArticulo();
    if (empresaIdConsulta !== '') {
        postData.empresa_id = empresaIdConsulta;
    }
    consultaArticuloAjax = $.ajax({
        url: carpetaBase+'/stock/articulo/consultaarticulo',
        type: 'POST',
        dataType: 'json',
	    headers: {
        	'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    	},
        data: postData,
    })
    .done (function(respuesta) {
        aplicarRespuestaConsultaArticulo(respuesta);
    })
    .fail (function(xhr, status) {
        if (status === 'abort') {
            return;
        }
        var msg = 'No se pudo consultar art\u00edculos';
        if (xhr && xhr.status === 403) {
            msg = 'Sin permiso para consultar art\u00edculos';
        } else if (xhr && xhr.status === 419) {
            msg = 'La sesi\u00f3n expir\u00f3. Recargue la p\u00e1gina.';
        }
        $("#consultaarticuloModal #datos").html(htmlTablaConsultaArticuloMensaje(msg));
    });
}

// Enter en input: no dispara submit accidental. En tablas con Enter=Tab (req/OC) o campos especiales se deja pasar al handler del módulo.
$(document).off('keydown.ocNoEnterSubmitArticulo', 'input').on('keydown.ocNoEnterSubmitArticulo', 'input', function (e) {
	var keyCode = e.which;
	if (keyCode !== 13) {
		return;
	}
	if (this.id === 'consulta' && $(this).closest('#consultaarticuloModal').length) {
		e.preventDefault();
		return false;
	}
	// Búsqueda rápida del index (lupa / Enter): no bloquear.
	if ($(this).is('#filtro_valor, #filtro_valor_panel') || $(this).attr('name') === 'filtro_valor') {
		return;
	}
	if ($(this).hasClass('gastro-carga-sku')) {
		return;
	}
	if ($(this).closest('#tabla-recuento-items').length && $(this).hasClass('input-cantidad-contada')) {
		return;
	}
    if ($(this).closest('#tabla-recuento-items').length && $(this).hasClass('codigoarticulo')) {
        return;
    }
    if ($(this).closest('#tabla-items-recepcion').length && $(this).hasClass('codigoarticulo')) {
        return;
    }
    if ($(this).closest('#tabla-items-movimientostock').length && $(this).hasClass('codigoarticulo')) {
        return;
    }
    if ($(this).closest('#tabla-articulos-requisicion').length) {
        return;
    }
    if ($(this).closest('#tabla-articulos-ordencompra').length) {
        return;
    }
    if ($(this).closest('#tabla-articulos-requisicion-sala').length) {
        return;
    }
    if ($(this).closest('#tabla-vianda-semana').length && $(this).hasClass('codigoarticulo')) {
        return;
    }
    if ($(this).closest('#cp-articulo-table').length && $(this).hasClass('codigoarticulo')) {
        return;
    }
    if ($(this).closest('#cdm-lineas-table').length) {
        return;
    }
	// Resto del form OC (fuera de la grilla de artículos): no bloquear Enter.
	if ($(this).closest('#form-ordencompra-general').length) {
		return;
	}
	if ($(this).closest('.tm-deposito-campo').length && $(this).hasClass('codigodeposito')) {
		return;
	}
	e.preventDefault();
	return false;
});

function esTeclaF1Articulo(e) {
    return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
}

function esInputCodigoArticulo(el) {
    if (!el || !el.classList) {
        return false;
    }
    // Buscador del propio modal, no el código de línea.
    if (el.id === 'consulta' && el.closest && el.closest('#consultaarticuloModal')) {
        return false;
    }
    if (el.id === 'codigoarticulo') {
        return true;
    }
    return el.classList.contains('codigoarticulo') || el.classList.contains('codigoarticulolocal');
}

function modalConsultaArticuloAbierto() {
    var m = document.getElementById('consultaarticuloModal');
    return !!(m && (m.classList.contains('show') || m.classList.contains('in')));
}

function abrirModalConsultaArticuloDesdeInput($input) {
    var $ctx = consultaArticuloContextoLinea($input);
    var $btn = $ctx.find('button.consultaarticulo, .consultaarticulo').first();
    if (!$btn.length) {
        $btn = $input.closest('.tm-articulo-campo, .form-group, td, tr')
            .find('button.consultaarticulo, .consultaarticulo')
            .first();
    }
    if ($btn.length) {
        $btn.trigger('click');
        return;
    }
    // Sin lupa cercana: abre el modal con el contexto del input (pantallas de un solo campo).
    ptrcodigoarticulo = $input;
    ptrarticulo_id = $ctx.find('.articulo_id').first();
    if (!ptrarticulo_id.length) {
        ptrarticulo_id = $('#articulo_id');
    }
    ptrnombrearticulo = $ctx.find('.descripcionarticulo').first();
    if (!ptrnombrearticulo.length) {
        ptrnombrearticulo = $('#descripcionarticulo, #nombrearticulo');
    }
    $('#consultaarticuloModal').data('articuloBusquedaInicial', String($input.val() || '').trim());
    if (!$('#consultaarticuloModal').parent().is('body')) {
        $('#consultaarticuloModal').appendTo('body');
    }
    $('#consultaarticuloModal').modal('show');
}

function manejarF1CodigoArticuloCapture(e) {
    if (!esTeclaF1Articulo(e)) {
        return;
    }
    var target = e.target;
    if (!esInputCodigoArticulo(target)) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    if (!$('#consultaarticuloModal').length) {
        return;
    }
    if (modalConsultaArticuloAbierto()) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    abrirModalConsultaArticuloDesdeInput($(target));
}

if (!window.__articuloF1CaptureActivo) {
    document.addEventListener('keydown', manejarF1CodigoArticuloCapture, true);
    window.__articuloF1CaptureActivo = true;
}

function activa_eventos_consultaarticulo()
{
    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        consultaArticuloUx = window.ConsultaModalUx.activar({
            ns: 'articulo',
            modalSelector: '#consultaarticuloModal',
            buscadorSelector: '#consulta',
            tbodySelector: '#consultaarticuloModal #datos',
            eligeSelector: '.eligeconsultaarticulo',
            aceptaSelector: '#aceptaconsultaarticuloModal',
            buscar: function (termino) {
                programarBusquedaConsultaArticulo(termino);
            },
            cacheUltimaBusqueda: false,
            liveSearch: false,
            modalidad: {
                selectSelector: '#consulta_articulo_modalidad',
                storageKey: 'anitaerp.consulta_articulo_modalidad',
                values: ['generica', 'nombre_empieza'],
                defaultValue: 'generica',
            },
            onShown: function () {
                // show/shown propios del módulo buscan y enfocan.
            },
        });
    }

    // Consulta de artículo (delegado para filas agregadas dinámicamente)
    $(document).off('click.consultaArtBtn', '.consultaarticulo').on('click.consultaArtBtn', '.consultaarticulo', function (event) {
        var prefijoSku = ($(this).attr('data-sku-prefijo-filtro') || '').trim();
        var digitosSku = parseInt($(this).attr('data-sku-digitos-filtro') || '0', 10) || 0;
        $('#consultaarticuloModal').data('articuloSkuPrefijoFiltro', prefijoSku);
        if (digitosSku > 0) {
            $('#consultaarticuloModal').data('articuloSkuDigitosFiltro', digitosSku);
        } else {
            $('#consultaarticuloModal').removeData('articuloSkuDigitosFiltro');
        }

        var listaIdBtn = parseInt($(this).attr('data-listaprecio-id') || '0', 10);
        if (listaIdBtn > 0) {
            $('#consultaarticuloModal').data('articuloListaprecioId', listaIdBtn);
            $('#consultaarticuloModal').data('articuloListaprecioNombre', ($(this).attr('data-listaprecio-nombre') || '').trim());
        } else if (window.GASTRONOMIA && parseInt(window.GASTRONOMIA.listaprecioId, 10) > 0) {
            $('#consultaarticuloModal').data('articuloListaprecioId', parseInt(window.GASTRONOMIA.listaprecioId, 10));
            $('#consultaarticuloModal').data('articuloListaprecioNombre', (window.GASTRONOMIA.listaprecioNombre || '').toString());
        } else {
            $('#consultaarticuloModal').removeData('articuloListaprecioId');
            $('#consultaarticuloModal').removeData('articuloListaprecioNombre');
        }

        if ($(this).attr('data-solo-facturable') === '1') {
            $('#consultaarticuloModal').data('articuloSoloFacturable', 1);
        } else {
            $('#consultaarticuloModal').removeData('articuloSoloFacturable');
        }

        if ($(this).attr('data-requiere-precio') === '1') {
            $('#consultaarticuloModal').data('articuloRequierePrecio', 1);
        } else {
            $('#consultaarticuloModal').removeData('articuloRequierePrecio');
        }

        if ($(this).closest('#tabla-articulos-requisicion').length) {
            $('#consultaarticuloModal').data('articuloExcluirInsumoVenta', 1);
        } else {
            $('#consultaarticuloModal').removeData('articuloExcluirInsumoVenta');
        }

        if ($(this).closest('#tabla-articulos-ordencompra').length) {
            $('#consultaarticuloModal').data('articuloExcluirSkuCompraAgg', 1);
        } else {
            $('#consultaarticuloModal').removeData('articuloExcluirSkuCompraAgg');
        }

        var clienteRestriccion = consultaArticuloClienteRestriccionId($(this));
        if (clienteRestriccion > 0) {
            $('#consultaarticuloModal').data('articuloClienteRestriccionId', clienteRestriccion);
        } else {
            $('#consultaarticuloModal').removeData('articuloClienteRestriccionId');
        }

        var $ctxInsumo = $(this).closest('[data-articulo-solo-insumo-gastronomia="1"]');
        if ($ctxInsumo.length) {
            $('#consultaarticuloModal').data('articuloSoloInsumoGastronomia', 1);
        } else {
            $('#consultaarticuloModal').removeData('articuloSoloInsumoGastronomia');
        }

        var $ctxConsulta = consultaArticuloContextoLinea(this);
        ptrarticulo_id = $ctxConsulta.find('.articulo_id').first();
        ptrcodigoarticulo = $ctxConsulta.find('.codigoarticulo').first();
        var skuLinea = (ptrcodigoarticulo.val() || '').trim();
        $('#consultaarticuloModal').data('articuloBusquedaInicial', skuLinea);
        ptrnombrearticulo = $ctxConsulta.find('.descripcionarticulo').first();
        ptrunidadmedida = $ctxConsulta.find('.unidadmedida').first();
        ptrcategoria_id = $ctxConsulta.find('.categoria_id').first();
        ptrsubcategoria_id = $ctxConsulta.find('.subcategoria_id').first();
        // Fuera de la card/form: si queda adentro, la tabla de resultados se recorta y parece vacía.
        if (!$('#consultaarticuloModal').parent().is('body')) {
            $('#consultaarticuloModal').appendTo('body');
        }
        $("#consultaarticuloModal").modal('show');
    });

    $('#consultaarticuloModal').off('show.bs.modal.consultaArt').on('show.bs.modal.consultaArt', function () {
        var otrosAbiertos = $('.modal.show, .modal.in').not(this).length;
        if (otrosAbiertos > 0) {
            var zHijo = 1060 + (10 * otrosAbiertos);
            $(this).css('z-index', zHijo);
            setTimeout(function () {
                $('.modal-backdrop').not('.modal-stack').last().css('z-index', zHijo - 1).addClass('modal-stack');
            }, 0);
        }
        actualizarEncabezadoPrecioListaConsulta({
            listaprecio_id: consultaArticuloResolverListaprecio().id,
            listaprecio_nombre: consultaArticuloResolverListaprecio().nombre,
            mostrar_precio_lista: consultaArticuloMostrarPrecioLista(),
        });
        var prefijo = $('#consultaarticuloModal').data('articuloSkuPrefijoFiltro');
        var valorInicial = ($('#consultaarticuloModal').data('articuloBusquedaInicial') || '').toString().trim();
        $('#consultaarticuloModal').removeData('articuloBusquedaInicial');
        if (prefijo) {
            var suf = $('#tr-gastro-linea-articulo .gastro-sku-sufijo').val();
            if (!suf) {
                suf = $('#cm-campo-articulo-carga .gastro-sku-sufijo').val();
            }
            if (suf) {
                valorInicial = String(suf).replace(/\D/g, '');
            }
        }
        var inputModal = inputConsultaArticuloModal();
        if (inputModal) {
            inputModal.value = valorInicial;
        }
        clearTimeout(consultaArticuloTimer);
        if (consultaArticuloAjax && consultaArticuloAjax.readyState !== 4) {
            consultaArticuloAjax.abort();
        }
        var minLen = consultaArticuloMinLen(valorInicial);
        if (valorInicial.length >= minLen) {
            buscar_datos_articulo(valorInicial);
        } else {
            $("#consultaarticuloModal #datos").html(htmlTablaConsultaArticuloMensaje(consultaArticuloMensajeMinLen(minLen)));
        }
    });

    $('#consultaarticuloModal').off('hidden.bs.modal.consultaArtPrefijo').on('hidden.bs.modal.consultaArtPrefijo', function () {
        $(this).css('z-index', '');
        if (document.querySelectorAll('.modal.show, .modal.in').length > 0) {
            $('body').addClass('modal-open');
        }
        $('#consultaarticuloModal').removeData('articuloSkuPrefijoFiltro');
        $('#consultaarticuloModal').removeData('articuloSkuDigitosFiltro');
        $('#consultaarticuloModal').removeData('articuloListaprecioId');
        $('#consultaarticuloModal').removeData('articuloListaprecioNombre');
        $('#consultaarticuloModal').removeData('articuloSoloFacturable');
        $('#consultaarticuloModal').removeData('articuloSoloInsumoGastronomia');
        $('#consultaarticuloModal').removeData('articuloExcluirInsumoVenta');
        $('#consultaarticuloModal').removeData('articuloExcluirSkuCompraAgg');
        $('#consultaarticuloModal').removeData('articuloClienteRestriccionId');
    });

    $('#consultaarticuloModal').off('shown.bs.modal.consultaArt').on('shown.bs.modal.consultaArt', function () {
        if ($('.modal.show, .modal.in').not(this).length > 0) {
            $(document).off('focusin.modal');
        }
        var input = inputConsultaArticuloModal();
        if (!input || input.disabled) {
            return;
        }
        window.setTimeout(function () {
            if (!document.getElementById('consultaarticuloModal')
                || !$('#consultaarticuloModal').hasClass('show')) {
                return;
            }
            input.focus();
            if (input.value && typeof input.select === 'function') {
                input.select();
            }
        }, 0);
    });

    if (!window.__consultaArticuloInputCapture) {
        window.__consultaArticuloInputCapture = true;
        document.addEventListener('input', function (e) {
            var t = e.target;
            if (!t || t.id !== 'consulta' || !t.closest || !t.closest('#consultaarticuloModal')) {
                return;
            }
            programarBusquedaConsultaArticulo(t.value);
        }, true);
        document.addEventListener('keyup', function (e) {
            var t = e.target;
            if (!t || t.id !== 'consulta' || !t.closest || !t.closest('#consultaarticuloModal')) {
                return;
            }
            if (e.key === 'Enter' || e.which === 13) {
                return;
            }
            programarBusquedaConsultaArticulo(t.value);
        }, true);
    }

    $(document).on('click', '.eligeconsultaarticulo', function () {
        var $trArt = $(this).parents('tr');
        if (rechazarArticuloSuspendidoCliente($trArt)) {
            return;
        }
        var textoCelda = window.textoCeldaConsulta || function ($el) {
            return $el && $el.length ? String($el.text() || '').trim() : '';
        };
        let seleccion = textoCelda($trArt.children('td').first());
        let codigo = textoCelda($trArt.find('.sku'));
        let nombre = textoCelda($trArt.find('.descripcion'));
        let unidadmedida = textoCelda($trArt.find('.unidadmedida'));
        let unidadmedida_id = $(this).parents("tr").find(".idunidadmedida").val();
        let categoria_id = $(this).parents("tr").find(".categoria_id").val();
        let subcategoria_id = $(this).parents("tr").find(".subcategoria_id").val();

        var $ctxArt = (ptrarticulo_id && ptrarticulo_id.length)
            ? consultaArticuloContextoLinea(ptrarticulo_id)
            : $();
        var unidadmedidaAplicada = aplicarUnidadMedidaLineaArticulo($ctxArt, unidadmedida_id, unidadmedida);

        $(ptrarticulo_id).val(seleccion);
        $(ptrcodigoarticulo).val(codigo);
        $(ptrnombrearticulo).val(nombre);
        $(ptrunidadmedida).val(unidadmedidaAplicada || unidadmedida);
        $(ptrcategoria_id).val(categoria_id);
        $(ptrsubcategoria_id).val(subcategoria_id);

        actualizarLinkEditarArticulo($ctxArt, seleccion);

        $("#articulo_id").val(seleccion);
        $("#descripcionarticulo").val(nombre);
        $("#codigoarticulo").val(codigo);

        if (window.rellenaAtributosArticuloOrdenProduccion) {
            $.get(carpetaBase + '/stock/leerunarticulo/' + seleccion, function (dataArticulo) {
                if (dataArticulo) {
                    window.rellenaAtributosArticuloOrdenProduccion(dataArticulo);
                }
            });
        }

        if (window.onArticuloSeleccionado) {
            $.get(carpetaBase + '/stock/leerunarticulo/' + seleccion, function (dataArticulo) {
                if (dataArticulo) {
                    var $trModal = (ptrarticulo_id && ptrarticulo_id.length)
                        ? consultaArticuloContextoLinea(ptrarticulo_id)
                        : $();
                    window.onArticuloSeleccionado(dataArticulo, { row: $trModal });
                    if ($trModal.closest('#tabla-articulos-requisicion').length) {
                        $trModal.trigger('req:articulo-linea-cargado', [dataArticulo]);
                    }
                }
            });
        }

        var $trElegida = (ptrarticulo_id && ptrarticulo_id.length)
            ? consultaArticuloContextoLinea(ptrarticulo_id)
            : $();
        var esPosGastronomia = $trElegida.is('#tr-gastro-linea-articulo')
            || $trElegida.closest('#tr-gastro-linea-articulo').length > 0
            || $trElegida.closest('.cm-campo-articulo-carga, #cm-campo-articulo-carga').length > 0;
        $('#consultaarticuloModal').off('hidden.bs.modal.consultaArtFocusCant').one('hidden.bs.modal.consultaArtFocusCant', function () {
            if (esPosGastronomia) {
                return;
            }
            enfocarCantidadLineaArticulo($trElegida, unidadmedidaAplicada || unidadmedida);
        });
        $('#consultaarticuloModal').modal('hide');

        // Si es salamin tira saca opciones que no van del descuento
        if (window.armaSelectDescuentoVenta) {
            armaSelectDescuentoVenta(ptrarticulo_id);
        }

        if (window.asignaPrecio && ptrarticulo_id && ptrarticulo_id.length) {
            var articuloIdElige = $(this).parents('tr').find('td.articulo_id').first().text().trim();
            if (!articuloIdElige) {
                articuloIdElige = String(seleccion).trim();
            }
            asignaPrecio(ptrarticulo_id[0], articuloIdElige, '');
        }
    });

    $('#articulo_id').on('change', function (event) {
        event.preventDefault();

        // Lee servicio terrestre por codigo
        let articulo_id = $("#articulo_id").val();
        let url_res = carpetaBase+'/stock/leerunarticulo/'+articulo_id;

        $.get(url_res, function(data){
            if (data)
            {
                $("#articulo_id").val(data.id);
                $("#descripcionarticulo").val(data.descripcion);

                $.each(data.unidadesdemedidas, function(index,value){
                    if (index == 'abreviatura')
                        $("#unidadmedida").val(value);
                });

            }
        });

        setTimeout(() => {
        }, 1000);

    });

    $(document).off('change.ocArticuloIdLinea', '.articulo_id').on('change.ocArticuloIdLinea', '.articulo_id', function (event) {
        event.preventDefault();
        var ptrrenglon = this;
        var $ctx = consultaArticuloContextoLinea(ptrrenglon);

        // Lee concepto gasto
        let articulo_id = $(this).val();
        let url_res = carpetaBase+'/stock/leerunarticulo/'+articulo_id;

        $.get(url_res, function(data){
            if (data)
            {
                $ctx.find('.articulo_id').val(data.id);
                $ctx.find('.descripcionarticulo').val(data.descripcion);

                $.each(data.unidadesdemedidas, function(index,value){
                    if (index == 'abreviatura')
                        $ctx.find('.unidadmedida').val(value);
                });

                $("#articulo_id").val(data.id);
                $("#descripcionarticulo").val(data.descripcion);
                $("#unidadmedida").val(data.unidadmedida);
            }
        });

        setTimeout(() => {
        }, 1000);

    });

    $(document).off('change.ocCodigoArticuloLinea', '.codigoarticulo').on('change.ocCodigoArticuloLinea', '.codigoarticulo', function (event) {
        event.preventDefault();
        var ptrrenglon = this;
        var $tr = consultaArticuloContextoLinea(ptrrenglon);
        if ($tr.closest('#form-ajuste-precios').length) {
            return;
        }

        let sku = ($(this).val() || '').trim();
        if (!sku) {
            $tr.find('.articulo_id').val('');
            $tr.find('.descripcionarticulo').val('');
            return;
        }

        var extrasSku = [];
        if (consultaArticuloRequiereSoloFacturable($tr)) {
            extrasSku.push('solo_facturable=1');
        }
        if ($tr.closest('#tabla-articulos-requisicion').length) {
            extrasSku.push('excluir_insumo_venta=1');
        }
        if ($tr.closest('#tabla-articulos-ordencompra').length) {
            extrasSku.push('excluir_sku_compra_agg=1');
        }
        var clienteRestriccionLinea = consultaArticuloClienteRestriccionId($tr);
        if (clienteRestriccionLinea > 0) {
            extrasSku.push('cliente_id=' + encodeURIComponent(String(clienteRestriccionLinea)));
        }
        let url_res = urlLeerArticuloPorSku(sku, extrasSku.join('&'));

        $.get(url_res, function (data) {
            if (!data || !data.id) {
                if (data && data.excluido) {
                    $tr.find('.articulo_id').val('');
                    $tr.find('.descripcionarticulo').val('');
                    $tr.find('.codigoarticulo, .codigoarticulolocal').val('');
                    alert(data.mensaje || 'Ese artículo no se puede cargar.');
                    $tr.find('.codigoarticulo').first().focus();
                    return;
                }
                avisarArticuloSkuNoEncontrado($tr, $(ptrrenglon), consultaArticuloRequiereSoloFacturable($tr)
                    ? 'No se encontró artículo facturable con ese SKU.'
                    : 'No se encontró artículo con ese SKU.');
                return;
            }

            $tr.find('.articulo_id').val(data.id);
            $tr.find('.descripcionarticulo').val(data.descripcion);
            $tr.find('.categoria_id').val(data.categoria_id);
            $tr.find('.subcategoria_id').val(data.subcategoria_id);
            actualizarLinkEditarArticulo($tr, data.id);

            let unidadmedida = aplicarUnidadMedidaLineaArticulo(
                $tr,
                data.unidadmedida_id,
                abreviaturaUnidadMedidaArticulo(data)
            );

            $("#articulo_id").val(data.id);
            $("#descripcionarticulo").val(data.descripcion);
            $("#nombrearticulo").val(data.descripcion);
            $("#unidadmedida").val(unidadmedida);
            $("#codigoarticulo").val(data.sku);

            if (window.asignaPrecio) {
                asignaPrecio(ptrrenglon, data.id, '');
            }

            if (window.controlDescuento) {
                if (!controlDescuento(ptrrenglon))
                {
                    alert("No puede cargar el artículo");
                    borraRenglon();
                }
            }

            if (window.armaSelectDescuentoVenta) {
                armaSelectDescuentoVenta(ptrrenglon);
            }

            if (window.rellenaAtributosArticuloOrdenProduccion) {
                window.rellenaAtributosArticuloOrdenProduccion(data);
            }

            if (window.onArticuloSeleccionado) {
                window.onArticuloSeleccionado(data, { row: $tr });
            }

            if ($tr.closest('#tabla-articulos-requisicion').length) {
                $tr.trigger('req:articulo-linea-cargado', [data]);
            }

            var enterNav = $(ptrrenglon).data('enter-borrar-si-falta');
            $(ptrrenglon).removeData('enter-borrar-si-falta');
            if (enterNav && $tr.closest('#tabla-items-movimientostock').length
                && typeof window.msEnfocarSiguienteCampoFila === 'function') {
                window.msEnfocarSiguienteCampoFila(ptrrenglon);
            } else if (enterNav && $tr.closest('#itemspedido-table').length
                && typeof window.facturaEnfocarSiguienteCampoFila === 'function') {
                window.facturaEnfocarSiguienteCampoFila(ptrrenglon);
            } else {
                enfocarCantidadLineaArticulo($tr, unidadmedida);
            }
        }).fail(function () {
            avisarArticuloSkuNoEncontrado($tr, $(ptrrenglon), 'No se encontró artículo con ese SKU.');
        });

        setTimeout(() => {
        }, 1000);

    });    

    $('#codigoarticulo').on('change', function (event) {
        event.preventDefault();

        let sku = $(this).val();
        let $ctxCodigo = consultaArticuloContextoLinea(this);
        if (!$ctxCodigo.length) {
            $ctxCodigo = $(this).closest('form');
        }
        let url_res = urlLeerArticuloPorSku(sku);

        $.get(url_res, function(data){
            if (data)
            {
                $("#articulo_id").val(data.id);
                $("#descripcionarticulo").val(data.descripcion);
                $("#nombrearticulo").val(data.descripcion);
                $("#unidadmedida").val(aplicarUnidadMedidaLineaArticulo(
                    $ctxCodigo,
                    data.unidadmedida_id,
                    abreviaturaUnidadMedidaArticulo(data)
                ) || abreviaturaUnidadMedidaArticulo(data));
                $("#codigoarticulo").val(data.sku);

                if (window.rellenaAtributosArticuloOrdenProduccion) {
                    window.rellenaAtributosArticuloOrdenProduccion(data);
                }
            }
        });

        setTimeout(() => {
        }, 1000);

    });        

}

$(function () {
    $('tr, .tm-articulo-campo').each(function () {
        var $ctx = $(this);
        var articuloId = parseInt($ctx.find('.articulo_id').val(), 10) || 0;
        if (articuloId > 0 && (
            $ctx.find('.btn-link-articulo').length
            || $ctx.find('a[href*="editar_articulo"], a[href*="/stock/articulo/"][href*="/editar"]').not('.btn-link-articulo-destino').length
        )) {
            actualizarLinkEditarArticulo($ctx, articuloId);
        }
    });
});


