/**
 * Facturación mostrador: copiar los artículos de otro comprobante (de cualquier cliente).
 * Modal: buscar comprobante → vista previa de renglones → Aplicar.
 */
(function () {
	if (!window.FACTURA_COPIAR_ITEMS || !window.FACTURA_COPIAR_ITEMS.listar) {
		return;
	}

	var cfg = window.FACTURA_COPIAR_ITEMS;
	var buscarTimer = null;
	var xhrListar = null;
	var xhrPreview = null;
	var renglonesPreview = [];

	function esc(s) {
		return $('<div>').text(s == null ? '' : String(s)).html();
	}

	function fmtNum(n, dec) {
		return Number(n || 0).toLocaleString('es-AR', { minimumFractionDigits: dec, maximumFractionDigits: dec });
	}

	function esLayoutPedido() {
		return !!window.FL_FACTURA_LAYOUT_PEDIDO;
	}

	function clienteId() {
		return parseInt($('#cliente_id').val() || '0', 10) || 0;
	}

	function empresaId() {
		return parseInt($('#empresa_id').val() || '0', 10) || 0;
	}

	function textoAyuda() {
		return esLayoutPedido()
			? 'Los precios se vuelven a calcular con la lista de precios del cliente de esta factura (no se copian los del comprobante origen). Los renglones sin art\u00edculo (conceptos) no se copian.'
			: 'Se copian cantidad, descuento y precio del comprobante origen; pod\u00e9s editarlos despu\u00e9s. Los renglones sin art\u00edculo (conceptos) no se copian.';
	}

	function limpiarPreview(msg) {
		renglonesPreview = [];
		$('#factura-copiar-items-preview').html('<tr><td colspan="6" class="text-muted">' + esc(msg || '\u2014') + '</td></tr>');
		$('#factura_copiar_items_aplicar').prop('disabled', true);
	}

	function pintarListado(filas) {
		var $tb = $('#factura-copiar-items-tbody');
		if (!filas || !filas.length) {
			$tb.html('<tr><td colspan="4" class="text-muted">Sin resultados.</td></tr>');
			return;
		}
		var html = '';
		filas.forEach(function (f) {
			html += '<tr class="factura-copiar-items-fila" style="cursor:pointer;" data-id="' + f.id + '">'
				+ '<td class="text-nowrap">' + esc(f.codigo) + '</td>'
				+ '<td class="text-nowrap">' + esc(f.fecha) + '</td>'
				+ '<td title="' + esc(f.cliente) + '" style="max-width:190px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(f.cliente) + '</td>'
				+ '<td class="text-right">' + esc(f.renglones) + '</td>'
				+ '</tr>';
		});
		$tb.html(html);
	}

	function buscar() {
		if (xhrListar) {
			xhrListar.abort();
		}
		$('#factura-copiar-items-tbody').html('<tr><td colspan="4" class="text-muted">Buscando\u2026</td></tr>');
		xhrListar = $.ajax({
			url: cfg.listar,
			method: 'GET',
			dataType: 'json',
			data: {
				consulta: $('#factura_copiar_items_buscar').val() || '',
				solo_cliente: $('#factura_copiar_items_solo_cliente').is(':checked') ? 1 : 0,
				cliente_id: clienteId(),
				empresa_id: empresaId()
			}
		}).done(function (data) {
			pintarListado(data && data.filas ? data.filas : []);
		}).fail(function (xhr, estado) {
			if (estado === 'abort') {
				return;
			}
			$('#factura-copiar-items-tbody').html('<tr><td colspan="4" class="text-danger">No se pudo consultar.</td></tr>');
		});
	}

	function pintarPreview(data) {
		var cab = data.comprobante || {};
		$('#factura-copiar-items-cabecera').text(
			(cab.codigo || '') + ' \u00b7 ' + (cab.fecha || '') + ' \u00b7 ' + (cab.cliente || '') + ' \u00b7 Total ' + fmtNum(cab.total, 2)
		);
		renglonesPreview = data.renglones || [];
		if (!renglonesPreview.length) {
			limpiarPreview('El comprobante no tiene renglones.');
			return;
		}
		var html = '';
		var copiables = 0;
		renglonesPreview.forEach(function (r, i) {
			var chk = r.copiable
				? '<input type="checkbox" class="factura-copiar-items-chk" data-i="' + i + '" checked>'
				: '<input type="checkbox" disabled>';
			var estilo = r.copiable ? '' : ' class="text-muted" style="background:#f5f5f5;"';
			var desc = esc(r.descripcion || '');
			if (!r.copiable) {
				desc += ' <span class="badge badge-secondary">' + esc(r.motivo) + '</span>';
			} else {
				copiables++;
			}
			html += '<tr' + estilo + '>'
				+ '<td>' + chk + '</td>'
				+ '<td class="text-nowrap">' + esc(r.sku) + '</td>'
				+ '<td>' + desc + '</td>'
				+ '<td class="text-right">' + fmtNum(r.cantidad, 2) + ' ' + esc(r.unidadmedida) + '</td>'
				+ '<td class="text-right">' + fmtNum(r.precio, 2) + '</td>'
				+ '<td class="text-right">' + (r.descuento > 0 ? fmtNum(r.descuento, 2) : '') + '</td>'
				+ '</tr>';
		});
		$('#factura-copiar-items-preview').html(html);
		$('#factura_copiar_items_todos').prop('checked', true);
		$('#factura_copiar_items_aplicar').prop('disabled', copiables === 0);
	}

	function elegirComprobante(id) {
		if (xhrPreview) {
			xhrPreview.abort();
		}
		limpiarPreview('Cargando\u2026');
		xhrPreview = $.ajax({
			url: cfg.renglones.replace('__ID__', encodeURIComponent(id)),
			method: 'GET',
			dataType: 'json',
			data: { empresa_id: empresaId() }
		}).done(function (data) {
			if (!data || !data.ok) {
				limpiarPreview((data && data.mensaje) || 'No se pudo leer el comprobante.');
				return;
			}
			pintarPreview(data);
		}).fail(function (xhr, estado) {
			if (estado === 'abort') {
				return;
			}
			limpiarPreview('No se pudo leer el comprobante.');
		});
	}

	function filaVacia($tr) {
		return String($tr.find('.articulo_id').val() || '') === ''
			&& String($tr.find('.concepto_venta_id').val() || '') === ''
			&& String($tr.find('.codigoarticulo').val() || '').trim() === ''
			&& String($tr.find('.descripcionarticulo').val() || '').trim() === '';
	}

	function hayRenglonesCargados() {
		var hay = false;
		$('#tbody-tabla tr').each(function () {
			if (!filaVacia($(this))) {
				hay = true;
			}
		});
		return hay;
	}

	function filaDestino() {
		var $libre = $('#tbody-tabla tr').filter(function () {
			return filaVacia($(this));
		}).first();
		if ($libre.length) {
			return $libre;
		}
		$('#agrega_renglon').trigger('click');
		return $('#tbody-tabla tr').last();
	}

	function puedeSinCargo() {
		return String($('#template-renglon').html() || '').indexOf('botonsincargo') !== -1;
	}

	function llenarFila($tr, r) {
		var pedido = esLayoutPedido();

		$tr.find('.articulo_id').val(r.articulo_id);
		$tr.find('.articulo_id_previo, .articulo_id_previa').val(r.articulo_id);
		$tr.find('.concepto_venta_id').val('');
		$tr.find('.categoria_id').val(r.categoria_id || '');
		$tr.find('.subcategoria_id').val(r.subcategoria_id || '');
		$tr.find('.codigoarticulo').val(r.sku);
		$tr.find('.codigo_previo_articulo').val(r.sku);
		$tr.find('.descripcionarticulo').val(r.descripcion || '');
		$tr.find('.iiarticulo').val(r.sku);

		var aviso = '';
		var precioCero = Math.abs(r.precio) < 0.00001;

		if (pedido) {
			if (r.unidadmedida_id > 0 && $tr.find('.unidadmedida_id option[value="' + r.unidadmedida_id + '"]').length) {
				$tr.find('.unidadmedida_id').val(r.unidadmedida_id);
			}
			$tr.find('.unidadmedida').val(r.unidadmedida || '');
			$tr.find('.caja').val(r.caja > 0 ? r.caja : '');
			$tr.find('.pieza').val(r.pieza > 0 ? r.pieza : '');
			$tr.find('.kilo').val(r.cantidad);
			$tr.find('.cantidad').val(r.cantidad);

			if (r.descuentoventa_id) {
				if (typeof window.armaSelectDescuentoVenta === 'function') {
					window.armaSelectDescuentoVenta($tr.find('.descuentoventa_id')[0]);
				}
				$tr.find('.descuentoventa_id').val(String(r.descuentoventa_id));
				if (String($tr.find('.descuentoventa_id').val() || '') === String(r.descuentoventa_id)) {
					$tr.find('.descuentoventaanterior_id').val(r.descuentoventa_id);
					$tr.find('.descuentoventa_id').prop('disabled', true);
				} else {
					aviso = 'descuento';
				}
			} else if (r.descuento > 0) {
				aviso = 'descuento';
			}

			if (precioCero && puedeSinCargo()) {
				$tr.find('.sincargo').val('S');
				$tr.find('.precio').val(0);
				$tr.find('.codigoarticulo, .caja, .pieza, .kilo').prop('readonly', true);
				$tr.find('.unidadmedida_id, .descuentoventa_id').prop('readonly', true);
				$tr.find('.botonsincargo i').removeClass('text-primary').addClass('text-success');
			} else if (typeof window.asignaPrecio === 'function') {
				window.asignaPrecio($tr.find('.codigoarticulo')[0], r.articulo_id, null);
			}
		} else {
			$tr.find('.cantidad').val(r.cantidad);
			$tr.find('.descuento').val(r.descuento > 0 ? Number(r.descuento).toFixed(2) : '');
			$tr.find('.precio').val(Number(r.precio).toFixed(2));
			$tr.find('.incluyeimpuesto').val(r.incluyeimpuesto || '');
			if (r.moneda_id > 0) {
				$tr.find('.moneda_id').val(r.moneda_id);
			}
		}

		return aviso;
	}

	function renumerar() {
		$('#tbody-tabla tr').each(function (i) {
			$(this).find('.item').val(i + 1);
		});
	}

	function recalcular() {
		if (typeof window.sincronizarCantidadesItemsFactura === 'function' && esLayoutPedido()) {
			window.sincronizarCantidadesItemsFactura();
		}
		if (typeof window.sumarCantidadesFacturaBierzo === 'function') {
			window.sumarCantidadesFacturaBierzo();
		}
		if (typeof window.calculaFactura === 'function') {
			window.calculaFactura();
		}
	}

	function aplicar() {
		var elegidos = [];
		$('#factura-copiar-items-preview .factura-copiar-items-chk:checked').each(function () {
			var r = renglonesPreview[parseInt($(this).attr('data-i'), 10)];
			if (r && r.copiable) {
				elegidos.push(r);
			}
		});
		if (!elegidos.length) {
			alert('Marc\u00e1 al menos un art\u00edculo para copiar.');
			return;
		}
		if (esLayoutPedido() && clienteId() === 0) {
			alert('Eleg\u00ed primero el cliente: los precios se toman de su lista.');
			return;
		}

		var reemplazar = $('#factura_copiar_items_reemplazar').is(':checked');
		if (reemplazar && hayRenglonesCargados()
			&& !window.confirm('Se van a quitar los renglones ya cargados. \u00bfContinuar?')) {
			return;
		}
		if (reemplazar) {
			$('#tbody-tabla').empty();
			$('#agrega_renglon').trigger('click');
		}

		var conAviso = 0;
		elegidos.forEach(function (r) {
			var $tr = filaDestino();
			if (llenarFila($tr, r) !== '') {
				conAviso++;
			}
		});

		renumerar();
		recalcular();
		$('#modalFacturaCopiarItems').modal('hide');

		if (conAviso > 0) {
			window.setTimeout(function () {
				alert('Se copiaron ' + elegidos.length + ' rengl\u00f3n(es). En ' + conAviso
					+ ' el descuento del origen no pudo aplicarse con los descuentos disponibles: revis\u00e1 esos renglones.');
			}, 300);
		}
	}

	$(document).on('click', '#factura_copiar_items_abrir', function () {
		$('#factura_copiar_items_buscar').val('');
		$('#factura_copiar_items_reemplazar').prop('checked', false);
		$('#factura-copiar-items-cabecera').text('Eleg\u00ed un comprobante para ver sus art\u00edculos.');
		$('#factura-copiar-items-ayuda').text(textoAyuda());
		limpiarPreview();
		$('#modalFacturaCopiarItems').modal('show');
		buscar();
	});

	$(document).on('shown.bs.modal', '#modalFacturaCopiarItems', function () {
		$('#factura_copiar_items_buscar').trigger('focus');
	});

	$(document).on('input', '#factura_copiar_items_buscar', function () {
		clearTimeout(buscarTimer);
		buscarTimer = setTimeout(buscar, 300);
	});

	$(document).on('keydown', '#factura_copiar_items_buscar', function (e) {
		if (e.key === 'Enter') {
			e.preventDefault();
			clearTimeout(buscarTimer);
			buscar();
		}
	});

	$(document).on('click', '#factura_copiar_items_buscar_btn', buscar);
	$(document).on('change', '#factura_copiar_items_solo_cliente', buscar);

	$(document).on('click', '#factura-copiar-items-tbody .factura-copiar-items-fila', function () {
		$('#factura-copiar-items-tbody .factura-copiar-items-fila').removeClass('table-active');
		$(this).addClass('table-active');
		elegirComprobante($(this).attr('data-id'));
	});

	$(document).on('change', '#factura_copiar_items_todos', function () {
		$('#factura-copiar-items-preview .factura-copiar-items-chk').prop('checked', $(this).is(':checked'));
	});

	$(document).on('click', '#factura_copiar_items_aplicar', aplicar);
})();
