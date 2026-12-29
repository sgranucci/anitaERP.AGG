// Scripts para carga de movimientos de stock

	var talles_txt;
	var medidas_txt;
	var precios_txt;
	var tallesid_txt;
	var cantidadmodal_txt;
	var nombre_modulo;
	var moduloElegido_id;
	var articuloxsku;
	var descripcionxsku;
	var skuxsku;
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
	var pedido_combinacion_ids=[];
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
	var totalDebe = 0;
	var totalHaber = 0;
	var totalDebeAsiento = 0;
	var totalHaberAsiento = 0;
	var totalMoneda=[];
	var idMoneda=[];
	var descripcionMoneda=[];
	var flCrear;
	var flModificaAsiento;

	window.FL_FACTURA_LAYOUT_PEDIDO = window.FL_FACTURA_LAYOUT_PEDIDO || (
		document.querySelector('#datosfactura') &&
		document.querySelector('#datosfactura').dataset.layoutItemsPedido === '1'
	);

	(function () {
		var overlayTimer = null;
		var overlayActivo = false;
		var onResultadoCerrar = null;
		var mensajesFactura = [
			'Calculando importes…',
			'Numerando comprobante…',
			'Solicitando CAE en ARCA…',
			'Registrando el comprobante…',
		];
		var mensajesNc = [
			'Preparando nota de crédito…',
			'Solicitando CAE en ARCA…',
			'Registrando la nota de crédito…',
		];

		function overlayEl() {
			return document.getElementById('factura-procesando-overlay');
		}

		function mostrarOverlay(on) {
			var el = overlayEl();
			if (!el) {
				return;
			}
			if (on) {
				el.classList.remove('d-none');
				el.style.display = 'flex';
				el.style.pointerEvents = 'all';
				el.setAttribute('aria-hidden', 'false');
			} else {
				el.classList.add('d-none');
				// Forzar oculto: el markup trae display:flex inline y sin esto
				// el overlay puede seguir capturando clics tras un error ARCA.
				el.style.display = 'none';
				el.style.pointerEvents = 'none';
				el.setAttribute('aria-hidden', 'true');
			}
		}

		function mostrarSpinner(titulo, subtitulo) {
			$('#factura-procesando-spinner').removeClass('d-none');
			$('#factura-procesando-resultado').addClass('d-none');
			var t = document.getElementById('factura-procesando-titulo');
			var s = document.getElementById('factura-procesando-subtitulo');
			if (t) {
				t.textContent = titulo || 'Generando comprobante…';
			}
			if (s) {
				s.textContent = subtitulo || 'Por favor espere. No cierre ni recargue la página.';
			}
		}

		function escHtml(texto) {
			return String(texto == null ? '' : texto)
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;');
		}

		function iconoResultado(tipo) {
			switch (tipo) {
				case 'ok':
					return 'fa-check-circle text-success';
				case 'parcial':
					return 'fa-exclamation-triangle text-warning';
				case 'error':
				default:
					return 'fa-times-circle text-danger';
			}
		}

		function mostrarPanelResultado(opciones) {
			var opts = opciones || {};
			var tipo = opts.tipo || 'error';

			$('#factura-procesando-spinner').addClass('d-none');
			$('#factura-procesando-resultado').removeClass('d-none');

			$('#factura-procesando-resultado-icono')
				.attr('class', 'fa fa-2x mb-2 ' + iconoResultado(tipo));
			$('#factura-procesando-resultado-titulo').text(opts.titulo || 'Resultado del proceso');
			$('#factura-procesando-resultado-subtitulo').text(opts.subtitulo || '');

			var $facturas = $('#factura-procesando-resultado-facturas').empty();
			(opts.facturas || []).forEach(function (item) {
				var codigo = item && item.codigo ? String(item.codigo) : '';
				if (!codigo) {
					return;
				}
				var ok = !(item && item.ok === false);
				var detalle = item && item.detalle ? String(item.detalle) : '';
				var clase = ok ? 'text-success' : 'text-danger';
				var icono = ok ? 'fa-check' : 'fa-times';
				var html =
					'<li class="' + clase + ' mb-1">' +
					'<i class="fa ' + icono + ' mr-1" aria-hidden="true"></i>' +
					'<strong>' + escHtml(codigo) + '</strong>';
				if (detalle) {
					html += '<div class="text-muted ml-3">' + escHtml(detalle) + '</div>';
				}
				html += '</li>';
				$facturas.append(html);
			});

			var $errores = $('#factura-procesando-resultado-errores').empty();
			(opts.errores || []).forEach(function (err) {
				var texto = String(err || '').trim();
				if (!texto) {
					return;
				}
				$errores.append(
					'<li class="mb-1"><i class="fa fa-exclamation-circle mr-1" aria-hidden="true"></i>' +
						escHtml(texto) +
						'</li>'
				);
			});

			var btnLabel = opts.boton || (tipo === 'ok' ? 'Continuar' : 'Cerrar');
			$('#factura-procesando-resultado-cerrar').text(btnLabel);
			onResultadoCerrar = typeof opts.onCerrar === 'function' ? opts.onCerrar : null;
			activarEnterResultado();
		}

		function resultadoVisible() {
			var panel = document.getElementById('factura-procesando-resultado');
			var ov = overlayEl();
			return !!(panel && ov
				&& !panel.classList.contains('d-none')
				&& !ov.classList.contains('d-none')
				&& ov.getAttribute('aria-hidden') === 'false');
		}

		function onTeclaResultado(evento) {
			if (evento.key !== 'Enter' || evento.repeat || evento.isComposing) {
				return;
			}
			if (!resultadoVisible()) {
				return;
			}
			evento.preventDefault();
			evento.stopPropagation();
			cerrarResultadoFactura();
		}

		function activarEnterResultado() {
			document.removeEventListener('keydown', onTeclaResultado, true);
			document.addEventListener('keydown', onTeclaResultado, true);
			window.setTimeout(function () {
				var btn = document.getElementById('factura-procesando-resultado-cerrar');
				if (btn && resultadoVisible()) {
					btn.focus();
				}
			}, 0);
		}

		function desactivarEnterResultado() {
			document.removeEventListener('keydown', onTeclaResultado, true);
		}

		function cerrarResultadoFactura() {
			var visible = resultadoVisible();
			var cb = onResultadoCerrar;
			if (!visible && cb == null) {
				return;
			}
			onResultadoCerrar = null;
			desactivarEnterResultado();
			window.FacturaProcesoOverlay.detener();
			if (typeof cb === 'function') {
				cb();
			}
		}

		window.FacturaProcesoOverlay = {
			iniciar: function (esNc) {
				this.detener();
				overlayActivo = true;
				var msgs = esNc ? mensajesNc : mensajesFactura;
				var idx = 0;
				$('.factura-carga-bloqueable').filter('button, .btn, input[type="submit"], input[type="button"]').prop('disabled', true);
				if (window.AnitaGrabacion && typeof window.AnitaGrabacion.liberar === 'function') {
					window.AnitaGrabacion.liberar();
				}
				mostrarOverlay(true);
				mostrarSpinner(esNc ? 'Generando nota de crédito…' : 'Generando comprobante…');
				overlayTimer = setInterval(function () {
					idx = (idx + 1) % msgs.length;
					var t = document.getElementById('factura-procesando-titulo');
					if (t) {
						t.textContent = msgs[idx];
					}
				}, 2200);
			},
			detener: function () {
				if (overlayTimer) {
					clearInterval(overlayTimer);
					overlayTimer = null;
				}
				overlayActivo = false;
				onResultadoCerrar = null;
				desactivarEnterResultado();
				$('.factura-carga-bloqueable').filter('button, .btn, input[type="submit"], input[type="button"]').prop('disabled', false);
				$('[data-padron-accion-factura]').prop('disabled', false).removeClass('disabled');
				mostrarOverlay(false);
				if (typeof window.liberarPantallaModalesBloqueados === 'function') {
					window.liberarPantallaModalesBloqueados();
				}
			},
			mostrarResultado: function (opciones) {
				if (overlayTimer) {
					clearInterval(overlayTimer);
					overlayTimer = null;
				}
				overlayActivo = true;
				$('.factura-carga-bloqueable').filter('button, .btn, input[type="submit"], input[type="button"]').prop('disabled', false);
				mostrarOverlay(true);
				mostrarPanelResultado(opciones);
			},
		};

		$(document).on('click', '#factura-procesando-resultado-cerrar', function () {
			cerrarResultadoFactura();
		});

		window.addEventListener('pageshow', function () {
			if (window.FacturaProcesoOverlay) {
				window.FacturaProcesoOverlay.detener();
			}
		});
	})();

	function esProcesoNotaDeCreditoFactura() {
		var form = document.getElementById('formgeneral');
		return !!(form && form.getAttribute('data-factura-proceso') === 'nc');
	}

	function iniciarOverlayProcesoFactura() {
		if (window.FacturaProcesoOverlay) {
			window.FacturaProcesoOverlay.iniciar(esProcesoNotaDeCreditoFactura());
		}
	}

	function extraerFacturaRespuestaMostrador(item) {
		if (!item || typeof item !== 'object') {
			return '';
		}
		if (item.factura) {
			return String(item.factura);
		}
		if (item.codigo) {
			return String(item.codigo);
		}
		return '';
	}

	function mensajeErrorAjaxFacturaMostrador(xhr) {
		if (xhr && xhr.responseJSON) {
			var data = xhr.responseJSON;
			if (Array.isArray(data) && data[0] && data[0].error) {
				return String(data[0].error);
			}
			if (data.error) {
				return String(data.error);
			}
			if (data.message) {
				return String(data.message);
			}
			if (data.mensaje) {
				return String(data.mensaje);
			}
		}
		if (xhr && xhr.responseText && xhr.responseText.indexOf('<') < 0) {
			return xhr.responseText.substring(0, 500);
		}
		return 'No se pudo generar el comprobante' + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ').' : '.');
	}

	function analizarResultadoFacturaMostrador(data) {
		var items = Array.isArray(data) ? data : [data];
		var comprobantes = [];
		var errores = [];
		var redirect = '';
		var impresionUrl = '';
		var avisoCobranza = '';
		var i;
		for (i = 0; i < items.length; i++) {
			var item = items[i];
			if (item == null || typeof item !== 'object') {
				errores.push('Respuesta inválida del servidor.');
				continue;
			}
			if (item.redirect) {
				redirect = String(item.redirect);
			}
			if (item.impresion_url) {
				impresionUrl = String(item.impresion_url).trim();
			}
			if (item.aviso_cobranza) {
				var avisoItem = String(item.aviso_cobranza).trim();
				if (avisoItem) {
					avisoCobranza = avisoCobranza ? (avisoCobranza + ' ' + avisoItem) : avisoItem;
				}
			}
			var errorItem = item.error ? String(item.error).trim() : '';
			var factura = extraerFacturaRespuestaMostrador(item);
			if (errorItem) {
				errores.push(errorItem);
				if (factura) {
					comprobantes.push({ codigo: factura, ok: false, detalle: errorItem });
				}
				continue;
			}
			if (factura) {
				comprobantes.push({ codigo: factura, ok: true, detalle: item.aviso_caea ? String(item.aviso_caea) : null });
			}
		}

		var facturasOk = comprobantes.filter(function (c) { return c.ok; });
		var exito = facturasOk.length > 0 && errores.length === 0;
		var esNc = esProcesoNotaDeCreditoFactura();
		var tituloOk = esNc ? 'Nota de crédito generada' : 'Comprobante generado';
		var tituloError = esNc ? 'Error al generar la nota de crédito' : 'Error al generar el comprobante';
		var cobranzaIncompleta = exito && avisoCobranza !== '';

		return {
			exito: exito,
			tipo: cobranzaIncompleta ? 'parcial' : (exito ? 'ok' : 'error'),
			titulo: cobranzaIncompleta ? 'Factura generada, cobranza no registrada' : (exito ? tituloOk : tituloError),
			subtitulo: cobranzaIncompleta
				? avisoCobranza
				: (exito
					? (esNc
						? 'La nota de crédito quedó registrada correctamente.'
						: 'El comprobante quedó registrado correctamente.')
					: (errores.length === 1 ? errores[0] : 'Revise los detalles a continuación.')),
			facturas: comprobantes,
			errores: exito ? [] : errores,
			redirect: redirect,
			impresionUrl: impresionUrl,
			avisoCobranza: avisoCobranza,
		};
	}

	function pathRetornoOrigenFactura() {
		var form = document.getElementById('formgeneral');
		var redirect = form ? String(form.getAttribute('data-factura-redirect') || '').trim() : '';
		if (redirect) {
			try {
				var parsed = new URL(redirect, window.location.origin);
				return parsed.pathname + parsed.search;
			} catch (e) {
				if (redirect.indexOf('/') === 0) {
					return redirect;
				}
			}
		}
		try {
			return window.location.pathname + window.location.search;
		} catch (e2) {
			return '';
		}
	}

	function urlImpresionConRetornoFactura(url) {
		var path = pathRetornoOrigenFactura();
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

	function mostrarResultadoFacturaMostrador(resumen) {
		if (resumen.exito && resumen.impresionUrl && !resumen.avisoCobranza) {
			if (window.FacturaProcesoOverlay && typeof window.FacturaProcesoOverlay.mostrarResultado === 'function') {
				window.FacturaProcesoOverlay.mostrarResultado({
					tipo: 'ok',
					titulo: resumen.titulo,
					subtitulo: 'Abriendo programa de impresión…',
					facturas: resumen.facturas,
					errores: [],
					boton: 'Imprimiendo…',
				});
			}
			window.location.href = urlImpresionConRetornoFactura(resumen.impresionUrl);
			return;
		}
		if (!window.FacturaProcesoOverlay || typeof window.FacturaProcesoOverlay.mostrarResultado !== 'function') {
			if (resumen.exito) {
				if (resumen.avisoCobranza) {
					alert(resumen.avisoCobranza);
				}
				window.location.href = resumen.redirect || (document.getElementById('formgeneral') || {}).getAttribute('data-factura-redirect') || window.location.href;
				return;
			}
			alert(resumen.subtitulo || 'No se pudo generar el comprobante.');
			return;
		}

		if (resumen.avisoCobranza) {
			$('#btn-guardar-factura-mostrador').prop('disabled', true);
			$('#formgeneral').find('.js-fm-cobranza-payload').remove();
		}

		window.FacturaProcesoOverlay.mostrarResultado({
			tipo: resumen.tipo,
			titulo: resumen.titulo,
			subtitulo: resumen.subtitulo,
			facturas: resumen.facturas,
			errores: resumen.errores,
			boton: resumen.avisoCobranza ? 'Imprimir factura' : (resumen.exito ? 'Continuar' : 'Cerrar'),
			onCerrar: function () {
				if (!resumen.exito) {
					return;
				}
				if (resumen.impresionUrl) {
					window.location.href = urlImpresionConRetornoFactura(resumen.impresionUrl);
					return;
				}
				var destino = resumen.redirect
					|| (document.getElementById('formgeneral') || {}).getAttribute('data-factura-redirect')
					|| '';
				if (destino) {
					window.location.href = destino;
					return;
				}
				window.location.reload();
			},
		});
	}

	function mensajeFaltaPuntoVentaFactura() {
		if (esProcesoNotaDeCreditoFactura()) {
			return 'No bajó el punto de venta de la factura original. Elegí un punto de venta antes de generar la nota de crédito.';
		}
		return 'Debe elegir un punto de venta.';
	}

	function codigoDocumentoCircuitoFactura() {
		return String(
			window.facturacionCodigoDocumento
			|| $('#codigofactura').val()
			|| $('#codigo').val()
			|| ''
		);
	}

	function procesoFacturaUsaPuntoVentaOrigen() {
		var proceso = ($('#formgeneral').attr('data-factura-proceso') || '');
		return proceso === 'nc' || proceso === 'nd';
	}

	function asegurarPuntoVentaOrigenFactura() {
		if (!procesoFacturaUsaPuntoVentaOrigen()) {
			return $('#puntoventa_id').val() || '';
		}
		var actual = String($('#puntoventa_id').val() || '');
		var def = String($('#puntoventadefault_id').val() || '');
		var id = actual || def;
		if (!id) {
			return '';
		}
		var $opt = $('#puntoventa_id option[value="' + id + '"]');
		if ($opt.length) {
			$opt.prop('disabled', false).show();
			$('#puntoventa_id').val(id).trigger('change.select2');
		}
		return String($('#puntoventa_id').val() || id);
	}

	function anularEmisionConfirmadaCobranza() {
		if (window.FacturaCobranzaContado && typeof window.FacturaCobranzaContado.anularEmisionConfirmada === 'function') {
			window.FacturaCobranzaContado.anularEmisionConfirmada();
		}
	}

	function enviarComprobanteFacturaMostradorAjax() {
		var form = document.getElementById('formgeneral');
		if (!form) {
			anularEmisionConfirmadaCobranza();
			return;
		}

		var puntoventaId = asegurarPuntoVentaOrigenFactura();
		if (!puntoventaId) {
			var msgPv = mensajeFaltaPuntoVentaFactura();
			anularEmisionConfirmadaCobranza();
			mostrarResultadoFacturaMostrador({
				exito: false,
				tipo: 'error',
				titulo: esProcesoNotaDeCreditoFactura() ? 'Error al generar la nota de crédito' : 'Error al generar el comprobante',
				subtitulo: msgPv,
				facturas: [],
				errores: [msgPv],
				redirect: '',
			});
			return;
		}

		if (typeof window.validarFceNcMostradorAntesSubmit === 'function'
			&& window.validarFceNcMostradorAntesSubmit() === false) {
			anularEmisionConfirmadaCobranza();
			if (window.FacturaProcesoOverlay) {
				window.FacturaProcesoOverlay.detener();
			}
			return;
		}

		if (typeof window.ncDevolucionValidarSubmit === 'function'
			&& window.ncDevolucionValidarSubmit() === false) {
			anularEmisionConfirmadaCobranza();
			if (window.FacturaProcesoOverlay) {
				window.FacturaProcesoOverlay.detener();
			}
			return;
		}

		if (typeof window.ncSinFacturaValidarSubmit === 'function'
			&& window.ncSinFacturaValidarSubmit() === false) {
			anularEmisionConfirmadaCobranza();
			if (window.FacturaProcesoOverlay) {
				window.FacturaProcesoOverlay.detener();
			}
			return;
		}

		if (typeof window.stockLoteValidarSubmit === 'function'
			&& window.stockLoteValidarSubmit() === false) {
			anularEmisionConfirmadaCobranza();
			if (window.FacturaProcesoOverlay) {
				window.FacturaProcesoOverlay.detener();
			}
			return;
		}

		// Cobranza al contado: «Continuar a cobranza» abre el modal.
		// El POST sale solo si el usuario confirmó «Facturar y cobrar».
		var cobranzaConfirmada = typeof window.FacturaCobranzaContado !== 'undefined'
			&& typeof window.FacturaCobranzaContado.consumirEmisionConfirmada === 'function'
			&& window.FacturaCobranzaContado.consumirEmisionConfirmada();
		if (!cobranzaConfirmada
			&& typeof window.FacturaCobranzaContado !== 'undefined'
			&& typeof window.FacturaCobranzaContado.antesDeEmitir === 'function'
			&& window.FacturaCobranzaContado.antesDeEmitir() === false) {
			return;
		}

		// El padrón ARCA se valida solo en validarSubmitFacturaConOverlay / onsubmit.
		// Revalidarlo acá reentraba con trigger('submit') y tras un error ARCA
		// el Grabar quedaba sin respuesta (overlay/huérfano o bucle de submit).

		iniciarOverlayProcesoFactura();

		var fd = new FormData(form);
		if (puntoventaId && !fd.get('puntoventa_id')) {
			fd.set('puntoventa_id', puntoventaId);
		}
		fd.append('ajax_overlay', '1');
		var retornoFactura = pathRetornoOrigenFactura();
		if (retornoFactura && !fd.has('retorno_index')) {
			fd.append('retorno_index', retornoFactura);
		}

		$.ajax({
			url: form.getAttribute('action'),
			method: (form.getAttribute('method') || 'POST').toUpperCase() === 'GET' ? 'GET' : 'POST',
			data: fd,
			processData: false,
			contentType: false,
			dataType: 'json',
			headers: {
				'Accept': 'application/json',
				'X-Requested-With': 'XMLHttpRequest',
			},
			timeout: 180000,
		})
			.done(function (data) {
				mostrarResultadoFacturaMostrador(analizarResultadoFacturaMostrador(data));
			})
			.fail(function (xhr) {
				var resumen;
				if (xhr && xhr.responseJSON) {
					resumen = analizarResultadoFacturaMostrador(xhr.responseJSON);
					if (!resumen.errores.length) {
						resumen.errores = [mensajeErrorAjaxFacturaMostrador(xhr)];
						resumen.subtitulo = resumen.errores[0];
					}
					resumen.exito = false;
					resumen.tipo = 'error';
				} else {
					var msg = mensajeErrorAjaxFacturaMostrador(xhr);
					resumen = {
						exito: false,
						tipo: 'error',
						titulo: esProcesoNotaDeCreditoFactura() ? 'Error al generar la nota de crédito' : 'Error al generar el comprobante',
						subtitulo: msg,
						facturas: [],
						errores: [msg],
						redirect: '',
					};
				}
				mostrarResultadoFacturaMostrador(resumen);
			});
	}

	function bultosFacturaFerliOk() {
		var $bultos = $('#cantidadbulto');
		if (!$bultos.length || $bultos.attr('type') === 'hidden') {
			return true;
		}
		if ($('#formgeneral').attr('data-factura-proceso') !== 'factura') {
			return true;
		}
		var cantidadbulto = typeof normalizarCantidadBulto === 'function'
			? normalizarCantidadBulto($bultos.val())
			: (parseInt($bultos.val(), 10) || 0);
		if (cantidadbulto < 1 || cantidadbulto > 999999) {
			alert('No permite facturar sin cargar bultos');
			$bultos.trigger('focus');
			return false;
		}
		$bultos.val(cantidadbulto);
		var pvRemito = parseInt($('#puntoventaremito_id').val() || '0', 10) || 0;
		if (!(pvRemito > 0)) {
			alert('Elegí el punto de venta de remito.');
			$('#puntoventaremito_id').trigger('focus');
			return false;
		}
		return true;
	}

	function exportacionFacturaMostradorOk() {
		var exportVisible = $('#datos_exportacion').is(':visible') || $('#div_incoterm').is(':visible');
		if (!exportVisible) {
			return true;
		}
		var incotermId = String($('#incoterm_id').val() || '').trim();
		var formapagoId = String($('#formapago_id').val() || '').trim();
		if (!incotermId) {
			alert('Factura de exportación: indique Incoterms (FOB, CIF, EXW, etc.).');
			$('#incoterm_id').trigger('focus');
			return false;
		}
		if (!formapagoId) {
			alert('Factura de exportación: indique la forma de pago.');
			$('#formapago_id').trigger('focus');
			return false;
		}
		return true;
	}

	// El Bierzo (data-obligatorio=1): sin reparto no se emite ni se abre la cobranza.
	function repartoFacturaOk() {
		var $reparto = $('#transporte_id');
		if (String($reparto.attr('data-obligatorio') || '0') !== '1') {
			return true;
		}
		if ((parseInt($reparto.val() || '0', 10) || 0) > 0) {
			return true;
		}
		alert('Debe indicar el reparto antes de generar el comprobante.');
		$('#botonform1').trigger('click');
		$('#codigotransporte').trigger('focus');
		return false;
	}

	window.validarSubmitFacturaConOverlay = function (event) {
		if (event && typeof event.preventDefault === 'function') {
			event.preventDefault();
		}
		if (!repartoFacturaOk()) {
			return false;
		}
		if (!bultosFacturaFerliOk()) {
			return false;
		}
		if (!exportacionFacturaMostradorOk()) {
			return false;
		}
		if (typeof window.validarMotivoNcFabricaAntesSubmit === 'function'
			&& window.validarMotivoNcFabricaAntesSubmit() === false) {
			return false;
		}
		// false = bloqueado o re-disparo async con omitir; no detener overlay acá
		// (el re-disparo anidado puede estar iniciando el AJAX en el mismo tick).
		if (typeof validarPadronOperacionAntesSubmitForm === 'function'
			&& validarPadronOperacionAntesSubmitForm(event) === false) {
			return false;
		}
		enviarComprobanteFacturaMostradorAjax();
		return false;
	};

	window.enviarComprobanteFacturaMostradorAjax = enviarComprobanteFacturaMostradorAjax;

	function guardarPreferenciasFactura() {
		if (window.PreferenciasFacturacionUsuario) {
			window.PreferenciasFacturacionUsuario.guardar();
			return;
		}
		if (!window.FACTURA_URLS || !window.FACTURA_URLS.preferencias) {
			return;
		}
		$.post(window.FACTURA_URLS.preferencias, {
			_token: $('meta[name="csrf-token"]').attr('content'),
			tipotransaccion_id: $('#tipotransaccion_id').val() || '',
			puntoventa_id: $('#puntoventa_id').val() || '',
			puntoventaremito_id: $('#puntoventaremito_id').val() || ''
		});
	}

	// Realiza submit
    function subm()
	{
		if (typeof window.formularioVentasBloqueadoPorPadron === 'function' && window.formularioVentasBloqueadoPorPadron()) {
			if (typeof window.notificarBloqueoPadronCliente === 'function') {
				window.notificarBloqueoPadronCliente('Problemas en ARCA: no puede guardar la factura con este cliente.');
			} else {
				alert('Problemas en ARCA: no puede guardar la factura con este cliente.');
			}
			return;
		}

		if (typeof window.clienteEsDespacho === 'function' && window.clienteEsDespacho($('#cliente_id').val())) {
			alert(typeof window.mensajeClienteDespachoNoFacturable === 'function'
				? window.mensajeClienteDespachoNoFacturable()
				: 'El cliente DESPACHO no se factura. Use Transferir al despacho.');
			return;
		}

		var esNc = (typeof facturaTipoEsNotaCreditoMostrador === 'function' && facturaTipoEsNotaCreditoMostrador());
		if (!esNc && window.clientePoliticaComercial && !window.clientePoliticaComercial.permiteOperacion('factura')) {
			alert(window.clientePoliticaComercial.mensaje('factura'));
			return;
		}

        var tipotransaccion_id = $("#tipotransaccion_id").val();
		var puntoventa_id = asegurarPuntoVentaOrigenFactura();

        if (tipotransaccion_id == '')
        {
            alert('Debe elegir un tipo de transacción');
            return;
        }

		if (puntoventa_id == '' || puntoventa_id == null)
		{
			alert(mensajeFaltaPuntoVentaFactura());
			return;
		}

		if (typeof window.validarMotivoNcFabricaAntesSubmit === 'function'
			&& window.validarMotivoNcFabricaAntesSubmit() === false) {
			return;
		}

		if (window.FL_FACTURA_LAYOUT_PEDIDO && typeof sincronizarCantidadesItemsFactura === 'function') {
			sincronizarCantidadesItemsFactura();
		}

		if (typeof window.validarFceNcMostradorAntesSubmit === 'function'
			&& window.validarFceNcMostradorAntesSubmit() === false) {
			return;
		}

		if (typeof window.ncDevolucionValidarSubmit === 'function'
			&& window.ncDevolucionValidarSubmit() === false) {
			return;
		}

		if (typeof window.ncSinFacturaValidarSubmit === 'function'
			&& window.ncSinFacturaValidarSubmit() === false) {
			return;
		}

		if (typeof window.stockLoteValidarSubmit === 'function'
			&& window.stockLoteValidarSubmit() === false) {
			return;
		}

        // Controla datos correctos
		var item = 0;
		var flError = false;
		var filasSinLista = [];
		var selectorRenglones = window.FL_FACTURA_LAYOUT_PEDIDO
			? '#tbody-tabla tr.item-pedido'
			: '#tbody-tabla tr.item-factura, #tbody-tabla tr.item-pedido';

		$(selectorRenglones).each(function(index) {
			item = item + 1;
			var $tr = $(this);
			if ($tr.hasClass('nc-linea-excluida')) {
				return;
			}
			var articulo_id = $tr.find('.articulo_id').val();
			var codigo = $tr.find('.codigoarticulo').val();
			var conceptoVentaId = $tr.find('.concepto_venta_id').val();
			var conceptoCabecera = $('#concepto_venta_comprobante_id').val();
			var exigeConcepto = typeof window.facturaConceptoObligatorioSinArticulo === 'function'
				&& window.facturaConceptoObligatorioSinArticulo();

			if (!articulo_id && exigeConcepto && !conceptoVentaId && !conceptoCabecera)
			{
				alert('El concepto es obligatorio en el ítem ' + item + ' porque no tiene artículo (WSMTXCA).');
				flError = true;
				return false;
			}

			var descTexto = $.trim($tr.find('.descripcionarticulo').val() || '');
			if (!articulo_id && !codigo && !conceptoVentaId && !conceptoCabecera && descTexto === '')
			{
				alert('Código de artículo nulo en ítem ' + item);
				flError = true;
				return false;
			}

			if (!articulo_id && typeof window.facturaLineaPideIva === 'function' && window.facturaLineaPideIva($tr, true)) {
				var ivaLinea = $.trim($tr.find('.factura-iva-linea').val() || '');
				if (ivaLinea === '') {
					alert('Indicá la alícuota de IVA del ítem ' + item + ' (Exento, 10,5% o 21%).');
					$tr.find('.factura-iva-linea').addClass('is-invalid').trigger('focus');
					flError = true;
					return false;
				}
			}

			var cantidad = $tr.find('.cantidad').val();
			if (window.FL_FACTURA_LAYOUT_PEDIDO) {
				cantidad = $tr.find('.kilo').val();
			}

			if (cantidad == null || cantidad === '')
			{
				alert('Cantidad nula en ítem ' + item);
				flError = true;
				return false;
			}

			var listaprecioId = $tr.find('.listaprecio_id').val();
			if (articulo_id && typeof window.listaprecioIdEsValidoLineaVentas === 'function'
				&& !window.listaprecioIdEsValidoLineaVentas(listaprecioId)) {
				filasSinLista.push({ $tr: $tr, item: item, codigo: codigo });
			}
		});

		if (flError) {
			return;
		}

		if (filasSinLista.length && typeof window.resolverListaprecioLineaVentas === 'function') {
			var busquedas = $.map(filasSinLista, function (fila) {
				return window.resolverListaprecioLineaVentas(fila.$tr);
			});
			$.when.apply($, busquedas).always(function () {
				var pendiente = null;
				$.each(filasSinLista, function (_, fila) {
					if (pendiente) {
						return;
					}
					if (!window.listaprecioIdEsValidoLineaVentas(fila.$tr.find('.listaprecio_id').val())) {
						pendiente = fila;
					}
				});
				if (pendiente) {
					alert(window.mensajeErrorListaprecioArticuloVentas(pendiente.codigo, pendiente.item));
					return;
				}
				continuarSubmitFactura();
			});
			return;
		}

		if (filasSinLista.length) {
			alert(window.mensajeErrorListaprecioArticuloVentas(filasSinLista[0].codigo, filasSinLista[0].item));
			return;
		}

		continuarSubmitFactura();
	}

	function continuarSubmitFactura() {
		var form = document.getElementById('formgeneral');
		if (form) {
			$(form).trigger('submit');
		}
	}

	window.subm = subm;

	function completarCliente_Entrega(cliente_id){
        var loc_id;
		var lugarentrega = $("#lugarentrega").val();

        $.get(carpetaBase+'/ventas/leercliente_entrega/'+cliente_id, function(data){
            var entr = $.map(data, function(value, index){
                return [value];
            });
            $("#cliente_entrega_id").empty();
            $("#cliente_entrega_id").append('<option value=""></option>');
            fl_tiene_entrega = false;
            $.each(entr, function(index,value){
				if (value.nombre != lugarentrega)
				{
                	$("#cliente_entrega_id").append('<option value="'+value.id+'">'+value.nombre+'</option>');
				}
				else
				{
                	$("#cliente_entrega_id").append('<option value="'+value.id+'" selected>'+value.nombre+'</option>');
				}
                fl_tiene_entrega = true;
            });
            if (fl_tiene_entrega)
            {
              $("#divcodigoentrega").show();
              $("#divlugar").hide();
            }
            else
            {
              $("#divcodigoentrega").hide();
              $("#divlugar").show();
            }
        });
        setTimeout(() => {
        }, 3000);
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

	function aplicarVendedorDesdeCliente(data) {
		var $sel = $('#vendedor_id');
		if (!$sel.length) {
			return;
		}
		var vendedorId = resolverVendedorIdCliente(data);
		if (!vendedorId) {
			return;
		}
		var nombre = (data.vendedores && data.vendedores.nombre)
			? data.vendedores.nombre
			: ('Vendedor ' + vendedorId);
		var codigo = (data.vendedores && data.vendedores.codigo)
			? data.vendedores.codigo
			: '';
		if ($sel.is('select')) {
			if (!$sel.find('option[value="' + vendedorId + '"]').length) {
				$sel.append($('<option></option>').attr('value', vendedorId).text(nombre));
			}
			$sel.val(vendedorId);
			return;
		}
		$sel.val(vendedorId);
		$('#codigovendedor').val(codigo);
		$('#nombrevendedor').val(nombre);
		if (typeof actualizarLinkEditarVendedor === 'function') {
			actualizarLinkEditarVendedor($('.tm-vendedor-campo').first(), vendedorId);
		}
	}

	window.aplicarVendedorDesdeCliente = aplicarVendedorDesdeCliente;

	function actualizarLinkEditarClienteFactura(clienteId) {
		var $link = $('#link-editar-cliente-factura');
		if (!$link.length) {
			return;
		}
		var id = parseInt(clienteId, 10) || 0;
		if (id > 0) {
			$link.attr('href', carpetaBase + '/ventas/cliente/' + id + '/editar?origen=modal_consulta&vista=consulta').removeClass('d-none');
		} else {
			$link.attr('href', '#').addClass('d-none');
		}
	}

   	function asignaDatosCliente(cliente_id, flCambioCliente){
		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}
		actualizarLinkEditarClienteFactura(cliente_id);

        $.get(carpetaBase+'/ventas/leercliente/'+cliente_id, function(data){
            const transporte_id = (data.transporte_id == null || parseInt(data.transporte_id, 10) <= 0)
				? ''
				: data.transporte_id;
            const condicionventa_id = data.condicionventa_id;
            const descuento = data.descuento;
			const tiposuspension_id = data.tiposuspension_id;
			const transporteCliente = data.transportes || null;
			const codigotransporte = transporteCliente && transporteCliente.codigo ? transporteCliente.codigo : '';
			const nombretransporte = transporteCliente && transporteCliente.nombre ? transporteCliente.nombre : '';

			if (flCambioCliente)
			{
				if (typeof window.facturaLimpiarOtsPedido === 'function') {
					window.facturaLimpiarOtsPedido();
				}
				if (typeof window.facturaLimpiarPickingsPedido === 'function') {
					window.facturaLimpiarPickingsPedido();
				}
				aplicarVendedorDesdeCliente(data);
				$('#transporte_id').val(transporte_id);
				if ($('#codigotransporte').length) {
					$('#codigotransporte').val(codigotransporte);
					$('#nombretransporte').val(nombretransporte);
				}
				$('#condicionventa_id').val(condicionventa_id);
				if (condicionventa_id && typeof window.aplicarCondicionventaCampos === 'function') {
					$.get(carpetaBase + '/ventas/condicionventa/leer/' + condicionventa_id)
						.done(function (cv) {
							if (cv && cv.id) {
								window.aplicarCondicionventaCampos(cv.id, cv.codigo || '', cv.nombre || '', !!cv.abre_cobranza);
							}
						});
				} else if (!condicionventa_id && typeof window.aplicarCondicionventaCampos === 'function') {
					window.aplicarCondicionventaCampos('', '', '', false);
				}
				$('#descuentopie').val(descuento);
				espejarDescuentoPieDesde('arriba');
				descuentoCliente = $('#descuentopie').val();
				if (facturaTieneRenglonCalculable()) {
					calculaFactura();
				}
				if (typeof window.actualizarAvisoDepositoFacturacion === 'function') {
					window.actualizarAvisoDepositoFacturacion(transporte_id, { sincronizarCampo: true });
				}
			}
			$('#tiposuspension_id').val(tiposuspension_id);
			if (data.politica_comercial && window.clientePoliticaComercial) {
				window.clientePoliticaComercial.setActual(data.politica_comercial);
			}
			var letraCli = data.letra || (data.condicionivas && data.condicionivas.letra) || '';
			window.facturacionLetraCliente = String(letraCli || '').toUpperCase();
			if ($('#letra_cliente_factura').length) {
				$('#letra_cliente_factura').val(window.facturacionLetraCliente);
			}
			if (window.FacturacionCircuitoAfip && (flCambioCliente || procesoFacturaUsaPuntoVentaOrigen())) {
				window.FacturacionCircuitoAfip.aplicar(
					$('#tipotransaccion_id'),
					$('#puntoventa_id'),
					{
						letraCliente: window.facturacionLetraCliente,
						codigoDocumento: codigoDocumentoCircuitoFactura(),
						ignorarTipoActual: true,
						exigirEleccionPv: true,
						preferPvId: $('#puntoventadefault_id').val(),
						preferTipoId: $('#tipotransacciondefault_id').val()
					}
				);
				asegurarPuntoVentaOrigenFactura();
			}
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
		modulo_actual = 1;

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
		
		medidas_txt = medidas_txt + "<th><input name='"+nombre+"[]' "+cantidadmodal_txt+" class='"+nombre+"' style='width:30px;' type='text' value='"+Math.abs(Pcant)+"'></input></th>";

    	precios_txt = precios_txt + "<th><input name='preciosportalles[]' class='preciosportalles' type='hidden' value='"+Pprec+"'></input></th>";
    	tallesid_txt = tallesid_txt + "<th><input name='tallesid[]' class='tallesid' type='hidden' value='"+Ptalle_id+"'></input></th>";
		cantidadmodal_txt = "";
	}

	/** Precio por talle/combinación para el modal de medidas (no confundir con window.asignaPrecio). */
	function asignaPrecioPorTalles(Particulo_id, Ptalle_id, Pcombinacion_id)
	{
		var url = carpetaBase+'/stock/asignaprecio/'+Particulo_id+'/'+Ptalle_id;
		if (Pcombinacion_id) {
			url += '/' + Pcombinacion_id;
		}
        $.get(url, function(data){
           	var prec = $.map(data, function(value, index){
               	return [value];
           	});
			dpr=[];
			dlp=[];
			dii=[];
			dmo=[];
           	$.each(prec, function(index,value){
				dpr.push(value.precio);
				dlp.push(value.listaprecio_id);
				dii.push(value.incluyeimpuesto);
				dmo.push(value.moneda_id);
			});
		});
        setTimeout(() => {
			return(precio);
        }, 300);
	}

	/**
	 * Al elegir artículo (consulta.js / SKU): trae precio + lista + incluyeimpuesto
	 * del cliente. En Bierzo lo redefine crear-bierzo-items.js; en Ferli hace falta
	 * acá — si no, se usaba asignaPrecioPorTalles con firma incorrecta y el flag
	 * quedaba mal (÷1.21 sobre listas netas, ej. pares sueltos).
	 */
	if (!window.FL_FACTURA_LAYOUT_PEDIDO) {
		window.asignaPrecio = function (ptr, Particulo_id, Ptalle_id) {
			var esNc = $('#formgeneral').attr('data-factura-proceso') === 'nc';
			if (esNc && !window.facturaPuedeModificarPrecioNc) {
				return;
			}
			var $tr = $(ptr).closest('tr');
			if (!$tr.length) {
				return;
			}
			var cliente_id = $('#cliente_id').val();
			var codigoCliente = ($('#codigocliente').val() || '').toString().trim();
			var articulo_id = $tr.find('.articulo_id').val() || Particulo_id;
			if ((!codigoCliente && !cliente_id) || !articulo_id) {
				return;
			}
			if (typeof window.facturaLineaOrigenPedidoOt === 'function' && window.facturaLineaOrigenPedidoOt($tr)) {
				return;
			}
			var claveCliente = codigoCliente || cliente_id;
			$.get(carpetaBase + '/stock/asignapreciocliente/' + articulo_id + '/' + encodeURIComponent(claveCliente), function (data) {
				var precio;
				var listaprecio_id;
				var incluyeimpuesto;
				var moneda_id;
				$.each(data || [], function (_, value) {
					precio = parseFloat(value.precio);
					listaprecio_id = value.listaprecio_id;
					incluyeimpuesto = value.incluyeimpuesto;
					moneda_id = value.moneda_id;
				});
				if (typeof window.listaprecioIdEsValidoLineaVentas === 'function'
					&& !window.listaprecioIdEsValidoLineaVentas(listaprecio_id)) {
					var skuPrecio = ($tr.find('.codigoarticulo, .codigoarticulolocal').first().val() || '').trim();
					if (typeof window.limpiarLineaArticuloSinListaprecio === 'function') {
						window.limpiarLineaArticuloSinListaprecio($tr, skuPrecio);
					}
					return;
				}
				var $precio = $tr.find('.precio');
				if (!isNaN(precio)) {
					$precio.val(typeof redondearDecimales === 'function' ? redondearDecimales(precio, 2) : precio);
				}
				$tr.find('.listaprecio_id').val(listaprecio_id);
				$tr.find('.incluyeimpuesto').val(incluyeimpuesto);
				if (moneda_id) {
					$tr.find('.moneda_id').val(moneda_id);
				}
				if (typeof window.facturaSincronizarPrecioConcepto === 'function') {
					window.facturaSincronizarPrecioConcepto(false);
				}
				if (typeof calculaFactura === 'function') {
					calculaFactura();
				}
			});
		};
	}

    $(function () {
		var articulo_id;
		var combinacion_id;
		var modulo_id;

		// Completa combinaciones y modulos al abrir pedido
		$("#tbody-tabla .articulo").each(function(index) {
			var articulo = $(this);
			var combinacion = $(this).parents("tr").find(".combinacion").val();
			var combinacion_id = $(this).parents("tr").find(".combinacion_id_previa").val();
			var modulo_id = $(this).parents("tr").find(".modulo_id_previa").val();

        	completarCombinaciones(articulo, combinacion_id, true);
        	completarModulos(articulo, modulo_id);
		});

		flCrear = document.getElementById("crear");
		flModificaAsiento = false;

		// Completa actividad
		let actividad_arca_id = $("#actividad_arcadefault_id").val();

		if (actividad_arca_id > 0)
		{
			$("#actividad_arca_id").val(actividad_arca_id);

			$('#actividad_arca_id').attr('readonly', true);
		}
		else
			$('#actividad_arca_id').attr('readonly', false);

		// Marca items como facturados, completa combinaciones y modulos al abrir pedido
		activa_eventos(true);
		TotalCantidadFactura();

		// activa variables para facturar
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
	
		// Arma todos los puntos de venta. El circuito muestra u oculta los de exportación (00102 Tierra del Fuego, etc.).
		selectPuntoVenta.empty();
		selectPuntoVenta.append('<option value="">-- Seleccionar punto de venta --</option>');
		if (!window.facturacionCodigoDocumento) {
			window.facturacionCodigoDocumento = codigoDocumentoCircuitoFactura();
		}
		if (!window.facturacionLetraCliente) {
			window.facturacionLetraCliente = String($('#letra_cliente_factura').val() || '').toUpperCase();
		}
		var ctxCircuitoFac = {
			letraCliente: ($('#letra_cliente_factura').val() || window.facturacionLetraCliente || ''),
			codigoDocumento: codigoDocumentoCircuitoFactura(),
			preferPvId: puntoVentaDefault,
			exigirEleccionPv: true
		};
		var puntoventasOrdenados = (sel_puntoventa || []).slice().sort(function (a, b) {
			return String(a.codigo || '').localeCompare(String(b.codigo || ''));
		});
		$.each(puntoventasOrdenados, function(obj, item) {
			op = window.PreferenciasFacturacionUsuario.opcionSelected(puntoVentaDefault, item.id);
			var attrsP = window.FacturacionCircuitoAfip
				? window.FacturacionCircuitoAfip.attrsPvOption(item)
				: '';
			selectPuntoVenta.append('<option value="' + item.id + '"' + attrsP + op + '>' + item.codigo + '-' + item.nombre + '</option>');
		});
		if (window.FacturacionCircuitoAfip) {
			window.FacturacionCircuitoAfip.aplicar($('#tipotransaccion_id'), selectPuntoVenta, ctxCircuitoFac);
		}

		var esNcFactura = $('#formgeneral').attr('data-factura-proceso') === 'nc';
		var esNdFactura = $('#formgeneral').attr('data-factura-proceso') === 'nd';
		var esNcNdFactura = esNcFactura || esNdFactura;
		if (esNcNdFactura && puntoVentaDefault && !selectPuntoVenta.find('option[value="' + puntoVentaDefault + '"]').length) {
			$.each(sel_puntoventa, function (_, item) {
				if (String(item.id) !== String(puntoVentaDefault)) {
					return;
				}
				var attrsOrigen = window.FacturacionCircuitoAfip
					? window.FacturacionCircuitoAfip.attrsPvOption(item)
					: '';
				selectPuntoVenta.append(
					'<option value="' + item.id + '"' + attrsOrigen + ' selected="selected">' +
					item.codigo + '-' + item.nombre + '</option>'
				);
			});
		}

		if (esNcNdFactura && puntoVentaDefault && selectPuntoVenta.find('option[value="' + puntoVentaDefault + '"]').length) {
			selectPuntoVenta.find('option[value="' + puntoVentaDefault + '"]').prop('disabled', false).show();
			selectPuntoVenta.val(String(puntoVentaDefault)).trigger('change.select2');
			leePuntoVenta(puntoVentaDefault);
			$.get(carpetaBase + '/ventas/leeunpuntoventa/' + puntoVentaDefault, function (data) {
				$('#actividad_arca_id').val(data.actividad_arca_id);
				$('#actividad_arca_id').attr('readonly', data.actividad_arca_id > 0);
				sincronizarEmpresaDesdePuntoVenta(data, true);
				if (typeof window.restaurarFocoInicialFacturaSiCorresponde === 'function') {
					window.restaurarFocoInicialFacturaSiCorresponde();
				}
			});
		} else if (!esNcNdFactura && puntoVentaDefault) {
			selectPuntoVenta.val(puntoVentaDefault);
			leePuntoVenta(puntoVentaDefault);
			$.get(carpetaBase + '/ventas/leeunpuntoventa/' + puntoVentaDefault, function (data) {
				$('#actividad_arca_id').val(data.actividad_arca_id);
				$('#actividad_arca_id').attr('readonly', data.actividad_arca_id > 0);
				sincronizarEmpresaDesdePuntoVenta(data, true);
				if (typeof window.restaurarFocoInicialFacturaSiCorresponde === 'function') {
					window.restaurarFocoInicialFacturaSiCorresponde();
				}
			});
		}

		// Arma select de puntos de venta del remito
		selectPuntoVentaRemito.empty();
		selectPuntoVentaRemito.append('<option value="">-- Seleccionar punto de venta --</option>');
		$.each(sel_puntoventaremito, function(obj, item) {
			op = window.PreferenciasFacturacionUsuario.opcionSelected(puntoVentaRemitoDefault, item.id);
			selectPuntoVentaRemito.append('<option value="' + item.id + '"'+op+'>' + item.codigo + '-' + item.nombre + '</option>');
		});

		// Arma select de incoterms
		if (document.querySelector('#datosfactura').dataset.incoterm !== '')
		{
			selectIncoterm.empty();
			selectIncoterm.append('<option value="">-- Seleccionar incoterm --</option>');
			$.each(sel_incoterm, function(obj, item) {
				selectIncoterm.append('<option value="' + item.id + '">' + (item.abreviatura ? (item.abreviatura + ' — ') : '') + item.nombre + '</option>');
			});
		}

		// Arma select de formas de pago
		if (document.querySelector('#datosfactura').dataset.formapago !== '')
		{
			selectFormapago.empty();
			selectFormapago.append('<option value="">-- Seleccionar forma de pago --</option>');
			$.each(sel_formapago, function(obj, item) {
				selectFormapago.append('<option value="' + item.id + '">' + item.nombre + '</option>');
			});
		}

		$('#puntoventa_id').on('change', function () {
			let puntoventa_id = $('#puntoventa_id').val();

			if (puntoventa_id) {
				leePuntoVenta(puntoventa_id);
			} else {
				$('#datos_exportacion, #div_formapago, #div_mercaderia, #div_incoterm, #div_leyendaexportacion').hide();
				if (!window.pedidoSinRemitoObligatorio) {
					$('#div_peso_neto_exportacion').hide();
				}
			}
			guardarPreferenciasFactura();
		});

		$('#tipotransaccion_id').on('change', function () {
			guardarPreferenciasFactura();
			if (typeof window.sincronizarConceptoVentaDesdeTipo === 'function') {
				window.sincronizarConceptoVentaDesdeTipo();
			}
			if (window.facturaCircuitoListo && window.FacturacionCircuitoAfip) {
				window.FacturacionCircuitoAfip.aplicar($('#tipotransaccion_id'), $('#puntoventa_id'), {
					letraCliente: ($('#letra_cliente_factura').val() || window.facturacionLetraCliente || ''),
					codigoDocumento: codigoDocumentoCircuitoFactura(),
					tipoAbreviatura: $(this).attr('data-abreviatura') || '',
					tipoCodigo: $(this).attr('data-codigo') || '',
					exigirEleccionPv: true,
					preferPvId: $('#puntoventadefault_id').val(),
					preferTipoId: $(this).val()
				});
				asegurarPuntoVentaOrigenFactura();
			}
		});
		$('#puntoventa_id').on('change.conceptoVentaMtxca', function () {
			if (typeof window.actualizarAvisoConceptoVentaFactura === 'function') {
				window.actualizarAvisoConceptoVentaFactura();
			}
		});
		var esAltaFactura = !$.trim($('#codigofactura').val() || '');
		if (esAltaFactura && typeof window.sincronizarConceptoVentaDesdeTipo === 'function') {
			window.sincronizarConceptoVentaDesdeTipo();
		} else if (typeof window.actualizarAvisoConceptoVentaFactura === 'function') {
			window.actualizarAvisoConceptoVentaFactura();
		}
		window.facturaCircuitoListo = true;

		$("#botonform1").click(function(e){
			if (e && typeof e.preventDefault === 'function') {
				e.preventDefault();
			}
			$(".form1").show();
			$(".formasientoexterno").hide();
			$("#botonform1").addClass("active");
			$("#botonform2").removeClass("active");
        });				
		$("#botonform2").click(function(e){
			if (e && typeof e.preventDefault === 'function') {
				e.preventDefault();
			}
			$(".form1").hide();
			$(".formasientoexterno").show();
			$("#botonform2").addClass("active");
			$("#botonform1").removeClass("active");
			if (window.facturaAsientoMostradorLineas && typeof window.facturaPintarAsientoMostrador === 'function') {
				window.facturaPintarAsientoMostrador(window.facturaAsientoMostradorLineas);
			}

			$("#titulo").html("");
			$("#titulo").html("<span class='fa fa-cash-register'></span> Principal");
        });		
	});

	function esTeclaF1Factura(e) {
		return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
	}

	$(document)
		.off('keydown.facturaF1Consulta', '.codigocliente, #codigocliente, .codigovendedor, #codigovendedor')
		.on('keydown.facturaF1Consulta', '.codigocliente, #codigocliente, .codigovendedor, #codigovendedor', function (e) {
			if (!esTeclaF1Factura(e)) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			var $campo = $(this);
			if ($campo.is('.codigocliente, #codigocliente')) {
				$campo.closest('.tm-cliente-campo, .form-group').find('.consultacliente').first().trigger('click');
				return;
			}
			$campo.closest('.tm-vendedor-campo, .form-group').find('.consultavendedor').first().trigger('click');
		});

	if (!window.__facturaF1ArticuloCapture) {
		window.__facturaF1ArticuloCapture = true;
		document.addEventListener('keydown', function (e) {
			if (!esTeclaF1Factura(e)) {
				return;
			}
			var target = e.target;
			if (!target || !target.classList || !target.classList.contains('codigoarticulo')) {
				return;
			}
			if (!target.closest || !target.closest('#itemspedido-table')) {
				return;
			}
			e.preventDefault();
			e.stopImmediatePropagation();
			var fila = target.closest('tr');
			var boton = fila ? fila.querySelector('.consultaarticulo') : null;
			if (boton) {
				boton.click();
			}
		}, true);
	}

	function facturaCampoNavegable(el) {
		if (!el || el.disabled || el.readOnly) {
			return false;
		}
		if (el.type === 'hidden' || el.type === 'checkbox' || el.type === 'button') {
			return false;
		}
		if (!el.matches || !el.matches('input, select, textarea')) {
			return false;
		}
		if (!el.offsetParent) {
			return false;
		}
		var estilo = window.getComputedStyle(el);
		if (!estilo || estilo.visibility === 'hidden' || estilo.display === 'none') {
			return false;
		}
		var celda = el.closest('td');
		if (celda) {
			var estiloCelda = window.getComputedStyle(celda);
			if (estiloCelda && (estiloCelda.display === 'none' || estiloCelda.visibility === 'hidden')) {
				return false;
			}
		}
		return true;
	}

	function facturaCamposNavegablesFila($tr) {
		return $tr.find('input, select, textarea').filter(function () {
			return facturaCampoNavegable(this);
		}).get();
	}

	window.facturaEliminarRenglonArticuloInexistente = function ($tr) {
		if (!$tr || !$tr.length) {
			return;
		}
		var $filas = $('#tbody-tabla tr.item-pedido');
		if ($filas.length <= 1) {
			$tr.find('.codigoarticulo').val('').trigger('focus');
			$tr.find('.articulo_id').val('');
			$tr.find('.descripcionarticulo').val('');
			return;
		}
		var $siguiente = $tr.nextAll('tr.item-pedido').first();
		var $previo = $tr.prevAll('tr.item-pedido').first();
		$tr.remove();
		if (typeof actualizaRenglones === 'function') {
			actualizaRenglones();
		}
		if (typeof calculaFactura === 'function') {
			calculaFactura();
		}
		if (typeof window.facturaActualizarColumnasGrilla === 'function') {
			window.facturaActualizarColumnasGrilla();
		}
		var $foco = $siguiente.length ? $siguiente : $previo;
		if ($foco.length) {
			$foco.find('.codigoarticulo').trigger('focus');
		}
	};

	window.facturaEnfocarSiguienteCampoFila = function (actual) {
		var el = actual && actual.jquery ? actual.get(0) : actual;
		var $tr = $(el).closest('#itemspedido-table tr.item-pedido');
		if (!$tr.length) {
			return;
		}
		var campos = facturaCamposNavegablesFila($tr);
		var indice = campos.indexOf(el);
		if (indice >= 0 && campos[indice + 1]) {
			campos[indice + 1].focus();
			if (campos[indice + 1].select) {
				campos[indice + 1].select();
			}
			return;
		}
		if (typeof agregaRenglon === 'function') {
			agregaRenglon();
		}
	};

	if (!window.FL_FACTURA_LAYOUT_PEDIDO && !window.__facturaEnterNavFerli) {
		window.__facturaEnterNavFerli = true;
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Enter' && e.which !== 13 && e.keyCode !== 13) {
				return;
			}
			var input = e.target;
			if (!input || !input.closest || !input.closest('#itemspedido-table tr.item-pedido')) {
				return;
			}
			if (input.closest('.modal')) {
				return;
			}
			if (!facturaCampoNavegable(input)) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			var $tr = $(input).closest('tr.item-pedido');
			if (input.classList.contains('codigoarticulo')) {
				var sku = (input.value || '').trim();
				if (!sku) {
					window.facturaEliminarRenglonArticuloInexistente($tr);
					return;
				}
				var artId = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
				var concId = parseInt($tr.find('.concepto_venta_id').val() || '0', 10) || 0;
				if (artId > 0 || concId > 0) {
					window.facturaEnfocarSiguienteCampoFila(input);
					return;
				}
				$(input).data('enter-borrar-si-falta', 1);
				$(input).trigger('change');
				return;
			}
			window.facturaEnfocarSiguienteCampoFila(input);
		}, true);
	}

	function sincronizarEmpresaDesdePuntoVenta(data, omitirLimpiarDeposito)
	{
		var $emp = $('#empresa_id');
		if (!$emp.length || !data) {
			return;
		}
		var nueva = String(data.empresa_id || '').trim();
		var actual = String($emp.val() || '').trim();
		if (nueva === actual) {
			return;
		}
		if (omitirLimpiarDeposito) {
			window._omitirLimpiarDepositoAlCambiarEmpresa = true;
		}
		$emp.val(nueva).trigger('change');
		window._omitirLimpiarDepositoAlCambiarEmpresa = false;
	}

	function leePuntoVenta(puntoventa_id)
	{
		var listarUri = carpetaBase+"/ventas/chequeapuntoventa/"+puntoventa_id;

		$.get(listarUri, function(data){
			
			if ((data.modofacturacion == 'E' || /^(wsfex_v1|wsfex|wsfexv1)$/i.test(String(data.webservice || '').trim())))
			{
				$('#datos_exportacion').show();
				$('#div_formapago').show();
				$('#div_mercaderia').show();
				$('#div_incoterm').show();
				$('#div_leyendaexportacion').show();
				// Anita b-fremito carga_pant4: peso neto (Interforming → comp_peso_neto)
				$('#div_peso_neto_exportacion').show();
			}
			else
			{
				$('#datos_exportacion').hide();
				$('#div_formapago').hide();
				$('#div_mercaderia').hide();
				$('#div_incoterm').hide();
				$('#div_leyendaexportacion').hide();
				if (!window.pedidoSinRemitoObligatorio) {
					$('#div_peso_neto_exportacion').hide();
				}
			}
			if (typeof window.restaurarFocoInicialFacturaSiCorresponde === 'function') {
				window.restaurarFocoInicialFacturaSiCorresponde();
			}
		});
	}

	function marcaItemFacturado()
	{
		// Completa combinaciones y modulos al abrir pedido
		$("#tbody-tabla .otcodigo").each(function(index) {
			let ordentrabajo = $(this).val();
			let ot = this;
			let tilde = $(this).parents("tr").find(".checkImpresion");
			
			// Busca si tiene factura asociada
			var listarUri = carpetaBase+"/ventas/estadoot/"+ordentrabajo;
		
			$.get(listarUri, function(data){
				
				if (data.numerofactura != -1 && data.numerofactura != -2)
				{
					$(ot).css("background-color","red");
						$(ot).css("font-weight","900");

					$(tilde).prop("checked",false);
				}
			});
		});
	}

	var calculaFacturaDescuentoTimer = null;

	function facturaTieneRenglonCalculable()
	{
		var hay = false;
		$('#tbody-tabla tr').each(function () {
			var $tr = $(this);
			var art = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
			var conc = parseInt($tr.find('.concepto_venta_id').val() || '0', 10) || 0;
			var cod = $.trim($tr.find('.codigoarticulo').val() || '');
			var cant = parseFloat(String($tr.find('.kilo').val() || $tr.find('.cantidad').val() || '0').replace(',', '.')) || 0;
			if (art > 0 || conc > 0 || cod !== '' || cant !== 0) {
				hay = true;
				return false;
			}
		});
		return hay;
	}

	function programarCalculaFacturaPorDescuento()
	{
		clearTimeout(calculaFacturaDescuentoTimer);
		calculaFacturaDescuentoTimer = setTimeout(function () {
			calculaFactura();
		}, 350);
	}

	function espejarDescuentoPieDesde(origen)
	{
		var $arriba = $('#descuentopie');
		var $abajo = $('#descuentopie_abajo');
		if (!$arriba.length || !$abajo.length) {
			return;
		}
		if (origen === 'abajo') {
			if ($arriba.val() !== $abajo.val()) {
				$arriba.val($abajo.val());
			}
			return;
		}
		if ($abajo.val() !== $arriba.val()) {
			$abajo.val($arriba.val());
		}
	}

	function activaEventosDescuentoCabeceraFactura()
	{
		$('#descuentopie, #descuentolinea, #descuentoimportepie')
			.off('input.facturaDto change.facturaDto keydown.facturaDto')
			.on('input.facturaDto change.facturaDto', function () {
				if (this.id === 'descuentopie') {
					espejarDescuentoPieDesde('arriba');
				}
				programarCalculaFacturaPorDescuento();
			})
			.on('keydown.facturaDto', function (e) {
				if (e.key === 'Enter' || e.which === 13) {
					e.preventDefault();
					if (this.id === 'descuentopie') {
						espejarDescuentoPieDesde('arriba');
					}
					clearTimeout(calculaFacturaDescuentoTimer);
					calculaFactura();
				}
			});

		$('#descuentopie_abajo')
			.off('input.facturaDto change.facturaDto keydown.facturaDto')
			.on('input.facturaDto change.facturaDto', function () {
				espejarDescuentoPieDesde('abajo');
				programarCalculaFacturaPorDescuento();
			})
			.on('keydown.facturaDto', function (e) {
				if (e.key === 'Enter' || e.which === 13) {
					e.preventDefault();
					espejarDescuentoPieDesde('abajo');
					clearTimeout(calculaFacturaDescuentoTimer);
					calculaFactura();
				}
			});
	}

	function activa_eventos(flInicio)
	{
		activaEventosDescuentoCabeceraFactura();

		if (window.FL_FACTURA_LAYOUT_PEDIDO && typeof activa_eventosFacturaBierzo === 'function') {
			activa_eventosFacturaBierzo(flInicio);
			return;
		}

		// Si esta agregando items desactiva los eventos
		if (!flInicio)
		{
			$('.articulo').off('click');
			$('.articulo').off('change');
        	$(".modulo").off('change');
			$(".checkImpresion").off('change');
        	$(".cantidad").off('click keydown');
    		$('.consultaSKU').off('click');
			$('#aceptaarticuloxskuModal').off('click');
			$('#medidasModal').off('show.bs.modal');
			$('#cierraModal').off('click');
			$('#aceptaModal').off('click');
			$('#medidasModal').off('hidden.bs.modal');
        	$('#aceptaOrdenTrabajoModal').off('click');
			$('#lote_id').off('change');
			$('#puntoventa_id').off('change');
			$('.precio').off('change');
			$('.cantidad').off('change');
			$('.descuento').off('change');
			$(document).off('change', '.desc_combinacion');
			$(document).off('change', '.desc_modulo');
			$(document).off('change', '.cantidadesportalles');
		}

		// Activa eventos de consulta
		activa_eventos_consultacliente();
		activa_eventos_consultaarticulo();
		if (typeof activa_eventos_consultadeposito === 'function') {
			activa_eventos_consultadeposito();
		}
		if (typeof activa_eventos_consultavendedor === 'function') {
			activa_eventos_consultavendedor();
		}
		if (typeof activa_eventos_consultatransporte === 'function') {
			activa_eventos_consultatransporte();
		}
		$('#tm_deposito_factura .consultadeposito').addClass('factura-carga-bloqueable');

		$('.articulo').on('click', function (event) {

			armaSelectArticulo(this, this, 1);

		});

		$('.precio').on('change', function (event) {
			calculaFactura();
		});

		$('.cantidad').on('change', function (event) {
			TotalCantidadFactura();
			calculaFactura();
		});

		$('.descuento').on('change', function (event) {
			calculaFactura();
		});

		$('#puntoventa_id').on('change', function (event) {
			event.preventDefault();
			var puntoventa_id = $(this).val();

			var listarUri = carpetaBase+"/ventas/leeunpuntoventa/"+puntoventa_id;

			$.get(listarUri, function(data){
				$("#actividad_arca_id").val(data.actividad_arca_id);

				if (data.actividad_arca_id > 0)
					$('#actividad_arca_id').attr('readonly', true);
				else
					$('#actividad_arca_id').attr('readonly', false);

				sincronizarEmpresaDesdePuntoVenta(data, false);
			});
        });
		
		$('.articulo').on('change', function (event) {
			event.preventDefault();
			var articulo = $(this);
			var articulo_ant = $(this).parents("tr").find(".articulo_id_previo").val();
			var articulo_nuevo = articulo.val();

			if (articulo_nuevo != articulo_ant)
			{
            	completarCombinaciones(articulo, 0, false);
            	completarModulos(articulo, 0);

				//* Asigna nuevo articulo
				$(this).parents("tr").find(".articulo_id_previo").val(articulo_nuevo);
			}
        });
		
    	$('.consultaSKU').on('click', function (event) {
        	articuloxsku = $(this).parents("tr").find(".articulo_id");
			descripcionxsku = $(this).parents("tr").find(".descripcion");
			skuxsku = $(this).parents("tr").find(".sku");

			$("#consulta").focus();

        	// Abre modal de consulta
        	$("#consultaarticuloModal").modal('show');
	
			var selectxsku = $("#articuloxsku_id");
        	armaSelectArticulo(selectxsku, articuloxsku, 2);
    	});

    	$('#aceptaconsultaarticuloModal').on('click', function () {
        	$('#consultaarticuloModal').modal('hide');
    	});

		$(document).on('click', '.eligeconsulta', function () {
			var seleccion = $(this).parents("tr").children().html();
			var descripcion = $(this).parents("tr").find(".descripcion").html();
			var sku = $(this).parents("tr").find(".sku").html();
		
			// Asigna a grilla los valores devueltos por consulta
			$(articuloxsku).val(seleccion);
			$(descripcionxsku).val(descripcion);
			$(skuxsku).val(sku);

			completarCombinaciones(articuloxsku, 0, false);
			completarModulos(articuloxsku, 0);
		
			//* Asigna nuevo articulo
			$(articuloxsku).parents("tr").find(".articulo_id_previo").val($(articuloxsku).val());
		
			$('#consultaarticuloModal').modal('hide');
		});

        $(".modulo").on('change', function() {
			modulo_id = $(this).parents("tr").find(".modulo").val();
		  	moduloElegido_id = modulo_id;
			
			// Blanquea medidas
			$(this).parents("tr").find(".medidas").val("");
		});

		// Con click sobre cantidad abre modal de medidas
        $(".cantidad").on('click keydown', function() {
			cantidad = $(this);

			articulo_id = $(this).parents("tr").find(".articulo").val();
			descripcion_articulo = $(this).parents("tr").find(".articulo option:selected").text();
			modulo_id = $(this).parents("tr").find(".modulo").val();
			combinacion_id = $(this).parents("tr").find(".combinacion").val();
			nombre_combinacion = $(this).parents("tr").find(".combinacion option:selected").text();

			// Lee tabla de medidas
			var val_medida = $(this).parents("tr").find(".medidas").val();

			medidas=[];
			cantidades=[];
			precios=[];

			if (val_medida != '')
			{
				var tbl_medidas = JSON.parse(val_medida);

           		$.each(tbl_medidas, function(index,value){
					medidas.push(value.talle_id);
					cantidades.push(value.cantidad);
					precios.push(value.precio);
				});
			}

			completarTalles(modulo_id, 0, medidas, cantidades, precios);

        	setTimeout(() => {
				$("#medidasModal").modal('show');
			}, 300);
        });

		// Controla apertura modal de medidas
		$('#medidasModal').on('show.bs.modal', function (event) {
  			var modal = $(this);
			modalActivo = "medidasModal";

  			modal.find('.modal-title').text('Medidas item '+descripcion_articulo+' Combinacion '+nombre_combinacion+' Modulo '+nombre_modulo);
  			modal.find('#medidasModal').empty();
  			modal.find('#medidasModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt);
			sumaPares(modalActivo, 'cantidadesportalles');
			muestraTotalPares();
		});

		// Autofocus en modal de medidas
		$(document).on('shown.bs.modal', '.modal', function() {
		  	// Si es modulo manual hace foco en cantidades 
		  	if (moduloElegido_id == 30)
  				$(this).find('[autofocus]').focus();
			else
  				$("#cantmodulo").focus();

			var _cant = 1;

			if (modulo_actual != 1)
        		$("#cantmodulo").val(modulo_actual);
			else
				$("#cantmodulo").val(_cant);

        	$("#cantmodulo").off('change');

			$("#cantmodulo").on('change', function () {
				var cantmodulo = parseFloat($("#cantmodulo").val());
				if (!cantmodulo || cantmodulo <= 0) {
					return;
				}

				// Escala cantidades por talle al nuevo N de módulos (el precio unitario no cambia)
				$("#medidasModal .cantidadesportalles").each(function(index) {
					var cantidad = $(this).val();
					
					if (cantidad != '')
					{
						var factorBase = (modulo_actual > 0) ? modulo_actual : 1;
						var cantidad_base = parseFloat(cantidad) / factorBase;
						var nueva_cantidad = cantidad_base * cantmodulo;

				  		$(this).val(nueva_cantidad);
						sumaPares(modalActivo, 'cantidadesportalles');
						muestraTotalPares();
					}
				});
				modulo_actual = cantmodulo;
			});

		});

	  	// Cierra modal medidas 
		$('#cierraModal').on('click', function () {
		});

		// Acepta modal de medidas
		$('#aceptaModal').on('click', function () {
		  	let jsonObject = new Array();

			med = [];
			$(".medidasportalles").each(function() {
            	med.push($(this).val());
			});
			talleid = [];
			$(".tallesid").each(function() {
            	talleid.push($(this).val());
			});
			cant = [];
			$(".cantidadesportalles").each(function() {
            	cant.push($(this).val());
			});
        	prec = []
        	$(".preciosportalles").each(function(){
            	prec.push($(this).val());
        	});

			let jsonTallesId = JSON.stringify(talleid); 

			asignaPrecioPorTalles(articulo_id, jsonTallesId, combinacion_id);

			off = 0;
		    var flError = false;
        	setTimeout(() => {
			for (let i in med) 
			{
				if (cant[i] == '')
					cant[i] = 0;
			  	jsonObject.push({
					medida: med[i],
				  	cantidad: cant[i],
				  	precio: dpr[i],
				  	listaprecio: dlp[i],
				  	incluyeimpuesto: dii[i],
				  	moneda: dmo[i],
				  	talle_id: talleid[i]
				});
			  	// Valida cantidades que tengan precio
			    if (cant[i] > 0 && dpr[i] == 0)
			  	{
					flError = true;	  	
					// Pedido por gaby 27/6 porque todos los articulos de la expo no tienen precio
				    //alert('Medida '+med[i]+' Cantidad '+cant[i]+' No tiene precio asignado');
			  	}
				if (dpr[i] > 0)
					off = i;		
			}

			let jsonString = JSON.stringify(jsonObject); 

			// Asigna medidas, cantidades y precios
			$(cantidad).parents('tr').find('.medidas').val(jsonString);

			// Asigna variables de precio
			var $trPrecio = $(cantidad).parents('tr');
			var preNum = parseFloat(dpr[off]);
			var lisNum = parseInt(dlp[off], 10);
			if (!isNaN(preNum) && preNum >= 0 && preNum <= 9999999999) {
				$trPrecio.find('.precio').val(fNumero(preNum, 2));
			}
			if (lisNum > 0) {
				$trPrecio.find('.listaprecio_id').val(lisNum);
			}
			var incNum = parseInt(dii[off], 10);
			var monNum = parseInt(dmo[off], 10);
			if (!isNaN(incNum)) {
				$trPrecio.find('.incluyeimpuesto').val(incNum);
			}
			if (monNum > 0) {
				$trPrecio.find('.moneda_id').val(monNum);
			}
			// Tilde «Precio neto» ON fuerza neto en artículo a mano (no pisa picking).
			if (typeof window.facturaSincronizarPrecioConcepto === 'function') {
				window.facturaSincronizarPrecioConcepto(false);
			} else if (typeof facturaSincronizarPrecioConcepto === 'function') {
				facturaSincronizarPrecioConcepto(false);
			}
	
        	}, 300);

			$('#medidasModal').modal('hide');

			// Asigna total de pares a la cantidad del item en el formulario
			sumaPares(modalActivo, 'cantidadesportalles');
			muestraTotalPares();
			$(cantidad).val(totPares);
			TotalCantidadFactura();
		});

		$('#medidasModal').on('hidden.bs.modal', function () {

			// Inicializa variables modal
			talles_txt = "";
			medidas_txt = "";
			precios_txt = "";
			tallesid_txt = "";
		});

		// Llena variable desc_combinacion
		$(document).on('change', '.desc_combinacion', function(event) {
     		$(this).val($(".combinacion option:selected").text());
		});
		// Llena variable desc_modulo
		$(document).on('change', '.desc_modulo', function(event) {
     		$(this).val($(".modulo option:selected").text());
		});
		$(document).on('change', '.cantidadesportalles', function(event) {
			sumaPares(modalActivo, 'cantidadesportalles');
			muestraTotalPares();
		});

        // Acepta modal OT
        $('#aceptaOrdenTrabajoModal').on('click', function () {
            var leyenda = $("#leyendaot").val();
            var checkotstock = $("input:checkbox[class=checkboxotstock]:checked").val();
			var ordentrabajo_stock_codigo = $("#ordentrabajo_stock_codigo").val();
			var articulo_id = $(pedido_combinacion).parents('tr').find('.articulo').val();
			var combinacion_id = $(pedido_combinacion).parents('tr').find('.combinacion').val();
			
			if (ordentrabajo_stock_codigo == '')
				ordentrabajo_stock_codigo = 0;

			if (ordentrabajo_stock_codigo > 0)
			{
				var listarUri = carpetaBase+"/ventas/controlaordentrabajostock/"+ordentrabajo_stock_codigo+"/"+articulo_id+"/"+combinacion_id;

				$.get(listarUri, function(data){
					if (data.estado != -1)
					{
						alert("Saldo lote "+ordentrabajo_stock_codigo+" "+data.saldo);

						if (data.ot_aviso)
						{
							alert(data.ot_aviso);
							return;
						}
						$('#crearOrdenTrabajoModal').modal('hide');

						if (checkotstock == 'on')
							var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+$(pedido_combinacion).val()+"/on/"+ordentrabajo_stock_codigo+'/'+leyenda;
						else
							var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+$(pedido_combinacion).val()+"/off/"+ordentrabajo_stock_codigo+'/'+leyenda;
			
						$.get(listarUri, function(data){
							// Asigna ot id y nro. de orden 
							if (data.id > 0)
							{
								$(pedido_combinacion).parents('tr').find('.ot').val(data.id);
								$(pedido_combinacion).parents('tr').find('.otcodigo').val(data.nro_orden);
			
								alert("OT "+data.nro_orden+" creada con exito");
			
								$("#ordentrabajo_stock_codigo").val('');
							}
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
					var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+$(pedido_combinacion).val()+"/on/"+ordentrabajo_stock_codigo+'/'+leyenda;
				else
					var listarUri = carpetaBase+"/ventas/guardaordenestrabajo/pedido/"+$(pedido_combinacion).val()+"/off/"+ordentrabajo_stock_codigo+'/'+leyenda;
	
				$.get(listarUri, function(data){
					// Asigna ot id y nro. de orden 
					if (data.id > 0)
					{
						$(pedido_combinacion).parents('tr').find('.ot').val(data.id);
						$(pedido_combinacion).parents('tr').find('.otcodigo').val(data.nro_orden);
	
						alert("OT "+data.nro_orden+" creada con exito");
	
						$("#ordentrabajo_stock_codigo").val('');
					}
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
	}

	function armaSelectArticulo(ptrselect, ptrarticulo, opdata)
	{
		var select = $(ptrselect);
      	var options = select.children();
		var articulo_id = $(ptrarticulo).val();
		var mventa_id = $('#mventa_id').val();
		var mventa_nombre = $("#mventa_id option:selected").text();
		var fl_todos_los_articulos = $(ptrarticulo).parents("tr").find('input:checkbox[class=checkSinFiltro]:checked').val();

		// elige articulos x descripcion o por sku
		if (fl_todos_los_articulos == 'on')
			var sel_articulos = JSON.parse(document.querySelector('#marca').dataset.articuloall);
		else
			var sel_articulos = JSON.parse(document.querySelector('#marca').dataset.articulo);

		if (opdata == 2)
		{
			sel_articulos.sort(function(a, b) {
    				var textA = a.sku;
    				var textB = b.sku;
    				return (textA < textB) ? -1 : (textA > textB) ? 1 : 0;
				});
		}

		select.empty();

		if (mventa_nombre === "-- Seleccionar marca --")
			select.append('<option value="">-- Articulos sin filrar --</option>');
		else
			select.append('<option value="">-- Articulos ' + mventa_nombre + ' --</option>');

		$.each(sel_articulos, function(obj, item) {
			if (articulo_id == item.id)
				op = 'selected="selected"';
			else
				op = '';
			if (mventa_id == undefined || mventa_id == '')
				select.append('<option value="' + item.id + '"'+op+'>' + (opdata == 2 ? item.sku + '-' + item.descripcion : item_descripcion + '-' + item.sku) + '</option>');
			else
			{
				if (item.mventa_id == mventa_id)
					select.append('<option value="' + item.id + '"'+op+'>' + (opdata == 2 ? item.sku + '-' + item.descripcion : item.descripcion + '-' + item.sku) + '</option>');
			}
		});

		if (articulo_id > 0)
		{
			select.value = articulo_id;

			select.children().filter(function(){
   				return this.text == articulo_id;
			}).prop('selected', true);
		}
	}

	function sumaPares(modalactivo, clasetalle)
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

	function TotalCantidadFactura()
	{
		totPares = 0;
		var esNc = $('#formgeneral').attr('data-factura-proceso') === 'nc';
		var paresFactura = 0;

		$(".cantidad").each(function() {
			var $inp = $(this);
			var $tr = $inp.closest('tr');
			var val = parseFloat($inp.val());
			if (esNc && $tr.find('.nc-devolver').length) {
				var original = parseFloat($tr.attr('data-cantidad-original') || '');
				if (!isNaN(original)) {
					paresFactura += original;
				}
				var $chk = $tr.find('.nc-devolver');
				if (!$chk.is(':checked') || $tr.hasClass('nc-linea-excluida')) {
					return;
				}
			}
			if ((val >= 1 && val <= 999999) || (val <= -1 && val >= -999999))
				totPares += val;
		});
		
		$("#TotalCantidadFactura").val(totPares.toFixed(0));
		var $factura = $('#nc-pares-factura');
		if ($factura.length) {
			$factura.text(paresFactura > 0 ? ('de ' + Math.round(paresFactura) + ' de la factura') : '');
		}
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

	// Arma medidas y cantidades para modal
	function armaMedidas(item)
	{
		articulo_id = $(item).parents("tr").find(".articulo").val();
		descripcion_articulo = $(item).parents("tr").find(".articulo option:selected").text();
		modulo_id = $(item).parents("tr").find(".modulo").val();
		combinacion_id = $(item).parents("tr").find(".combinacion").val();
		nombre_combinacion = $(item).parents("tr").find(".combinacion option:selected").text();

		// Lee tabla de medidas
		var val_medida = $(item).parents("tr").find(".medidas").val();

		medidas=[];
		cantidades=[];
		precios=[];

		if (val_medida != '')
		{
			var tbl_medidas = JSON.parse(val_medida);

       		$.each(tbl_medidas, function(index,value){
				medidas.push(value.talle_id);
				cantidades.push(value.cantidad);
				precios.push(value.precio);
			});
		}

		completarTalles(modulo_id, 0, medidas, cantidades, precios);
	}

	// Manejo de grilla 

    $(function () {
        $('#agrega_renglon').on('click', agregaRenglon);
        $(document).on('click', '.eliminar', borraRenglon);
        $(document).on('click', '.anulaitem', anulaItem);
		$(document).on('click', '.historiaitem', historiaItem);

		// Si no tiene items agrega el primero
		if (!$('.item-factura').length && !$('.item-pedido').length) {
			agregaRenglon(null, { enfocarArticulo: false });
		}

		if (window.FL_FACTURA_LAYOUT_PEDIDO && typeof initFacturaEnterNavigation === 'function') {
			initFacturaEnterNavigation();
		}

		enfocarCodigoClienteFacturaAlCargar();
    });

	function tipoComprobanteFacturaEsValido() {
		var id = parseInt(String($('#tipotransaccion_id').val() || '0'), 10) || 0;
		if (!(id > 0)) {
			return false;
		}
		var $abrev = $('#tipotransaccion_id_abreviatura');
		if ($abrev.length) {
			var abrev = $.trim($abrev.val() || '');
			var ultima = $.trim(String($abrev.data('ultima-valida') || ''));
			if (abrev === '') {
				return false;
			}
			if (ultima !== '' && ultima.toUpperCase() !== abrev.toUpperCase()) {
				return false;
			}
		}
		return true;
	}

	function enfocarCampoFactura(el) {
		if (!el || el.disabled || el.readOnly) {
			return false;
		}
		if (el.offsetParent === null && el.type !== 'hidden') {
			return false;
		}
		try {
			el.focus({ preventScroll: true });
		} catch (e) {
			el.focus();
		}
		if (typeof el.select === 'function') {
			el.select();
		}
		return true;
	}

	/**
	 * Mostrador: con tipo válido → código de cliente; si no → abreviatura del tipo.
	 * Se reintenta porque leeunpuntoventa / select2 / autofocus de modales
	 * suelen robar el foco justo después del primer setTimeout.
	 */
	function aplicarFocoInicialFacturaMostrador() {
		if (document.activeElement
			&& document.activeElement.id === 'codigocliente'
			&& tipoComprobanteFacturaEsValido()) {
			return true;
		}
		if (tipoComprobanteFacturaEsValido()) {
			return enfocarCampoFactura(document.getElementById('codigocliente'));
		}
		return enfocarCampoFactura(document.getElementById('tipotransaccion_id_abreviatura'));
	}

	function enfocarCodigoClienteFacturaAlCargar() {
		window.__facturaFocoInicialHasta = Date.now() + 1200;
		[80, 200, 450, 800, 1100].forEach(function (ms) {
			window.setTimeout(function () {
				if (!window.__facturaFocoInicialHasta || Date.now() > window.__facturaFocoInicialHasta) {
					return;
				}
				// Si el operador ya tipó o cambió de campo a mano, no pelear.
				if (document.activeElement
					&& document.activeElement.id
					&& document.activeElement.id !== 'codigocliente'
					&& document.activeElement.id !== 'tipotransaccion_id_abreviatura'
					&& document.activeElement.tagName === 'INPUT'
					&& document.activeElement.form
					&& document.activeElement.form.id === 'formgeneral'
					&& $.trim(String(document.activeElement.value || '')) !== '') {
					window.__facturaFocoInicialHasta = 0;
					return;
				}
				aplicarFocoInicialFacturaMostrador();
			}, ms);
		});
	}

	window.restaurarFocoInicialFacturaSiCorresponde = function () {
		if (!window.__facturaFocoInicialHasta || Date.now() > window.__facturaFocoInicialHasta) {
			return;
		}
		aplicarFocoInicialFacturaMostrador();
	};

	window.enfocarCodigoClienteFacturaSiTipoValido = function () {
		if (!tipoComprobanteFacturaEsValido()) {
			return false;
		}
		return enfocarCampoFactura(document.getElementById('codigocliente'));
	};

    function agregaRenglon(event, opciones){
		if (typeof window.formularioVentasBloqueadoPorPadron === 'function' && window.formularioVentasBloqueadoPorPadron()) {
			if (event && typeof event.preventDefault === 'function') {
				event.preventDefault();
			}
			return;
		}

		if (event != undefined && typeof event.preventDefault === 'function')
        	event.preventDefault();
        var renglon = $('#template-renglon').html();

        $("#tbody-tabla").append(renglon);
        actualizaRenglones();

		if ($('#formgeneral').attr('data-factura-proceso') === 'nc') {
			var $ultima = $('#tbody-tabla tr').last();
			if ($ultima.length && !$ultima.find('.nc-devolver').length && $('#itemspedido-table thead .nc-devolver-col').length) {
				$ultima.prepend('<td class="nc-devolver-col"></td>');
			}
		}

		activa_eventos(false);
		if (typeof window.aplicarConceptoVentaCabeceraALineasVacias === 'function') {
			window.aplicarConceptoVentaCabeceraALineasVacias();
		}
		if (typeof window.facturaSincronizarPrecioConcepto === 'function') {
			window.facturaSincronizarPrecioConcepto(false);
		} else if (typeof facturaSincronizarPrecioConcepto === 'function') {
			facturaSincronizarPrecioConcepto(false);
		}
		if (typeof window.facturaActualizarColumnasGrilla === 'function') {
			window.facturaActualizarColumnasGrilla();
		}

		opciones = opciones || {};
		if (opciones.enfocarArticulo !== false) {
			var codigoNuevo = $('#itemspedido-table tr.item-pedido').last().find('.codigoarticulo').get(0);
			if (codigoNuevo) {
				window.setTimeout(function () {
					try {
						codigoNuevo.focus();
					} catch (e) {
						return;
					}
					if (typeof codigoNuevo.select === 'function') {
						codigoNuevo.select();
					}
				}, 0);
			}
		}
    }

	// Anula item 
    function anulaItem() {
       	codigoAnulacionOt = $(this).parents('tr').find('.otcodigo').val();
		idAnulacionOt = $(this).parents('tr').find('.ot').val();
		motivoAnulacionOt = $(this).parents('tr').find('.motivosanulacion').val();
		nombreClienteAnulacionOt = $(this).parents('tr').find('.clientesanulacion').val();
	  	itemAnulacionOt = $(this);

	  	itemAnulacion = $(this).parents('tr').find('.item');
	  	itemAnulacionId = $(this).parents('tr').find('.ids').val();
	  	botonAnulacion = $(this).parents('tr').find('.ianulaItem');

	  	flAnulacionItem = true;
	}

	// Controla apertura modal de anulacion
	$('#anulacionModal').on('show.bs.modal', function (event) {
  		var modal = $(this);
		modalActivo = "anulacionModal";

		if (botonAnulacion.hasClass('text-danger'))
	  	{
			var tituloModal = "Anulación item ";
  			modal.find('#aceptaanulacionModal').text("Anula item");
			$("#clientereasignado").hide();
			$("#motivocierrepedido").hide();
	  	}
		else
	  	{
			var tituloModal = "Recupera item ";
  			modal.find('#aceptaanulacionModal').text("Recupera item");
			$("#clientereasignado").show();
			$("#motivocierrepedido").show();
			$("#nombreclientereasignado").empty();
			$("#nombreclientereasignado").append(nombreClienteAnulacionOt);
			$("#nombremotivoanulacion").empty();
			$("#nombremotivoanulacion").append(motivoAnulacionOt);
		}

		$("#ordentrabajoanulacion").val(codigoAnulacionOt);
  		modal.find('.modal-title').text(tituloModal+descripcion_articulo+' Combinacion '+nombre_combinacion+' Modulo '+nombre_modulo);
  		modal.find('#anulacionModal').empty();
  		modal.find('#anulacionModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt);
		sumaanulacionPares();
		muestraanulacionTotalPares();
	});

	$('#cierraanulacionModal').on('click', function () {
	  	flAnulacionItem = false;
	});

	// Acepta modal de anulacion de item
	$('#aceptaanulacionModal').on('click', function () {
	  	let nuevoClienteId = $('#nuevocliente_id').val();
	  	let motivoAnulacionId = $('#motivoanulacion_id').val();

		if (motivoAnulacionId == '')
		{
			alert("Debe ingresar motivo");
			return;
		}
	  	flAnulacionItem = false;

		$('#anulacionModal').modal('hide');

	  	// Anula el item 
        $.get(carpetaBase+'/ventas/anularitempedido/'+itemAnulacionId+'/'+codigoAnulacionOt+'/'+motivoAnulacionId+'/'+nuevoClienteId, function(data){
            var ret = $.map(data, function(value, index){
                return [value];
            });
            $.each(ret, function(index,value){
			  	if (value == 'anulado')
			  	{
				  	$(itemAnulacion).css("background-color","red");
				  	$(itemAnulacion).css("font-weight","900");
				  	alert("Item anulado con exito");
					$(itemAnulacionOt).parents('tr').find('.motivosanulacion').val($("select[id=motivoanulacion_id] option:selected").text());
					$(itemAnulacionOt).parents('tr').find('.clientesanulacion').val($("select[id=nuevocliente_id] option:selected").text());
			  	}
			  	else
			  	{
				  	$(itemAnulacion).css("background-color","");
				  	$(itemAnulacion).css("font-weight","normal");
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
		codigoAnulacionOt = $(this).parents('tr').find('.otcodigo').val();
		flAnulacionItem = true;

		armaMedidas(itemAnulacionOt);

		setTimeout(() => {
			$("#historiaModal").modal('show');
		}, 300);
	}

	// Controla apertura modal de historia
	$('#historiaModal').on('show.bs.modal', function (event) {
		var modal = $(this);
		let tituloModal = "Historia Anulación Item ";

		$("#ordentrabajohistoria").val(codigoAnulacionOt);
		modal.find('.modal-title').text(tituloModal+descripcion_articulo+' Combinacion '+nombre_combinacion+' Modulo '+nombre_modulo);
		modal.find('#historiaModal').empty();
		modal.find('#historiaModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt);
		modal.find('#tbody-historia').empty();
		
		let historia = $(itemAnulacionOt).parents("tr").find('.historiaanulacion').val();
		historia = JSON.parse(historia);

		historia_txt = "";
		for (var i=0; i < historia.length; i++)
		{
			var motivo = historia[i];

			historia_txt += "<tr>";
			
			let fechaCierre = Date.parse(motivo.created_at);

			historia_txt += "<td>"+new Date(fechaCierre).toLocaleString("es-AR")+"</td>";
			historia_txt += "<td>"+motivo.motivoscierrepedido.nombre+"</td>";
			if (motivo.clientes != null)
				historia_txt += "<td>"+motivo.clientes.nombre+"</td>";
			else
				historia_txt += "<td></td>";
			historia_txt += "<td>"+motivo.observacion+"</td>";
			historia_txt += "<td>"+motivo.estado+"</td>";
			historia_txt += "</tr>"
		}

		modal.find('#tbody-historia').append(historia_txt);

		sumaanulacionPares();
		muestrahistoriaTotalPares();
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
		loteStock = $(this).parents('tr').find('.loteids').val();
		articulo_id = $(this).parents("tr").find(".articulo").val();
		combinacion_id = $(this).parents("tr").find(".combinacion").val();

		// Busca si tiene factura asociada
		var flError = false;
		if (ordentrabajo > 0 && ordentrabajo < 999999)
		{
			var listarUri = carpetaBase+"/ventas/estadoot/"+ordentrabajo;

			$.get(listarUri, function(data){
								
				if (data.numerofactura != -1 && data.numerofactura != -2)
				{
					alert("OT ya facturada "+data.numerofactura);
					flError = true;
				}
			});
		}

		// Busca si tiene una OT asociada al lote
		if (!flError && loteStock >= 1)
		{
			var listarUri = carpetaBase+"/ventas/controlaordentrabajostock/"+loteStock+"/"+articulo_id+"/"+combinacion_id;

			$.get(listarUri, function(data){
				if (data.estado != -1 && data.estado != 1)
				{
					alert("No puede borrar lote de stock "+loteStock+" porque tiene movimientos asociados");
					flError = true;
				}
			});
		}

		setTimeout(() => {
			if (!flError)
			{
				if (confirm("¿Desea borrar renglon?"))
				{
					var $trBorrar = $(this).parents('tr');
					var pcOt = String($trBorrar.find('.pedido_combinacion_id').val() || '');
					if (pcOt !== '') {
						$('#tbody-tabla tr').each(function () {
							var $o = $(this);
							if ($o[0] !== $trBorrar[0] && String($o.find('.pedido_combinacion_id').val() || '') === pcOt) {
								$o.remove();
							}
						});
					}
					$trBorrar.remove();
					actualizaRenglones();
					if (typeof window.facturaActualizarColumnasGrilla === 'function') {
						window.facturaActualizarColumnasGrilla();
					}
				}
				TotalCantidadFactura();
				calculaFactura();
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

	function imprimePreFactura()
	{
		let checksId=[];
		let itemId;
	  	let pedidoId = $("#pedidoid").val();

		$("input[type=checkbox]:checked").each(function(){
			
	  		itemId = $(this).parents('tr').find('.ids').val();
    		checksId.push(itemId);

		});

		let listarUri = carpetaBase+"/ventas/listarprefactura"+"/"+pedidoId+'/'+checksId;
		document.location.href= listarUri;
	}
	
	function generaAsientoContable()
	{
		let token = $("meta[name='csrf-token']").attr("content");
		let datosCuentasContables=[];
		var wrapper = $(".container-asiento");
		let empresa_id = $('#empresa_id').val();

		if (!empresa_id)
		{
			alert("Debe asignar empresa");
			return;
		}

		// Recorre los items de la factura


		// Genera datos de las cuentas de caja contables actualmente cargadas
		if (!flModificaAsiento)
		{
			$("#cuenta-asiento-table .item-cuenta-asiento").each(function() {
				cuentacontable_ids = $(this).find(".cuentacontable_id").val();
				centrocostoasiento_ids = $(this).find(".centrocostoasiento").val();
				monedaasiento_ids = $(this).find(".monedaasiento").val();
				debeasientos = $(this).find(".debeasiento").val();
				haberasientos = $(this).find(".haberasiento").val();
				cotizacionasientos = $(this).find(".cotizacionasiento").val();
				observacionasientos = $(this).find(".observacionasiento").val();
				carga_cuentacontable_manuales = $(this).find(".carga_cuentacontable_manual").val();

				datosCuentasContables.push({
					cuentacontable_ids,
					centrocostoasiento_ids,
					monedaasiento_ids,
					debeasientos,
					haberasientos,
					cotizacionasientos,
					observacionasientos,
					carga_cuentacontable_manuales
				});
			});
		}
		datosCuentasContables = JSON.stringify(datosCuentasContables);
		
		$.ajaxSetup({
			headers: {
				'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
			}
		});
		
		let url = carpetaBase+"/caja/generaasientocontable_ingresoegreso";

		$.ajax({
			type: "POST",
			url: url,
			data: {
				tipotransaccion_caja_id: tipotransaccion_caja_id,
				conceptogasto_id: conceptogasto_id,
				empresa_id: empresa_id,
				datoscaja: datosCuentasCaja,
				datoscontables: datosCuentasContables
			},
			success: function (data) {
				if (data.mensaje == 'ok')
				{
					$(wrapper).empty();

					$.each(data.asiento, function(index,value){
						let nombreCuentaContable = value.nombre;
						let cuentaContableId = value.cuentacontable_id;
						let cuentaContableCodigo = value.codigo;
						let centroCosto = value.centrocosto_id;
						let monedaId = value.moneda_id;
						let cotizacion = value.cotizacion;
						let debe = value.debe;
						let haber = value.haber;
						let observacion = value.observacion;
						let cargaCuentacontableManual = value.carga_cuentacontable_manual;

						$(wrapper).append('<tr class="item-cuenta-asiento">'+
							'<td>'+
								'<div class="form-group row" id="cuentacontable">'+
								'<input type="hidden" name="cuenta[]" class="form-control iicuentacontable" readonly value="{{ $loop->index+1 }}" />'+
								'<input type="hidden" class="cuentacontable_id" name="cuentacontable_ids[]" value="'+cuentaContableId+'" >'+
								'<input type="hidden" class="cuentacontable_id_previa" name="cuentacontable_id_previa[]" value="'+cuentaContableId+'" >'+
								'<button type="button" title="Consulta cuentas" style="padding:1;" class="btn-accion-tabla consultacuenta tooltipsC">'+
									'<i class="fa fa-search text-primary"></i>'+
								'</button>'+
								'<input type="text" style="WIDTH: 100px;HEIGHT: 38px" class="codigoasiento form-control" name="codigoasientos[]" value="'+cuentaContableCodigo+'" >'+
								'<input type="hidden" class="codigo_previo_cuentacontable" name="codigo_previo_cuentacontables[]" value="" >'+
								'<input type="hidden" class="carga_cuentacontable_manual" name="carga_cuentacontable_manuales[]" value="'+cargaCuentacontableManual+'" >'+
								'</div>'+
							'</td>'+				
                        	'<td>'+
                            	'<input type="text" style="WIDTH: 250px; HEIGHT: 38px" class="nombrecuentacontable form-control" name="nombrecuentacontables[]" value="'+nombreCuentaContable+'" readonly>'+
                        	'</td>'+
                        	'<td>'+
                            	'<select name="centrocostoasiento_ids[]" data-placeholder="Centro de costo" class="centrocostoasiento form-control" data-fouc>'+
                            	'</select>'+
                            	'<input type="hidden" class="centrocostoasiento_id_previo" name="centrocostoasiento_id_previo[]" value="'+centroCosto+'" >'+
                        	'</td>'+
							'<td>'+
								'<select name="monedaasiento_ids[]" data-placeholder="Moneda" class="monedaasiento form-control required" required data-fouc>'+
								'</select>'+
								'<input type="hidden" class="monedaasiento_id_previo" name="monedaasiento_id_previo[]" value="'+monedaId+'" >'+
							'</td>'+
							'<td>'+
								'<input type="number" name="debeasientos[]" class="form-control debeasiento" value="'+debe+'">'+
							'</td>'+
							'<td>'+
								'<input type="number" name="haberasientos[]" class="form-control haberasiento" value="'+haber+'">'+
							'</td>'+
							'<td>'+
								'<input type="number" name="cotizacionasientos[]" class="form-control cotizacionasiento" value="'+cotizacion+'">'+
							'</td>'+
							'<td>'+
								'<input type="text" name="observacionasientos[]" class="form-control observacionasiento" value="'+observacion+'">'+
							'</td>'+
							'<td>'+
								'<button type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_cuenta_asiento tooltipsC">'+
									'<i class="fa fa-times-circle text-danger"></i>'+
								'</button>'+
							'</td>'+
						'</tr>'
						);
					});

					// Rellena select de moneda
					$("#cuenta-asiento-table .item-cuenta-asiento").each(function() {
						armaSelectMoneda(this);

						codigocontablexcodigo = $(this).find(".codigoasiento");

						leeCentroCostoAsiento(codigocontablexcodigo);
					});

					// Suma totales del asiento
					sumaMontoAsiento();

					totalDebeAsiento = $("#totaldebeasiento").val();
					totalHaberAsiento = $("#totalhaberasiento").val();
				}
				else
					alert("Error en generación del asiento contable");
			},
			error: function (r) {
				alert("Error grave en generación del asiento contable");
			}
		});
	}

	function armaSelectMoneda(ptrrenglon)
	{
		var select = $(ptrrenglon).find('.monedaasiento');
		var moneda_id = $(ptrrenglon).find('.monedaasiento_id_previo').val();

		select.empty();
		select.append('<option value="">-- Seleccionar --</option>');

		// Lee monedas
		//$.get('/configuracion/leermoneda', function(data){
        //    var monedas = $.map(data, function(value, index){
        //        return [value];
        //    });
        //    $.each(monedas, function(index,value){
		//		if (value.id != moneda_id)
        //       	select.append('<option value="'+value.id+'">'+value.abreviatura+'</option>');
		//		else
        //       	select.append('<option value="'+value.id+'" selected>'+value.abreviatura+'</option>');
        //    });
		//});

		idMoneda.forEach(function(moneda, indice, array) {
			if (moneda != moneda_id)
				select.append('<option value="'+moneda+'">'+descripcionMoneda[moneda]+'</option>');
			else
				select.append('<option value="'+moneda+'" selected>'+descripcionMoneda[moneda]+'</option>');
		});

		if (moneda_id > 0)
		{
			select.value = moneda_id;

			select.children().filter(function(){
   				return this.text == moneda_id;
			}).prop('selected', true);
		}
	}

	var calculaFacturaSeq = 0;
	var calculaFacturaXhr = null;

	function esErrorAlicuotaIvaFactura(msg) {
		return /al[ií]cuota de IVA/i.test(String(msg || ''));
	}

	function marcarLineasSinIvaFacturaSinAlert() {
		$('#itemspedido-table .factura-iva-linea').removeClass('is-invalid');
		if (typeof window.facturaRenglonesTextoSinIva === 'function') {
			var $sin = window.facturaRenglonesTextoSinIva(false);
			if ($sin.length) {
				$sin.find('.factura-iva-linea').addClass('is-invalid');
			}
		}
		$('#tbody-tabla-total-factura').empty();
		$('#montototalfactura').val('');
	}

	/** Importe del bloque de totales (Concepto/Tasa/Importe): miles con punto, decimales con coma. */
	function facturaFmtImporteTotal(n) {
		var x = Number(n);
		if (!isFinite(x)) {
			x = 0;
		}
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.fmt === 'function') {
			return AsientoMontosFormato.fmt(x);
		}
		return x.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}
	window.facturaFmtImporteTotal = facturaFmtImporteTotal;

	function calculaFactura()
	{
		if (typeof window.sumarCantidadesFacturaBierzo === 'function') {
			window.sumarCantidadesFacturaBierzo();
		}

		if (typeof window.facturaActualizarColumnasGrilla === 'function') {
			window.facturaActualizarColumnasGrilla();
		}

		var clienteId = parseInt($('#cliente_id').val() || '0', 10);
		if (!(clienteId > 0)) {
			return;
		}

		// NC parcial: el IVA sale de la factura origen. No vaciar el total si falta la alícuota en pantalla.
		// Preview: si falta IVA en renglón de concepto/texto, marcar en silencio (sin alert); el alert es al grabar.
		var esNcPreview = $('#formgeneral').attr('data-factura-proceso') === 'nc';
		if (!esNcPreview && typeof window.facturaRenglonesTextoSinIva === 'function') {
			var $sinIva = window.facturaRenglonesTextoSinIva(false);
			$('#itemspedido-table .factura-iva-linea').removeClass('is-invalid');
			if ($sinIva.length) {
				$sinIva.find('.factura-iva-linea').addClass('is-invalid');
				$('#tbody-tabla-total-factura').empty();
				$('#montototalfactura').val('');
				return;
			}
		}

		if (window.FL_FACTURA_LAYOUT_PEDIDO && typeof sincronizarCantidadesItemsFactura === 'function') {
			sincronizarCantidadesItemsFactura();
		}

		calculaFacturaAjax();
	}

	window.calculaFactura = calculaFactura;

	function calculaFacturaAjax()
	{
		var seq = ++calculaFacturaSeq;

		if (calculaFacturaXhr && calculaFacturaXhr.readyState !== 4) {
			calculaFacturaXhr.abort();
		}

		const tiempoTranscurrido = Date.now();
		const hoy = new Date(tiempoTranscurrido);

		var token = $('#csrf_token').val();
		var puntoventa_id = $('#puntoventa_id').val();
		var descuentopie = $('#descuentopie').val();
		var descuentoimportepie = $('#descuentoimportepie').val();
		var fechafactura = $('#fechafactura').val();
		var formapago_id = $('#formapago_id').val();
		var cliente_id = $('#cliente_id').val();

		// Arma los items. La nota de crédito graba con PUT; esta consulta es POST.
		// Si viaja _method, Laravel la toma como PUT y responde 405.
		// Precio editable: no puede ir disabled (FormData lo omite).
		if (window.facturaPuedeModificarPrecioNc && $('#formgeneral').attr('data-factura-proceso') === 'nc') {
			$('#itemspedido-table tr').not('.nc-linea-excluida').find('.precio').each(function () {
				this.disabled = false;
				this.readOnly = false;
				this.removeAttribute('readonly');
			});
		}
		var parametros=new FormData($('#formgeneral')[0]);
		parametros.delete('_method');

		$.ajaxSetup({
			headers: {
				'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
			}
		});
		
		let url = carpetaBase+"/ventas/calcula_factura_general";

		calculaFacturaXhr = $.ajax({
			type: "POST",
			url: url,
			data: parametros,
			contentType: false, //importante enviar este parametro en false
			processData: false, //importante enviar este parametro en false
			success: function (data) {
				if (seq !== calculaFacturaSeq) {
					return;
				}

				if (data && data.error) {
					if (esErrorAlicuotaIvaFactura(data.error)) {
						marcarLineasSinIvaFacturaSinAlert();
						return;
					}
					alert(data.error);
					return;
				}
				if (!data || !$.isArray(data.conceptostotales)) {
					return;
				}

				$('#tbody-tabla-total-factura').empty();

				$.each(data.conceptostotales, function(index, item) {
					// index es la posición del elemento en el array
					// item es el elemento en sí
					var importeNum = Number(item.importe);
					if (!isFinite(importeNum)) {
						return;
					}
					if (importeNum === 0 && item.concepto !== 'Total')
					{
						return;
					}
					agregaRenglonTotalFactura();

					$('#total-factura-table').find('tr').last().find('.conceptototal').val(item.concepto);
					if (item.tasa > 0)
						$('#total-factura-table').find('tr').last().find('.tasatotal').val(facturaFmtImporteTotal(item.tasa));

					$('#total-factura-table').find('tr').last().find('.importetotal').val(facturaFmtImporteTotal(importeNum));

					if (item.concepto == "Total")
					{
						$('#montototalfactura').val(facturaFmtImporteTotal(importeNum));
						$('#total-factura-table').find('tr').last().find('.conceptototal').css('fontWeight', 'bold');
						$('#total-factura-table').find('tr').last().find('.importetotal').css('fontWeight', 'bold');
						if (typeof window.actualizarFceNcMostrador === 'function') {
							window.actualizarFceNcMostrador();
						}
					}
				});
				$('.tasatotal').css('text-align', 'right');
				$('.importetotal').css('text-align', 'right');

				if (typeof window.aplicarTipoComprobanteSugerido === 'function') {
					window.aplicarTipoComprobanteSugerido(data);
				}
				if (typeof window.facturaAplicarAsientoMostrador === 'function') {
					window.facturaAplicarAsientoMostrador(data);
				}
			},
			error :function( data ) {
				if (seq !== calculaFacturaSeq) {
					return;
				}
				if (data && data.statusText === 'abort') {
					return;
				}
				if (data.error)
					alert(data.error);
			}
		});
	}

	// Agrega renglon totales de factura
    function agregaRenglonTotalFactura(){
        var renglon = $('#template-renglon-total-factura').html();

		$("#tbody-tabla-total-factura").append(renglon);
    }

	function facturaFmtImporteAsiento(n) {
		var x = Number(n);
		if (!isFinite(x) || Math.abs(x) < 0.005) {
			return '';
		}
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.fmt === 'function') {
			return AsientoMontosFormato.fmt(x);
		}
		return x.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}

	function facturaFilaAsientoNueva() {
		var tpl = document.getElementById('template-renglon-cuenta-asiento');
		if (tpl && tpl.content) {
			var nodo = tpl.content.querySelector('tr');
			if (nodo) {
				return nodo.cloneNode(true);
			}
		}
		var html = $('#template-renglon-cuenta-asiento').html() || '';
		html = $.trim(html);
		if (!html) {
			return null;
		}
		var wrap = document.createElement('tbody');
		wrap.innerHTML = html;
		return wrap.firstElementChild;
	}

	function facturaPintarAsientoMostrador(lineas) {
		var $tbody = $('#tbody-cuenta-asiento-table');
		if (!$tbody.length || !facturaFilaAsientoNueva()) {
			return;
		}
		var guardadas = {};
		$tbody.find('tr.item-cuenta-asiento').each(function () {
			var $tr = $(this);
			var clave = $tr.attr('data-clave') || '';
			if (!clave || $tr.find('.carga_cuentacontable_manual').val() !== 'S') {
				return;
			}
			guardadas[clave] = {
				id: $tr.find('.cuentacontable_id').val() || '',
				codigo: $tr.find('.codigoasiento').val() || '',
				nombre: $tr.find('.nombrecuentacontable').val() || '',
				cc: $tr.find('.centrocostoasiento').val() || '',
				ccTexto: $tr.find('.centrocostoasiento option:selected').text() || ''
			};
		});
		$tbody.empty();
		$.each(lineas || [], function (index, linea) {
			var nodo = facturaFilaAsientoNueva();
			if (!nodo) {
				return;
			}
			$tbody.append(nodo);
			var $tr = $(nodo);
			var guardada = guardadas[linea.clave] || null;
			var cuentaId = guardada && guardada.id ? guardada.id : (linea.cuentacontable_id || '');
			var codigo = guardada && guardada.codigo ? guardada.codigo : (linea.codigo || '');
			var nombre = guardada && guardada.nombre ? guardada.nombre : (linea.nombre || '');
			$tr.attr('data-clave', linea.clave || '');
			$tr.find('.iicuentacontable').val(index + 1);
			$tr.find('.cuentacontable_id, .cuentacontable_id_previa').val(cuentaId);
			$tr.find('.codigoasiento, .codigo_previo_cuentacontable').val(codigo);
			$tr.find('.nombrecuentacontable').val(nombre);
			$tr.find('.carga_cuentacontable_manual').val(guardada ? 'S' : 'N');
			$tr.find('.observacionasiento').val(linea.observacion || '');
			$tr.find('.debeasiento').val(facturaFmtImporteAsiento(linea.debe));
			$tr.find('.haberasiento').val(facturaFmtImporteAsiento(linea.haber));
			$tr.find('.cotizacionasiento').val('1,00');
			var moneda = linea.moneda_id || $('#moneda_id').val() || '';
			if (moneda) {
				$tr.find('.monedaasiento').val(String(moneda));
			}
			var ccId = guardada && guardada.cc ? guardada.cc : (linea.centrocosto_id || '');
			var ccTexto = guardada && guardada.ccTexto ? guardada.ccTexto : (linea.centrocosto_etiqueta || ccId);
			var ccNum = parseInt(ccId, 10) || 0;
			if (ccNum > 0) {
				$tr.find('.centrocostoasiento').html(
					'<option value="' + ccNum + '" selected>' + $('<div>').text(ccTexto).html() + '</option>'
				);
			} else {
				$tr.find('.centrocostoasiento').html('<option value="0" selected></option>');
			}
			$tr.find('.centrocostoasiento_id_previo').val(ccNum > 0 ? String(ccNum) : '0');
			var cuentaParaCc = parseInt(cuentaId, 10) || 0;
			if (cuentaParaCc > 0 && typeof window.cargarCentrosCostoEnSelect === 'function') {
				window.cargarCentrosCostoEnSelect($tr.find('.centrocostoasiento'), cuentaParaCc, ccNum);
			}
			if (!cuentaId && linea.editable) {
				$tr.find('.codigoasiento').css('background', '#fff3cd').attr('title', 'Completá la cuenta de este neto');
			}
		});
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.initEnContenedor === 'function') {
			AsientoMontosFormato.initEnContenedor('#tbody-cuenta-asiento-table');
		}
		if (typeof window.sumaMontoAsiento === 'function') {
			window.sumaMontoAsiento();
		}
	}
	window.facturaPintarAsientoMostrador = facturaPintarAsientoMostrador;

	window.facturaAplicarAsientoMostrador = function (data) {
		if (!$('#asiento_mostrador_activo').length) {
			return;
		}
		var info = data && data.asiento_manual;
		var mostrar = !!(info && info.mostrar);
		var $solapa = $('#solapa-asiento-mostrador');
		if (!mostrar) {
			$('#asiento_mostrador_activo').val('0');
			window.facturaAsientoMostradorLineas = [];
			$('#tbody-cuenta-asiento-table').empty();
			$('#asiento-mostrador-aviso').hide().text('');
			$solapa.addClass('d-none');
			if ($('#botonform2').hasClass('active')) {
				$('#botonform1').trigger('click');
			}
			return;
		}
		$solapa.removeClass('d-none');
		$('#asiento_mostrador_activo').val('1');
		window.facturaAsientoMostradorLineas = info.lineas || [];
		facturaPintarAsientoMostrador(window.facturaAsientoMostradorLineas);
		var $aviso = $('#asiento-mostrador-aviso');
		if (info.aviso) {
			$aviso.text(info.aviso).show();
		} else {
			$aviso.hide().text('');
		}
	};

	function metaTipoFacturaMostrador() {
		var $el = $('#tipotransaccion_id');
		if (window.metaTipotransaccionVenta) {
			return window.metaTipotransaccionVenta($el);
		}
		if ($el.is('select')) {
			return $el.find('option:selected');
		}
		return $el;
	}

	function facturaTipoEsNotaCreditoMostrador() {
		var op = (metaTipoFacturaMostrador().attr('data-operacion') || '').toString().toUpperCase();
		return op === 'C';
	}
	window.facturaTipoEsNotaCreditoMostrador = facturaTipoEsNotaCreditoMostrador;

	function facturaTipoCodigoAfipMostrador() {
		var raw = (metaTipoFacturaMostrador().attr('data-codigo') || '').toString();
		var digits = raw.replace(/\D+/g, '');
		return digits ? parseInt(digits, 10) : 0;
	}

	function facturaTipoEsNcNdFceMostrador() {
		var cod = facturaTipoCodigoAfipMostrador();
		return [202, 203, 207, 208, 212, 213].indexOf(cod) >= 0;
	}

	function fceNcMostradorRefEsFce(ref) {
		return /^FCE\s+[A-Z]-/i.test($.trim(ref || ''));
	}

	window.actualizarFceNcMostrador = function () {
		var $wrap = $('#fce-nc-mostrador-wrap');
		if (!$wrap.length) {
			return;
		}
		var origenFce = String($wrap.attr('data-nc-origen-fce') || '0') === '1';
		var ref = $('#fce_comprobante_referenciado').val() || '';
		var esNce = facturaTipoEsNcNdFceMostrador();
		var mostrar = origenFce || facturaTipoEsNotaCreditoMostrador();
		$wrap.toggleClass('d-none', !mostrar);
		// NCE/NDE: FCE + anulación obligatorias. NC/ND FE: ref optativa; anulación solo si hay FCE.
		var exigirAsoc = esNce;
		var exigirAnulacion = esNce || fceNcMostradorRefEsFce(ref);
		$('#fce_comprobante_referenciado').prop('required', !!exigirAsoc);
		$('#fce_comprobante_referenciado_label').toggleClass('requerido', !!exigirAsoc);
		$('#fce_anulacion').prop('required', !!exigirAnulacion);
		$('#fce_anulacion_label').toggleClass('requerido', !!exigirAnulacion);
	};

	window.validarFceNcMostradorAntesSubmit = function () {
		var $wrap = $('#fce-nc-mostrador-wrap');
		if (!$wrap.length || $wrap.hasClass('d-none')) {
			return true;
		}
		var ref = $.trim($('#fce_comprobante_referenciado').val() || '');
		if (/^0+$/.test(ref)) {
			ref = '';
			$('#fce_comprobante_referenciado').val('');
		}
		var esNce = facturaTipoEsNcNdFceMostrador();

		if (esNce) {
			if (ref === '') {
				alert('La NCE/NDE requiere un comprobante FCE asociado.');
				$('#fce_comprobante_referenciado').focus();
				return false;
			}
			if (!fceNcMostradorRefEsFce(ref)) {
				alert('La NCE/NDE requiere asociar una FCE (ej. FCE A-00010-00000009).');
				$('#fce_comprobante_referenciado').focus();
				return false;
			}
			var anulNce = $.trim($('#fce_anulacion').val() || '').toUpperCase();
			if (anulNce !== 'S' && anulNce !== 'N') {
				alert('Indique anulación S/N (opcional ARCA 22).');
				$('#fce_anulacion').focus();
				return false;
			}
			return true;
		}

		if (ref === '') {
			return true;
		}
		if (fceNcMostradorRefEsFce(ref)) {
			var anul = $.trim($('#fce_anulacion').val() || '').toUpperCase();
			if (anul !== 'S' && anul !== 'N') {
				alert('Si asocia una FCE, indique anulación S/N (opcional ARCA 22).');
				$('#fce_anulacion').focus();
				return false;
			}
		}
		return true;
	};

	// Precio editable en NC o en factura: vale tanto para el proceso del listado como para
	// «Nuevo comprobante» con el tipo cambiado en pantalla.
	window.facturaAplicarPrecioEditableNc = function () {
		var proceso = ($('#formgeneral').attr('data-factura-proceso') || '');
		var esNc = proceso === 'nc' || facturaTipoEsNotaCreditoMostrador();
		var esNd = proceso === 'nd';
		var puedeNc = !!window.facturaPermisoModificarPrecioNc && esNc;
		var puedeFac = !!window.facturaPermisoModificarPrecioFactura
			&& !esNc
			&& !esNd
			&& !window.FL_FACTURA_LAYOUT_PEDIDO;
		window.facturaPuedeModificarPrecioNc = puedeNc;
		window.facturaPuedeModificarPrecioFactura = puedeFac;
		$('#itemspedido-table #tbody-tabla tr').each(function () {
			var $tr = $(this);
			var $precio = $tr.find('.precio');
			if (!$precio.length || $tr.hasClass('item-concepto-venta')) {
				return;
			}
			if (puedeNc) {
				if ($tr.hasClass('nc-linea-excluida')) {
					return;
				}
				$precio.prop('disabled', false).prop('readonly', false).removeAttr('readonly')
					.addClass('precio-nc-editable')
					.removeClass('precio-factura-editable')
					.attr('title', 'Precio editable en la nota de crédito');
			} else if (puedeFac) {
				$precio.prop('disabled', false).prop('readonly', false).removeAttr('readonly')
					.addClass('precio-factura-editable')
					.removeClass('precio-nc-editable')
					.attr('title', 'Precio editable en la factura');
			} else {
				$precio.removeClass('precio-nc-editable precio-factura-editable')
					.removeAttr('title');
				// Sin artículo (texto libre con alícuota) el precio se tipea: solo se bloquea la mercadería.
				if ($.trim($tr.find('.articulo_id').val() || '') !== '') {
					$precio.prop('readonly', true);
				}
			}
		});
	};
	window.facturaAplicarPrecioEditable = window.facturaAplicarPrecioEditableNc;

	$(function () {
		$(document).on('change', '#tipotransaccion_id', window.actualizarFceNcMostrador);
		$(document).on('input change', '#fce_comprobante_referenciado', window.actualizarFceNcMostrador);
		window.actualizarFceNcMostrador();

		$(document).on('change.precioEditableNc', '#tipotransaccion_id', function () {
			window.facturaAplicarPrecioEditableNc();
		});
		$(document).on('click.precioEditableNc', '#agrega_renglon', function () {
			window.setTimeout(window.facturaAplicarPrecioEditableNc, 0);
		});
		$(document).on('change.precioEditableNc', '#itemspedido-table .articulo_id, #itemspedido-table .codigoarticulo', function () {
			window.setTimeout(window.facturaAplicarPrecioEditableNc, 0);
			window.setTimeout(window.facturaAplicarPrecioEditableNc, 600);
		});
		window.facturaAplicarPrecioEditableNc();
		window.setTimeout(window.facturaAplicarPrecioEditableNc, 500);
	});
