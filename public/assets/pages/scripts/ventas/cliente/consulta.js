var ptrcliente_id;
var ptrnombrecliente;
var CONSULTA_CLIENTE_MODALIDAD_STORAGE = 'anitaerp.consulta_cliente_modalidad';
var ultimaConsultaClienteTermino = '';
var ultimaConsultaClienteModalidad = 'generica';
var ultimoDatosClienteHtml = '';
var consultaClienteModalAbriendo = false;
var leeClienteEnCursoClave = '';
var clienteInvalidoAvisadoClave = '';

function normalizarModalidadConsultaCliente(valor) {
    return String(valor || '').trim() === 'nombre_empieza' ? 'nombre_empieza' : 'generica';
}

function leerModalidadConsultaClientePersistida() {
    try {
        if (window.localStorage) {
            return normalizarModalidadConsultaCliente(localStorage.getItem(CONSULTA_CLIENTE_MODALIDAD_STORAGE));
        }
    } catch (e) {
        // sin storage
    }
    return 'generica';
}

function persistirModalidadConsultaCliente(modalidad) {
    var v = normalizarModalidadConsultaCliente(modalidad);
    ultimaConsultaClienteModalidad = v;
    try {
        if (window.localStorage) {
            localStorage.setItem(CONSULTA_CLIENTE_MODALIDAD_STORAGE, v);
        }
    } catch (e) {
        // sin storage
    }
    return v;
}

ultimaConsultaClienteModalidad = leerModalidadConsultaClientePersistida();

if (typeof window.clienteEstaHabilitadoParaFacturacion !== 'function') {
    window.clienteEstaHabilitadoParaFacturacion = function (estado) {
        var e = String(estado || '').toUpperCase();
        return e === '0' || e === 'R';
    };
}

window.clienteDespachoId = function () {
    return parseInt(window.CLIENTE_DESPACHO_ID || 0, 10) || 0;
};

window.clienteEsDespacho = function (clienteId) {
    var id = window.clienteDespachoId();
    return id > 0 && parseInt(clienteId, 10) === id;
};

window.mensajeClienteDespachoNoFacturable = function () {
    return 'El cliente DESPACHO no se factura. Use Transferir al despacho.';
};

window.bloquearClienteDespachoEnFacturacion = function (clienteId) {
    if (!window.CLIENTE_DESPACHO_NO_FACTURAR) {
        return false;
    }
    if (!window.clienteEsDespacho(clienteId)) {
        return false;
    }
    if (typeof window.limpiarSeleccionClienteOperacion === 'function') {
        window.limpiarSeleccionClienteOperacion();
    } else if (typeof window.invalidarEstadoPadronOperacion === 'function') {
        window.invalidarEstadoPadronOperacion();
    }
    alert(window.mensajeClienteDespachoNoFacturable());
    $('#codigocliente').focus();
    return true;
};

function enfocarCampoTrasClienteCargado() {
    var $fceWrap = $('#fce-nc-mostrador-wrap');
    if ($fceWrap.length && !$fceWrap.hasClass('d-none') && $('#fce_comprobante_referenciado').length) {
        $('#fce_comprobante_referenciado').focus();
        return;
    }
    // Pedido / factura: después del cliente sigue el vendedor.
    if ($('#codigovendedor').length && $('#codigovendedor').is(':visible')) {
        $('#codigovendedor').trigger('focus');
        return;
    }
    if ($('#vendedor_id').length && $('#vendedor_id').is(':visible')) {
        $('#vendedor_id').trigger('focus');
        return;
    }
    if ($('#codigotransporte').length > 0) {
        $('#codigotransporte').trigger('focus');
        return;
    }
    if ($('#acc-workbench').length && $('#acc-fecha').length) {
        $('#acc-fecha').trigger('focus');
    }
}

function mensajeInicialConsultaCliente() {
    return '<tr><td colspan="8" class="text-muted">Ingrese al menos 2 caracteres para buscar.</td></tr>';
}

function modalidadConsultaClienteActual() {
    var $sel = $('#consulta_cliente_modalidad');
    if (!$sel.length) {
        return ultimaConsultaClienteModalidad || 'generica';
    }
    return normalizarModalidadConsultaCliente($sel.val() || ultimaConsultaClienteModalidad || 'generica');
}

function aplicarModalidadConsultaClienteEnSelect(modalidad) {
    var $sel = $('#consulta_cliente_modalidad');
    if (!$sel.length) {
        return;
    }
    $sel.val(normalizarModalidadConsultaCliente(modalidad || ultimaConsultaClienteModalidad || 'generica'));
}

function procesoEsNotaCreditoMostrador() {
    var form = document.getElementById('formgeneral');
    if (form && form.getAttribute('data-factura-proceso') === 'nc') {
        return true;
    }
    if (typeof window.facturaTipoEsNotaCreditoMostrador === 'function') {
        return !!window.facturaTipoEsNotaCreditoMostrador();
    }
    return false;
}

function clienteAutorizaNotaCreditoValor(valor) {
    var t = String(valor == null ? '' : valor).trim().toLowerCase();
    return t === 'emite nota de credito' || t === 's';
}

function urlEditarClienteModalConsulta(clienteId) {
    var id = parseInt(clienteId, 10) || 0;
    if (id <= 0) {
        return '';
    }
    return carpetaBase + '/ventas/cliente/' + id + '/editar?origen=modal_consulta&vista=consulta';
}

/**
 * Modal (no alert) cuando el cliente no tiene «Emite NC»: permite abrir el ABM en solapa.
 */
function avisarClienteSinEmiteNc(data, clave) {
    var cfg = window.NOTA_CREDITO_CLIENTE || {};
    var mensaje = cfg.mensaje
        || 'Este cliente no está autorizado a nota de crédito. Hay que habilitar «Emite NC» en la ficha del cliente.';
    var clienteId = parseInt(data && data.id, 10) || 0;
    var etiqueta = $.trim(
        (data && data.codigo ? String(data.codigo) + ' — ' : '')
        + (data && data.nombre ? String(data.nombre) : '')
    );
    var $modal = $('#modalAvisoClienteEmiteNc');

    if (!$modal.length) {
        avisarClientePolitica(mensaje, clave);
        return;
    }

    if (clienteInvalidoAvisadoClave === clave) {
        return;
    }
    clienteInvalidoAvisadoClave = clave;
    $('#codigocliente').attr('data-cliente-invalido', '1');

    $modal.find('#modal-aviso-emite-nc-mensaje').text(mensaje);
    $modal.find('#modal-aviso-emite-nc-cliente').text(etiqueta);

    var $abrir = $modal.find('#modal-aviso-emite-nc-abrir');
    var $ayuda = $modal.find('#modal-aviso-emite-nc-ayuda-abm');
    var puedeAbrir = !!cfg.puede_abrir_abm && clienteId > 0;
    var url = puedeAbrir ? urlEditarClienteModalConsulta(clienteId) : '';
    if (url) {
        $abrir.attr('href', url).removeClass('d-none');
        $ayuda.removeClass('d-none');
    } else {
        $abrir.attr('href', '#').addClass('d-none');
        $ayuda.addClass('d-none');
    }

    if (typeof window.liberarPantallaModalesBloqueados === 'function') {
        window.liberarPantallaModalesBloqueados();
    }
    setTimeout(function () {
        $modal.off('hidden.bs.modal.emiteNc').one('hidden.bs.modal.emiteNc', function () {
            $('#codigocliente').trigger('focus');
        });
        $modal.modal('show');
    }, 0);
}

/**
 * El Bierzo: al cargar cliente en NC, cortar si no tiene «Emite NC».
 * @return {boolean} true si puede seguir
 */
function validarClienteEmiteNcAlCargar(data, clave) {
    var cfg = window.NOTA_CREDITO_CLIENTE || {};
    if (!cfg.exige) {
        return true;
    }
    if (!procesoEsNotaCreditoMostrador()) {
        return true;
    }
    if (clienteAutorizaNotaCreditoValor(data && data.emitenotadecredito)) {
        return true;
    }
    if (typeof window.limpiarSeleccionClienteOperacion === 'function') {
        window.limpiarSeleccionClienteOperacion();
    } else if (typeof window.invalidarEstadoPadronOperacion === 'function') {
        window.invalidarEstadoPadronOperacion();
    }
    avisarClienteSinEmiteNc(data, clave);
    $('#codigocliente').attr('data-cliente-invalido', '1');
    return false;
}

function parsearHtmlConsultaCliente(respuesta) {
    const resp = String(respuesta || '').replace(/\\/g, '');
    try {
        const parsed = JSON.parse(resp);
        return parsed.data || '';
    } catch (e) {
        return resp;
    }
}

function guardarUltimaConsultaCliente(termino, html, modalidad) {
    ultimaConsultaClienteTermino = termino;
    persistirModalidadConsultaCliente(modalidad || modalidadConsultaClienteActual());
    ultimoDatosClienteHtml = html;
}

function restaurarUltimaConsultaClienteEnModal() {
    aplicarModalidadConsultaClienteEnSelect(ultimaConsultaClienteModalidad || leerModalidadConsultaClientePersistida());
    if (ultimoDatosClienteHtml) {
        $('#consultacliente').val(ultimaConsultaClienteTermino);
        $('#datoscliente').html(ultimoDatosClienteHtml);
        return;
    }
    $('#consultacliente').val('');
    $('#datoscliente').html(mensajeInicialConsultaCliente());
}

/** Gastronomía y otras pantallas sin fila tr: resuelve inputs destino desde el botón lupa. */
function resolverPtrClienteDesdeBoton($btn) {
    var $gastro = $btn.closest('.gastro-campo-consulta, .tm-cliente-campo');
    if ($gastro.length) {
        return {
            $id: $gastro.find('#cliente_id, .cliente_id').first(),
            $nombre: $gastro.find('#nombrecliente, .nombrecliente').first(),
            $codigo: $gastro.find('#codigocliente, .codigocliente').first(),
        };
    }
    var $tr = $btn.closest('tr');
    if ($tr.length) {
        return {
            $id: $tr.find('.cliente_id').first(),
            $nombre: $tr.find('.nombrecliente').first(),
            $codigo: $tr.find('.codigocliente').first(),
        };
    }
    return {
        $id: $('#cliente_id'),
        $nombre: $('#nombrecliente'),
        $codigo: $('#codigocliente'),
    };
}

function leerFilaClienteConsulta($link) {
    var $tr = $link.closest('tr');
    var $nombre = $tr.find('td.nombre').first().clone();
    $nombre.find('.badge').remove();
    return {
        id: $.trim($tr.find('td.id').first().text()),
        nombre: $.trim($nombre.text()),
        codigo: $.trim($tr.find('td.codigo').first().text()),
    };
}

function nombreClienteDisplayConCodigo(codigo, nombre) {
    codigo = codigo != null ? String(codigo).trim() : '';
    nombre = nombre != null ? String(nombre).trim() : '';
    // Descripción readonly: solo nombre (el código va en su propio input).
    return nombre || codigo;
}

function esConsultaClienteInternoDescuento() {
    if ($('#consultaclienteModal').data('gastroConsultaDestino') === 'interno') {
        return true;
    }
    return !!(ptrcliente_id && ptrcliente_id.length && ptrcliente_id.attr('id') === 'cliente_descuento_id');
}

function aplicarSeleccionClienteInternoDescuento(fila) {
    if (typeof aplicarClienteInternoDescuentoEnPantalla === 'function') {
        aplicarClienteInternoDescuentoEnPantalla({
            id: fila.id,
            codigo: fila.codigo,
            nombre: fila.nombre,
        });
        return;
    }
    $('#cliente_descuento_id').val(fila.id || '');
    $('#codigocliente_descuento').val(fila.codigo || '');
    $('#nombrecliente_descuento').val(fila.nombre || '');
}

function aplicarSeleccionClienteFactura(fila) {
    if (typeof window.onClienteElegidoEnConsulta === 'function'
        && window.onClienteElegidoEnConsulta(fila) === true) {
        return;
    }
    if (typeof window.gastroOnClienteFacturaElegido === 'function') {
        window.gastroOnClienteFacturaElegido(fila);
        return;
    }

    if ($.isNumeric(fila.id)) {
        leeUnCliente(fila.id, 0);
        return;
    }

   	if (ptrcliente_id && ptrcliente_id.length) {
        ptrcliente_id.val(fila.id);
    }
    if (ptrnombrecliente && ptrnombrecliente.length) {
        ptrnombrecliente.val(nombreClienteDisplayConCodigo(fila.codigo, fila.nombre));
    }
   	if (ptrcliente_id && ptrcliente_id.length) {
        var $cod = ptrcliente_id.closest('.gastro-campo-consulta, tr, .form-group').find('#codigocliente, .codigocliente').first();
        if ($cod.length) {
            $cod.val(fila.codigo);
        }
    } else {
        $('#cliente_id').val(fila.id);
        $('#nombrecliente').val(nombreClienteDisplayConCodigo(fila.codigo, fila.nombre));
        if ($('#codigocliente').length) {
            $('#codigocliente').val(fila.codigo);
        }
    }
    if ($('#codigocliente').length && fila.codigo) {
        $('#codigocliente').val(fila.codigo);
    }
    if ($('#acc-workbench').length) {
        $('#cliente_id').trigger('change.cpClienteCargado');
    }
}

function esTeclaF1Cliente(e) {
    return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
}

function esInputCodigoCliente(el) {
    if (!el || !el.classList) {
        return false;
    }
    if (el.id === 'consultacliente') {
        return false;
    }
    return el.classList.contains('codigocliente') || el.id === 'codigocliente';
}

function modalConsultaClienteAbierto() {
    var m = document.getElementById('consultaclienteModal');
    return !!(m && (m.classList.contains('show') || m.classList.contains('in')));
}

function consultaClienteModalEnUso() {
    return consultaClienteModalAbriendo || modalConsultaClienteAbierto();
}

function abrirModalConsultaClienteDesdeInput($input) {
    consultaClienteModalAbriendo = true;
    var $origen = $input;
    var $btn = $input.closest('.tm-cliente-campo, .gastro-campo-consulta, #div-cliente, .form-group, tr')
        .find('button.consultacliente')
        .first();
    if ($btn.length) {
        $origen = $btn;
    }
    var ctx = resolverPtrClienteDesdeBoton($origen);
    ptrcliente_id = ctx.$id;
    ptrnombrecliente = ctx.$nombre;
    $('#consultaclienteModal').data('gastroConsultaDestino', 'factura');
    $('#consultaclienteModal').modal('show');
}

function aceptarCodigoClienteDesdeInput($input) {
    if (consultaClienteModalEnUso()) {
        return;
    }
    var codigo = String($input.val() || '').trim();
    $input.removeAttr('data-cliente-invalido');
    clienteInvalidoAvisadoClave = '';
    if (codigo === '') {
        var $id = $input.closest('.tm-cliente-campo, .gastro-campo-consulta, .form-group, tr').find('#cliente_id, .cliente_id').first();
        if (!$id.length) {
            $id = $('#cliente_id');
        }
        $id.val('');
        $input.closest('.tm-cliente-campo, .gastro-campo-consulta, .form-group, tr').find('#nombrecliente, .nombrecliente').first().val('');
        if ($('#acc-workbench').length) {
            $('#cliente_id').trigger('change.cpClienteCargado');
        }
        if ($input.prop('required') && $input.get(0) && typeof $input.get(0).reportValidity === 'function') {
            $input.get(0).reportValidity();
        }
        return;
    }
    leeUnCliente(0, codigo, true);
}

function enfocarBuscadorConsultaCliente() {
    var input = document.getElementById('consultacliente');
    if (!input || input.disabled) {
        return;
    }
    window.setTimeout(function () {
        if (!modalConsultaClienteAbierto()) {
            return;
        }
        input.focus();
        if (input.value && typeof input.select === 'function') {
            input.select();
        }
    }, 0);
}

/** Enter en el buscador: elige solo si la búsqueda dejó un único cliente. */
function elegirUnicoClienteDelModal() {
    var $btns = $('#datoscliente .eligeconsultacliente');
    if ($btns.length !== 1) {
        return false;
    }
    $btns.trigger('click');
    return true;
}

function clicFueraDeAccionConsulta(event) {
    return $(event.target).closest('a, button, input, label').length === 0;
}

function manejarF1CodigoClienteCapture(e) {
    if (!esTeclaF1Cliente(e)) {
        return;
    }
    var target = e.target;
    if (!esInputCodigoCliente(target)) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    if (!$('#consultaclienteModal').length) {
        return;
    }
    if (modalConsultaClienteAbierto()) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    abrirModalConsultaClienteDesdeInput($(target));
}

if (!window.__clienteF1CaptureActivo) {
    document.addEventListener('keydown', manejarF1CodigoClienteCapture, true);
    window.__clienteF1CaptureActivo = true;
}

function manejarEnterCodigoClienteCapture(e) {
    if (!(e && (e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13))) {
        return;
    }
    var target = e.target;
    if (!esInputCodigoCliente(target)) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    if (consultaClienteModalEnUso()) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    var $input = $(target);
    $input.data('cli-enter-procesado', 1);
    aceptarCodigoClienteDesdeInput($input);
}

if (!window.__clienteEnterCaptureActivo) {
    document.addEventListener('keydown', manejarEnterCodigoClienteCapture, true);
    window.__clienteEnterCaptureActivo = true;
}

function manejarEnterBuscadorClienteCapture(e) {
    if (!(e && (e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13))) {
        return;
    }
    var target = e.target;
    if (!target || target.id !== 'consultacliente') {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    if (!elegirUnicoClienteDelModal()) {
        buscar_datos_cliente(target.value);
    }
}

if (!window.__clienteEnterModalCaptureActivo) {
    document.addEventListener('keydown', manejarEnterBuscadorClienteCapture, true);
    window.__clienteEnterModalCaptureActivo = true;
}

function buscar_datos_cliente(consulta) {
    var termino = (consulta != null && consulta !== undefined) ? String(consulta).trim() : '';
    var modalidad = modalidadConsultaClienteActual();
    var token = $('meta[name="csrf-token"]').attr('content')
        || ($('input[name="_token"]').first().val() || '');

    $.ajax({
        url: carpetaBase+'/ventas/consultacliente',
        type: 'POST',
        dataType: 'HTML',
	    headers: {
        	'X-CSRF-TOKEN': token
    	},
        data: {
            consulta: termino,
            modalidad: modalidad,
            _token: token,
            omitir_cliente_despacho: window.CLIENTE_DESPACHO_NO_FACTURAR ? 1 : 0,
            contexto: (window.clientePoliticaComercial && window.clientePoliticaComercial.contexto)
                ? window.clientePoliticaComercial.contexto()
                : (window.CLIENTE_CONSULTA_CONTEXTO || 'consultar'),
        },
    })
    .done (function(respuesta) {
        const html = parsearHtmlConsultaCliente(respuesta);
        $("#datoscliente").html(html);
        if (termino !== '') {
            guardarUltimaConsultaCliente(termino, html, modalidad);
        }
    })
    .fail (function(jqXHR) {
        console.log('error consulta cliente', jqXHR && jqXHR.status);
        $("#datoscliente").html('<tr><td colspan="8" class="text-danger">No se pudo consultar clientes. Recargue la pantalla e intente de nuevo.</td></tr>');
    });
}

// Si pulsamos tecla enter en un Input no envia formulario
$("input").keydown(function (e){
    if (e.which !== 13 && e.key !== 'Enter') {
        return;
    }
    if ($(this).is('.codigotransporte, .codigocliente, .codigovendedor, .codigodeposito')) {
        return;
    }
    e.preventDefault();
    return false;
  });

$(document).on('keyup', '#consultacliente', function () {
    var valor = String($(this).val() || '').trim();
    if (valor === '' && ultimoDatosClienteHtml) {
        $('#datoscliente').html(ultimoDatosClienteHtml);
        return;
    }
    buscar_datos_cliente(valor);
});

$(document).on('change', '#consulta_cliente_modalidad', function () {
    persistirModalidadConsultaCliente($(this).val());
    var valor = String($('#consultacliente').val() || '').trim();
    ultimoDatosClienteHtml = '';
    if (valor === '') {
        $('#datoscliente').html(mensajeInicialConsultaCliente());
        return;
    }
    buscar_datos_cliente(valor);
});

function activa_eventos_consultacliente()
{
    aplicarModalidadConsultaClienteEnSelect(ultimaConsultaClienteModalidad || leerModalidadConsultaClientePersistida());

    $(document)
        .off('click.consultaClienteAbrir', '.consultacliente')
        .on('click.consultaClienteAbrir', '.consultacliente', function (event) {
            if ($(this).closest('#datoscliente').length) {
                return;
            }
            event.preventDefault();
            consultaClienteModalAbriendo = true;
            var ctx = resolverPtrClienteDesdeBoton($(this));
            ptrcliente_id = ctx.$id;
            ptrnombrecliente = ctx.$nombre;
            $('#consultaclienteModal').data('gastroConsultaDestino', 'factura');
            $('#consultaclienteModal').modal('show');
        });

    $('#consultaclienteModal')
        .off('shown.bs.modal.consultaCliente hidden.bs.modal.consultaCliente')
        .on('shown.bs.modal.consultaCliente', function () {
            consultaClienteModalAbriendo = false;
            restaurarUltimaConsultaClienteEnModal();
            enfocarBuscadorConsultaCliente();
        })
        .on('hidden.bs.modal.consultaCliente', function () {
            consultaClienteModalAbriendo = false;
        });

    $('#consultaclienteModal form')
        .off('submit.consultaCliente')
        .on('submit.consultaCliente', function (e) {
            e.preventDefault();
        });

    $(document)
        .off('keydown.consultaClienteEnterModal', '#consultacliente')
        .on('keydown.consultaClienteEnterModal', '#consultacliente', function (e) {
            if (e.which !== 13 && e.key !== 'Enter') {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            if (!elegirUnicoClienteDelModal()) {
                buscar_datos_cliente($(this).val());
            }
        });

    $(document)
        .off('keydown.clienteF1Consulta', '.codigocliente, #codigocliente')
        .on('keydown.clienteF1Consulta', '.codigocliente, #codigocliente', function (e) {
            if (!esTeclaF1Cliente(e)) {
                return;
            }
            if (this.readOnly || this.disabled) {
                return;
            }
            if (modalConsultaClienteAbierto()) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            abrirModalConsultaClienteDesdeInput($(this));
        });

    $('#aceptaconsultaclienteModal')
        .off('click.consultaCliente')
        .on('click.consultaCliente', function () {
            $('#consultaclienteModal').modal('hide');
        });

    $(document)
        .off('click.filaConsultaCliente', '#datoscliente tr')
        .on('click.filaConsultaCliente', '#datoscliente tr', function (event) {
            if (!clicFueraDeAccionConsulta(event)) {
                return;
            }
            var $btn = $(this).find('.eligeconsultacliente').first();
            if (!$btn.length) {
                return;
            }
            event.preventDefault();
            $btn.trigger('click');
        });

    $(document)
        .off('click.eligeConsultaCliente', '.eligeconsultacliente')
        .on('click.eligeConsultaCliente', '.eligeconsultacliente', function (event) {
            event.preventDefault();

            var fila = leerFilaClienteConsulta($(this));
            if (!fila.id) {
                return;
            }

            if (esConsultaClienteInternoDescuento()) {
                aplicarSeleccionClienteInternoDescuento(fila);
                $('#consultaclienteModal').modal('hide');
                return;
            }

            aplicarSeleccionClienteFactura(fila);
            $('#consultaclienteModal').modal('hide');
        });

    // Si cambia el filtro blanquea el modal
    $('#areadestino_id')
        .off('change.consultaClienteFiltro')
        .on('change.consultaClienteFiltro', function (event) {
            event.preventDefault();
            $("#datoscliente").html("");
        });

    $('#cliente_id')
        .off('change.consultaClienteId')
        .on('change.consultaClienteId', function (event) {
            event.preventDefault();

            if ($('#acc-workbench').length) {
                return;
            }

            // El pedido Ferli elige el cliente del documento en un select.
            // La factura de la sesión usa otro campo; no resolver acá.
            if ($(this).is('select')) {
                return;
            }

            let cliente_id = $("#cliente_id").val();

            if ($.isNumeric(cliente_id)) {
                leeUnCliente(cliente_id, 0);
            } else {
                $("#nombrecliente").val("");
            }
        });

    $('#codigocliente')
        .off('change.consultaClienteCodigo input.consultaClienteCodigo blur.consultaClienteCodigo')
        .on('input.consultaClienteCodigo', function () {
            clienteInvalidoAvisadoClave = '';
            $(this).removeAttr('data-cliente-invalido');
        })
        .on('blur.consultaClienteCodigo', function () {
            if ($(this).data('cli-enter-procesado')) {
                $(this).removeData('cli-enter-procesado');
            }
        })
        .on('change.consultaClienteCodigo', function (event) {
            event.preventDefault();

            if ($(this).data('cli-enter-procesado')) {
                $(this).removeData('cli-enter-procesado');
                return;
            }

            if (consultaClienteModalEnUso()) {
                return;
            }

            let codigocliente = String($("#codigocliente").val() || '').trim();

            if (codigocliente === '') {
                $("#nombrecliente").val("");
                return;
            }

            leeUnCliente(0, codigocliente, true);
        });

    $('.cliente_id')
        .off('change.consultaClienteFila')
        .on('change.consultaClienteFila', function (event) {
        event.preventDefault();
        var ptrrenglon = this;
        let areadestino_id = $("#areadestino_id").val();

        let cliente_id = $(this).val();
        let url_res = carpetaBase+'/ventas/leeruncliente/'+cliente_id;

        $(ptrrenglon).parents("tr").find(".cliente_id").val("");
        $(ptrrenglon).parents("tr").find(".codigocliente").val("");
		$(ptrrenglon).parents("tr").find(".nombrecliente").val("");        

        $("#cliente_id").val("");
        $("#nombrecliente").val("");        

        $.get(url_res, function(data){
            if (data)
            {
                if (data.areadestino_id != areadestino_id)
                    alert('No coincide area de destino');
                else
                {
                    $(ptrrenglon).parents("tr").find(".cliente_id").val(data.id);
                    $(ptrrenglon).parents("tr").find(".codigocliente").val(data.codigo);
                    $(ptrrenglon).parents("tr").find(".nombrecliente").val(nombreClienteDisplayConCodigo(data.codigo, data.nombre));

                    $("#cliente_id").val(data.id);
                    $("#nombrecliente").val(nombreClienteDisplayConCodigo(data.codigo, data.nombre));
                }
            }
        });

        setTimeout(() => {
        }, 1000);

    });

}

function invocarDatosClienteTrasSeleccion(clienteId, dataInmediato) {
    if (dataInmediato && typeof window.aplicarVendedorDesdeCliente === 'function') {
        window.aplicarVendedorDesdeCliente(dataInmediato);
    } else if (dataInmediato && typeof window.aplicarVendedorPedidoDesdeCliente === 'function') {
        window.aplicarVendedorPedidoDesdeCliente(dataInmediato);
    }

    if (typeof completaDatosCliente === 'function') {
        completaDatosCliente();
        return;
    }

    if (!clienteId || typeof asignaDatosCliente !== 'function') {
        return;
    }

    if (typeof completarCliente_Entrega === 'function') {
        completarCliente_Entrega(clienteId, true);
    }
    asignaDatosCliente(clienteId, true);
    if (typeof muestraTipoSuspension === 'function') {
        setTimeout(function () {
            muestraTipoSuspension();
        }, 1500);
    }
}

function claveConsultaCliente(cliente_id, codigocliente) {
    if (parseInt(cliente_id, 10) > 0) {
        return 'id:' + String(parseInt(cliente_id, 10));
    }
    return 'cod:' + String(codigocliente || '').trim();
}

function avisarClienteNoActivo(nombre, clave) {
    avisarClientePolitica('Cliente ' + nombre + ' no habilitado para esta operación', clave);
}

function avisarClientePolitica(mensaje, clave) {
    if (clienteInvalidoAvisadoClave === clave) {
        return;
    }
    clienteInvalidoAvisadoClave = clave;
    $('#codigocliente').attr('data-cliente-invalido', '1');
    if (typeof window.liberarPantallaModalesBloqueados === 'function') {
        window.liberarPantallaModalesBloqueados();
    }
    setTimeout(function () {
        alert(mensaje);
    }, 0);
}

function leeUnCliente(cliente_id, codigocliente, avisar)
{
    if ($.isNumeric(cliente_id))
    {
        var clave = claveConsultaCliente(cliente_id, codigocliente);
        if (leeClienteEnCursoClave === clave) {
            return;
        }
        leeClienteEnCursoClave = clave;
        if (cliente_id > 0)
            var url_res = carpetaBase+'/ventas/leeruncliente/'+cliente_id;
        else
            var url_res = carpetaBase+'/ventas/leerunclienteporcodigo/'+codigocliente;

        $.get(url_res).done(function(data){
            if (data)
            {
                if (window.clienteConsultaModoFiltro) {
                    $('#codigocliente').val(data.codigo);
                    $('#cliente_id').val(data.id);
                    $('#nombrecliente').val(data.nombre || '');
                    return;
                }
                if (window.bloquearClienteDespachoEnFacturacion(data.id)) {
                    return;
                }
                if (!validarClienteEmiteNcAlCargar(data, clave)) {
                    return;
                }
                var politica = data.politica_comercial || null;
                if (window.clientePoliticaComercial) {
                    window.clientePoliticaComercial.setActual(politica);
                }
                var avisosEval = (window.clienteAvisos && typeof window.clienteAvisos.evaluar === 'function')
                    ? window.clienteAvisos.evaluar(data.avisos || [])
                    : { seguir: true, mensaje: '', avisos: [] };
                var contextoOp = (window.clientePoliticaComercial && window.clientePoliticaComercial.contexto)
                    ? window.clientePoliticaComercial.contexto()
                    : 'consultar';
                var permiteContexto = !window.clientePoliticaComercial
                    || window.clientePoliticaComercial.permiteOperacion(contextoOp, politica);
                if (!permiteContexto || !avisosEval.seguir)
                {
                    if (typeof window.limpiarSeleccionClienteOperacion === 'function') {
                        window.limpiarSeleccionClienteOperacion();
                    } else if (typeof window.invalidarEstadoPadronOperacion === 'function') {
                        window.invalidarEstadoPadronOperacion();
                    }
                    if (window.clienteAvisos) {
                        window.clienteAvisos.limpiar();
                    }
                    if (avisar || !avisosEval.seguir) {
                        var msg = !avisosEval.seguir
                            ? (avisosEval.mensaje || 'No se puede continuar con este cliente.')
                            : (window.clientePoliticaComercial
                                ? window.clientePoliticaComercial.mensaje(contextoOp, politica)
                                : ('Cliente ' + (data.nombre || '') + ' no habilitado para esta operación'));
                        avisarClientePolitica(msg, clave);
                    }
                    $('#codigocliente').attr('data-cliente-invalido', '1').trigger('focus');
                }
                else
                {
                    function aplicarDatosClienteEnFormulario() {
                        $('#codigocliente').val(data.codigo);
                        $("#cliente_id").val(data.id);
                        $("#nombrecliente").val(nombreClienteDisplayConCodigo(data.codigo, data.nombre));
                        $("#estadocliente").val(data.estado != null ? data.estado : '');
                        $("#tiposuspensioncliente_id").val(data.tiposuspension_id != null ? data.tiposuspension_id : '');
                        $("#tiposuspension_id").val(data.tiposuspension_id != null ? data.tiposuspension_id : '');
                        var nombreTipo = (data.tipossuspensioncliente && data.tipossuspensioncliente.nombre)
                            ? data.tipossuspensioncliente.nombre
                            : ((data.politica_comercial && data.politica_comercial.motivo) || '');
                        $("#nombretiposuspensioncliente").val(nombreTipo);

                        $("#domicilio").val(data.domicilio);
                        $("#codigopostal").val(data.codigopostal);
                        $("#nroinscripcion").val(data.numerodocumento);
                        $("#telefono").val(data.telefono);
                        $("#email").val(data.email);
                        $("#localidad_id").val(data.localidad_id);
                        $("#zonavta_id").val(data.zonavtas_id);

                        if (data.zonavtas != null)
                        {
                            $("#codigozonavta").val(data.zonavtas.codigo);
                            $("#nombrezonavta").val(data.zonavtas.nombre);
                        }

                        if (data.localidades != null)
                        {
                            $("#desc_localidad").val(data.localidad_id);

                            $("#localidad_id").empty();
                            $("#localidad_id").append('<option value=""></option>');
                            $("#localidad_id").append('<option value="'+data.localidad_id+'"selected>'+data.localidades['nombre']+'</option>');
                        }

                        $("#provincia_id").val(data.provincia_id);

                        if (data.provincias != null)
                            $("#desc_provincia").val(data.provincias['nombre']);

                        $("#pais_id").val(data.pais_id);

                        if (data.paises != null)
                            $("#desc_pais").val(data.paises['nombre']);

                        invocarDatosClienteTrasSeleccion(data.id, data);
                        enfocarCampoTrasClienteCargado();
                        if ($('#acc-workbench').length) {
                            $('#cliente_id').trigger('change.cpClienteCargado');
                        }
                    }

                    clienteInvalidoAvisadoClave = '';
                    $('#codigocliente').removeAttr('data-cliente-invalido');
                    aplicarDatosClienteEnFormulario();
                    window.__clienteAvisosIniciales = data.avisos || [];
                    if (window.clienteAvisos && typeof window.clienteAvisos.mostrar === 'function') {
                        window.clienteAvisos.mostrar(window.__clienteAvisosIniciales, data.id);
                    }

                    if (typeof window.validarPadronClientePostCarga === 'function') {
                        window.validarPadronClientePostCarga(data.id, {
                            condicionivaId: data.condicioniva_id,
                            estadoCliente: data.estado,
                        });
                    } else if (typeof window.ejecutarValidacionPadronOperacion === 'function'
                        && window.REQUIERE_VALIDACION_PADRON_OPERACION === true) {
                        window.ejecutarValidacionPadronOperacion(data.id, {
                            condicionivaId: data.condicioniva_id,
                            estadoCliente: data.estado,
                        });
                    }
                }
            }
            else
            {
                if (typeof window.limpiarSeleccionClienteOperacion === 'function') {
                    window.limpiarSeleccionClienteOperacion();
                } else {
                    $('#codigocliente').val('');
                    $('#nombrecliente').val('');
                    if (typeof window.invalidarEstadoPadronOperacion === 'function') {
                        window.invalidarEstadoPadronOperacion();
                    }
                }
                $('#codigocliente').focus();
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
                if (typeof window.limpiarSeleccionClienteOperacion === 'function') {
                    window.limpiarSeleccionClienteOperacion();
                } else {
                    $('#codigocliente').val('');
                    $('#nombrecliente').val('');
                    if (typeof window.invalidarEstadoPadronOperacion === 'function') {
                        window.invalidarEstadoPadronOperacion();
                    }
                }
                $('#codigocliente').focus();
        }).always(function () {
            if (leeClienteEnCursoClave === clave) {
                leeClienteEnCursoClave = '';
            }
        });
    } 
    else
        $("#nombrecliente").val("");
}

$(function () {
    if ($('.codigocliente').length || $('#consultaclienteModal').length) {
        activa_eventos_consultacliente();
    }
});

