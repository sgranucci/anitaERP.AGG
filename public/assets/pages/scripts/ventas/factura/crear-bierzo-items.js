// Grilla de ítems estilo pedido (EL BIERZO) en factura/crear

(function () {
	'use strict';

	if (!window.FL_FACTURA_LAYOUT_PEDIDO) {
		return;
	}

	var flSaltarFocusDescuentoFactura = false;
	var flAgregarRenglonTrasDescuentoFactura = false;

	function sincronizarCantidadRenglon($tr) {
		var kilo = ($tr.find('.kilo').val() || '').toString().replace(',', '.');
		$tr.find('.cantidad').val(kilo);
	}

	function sincronizarCantidadesItemsFactura() {
		$('#tbody-tabla tr.item-pedido').each(function () {
			sincronizarCantidadRenglon($(this));
		});
	}

	window.sincronizarCantidadesItemsFactura = sincronizarCantidadesItemsFactura;

	function sumaCampoCantidadFactura(selector) {
		var total = 0;
		$('#tbody-tabla tr').not('.nc-linea-excluida').each(function () {
			if (selector === '.kilo' && $(this).attr('data-suma-kilos') === '0') {
				return;
			}
			$(this).find(selector).each(function () {
				var n = parseFloat(String($(this).val() || '').replace(',', '.'));
				if (!isNaN(n)) {
					total += n;
				}
			});
		});
		return total;
	}

	function sumarCantidadesFacturaBierzo() {
		if (!$('#factura-totales-cantidad').length) {
			return;
		}
		var fmt = typeof window.facturaFmtImporteTotal === 'function'
			? window.facturaFmtImporteTotal
			: function (n) {
				return Number(n || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			};
		$('#totalcajasfactura').val(fmt(sumaCampoCantidadFactura('.caja')));
		$('#totalunidadesfactura').val(fmt(sumaCampoCantidadFactura('.pieza')));
		$('#totalkilosfactura').val(fmt(sumaCampoCantidadFactura('.kilo')));
	}

	window.sumarCantidadesFacturaBierzo = sumarCantidadesFacturaBierzo;

	$(document).on('input.facturaTotalesCantidad change.facturaTotalesCantidad', '#tbody-tabla .caja, #tbody-tabla .pieza, #tbody-tabla .kilo', function () {
		sumarCantidadesFacturaBierzo();
	});

	$(function () {
		sumarCantidadesFacturaBierzo();
	});

	window.asignaPrecio = function (ptr, Particulo_id, Ptalle_id) {
		var esNc = $('#formgeneral').attr('data-factura-proceso') === 'nc';
		// NC sin permiso: no traer precio de lista (las líneas vienen de la factura).
		// Con permiso: sí, para poder cargar un artículo nuevo y editar el precio.
		if (esNc && !window.facturaPuedeModificarPrecioNc) {
			return;
		}

		var cliente_id = $('#cliente_id').val();
		var codigoCliente = ($('#codigocliente').val() || '').toString().trim();
		var articulo_id = $(ptr).parents('tr').find('.articulo_id').val();

		if ((!codigoCliente && !cliente_id) || !articulo_id) {
			return;
		}

		if ($(ptr).parents('tr').find('.sincargo').val() === 'S') {
			return;
		}

		var claveCliente = codigoCliente || cliente_id;

		$.get(carpetaBase + '/stock/asignapreciocliente/' + articulo_id + '/' + encodeURIComponent(claveCliente), function (data) {
			var prec = $.map(data, function (value) {
				return [value];
			});
			var precio, listaprecio_id, incluyeimpuesto, moneda_id;

			$.each(prec, function (index, value) {
				precio = parseFloat(value.precio);
				listaprecio_id = value.listaprecio_id;
				incluyeimpuesto = value.incluyeimpuesto;
				moneda_id = value.moneda_id;
			});

			var $trPrecio = $(ptr).parents('tr');

			if ($trPrecio.find('.sincargo').val() === 'S') {
				return;
			}

			if (!window.listaprecioIdEsValidoLineaVentas(listaprecio_id)) {
				var skuPrecio = ($trPrecio.find('.codigoarticulo, .codigoarticulolocal').first().val() || '').trim();
				window.limpiarLineaArticuloSinListaprecio($trPrecio, skuPrecio);

				return;
			}

			var $precio = $trPrecio.find('.precio');
			if (typeof precio !== 'string') {
				$precio.val(redondearDecimales(precio, 2));
			} else {
				$precio.val(precio);
			}

			$trPrecio.find('.listaprecio_id').val(listaprecio_id);
			$trPrecio.find('.incluyeimpuesto').val(incluyeimpuesto);
			$trPrecio.find('.moneda_id').val(moneda_id);

			if (typeof window.facturaAplicarPrecioEditableNc === 'function') {
				window.facturaAplicarPrecioEditableNc();
			}
			if (window.facturaPuedeModificarPrecioNc) {
				$precio.prop('disabled', false).prop('readonly', false).removeAttr('readonly');
				$precio.addClass('precio-nc-editable');
				$precio.attr('data-precio-origen', $.trim($precio.val() || ''));
				$precio.attr('title', 'Precio editable en la nota de crédito');
			}

			if (typeof calculaFactura === 'function') {
				calculaFactura();
			}
		});
	};

	window.armaSelectDescuentoVenta = function (ptr) {
		var categoria_secos_id = $('#categoria_secos_id').val();
		var subcategoria_tira_id = $('#subcategoria_tira_id').val();
		var categoria_id = $(ptr).parents('tr').find('.categoria_id').val();
		var subcategoria_id = $(ptr).parents('tr').find('.subcategoria_id').val();

		if (categoria_id == categoria_secos_id && subcategoria_id == subcategoria_tira_id) {
			$(ptr).parents('tr').find('.descuentoventa_id option[value="3"]').remove();
			$(ptr).parents('tr').find('.descuentoventa_id option[value="4"]').remove();
		}
	};

	function marcarCambioCantidadFactura($el) {
		$el.data('facturaCambioLock', Date.now());
		setTimeout(function () {
			$el.removeData('facturaCambioLock');
		}, 400);
	}

	function esCambioCantidadFacturaDuplicado($el) {
		var t = $el.data('facturaCambioLock');
		return !!t && (Date.now() - t) < 400;
	}

	function dispararCambioCampoFactura(el) {
		$(el).trigger('change');
	}

	function reseteaDescuentoFilaFactura($tr) {
		$tr.find('.descuentoventa_id').val('').prop('disabled', false);
		$tr.find('.descuentoventaanterior_id').val('');
	}

	function marcaDescuentoFactura() {
		$('#tbody-tabla .descuentoventa_id').each(function () {
			if (parseInt($(this).val(), 10) > 0) {
				$(this).prop('disabled', true);
			}
		});
	}

	function facturaKilosFinalesBonificacionIncluida() {
		return $('#factura_kilos_finales_bonificacion').length > 0
			&& $('#factura_kilos_finales_bonificacion').is(':checked');
	}

	window.facturaKilosFinalesBonificacionIncluida = facturaKilosFinalesBonificacionIncluida;

	function redondeaCajaFactura(ptr, opcion, comoPedido) {
		var caja = $(ptr).parents('tr').find('.caja').val();
		var pieza = $(ptr).parents('tr').find('.pieza').val();
		var kilo = $(ptr).parents('tr').find('.kilo').val();
		var articulo_id = $(ptr).parents('tr').find('.articulo_id').val();
		var descuentoventa_id = $(ptr).parents('tr').find('.descuentoventa_id').val();
		var unidadmedida = $(ptr).parents('tr').find('.unidadmedida').val();
		var kilosFinales = opcion === 4 && facturaKilosFinalesBonificacionIncluida();

		if (caja === '') {
			caja = 0;
		}
		if (pieza === '') {
			pieza = 0;
		}
		if (kilo === '') {
			kilo = 0;
		}
		if (descuentoventa_id === '') {
			descuentoventa_id = 0;
		}

		if (typeof window.filaEsConceptoVenta === 'function' && window.filaEsConceptoVenta($(ptr).closest('tr'))) {
			sincronizarCantidadRenglon($(ptr).closest('tr'));
			if (typeof calculaFactura === 'function') {
				calculaFactura();
			}
			return;
		}

		if (opcion > 0 && articulo_id > 0) {
			var url = carpetaBase + '/stock/redondeacaja/' + articulo_id + '/' + encodeURIComponent(unidadmedida || 'KG') + '/' + caja + '/' + pieza + '/' + kilo + '/' + descuentoventa_id + '/' + opcion;
			var params = [];
			// El pedido, al elegir el descuento, redondea a caja. El resto de la factura mostrador no.
			// Con kilos finales no completar a caja: lo tipeado ya es lo pesado/entregado.
			if (!comoPedido || kilosFinales) {
				params.push('sin_redondeo_caja=1');
			}
			if (kilosFinales) {
				params.push('kilos_finales=1');
			}
			if (params.length) {
				url += '?' + params.join('&');
			}

			$.get(url, function (data) {
				var cajaR = typeof data.caja !== 'string' ? redondearDecimales(data.caja, 2) : data.caja;
				var piezaR = typeof data.pieza !== 'string' ? redondearDecimales(data.pieza, 2) : data.pieza;
				var kiloR = typeof data.kilo !== 'string' ? redondearDecimales(data.kilo, 2) : data.kilo;

				$(ptr).parents('tr').find('.caja').val(cajaR);
				$(ptr).parents('tr').find('.pieza').val(piezaR);
				$(ptr).parents('tr').find('.kilo').val(kiloR);

				sincronizarCantidadRenglon($(ptr).parents('tr'));

				if (flAgregarRenglonTrasDescuentoFactura) {
					flAgregarRenglonTrasDescuentoFactura = false;
					agregarRenglonFacturaTrasDescuento($(ptr).parents('tr'));
				} else if (flSaltarFocusDescuentoFactura) {
					var $kilo = $(ptr).parents('tr').find('.kilo');

					if ($kilo.length && !$kilo.prop('readonly')) {
						$kilo.focus().select();
					}

					flSaltarFocusDescuentoFactura = false;
				} else {
					$(ptr).parents('tr').find('.descuentoventa_id').focus();
				}

				if (typeof calculaFactura === 'function') {
					calculaFactura();
				}
			});
		} else if (flAgregarRenglonTrasDescuentoFactura) {
			flAgregarRenglonTrasDescuentoFactura = false;
			agregarRenglonFacturaTrasDescuento($(ptr).parents('tr'));
		}
	}

	function liberarLineaSinCargoFactura($tr) {
		$tr.find('.sincargo').val('N');
		$tr.find('.codigoarticulo, .caja, .pieza, .kilo').prop('readonly', false);
		$tr.find('.unidadmedida_id, .descuentoventa_id').prop('readonly', false);
		$tr.find('.botonsincargo i').removeClass('text-success').addClass('text-primary');
	}

	function marcarLineaSinCargoFactura($tr, recalcular) {
		$tr.find('.sincargo').val('S');
		$tr.find('.precio').val(0);
		$tr.find('.codigoarticulo, .caja, .pieza, .kilo').prop('readonly', true);
		$tr.find('.unidadmedida_id, .descuentoventa_id').prop('readonly', true);
		$tr.find('.botonsincargo i').removeClass('text-primary').addClass('text-success');
		sincronizarCantidadRenglon($tr);

		if (recalcular && typeof calculaFactura === 'function') {
			calculaFactura();
		}
	}

	function controlDescuentoFactura(ptr) {
		var topedescuento = parseFloat($('#topedescuento').val());
		if (!topedescuento || topedescuento <= 0) {
			return true;
		}
		var articuloDescuento_id = $(ptr).parents('tr').find('.articulo_id').val();
		var kiloActual = parseFloat(($(ptr).parents('tr').find('.kilo').val() || '0').toString().replace(',', '.'));
		var totalKiloConCargo = 0;
		var totalKiloSinCargo = kiloActual;
		var itemActual = $(ptr).parents('tr').find('.item').val();

		$('#tbody-tabla .articulo_id').each(function () {
			var articulo_id = $(this).val();
			var sinCargo = $(this).parents('tr').find('.sincargo').val();
			var item = $(this).parents('tr').find('.item').val();

			if (articulo_id == articuloDescuento_id && item != itemActual) {
				var kilo = parseFloat(($(this).parents('tr').find('.kilo').val() || '0').toString().replace(',', '.'));

				if (kilo >= 0 && kilo <= 99999999) {
					if (sinCargo == 'N') {
						totalKiloConCargo += kilo;
					} else {
						totalKiloSinCargo += kilo;
					}
				}
			}
		});

		if (totalKiloConCargo > 0) {
			var diferencia = totalKiloSinCargo / totalKiloConCargo * 100;

			if (diferencia > topedescuento) {
				var dif = typeof redondearDecimales === 'function' ? redondearDecimales(diferencia, 2) : diferencia.toFixed(2);

				alert('No puede tener artículos sin cargo por mas del ' + topedescuento + '%. Kilos ' + totalKiloConCargo + ' Sin Cargo ' +
					totalKiloSinCargo + ' Diferencia ' + dif + '%');

				return false;
			}
		}

		return true;
	}

	window.activa_eventosFacturaBierzo = function (flInicio) {
		$(document).off('change.ocPedidoCodigoLocal', '.codigoarticulolocal');
		$('.unidadmedida_id').off('change.facturaBierzo');
		$('.caja').off('change.facturaBierzo');
		$('.pieza').off('change.facturaBierzo');
		$('.kilo').off('change.facturaBierzo');
		$('.descuentoventa_id').off('change.facturaBierzo');
		$(document).off('change.facturaBierzo', '#itemspedido-table .precio');
		$('#puntoventa_id').off('change.facturaBierzo');

		activa_eventos_consultacliente();
		activa_eventos_consultaarticulo();
		if ($('#codigotransporte').length && typeof activa_eventos_consultatransporte === 'function') {
			activa_eventos_consultatransporte();
		}

		$(document).off('change.ocPedidoCodigoLocal', '.codigoarticulolocal').on('change.ocPedidoCodigoLocal', '.codigoarticulolocal', function (event) {
			event.preventDefault();
			var articulo_ant = $(this).parents('tr').find('.articulo_id_previa').val();
			var articulo_nuevo = $(this).parents('tr').find('.articulo_id').val();

			if (articulo_nuevo != articulo_ant) {
				var $trCodigo = $(this).parents('tr');
				liberarLineaSinCargoFactura($trCodigo);
				$trCodigo.find('.caja').val('');
				$trCodigo.find('.pieza').val('');
				$trCodigo.find('.kilo').val('');
				reseteaDescuentoFilaFactura($trCodigo);
				$trCodigo.find('.articulo_id_previa').val(articulo_nuevo);
			}
		});

		$('.unidadmedida_id').on('change.facturaBierzo', function () {
			var $trUm = $(this).parents('tr');
			$trUm.find('.caja').val('');
			$trUm.find('.pieza').val('');
			$trUm.find('.kilo').val('');
			reseteaDescuentoFilaFactura($trUm);

			var unidadmedida = $(this).find('option:selected').text();
			$(this).parents('tr').find('.unidadmedida').val(unidadmedida);

			if (typeof enfocarCantidadLineaArticulo === 'function') {
				enfocarCantidadLineaArticulo($(this).parents('tr'), unidadmedida);
			} else if (typeof unidadMedidaEsKilos === 'function' && unidadMedidaEsKilos(unidadmedida)) {
				$(this).parents('tr').find('.kilo').focus();
			} else if (unidadmedida.toUpperCase() === 'CAJ') {
				$(this).parents('tr').find('.caja').focus();
			} else if (unidadmedida.toUpperCase() === 'UN') {
				$(this).parents('tr').find('.pieza').focus();
			} else {
				$(this).parents('tr').find('.kilo').focus();
			}
		});

		$('.caja').on('change.facturaBierzo', function () {
			if (esCambioCantidadFacturaDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadFactura($(this));
			redondeaCajaFactura(this, 1);
		});

		$('.pieza').on('change.facturaBierzo', function () {
			if (esCambioCantidadFacturaDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadFactura($(this));
			redondeaCajaFactura(this, 2);
		});

		$('.kilo').on('change.facturaBierzo', function () {
			if (esCambioCantidadFacturaDuplicado($(this))) {
				return;
			}
			marcarCambioCantidadFactura($(this));
			redondeaCajaFactura(this, 3);
		});

		$('.descuentoventa_id').on('change.facturaBierzo', function () {
			var categoria_secos_id = $('#categoria_secos_id').val();
			var subcategoria_maquina_id = $('#subcategoria_maquina_id').val();
			var subcategoria_tira_id = $('#subcategoria_tira_id').val();
			var categoria_id = $(this).parents('tr').find('.categoria_id').val();
			var subcategoria_id = $(this).parents('tr').find('.subcategoria_id').val();
			var pieza = $(this).parents('tr').find('.pieza').val();
			var selectDescuento = $(this).parents('tr').find('.descuentoventa_id option:selected').text();
			var cantidadDescuento = selectDescuento.substring(0, 2);

			if (categoria_id == categoria_secos_id && subcategoria_id == subcategoria_maquina_id &&
				parseFloat(pieza) < parseFloat(cantidadDescuento)) {
				flAgregarRenglonTrasDescuentoFactura = false;
				alert('No puede usar descuento mayor a las piezas pedidas. Descuento Piezas ' + cantidadDescuento + ' Piezas ' + pieza);
				reseteaDescuentoFilaFactura($(this).parents('tr'));
				return;
			}

			$(this).parents('tr').find('.descuentoventaanterior_id').val($(this).val());
			$(this).prop('disabled', true);
			// Igual que el pedido: el bonus se calcula por pieza y, si la unidad es caja, completa cajas.
			// Con «Kilos finales…» tildado: no completa cajas; el backend detrae y reaplica el mismo cálculo.
			redondeaCajaFactura(this, 4, true);
		});

		$(document).on('change.facturaBierzo', '#itemspedido-table .precio', function () {
			if (typeof calculaFactura === 'function') {
				calculaFactura();
			}
		});

		$(document).off('click.facturaBierzo', '#itemspedido-table .botonsincargo');
		$(document).on('click.facturaBierzo', '#itemspedido-table .botonsincargo', function () {
			var $tr = $(this).parents('tr');
			var kilo = parseFloat(($tr.find('.kilo').val() || '0').toString().replace(',', '.'));
			var articulo_id = $tr.find('.articulo_id').val();

			if (!(kilo > 0) || !(articulo_id > 0)) {
				return;
			}
			if (typeof window.filaEsConceptoVenta === 'function' && window.filaEsConceptoVenta($tr)) {
				return;
			}

			$tr.find('.sincargo').val('S');

			if (controlDescuentoFactura(this)) {
				marcarLineaSinCargoFactura($tr, true);
			} else {
				$tr.find('.sincargo').val('N');
			}
		});

		$('#tbody-tabla tr.item-pedido').each(function () {
			if ($(this).find('.sincargo').val() === 'S') {
				marcarLineaSinCargoFactura($(this), false);
			}
		});

		$('#puntoventa_id').on('change.facturaBierzo', function (event) {
			event.preventDefault();
			var puntoventa_id = $(this).val();

			if (!puntoventa_id) {
				return;
			}

			$.get(carpetaBase + '/ventas/leeunpuntoventa/' + puntoventa_id, function (data) {
				$('#actividad_arca_id').val(data.actividad_arca_id);
				$('#actividad_arca_id').attr('readonly', data.actividad_arca_id > 0);
			});

			if (typeof leePuntoVenta === 'function') {
				leePuntoVenta(puntoventa_id);
			}

			if (typeof guardarPreferenciasFactura === 'function') {
				guardarPreferenciasFactura();
			}
		});

		marcaDescuentoFactura();
	};

	window.enfocarPrimerCampoItemsFactura = function () {
		var $codigo = $('#itemspedido-table tr.item-pedido .codigoarticulo').first();

		if ($codigo.length) {
			$codigo.focus();
		}
	};

	// Enter como Tab (misma lógica que pedidos)
	function esCampoFacturaEnfocable(el) {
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

	function obtenerCamposFacturaEnfocables() {
		var nodos = document.querySelectorAll(
			'#formgeneral input:not([type="hidden"]):not([readonly]):not([disabled]), ' +
			'#formgeneral select:not([disabled])'
		);
		return Array.prototype.filter.call(nodos, esCampoFacturaEnfocable);
	}

	function focuseCampoFactura(el) {
		if (!el || !esCampoFacturaEnfocable(el)) {
			return;
		}
		el.focus();
		if (el.tagName === 'INPUT' && (el.type === 'text' || el.type === '')) {
			el.select();
		}
	}

	function codigoArticuloSiguienteRenglonFactura($tr) {
		var $siguiente = $tr.nextAll('tr.item-pedido').first();
		if (!$siguiente.length) {
			return null;
		}
		var codigo = $siguiente.find('.codigoarticulo')[0];
		return codigo && esCampoFacturaEnfocable(codigo) ? codigo : null;
	}

	function obtenerSiguienteCampoFactura(actual) {
		var $actual = $(actual);
		var $tr = $actual.closest('#itemspedido-table tr.item-pedido');

		if ($tr.length) {
			if (actual.classList.contains('codigoarticulo') || actual.classList.contains('unidadmedida_id')) {
				return 'defer';
			}
			if (actual.classList.contains('caja') || actual.classList.contains('pieza')) {
				var $kilo = $tr.find('.kilo');
				if ($kilo.length && esCampoFacturaEnfocable($kilo[0])) {
					return 'redondea:kilo';
				}
				return 'redondea:descuento';
			}
			if (actual.classList.contains('kilo')) {
				return 'redondea:descuento';
			}
			if (actual.classList.contains('descuentoventa_id')) {
				var precioEl = $tr.find('.precio')[0];
				if (precioEl && window.facturaPuedeModificarPrecioNc && esCampoFacturaEnfocable(precioEl)) {
					return precioEl;
				}
				return codigoArticuloSiguienteRenglonFactura($tr);
			}
			if (actual.classList.contains('precio')) {
				return codigoArticuloSiguienteRenglonFactura($tr);
			}
		}

		var campos = obtenerCamposFacturaEnfocables();
		var indice = campos.indexOf(actual);
		if (indice >= 0 && indice < campos.length - 1) {
			return campos[indice + 1];
		}
		return null;
	}

	function obtenerCampoAnteriorFactura(actual) {
		var campos = obtenerCamposFacturaEnfocables();
		var indice = campos.indexOf(actual);

		if (indice > 0) {
			return campos[indice - 1];
		}

		return null;
	}

	function esSelectDescuentoFactura(el) {
		return !!(el && el.tagName === 'SELECT' && el.classList.contains('descuentoventa_id') && !el.disabled);
	}

	function opcionesNavegablesDescuentoFactura(select) {
		return Array.prototype.filter.call(select.options, function (opt) {
			return !opt.disabled;
		});
	}

	function navegarDescuentoFacturaConFlechas(event) {
		if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
			return;
		}
		if (!esSelectDescuentoFactura(event.target)) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		var select = event.target;
		var opts = opcionesNavegablesDescuentoFactura(select);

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

	function agregarRenglonFacturaTrasDescuento($tr) {
		if ($tr && $tr.length) {
			var $siguiente = $tr.nextAll('tr.item-pedido').first();
			var skuSiguiente = $siguiente.length
				? ($siguiente.find('.codigoarticulo').val() || '').trim()
				: '';

			if ($siguiente.length && !skuSiguiente) {
				var codigo = $siguiente.find('.codigoarticulo')[0];
				if (codigo && esCampoFacturaEnfocable(codigo)) {
					focuseCampoFactura(codigo);
					return;
				}
			}
		}

		if (typeof agregaRenglon === 'function') {
			agregaRenglon();
		}
	}

	function confirmarDescuentoFacturaConEnter(event) {
		if (!esSelectDescuentoFactura(event.target)) {
			return false;
		}

		event.preventDefault();
		event.stopPropagation();

		var $tr = $(event.target).closest('#itemspedido-table tr.item-pedido');

		if (!event.target.value) {
			agregarRenglonFacturaTrasDescuento($tr);
			return true;
		}

		flAgregarRenglonTrasDescuentoFactura = true;
		$(event.target).trigger('change');
		return true;
	}

	function hayModalFacturaAbierto() {
		return document.querySelector('.modal.show, .modal.in') !== null;
	}

	function eliminarRenglonFacturaSkuVacio($tr) {
		if (!$tr || !$tr.length) {
			return;
		}

		var $filas = $('#tbody-tabla tr.item-pedido');
		if ($filas.length <= 1) {
			var codigoUnico = $tr.find('.codigoarticulo')[0];
			if (codigoUnico && esCampoFacturaEnfocable(codigoUnico)) {
				focuseCampoFactura(codigoUnico);
			}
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

		if ($siguiente.length) {
			var codigoSig = $siguiente.find('.codigoarticulo')[0];
			if (codigoSig && esCampoFacturaEnfocable(codigoSig)) {
				focuseCampoFactura(codigoSig);
			}
			return;
		}

		var descuentoPrev = $previo.find('.descuentoventa_id')[0];
		if (descuentoPrev && esCampoFacturaEnfocable(descuentoPrev)) {
			focuseCampoFactura(descuentoPrev);
			return;
		}

		var codigoPrev = $previo.find('.codigoarticulo')[0];
		if (codigoPrev && esCampoFacturaEnfocable(codigoPrev)) {
			focuseCampoFactura(codigoPrev);
		}
	}

	function avanzarCampoFacturaConEnter(event) {
		if (event.key !== 'Enter' && event.which !== 13) {
			return;
		}
		if (!esCampoFacturaEnfocable(event.target)) {
			return;
		}
		if (confirmarDescuentoFacturaConEnter(event)) {
			return;
		}

		var $target = $(event.target);
		var $tr = $target.closest('#itemspedido-table tr.item-pedido');

		if ($tr.length && event.target.classList.contains('codigoarticulo')
			&& !(event.target.value || '').trim()
			&& !hayModalFacturaAbierto()) {
			event.preventDefault();
			event.stopPropagation();
			eliminarRenglonFacturaSkuVacio($tr);
			return;
		}

		event.preventDefault();

		var accion = obtenerSiguienteCampoFactura(event.target);

		if (accion === 'defer') {
			event.target.blur();
			return;
		}

		if (typeof accion === 'string' && accion.indexOf('redondea:') === 0) {
			flSaltarFocusDescuentoFactura = accion === 'redondea:kilo';
			if (accion === 'redondea:descuento' && !$tr.length) {
				flSaltarFocusDescuentoFactura = false;
			}
			// Enter en kilos/caja no cambia el valor (lo llenó el redondeo): blur no dispara
			// change y el foco se queda. trigger + lock evita el segundo change del blur.
			dispararCambioCampoFactura(event.target);
			return;
		}

		if ($tr.length && event.target.classList.contains('precio')) {
			dispararCambioCampoFactura(event.target);
		}

		if (accion) {
			focuseCampoFactura(accion);
		}
	}

	function retrocederCampoFacturaConFlechaArriba(event) {
		if (event.key !== 'ArrowUp' && event.which !== 38) {
			return;
		}
		if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) {
			return;
		}
		if (hayModalFacturaAbierto()) {
			return;
		}
		if (!esCampoFacturaEnfocable(event.target)) {
			return;
		}
		if (esSelectDescuentoFactura(event.target)) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		var anterior = obtenerCampoAnteriorFactura(event.target);
		if (anterior) {
			focuseCampoFactura(anterior);
		}
	}

	window.initFacturaEnterNavigation = function () {
		var form = document.getElementById('formgeneral');
		if (!form || form.dataset.facturaEnterNav) {
			return;
		}
		form.dataset.facturaEnterNav = '1';
		form.addEventListener('keydown', navegarDescuentoFacturaConFlechas, true);
		form.addEventListener('keydown', avanzarCampoFacturaConEnter, true);
		form.addEventListener('keydown', retrocederCampoFacturaConFlechaArriba, true);
	};

})();
