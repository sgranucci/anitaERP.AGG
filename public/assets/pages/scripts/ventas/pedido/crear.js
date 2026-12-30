// Scripts para carga de pedidos

	var talles_txt;
	var medidas_txt;
	var precios_txt;
	var tallesid_txt;
	var cantidadmodal_txt;
	var nombre_modulo;
	var moduloElegido_id;
	var articuloxsku;
	var pedido_combinacion;
	var descripcion_articulo;
	var nombre_combinacion;
	var tbl_medidas;
	var medidas=[];
	var cantidades=[];
	var cantidades_por_modulo=[];
	var precios=[];
	var dpr=[];
	var dlp=[];
	var dii=[];
	var dmo=[];
	var totPares;
	var cantidad;
	var precio;
	var flAnulacionItem = false;
	var itemAnulacion;
	var itemAnulacionId;
	var botonAnulacion;
	var fl_tiene_entrega = false;
	var modulo_actual = 1;
	var codigoAnulacionOt;
	var idAnulacionOt;
	var motivoAnulacionOt
	var nombreClienteAnulacionOt;
	var itemAnulacionOt;
	var flFactura;
	var pedido_articulo_ids=[];
	var facturaPedidoFleteKilos = null;
	var cliente_id;
	var modulo_actual = 1;
	var ordentrabajo_ids=[];
	var nombrecliente;
	var tallesfactura_txt=[];
	var medidasfactura_txt=[]; 
	var preciosfactura_txt=[]; 
	var tallesidfactura_txt=[];
	var titulofactura_txt=[];
	var offFactura;
	var modalActivo;
	var descuentoCliente;
	var kiloanulacion;
	var itemPedido_id;
	var flSaltarFocusDescuentoPedido = false;
	var flAgregarRenglonTrasDescuentoPedido = false;

	function mensajeErrorFacturaPedido(data) {
		if (data == null || data === '') {
			return 'Sin respuesta del servidor.';
		}
		if (typeof data === 'string') {
			return data;
		}
		function componerErrorItem(item) {
			if (!item) {
				return null;
			}
			var err = item.error ? String(item.error).trim() : '';
			var msg = item.mensaje ? String(item.mensaje).trim() : '';
			if (err && msg && err.indexOf(msg) === -1) {
				return err + ' ' + msg;
			}
			return err || msg || null;
		}
		var compuesto = componerErrorItem(data);
		if (compuesto) {
			return compuesto;
		}
		if (Array.isArray(data)) {
			for (var i = 0; i < data.length; i++) {
				compuesto = componerErrorItem(data[i]);
				if (compuesto) {
					return compuesto;
				}
			}
		}
		return null;
	}

	function normalizarTextoFactura(valor) {
		if (valor == null || valor === '') {
			return null;
		}
		var texto = String(valor).trim();
		if (texto === '' || texto === 'undefined' || texto === 'null') {
			return null;
		}
		return texto;
	}

	function extraerFacturaDeItem(item) {
		if (!item || typeof item !== 'object') {
			return null;
		}
		if (item.error) {
			return null;
		}
		return normalizarTextoFactura(item.factura)
			|| normalizarTextoFactura(item.codigo)
			|| normalizarTextoFactura(item.referencia)
			|| normalizarTextoFactura(item.numero);
	}

	function esCodigoSucursalVillafranca(codigo) {
		return /(?:^|[\s-])00015-/.test(String(codigo || ''));
	}

	function debeOcultarFacturaEnMensajeOk(item, codigo, cantidadItems) {
		if (item && (item.ocultar_mensaje === true || item.ocultar_mensaje === 1 || item.ocultar_mensaje === '1')) {
			return true;
		}
		return cantidadItems > 1 && esCodigoSucursalVillafranca(codigo);
	}

	function extraerUrlImpresionSesion(data) {
		var items = Array.isArray(data) ? data : [data];
		for (var i = 0; i < items.length; i++) {
			var item = items[i];
			if (item && typeof item === 'object' && item.impresion_url) {
				var url = String(item.impresion_url).trim();
				if (url !== '') {
					return url;
				}
			}
		}
		return null;
	}

	function pathRetornoIndexPedidos() {
		var raw = window.pedidoRetornoIndexUrl;
		if (!raw) {
			return '';
		}
		try {
			var parsed = new URL(raw, window.location.origin);
			return parsed.pathname + parsed.search;
		} catch (e) {
			return String(raw).indexOf('/') === 0 ? String(raw) : '';
		}
	}

	function urlConRetornoIndex(url) {
		var path = pathRetornoIndexPedidos();
		if (!path || !url) {
			return url;
		}
		try {
			var abs = new URL(url, window.location.origin);
			if (!abs.searchParams.get('retorno')) {
				abs.searchParams.set('retorno', path);
			}
			return abs.toString();
		} catch (e) {
			return url;
		}
	}

	function irASesionImpresionORecargar(data) {
		var url = extraerUrlImpresionSesion(data);
		if (url) {
			window.location = urlConRetornoIndex(url);
			return;
		}
		window.history.go(0);
	}

	function facturasGeneradasPedido(data) {
		var items = Array.isArray(data) ? data : [data];
		var facturas = [];
		for (var j = 0; j < items.length; j++) {
			var facturaItem = extraerFacturaDeItem(items[j]);
			if (facturaItem && !debeOcultarFacturaEnMensajeOk(items[j], facturaItem, items.length)) {
				facturas.push(facturaItem);
			}
		}
		return facturas;
	}

	function mensajeErrorAjaxFacturaPedido(xhr) {
		if (xhr && xhr.responseJSON) {
			var msgJson = mensajeErrorFacturaPedido(xhr.responseJSON);
			if (msgJson) {
				return msgJson;
			}
			if (xhr.responseJSON.message) {
				return String(xhr.responseJSON.message);
			}
		}
		if (xhr && xhr.responseText && xhr.responseText.indexOf('<') < 0) {
			return xhr.responseText.substring(0, 500);
		}
		return 'Error al facturar el pedido' + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ').' : '.');
	}

	function analizarResultadoFacturaPedido(data) {
		var items = Array.isArray(data) ? data : [data];
		var comprobantes = [];
		var errores = [];
		var huboExitoOculto = false;

		for (var i = 0; i < items.length; i++) {
			var item = items[i];
			if (item == null || typeof item !== 'object') {
				errores.push('Respuesta inválida del servidor.');
				continue;
			}

			var errorItem = item.error ? String(item.error).trim() : '';
			var factura = extraerFacturaDeItem(item);

			if (errorItem) {
				errores.push(errorItem);
				if (factura && !debeOcultarFacturaEnMensajeOk(item, factura, items.length)) {
					comprobantes.push({ codigo: factura, ok: false, detalle: errorItem });
				}
				continue;
			}

			if (factura) {
				if (debeOcultarFacturaEnMensajeOk(item, factura, items.length)) {
					huboExitoOculto = true;
					continue;
				}
				comprobantes.push({ codigo: factura, ok: true, detalle: null });
			} else if (item.ocultar_mensaje) {
				huboExitoOculto = true;
			}
		}

		var facturasOk = comprobantes.filter(function (c) { return c.ok; });
		var estado = 'error';
		var titulo = 'No se pudo facturar el pedido';
		var subtitulo = '';
		var exito = false;

		if (errores.length && facturasOk.length) {
			estado = 'parcial';
			titulo = 'Facturación parcial';
			subtitulo = 'Se generaron comprobantes, pero el proceso terminó con errores.';
			exito = true;
		} else if (errores.length) {
			estado = 'error';
			titulo = 'Error al facturar el pedido';
			subtitulo = errores.length === 1 ? errores[0] : 'Revise los detalles a continuación.';
		} else if (facturasOk.length) {
			estado = 'ok';
			titulo = facturasOk.length > 1 ? 'Facturación exitosa' : 'Factura generada';
			subtitulo = facturasOk.length > 1
				? 'Se emitieron ' + facturasOk.length + ' comprobantes.'
				: 'El comprobante quedó registrado correctamente.';
			exito = true;
		} else if (huboExitoOculto) {
			estado = 'ok';
			titulo = 'Factura generada';
			subtitulo = 'El comprobante quedó registrado correctamente.';
			exito = true;
		} else {
			errores.push('No se recibió el número de factura generada.');
			subtitulo = errores[0];
		}

		return {
			estado: estado,
			titulo: titulo,
			subtitulo: subtitulo,
			facturas: comprobantes,
			errores: errores,
			exito: exito,
			codigosOk: facturasOk.map(function (c) { return c.codigo; }),
		};
	}

	function mostrarResultadoFacturaPedidoEnOverlay(resumen, onContinuar) {
		if (!window.PedidoProcesoOverlay || typeof PedidoProcesoOverlay.mostrarResultado !== 'function') {
			var fallback = resumen.exito
				? ('Facturación exitosa: ' + (resumen.codigosOk.join(', ') || ''))
				: (resumen.errores[0] || 'Error al facturar el pedido.');
			if (window.toastr) {
				toastr[resumen.exito ? 'success' : 'error'](fallback, '', { timeOut: 9000, closeButton: true });
			} else {
				alert(fallback);
			}
			if (typeof onContinuar === 'function') {
				onContinuar(!!resumen.exito);
			}
			return;
		}

		PedidoProcesoOverlay.mostrarResultado({
			tipo: resumen.estado === 'ok' ? 'ok' : (resumen.estado === 'parcial' ? 'parcial' : 'error'),
			titulo: resumen.titulo,
			subtitulo: resumen.subtitulo,
			facturas: resumen.facturas,
			errores: resumen.estado === 'ok' ? [] : resumen.errores,
			boton: resumen.exito ? 'Continuar' : 'Cerrar',
			onCerrar: function () {
				if (typeof onContinuar === 'function') {
					onContinuar(!!resumen.exito);
				}
			},
		});
	}

	function mostrarResultadoFacturaPedido(data, onContinuar) {
		var resumen = analizarResultadoFacturaPedido(data);
		mostrarResultadoFacturaPedidoEnOverlay(resumen, onContinuar);
		return !!resumen.exito;
	}

	var mensajesProcesoFacturaPedido = [
		'Calculando importes de la factura…',
		'Numerando comprobante…',
		'Registrando venta en el sistema…',
		'Solicitando CAE en ARCA…',
	];

	var emisionComprobantePedidoEnCurso = false;

	function botonAceptaFacturarPedido() {
		return $('#aceptaFacturarOrdenTrabajoModal');
	}

	function tomarEmisionComprobantePedido() {
		if (emisionComprobantePedidoEnCurso) {
			return false;
		}
		emisionComprobantePedidoEnCurso = true;
		botonAceptaFacturarPedido().prop('disabled', true);
		return true;
	}

	function liberarEmisionComprobantePedido() {
		emisionComprobantePedidoEnCurso = false;
		botonAceptaFacturarPedido().prop('disabled', false);
	}

	function iniciarProcesoFacturaPedido() {
		if (window.PedidoProcesoOverlay) {
			PedidoProcesoOverlay.iniciar(mensajesProcesoFacturaPedido, 'Facturando pedido…');
		}
	}

	function detenerProcesoFacturaPedido() {
		if (window.PedidoProcesoOverlay) {
			PedidoProcesoOverlay.detener();
		}
	}

	function esCampoPedidoEnfocable(el) {
		if (!el || el.tagName === 'TEXTAREA') {
			return false;
		}
		if (el.matches('input[type="hidden"], [readonly], [disabled]')) {
			return false;
		}
		if (!el.matches('input, select')) {
			return false;
		}
		return el.offsetParent !== null;
	}

	function obtenerCamposPedidoEnfocables() {
		var nodos = document.querySelectorAll(
			'#formgeneral input:not([type="hidden"]):not([readonly]):not([disabled]), ' +
			'#formgeneral select:not([disabled])'
		);
		return Array.prototype.filter.call(nodos, esCampoPedidoEnfocable);
	}

	function focuseCampoPedido(el) {
		if (!el || !esCampoPedidoEnfocable(el)) {
			return;
		}

		el.focus();

		if (el.tagName === 'INPUT' && (el.type === 'text' || el.type === '')) {
			el.select();
		}
	}

	function codigoArticuloSiguienteRenglon($tr) {
		var $siguiente = $tr.nextAll('tr.item-pedido').first();

		if (!$siguiente.length) {
			return null;
		}

		var codigo = $siguiente.find('.codigoarticulo')[0];

		return codigo && esCampoPedidoEnfocable(codigo) ? codigo : null;
	}

	function obtenerSiguienteCampoPedido(actual) {
		var $actual = $(actual);
		var $tr = $actual.closest('#itemspedido-table tr.item-pedido');

		if ($tr.length) {
			if (actual.classList.contains('codigoarticulo') || actual.classList.contains('unidadmedida_id')) {
				return 'defer';
			}

			if (actual.classList.contains('caja') || actual.classList.contains('pieza')) {
				var $kilo = $tr.find('.kilo');

				if ($kilo.length && esCampoPedidoEnfocable($kilo[0])) {
					return 'redondea:kilo';
				}

				return 'redondea:descuento';
			}

			if (actual.classList.contains('kilo')) {
				return 'redondea:descuento';
			}

			if (actual.classList.contains('pesada')) {
				if (modoPesadaManualActivo()) {
					return siguienteCampoPesadaManual(actual);
				}

				var $descuento = $tr.find('.descuentoventa_id');

				if ($descuento.length && esCampoPedidoEnfocable($descuento[0])) {
					return $descuento[0];
				}

				return codigoArticuloSiguienteRenglon($tr);
			}

			if (actual.classList.contains('descuentoventa_id')) {
				return codigoArticuloSiguienteRenglon($tr);
			}
		}

		var campos = obtenerCamposPedidoEnfocables();
		var indice = campos.indexOf(actual);

		if (indice >= 0 && indice < campos.length - 1) {
			return campos[indice + 1];
		}

		return null;
	}

	function obtenerCampoAnteriorPedido(actual) {
		if (modoPesadaManualActivo() && actual.classList && actual.classList.contains('pesada')) {
			var camposPesada = obtenerCamposPesadaManual();
			var indicePesada = camposPesada.indexOf(actual);

			if (indicePesada > 0) {
				return camposPesada[indicePesada - 1];
			}

			return null;
		}

		var campos = obtenerCamposPedidoEnfocables();
		var indice = campos.indexOf(actual);

		if (indice > 0) {
			return campos[indice - 1];
		}

		return null;
	}

	function avanzarCampoPedidoConEnter(event) {
		if (event.key !== 'Enter' && event.which !== 13) {
			return;
		}
		if (!esCampoPedidoEnfocable(event.target)) {
			return;
		}
		if (confirmarDescuentoPedidoConEnter(event)) {
			return;
		}

		var $target = $(event.target);
		var $tr = $target.closest('#itemspedido-table tr.item-pedido');

		if ($tr.length && event.target.classList.contains('codigoarticulo')
			&& !(event.target.value || '').trim()
			&& !hayModalPedidoAbierto()) {
			event.preventDefault();
			event.stopPropagation();
			eliminarRenglonPedidoSkuVacio($tr);
			return;
		}

		event.preventDefault();

		var accion = obtenerSiguienteCampoPedido(event.target);

		if (accion === 'defer') {
			$target.trigger('change');
			return;
		}

		if (typeof accion === 'string' && accion.indexOf('redondea:') === 0) {
			var destinoRedondeo = accion.slice('redondea:'.length);
			flSaltarFocusDescuentoPedido = destinoRedondeo === 'kilo';

			// Enter sin cambiar cantidad: el change no llama a redondeaCaja y el foco
			// quedaba clavado (típico en kilos ya calculados desde piezas).
			var valorActual = (($target.val() || '') + '').trim();
			var valorPrevio = $target.data('pedidoUltimaCantidad');
			if (typeof valorPrevio !== 'undefined' && valorPrevio === valorActual) {
				flSaltarFocusDescuentoPedido = false;
				if (destinoRedondeo === 'kilo') {
					var kiloEl = $tr.find('.kilo')[0];
					if (kiloEl && esCampoPedidoEnfocable(kiloEl)) {
						focuseCampoPedido(kiloEl);
					} else {
						var dtoDesdePieza = $tr.find('.descuentoventa_id')[0];
						if (dtoDesdePieza) {
							focuseCampoPedido(dtoDesdePieza);
						}
					}
				} else {
					var dtoEl = $tr.find('.descuentoventa_id')[0];
					if (dtoEl && esCampoPedidoEnfocable(dtoEl)) {
						focuseCampoPedido(dtoEl);
					} else {
						var siguienteSku = codigoArticuloSiguienteRenglon($tr);
						if (siguienteSku) {
							focuseCampoPedido(siguienteSku);
						}
					}
				}
				return;
			}

			$target.trigger('change');

			if (destinoRedondeo === 'descuento' && !$tr.length) {
				flSaltarFocusDescuentoPedido = false;
			}

			return;
		}

		if (accion === 'fin-pesada-manual') {
			enfocarBotonGuardarPedido();
			return;
		}

		if (accion) {
			focuseCampoPedido(accion);
		}
	}

	function retrocederCampoPedidoConFlechaArriba(event) {
		if (event.key !== 'ArrowUp' && event.which !== 38) {
			return;
		}
		if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) {
			return;
		}
		if (hayModalPedidoAbierto()) {
			return;
		}
		if (!esCampoPedidoEnfocable(event.target)) {
			return;
		}
		if (esSelectDescuentoPedido(event.target)) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		var anterior = obtenerCampoAnteriorPedido(event.target);
		if (anterior) {
			focuseCampoPedido(anterior);
		}
	}

	function esSelectDescuentoPedido(el) {
		return !!(el && el.tagName === 'SELECT' && el.classList.contains('descuentoventa_id') && !el.disabled);
	}

	function opcionesNavegablesDescuentoPedido(select) {
		return Array.prototype.filter.call(select.options, function (opt) {
			return !opt.disabled;
		});
	}

	function navegarDescuentoPedidoConFlechas(event) {
		if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
			return;
		}
		if (!esSelectDescuentoPedido(event.target)) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		var select = event.target;
		var opts = opcionesNavegablesDescuentoPedido(select);

		if (!opts.length) {
			return;
		}

		var idx = -1;

		for (var i = 0; i < opts.length; i++) {
			if (opts[i].selected || String(opts[i].value) === String(select.value)) {
				idx = i;
				break;
			}
		}

		if (event.key === 'ArrowDown') {
			idx = idx < 0 ? 0 : Math.min(idx + 1, opts.length - 1);
		} else {
			idx = idx < 0 ? opts.length - 1 : Math.max(idx - 1, 0);
		}

		select.selectedIndex = Array.prototype.indexOf.call(select.options, opts[idx]);
	}

	function agregarRenglonPedidoTrasDescuento($tr) {
		if ($tr && $tr.length) {
			var $siguiente = $tr.nextAll('tr.item-pedido').first();
			var skuSiguiente = $siguiente.length
				? ($siguiente.find('.codigoarticulo').val() || '').trim()
				: '';

			if ($siguiente.length && !skuSiguiente) {
				var codigo = $siguiente.find('.codigoarticulo')[0];
				if (codigo && esCampoPedidoEnfocable(codigo)) {
					focuseCampoPedido(codigo);
					return;
				}
			}
		}

		if (!puedeAgregarRenglonPedido()) {
			alert('No puede generar pedidos con mas de 42 ítems');
			return;
		}

		agregaRenglon();
	}

	function confirmarDescuentoPedidoConEnter(event) {
		var el = event.target;
		if (!el || el.tagName !== 'SELECT' || !el.classList.contains('descuentoventa_id')) {
			return false;
		}

		event.preventDefault();
		event.stopPropagation();

		var $tr = $(el).closest('#itemspedido-table tr.item-pedido');

		if (el.disabled || !el.value) {
			agregarRenglonPedidoTrasDescuento($tr);
			return true;
		}

		flAgregarRenglonTrasDescuentoPedido = true;
		$(el).trigger('change');
		return true;
	}

	function esAtajoAgregarRenglonPedido(event) {
		return event.key === '+' || event.code === 'NumpadAdd' || (event.key === '=' && event.shiftKey);
	}

	function estaEnTablaArticulosPedido(el) {
		return !!(el && el.closest && el.closest('#itemspedido-table'));
	}

	function hayModalPedidoAbierto() {
		return document.querySelector('.modal.show, .modal.in') !== null;
	}

	function eliminarRenglonPedidoSkuVacio($tr) {
		if (!$tr || !$tr.length) {
			return;
		}

		var $filas = $('#tbody-tabla tr.item-pedido');
		if ($filas.length <= 1) {
			var codigoUnico = $tr.find('.codigoarticulo')[0];
			if (codigoUnico && esCampoPedidoEnfocable(codigoUnico)) {
				focuseCampoPedido(codigoUnico);
			}
			return;
		}

		var $siguiente = $tr.nextAll('tr.item-pedido').first();
		var $previo = $tr.prevAll('tr.item-pedido').first();

		$tr.remove();

		actualizaRenglones();
		TotalPedido();

		if ($siguiente.length) {
			var codigoSig = $siguiente.find('.codigoarticulo')[0];
			if (codigoSig && esCampoPedidoEnfocable(codigoSig)) {
				focuseCampoPedido(codigoSig);
			}
			return;
		}

		var descuentoPrev = $previo.find('.descuentoventa_id')[0];
		if (descuentoPrev && descuentoPrev.offsetParent !== null) {
			descuentoPrev.focus();
			return;
		}

		var codigoPrev = $previo.find('.codigoarticulo')[0];
		if (codigoPrev && esCampoPedidoEnfocable(codigoPrev)) {
			focuseCampoPedido(codigoPrev);
		}
	}

	function puedeAgregarRenglonPedido() {
		return $('#tbody-tabla .item-pedido').length < 42;
	}

	function agregarRenglonPedidoConTeclado(event) {
		if (!esAtajoAgregarRenglonPedido(event)) {
			return;
		}
		if (!estaEnTablaArticulosPedido(event.target)) {
			return;
		}
		if (hayModalPedidoAbierto()) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if (!puedeAgregarRenglonPedido()) {
			alert('No puede generar pedidos con mas de 42 ítems');
			return;
		}

		agregaRenglon(event);
	}

	function enfocarCodigoClientePedidoAlCargar() {
		window.setTimeout(function () {
			var el = document.getElementById('codigocliente');
			if (!el || el.disabled || el.readOnly || el.offsetParent === null) {
				return;
			}
			try {
				el.focus({ preventScroll: true });
			} catch (e) {
				el.focus();
			}
			if (typeof el.select === 'function') {
				el.select();
			}
		}, 150);
	}

	window.enfocarCodigoClientePedidoAlCargar = enfocarCodigoClientePedidoAlCargar;

	function enfocarPrimerArticuloPedido() {
		if (!$('#itemspedido-table').length) {
			return;
		}
		if (!$('#tbody-tabla tr.item-pedido').length) {
			agregaRenglon(undefined, { enfocarArticulo: true });
			return;
		}
		var el = document.querySelector('#itemspedido-table tr.item-pedido .codigoarticulo');
		if (!el || el.disabled || el.readOnly) {
			return;
		}
		try {
			el.focus({ preventScroll: false });
		} catch (e) {
			el.focus();
		}
		if (typeof el.select === 'function') {
			el.select();
		}
	}

	window.enfocarPrimerArticuloPedido = enfocarPrimerArticuloPedido;

	function initPedidoEnterNavigation() {
		var form = document.getElementById('formgeneral');

		if (!form || form.dataset.pedidoEnterNav) {
			return;
		}

		form.dataset.pedidoEnterNav = '1';
		form.addEventListener('keydown', agregarRenglonPedidoConTeclado, true);
		form.addEventListener('keydown', navegarDescuentoPedidoConFlechas, true);
		form.addEventListener('keydown', avanzarCampoPedidoConEnter, true);
		form.addEventListener('keydown', retrocederCampoPedidoConFlechaArriba, true);
	}
	
	function etiquetaLugarEntrega(entrega) {
		if (!entrega) {
			return '';
		}
		if (entrega.etiqueta) {
			return String(entrega.etiqueta);
		}
		var nombre = String(entrega.nombre || '').trim();
		if (nombre) {
			return nombre;
		}
		var domicilio = String(entrega.domicilio || '').trim();
		if (domicilio) {
			return domicilio;
		}
		return String(entrega.localidad || '').trim();
	}

	function entregasNombradasCliente(entregas) {
		return (entregas || []).filter(function (entrega) {
			return String(entrega.nombre || '').trim() !== '' || entrega.nombre_usable === true;
		});
	}

	function actualizarEstadoRequeridoLugarEntrega() {
		var obligatorio = $('#fl_cliente_tiene_entrega').val() === '1';
		var seleccionado = !!$('#cliente_entrega_id').val() || String($('#lugarentrega').val() || '').trim() !== '';

		$('#label-lugarentrega').toggleClass('requerido', obligatorio);
		$('#aviso-lugarentrega-obligatorio').toggle(obligatorio && !seleccionado);
		$('#lugarentrega').toggleClass('is-invalid', obligatorio && !seleccionado);
	}

	function buscarEntregaClientePorTexto(entregas, texto) {
		var buscado = String(texto || '').trim().toUpperCase();
		if (!buscado) {
			return null;
		}

		var encontrada = null;
		$.each(entregas || [], function (index, value) {
			var etiqueta = String(etiquetaLugarEntrega(value) || '').trim().toUpperCase();
			var nombre = String(value.nombre || '').trim().toUpperCase();
			if (etiqueta === buscado || nombre === buscado) {
				encontrada = value;
				return false;
			}
		});

		return encontrada;
	}

	function completarCliente_Entrega(cliente_id, flCambioCliente){
		window._entregasClienteActual = [];
		flCambioCliente = !!flCambioCliente;

		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}

		$.get(carpetaBase+'/ventas/leercliente_entrega/'+cliente_id, function(data){
			var entr = $.map(data, function(value){
				return [value];
			});

			window._entregasClienteActual = entr;
			setTimeout(pedidoMarcarSnapshotSiNoEdito, 800);
			var nombradas = entregasNombradasCliente(entr);
			fl_tiene_entrega = nombradas.length > 0;
			$('#fl_cliente_tiene_entrega').val(fl_tiene_entrega ? '1' : '0');

			if (!fl_tiene_entrega) {
				// Sin lugares del ABM: no conservar ID de otro cliente (ej. INC → Bark).
				$('#cliente_entrega_id').val('');
				$('#cliente_entrega_id_previa').val('');
				$('#entrega_nombre').val('');
				$('#div-cambiar-lugarentrega').hide();
				$('#lugarentrega').prop('readonly', false).attr('placeholder', 'Puede cargarlo aquí si el cliente no tiene lugares en el ABM');

				if (flCambioCliente || !String($('#lugarentrega').val() || '').trim()) {
					$.get(carpetaBase+'/ventas/leercliente/'+cliente_id, function(clienteData){
						var texto = String(clienteData.lugarentrega || '').trim();
						$('#lugarentrega').val(texto);
						actualizarEstadoRequeridoLugarEntrega();
					});
				}
				actualizarEstadoRequeridoLugarEntrega();
				return;
			}

			$('#lugarentrega').prop('readonly', true).attr('placeholder', 'Seleccione un lugar de entrega del cliente');

			if (nombradas.length === 1) {
				aplicarLugarEntregaCliente(nombradas[0]);
				$('#div-cambiar-lugarentrega').hide();
				actualizarEstadoRequeridoLugarEntrega();
				return;
			}

			$('#div-cambiar-lugarentrega').show();

			var entregaPreviaId = $('#cliente_entrega_id_previa').val() || $('#cliente_entrega_id').val();
			if (entregaPreviaId) {
				var entregaPrevia = null;
				$.each(entr, function(index, value){
					if (String(value.id) === String(entregaPreviaId)) {
						entregaPrevia = value;
					}
				});

				if (entregaPrevia) {
					aplicarLugarEntregaCliente(entregaPrevia);
					actualizarEstadoRequeridoLugarEntrega();
					return;
				}
			}

			var porTexto = buscarEntregaClientePorTexto(entr, $('#lugarentrega').val());
			if (porTexto) {
				aplicarLugarEntregaCliente(porTexto);
				actualizarEstadoRequeridoLugarEntrega();
				return;
			}

			// ID ajeno o sin match: limpiar selección. No abrir modal al cargar;
			// el modal se abre al hacer foco en el campo o con el botón Cambiar.
			if (flCambioCliente) {
				limpiarLugarEntregaCliente();
			} else {
				$('#cliente_entrega_id').val('');
				$('#cliente_entrega_id_previa').val('');
				$('#entrega_nombre').val('');
			}
			actualizarEstadoRequeridoLugarEntrega();
		});
	}

	function limpiarLugarEntregaCliente() {
		$('#cliente_entrega_id').val('');
		$('#cliente_entrega_id_previa').val('');
		$('#entrega_nombre').val('');
		$('#lugarentrega').val('');
		actualizarEstadoRequeridoLugarEntrega();
	}

	function aplicarLugarEntregaCliente(entrega) {
		if (!entrega) {
			return;
		}

		var etiqueta = etiquetaLugarEntrega(entrega);
		$('#cliente_entrega_id').val(entrega.id);
		$('#cliente_entrega_id_previa').val(entrega.id);
		$('#entrega_nombre').val(etiqueta);
		$('#lugarentrega').val(etiqueta).prop('readonly', $('#fl_cliente_tiene_entrega').val() === '1');
		actualizarEstadoRequeridoLugarEntrega();
	}

	function renderFilasModalEntrega(entregas) {
		var html = '';

		$.each(entregas, function(index, value){
			html += '<tr>';
			html += '<td class="nombre">'+ (etiquetaLugarEntrega(value) || '') +'</td>';
			html += '<td class="domicilio">'+ (value.domicilio || '') +'</td>';
			html += '<td class="localidad">'+ (value.localidad || '') +'</td>';
			html += '<td class="provincia">'+ (value.provincia || '') +'</td>';
			html += '<td class="text-nowrap"><button type="button" class="btn btn-warning btn-sm eligelugarentrega" data-id="'+ value.id +'">Elegir</button></td>';
			html += '</tr>';
		});

		$('#datosclienteentrega').html(html);
	}

	function mostrarModalSeleccionEntrega(entregas) {
		if (!entregas || !entregas.length) {
			return;
		}

		renderFilasModalEntrega(entregas);
		$('#seleccionclienteentregaModal').modal('show');
	}

	function validarLugarEntregaAntesGuardar() {
		var tieneTexto = String($('#lugarentrega').val() || '').trim() !== '';
		if ($('#fl_cliente_tiene_entrega').val() === '1' && !$('#cliente_entrega_id').val() && !tieneTexto) {
			actualizarEstadoRequeridoLugarEntrega();
			if (window.toastr) {
				toastr.error('Debe seleccionar un lugar de entrega del cliente.', '', { timeOut: 8000, closeButton: true });
			} else {
				alert('Debe seleccionar un lugar de entrega del cliente.');
			}
			mostrarModalSeleccionEntrega(window._entregasClienteActual || []);
			$('#lugarentrega').focus();
			return false;
		}

		return true;
	}

	// El Bierzo exige reparto. Interforming (pedidoSinRemitoObligatorio), PEX incluido, deja el expreso vacío.
	function repartoPedidoEsObligatorio() {
		return !window.pedidoSinRemitoObligatorio;
	}

	function validarRepartoAntesGuardar() {
		if (!repartoPedidoEsObligatorio()) {
			return true;
		}
		var transporteId = parseInt($('#transporte_id').val(), 10) || 0;
		if (transporteId <= 0) {
			if (window.toastr) {
				toastr.error('Debe indicar el Reparto del pedido.', '', { timeOut: 8000, closeButton: true });
			} else {
				alert('Debe indicar el Reparto del pedido.');
			}
			$('#codigotransporte').trigger('focus');
			return false;
		}

		return true;
	}
	window.validarRepartoAntesGuardar = validarRepartoAntesGuardar;

	var _suppressEntregaModalFocus = false;

	$(document).on('hidden.bs.modal', '#seleccionclienteentregaModal', function () {
		_suppressEntregaModalFocus = true;
		setTimeout(function () {
			_suppressEntregaModalFocus = false;
		}, 400);
	});

	$(document).on('focus', '#lugarentrega', function () {
		if (_suppressEntregaModalFocus) {
			return;
		}
		if ($('#fl_cliente_tiene_entrega').val() !== '1') {
			return;
		}
		if (!$('#lugarentrega').prop('readonly')) {
			return;
		}
		if ($('#seleccionclienteentregaModal').hasClass('show')) {
			return;
		}

		var entregas = window._entregasClienteActual || [];
		if (entregasNombradasCliente(entregas).length <= 1) {
			return;
		}

		mostrarModalSeleccionEntrega(entregas);
	});

	$(document).on('click', '#btn-cambiar-lugarentrega', function(){
		mostrarModalSeleccionEntrega(window._entregasClienteActual || []);
	});

	$(document).on('click', '.eligelugarentrega', function(){
		var entregaId = $(this).data('id');
		var entrega = null;

		$.each(window._entregasClienteActual || [], function(index, value){
			if (String(value.id) === String(entregaId)) {
				entrega = value;
			}
		});

		if (entrega) {
			aplicarLugarEntregaCliente(entrega);
			$('#seleccionclienteentregaModal').modal('hide');
		}
	});

    function completarCombinaciones(articulo, combinacion_id, flsinfiltro){
        var comb_id;
		var articulo_id = $(articulo).val();
		var fl_todas_las_combinaciones = $(articulo).parents("tr").find('input:checkbox[class=checkCombinacion]:checked').val();
		var fl_todos_los_articulos = $(articulo).parents("tr").find('input:checkbox[class=checkSinFiltro]:checked').val();

		// Si marca boton de todas las combinaciones trae sin filtrar las activas o esta leyendo todos los articulos sin filtrar
		if (fl_todas_las_combinaciones == 'on' || fl_todos_los_articulos == 'on' || flsinfiltro)
			var url_comb = carpetaBase+'/stock/leercombinaciones/';
		else
			var url_comb = carpetaBase+'/stock/leercombinacionesactivas/';

        $.get(url_comb+articulo_id, function(data){
            var comb = $.map(data, function(value, index){
                return [value];
            });
            $(articulo).parents("tr").find('.combinacion').empty();
            $(articulo).parents("tr").find('.combinacion').append('<option value=""></option>');
            $.each(comb, function(index,value){
				if (value.id == combinacion_id)
                	$(articulo).parents("tr").find('.combinacion').append('<option value="'+value.id+'" selected>'+value.codigo+'-'+value.nombre+'</option>');
				else
                	$(articulo).parents("tr").find('.combinacion').append('<option value="'+value.id+'">'+value.codigo+'-'+value.nombre+'</option>');
            });
        });
        setTimeout(() => {
                var comb_id = $("#combinacion_id").val();
                if (comb_id != undefined) {
                    completarModulos(comb_id, 0);
                }
        }, 3000);
    }

    function completarModulos(articulo, modulo_id){
        var comb_id;
		var eligioModulo = false;
		var articulo_id = $(articulo).val();
		var flTieneModuloAbierto = false;
        $.get(carpetaBase+'/stock/leermodulos/'+articulo_id+'/'+modulo_id, function(data){
            var mod = $.map(data, function(value, index){
                return [value];
            });
            $(articulo).parents("tr").find('.modulo').empty();
            $(articulo).parents("tr").find('.modulo').append('<option value=""></option>');
			flTieneModuloAbierto = false;
            $.each(mod, function(index,value){
			  	if (value.id == 30)
				  	flTieneModuloAbierto = true;

				if (value.id == modulo_id)
				{
                	$(articulo).parents("tr").find('.modulo').append('<option value="'+value.id+'" selected>'+value.nombre+'</option>');
					eligioModulo = true;
				}
				else
                	$(articulo).parents("tr").find('.modulo').append('<option value="'+value.id+'">'+value.nombre+'</option>');
            });

			// Agrega modulo abierto
			if (!flTieneModuloAbierto)
            	$(articulo).parents("tr").find('.modulo').append('<option value="'+'30'+'">'+'Abierto'+'</option>');
        });
    }

	function completarTalles(modulo_id, ptrcheck, medidas, cantidades, precios)
	{
		talles_txt = "";
		medidas_txt = "";
		precios_txt = "";
		tallesid_txt = "";
		nombre_modulo = "";

		// Lee talles del modulo
        $.get(carpetaBase+'/stock/leertalles/'+modulo_id, function(data){
			var flEncontro, flHayMedidas;

           	var tall = $.map(data, function(value, index){
               	return [value];
           	});
			talles_txt = "<table class='table-bordered table-striped'><tr>";
			medidas_txt = "<tr>";
			precios_txt = "<tr>";
			tallesid_txt = "<tr>";

			// Arma variables modal
			cantidadmodal_txt = " autofocus ";
           	$.each(tall, function(index,value){
				nombre_modulo = value.nombre;
				for (var t in value.talles) {
					flEncontro = false;
					flHayMedidas = false;
					
					for (let s in medidas) 
					{
						flHayMedidas = true;
						
						if (parseFloat(value.talles[t].id) === parseFloat(medidas[s]))
						{
							var cant = parseFloat(cantidades[s]);
							var prec = parseFloat(precios[s]);
							
							// Calcula modulo actual
							if (value.talles[t].pivot.cantidad != 0) 
							{
								cantidades_por_modulo[s] = value.talles[t].pivot.cantidad;
							
								modulo_actual = cant / value.talles[t].pivot.cantidad;
							}

							agregaMedida(value.talles[t].nombre, cant, prec, value.talles[t].id);
							flEncontro = true;
							break;
						}
					}
					if (!flEncontro)
					{
						if (flHayMedidas)
							agregaMedida(value.talles[t].nombre, '', 0, value.talles[t].id);
						else
							agregaMedida(value.talles[t].nombre, (value.talles[t].pivot.cantidad == 0 ? '' : value.talles[t].pivot.cantidad), 0, value.talles[t].id);
					}
				}
			});
			talles_txt = talles_txt + "</tr>";
			medidas_txt = medidas_txt + "</tr>";
			precios_txt = precios_txt + "</tr>";
			tallesid_txt = tallesid_txt + "</tr>";

			if (flFactura)
			{
				tallesfactura_txt[offFactura] = talles_txt;
				medidasfactura_txt[offFactura] = medidas_txt;
				preciosfactura_txt[offFactura] = precios_txt;
				tallesidfactura_txt[offFactura] = tallesid_txt;

				let descripcion_art = $(ptrcheck).parents("tr").find(".articulo option:selected").text();
				let nombre_comb = $(ptrcheck).parents("tr").find(".desc_combinacion").val();
				titulofactura_txt[offFactura] = descripcion_art+" "+nombre_comb;

				offFactura = offFactura + 1;
			}
		});
	}

	function agregaMedida(Ptalle, Pcant, Pprec, Ptalle_id)
	{
		let nombre = "";

    	talles_txt = talles_txt + "<th><input name='medidasportalles[]' class='medidasportalles' style='width:30px; text-align:center; background-color   : #D2D8DC;' type='text' readonly value='"+Ptalle+"'></input></th>";

		if (!flAnulacionItem)
			nombre = "cantidadesportalles";
		else
			nombre = "cantidadesportallesa";
		
		medidas_txt = medidas_txt + "<th><input name='"+nombre+"[]' "+cantidadmodal_txt+" class='"+nombre+"' style='width:30px;' type='text' value='"+Pcant+"'></input></th>";

    	precios_txt = precios_txt + "<th><input name='preciosportalles[]' class='preciosportalles' type='hidden' value='"+Pprec+"'></input></th>";
    	tallesid_txt = tallesid_txt + "<th><input name='tallesid[]' class='tallesid' type='hidden' value='"+Ptalle_id+"'></input></th>";
		cantidadmodal_txt = "";
	}

	function asignaPrecio(ptr, Particulo_id, Ptalle_id)
	{
		let codigocliente = ($('#codigocliente').val() || '').toString().trim();
		let articulo_id = (($(ptr).parents("tr").find(".articulo_id").val() || Particulo_id || '') + '').toString().trim();
		var precio, listaprecio_id, incluyeimpuesto, moneda_id;

		if (!codigocliente || !articulo_id) {
			return;
		}

		$.get(carpetaBase+'/stock/asignapreciocliente/'+articulo_id+'/'+encodeURIComponent(codigocliente), function(data){
           	var prec = $.map(data, function(value, index){
               	return [value];
           	});
			dpr=[];
			dlp=[];
			dii=[];
			dmo=[];
           	$.each(prec, function(index,value){
				precio = parseFloat(value.precio);
				listaprecio_id = value.listaprecio_id;
				incluyeimpuesto = value.incluyeimpuesto;
				moneda_id = value.moneda_id;
			});

			if (!window.listaprecioIdEsValidoLineaVentas(listaprecio_id)) {
				var $trPrecio = $(ptr).parents('tr');
				var skuPrecio = ($trPrecio.find('.codigoarticulo, .codigoarticulolocal').first().val() || '').trim();
				window.limpiarLineaArticuloSinListaprecio($trPrecio, skuPrecio);

				return;
			}

			if (typeof precio != 'string')
			{
				let precioRedondeado = redondearDecimales(precio, 2);

				$(ptr).parents("tr").find(".precio").val(precioRedondeado);
			}
			else
				$(ptr).parents("tr").find(".precio").val(precio);

			$(ptr).parents("tr").find(".listaprecio_id").val(listaprecio_id);
			$(ptr).parents("tr").find(".incluyeimpuesto").val(incluyeimpuesto);
			$(ptr).parents("tr").find(".moneda_id").val(moneda_id);
		});
        setTimeout(() => {
			return(precio);
        }, 300);
	}

    $(function () {
		if (window.pedidoModoIndexFacturacion) {
			return;
		}

		initPedidoEnterNavigation();

		var articulo_id;
		var combinacion_id;
		var modulo_id;
		let estadoPedido = $('#estadopedido').val();

		// Completa combinaciones y modulos al abrir pedido
		$("#tbody-tabla .articulo").each(function(index) {
			var articulo = $(this);
			var combinacion = $(this).parents("tr").find(".combinacion").val();
			var combinacion_id = $(this).parents("tr").find(".combinacion_id_previa").val();
			var modulo_id = $(this).parents("tr").find(".modulo_id_previa").val();

        	completarCombinaciones(articulo, combinacion_id, true);
        	completarModulos(articulo, modulo_id);
		});

		marcaDescuento();

		muestraBotonSuspension(estadoPedido);

		activa_eventos(true);
		$('#itemspedido-table tr.item-pedido').each(function () {
			sincronizarUltimasCantidadesPedido($(this));
		});
		TotalPedido();

		$(document).off('input.pedidoCajasManual change.pedidoCajasManual', '#totalcajaspedido')
			.on('input.pedidoCajasManual change.pedidoCajasManual', '#totalcajaspedido', function () {
				$(this).data('cajas-manual', true);
				var n = parseInt(String($(this).val() || '0').replace(',', '.'), 10);
				$('#caja_reales').val(!isNaN(n) && n > 0 ? n : '');
			});

		var clienteIdInicial = $('#cliente_id').val();
		if (clienteIdInicial && $.isNumeric(clienteIdInicial) && parseInt(clienteIdInicial, 10) > 0) {
			completarCliente_Entrega(clienteIdInicial, false);
		}

		if (window.abrirFacturaPedidoAlCargar && typeof generaFactura === 'function') {
			setTimeout(generaFactura, 500);
		}
	});

	function activa_eventos(flInicio)
	{
		// Si esta agregando items desactiva los eventos
		if (!flInicio)
		{
			$('.articulo').off('click');
			$('.codigocliente').off('change');
			$('.articulo').off('change');
        	$(".caja").off('change');
			$(".unidadmedida_id").off('change');
			$(".botonsincargo").off('click');
			$(".pieza").off('change');
			$(".kilo").off('change');
			$(".pesada").off('change');
			$(".precio").off('change');
			$(".descuentoventa_id").off('change');
			$(".checkImpresion").off('change');
        	$(".kilo").off('click keydown');
			$('#aceptaarticuloxskuModal').off('click');
			$('#medidasModal').off('show.bs.modal');
			$('#cierraModal').off('click');
			$('#aceptaModal').off('click');
			$('#medidasModal').off('hidden.bs.modal');
        	$('#aceptaOrdenTrabajoModal').off('click');
			$('#lote_id').off('change');
			$(document).off('change', '.desc_combinacion');
			$(document).off('change', '.desc_modulo');
			$(document).off('change', '.cantidadesportalles');
		}

		activa_eventos_consultacliente();
		activa_eventos_consultaarticulo();
		activa_eventos_consultatransporte();
		activa_eventos_consultazonavta();

		$('.codigocliente').on('change', function (event) {
			event.preventDefault();
			var cliente_id = $(this);

			$(".precio").each(function() {
				let ptr = $(this);

				asignaPrecio(ptr, '', '');
			});
        });

		$(document).off('change.ocPedidoCodigoLocal', '.codigoarticulolocal').on('change.ocPedidoCodigoLocal', '.codigoarticulolocal', function (event) {
			event.preventDefault();
			var articulo = $(this);
			var articulo_ant = $(this).parents("tr").find(".articulo_id_previo").val();
			var articulo_nuevo = articulo.val();

			if (articulo_nuevo != articulo_ant)
			{
				// Blanquea cantidades
				var $tr = $(this).parents("tr");
				$tr.find(".caja").val('');
				$tr.find(".pieza").val('');
				$tr.find(".kilo").val('');
				$tr.find(".pesada").val('');
				reseteaDescuentoFila($tr);
			}
        });

		$('.checkImpresion').on('change', function (event) {
			event.preventDefault();
			
			if (flFactura && $(this).prop("checked"))
			{
				let ordentrabajo = $(this).parents("tr").find(".otcodigo").val();
				let tilde = this;
				let cliente_id = $("#cliente_id").val();
				let estadocliente = $("#estadocliente").val();
				let tiposuspensioncliente_id = $("#tiposuspensioncliente_id").val();
				let nombretiposuspensioncliente = $("#nombretiposuspensioncliente").val();
				let pedido_combinacion_id = $(this).parents("tr").find(".ids").val();
			
				// No deja factura cliente stock
				if (cliente_id == CLIENTE_STOCK_ID)
				{
					alert("No puede facturar cliente STOCK");
					$(tilde).prop("checked",false);
					return;
				}

				// Debe chequear estado del cliente
				if (window.clientePoliticaComercial && !window.clientePoliticaComercial.permiteOperacion('factura'))
				{
					alert(window.clientePoliticaComercial.mensaje('factura'));
					$(tilde).prop("checked",false);
					return;
				}
			
				// chequea si puede facturar
				if (ordentrabajo <= 0)
				{
					alert('No puede facturar porque no tiene OT generada');
					$(tilde).prop("checked",false);
					return;
				}

				// Busca si tiene factura asociada
				var listarUri = carpetaBase+"/ventas/estadoot/"+ordentrabajo+"/"+pedido_combinacion_id;
            
				$.get(listarUri, function(data){
					
					if (data.numerofactura == -3)
					{
						alert("OT no está terminada");

						$(tilde).prop("checked",false);
						return;						
					}
					if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
					{
						alert("OT ya facturada "+data.numerofactura);
						$(tilde).prop("checked",false);
						return;
					}
				});
			}
        });

        $(".unidadmedida_id").on('change', function() {
			// Blanquea cantidades y habilita descuento para recalcular
			var $tr = $(this).parents("tr");
			$tr.find(".caja").val('');
			$tr.find(".pieza").val('');
			$tr.find(".kilo").val('');
			$tr.find(".pesada").val('');
			reseteaDescuentoFila($tr);

			var unidadmedida = $(this).find('option:selected').text();

			$(this).parents("tr").find(".unidadmedida").val(unidadmedida);

			var umCarga = unidadmedida.toUpperCase();
			if (window.pedidoCargaEnPiezas) {
				if (umCarga === 'CAJ') {
					$(this).parents("tr").find(".caja").focus();
				} else {
					$(this).parents("tr").find(".pieza").focus();
				}
			} else if (umCarga == 'CAJ') {
				$(this).parents("tr").find(".caja").focus();
			} else if (umCarga == 'UN' || umCarga == 'KG') {
				$(this).parents("tr").find(".pieza").focus();
			} else {
				$(this).parents("tr").find(".kilo").focus();
			}
		});

        $(".caja").on('change', function() {
			if (esCambioCantidadPedidoDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadPedido($(this));
			// Con bonificación ya aplicada, lo tipeado es el total del renglón (no se vuelve a sumar).
			redondeaCaja(this, 1);
		});

        $(".pieza").on('change', function() {
			if (esCambioCantidadPedidoDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadPedido($(this));
			redondeaCaja(this, 2);
        });

        $(".kilo").on('change', function() {
			if (esCambioCantidadPedidoDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadPedido($(this));
			redondeaCaja(this, 3);
        });

        $(".pesada").on('change', function() {
			TotalPedido();
			controlarDiferenciaPesadaTrasCarga(this);
		});

        $(".descuentoventa_id").on('change', function() {
			let categoria_secos_id = $("#categoria_secos_id").val();
			let subcategoria_maquina_id = $("#subcategoria_maquina_id").val();
			let subcategoria_tira_id = $("#subcategoria_tira_id").val();
			
			let categoria_id = $(this).parents("tr").find(".categoria_id").val();
			let subcategoria_id = $(this).parents("tr").find(".subcategoria_id").val();
			let pieza = $(this).parents("tr").find(".pieza").val();
			let selectDescuento = $(this).parents("tr").find(".descuentoventa_id option:selected").text();
			let cantidadDescuento = selectDescuento.substring(0, 2); // Saca la cantidad del descuento del texto del select

			// Si es categoria secos y subcategoria maquina no permite descuento con piezas menores a cantidad del descuento
			if (categoria_id == categoria_secos_id && subcategoria_id == subcategoria_maquina_id && 
				parseFloat(pieza) < parseFloat(cantidadDescuento))
			{
				flAgregarRenglonTrasDescuentoPedido = false;
				alert('No puede usar descuento mayor a las piezas pedidas. Descuento Piezas '+cantidadDescuento+' Piezas Pedidas '+pieza);

				reseteaDescuentoFila($(this).parents("tr"));
			}
			else
			{
				let descuentoventa_id = $(this).parents("tr").find('.descuentoventa_id').val();
				
				$(this).parents("tr").find(".descuentoventaanterior_id").val(descuentoventa_id);
				$(this).parents("tr").find(".descuentoventa_id").attr('disabled', 'disabled');

				// Suma la bonificación a las piezas vendidas y redondea caja
				redondeaCaja(this, 4);
			}
        });

		$(".botonsincargo").on('click', function() {
			let kilo = $(this).parents("tr").find(".kilo").val();
			let articulo_id = $(this).parents("tr").find(".articulo_id").val();

			if (kilo > 0 && articulo_id > 0)
			{
				$(this).parents("tr").find(".sincargo").val('S');

				if (controlDescuento(this))
				{
					$(this).parents("tr").find(".precio").val(0);
					$(this).parents("tr").find(".codigoarticulo").attr('readonly', true);
					$(this).parents("tr").find(".caja").attr('readonly', true);
					$(this).parents("tr").find(".pieza").attr('readonly', true);
					$(this).parents("tr").find(".kilo").attr('readonly', true);
					$(this).parents("tr").find(".unidadmedida_id").attr('readonly', true);
					$(this).parents("tr").find(".descuentoventa_id").attr('readonly', true);
				}
				else
					$(this).parents("tr").find(".sincargo").val('N');
			}
        });

        // Acepta modal OT
        $('#aceptaOrdenTrabajoModal').on('click', function () {
            var leyenda = $("#leyendaot").val();
            var checkotstock = $("input:checkbox[class=checkboxotstock]:checked").val();
			var ordentrabajo_stock_codigo = $("#ordentrabajo_stock_codigo").val();
			var articulo_id = $(pedido_combinacion).parents('tr').find('.articulo').val();
			var combinacion_id = $(pedido_combinacion).parents('tr').find('.combinacion').val();
			var cantidad = $(pedido_combinacion).parents('tr').find('.cantidad').val();
			
			if (ordentrabajo_stock_codigo == '')
				ordentrabajo_stock_codigo = 0;

			// Elimina caracteres especiales de la leyenda
			var pattern = /[\^*@!"#$%&/,()=?¡!¿'\\]/gi;
			leyenda = leyenda.replace(pattern, ' ');

			if (ordentrabajo_stock_codigo > 0)
			{
				var listarUri = carpetaBase+"/ventas/controlaordentrabajostock/"+ordentrabajo_stock_codigo+"/"+articulo_id+"/"+combinacion_id;

				$.get(listarUri, function(data){
					if (data.estado != -1)
					{
						alert("Saldo lote "+ordentrabajo_stock_codigo+" Saldo "+data.saldo+" Cantidad "+cantidad+" Deposito "+data.deposito_id);

						if (data.saldo < cantidad)
						{
							alert('No puede hacer la orden de trabajo porque no tiene saldo suficiente');
							return;
						}
						if (data.deposito_id < 1)
						{
							alert('No puede hacer la orden de trabajo porque no tiene deposito asignado el lote');
							return;							
						}
						if (data.ot_aviso)
						{
							alert(data.ot_aviso);
							return;
						}
						$('#crearOrdenTrabajoModal').modal('hide');

						if (checkotstock == 'on')
							var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+
											$(pedido_combinacion).val()+"/on/"+ordentrabajo_stock_codigo+'/'+data.deposito_id+'/'+leyenda;
						else
							var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+
											$(pedido_combinacion).val()+"/off/"+ordentrabajo_stock_codigo+'/'+data.deposito_id+'/'+leyenda;
						$.get(listarUri, function(data){
							// Asigna ot id y nro. de orden 
							if (data.id > 0)
							{
								$(pedido_combinacion).parents('tr').find('.ot').val(data.id);
								$(pedido_combinacion).parents('tr').find('.otcodigo').val(data.nro_orden);
			
								alert("OT "+data.nro_orden+" creada con exito");
			
								$("#ordentrabajo_stock_codigo").val('');
							}
							else
							{
								alert(data.error || 'No se pudo generar la OT de stock');
							}
						}).fail(function(xhr){
							alert('Error al generar la OT: '+(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : (xhr.statusText || 'fallo de red')));
						});
					}
					else	
					{
						alert("Lote inexistente");
						return;
					}
				});
			}
			else
			{
				$('#crearOrdenTrabajoModal').modal('hide');

				if (checkotstock == 'on')
					var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"
									+$(pedido_combinacion).val()+"/on/"+ordentrabajo_stock_codigo+'/1/'+leyenda;
				else
					var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"
									+$(pedido_combinacion).val()+"/off/"+ordentrabajo_stock_codigo+'/1/'+leyenda;
	
				$.get(listarUri, function(data){
					// Asigna ot id y nro. de orden 
					if (data.id > 0)
					{
						$(pedido_combinacion).parents('tr').find('.ot').val(data.id);
						$(pedido_combinacion).parents('tr').find('.otcodigo').val(data.nro_orden);
	
						alert("OT "+data.nro_orden+" creada con exito");
	
						$("#ordentrabajo_stock_codigo").val('');
					}
					else
					{
						alert(data.error || 'No se pudo generar la OT');
					}
				}).fail(function(xhr){
					alert('Error al generar la OT: '+(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : (xhr.statusText || 'fallo de red')));
				});
			}
		});

		// Asigna los lotes a cada item
		$('#lote_id').on('change', function () {
			var lote_id = $(this).val();
			
			$(".loteids").each(function() {
				$(this).val(lote_id);
			});
		});

		// Control de pesada
	}

	function sumaKilos(modalactivo, clasetalle)
	{
		totPares = 0;

		$("#"+modalactivo+" ."+clasetalle).each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totPares += parseFloat($(this).val());
		});
	}

	function muestraTotalPares()
	{
		$("#totPares").val(totPares.toFixed(0));

		if (flFactura)
			$("#facturartotpares").val(totPares.toFixed(0));
	}

	function TotalPedido()
	{
		let totCaja = 0;
		let totPieza = 0;
		let totKilo = 0;
		let totPesada = 0;

		$(".caja").each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totCaja += parseFloat($(this).val());
		});
		sincronizarTotalCajasPedido(totCaja);
		$(".pieza").each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totPieza += parseFloat($(this).val());
		});
		$("#totalpiezaspedido").val(totPieza.toFixed(2));		
		$(".kilo").each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totKilo += parseFloat($(this).val());
		});
		$("#totalkilospedido").val(totKilo.toFixed(2));
		$(".pesada").each(function() {
			if (parseFloat($(this).val()) >= 0.01 && parseFloat($(this).val()) <= 999999)
				totPesada += parseFloat($(this).val());
		});
		$("#totalkilospesados").val(totPesada.toFixed(2));
	}

	function sumaanulacionPares()
	{
		totPares = 0;

		$(".cantidadesportallesa").each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totPares += parseFloat($(this).val());
		});
	}

	function muestraanulacionTotalPares()
	{
		$("#totanulacionPares").val(totPares.toFixed(0));
	}

	function muestrahistoriaTotalPares()
	{
		$("#tothistoriaPares").val(totPares.toFixed(0));
	}

	// Manejo de grilla 

    $(function () {
		if (window.pedidoModoIndexFacturacion) {
			return;
		}

        $('#agrega_renglon').on('click', agregaRenglon);
        $(document).on('click', '.eliminar', borraRenglon);
        $(document).on('click', '.anulaitem', anulaItem);
		$(document).on('click', '.historiaitem', historiaItem);

		// Si no tiene items agrega el primero (sin robar foco del cliente)
		if(!$('.item-pedido').length)
			agregaRenglon(event, { enfocarArticulo: false });

		let cliente_id = $("#cliente_id").val();
		if (cliente_id == CLIENTE_STOCK_ID)
			$("#divlote").show();
		else
			$("#divlote").hide();

		enfocarCodigoClientePedidoAlCargar();

		pedidoPrepararDeteccionCambios();
    });

    function agregaRenglon(event, opciones){
		opciones = opciones || {};

		if ($('#formgeneral').hasClass('pedido-bloqueado-padron')) {
			if (typeof window.notificarBloqueoPadronCliente === 'function') {
				window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede agregar ítems con este cliente.');
			} else {
				alert('Problemas en ARCA: no puede agregar ítems con este cliente.');
			}
			return;
		}

		if (event != undefined)
        	event.preventDefault();
        var renglon = $('#template-renglon').html();

        $("#tbody-tabla").append(renglon);
        actualizaRenglones();

		activa_eventos(false);

		if (opciones.enfocarArticulo !== false) {
			$('#itemspedido-table').find('tr').last().find('.codigoarticulo').focus();
		}
	}

	// Anula item 
    function anulaItem() {
		let estadoPedido = $('#estadopedido').val();

		if (estadoPedido != 'Pendiente')
		{
			alert("No puede anular un item que no está en estado pendiente");
		}
		else
		{
			motivoAnulacionOt = $(this).parents('tr').find('.motivosanulacion').val();
			itemAnulacionOt = $(this);

			itemAnulacion = $(this).parents('tr').find('.item');
			itemAnulacionId = $(this).parents('tr').find('.ids').val();
			botonAnulacion = $(this).parents('tr').find('.ianulaItem');
			descripcion_articulo = $(this).parents('tr').find('.descripcionarticulo').val();
			kiloanulacion = $(this).parents('tr').find('.kilo').val();

			flAnulacionItem = true;

			$("#anulacionModal").modal('show');
		}
	}

	// Controla apertura modal de anulacion
	$('#anulacionModal').on('show.bs.modal', function (event) {
  		var modal = $(this);
		modalActivo = "anulacionModal";

		if (botonAnulacion.hasClass('text-danger'))
	  	{
			var tituloModal = "Anulación item ";
  			modal.find('#aceptaanulacionModal').attr("title", "Anula item");
			$("#motivocierrepedido").hide();
	  	}
		else
	  	{
			var tituloModal = "Recupera item ";
  			modal.find('#aceptaanulacionModal').attr("title", "Recupera item");
			$("#motivocierrepedido").show();
			$("#nombremotivoanulacion").empty();
			$("#nombremotivoanulacion").append(motivoAnulacionOt);
		}
  		modal.find('.modal-title').text(tituloModal+descripcion_articulo);
  		modal.find('#anulacionModal').empty();
  		modal.find('#anulacionModal').append('');
		$('#totanulacionPares').val(kiloanulacion);
	});

	$('#cierraanulacionModal').on('click', function () {
	  	flAnulacionItem = false;
	});

	// Acepta modal de anulacion de item
	$('#aceptaanulacionModal').on('click', function () {
	  	let nuevoClienteId = 0;
	  	let motivoAnulacionId = $('#motivoanulacion_id').val();

		if (motivoAnulacionId == '')
		{
			alert("Debe ingresar motivo");
			return;
		}
	  	flAnulacionItem = false;
		codigoAnulacionOt = 'xxx';
		$('#anulacionModal').modal('hide');

	  	// Anula el item 
        $.get(carpetaBase+'/ventas/anularitempedido/'+itemAnulacionId+'/'+codigoAnulacionOt+'/'+motivoAnulacionId+'/'+nuevoClienteId, function(data){
            if (!data || (data.retorno !== 'anulado' && data.retorno !== 'recuperado')) {
                alert((data && data.error) || 'No se pudo anular el item.');
                return;
            }
            var ret = [data.retorno];
            $.each(ret, function(index,value){
				// Facturar, remitir y pesar leen este campo: tiene que reflejar lo grabado.
				$(itemAnulacionOt).parents('tr').find('.estados').val(value == 'anulado' ? 'A' : 'P');
				if (value == 'anulado')
				{
					$(itemAnulacion).css("background-color","red");
					$(itemAnulacion).css("font-weight","900");
					$(itemAnulacion).parents('tr').find('.anulaitem').attr("title", "Recupera item");
					alert("Item anulado con exito");
					$(itemAnulacionOt).parents('tr').find('.motivosanulacion').val($("select[id=motivoanulacion_id] option:selected").text());
				}
				else
				{
					$(itemAnulacion).css("background-color","");
					$(itemAnulacion).css("font-weight","normal");
					$(itemAnulacion).parents('tr').find('.anulaitem').attr("title", "Anula item");
					alert("Item recuperado con exito");
				}
				// Cambia atributo del boton
				botonAnulacion.attr('class', botonAnulacion.hasClass('fa fa-window-close text-success ianulaItem') ? 
										'fa fa-window-close text-danger ianulaItem' : 
										'fa fa-window-close text-success ianulaItem' );
			});
        });
        setTimeout(() => {
        }, 3000);
	});

	$('#anulacionModal').on('hidden.bs.modal', function () {
		// Inicializa variables modal
		talles_txt = "";
		medidas_txt = "";
		precios_txt = "";
		tallesid_txt = "";
	});

	// Muestra historia del item
    function historiaItem() {
		itemAnulacionOt = $(this);
		flAnulacionItem = true;

		setTimeout(() => {
			descripcion_articulo = $(this).parents('tr').find('.descripcionarticulo').val();
			kiloanulacion = $(this).parents('tr').find('.kilo').val();
			itemPedido_id = $(this).parents('tr').find('.ids').val();

			$("#historiaModal").modal('show');
		}, 300);
	}

	// Controla apertura modal de historia
	$('#historiaModal').on('show.bs.modal', function (event) {
		var modal = $(this);
		let tituloModal = "Historia Anulación Item ";

		modal.find('.modal-title').text(tituloModal+descripcion_articulo);
		modal.find('#historiaModal').empty();
		modal.find('#historiaModal').append('');

		var wrapper = $("#tbody-historia");

		let url = carpetaBase+'/ventas/leerhistoriaitempedido/'+itemPedido_id;

		$.get(url, function(historia){

			$(wrapper).empty();

			var hist = $.map(historia, function(value, index){
				return [value];
			});
			$.each(hist, function(index,value){
				let fechaCierre = Date.parse(value.created_at);

				if (value.cliente_id != null)
					var cliente = value.clientes.nombre;
				else
					var cliente = '';

				switch(value.estado)
				{
					case 'A':
						var estado = 'Anulado';
						break;
					case 'P':
						var estado = 'Pendiente';
						break;
				}

				$(wrapper).append('<tr>'+
                            '<td>'+
                                '<input type="text" name="historiafechas[]" class="form-control historiafecha" value="'+new Date(fechaCierre).toLocaleString("es-AR")+'" readonly>'+
                            '</td>'+
                            '<td>'+
                                '<input type="text" name="historiamotivos[]" class="form-control historiamotivo" value="'+value.motivoscierrepedido.nombre+'" readonly>'+
                            '</td>'+
                            '<td>'+
                                '<input type="text" name="historiaclientes[]" class="form-control historiacliente" value="'+cliente+'" readonly>'+
                            '</td>'+
                            '<td>'+
                                '<input type="text" name="historiaobservaciones[]" class="form-control historiaobservacione" value="'+value.observacion+'" readonly>'+
                            '</td>'+
							'<td>'+
                                '<input type="text" name="historiaestados[]" class="form-control historiaestado" value="'+estado+'" readonly>'+
                            '</td>'+
                        '</tr>');
			});
		});

		$('#tothistoriaPares').val(kiloanulacion);
	});

	$('#aceptahistoriaModal').on('click', function () {
		$('#historiaModal').modal('hide');
		flAnulacionItem = false;
	});

	$('#historiaModal').on('hidden.bs.modal', function () {
		// Inicializa variables modal
		talles_txt = "";
		medidas_txt = "";
		precios_txt = "";
		tallesid_txt = "";
	});

    function borraRenglon() {
        event.preventDefault();
		ordentrabajo = $(this).parents('tr').find('.otcodigo').val();
		let pedido_combinacion_id = $(this).parents("tr").find(".ids").val();
		
		// Busca si tiene factura asociada
		var listarUri = carpetaBase+"/ventas/estadoot/"+ordentrabajo+"/"+pedido_combinacion_id;
		var flError = false;

		$.get(listarUri, function(data){
							
			if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
			{
				alert("Item ya facturado "+data.numerofactura);
				flError = true;
			}
		});

		setTimeout(() => {
			if (!flError)
			{
				if (confirm("¿Desea borrar renglon?"))
				{
					$(this).parents('tr').remove();
					actualizaRenglones();
				}
				TotalPedido();
			}
		}, 300);
	}

    function actualizaRenglones() {
        var item = 1;

        $("#tbody-tabla .item").each(function() {
            $(this).val(item++);
        });
    }

	function preparaPreFactura()
	{
        $("#tbody-tabla .checkImpresion").each(function() {
			$(this).show();
		});
		flFactura = false;
		$("#imprimePreFactura").show();
	}

	function preparaFactura()
	{
        $("#tbody-tabla .checkImpresion").each(function() {
			$(this).show();
		});
		flFactura = true;
		$("#generaFactura").show();
	}

	function imprimePreFactura()
	{
		let checksId=[];
		let itemId;
	  	let pedidoId = $("#pedidoid").val();
		let descuentoLinea;

		$("input[type=checkbox]:checked").each(function(){
			
	  		itemId = $(this).parents('tr').find('.ids').val();
    		checksId.push(itemId);

		});
		descuentoLinea = prompt("Ingrese descuento de linea: ");
		if (descuentoLinea === null) {
			return;
		}
		descuentoLinea = String(descuentoLinea).trim();
		if (descuentoLinea === '' || descuentoLinea.toLowerCase() === 'null') {
			descuentoLinea = '0';
		}

		let listarUri = carpetaBase+"/ventas/listarprefactura"+"/"+pedidoId+'/'+checksId+"/"+descuentoLinea;
		document.location.href= listarUri;
	}

	function abrirModalEmisionPedidoSiPadronOk()
	{
		var clienteIdFactura = $("#cliente_id").val();

		// Si el padrón/APOC ya está OK (validación al cargar el pedido), no reconsultar ARCA al abrir.
		if (typeof window.padronOperacionClienteOk === 'function'
			&& window.padronOperacionClienteOk(clienteIdFactura)) {
			generaFacturaAbrirModal();
			return;
		}

		if (typeof window.ejecutarSiPadronOperacionOk === 'function') {
			window.ejecutarSiPadronOperacionOk(clienteIdFactura, generaFacturaAbrirModal);
			return;
		}

		generaFacturaAbrirModal();
	}

	var pedidoSnapshotFacturar = null;
	var pedidoUsuarioEdito = false;
	var pedidoGrabandoAntesFacturar = false;

	function pedidoMarcarSnapshotSiNoEdito()
	{
		if (pedidoUsuarioEdito || !pedidoPuedeGuardarseAntesDeFacturar()) {
			return;
		}
		pedidoSnapshotFacturar = $('#formgeneral').serialize();
	}

	function pedidoPrepararDeteccionCambios()
	{
		var $form = $('#formgeneral');
		if (!$form.length || !$form.attr('action')) {
			return;
		}
		$form.on('input change', 'input, select, textarea', function () {
			pedidoUsuarioEdito = true;
		});
		setTimeout(pedidoMarcarSnapshotSiNoEdito, 4000);
	}

	function pedidoPuedeGuardarseAntesDeFacturar()
	{
		var $form = $('#formgeneral');
		if (window.pedidoModoIndexFacturacion || !$form.length) {
			return false;
		}
		var method = String($form.find('input[name="_method"]').val() || '').toUpperCase();
		return method === 'PUT' && !!$form.attr('action');
	}

	function pedidoTieneLineaNueva()
	{
		var falta = false;
		$('#tbody-tabla tr.item-pedido').each(function () {
			var articuloId = parseInt($(this).find('.articulo_id').val(), 10) || 0;
			var lineaId = parseInt($(this).find('.ids').val(), 10) || 0;
			if (articuloId > 0 && lineaId <= 0) {
				falta = true;
			}
		});
		return falta;
	}

	function pedidoHuboCambiosParaFacturar()
	{
		if (!pedidoPuedeGuardarseAntesDeFacturar()) {
			return false;
		}
		if (pedidoTieneLineaNueva() || pedidoUsuarioEdito) {
			return true;
		}
		if (pedidoSnapshotFacturar === null) {
			return false;
		}
		return $('#formgeneral').serialize() !== pedidoSnapshotFacturar;
	}

	function aplicarLineasGuardadasPedido(lineas)
	{
		var usadas = {};
		var estadosGuardados = {};
		(lineas || []).forEach(function (linea) {
			if (!linea || !linea.id) {
				return;
			}
			usadas[String(linea.id)] = false;
			if (linea.estado) {
				estadosGuardados[String(linea.id)] = linea.estado;
			}
		});
		$('#tbody-tabla tr.item-pedido').each(function () {
			var $tr = $(this);
			var actual = parseInt($tr.find('.ids').val(), 10) || 0;
			if (actual > 0) {
				usadas[String(actual)] = true;
				if (estadosGuardados[String(actual)]) {
					$tr.find('.estados').val(estadosGuardados[String(actual)]);
				}
			}
		});
		$('#tbody-tabla tr.item-pedido').each(function () {
			var $tr = $(this);
			var actual = parseInt($tr.find('.ids').val(), 10) || 0;
			if (actual > 0) {
				return;
			}
			var nro = parseInt($tr.find('.item').val(), 10) || 0;
			var articuloId = String($tr.find('.articulo_id').val() || '');
			var i;
			for (i = 0; i < (lineas || []).length; i++) {
				var linea = lineas[i];
				var lineaId = String(linea.id || '');
				if (!lineaId || usadas[lineaId]) {
					continue;
				}
				if (parseInt(linea.numeroitem, 10) === nro && String(linea.articulo_id || '') === articuloId) {
					$tr.find('.ids').val(linea.id);
					if (!$tr.find('.estados').val()) {
						$tr.find('.estados').val('P');
					}
					usadas[lineaId] = true;
					break;
				}
			}
		});
	}

	function sincronizarDescuentoAnteriorPedido()
	{
		$('#tbody-tabla tr.item-pedido').each(function () {
			var $tr = $(this);
			var descuentoId = $tr.find('.descuentoventa_id').val() || '';
			var anterior = $tr.find('.descuentoventaanterior_id').val() || '';
			if (descuentoId !== '') {
				$tr.find('.descuentoventaanterior_id').val(descuentoId);
			} else if (anterior !== '' && $tr.find('.descuentoventa_id').prop('disabled')) {
				// Select deshabilitado (Select2 a veces pierde .val): conservar el hidden.
				$tr.find('.descuentoventa_id').val(anterior);
			}
		});
	}
	window.sincronizarDescuentoAnteriorPedido = sincronizarDescuentoAnteriorPedido;

	function sincronizarTotalCajasPedido(totCajaLineas)
	{
		var $total = $('#totalcajaspedido');
		if (!$total.length) {
			return;
		}
		var manual = $total.data('cajas-manual');
		var cajaReales = $('#caja_reales').val();
		if (manual) {
			var editado = parseInt(String($total.val() || '0').replace(',', '.'), 10);
			if (!isNaN(editado) && editado >= 0) {
				$('#caja_reales').val(editado > 0 ? editado : '');
			}
			return;
		}
		if (cajaReales !== '' && cajaReales !== undefined && !isNaN(parseInt(cajaReales, 10)) && parseInt(cajaReales, 10) > 0) {
			$total.val(parseInt(cajaReales, 10));
			return;
		}
		$total.val(Math.round(totCajaLineas || 0));
	}

	function mensajeErrorGuardadoPedido(xhr)
	{
		var data = xhr && xhr.responseJSON ? xhr.responseJSON : null;
		if (data && data.error) {
			return String(data.error);
		}
		if (data && data.message) {
			return String(data.message);
		}
		if (data && data.errores && data.errores.length) {
			return String(data.errores[0]);
		}
		return 'No se pudo actualizar el pedido' + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ').' : '.');
	}

	function continuarEmisionPedidoTrasGuardar(seguir)
	{
		if (pedidoGrabandoAntesFacturar) {
			return;
		}
		if (!pedidoHuboCambiosParaFacturar()) {
			seguir();
			return;
		}
		if ($('#formgeneral').hasClass('pedido-bloqueado-padron')) {
			if (typeof window.notificarBloqueoPadronCliente === 'function') {
				window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede guardar el pedido con este cliente.');
			} else {
				alert('Problemas en ARCA: no puede guardar el pedido con este cliente.');
			}
			return;
		}
		if (typeof validarRepartoAntesGuardar === 'function' && !validarRepartoAntesGuardar()) {
			return;
		}
		if (typeof validarListaprecioLineasFormularioVentas === 'function'
			&& !validarListaprecioLineasFormularioVentas('#tbody-tabla tr')) {
			return;
		}

		sincronizarDescuentoAnteriorPedido();
		pedidoGrabandoAntesFacturar = true;
		if (window.PedidoProcesoOverlay && typeof window.PedidoProcesoOverlay.iniciar === 'function') {
			window.PedidoProcesoOverlay.iniciar(['Actualizando el pedido…'], 'Actualizando el pedido…');
		}

		$.ajax({
			url: $('#formgeneral').attr('action'),
			method: 'POST',
			data: $('#formgeneral').serialize() + '&grabado_previo_facturar=1',
			dataType: 'json',
			headers: { 'Accept': 'application/json' }
		}).done(function (data) {
			if (!data || data.ok !== true) {
				var msg = (data && data.error) ? data.error : 'No se pudo actualizar el pedido.';
				if (window.toastr) {
					toastr.error(msg, 'Pedido', { timeOut: 9000, closeButton: true });
				} else {
					alert(msg);
				}
				return;
			}
			aplicarLineasGuardadasPedido(data.lineas || []);
			if (data.codigo) {
				$('#codigo').val(data.codigo);
				$('#codigopedido').val(data.codigo);
			}
			pedidoUsuarioEdito = false;
			pedidoSnapshotFacturar = $('#formgeneral').serialize();
			if (pedidoTieneLineaNueva()) {
				var msgLinea = 'El pedido se actualizó, pero una línea nueva no quedó identificada. Corrija el renglón y vuelva a facturar.';
				if (window.toastr) {
					toastr.error(msgLinea, 'Pedido', { timeOut: 9000, closeButton: true });
				} else {
					alert(msgLinea);
				}
				return;
			}
			seguir();
		}).fail(function (xhr) {
			var msg = mensajeErrorGuardadoPedido(xhr);
			if (window.toastr) {
				toastr.error(msg, 'Pedido', { timeOut: 9000, closeButton: true });
			} else {
				alert(msg);
			}
		}).always(function () {
			pedidoGrabandoAntesFacturar = false;
			if (window.PedidoProcesoOverlay && typeof window.PedidoProcesoOverlay.detener === 'function') {
				window.PedidoProcesoOverlay.detener();
			}
		});
	}

	function generaFactura()
	{
		window.modoEmisionPedido = 'factura';
		if (typeof window.clienteEsDespacho === 'function' && window.clienteEsDespacho($('#cliente_id').val())) {
			alert(window.mensajeClienteDespachoNoFacturable());
			return;
		}
		if (typeof validarRepartoAntesGuardar === 'function' && !validarRepartoAntesGuardar()) {
			return;
		}
		if (typeof validarLugarEntregaAntesGuardar === 'function' && !validarLugarEntregaAntesGuardar()) {
			return;
		}

		continuarEmisionPedidoTrasGuardar(abrirModalEmisionPedidoSiPadronOk);
	}

	function generaRemito()
	{
		window.modoEmisionPedido = 'remito';
		if (typeof validarRepartoAntesGuardar === 'function' && !validarRepartoAntesGuardar()) {
			return;
		}
		if (typeof validarLugarEntregaAntesGuardar === 'function' && !validarLugarEntregaAntesGuardar()) {
			return;
		}

		continuarEmisionPedidoTrasGuardar(abrirModalEmisionPedidoSiPadronOk);
	}

	function transferirPedidoDespacho()
	{
		var form = document.getElementById('form-transferir-despacho');
		if (!form) {
			return;
		}
		if (!confirm('¿Transferir la pesada guardada al depósito del despacho?\nNo se factura este pedido. Guarde la pesada antes si acaba de pesarla.')) {
			return;
		}
		if (window.PedidoProcesoOverlay && typeof window.PedidoProcesoOverlay.iniciar === 'function') {
			window.PedidoProcesoOverlay.iniciar(['Generando transferencia al despacho…'], 'Transferir al despacho');
		}
		form.submit();
	}

	function pesadaNumericaFilaPedido($tr) {
		var raw = (($tr.find('.pesada').val() || '') + '').replace(',', '.');
		var n = parseFloat(raw);
		return isNaN(n) ? 0 : n;
	}

	/** Sin porcentaje configurado: |pesada − kilos línea| ≥ este valor abre modal de aviso (kg). */
	var TOLERANCIA_DIFERENCIA_PESADA_KG = 2;
	var avisoDiferenciaPesadaCtx = null;

	/** % de los kilos de la línea (Configuración general → Ventas, El Bierzo). null = kilos fijos. */
	function toleranciaPesadaPct() {
		var pct = parseFloat($('#modalAvisoDiferenciaPesada').attr('data-tolerancia-pct'));
		return isNaN(pct) ? null : pct;
	}

	/** Como a-pedido.c: con porcentaje avisa solo si la diferencia lo supera (igual no avisa). */
	function diferenciaPesadaFueraDeTolerancia(d) {
		var pct = toleranciaPesadaPct();
		if (pct === null) {
			return d.diff >= TOLERANCIA_DIFERENCIA_PESADA_KG;
		}
		return d.diff - (d.kilo * pct / 100) > 0.0001;
	}

	function parseNumeroPesadaPedido(val) {
		var n = parseFloat(String(val == null ? '' : val).replace(',', '.'));
		return isNaN(n) ? 0 : n;
	}

	function datosDiferenciaPesadaFila($tr) {
		var kilo = parseNumeroPesadaPedido($tr.find('.kilo').val());
		var pesada = parseNumeroPesadaPedido($tr.find('.pesada').val());
		var sku = (($tr.find('.codigoarticulo').val() || '') + '').trim();
		var desc = (($tr.find('.descripcionarticulo').val() || '') + '').trim();
		var articulo = sku;
		if (desc) {
			articulo = sku ? (sku + ' — ' + desc) : desc;
		}
		return {
			kilo: kilo,
			pesada: pesada,
			diff: Math.abs(pesada - kilo),
			articulo: articulo || '—'
		};
	}

	function pesadaFilaRequiereAvisoDiferencia($tr) {
		if (!$tr || !$tr.length) {
			return false;
		}
		var d = datosDiferenciaPesadaFila($tr);
		if (!(d.pesada > 0) || !(d.kilo > 0)) {
			return false;
		}
		if (!diferenciaPesadaFueraDeTolerancia(d)) {
			return false;
		}
		var $pesada = $tr.find('.pesada');
		var validado = $pesada.data('pesadaDiferenciaValidada');
		if (validado != null && Math.abs(parseNumeroPesadaPedido(validado) - d.pesada) < 0.001) {
			return false;
		}
		return true;
	}

	function invalidarValidacionDiferenciaPesada($input) {
		var $pesada = $($input);
		var validado = $pesada.data('pesadaDiferenciaValidada');
		if (validado == null) {
			return;
		}
		var actual = parseNumeroPesadaPedido($pesada.val());
		if (Math.abs(parseNumeroPesadaPedido(validado) - actual) >= 0.001) {
			$pesada.removeData('pesadaDiferenciaValidada');
		}
	}

	function primeraFilaPedidoConAvisoDiferenciaPesada() {
		var $encontrada = null;
		$('#tbody-tabla tr.item-pedido').each(function () {
			var $tr = $(this);
			if (pesadaFilaRequiereAvisoDiferencia($tr)) {
				$encontrada = $tr;
				return false;
			}
		});
		return $encontrada;
	}

	function pintarModalAvisoDiferenciaPesada(datos) {
		$('#aviso-diferencia-pesada-articulo').text(datos.articulo);
		$('#aviso-diferencia-pesada-kilo').text(datos.kilo.toFixed(2) + ' kg');
		$('#aviso-diferencia-pesada-pesada').text(datos.pesada.toFixed(2) + ' kg');
		var pct = toleranciaPesadaPct();
		if (pct !== null) {
			$('#aviso-diferencia-pesada-diff').text(
				datos.diff.toFixed(2) + ' kg, ' + (datos.diff * 100 / datos.kilo).toFixed(2) + ' % (tolerancia '
				+ pct + ' % = ' + (datos.kilo * pct / 100).toFixed(2) + ' kg)'
			);
			$('#aviso-diferencia-pesada-texto').text(
				'La pesada cargada difiere en más del ' + pct
				+ ' % respecto de los kilos de la línea. Validá el valor o modificá la pesada.'
			);
			return;
		}
		$('#aviso-diferencia-pesada-diff').text(
			datos.diff.toFixed(2) + ' kg (tolerancia < ' + TOLERANCIA_DIFERENCIA_PESADA_KG + ' kg)'
		);
		$('#aviso-diferencia-pesada-texto').text(
			'La pesada cargada difiere en ' + TOLERANCIA_DIFERENCIA_PESADA_KG
			+ ' kg o más respecto de los kilos de la línea. Validá el valor o modificá la pesada.'
		);
	}

	function cerrarModalAvisoDiferenciaPesada() {
		$('#modalAvisoDiferenciaPesada').modal('hide');
	}

	function mostrarModalAvisoDiferenciaPesada($tr, opciones) {
		opciones = opciones || {};
		if (!$tr || !$tr.length || !$('#modalAvisoDiferenciaPesada').length) {
			if (typeof opciones.onValidar === 'function') {
				opciones.onValidar();
			}
			return;
		}
		var datos = datosDiferenciaPesadaFila($tr);
		avisoDiferenciaPesadaCtx = {
			$tr: $tr,
			pesada: datos.pesada,
			onValidar: opciones.onValidar || null,
			onModificar: opciones.onModificar || null
		};
		pintarModalAvisoDiferenciaPesada(datos);
		$('#modalAvisoDiferenciaPesada').modal('show');
	}

	function validarAvisoDiferenciaPesadaActual() {
		var ctx = avisoDiferenciaPesadaCtx;
		if (!ctx || !ctx.$tr || !ctx.$tr.length) {
			cerrarModalAvisoDiferenciaPesada();
			return;
		}
		ctx.$tr.find('.pesada').data('pesadaDiferenciaValidada', ctx.pesada);
		var onValidar = ctx.onValidar;
		avisoDiferenciaPesadaCtx = null;
		cerrarModalAvisoDiferenciaPesada();
		if (typeof onValidar === 'function') {
			onValidar();
		}
	}

	function modificarAvisoDiferenciaPesadaActual() {
		var ctx = avisoDiferenciaPesadaCtx;
		var $tr = ctx && ctx.$tr ? ctx.$tr : null;
		var onModificar = ctx && ctx.onModificar ? ctx.onModificar : null;
		avisoDiferenciaPesadaCtx = null;
		cerrarModalAvisoDiferenciaPesada();

		if (typeof onModificar === 'function') {
			onModificar($tr);
			return;
		}

		if ($tr && $tr.length) {
			var el = $tr.find('.pesada')[0];
			if (el && esCampoPedidoEnfocable(el)) {
				setTimeout(function () {
					focuseCampoPedido(el);
				}, 300);
			}
		}
	}

	function continuarAceptarPesadasTrasAviso() {
		var $siguiente = primeraFilaPedidoConAvisoDiferenciaPesada();
		if ($siguiente && $siguiente.length) {
			mostrarModalAvisoDiferenciaPesada($siguiente, {
				onValidar: continuarAceptarPesadasTrasAviso,
				onModificar: function ($tr) {
					$('#pesadaModal').modal('hide');
					if ($tr && $tr.length) {
						var el = $tr.find('.pesada')[0];
						if (el && esCampoPedidoEnfocable(el)) {
							setTimeout(function () {
								focuseCampoPedido(el);
							}, 300);
						}
					}
				}
			});
			return;
		}
		$('#pesadaModal').modal('hide');
		TotalPedido();
	}

	function controlarDiferenciaPesadaTrasCarga($input) {
		var $pesada = $($input);
		invalidarValidacionDiferenciaPesada($pesada);
		var $tr = $pesada.closest('tr.item-pedido');
		if (!pesadaFilaRequiereAvisoDiferencia($tr)) {
			return;
		}
		mostrarModalAvisoDiferenciaPesada($tr);
	}

	function mensajeEmisionPedidoSinItems() {
		var esRemito = window.modoEmisionPedido === 'remito';
		if (window._pedidoItemsSinPesadaExcluidos > 0) {
			return esRemito
				? 'No se puede generar remito: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.'
				: 'No se puede facturar: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.';
		}
		return esRemito
			? 'No hay ítems pendientes en el pedido para remitir.'
			: 'No hay ítems pendientes en el pedido para facturar.';
	}

	function tituloEmisionPedido() {
		return window.modoEmisionPedido === 'remito' ? 'Generar remito' : 'Facturar pedido';
	}

	function estadoItemPendienteFacturable($tr) {
		var estadoItem = String($tr.find('.estados').val() || '').trim().toUpperCase();
		// Bierzo ERP: P / 0 = pendiente
		if (estadoItem === 'P' || estadoItem === '0') {
			return true;
		}
		// Interforming (Anita): Aprobado / Entregado — mismo criterio que PedidoInterformingFacturacionSupport
		if (window.pedidoSinRemitoObligatorio && (estadoItem === 'A' || estadoItem === 'E')) {
			return true;
		}
		return false;
	}

	function generaFacturaAbrirModal()
	{
		let itemId, otId;
		
		preciosfactura_txt = [];
		titulofactura_txt = [];
		pedido_articulo_ids = [];
		offFactura = 0;
		window._pedidoItemsSinPesadaExcluidos = 0;

		cliente_id = $("#cliente_id").val();
		
		$("#tbody-tabla .articulo_id").each(function(){
			var $tr = $(this).parents('tr');
			itemId = $tr.find('.ids').val();

			if (window.modoEmisionPedido === 'factura' || window.modoEmisionPedido === 'remito') {
				if (!estadoItemPendienteFacturable($tr)) {
					return;
				}
				if (pesadaNumericaFilaPedido($tr) <= 0) {
					window._pedidoItemsSinPesadaExcluidos++;
					return;
				}
			}
			
			if (!itemFacturado(itemId))
			{
				pedido_articulo_ids.push(itemId);

				descripcion_articulo = $tr.find(".descripcionarticulo").val();
				kilo = $tr.find(".kilo").val();

				articulo_id = $tr.find(".articulo_id").val();

				cantidades=[];
				precios=[];
			
			}
		});
		nombrecliente = $("#nombrecliente").val();
		descuentoCliente = $('#descuento').val();

		if ((window.modoEmisionPedido === 'factura' || window.modoEmisionPedido === 'remito')
			&& pedido_articulo_ids.length === 0) {
			var msgSinPesada = mensajeEmisionPedidoSinItems();
			if (window.toastr) {
				toastr.error(msgSinPesada, tituloEmisionPedido(), { timeOut: 9000, closeButton: true, progressBar: true });
			} else {
				alert(msgSinPesada);
			}
			return;
		}

		if (window.modoEmisionPedido === 'factura'
			&& window.clienteAvisos
			&& typeof window.clienteAvisos.antesDeFacturar === 'function'
			&& !window.clienteAvisos.antesDeFacturar(cliente_id)) {
			return;
		}

		$("#facturarPedidoModal").modal('show');
	}

	function datosLugarEntregaFacturaPedido() {
		var modal = $('#facturarPedidoModal');
		return {
			cliente_entrega_id: modal.find('#factura_pedido_cliente_entrega_id').val() || $('#cliente_entrega_id').val() || '',
			lugarentrega: String(modal.find('#factura_pedido_lugarentrega').val() || $('#lugarentrega').val() || '').trim()
		};
	}

	function sincronizarLugarEntregaPedidoDesdeModal() {
		var datos = datosLugarEntregaFacturaPedido();
		if (datos.cliente_entrega_id) {
			$('#cliente_entrega_id').val(datos.cliente_entrega_id);
			$('#cliente_entrega_id_previa').val(datos.cliente_entrega_id);
		}
		if (datos.lugarentrega) {
			$('#lugarentrega').val(datos.lugarentrega);
			$('#entrega_nombre').val(datos.lugarentrega);
		}
	}

	function hidratarLugarEntregaFacturaPedido(modal) {
		var clienteId = $('#cliente_id').val();
		var $sel = modal.find('#factura_pedido_cliente_entrega_id');
		var $txt = modal.find('#factura_pedido_lugarentrega');
		var $aviso = modal.find('#aviso-lugarentrega-factura-pedido');
		var $label = modal.find('#label-factura-pedido-lugarentrega');
		var idActual = $sel.val() || $('#cliente_entrega_id').val() || '';
		var textoActual = String($txt.val() || $('#lugarentrega').val() || '').trim();

		$aviso.text('');
		$label.removeClass('requerido');

		if (!clienteId) {
			$sel.hide().empty();
			$txt.prop('readonly', false).val(textoActual);
			return;
		}

		$.get(carpetaBase + '/ventas/leercliente_entrega/' + clienteId, function (data) {
			var entr = $.map(data, function (value) { return [value]; });
			window._entregasClienteActual = entr;
			var nombradas = entregasNombradasCliente(entr);

			$sel.empty().append($('<option></option>').val('').text('-- Seleccionar --'));
			$.each(entr, function (_, entrega) {
				$sel.append($('<option></option>').val(entrega.id).text(etiquetaLugarEntrega(entrega)));
			});

			if (entr.length) {
				$sel.show();
				if (idActual && $sel.find('option[value="' + idActual + '"]').length) {
					$sel.val(idActual);
				} else if (entr.length === 1) {
					$sel.val(entr[0].id);
				}
				if ($sel.val()) {
					var elegida = null;
					$.each(entr, function (_, entrega) {
						if (String(entrega.id) === String($sel.val())) {
							elegida = entrega;
						}
					});
					$txt.val(etiquetaLugarEntrega(elegida) || textoActual);
				} else {
					$txt.val(textoActual);
				}
				$txt.prop('readonly', nombradas.length > 0);
				if (nombradas.length) {
					$label.addClass('requerido');
					if (!$sel.val() && !String($txt.val() || '').trim()) {
						$aviso.text('Este cliente tiene lugares de entrega. Elija uno para facturar.');
					}
				} else {
					$aviso.text('El lugar del ABM no tiene nombre. Puede completarlo aquí o cargarlo en el cliente.');
				}
			} else {
				$sel.hide().val('');
				$txt.prop('readonly', false).val(textoActual);
				$aviso.html('El cliente no tiene lugares de entrega en el ABM. Puede cargarlo aquí; conviene cargarlo también en el cliente.');
			}

			sincronizarLugarEntregaPedidoDesdeModal();
			recalcularPreviewFacturaPedido(modal, { silencioso: true });
		});
	}

	function validarLugarEntregaFacturaPedido() {
		var datos = datosLugarEntregaFacturaPedido();
		var obligatorio = $('#fl_cliente_tiene_entrega').val() === '1'
			|| $('#label-factura-pedido-lugarentrega').hasClass('requerido');
		if (obligatorio && !datos.cliente_entrega_id && !datos.lugarentrega) {
			var msg = 'Debe seleccionar o cargar un lugar de entrega.';
			if (window.toastr) {
				toastr.error(msg, '', { timeOut: 8000, closeButton: true });
			} else {
				alert(msg);
			}
			$('#factura_pedido_lugarentrega').focus();
			return false;
		}
		sincronizarLugarEntregaPedidoDesdeModal();
		return true;
	}

	function aplicarUiModalEmisionPedido(modal)
	{
		var esRemito = window.modoEmisionPedido === 'remito';
		var $modal = $(modal);
		var esInterforming = !!window.pedidoSinRemitoObligatorio;

		$modal.find('#tipotransaccion, #puntoventa, #actividad_arca').toggle(!esRemito);
		if (esInterforming) {
			$modal.find('#puntoventaremito').hide();
		} else {
			$modal.find('#puntoventaremito').show();
		}
		$modal.find('#factura-pedido-descuentos').toggle(!esRemito);
		// Leyenda también al generar remito (misma tipografía impresa que factura).
		$modal.find('#div_leyendafacturacion').show();
		$modal.find('#datos-exportacion').toggle(!esRemito);
		$modal.find('#cantidadbulto').closest('.form-group').toggle(!esRemito);
		$modal.find('#div_peso_neto_exportacion').toggle(!esRemito && esInterforming);
		$modal.find('#total-factura-pedido-table').closest('.row').toggle(!esRemito);
		$modal.find('label.col-form-label').filter(function () {
			return $(this).text().indexOf('Items a') === 0;
		}).text(esRemito ? 'Items a Remitir' : 'Items a Facturar');

		var fleteOk = !esRemito && !!(window.pedidoFacturaFlete && window.pedidoFacturaFlete.habilitado);
		$modal.find('#btn-agregar-flete-factura-pedido').toggle(fleteOk);
		if (!fleteOk) {
			facturaPedidoFleteKilos = null;
			$modal.find('#tbody-tabla-factura tr.item-factura-flete').remove();
		}

		$modal.find('#aceptaFacturarOrdenTrabajoModal').text(esRemito ? 'Genera Remito' : 'Genera Factura');

		// Interforming: columnas Cantidad (no caja/pieza/pesada) + moneda/cotización editables.
		$modal.toggleClass('factura-pedido-interforming', esInterforming);
		$modal.find('.th-fac-caja, .th-fac-pieza, .td-fac-caja, .td-fac-pieza').toggle(!esInterforming);
		$modal.find('.th-fac-cantidad').text(esInterforming ? 'Cantidad' : 'Pesada');
		if (esInterforming && !esRemito) {
			var monedaId = String($('#factura_pedido_moneda_id').val() || '').trim();
			var cotizacion = String($('#factura_pedido_cotizacion').val() || '').trim();
			if (!monedaId && $('#moneda_id').length) {
				monedaId = String($('#moneda_id').val() || '').trim();
				$('#factura_pedido_moneda_id').val(monedaId);
			}
			if (!cotizacion && $('#cotizacion').length) {
				cotizacion = String($('#cotizacion').val() || '').trim();
				$('#factura_pedido_cotizacion').val(cotizacion);
			}
			var $selMoneda = $modal.find('#factura_pedido_moneda_id_modal');
			if (monedaId && $selMoneda.find('option[value="' + monedaId + '"]').length) {
				$selMoneda.val(monedaId);
			}
			sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal);
			if (cotizacion !== '') {
				$modal.find('#factura_pedido_cotizacion_modal').val(cotizacion);
				$('#factura_pedido_cotizacion').val(cotizacion);
			}
			$modal.find('#div-factura-pedido-moneda-cotizacion').removeClass('d-none');
		} else {
			$modal.find('#div-factura-pedido-moneda-cotizacion').addClass('d-none');
		}
	}

	function sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal) {
		$modal = $modal && $modal.length ? $modal : $('#facturarPedidoModal');
		var monedaId = String($modal.find('#factura_pedido_moneda_id_modal').val() || '').trim();
		var cotizacion = String($modal.find('#factura_pedido_cotizacion_modal').val() || '').trim();
		var $opt = $modal.find('#factura_pedido_moneda_id_modal option:selected');
		var etiqueta = String($opt.text() || '').trim();
		$('#factura_pedido_moneda_id').val(monedaId);
		$('#factura_pedido_cotizacion').val(cotizacion);
		$('#factura_pedido_moneda_etiqueta').val(etiqueta);
	}

	/** Guarda campos del modal para reintentar tras error WSFEX/ARCA sin perder bultos/cotiz/etc. */
	function capturarEstadoModalFacturaPedido() {
		var $m = $('#facturarPedidoModal');
		if (!$m.length) {
			return;
		}
		sincronizarMonedaCotizacionFacturaPedidoDesdeModal($m);
		window._facturaPedidoModalPreservar = {
			fechafactura: String($m.find('#fechafactura').val() || ''),
			tipotransaccion_id: String($m.find('#tipotransaccion_id').val() || ''),
			puntoventa_id: String($m.find('#puntoventa_id').val() || ''),
			puntoventaremito_id: String($m.find('#puntoventaremito_id').val() || ''),
			actividad_arca_id: String($m.find('#actividad_arca_id').val() || ''),
			descuentopie: String($m.find('#descuentopie').val() || ''),
			descuentolinea: String($m.find('#descuentolinea').val() || ''),
			descuentoimportepie: String($m.find('#descuentoimportepie').val() || ''),
			cantidadbulto: String($m.find('#cantidadbulto').val() || ''),
			peso_neto: String($m.find('#peso_neto').val() || ''),
			moneda_id: String($m.find('#factura_pedido_moneda_id_modal').val() || ''),
			cotizacion: String($m.find('#factura_pedido_cotizacion_modal').val() || ''),
			formapago_id: String($m.find('#formapago_id').val() || ''),
			incoterm_id: String($m.find('#incoterm_id').val() || ''),
			mercaderia: String($m.find('#mercaderia').val() || ''),
			leyendafactura: String($m.find('#leyendafactura').val() || ''),
			leyendaexportacion: String($m.find('#leyendaexportacion').val() || ''),
			cliente_entrega_id: String($m.find('#factura_pedido_cliente_entrega_id').val() || ''),
			lugarentrega: String($m.find('#factura_pedido_lugarentrega').val() || ''),
			flete_kilos: facturaPedidoFleteKilos
		};
	}

	function limpiarEstadoModalFacturaPedidoPreservado() {
		window._facturaPedidoModalPreservar = null;
	}

	function restaurarEstadoModalFacturaPedido($modal) {
		var e = window._facturaPedidoModalPreservar;
		if (!e || !$modal || !$modal.length) {
			return false;
		}
		if (e.fechafactura) {
			$modal.find('#fechafactura').val(e.fechafactura);
		}
		if (e.tipotransaccion_id && $modal.find('#tipotransaccion_id option[value="' + e.tipotransaccion_id + '"]').length) {
			$modal.find('#tipotransaccion_id').val(e.tipotransaccion_id);
		}
		if (e.puntoventa_id && $modal.find('#puntoventa_id option[value="' + e.puntoventa_id + '"]').length) {
			$modal.find('#puntoventa_id').val(e.puntoventa_id);
		}
		if (e.puntoventaremito_id && $modal.find('#puntoventaremito_id option[value="' + e.puntoventaremito_id + '"]').length) {
			$modal.find('#puntoventaremito_id').val(e.puntoventaremito_id);
		}
		if (e.actividad_arca_id) {
			$modal.find('#actividad_arca_id').val(e.actividad_arca_id);
		}
		$modal.find('#descuentopie').val(e.descuentopie);
		$modal.find('#descuentolinea').val(e.descuentolinea);
		$modal.find('#descuentoimportepie').val(e.descuentoimportepie);
		$modal.find('#cantidadbulto').val(e.cantidadbulto);
		$modal.find('#peso_neto').val(e.peso_neto);
		if (e.formapago_id && $modal.find('#formapago_id option[value="' + e.formapago_id + '"]').length) {
			$modal.find('#formapago_id').val(e.formapago_id);
		}
		if (e.incoterm_id && $modal.find('#incoterm_id option[value="' + e.incoterm_id + '"]').length) {
			$modal.find('#incoterm_id').val(e.incoterm_id);
		}
		$modal.find('#mercaderia').val(e.mercaderia);
		$modal.find('#leyendafactura').val(e.leyendafactura);
		$modal.find('#leyendaexportacion').val(e.leyendaexportacion);
		if (e.cliente_entrega_id && $modal.find('#factura_pedido_cliente_entrega_id option[value="' + e.cliente_entrega_id + '"]').length) {
			$modal.find('#factura_pedido_cliente_entrega_id').val(e.cliente_entrega_id);
		}
		if (e.lugarentrega !== undefined) {
			$modal.find('#factura_pedido_lugarentrega').val(e.lugarentrega);
		}
		if (window.pedidoSinRemitoObligatorio) {
			var $selMoneda = $modal.find('#factura_pedido_moneda_id_modal');
			if (e.moneda_id && $selMoneda.find('option[value="' + e.moneda_id + '"]').length) {
				$selMoneda.val(e.moneda_id);
			}
			if (e.cotizacion !== '') {
				$modal.find('#factura_pedido_cotizacion_modal').val(e.cotizacion);
			}
			sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal);
		}
		if (e.puntoventa_id) {
			leePuntoVenta(e.puntoventa_id);
		}
		if (e.flete_kilos != null && parseFloat(e.flete_kilos) > 0) {
			restaurarFleteFacturaPedidoTrasPreservar(e.flete_kilos);
		} else {
			facturaPedidoFleteKilos = null;
			quitarFleteFacturaPedidoUi($modal);
		}
		return true;
	}

	function leerMonedaCotizacionFacturaPedidoParaEmitir() {
		sincronizarMonedaCotizacionFacturaPedidoDesdeModal($('#facturarPedidoModal'));
		return {
			moneda_id: String($('#factura_pedido_moneda_id').val() || '').trim(),
			cotizacion: String($('#factura_pedido_cotizacion').val() || '').trim()
		};
	}

	function cargarCotizacionVigenteFacturaPedido($modal, monedaId) {
		if (!window.pedidoSinRemitoObligatorio) {
			return;
		}
		monedaId = parseInt(monedaId, 10) || 0;
		if (monedaId <= 0) {
			return;
		}
		if (monedaId === 1) {
			$modal.find('#factura_pedido_cotizacion_modal').val('1');
			sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal);
			programarRecalculoPreviewFacturaPedido();
			return;
		}
		var fecha = String($modal.find('#fechafactura').val() || '').trim();
		if (!fecha) {
			return;
		}
		$.get(carpetaBase + '/configuracion/leercotizacion/' + encodeURIComponent(fecha) + '/' + monedaId)
			.done(function (data) {
				var cot = data && data.cotizacionventa != null ? data.cotizacionventa : 0;
				if (parseFloat(cot) > 0) {
					$modal.find('#factura_pedido_cotizacion_modal').val(cot);
				}
				sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal);
				programarRecalculoPreviewFacturaPedido();
			});
	}

	function aplicarColumnasFacturaInterforming($modal) {
		if (!window.pedidoSinRemitoObligatorio) {
			return;
		}
		$modal.find('.th-fac-caja, .th-fac-pieza, .td-fac-caja, .td-fac-pieza').hide();
		$modal.find('.th-fac-cantidad').text('Cantidad');
	}

	function pedidoFacturaFleteHabilitado() {
		return !!(window.pedidoFacturaFlete && window.pedidoFacturaFlete.habilitado)
			&& window.modoEmisionPedido !== 'remito';
	}

	function payloadFletePedido() {
		if (!pedidoFacturaFleteHabilitado() || !(parseFloat(facturaPedidoFleteKilos) > 0)) {
			return {};
		}
		return { flete_kilos: facturaPedidoFleteKilos };
	}

	function quitarFleteFacturaPedidoUi($modal) {
		$modal = $modal && $modal.length ? $modal : $('#facturarPedidoModal');
		$modal.find('#tbody-tabla-factura tr.item-factura-flete').remove();
	}

	function pintarFleteFacturaPedidoUi(preview) {
		var $modal = $('#facturarPedidoModal');
		quitarFleteFacturaPedidoUi($modal);
		var renglon = $('#template-renglon-factura').html();
		var $tr = $(renglon);
		$tr.addClass('item-factura-flete');
		$tr.find('.id_fac').val('0');
		$tr.find('.articulo_id_fac').val(preview.articulo_id);
		$tr.find('.codigoarticulo_fac').val(preview.sku);
		$tr.find('.descripcionarticulo_fac').val(preview.descripcion);
		$tr.find('.unidadmedida_fac').val(preview.unidadmedida || 'KG');
		$tr.find('.unidadmedida_id_fac').val(preview.unidadmedida_id || '');
		$tr.find('.caja_fac').val('');
		$tr.find('.pieza_fac').val('');
		$tr.find('.pesada_fac').val(parseFloat(preview.kilos).toFixed(2));
		$tr.find('.porcentajedescuento_fac').val('');
		$tr.find('.descuentoventa_id_fac').val('0');
		$tr.find('.precio_fac').val(parseFloat(preview.precio).toFixed(2));
		$tr.find('.listaprecio_id_fac').val(preview.listaprecio_id || '');
		$tr.find('.moneda_id_fac').val(preview.moneda_id || '');
		$tr.find('.incluyeimpuesto_fac').val(preview.incluyeimpuesto || '');
		var $totales = $modal.find('#tbody-tabla-factura tr.renglon-total-item-factura').first();
		if ($totales.length) {
			$totales.before($tr);
		} else {
			$modal.find('#tbody-tabla-factura').append($tr);
		}
		aplicarColumnasFacturaInterforming($modal);
	}

	function restaurarFleteFacturaPedidoTrasPreservar(kilos) {
		kilos = parseFloat(kilos);
		if (!(kilos > 0) || !pedidoFacturaFleteHabilitado()) {
			facturaPedidoFleteKilos = null;
			return;
		}
		facturaPedidoFleteKilos = kilos;
		$.ajax({
			type: 'POST',
			url: carpetaBase + '/ventas/pedido/preview-flete',
			data: {
				cliente_id: $('#cliente_id').val(),
				flete_kilos: kilos,
				fechafactura: $('#facturarPedidoModal').find('#fechafactura').val(),
				_token: $('#csrf_token').val()
			}
		}).done(function (data) {
			if (data && data.ok !== false && !data.error) {
				pintarFleteFacturaPedidoUi(data);
				programarRecalculoPreviewFacturaPedido();
			}
		});
	}

	function abrirModalAgregarFletePedido() {
		if (!pedidoFacturaFleteHabilitado()) {
			return;
		}
		var sku = (window.pedidoFacturaFlete && window.pedidoFacturaFlete.sku) || '903';
		$('#agregar-flete-pedido-sku').text(sku);
		$('#agregar-flete-pedido-error').addClass('d-none').text('');
		var kilosPrev = parseFloat(facturaPedidoFleteKilos);
		$('#agregar_flete_pedido_kilos').val(kilosPrev > 0 ? kilosPrev : '');
		$('#agregarFletePedidoModal').modal('show');
		setTimeout(function () {
			$('#agregar_flete_pedido_kilos').trigger('focus').select();
		}, 200);
	}

	function confirmarAgregarFletePedido() {
		if (!pedidoFacturaFleteHabilitado()) {
			return;
		}
		var kilos = parseFloat(String($('#agregar_flete_pedido_kilos').val() || '').replace(',', '.'));
		var $err = $('#agregar-flete-pedido-error');
		if (!(kilos > 0)) {
			$err.removeClass('d-none').text('Indique los kilos de flete (mayor a cero).');
			$('#agregar_flete_pedido_kilos').focus();
			return;
		}
		var token = $('#csrf_token').val();
		var clienteId = $('#cliente_id').val();
		var fechafactura = $('#facturarPedidoModal').find('#fechafactura').val();
		$('#aceptaAgregarFletePedido').prop('disabled', true);
		$.ajax({
			type: 'POST',
			url: carpetaBase + '/ventas/pedido/preview-flete',
			data: {
				cliente_id: clienteId,
				flete_kilos: kilos,
				fechafactura: fechafactura,
				_token: token
			}
		}).done(function (data) {
			if (!data || data.error || data.ok === false) {
				var msg = (data && (data.error || data.message)) || 'No se pudo agregar el flete.';
				$err.removeClass('d-none').text(msg);
				return;
			}
			facturaPedidoFleteKilos = parseFloat(data.kilos);
			pintarFleteFacturaPedidoUi(data);
			$('#agregarFletePedidoModal').modal('hide');
			programarRecalculoPreviewFacturaPedido();
		}).fail(function (xhr) {
			var msg = 'No se pudo agregar el flete.';
			if (xhr && xhr.responseJSON && xhr.responseJSON.error) {
				msg = String(xhr.responseJSON.error);
			}
			$err.removeClass('d-none').text(msg);
		}).always(function () {
			$('#aceptaAgregarFletePedido').prop('disabled', false);
		});
	}

	$(document).on('click', '#btn-agregar-flete-factura-pedido', function (e) {
		e.preventDefault();
		abrirModalAgregarFletePedido();
	});

	$(document).on('click', '#aceptaAgregarFletePedido', function (e) {
		e.preventDefault();
		confirmarAgregarFletePedido();
	});

	$(document).on('keydown', '#agregar_flete_pedido_kilos', function (e) {
		if (e.key === 'Enter' || e.which === 13) {
			e.preventDefault();
			confirmarAgregarFletePedido();
		}
	});

	$(document).on('shown.bs.modal', '#agregarFletePedidoModal', function () {
		$(this).css('z-index', 1060);
		$('.modal-backdrop').last().css('z-index', 1055);
	});

	// Carga modal de facturacion / remito
	$(document).on('shown.bs.modal', '#facturarPedidoModal', function() {
		var modal = $(this);
		var esRemito = window.modoEmisionPedido === 'remito';

		var preservarFleteKilos = window._facturaPedidoModalPreservar
			&& window._facturaPedidoModalPreservar.flete_kilos != null
			? window._facturaPedidoModalPreservar.flete_kilos
			: null;
		facturaPedidoFleteKilos = null;
		modal.find('#tbody-tabla-factura').empty();
		modal.find('#tbody-tabla-total-factura').empty();
		modal.find('#alert-preview-factura-pedido').addClass('d-none').text('');

		modalActivo = "facturarPedidoModal";
		aplicarUiModalEmisionPedido(modal);
		if (preservarFleteKilos != null && parseFloat(preservarFleteKilos) > 0) {
			// Se restaura en restaurarEstadoModalFacturaPedido (más abajo).
			facturaPedidoFleteKilos = parseFloat(preservarFleteKilos);
		}

		var numeroPedido = $('#codigopedido').val();
		let sel_puntoventa = JSON.parse(document.querySelector('#datosfactura').dataset.puntoventa);
		let sel_puntoventaremito = JSON.parse(document.querySelector('#datosfactura').dataset.puntoventa);
		let selectPuntoVenta = $('#puntoventa_id');
		let selectPuntoVentaRemito = $('#puntoventaremito_id');
		let puntoVentaDefault = $('#puntoventadefault_id').val();
		let puntoVentaRemitoDefault = $('#puntoventaremitodefault_id').val();
		if (window.aplicarSucursalesRemito) {
			var sucursalesRemito = window.aplicarSucursalesRemito(sel_puntoventaremito, puntoVentaRemitoDefault);
			sel_puntoventaremito = sucursalesRemito.lista;
			puntoVentaRemitoDefault = sucursalesRemito.defaultId;
		}
		let sel_tipotransaccion = JSON.parse(document.querySelector('#datosfactura').dataset.tipotransaccion);
		let selectTipoTransaccion = $('#tipotransaccion_id');
		let tipoTransaccionDefault = $('#tipotransacciondefault_id').val();

		if (document.querySelector('#datosfactura').dataset.incoterm !== '')
		{
			var sel_incoterm = JSON.parse(document.querySelector('#datosfactura').dataset.incoterm);
			var selectIncoterm = $('#incoterm_id');
		}
			
		if (document.querySelector('#datosfactura').dataset.formapago !== '')
		{
			var sel_formapago = JSON.parse(document.querySelector('#datosfactura').dataset.formapago);
			var selectFormapago = $('#formapago_id');
		}
	
		const tiempoTranscurrido = Date.now();
		const hoy = new Date(tiempoTranscurrido);

		modal.find('#fechafactura').val(hoy.toISOString().substring(0,10));
		modal.find('#nombrecliente').val(nombrecliente);
		modal.find('.modal-title').text((esRemito ? 'Remito PEDIDO ' : 'Factura PEDIDO ') + numeroPedido);
		modal.find('#facturarMedidasModal').empty();
		modal.find('#descuentopie').val(descuentoCliente);

		// Solo en facturación: chequea si el PV es exportación
		if (!esRemito) {
			leePuntoVenta(puntoVentaDefault);
		}

		$("#tbody-tabla .articulo_id").each(function(){
			var $tr = $(this).parents('tr');

			if (!estadoItemPendienteFacturable($tr)) {
				return;
			}
			if (pesadaNumericaFilaPedido($tr) <= 0) {
				return;
			}

			agregaRenglonFactura();

			// Asigna variables
			let articulo_id = $(this).val();
			let codigoarticulo = $tr.find(".codigoarticulo").val();
			let descripcionarticulo = $tr.find(".descripcionarticulo").val();
			let pedido_articulo_id = $tr.find(".ids").val();
			let unidadmedida = $tr.find(".unidadmedida_id").find(':selected').text();
			let unidadmedida_id = $tr.find(".unidadmedida_id").val();
			let caja = $tr.find(".caja").val();
			let pieza = $tr.find(".pieza").val();
			let pesada = $tr.find(".pesada").val();
			let descuentoventa_id = $tr.find(".descuentoventa_id").val();
			let precio = $tr.find(".precio").val();

			$('#factura-pedido-table').find('tr').last().find('.id_fac').val(pedido_articulo_id);
			$('#factura-pedido-table').find('tr').last().find('.articulo_id_fac').val(articulo_id);
			$('#factura-pedido-table').find('tr').last().find('.codigoarticulo_fac').val(codigoarticulo);
			$('#factura-pedido-table').find('tr').last().find('.descripcionarticulo_fac').val(descripcionarticulo);
			$('#factura-pedido-table').find('tr').last().find('.unidadmedida_fac').val(unidadmedida);
			$('#factura-pedido-table').find('tr').last().find('.unidadmedida_id_fac').val(unidadmedida_id);
			$('#factura-pedido-table').find('tr').last().find('.caja_fac').val(caja);
			$('#factura-pedido-table').find('tr').last().find('.pieza_fac').val(pieza);
			$('#factura-pedido-table').find('tr').last().find('.pesada_fac').val(pesada);
			$('#factura-pedido-table').find('tr').last().find('.descuentoventa_id_fac').val(descuentoventa_id);
			$('#factura-pedido-table').find('tr').last().find('.precio_fac').val(precio);
		});

		aplicarColumnasFacturaInterforming(modal);

		if (esRemito) {
			var excluidosRemito = window._pedidoItemsSinPesadaExcluidos || 0;
			if (excluidosRemito > 0) {
				var avisoRemito = excluidosRemito === 1
					? '1 ítem sin pesar no se incluye en el remito.'
					: excluidosRemito + ' ítems sin pesar no se incluyen en el remito.';
				modal.find('#alert-preview-factura-pedido')
					.removeClass('d-none alert-warning alert-success')
					.addClass('alert alert-info')
					.text(avisoRemito);
			}
		}

		// Bonificaciones / preview de factura: solo al facturar (no al remitir)
		if (!esRemito) {
			$("#tbody-tabla-factura .descuentoventa_id_fac").each(function(){
				let ptr = this;
				let descuentoventa_id = $(this).val();

				if (descuentoventa_id > 0)
				{
					var uri = carpetaBase+"/ventas/leeundescuentoventa/"+descuentoventa_id;

					$.get(uri, function(data){
						
						let pesada = $(ptr).parents('tr').find('.pesada_fac').val();

						let bonificado = parseFloat(pesada) * parseFloat(data.porcentajedescuento) / 100;

						let pesadaSinDescuento = parseFloat(pesada) - parseFloat(bonificado.toFixed(1));

						$(ptr).parents('tr').find('.pesada_fac').val(pesadaSinDescuento.toFixed(2));
						$(ptr).parents('tr').find('.porcentajedescuento_fac').val(bonificado.toFixed(1));

					});
				}

			});
		}

		// Agrega totales
		agregaRenglonTotalItemFactura();
		$('#factura-pedido-table tr.item-factura').last().addClass('renglon-total-item-factura');

		let totalcajaspedido = $("#totalcajaspedido").val();
		let totalpiezaspedido = $("#totalpiezaspedido").val();
		let totalkilospesados = $("#totalkilospesados").val();

		if (!esRemito) {
			var totCajasFac = 0;
			var totPiezasFac = 0;
			var totPesadaFac = 0;
			$('#tbody-tabla-factura tr').not('.renglon-total-item-factura').each(function () {
				totCajasFac += parseFloat($(this).find('.caja_fac').val()) || 0;
				totPiezasFac += parseFloat($(this).find('.pieza_fac').val()) || 0;
				totPesadaFac += parseFloat($(this).find('.pesada_fac').val()) || 0;
			});
			totalcajaspedido = totCajasFac;
			totalpiezaspedido = totPiezasFac;
			totalkilospesados = totPesadaFac;
		}

		$('#factura-pedido-table').find('tr').last().find('.descripcionarticulo_fac').val("Totales");
		$('#factura-pedido-table').find('tr').last().find('.descripcionarticulo_fac').css('fontWeight', 'bold');
		$('#factura-pedido-table').find('tr').last().find('.caja_fac').val((parseFloat(totalcajaspedido) || 0).toFixed(2));
		$('#factura-pedido-table').find('tr').last().find('.pieza_fac').val((parseFloat(totalpiezaspedido) || 0).toFixed(2));
		$('#factura-pedido-table').find('tr').last().find('.pesada_fac').val((parseFloat(totalkilospesados) || 0).toFixed(2));
		$('#factura-pedido-table').find('tr').last().find('.caja_fac').css('fontWeight', 'bold');
		$('#factura-pedido-table').find('tr').last().find('.pieza_fac').css('fontWeight', 'bold');
		$('#factura-pedido-table').find('tr').last().find('.pesada_fac').css('fontWeight', 'bold');

		aplicarColumnasFacturaInterforming(modal);

		var preservarModal = window._facturaPedidoModalPreservar;
		if (preservarModal) {
			// Reintento tras error: no pisar bultos con totales de cajas.
		} else if (typeof asignarCantidadBultoDesdePedido === 'function') {
			asignarCantidadBultoDesdePedido(totalcajaspedido);
		} else {
			$('#cantidadbulto').val(parseInt(totalcajaspedido, 10) || 0);
		}

		// Arma select de puntos de venta del remito (siempre)
		selectPuntoVentaRemito.empty();
		selectPuntoVentaRemito.append('<option value="">-- Seleccionar punto de venta --</option>');
		$.each(sel_puntoventaremito, function(obj, item) {
			op = (window.PreferenciasFacturacionUsuario
				? window.PreferenciasFacturacionUsuario.opcionSelected(puntoVentaRemitoDefault, item.id)
				: (puntoVentaRemitoDefault == item.id ? ' selected="selected"' : ''));
			selectPuntoVentaRemito.append('<option value="' + item.id + '"'+op+'>' + item.codigo + '-' + item.nombre + '</option>');
		});

		if (esRemito) {
			var leyendaPedidoRemito = String($('#leyenda').val() || '').trim();
			if (!String(modal.find('#leyendafactura').val() || '').trim() && leyendaPedidoRemito !== '') {
				modal.find('#leyendafactura').val(leyendaPedidoRemito);
			}
			return;
		}

		// --- Solo facturación a partir de acá ---
		var leyendaPedidoFac = String($('#leyenda').val() || '').trim();
		if (!String(modal.find('#leyendafactura').val() || '').trim() && leyendaPedidoFac !== '') {
			modal.find('#leyendafactura').val(leyendaPedidoFac);
		}

		selectTipoTransaccion.empty();
		selectTipoTransaccion.append('<option value="">-- Seleccionar tipo de transacción --</option>');
		var ctxCircuito = {
			letraCliente: ($('#letra_cliente_factura').val() || window.facturacionLetraCliente || ''),
			codigoDocumento: ($('#codigopedido').val() || window.facturacionCodigoDocumento || ''),
			preferPvId: puntoVentaDefault,
			preferTipoId: tipoTransaccionDefault
		};
		var listasCircuito = (window.FacturacionCircuitoAfip
			? window.FacturacionCircuitoAfip.filtrarListas(sel_tipotransaccion, sel_puntoventa, ctxCircuito)
			: { tipos: sel_tipotransaccion, puntoventas: sel_puntoventa });
		$.each(listasCircuito.tipos, function(obj, item) {
			op = (window.PreferenciasFacturacionUsuario
				? window.PreferenciasFacturacionUsuario.opcionSelected(tipoTransaccionDefault, item.id)
				: (tipoTransaccionDefault == item.id ? ' selected="selected"' : ''));
			var attrsT = window.FacturacionCircuitoAfip
				? window.FacturacionCircuitoAfip.attrsTipoOption(item)
				: (' data-abreviatura="' + (item.abreviatura || '') + '"');
			selectTipoTransaccion.append('<option value="' + item.id + '"' + attrsT + op + '>' + item.abreviatura + '-' + item.nombre + '</option>');
		});

		selectPuntoVenta.empty();
		selectPuntoVenta.append('<option value="">-- Seleccionar punto de venta --</option>');
		$.each(listasCircuito.puntoventas, function(obj, item) {
			op = (window.PreferenciasFacturacionUsuario
				? window.PreferenciasFacturacionUsuario.opcionSelected(puntoVentaDefault, item.id)
				: (puntoVentaDefault == item.id ? ' selected="selected"' : ''));
			var attrsP = window.FacturacionCircuitoAfip
				? window.FacturacionCircuitoAfip.attrsPvOption(item)
				: '';
			selectPuntoVenta.append('<option value="' + item.id + '"' + attrsP + op + '>' + item.codigo + '-' + item.nombre + '</option>');
		});
		if (window.FacturacionCircuitoAfip) {
			window.FacturacionCircuitoAfip.aplicar(selectTipoTransaccion, selectPuntoVenta, ctxCircuito);
		}

		if (document.querySelector('#datosfactura').dataset.incoterm !== '')
		{
			selectIncoterm.empty();
			selectIncoterm.append('<option value="">-- Seleccionar incoterm --</option>');
			$.each(sel_incoterm, function(obj, item) {
				selectIncoterm.append('<option value="' + item.id + '">' + (item.abreviatura ? (item.abreviatura + ' — ') : '') + item.nombre + '</option>');
			});
		}

		if (document.querySelector('#datosfactura').dataset.formapago !== '')
		{
			selectFormapago.empty();
			selectFormapago.append('<option value="">-- Seleccionar forma de pago --</option>');
			$.each(sel_formapago, function(obj, item) {
				selectFormapago.append('<option value="' + item.id + '">' + item.nombre + '</option>');
			});
		}

		var puntoventa_id = $("#puntoventa_id").val();
		var listarUri = carpetaBase+"/ventas/leeunpuntoventa/"+puntoventa_id;

		$.get(listarUri, function(data){
			$("#actividad_arca_id").val(data.actividad_arca_id);

			if (data.actividad_arca_id > 0)
				$('#actividad_arca_id').attr('readonly', true);
			else
				$('#actividad_arca_id').attr('readonly', false);
		});

		hidratarLugarEntregaFacturaPedido(modal);

		if (window._facturaPedidoModalPreservar) {
			restaurarEstadoModalFacturaPedido(modal);
			programarRecalculoPreviewFacturaPedido();
		}

	});

	$(document).on('change', '#factura_pedido_cliente_entrega_id', function () {
		var entregaId = $(this).val();
		var entrega = null;
		$.each(window._entregasClienteActual || [], function (_, value) {
			if (String(value.id) === String(entregaId)) {
				entrega = value;
			}
		});
		if (entrega) {
			$('#factura_pedido_lugarentrega').val(etiquetaLugarEntrega(entrega));
		}
		sincronizarLugarEntregaPedidoDesdeModal();
		programarRecalculoPreviewFacturaPedido();
	});

	$(document).on('input', '#factura_pedido_lugarentrega', function () {
		sincronizarLugarEntregaPedidoDesdeModal();
	});

	$(document).on('change', '#factura_pedido_moneda_id_modal', function () {
		if (!window.pedidoSinRemitoObligatorio) {
			return;
		}
		var $modal = $('#facturarPedidoModal');
		sincronizarMonedaCotizacionFacturaPedidoDesdeModal($modal);
		cargarCotizacionVigenteFacturaPedido($modal, $(this).val());
	});

	$(document).on('change input', '#factura_pedido_cotizacion_modal', function () {
		if (!window.pedidoSinRemitoObligatorio) {
			return;
		}
		sincronizarMonedaCotizacionFacturaPedidoDesdeModal($('#facturarPedidoModal'));
		programarRecalculoPreviewFacturaPedido();
	});

	// Al enfocar un importe del modal: seleccionar todo para que al tipear se reemplace.
	$(document).on('focus', [
		'#factura_pedido_cotizacion_modal',
		'#facturarPedidoModal #descuentopie',
		'#facturarPedidoModal #descuentolinea',
		'#facturarPedidoModal #descuentoimportepie',
		'#facturarPedidoModal #cantidadbulto',
		'#facturarPedidoModal #peso_neto'
	].join(','), function () {
		var el = this;
		setTimeout(function () {
			if (el && typeof el.select === 'function') {
				el.select();
			}
		}, 0);
	});

	var previewFacturaPedidoXhr = null;
	var previewFacturaPedidoTimer = null;
	var previewFacturaPedidoSeq = 0;

	function recalcularPreviewFacturaPedido(modal, opciones)
	{
		if (!modal || !modal.length) {
			modal = $('#facturarPedidoModal');
		}
		if (window.modoEmisionPedido === 'remito') {
			return;
		}
		if (!pedido_articulo_ids || pedido_articulo_ids.length === 0) {
			var msgSinItems = mensajeEmisionPedidoSinItems();
			modal.find('#alert-preview-factura-pedido')
				.removeClass('d-none alert-info alert-success')
				.addClass('alert alert-warning')
				.text(msgSinItems);
			return;
		}
		var silencioso = !!(opciones && opciones.silencioso);

		var token = $('#csrf_token').val();
		var descuentopie = modal.find('#descuentopie').val();
		var descuentoimportepie = modal.find('#descuentoimportepie').val();
		var descuentolinea = modal.find('#descuentolinea').val();
		var fechafactura = modal.find('#fechafactura').val();
		var formapago_id = modal.find('#formapago_id').val();
		var incoterm_id = modal.find('#incoterm_id').val();
		var mercaderia = modal.find('#mercaderia').val();
		var clienteIdPreview = $('#cliente_id').val();
		var pedido_id = $('#pedido_id').val();
		var totalcajaspedido = modal.find('#cantidadbulto').val();
		var lugarEntregaPreview = datosLugarEntregaFacturaPedido();
		var monedaCotizPreview = window.pedidoSinRemitoObligatorio
			? leerMonedaCotizacionFacturaPedidoParaEmitir()
			: { moneda_id: '', cotizacion: '' };
		var seq = ++previewFacturaPedidoSeq;

		if (previewFacturaPedidoXhr && previewFacturaPedidoXhr.readyState !== 4) {
			previewFacturaPedidoXhr.abort();
		}

		previewFacturaPedidoXhr = $.ajax({
			type: 'POST',
			url: carpetaBase+"/ventas/calculafacturaporpedido",
			data: $.extend({
				pedido_id: pedido_id,
				pedido_articulo_ids: pedido_articulo_ids,
				cliente_id: clienteIdPreview,
				fechafactura: fechafactura,
				descuentopie: descuentopie,
				descuentoimportepie: descuentoimportepie,
				descuentolinea: descuentolinea,
				formapago_id: formapago_id,
				incoterm_id: incoterm_id,
				mercaderia: mercaderia,
				totalcajaspedido: totalcajaspedido,
				cliente_entrega_id: lugarEntregaPreview.cliente_entrega_id,
				lugarentrega: lugarEntregaPreview.lugarentrega,
				moneda_id: monedaCotizPreview.moneda_id,
				cotizacion: monedaCotizPreview.cotizacion,
				_token: token
			}, payloadFletePedido()),
			success: function(data){
				if (seq !== previewFacturaPedidoSeq) {
					return;
				}

				var errorCalculo = mensajeErrorFacturaPedido(data);
				if (errorCalculo) {
					modal.find('#alert-preview-factura-pedido')
						.removeClass('d-none alert-info alert-success')
						.addClass('alert alert-warning')
						.text(errorCalculo);
					if (!silencioso) {
						if (window.toastr) {
							toastr.warning(errorCalculo, 'Preview de factura', { timeOut: 9000, closeButton: true, progressBar: true });
						} else {
							alert(errorCalculo);
						}
					}
					return;
				}

				modal.find('#tbody-tabla-total-factura').empty();
				modal.find('#alert-preview-factura-pedido').addClass('d-none').text('');

				var lineasFactura = $('#tbody-tabla-factura tr').not('.renglon-total-item-factura').length;
				var excluidosSinPesada = window._pedidoItemsSinPesadaExcluidos || 0;
				if (lineasFactura === 0) {
					var sinItems = mensajeEmisionPedidoSinItems();
					modal.find('#alert-preview-factura-pedido')
						.removeClass('d-none alert-info alert-success')
						.addClass('alert alert-warning')
						.text(sinItems);
					if (!silencioso && window.toastr) {
						toastr.warning(sinItems, 'Preview de factura', { timeOut: 9000, closeButton: true });
					}
				} else if (excluidosSinPesada > 0) {
					var avisoExcluidos = excluidosSinPesada === 1
						? '1 ítem sin pesar no se factura y se cerrará con Falta Stock.'
						: excluidosSinPesada + ' ítems sin pesar no se facturan y se cerrarán con Falta Stock.';
					modal.find('#alert-preview-factura-pedido')
						.removeClass('d-none alert-warning alert-success')
						.addClass('alert alert-info')
						.text(avisoExcluidos);
				}

				$.each(data.conceptostotales || [], function(index, item) {
					var esTotal = item.concepto === 'Total';
					if (item.importe != 0 || esTotal)
					{
						agregaRenglonTotalFactura();

						$('#total-factura-pedido-table').find('tr').last().find('.conceptototal').val(item.concepto);
						$('#total-factura-pedido-table').find('tr').last().find('.tasatotal').val(parseFloat(item.tasa).toFixed(2));
						$('#total-factura-pedido-table').find('tr').last().find('.importetotal').val(parseFloat(item.importe).toFixed(2));

						if (esTotal)
						{
							$('#total-factura-pedido-table').find('tr').last().find('.conceptototal').css('fontWeight', 'bold');
							$('#total-factura-pedido-table').find('tr').last().find('.importetotal').css('fontWeight', 'bold');
						}
					}
				});
				$('.tasatotal').css('text-align', 'right');
				$('.importetotal').css('text-align', 'right');

				if (typeof window.aplicarTipoComprobanteSugerido === 'function') {
					window.aplicarTipoComprobanteSugerido(data, modal);
				}
			},
			error: function(xhr, status) {
				if (status === 'abort' || seq !== previewFacturaPedidoSeq) {
					return;
				}
				var msg = 'No se pudo recalcular el preview de la factura.';
				if (xhr && xhr.responseJSON) {
					var errCalc = mensajeErrorFacturaPedido(xhr.responseJSON);
					if (errCalc) {
						msg = errCalc;
					}
				}
				modal.find('#alert-preview-factura-pedido')
					.removeClass('d-none alert-info alert-success')
					.addClass('alert alert-warning')
					.text(msg);
			}
		});
	}

	function programarRecalculoPreviewFacturaPedido()
	{
		if (window.modoEmisionPedido === 'remito') {
			return;
		}
		if (!$('#facturarPedidoModal').is(':visible')) {
			return;
		}
		clearTimeout(previewFacturaPedidoTimer);
		previewFacturaPedidoTimer = setTimeout(function () {
			recalcularPreviewFacturaPedido($('#facturarPedidoModal'), { silencioso: true });
		}, 350);
	}

	$(document).on('input change', '#facturarPedidoModal #descuentopie, #facturarPedidoModal #descuentoimportepie', function () {
		programarRecalculoPreviewFacturaPedido();
	});

	$(document).on('keydown', '#facturarPedidoModal #descuentopie, #facturarPedidoModal #descuentoimportepie', function (e) {
		if (e.key === 'Enter' || e.which === 13) {
			e.preventDefault();
			clearTimeout(previewFacturaPedidoTimer);
			recalcularPreviewFacturaPedido($('#facturarPedidoModal'), { silencioso: true });
		}
	});

	// Agrega renglon factura
    function agregaRenglonFactura(){
        var renglon = $('#template-renglon-factura').html();

		$("#tbody-tabla-factura").append(renglon);
    }

	function agregaRenglonTotalItemFactura()
	{
		var renglon = $('#template-renglon-total-item-factura').html();

		$("#tbody-tabla-factura").append(renglon);
	}

	// Agrega renglon totales de factura
    function agregaRenglonTotalFactura(){
        var renglon = $('#template-renglon-total-factura').html();

		$("#tbody-tabla-total-factura").append(renglon);
    }

	function suspendePedido()
	{
		let estadoActualPedido = $('#estadopedido').val();

		if (estadoActualPedido != 'Suspendido' && estadoActualPedido != 'Pendiente')
		{
			alert("No se puede suspender el pedido")
			return;
		}
		switch(estadoActualPedido)
		{
			case 'Suspendido':
				$('#estadopedido').val('Pendiente');	
				break;
			case 'Pendiente':
				$('#estadopedido').val('Suspendido');
				break;
		}

		// Actualiza estado del pedido
		let estadoPedido = $('#estadopedido').val();
		let pedido_id = $('#pedido_id').val();

		let listarUri = carpetaBase+"/ventas/actualizasolopedido/"+estadoPedido+"/"+pedido_id;

		$.get(listarUri)
			.done(function(data){
				alert('Pedido actualizado con éxito');

				muestraBotonSuspension(estadoPedido);
			})
			.fail(function(jqXHR, textStatus, errorThrown) {
				alert("Error en la petición: "+textStatus+errorThrown);
				alert("Estado de la respuesta: "+jqXHR.status); // Ej: 404, 500
			});
	}

	function muestraBotonSuspension(estadoPedido)
	{
		switch(estadoPedido)
		{
			case 'Suspendido':
				$('#suspendepedido').html('<i class="fas fa-check"></i>Activar el Pedido');
				$( "#suspendepedido" ).css( "background-color", "green" ); 

				break;
			case 'Pendiente':
				$('#suspendepedido').html('<i class="fas fa-cross"></i>Suspender el Pedido');
				$( "#suspendepedido" ).css( "background-color", "yellow" ); 
				break;
		}
	}

	// Cierra modal medidas
	$('#cierraFacturarOrdenTrabajoModal').on('click', function () {
		tallesfactura_txt = [];
		medidasfactura_txt = [];
		preciosfactura_txt = [];
		tallesidfactura_txt = [];
		titulofactura_txt = [];
		offFactura = 0;
		$('#facturarPedidoModal').modal('hide');
	});

	// Acepta modal
	$('#aceptaFacturarOrdenTrabajoModal').on('click', function () {
		if (!validarLugarEntregaFacturaPedido()) {
			return;
		}

		// Factura el item
		var token = $('#csrf_token').val();
		var puntoventa_id = $('#puntoventa_id').val();
		var tipotransaccion_id = $('#tipotransaccion_id').val();
		var descuentopie = $('#descuentopie').val();
		var descuentoimportepie = $('#descuentoimportepie').val();
		var descuentolinea = $('#descuentolinea').val();
		var fechafactura = $('#fechafactura').val();
		var leyendafactura = $('#leyendafactura').val();
		var cantidadbulto = $('#cantidadbulto').val();
		var puntoventaremito_id = $('#puntoventaremito_id').val();
		var formapago_id = $('#formapago_id').val();
		var incoterm_id = $('#incoterm_id').val();
		var mercaderia = $('#mercaderia').val();
		var leyendaexportacion = $('#leyendaexportacion').val();
		// Exportación: un solo campo visible; reutilizarlo como leyenda general si viene vacío.
		if ($('#div_leyendafacturacion').is(':hidden') && !String(leyendafactura || '').trim()) {
			leyendafactura = leyendaexportacion;
		}
		let cliente_id = $('#cliente_id').val();
		let actividad_arca_id = $('#actividad_arca_id').val();
		let pedido_id = $('#pedido_id').val();
		let estadoPedido = $('#estadopedido').val();

		if (estadoPedido != 'Pendiente' && !window.pedidoSinRemitoObligatorio)
		{
			alert(window.modoEmisionPedido === 'remito'
				? "No puede generar remito de un pedido que no este pendiente"
				: "No puede facturar un pedido que no este pendiente");
			$('#facturarPedidoModal').modal('hide');
			return;
		}

		if (window.modoEmisionPedido === 'remito') {
			if (puntoventaremito_id < 1)
			{
				alert("No puede generar remito sin punto de venta del remito");
				return;
			}
			if (typeof window.ejecutarSiPadronOperacionOk === 'function') {
				window.ejecutarSiPadronOperacionOk(cliente_id, emitirRemitoPedidoDesdeModal);
				return;
			}
			emitirRemitoPedidoDesdeModal();
			return;
		}

		if (!window.pedidoSinRemitoObligatorio && puntoventaremito_id < 1)
		{
			alert("No puede facturar sin punto de venta del remito");
			$('#facturarOrdenventaModal').modal('hide');
			return;
		}

		if (actividad_arca_id == '')
		{
			alert('No puede facturar sin asignar actividad ARCA');
			$('#facturarOrdenventaModal').modal('hide');
			return;
		}

		cantidadbulto = typeof normalizarCantidadBulto === 'function'
			? normalizarCantidadBulto(cantidadbulto)
			: (parseInt(cantidadbulto, 10) || 0);
		$('#cantidadbulto').val(cantidadbulto === 0 ? '' : cantidadbulto);
		if (cantidadbulto > 999999)
		{
			alert("La cantidad de bultos no puede superar 999999");
			return false;
		}

		if (!tomarEmisionComprobantePedido()) {
			return;
		}

		if (typeof window.ejecutarSiPadronOperacionOk === 'function') {
			window.ejecutarSiPadronOperacionOk(cliente_id, emitirFacturaPedidoDesdeModal, {
				onBloqueado: liberarEmisionComprobantePedido
			});
			return;
		}

		emitirFacturaPedidoDesdeModal();
	});

	function emitirRemitoPedidoDesdeModal()
	{
		if (!pedido_articulo_ids || pedido_articulo_ids.length === 0) {
			var msgEmitirSinPesada = mensajeEmisionPedidoSinItems();
			if (window.toastr) {
				toastr.error(msgEmitirSinPesada, tituloEmisionPedido(), { timeOut: 9000, closeButton: true, progressBar: true });
			} else {
				alert(msgEmitirSinPesada);
			}
			return;
		}

		var token = $('#csrf_token').val();
		var puntoventaremito_id = $('#puntoventaremito_id').val();
		var fechafactura = $('#fechafactura').val();
		var leyendafactura = String($('#leyendafactura').val() || '').trim();
		if (!leyendafactura) {
			leyendafactura = String($('#leyenda').val() || '').trim();
		}
		let cliente_id = $('#cliente_id').val();
		let pedido_id = $('#pedido_id').val();
		var lugarEntregaRemito = datosLugarEntregaFacturaPedido();

		$('#facturarPedidoModal').modal('hide');
		if (window.PedidoProcesoOverlay && typeof PedidoProcesoOverlay.iniciar === 'function') {
			PedidoProcesoOverlay.iniciar([
				'Numerando remito…',
				'Registrando remito en el sistema…',
				'Preparando impresión…',
			], 'Generando remito…');
		} else if (typeof iniciarProcesoFacturaPedido === 'function') {
			iniciarProcesoFacturaPedido();
		}

		$.ajax({
			url: carpetaBase + '/ventas/generaremmitodesdepedido',
			method: 'POST',
			dataType: 'json',
			data: {
				pedido_articulo_ids: pedido_articulo_ids,
				cliente_id: cliente_id,
				pedido_id: pedido_id,
				puntoventaremito_id: puntoventaremito_id,
				fecharemito: fechafactura,
				leyendafactura: leyendafactura,
				cliente_entrega_id: lugarEntregaRemito.cliente_entrega_id,
				lugarentrega: lugarEntregaRemito.lugarentrega,
				retorno_index: pathRetornoIndexPedidos(),
				_token: token
			},
		})
			.done(function (data) {
				if (data.error) {
					if (typeof mostrarResultadoFacturaPedidoEnOverlay === 'function') {
						mostrarResultadoFacturaPedidoEnOverlay({
							estado: 'error',
							titulo: 'Error al generar remito',
							subtitulo: data.error,
							facturas: [],
							errores: [data.error],
							exito: false,
							codigosOk: [],
						});
					} else {
						alert(data.error);
					}
					return;
				}

				// Misma ruta que facturar: imprimir y volver al index de pedidos.
				if (typeof extraerUrlImpresionSesion === 'function' && extraerUrlImpresionSesion(data)) {
					if (window.PedidoProcesoOverlay && typeof PedidoProcesoOverlay.mostrarResultado === 'function') {
						PedidoProcesoOverlay.mostrarResultado({
							tipo: 'ok',
							titulo: 'Remito generado',
							subtitulo: 'Abriendo programa de impresión…',
							facturas: [{ codigo: data.codigo || '', ok: true, detalle: null }],
							errores: [],
							boton: 'Imprimiendo…',
						});
					}
					irASesionImpresionORecargar(data);
					return;
				}

				var volverIndexPedidos = function () {
					var path = typeof pathRetornoIndexPedidos === 'function' ? pathRetornoIndexPedidos() : '';
					window.location.href = path || (carpetaBase + '/ventas/pedido');
				};
				if (typeof mostrarResultadoFacturaPedidoEnOverlay === 'function') {
					mostrarResultadoFacturaPedidoEnOverlay({
						estado: 'ok',
						titulo: 'Remito generado',
						subtitulo: data.codigo
							? ('Remito ' + data.codigo + ' registrado correctamente.')
							: 'El remito quedó registrado correctamente.',
						facturas: [{ codigo: data.codigo || '', ok: true, detalle: null }],
						errores: [],
						exito: true,
						codigosOk: data.codigo ? [data.codigo] : [],
					}, volverIndexPedidos);
				} else {
					alert('Remito generado: ' + (data.codigo || ''));
					volverIndexPedidos();
				}
			})
			.fail(function (xhr) {
				var msg = (typeof mensajeErrorAjaxFacturaPedido === 'function')
					? mensajeErrorAjaxFacturaPedido(xhr)
					: 'Error al generar remito';
				if (typeof mostrarResultadoFacturaPedidoEnOverlay === 'function') {
					mostrarResultadoFacturaPedidoEnOverlay({
						estado: 'error',
						titulo: 'Error al generar remito',
						subtitulo: msg,
						facturas: [],
						errores: [msg],
						exito: false,
						codigosOk: [],
					});
				} else {
					alert(msg);
				}
			});
	}

	function emitirFacturaPedidoDesdeModal()
	{
		if (!pedido_articulo_ids || pedido_articulo_ids.length === 0) {
			var msgEmitirSinPesada = mensajeEmisionPedidoSinItems();
			if (window.toastr) {
				toastr.error(msgEmitirSinPesada, tituloEmisionPedido(), { timeOut: 9000, closeButton: true, progressBar: true });
			} else {
				alert(msgEmitirSinPesada);
			}
			if (typeof liberarEmisionComprobantePedido === 'function') {
				liberarEmisionComprobantePedido();
			}
			return;
		}

		var token = $('#csrf_token').val();
		var puntoventa_id = $('#puntoventa_id').val();
		var tipotransaccion_id = $('#tipotransaccion_id').val();
		var descuentopie = $('#descuentopie').val();
		var descuentoimportepie = $('#descuentoimportepie').val();
		var descuentolinea = $('#descuentolinea').val();
		var fechafactura = $('#fechafactura').val();
		var leyendafactura = $('#leyendafactura').val();
		var cantidadbulto = typeof normalizarCantidadBulto === 'function'
			? normalizarCantidadBulto($('#cantidadbulto').val())
			: (parseInt($('#cantidadbulto').val(), 10) || 0);
		var puntoventaremito_id = $('#puntoventaremito_id').val();
		var formapago_id = $('#formapago_id').val();
		var incoterm_id = $('#incoterm_id').val();
		var mercaderia = $('#mercaderia').val();
		var leyendaexportacion = $('#leyendaexportacion').val();
		if ($('#div_leyendafacturacion').is(':hidden') && !String(leyendafactura || '').trim()) {
			leyendafactura = leyendaexportacion;
		}
		var peso_neto = $('#peso_neto').val() || 0;
		let cliente_id = $('#cliente_id').val();
		let actividad_arca_id = $('#actividad_arca_id').val();
		let pedido_id = $('#pedido_id').val();
		var lugarEntregaFactura = datosLugarEntregaFacturaPedido();
		var monedaCotizFactura = window.pedidoSinRemitoObligatorio
			? leerMonedaCotizacionFacturaPedidoParaEmitir()
			: { moneda_id: '', cotizacion: '' };

		if (window.pedidoSinRemitoObligatorio) {
			if (!monedaCotizFactura.moneda_id) {
				alert('Debe indicar la moneda de facturación.');
				$('#factura_pedido_moneda_id_modal').focus();
				if (typeof liberarEmisionComprobantePedido === 'function') {
					liberarEmisionComprobantePedido();
				}
				return;
			}
			if (!(parseFloat(monedaCotizFactura.cotizacion) > 0)) {
				alert('Debe indicar la cotización de facturación.');
				$('#factura_pedido_cotizacion_modal').focus();
				if (typeof liberarEmisionComprobantePedido === 'function') {
					liberarEmisionComprobantePedido();
				}
				return;
			}
		}
		
		capturarEstadoModalFacturaPedido();
		$('#facturarPedidoModal').modal('hide');

		iniciarProcesoFacturaPedido();

		$.ajax({
			url: carpetaBase + '/ventas/facturarporpedido',
			method: 'POST',
			dataType: 'json',
			data: $.extend({
				pedido_articulo_ids: pedido_articulo_ids,
				cliente_id: cliente_id,
				pedido_id: pedido_id,
				ordentrabajo_id: ordentrabajo_ids,
				tipotransaccion_id: tipotransaccion_id,
				puntoventa_id: puntoventa_id,
				fechafactura: fechafactura,
				descuentopie: descuentopie,
				descuentoimportepie: descuentoimportepie,
				descuentolinea: descuentolinea,
				leyendafactura: leyendafactura,
				cantidadbulto: cantidadbulto,
				peso_neto: peso_neto,
				puntoventaremito_id: puntoventaremito_id,
				formapago_id: formapago_id,
				incoterm_id: incoterm_id,
				mercaderia: mercaderia,
				leyendaexportacion: leyendaexportacion,
				actividad_arca_id: actividad_arca_id,
				cliente_entrega_id: lugarEntregaFactura.cliente_entrega_id,
				lugarentrega: lugarEntregaFactura.lugarentrega,
				moneda_id: monedaCotizFactura.moneda_id,
				cotizacion: monedaCotizFactura.cotizacion,
				retorno_index: pathRetornoIndexPedidos(),
				_token: token
			}, payloadFletePedido()),
		})
			.done(function (data) {
				var resumen = analizarResultadoFacturaPedido(data);
				if (!resumen.exito) {
					mostrarResultadoFacturaPedidoEnOverlay(resumen, function () {
						liberarEmisionComprobantePedido();
						$('#facturarPedidoModal').modal('show');
					});
					return;
				}

				limpiarEstadoModalFacturaPedidoPreservado();
				$('#facturarPedidoModal').modal('hide');
				$('#estadopedido').val('Facturado');
				TotalPedido();

				// Con URL de sesión: salta directo a imprimir (sin esperar "Continuar").
				if (extraerUrlImpresionSesion(data)) {
					if (window.PedidoProcesoOverlay && typeof PedidoProcesoOverlay.mostrarResultado === 'function') {
						PedidoProcesoOverlay.mostrarResultado({
							tipo: 'ok',
							titulo: resumen.titulo || 'Facturación exitosa',
							subtitulo: 'Abriendo programa de impresión…',
							facturas: resumen.facturas,
							errores: [],
							boton: 'Imprimiendo…',
						});
					}
					irASesionImpresionORecargar(data);
					return;
				}

				mostrarResultadoFacturaPedidoEnOverlay(resumen, function () {
					liberarEmisionComprobantePedido();
					window.history.go(0);
				});
			})
			.fail(function (xhr) {
				var msg = mensajeErrorAjaxFacturaPedido(xhr);
				mostrarResultadoFacturaPedidoEnOverlay({
					estado: 'error',
					titulo: 'Error al facturar el pedido',
					subtitulo: msg,
					facturas: [],
					errores: [msg],
					exito: false,
					codigosOk: [],
				}, function () {
					liberarEmisionComprobantePedido();
					$('#facturarPedidoModal').modal('show');
				});
			});
	}

	$('#facturarPedidoModal').on('hidden.bs.modal', function () {

		// Inicializa variables modal
		talles_txt = "";
		medidas_txt = "";
		precios_txt = "";
		tallesid_txt = "";
		if (typeof window.resetearTipoComprobanteSugerido === 'function') {
			window.resetearTipoComprobanteSugerido();
		}
		$(this).find('#aviso-tipo-fce').addClass('d-none').text('');
	});

	$('#puntoventa_id').on('change', function () {
		let puntoventa_id = $('#puntoventa_id').val();

		if (!puntoventa_id) {
			return;
		}

		// Lee punto de venta si es de exportacion
		leePuntoVenta(puntoventa_id);

		$.get(carpetaBase+"/ventas/leeunpuntoventa/"+puntoventa_id, function(data){
			$("#actividad_arca_id").val(data.actividad_arca_id);

			if (data.actividad_arca_id > 0)
				$('#actividad_arca_id').attr('readonly', true);
			else
				$('#actividad_arca_id').attr('readonly', false);
		});
	});

	function leePuntoVenta(puntoventa_id)
	{
		var listarUri = carpetaBase+"/ventas/chequeapuntoventa/"+puntoventa_id;

		$.get(listarUri, function(data){
			
			if ((data.modofacturacion == 'E' || /^(wsfex_v1|wsfex|wsfexv1)$/i.test(String(data.webservice || '').trim())))
			{
				$('#div_formapago').show();
				$('#div_mercaderia').show();
				$('#div_incoterm').show();
				$('#div_leyendaexportacion').show();
				// En exportación solo se usa leyenda de exportación (no la general).
				$('#div_leyendafacturacion').hide();
				// Anita b-fremito carga_pant4 → comp_peso_neto
				$('#div_peso_neto_exportacion').show();
			}
			else
			{
				$('#div_formapago').hide();
				$('#div_mercaderia').hide();
				$('#div_incoterm').hide();
				$('#div_leyendaexportacion').hide();
				if (window.modoEmisionPedido !== 'remito') {
					$('#div_leyendafacturacion').show();
				}
				if (!window.pedidoSinRemitoObligatorio) {
					$('#div_peso_neto_exportacion').hide();
				}
			}
		});
	}

	function completaDatosCliente()
	{
		var cliente_id = $("#cliente_id").val();

		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}

		completarCliente_Entrega(cliente_id, true);
		asignaDatosCliente(cliente_id, true);
		setTimeout(() => {
			muestraTipoSuspension();			
		}, 1500);
	}

	function resolverVendedorIdCliente(data) {
		if (!data) {
			return '';
		}
		var vendedorId = data.vendedor_id;
		if ((vendedorId == null || vendedorId === '') && data.vendedores && data.vendedores.id != null) {
			vendedorId = data.vendedores.id;
		}
		if (vendedorId == null || vendedorId === '') {
			vendedorId = 1;
		}
		return String(vendedorId);
	}

	function aplicarVendedorPedidoDesdeCliente(data) {
		var $sel = $('#vendedor_id');
		if (!$sel.length) {
			return;
		}
		var vendedorId = resolverVendedorIdCliente(data);
		if (!vendedorId) {
			return;
		}
		if (!$sel.find('option[value="' + vendedorId + '"]').length) {
			var nombre = (data.vendedores && data.vendedores.nombre)
				? data.vendedores.nombre
				: ('Vendedor ' + vendedorId);
			$sel.append($('<option></option>').attr('value', vendedorId).text(nombre));
		}
		$sel.val(vendedorId);
	}

	window.aplicarVendedorPedidoDesdeCliente = aplicarVendedorPedidoDesdeCliente;
	window.aplicarVendedorDesdeCliente = aplicarVendedorPedidoDesdeCliente;

   	function asignaDatosCliente(cliente_id, flCambioCliente){
		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}

        $.get(carpetaBase+'/ventas/leercliente/'+cliente_id, function(data){
            const transporte_id = (data.transporte_id == null || parseInt(data.transporte_id, 10) <= 0)
				? ''
				: data.transporte_id;
            const condicionventa_id = data.condicionventa_id;
            const descuento = data.descuento;
			const tiposuspension_id = data.tiposuspension_id;
			const lugarentrega = data.lugarentrega;
			const zonavta_id = data.zonavta_id;
			const transporteCliente = data.transportes || null;
			const codigotransporte = transporteCliente && transporteCliente.codigo ? transporteCliente.codigo : '';
			const nombretransporte = transporteCliente && transporteCliente.nombre ? transporteCliente.nombre : '';

			if (flCambioCliente)
			{
				aplicarVendedorPedidoDesdeCliente(data);
				$('#transporte_id').val(transporte_id);
				$('#codigotransporte').val(codigotransporte);
				$('#nombretransporte').val(nombretransporte);
				if (typeof window.actualizarAvisoDepositoFacturacion === 'function') {
					window.actualizarAvisoDepositoFacturacion(transporte_id, { sincronizarCampo: true });
				}
				$('#condicionventa_id').val(condicionventa_id);
				$('#descuento').val(descuento);
				if ($('#fl_cliente_tiene_entrega').val() !== '1') {
					$('#lugarentrega').val(lugarentrega);
				}
				$('#zonavta_id').val(zonavta_id);
				if (!transporte_id && repartoPedidoEsObligatorio()) {
					var msgReparto = 'El cliente no tiene Reparto asignado. Debe seleccionarlo para grabar el pedido.';
					if (window.toastr) {
						toastr.warning(msgReparto, '', { timeOut: 9000, closeButton: true });
					} else {
						alert(msgReparto);
					}
					setTimeout(function () {
						$('#codigotransporte').trigger('focus');
					}, 0);
				}
			}
			$('#tiposuspension_id').val(tiposuspension_id);
			if (data.politica_comercial && window.clientePoliticaComercial) {
				window.clientePoliticaComercial.setActual(data.politica_comercial);
			}
			if (Object.prototype.hasOwnProperty.call(data, 'avisos')) {
				window.__clienteAvisosIniciales = data.avisos || [];
			}
			window.facturacionLetraCliente = String(data.letra || '').toUpperCase();
			if ($('#letra_cliente_factura').length) {
				$('#letra_cliente_factura').val(window.facturacionLetraCliente);
			}
			// Lee zona de venta
			leeZonaVta();
			pedidoMarcarSnapshotSiNoEdito();
		});
		
        setTimeout(() => {
			
        }, 3000);
    }

    function muestraTipoSuspension()
    {
		if (window.clientePoliticaComercial) {
			window.clientePoliticaComercial.pintarBanner();
			return;
		}
		var tiposuspensioncliente_query = $("#tiposuspensioncliente_query").val();
        var tiposuspension_id = $("#tiposuspension_id").val();
		
        if (tiposuspension_id > 0)
        {
            var tbl_tiposuspension = JSON.parse(tiposuspensioncliente_query);

            var nombre = "";
            $.each(tbl_tiposuspension, function(index,value){
                if (value.id == tiposuspension_id)
                    nombre = value.nombre;
            });

            $('#nombretiposuspension').text("SUSPENDIDO: "+nombre);
        }
        else
        {
            $('#nombretiposuspension').text('');
        }
    }

	function itemFacturado(pedido_articulo_id)
	{
		// Busca si tiene factura asociada
		var listarUri = carpetaBase+"/ventas/estadoitempedido/"+pedido_articulo_id;
            
		$.get(listarUri, function(data){
							
			if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
				return true;
			else 
			{
				if ($data.numerofactura == -2)
				{
					alert('OT no esta terminada');
				}
				return false;
			}

		});

	}

	function marcarCambioCantidadPedido($el) {
		$el.data('pedidoUltimaCantidad', (($el.val() || '') + '').trim());
		$el.data('pedidoCambioLock', Date.now());
		setTimeout(function () {
			$el.removeData('pedidoCambioLock');
		}, 400);
	}

	function esCambioCantidadPedidoDuplicado($el) {
		var actual = (($el.val() || '') + '').trim();
		var previa = $el.data('pedidoUltimaCantidad');

		// Enter sin cambiar valor: no recalcular (evita reinflar dto ya aplicado).
		if (typeof previa !== 'undefined' && previa === actual) {
			return true;
		}

		var t = $el.data('pedidoCambioLock');
		return !!t && (Date.now() - t) < 400;
	}

	function sincronizarUltimasCantidadesPedido($tr) {
		$tr.find('.caja, .pieza, .kilo').each(function () {
			$(this).data('pedidoUltimaCantidad', (($(this).val() || '') + '').trim());
		});
	}

	function redondeaCaja(ptr, opcion)
	{
		var $tr = $(ptr).parents("tr");
		let caja = $tr.find(".caja").val();
		let pieza = $tr.find(".pieza").val();
		let kilo = $tr.find(".kilo").val();
		let articulo_id = $tr.find(".articulo_id").val();
		let descuentoventa_id = $tr.find(".descuentoventa_id").val()
			|| $tr.find(".descuentoventaanterior_id").val();
		var unidadmedida = (($tr.find(".unidadmedida").val() || '') + '').trim();
		if (!unidadmedida) {
			// Renglón que vino del servidor: el hidden no se completa hasta tocar el select.
			unidadmedida = (($tr.find(".unidadmedida_id option:selected").text() || '') + '').trim();
		}

		$tr.find(".unidadmedida").val(unidadmedida);

		if (caja == '')
			caja = 0;
		if (pieza == '')
			pieza = 0;
		if (kilo == '')
			kilo = 0;
		if (descuentoventa_id == '')
			descuentoventa_id = 0;

		if (opcion > 0 && articulo_id > 0)
		{
			let url = carpetaBase+'/stock/redondeacaja/'+articulo_id+'/'+unidadmedida+'/'+caja+'/'+pieza+'/'+kilo+'/'+descuentoventa_id+'/'+opcion;

			$.get(url, function(data){
				if (typeof data.caja != 'string')
					var caja = redondearDecimales(data.caja, 2);
				else
					var caja = data.caja;

				if (typeof data.pieza != 'string')
					var pieza = redondearDecimales(data.pieza, 2);
				else	
					var pieza = data.pieza;

				if (typeof data.kilo != 'string')
					var kilo = redondearDecimales(data.kilo, 2);
				else
					var kilo = data.kilo;

				$tr.find(".caja").val(caja);
				$tr.find(".pieza").val(pieza);
				$tr.find(".kilo").val(kilo);
				sincronizarUltimasCantidadesPedido($tr);

				TotalPedido();

				if (flAgregarRenglonTrasDescuentoPedido) {
					flAgregarRenglonTrasDescuentoPedido = false;
					agregarRenglonPedidoTrasDescuento($tr);
				} else if (flSaltarFocusDescuentoPedido) {
					var $kilo = $tr.find(".kilo");

					if ($kilo.length && !$kilo.prop('readonly')) {
						$kilo.focus().select();
					}

					flSaltarFocusDescuentoPedido = false;
				} else {
					$tr.find(".descuentoventa_id").focus();
				}
			}).fail(function () {
				// Sin esto el segundo Enter ve el valor como "ya procesado" y no recalcula.
				$tr.find('.caja, .pieza, .kilo').removeData('pedidoUltimaCantidad');
				flSaltarFocusDescuentoPedido = false;
				flAgregarRenglonTrasDescuentoPedido = false;
				$(ptr).focus();
				setTimeout(function () {
					alert('No se pudo recalcular el renglón. Revise la unidad de medida y vuelva a dar Enter.');
				}, 0);
			});
		} else if (flAgregarRenglonTrasDescuentoPedido) {
			flAgregarRenglonTrasDescuentoPedido = false;
			agregarRenglonPedidoTrasDescuento($(ptr).parents('tr'));
		}
	}

	var modoPesadaManual = false;

	function hayBotonPesadaManual() {
		return !!document.getElementById('btn-pesada-manual');
	}

	function modoPesadaManualActivo() {
		return !!modoPesadaManual && hayBotonPesadaManual();
	}

	function obtenerCamposPesadaManual() {
		var campos = [];

		$('#itemspedido-table tr.item-pedido').each(function () {
			var $tr = $(this);
			var sku = (($tr.find('.codigoarticulo').val() || '') + '').trim();
			var articuloId = (($tr.find('.articulo_id').val() || '') + '').trim();
			var estado = (($tr.find('.estados').val() || 'P') + '').trim();

			if (!sku || !articuloId || estado === 'A') {
				return;
			}

			var el = $tr.find('.pesada')[0];

			if (esCampoPedidoEnfocable(el)) {
				campos.push(el);
			}
		});

		return campos;
	}

	function siguienteCampoPesadaManual(actual) {
		var campos = obtenerCamposPesadaManual();
		var indice = campos.indexOf(actual);

		if (indice >= 0 && indice < campos.length - 1) {
			return campos[indice + 1];
		}

		return 'fin-pesada-manual';
	}

	function pintarEstadoPesadaManual() {
		var $btn = $('#btn-pesada-manual');
		var $tabla = $('#itemspedido-table');

		if (!$btn.length) {
			return;
		}

		if (modoPesadaManual) {
			$btn
				.addClass('active')
				.attr('aria-pressed', 'true')
				.attr('title', 'Modo pesada manual activo · Enter: siguiente · F2: guardar · Esc: salir');
			$tabla.addClass('pedido-modo-pesada-manual');
			$('#formgeneral').addClass('pedido-modo-pesada-manual');
		} else {
			$btn
				.removeClass('active')
				.attr('aria-pressed', 'false')
				.attr('title', 'F12: foco en la primera pesada · Enter: siguiente · F2: guardar · Esc: salir');
			$tabla.removeClass('pedido-modo-pesada-manual');
			$('#formgeneral').removeClass('pedido-modo-pesada-manual');
		}
	}

	function enfocarBotonGuardarPedido() {
		var btn = document.querySelector('#formgeneral button[type="submit"].pedido-carga-bloqueable')
			|| document.querySelector('button.pedido-carga-bloqueable[type="submit"]')
			|| document.querySelector('#formgeneral button[type="submit"]');

		if (!btn || btn.disabled) {
			return;
		}

		try {
			btn.focus({ preventScroll: false });
		} catch (e) {
			btn.focus();
		}
	}

	function grabarPedidoDesdePesadaManual() {
		if (!modoPesadaManualActivo()) {
			return;
		}

		if (typeof window.sub === 'function') {
			window.sub();
			return;
		}

		var form = document.getElementById('formgeneral');
		var btn = document.querySelector('#formgeneral button[type="submit"].pedido-carga-bloqueable')
			|| document.querySelector('button.pedido-carga-bloqueable[type="submit"]');

		if (btn && !btn.disabled) {
			btn.click();
		} else if (form) {
			form.requestSubmit ? form.requestSubmit() : form.submit();
		}
	}

	function desactivarPesadaManual() {
		if (!modoPesadaManual) {
			return;
		}

		modoPesadaManual = false;
		pintarEstadoPesadaManual();
	}

	function activarPesadaManual() {
		if (!hayBotonPesadaManual()) {
			return;
		}
		if (hayModalPedidoAbierto()) {
			return;
		}

		var campos = obtenerCamposPesadaManual();

		if (!campos.length) {
			alert('No hay ítems con pesada editable en este pedido.');
			return;
		}

		modoPesadaManual = true;
		pintarEstadoPesadaManual();

		var primero = campos[0];
		focuseCampoPedido(primero);

		try {
			primero.scrollIntoView({ block: 'center', behavior: 'smooth' });
		} catch (e) {
			// ignore
		}
	}

	function pesadaManual() {
		activarPesadaManual();
	}

	function onHotkeyPesadaManual(e) {
		if (!hayBotonPesadaManual()) {
			return;
		}
		if (e.ctrlKey || e.metaKey || e.altKey) {
			return;
		}
		if (hayModalPedidoAbierto()) {
			return;
		}

		var key = e.key;

		if (key === 'F12') {
			e.preventDefault();
			e.stopPropagation();
			pesadaManual();
			return;
		}

		if (key === 'F2' && modoPesadaManualActivo()) {
			e.preventDefault();
			e.stopPropagation();
			grabarPedidoDesdePesadaManual();
			return;
		}

		if (key === 'Escape' && modoPesadaManualActivo()) {
			e.preventDefault();
			e.stopPropagation();
			desactivarPesadaManual();
		}
	}

	$(function () {
		if (!hayBotonPesadaManual()) {
			return;
		}

		$(document).off('keydown.pedidoPesadaManual').on('keydown.pedidoPesadaManual', onHotkeyPesadaManual);
	});

	function pesada()
	{
		$("#pesadaModal").modal('show');
	}

	$('#pesadaModal').on('show.bs.modal', function (event) {
		setTimeout(() => {
			$(this).find('#lecturaqrpesada').focus();

			$('#lecturaqrpesada').off('change');

			// Activa evento de borrar renglon
			$(document).on('click', '.eliminarpesada', borraRenglonPesada);
			
			$('#lecturaqrpesada').on('change', function () {
				// Asigna valores de pesada
				let codigoQR = $(this).val();
				let camposQR = codigoQR.split(";"); // caja id / sku / piezas / kilos / lote / vencimiento
				let flError = false;

				if (codigoQR != null)
				{
					// Busca si la caja ya fue leida
					$("#tbody-tabla-pesada .numerocajapesada").each(function(index) {
						let numerocajapesada = $(this).val();

						if (numerocajapesada == camposQR[0])
						{
							alert("La caja Nro."+camposQR[0]+" ya fue leida");
							flError = true;
							$('#lecturaqrpesada').val('');
							$('#lecturaqrpesada').focus();
						}
					});

					// Busca el articulo
					if (!flError)
					{
						let flAsigno = false;
						let totalKilo = 0;
						let totalPesada = 0;
						let descripcion;

						$("#tbody-tabla .articulo_id").each(function(index) {
							let articulo_id = $(this).val();
							let codigoarticulo = $(this).parents("tr").find(".codigoarticulo").val();
							let descripcionarticulo = $(this).parents("tr").find(".descripcionarticulo").val();
							let pedido_articulo_id = $(this).parents("tr").find(".ids").val();
							let unidadmedida = $(this).parents("tr").find(".unidadmedida_id").find(':selected').text();
							let kilo = $(this).parents("tr").find(".kilo").val();
							let pesada = $(this).parents("tr").find(".pesada").val();

							if (!flAsigno)
							{
								if (codigoarticulo == camposQR[1] && parseFloat(kilo) > parseFloat(pesada)) // Si encuentra el articulo
								{
									let fecha = camposQR[5];
									let texto = fecha.replaceAll("-", "/");
									let fechas = texto.split("/");

									if (fechas[2].length == 1)
										fechas[2] = "0"+fechas[2];
									
									if (fechas[1].length == 1)
										fechas[1] = "0"+fechas[1];
									
									if (fechas[0].length == 1)
										fechas[0] = "0"+fechas[0];
									
									if (fechas[2].length >= 4)
										var fechaFormateada = fechas[2]+"-"+fechas[1]+"-"+fechas[0];
									else
										var fechaFormateada = "20"+fechas[2]+"-"+fechas[1]+"-"+fechas[0];

									agregaRenglonPesada(event);

									$('#pesadapedido-table').find('tr').last().find('.numerocajapesada').val(camposQR[0]);
									$('#pesadapedido-table').find('tr').last().find('.pedido_articulo_id').val(pedido_articulo_id);
									$('#pesadapedido-table').find('tr').last().find('.articulopesada_id').val(articulo_id);
									$('#pesadapedido-table').find('tr').last().find('.codigoarticulopesada').val(codigoarticulo);
									$('#pesadapedido-table').find('tr').last().find('.descripcionarticulopesada').val(descripcionarticulo);
									$('#pesadapedido-table').find('tr').last().find('.unidadmedidapesada').val(unidadmedida);
									$('#pesadapedido-table').find('tr').last().find('.piezapesada').val(camposQR[2]);
									$('#pesadapedido-table').find('tr').last().find('.kilopesada').val(camposQR[3]);
									$('#pesadapedido-table').find('tr').last().find('.lotepesada').val(camposQR[4]);
									$('#pesadapedido-table').find('tr').last().find('.fechavencimientopesada').val(fechaFormateada);

									// Asigna pesada
									let pesadaActual = $(this).parents("tr").find(".pesada").val();
									let pesadaTotal = parseFloat(pesadaActual) + parseFloat(camposQR[3]);

									$(this).parents("tr").find(".pesada").val(pesadaTotal);

									$('#lecturaqrpesada').val('');
									$('#lecturaqrpesada').focus();

									flAsigno = true;
								}
							}
							// Si existe el articulo acumula el kilaje
							if (codigoarticulo == camposQR[1])
							{
								totalKilo += parseFloat(kilo);
								totalPesada += parseFloat($(this).parents("tr").find(".pesada").val());
								descripcion = descripcionarticulo;
							}
						});
	//alert(flAsigno+" "+totalKilo+" "+totalPesada);
						if (!flAsigno)
						{
							if (parseFloat(totalKilo) < parseFloat(totalPesada) && totalKilo != 0)
								alert("Superó los kilos pedidos del artículo "+camposQR[1]+" "+descripcion+
										" - Kilos pedidos: "+totalKilo+" Kilos pesados: "+totalPesada);
							else
								alert('No existe el articulo');
						}
						$('#lecturaqrpesada').val('');
						$('#lecturaqrpesada').focus();
					}
				}
			});

		}, 300);
	});

	$('#aceptaPesadaModal').on('click', function () {
		var $problema = primeraFilaPedidoConAvisoDiferenciaPesada();
		if ($problema && $problema.length) {
			mostrarModalAvisoDiferenciaPesada($problema, {
				onValidar: continuarAceptarPesadasTrasAviso,
				onModificar: function ($tr) {
					$('#pesadaModal').modal('hide');
					if ($tr && $tr.length) {
						var el = $tr.find('.pesada')[0];
						if (el && esCampoPedidoEnfocable(el)) {
							setTimeout(function () {
								focuseCampoPedido(el);
							}, 300);
						}
					}
				}
			});
			return;
		}
		$('#pesadaModal').modal('hide');
		TotalPedido();
	});

	$(document).on('click', '#btn-aviso-diferencia-pesada-validar', function () {
		validarAvisoDiferenciaPesadaActual();
	});

	$(document).on('click', '#btn-aviso-diferencia-pesada-modificar, #btn-aviso-diferencia-pesada-cerrar', function () {
		modificarAvisoDiferenciaPesadaActual();
	});

	$('#pesadaModal').on('hidden.bs.modal', function () {
	});

	// Agrega renglon pesada
    function agregaRenglonPesada(event){
		if (event != undefined)
        	event.preventDefault();
        var renglon = $('#template-renglon-pesada').html();

        $("#tbody-tabla-pesada").append(renglon);
    }

    function borraRenglonPesada() {
        event.preventDefault();
		setTimeout(() => {
			if (confirm("¿Desea borrar renglon?"))
			{
				$(this).parents('tr').remove();
			}
		}, 300);
	}

	function controlDescuento(ptr)
	{
		let topedescuento = parseFloat($("#topedescuento").val());
		// 0 o vacío = sin tope (El Bierzo: regalos sin límite del 20%)
		if (!topedescuento || topedescuento <= 0) {
			return true;
		}
		var articuloDescuento_id = $(ptr).parents("tr").find(".articulo_id").val();
		var kiloActual = $(ptr).parents("tr").find(".kilo").val();
		var totalKiloConCargo = 0;
		var totalKiloSinCargo = parseFloat(kiloActual);
		var itemActual = $(ptr).parents("tr").find(".item").val();

		// Busca el articulo si existe
		$("#tbody-tabla .articulo_id").each(function(index) {
			let articulo_id = $(this).val();
			let sinCargo = $(this).parents("tr").find(".sincargo").val();
			var item = $(this).parents("tr").find(".item").val();

			// Suma si el articulo kilos sin descuento
			if (articulo_id == articuloDescuento_id && item != itemActual)
			{
				let kilo = $(this).parents("tr").find(".kilo").val();

				if (parseFloat(kilo) >= 0 && parseFloat(kilo) <= 99999999)
				{
					if (sinCargo == 'N')
						totalKiloConCargo += parseFloat(kilo);
					else
						totalKiloSinCargo += parseFloat(kilo);
				}
			}
		});

		if (totalKiloConCargo > 0)
		{
			let diferencia = parseFloat(totalKiloSinCargo / totalKiloConCargo * 100);

			if (diferencia > topedescuento)
			{
				var dif = redondearDecimales(diferencia, 2);

				alert("No puede tener artículos sin cargo por mas del "+topedescuento+"%. Kilos "+totalKiloConCargo+" Sin Cargo "+
						totalKiloSinCargo+" Diferencia "+dif+"%")

				return false;
			}
		}

		return true;
	}

	function armaSelectDescuentoVenta(ptr)
	{
		let categoria_secos_id = $("#categoria_secos_id").val();
		let subcategoria_tira_id = $("#subcategoria_tira_id").val();
			
		let categoria_id = $(ptr).parents("tr").find(".categoria_id").val();
		let subcategoria_id = $(ptr).parents("tr").find(".subcategoria_id").val();

		if (categoria_id == categoria_secos_id && subcategoria_id == subcategoria_tira_id)
		{
			// Elimina las opciones que no van para grupo 1 / tiras
			$(ptr).parents("tr").find('.descuentoventa_id option[value="3"]').remove();
			$(ptr).parents("tr").find('.descuentoventa_id option[value="4"]').remove();
		}

	}

	function reseteaDescuentoFila($tr)
	{
		$tr.find('.descuentoventa_id').val('').prop('disabled', false);
		$tr.find('.descuentoventaanterior_id').val('');
	}

	function marcaDescuento()
	{
		$("#tbody-tabla .descuentoventa_id").each(function(index) {
			let descuentoventa_id = $(this).val();

			if (descuentoventa_id > 0)
				$(this).attr('disabled', 'disabled');
		});
	}
