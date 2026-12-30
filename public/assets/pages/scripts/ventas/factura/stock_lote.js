(function () {
	if (!window.FACTURA_STOCK_LOTE || !window.FACTURA_STOCK_LOTE.activo) {
		return;
	}

	var cfg = window.FACTURA_STOCK_LOTE;
	var moduloAbiertoId = parseInt(cfg.moduloAbiertoId, 10) || 30;
	var tallesCurva = [];
	var reabrirStockLoteTrasLote = false;

	window.payloadExtraConsultaDeposito = function () {
		return { ambito_deposito: cfg.ambitoDeposito || 'FABRICA' };
	};

	function token() {
		return $('#csrf_token').val() || $('meta[name="csrf-token"]').attr('content') || '';
	}

	function metaTipo() {
		var $el = $('#tipotransaccion_id');
		if (typeof window.metaTipotransaccionVenta === 'function') {
			return window.metaTipotransaccionVenta($el);
		}
		if ($el.is('select')) {
			return $el.find('option:selected');
		}
		return $el;
	}

	function esProcesoNcONd() {
		var form = document.getElementById('formgeneral');
		var proceso = form ? String(form.getAttribute('data-factura-proceso') || '') : '';
		if (proceso === 'nc' || proceso === 'nd') {
			return true;
		}
		if (typeof window.facturaTipoEsNotaCreditoMostrador === 'function'
			&& window.facturaTipoEsNotaCreditoMostrador()) {
			return true;
		}
		var op = (metaTipo().attr('data-operacion') || '').toString().toUpperCase();
		return op === 'C';
	}

	function actualizarVisibilidadBotones() {
		var mostrar = !esProcesoNcONd();
		$('.factura-abrir-stock-lote').toggleClass('d-none', !mostrar);
	}

	function $filaDestino() {
		var tr = $('#modalFacturaStockLote').data('tr');
		return tr ? $(tr) : $();
	}

	function renumerar() {
		$('#tbody-tabla tr').each(function (i) {
			$(this).find('.item').val(i + 1);
		});
	}

	function recalcular() {
		var $cantidad = $('#tbody-tabla .cantidad').first();
		if ($cantidad.length) {
			$cantidad.trigger('change');
		}
	}

	function avisoTrasCerrarModal(msg, $focus) {
		setTimeout(function () {
			alert(msg);
			if ($focus && $focus.length) {
				$focus.trigger('focus');
			}
		}, 0);
	}

	function escaparHtml(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function lineaVieneDePedido($tr) {
		var pc = parseInt($tr.find('.pedido_combinacion_id').val() || '0', 10) || 0;
		var picking = parseInt($tr.find('.picking_pedido_combinacion_id').val() || '0', 10) || 0;
		return pc > 0 || picking > 0;
	}

	function badgeTexto(combCodigo, lote, tallesNombres) {
		var txt = 'Comb ' + (combCodigo || '') + ' · lote ' + (lote || '');
		if (tallesNombres && tallesNombres.length) {
			txt += ' · talles ' + tallesNombres.join(', ');
		}
		return txt;
	}

	function curvaTienePares(raw) {
		var curva = parseCurva(raw);
		var k;
		for (k in curva) {
			if (Object.prototype.hasOwnProperty.call(curva, k) && Number(curva[k]) > 0) {
				return true;
			}
		}
		return false;
	}

	function parseCurva(raw) {
		if (!raw) {
			return {};
		}
		if (typeof raw === 'object') {
			return raw;
		}
		try {
			var decoded = JSON.parse(String(raw));
			return decoded && typeof decoded === 'object' ? decoded : {};
		} catch (e) {
			return {};
		}
	}

	function detalleGrupo(descripcion, combCodigo, lote, tallesNombres, variosPrecios) {
		var detalle = String(descripcion || '').trim();
		var comb = String(combCodigo || '').trim();
		if (comb !== '') {
			detalle += (detalle ? ' · ' : '') + comb;
		}
		detalle += (detalle ? ' · ' : '') + 'lote ' + (lote || '');
		if (variosPrecios && tallesNombres && tallesNombres.length) {
			detalle += ' · talles ' + tallesNombres.join(', ');
		}
		return detalle;
	}

	function agruparPorPrecio(filas) {
		var grupos = {};
		var orden = [];
		filas.forEach(function (fila) {
			var clave = Number(fila.precio || 0).toFixed(4) + '|' + String(fila.listaprecio_id || '');
			if (!grupos[clave]) {
				grupos[clave] = {
					articulo_id: fila.articulo_id,
					sku: fila.sku,
					descripcion_articulo: fila.descripcion,
					combinacion_id: fila.combinacion_id,
					combinacion_codigo: fila.combinacion_codigo,
					modulo_id: fila.modulo_id,
					lote: fila.lote,
					deposito_id: fila.deposito_id,
					ordentrabajo_id: fila.ordentrabajo_id,
					cantidad: 0,
					precio: fila.precio,
					listaprecio_id: fila.listaprecio_id,
					incluyeimpuesto: fila.incluyeimpuesto,
					moneda_id: fila.moneda_id,
					talles: [],
					curva: {}
				};
				orden.push(clave);
			}
			grupos[clave].cantidad += fila.cantidad;
			grupos[clave].curva[String(fila.talle_id)] = fila.cantidad;
			if (fila.talle_nombre) {
				grupos[clave].talles.push(fila.talle_nombre);
			}
		});
		var variosPrecios = orden.length > 1;
		return orden.map(function (clave) {
			var grupo = grupos[clave];
			grupo.varios_precios = variosPrecios;
			grupo.descripcion = detalleGrupo(
				grupo.descripcion_articulo,
				grupo.combinacion_codigo,
				grupo.lote,
				grupo.talles,
				variosPrecios
			);
			return grupo;
		});
	}

	function precargarCantidadesDesdeFila() {
		var $tr = $filaDestino();
		if (!$tr.length) {
			return;
		}
		var loteFila = String($tr.find('.lote_stock').val() || '').trim();
		var loteModal = String($('#factura_sl_lote').val() || '').trim();
		var combFila = parseInt($tr.find('.combinacion_id').val() || '0', 10) || 0;
		var combModal = parseInt($('#factura_sl_combinacion_id').val() || '0', 10) || 0;
		if (loteFila === '' || loteFila !== loteModal || combFila !== combModal) {
			return;
		}
		var curva = parseCurva($tr.find('.curva_stock').val() || '');
		$('#factura_sl_row_cantidades .sl-cant-talle').each(function () {
			var id = String($(this).attr('data-talle-id') || '');
			if (curva[id] != null && Number(curva[id]) > 0) {
				$(this).val(String(Math.round(Number(curva[id]))));
			}
		});
		sumarParesModal();
	}

	function sumarParesModal() {
		var tot = 0;
		$('#factura_sl_row_cantidades .sl-cant-talle').each(function () {
			var n = parseFloat($(this).val() || '0');
			if (!isNaN(n) && n > 0) {
				tot += n;
			}
		});
		$('#factura_sl_tot_pares').val(String(Math.round(tot)));
	}

	function depositoCabeceraId() {
		return parseInt($('#deposito_id').val() || '0', 10) || 0;
	}

	function textoDepositoCabecera() {
		var codigo = String($('#deposito_id_codigo').val() || '').trim();
		var nombre = String($('#deposito_id_descripcion').val() || '').trim();
		return (codigo + ' ' + nombre).trim();
	}

	function limpiarCurva() {
		tallesCurva = [];
		$('#factura_sl_thead_talles').html('<th class="factura-sl-curva-lbl">Talle</th><th class="text-muted">Elegí el lote para ver la curva.</th>');
		$('#factura_sl_row_saldos').html('<td class="factura-sl-curva-lbl">Saldo</td><td class="text-muted">Elegí el lote para ver el saldo.</td>');
		$('#factura_sl_row_cantidades').html('<td class="factura-sl-curva-lbl">Cantidad</td><td class="text-muted"></td>');
		$('#factura_sl_tot_pares').val('0');
		$('#factura_sl_aviso_precio').text('');
	}

	function limpiarLotesInline(msg) {
		$('#factura_sl_tbody_lotes').html(
			'<tr><td colspan="6" class="text-muted">' + escaparHtml(msg || 'Elegí la combinación para ver el stock de fábrica.') + '</td></tr>'
		);
	}

	function limpiarModal() {
		window.otCombinacionesLista = [];
		$('#factura_sl_combinacion_id').val('');
		$('#factura_sl_combinacion_codigo').val('');
		$('#factura_sl_combinacion_nombre').val('');
		$('#factura_sl_lote').val('');
		$('#factura_sl_lote_detalle').val('');
		$('#factura_sl_ordentrabajo_id').val('');
		$('#factura_sl_deposito_id').val('');
		$('#factura_sl_modulo_id').val('');
		$('#factura_sl_deposito_txt').text('');
		limpiarLotesInline();
		limpiarCurva();
	}

	function cargarCombinaciones(articuloId) {
		return $.get(carpetaBase + '/stock/leercombinaciones/' + articuloId).then(function (data) {
			var lista = [];
			$.each(data || [], function (_i, value) {
				lista.push({
					id: value.id,
					codigo: value.codigo || '',
					nombre: value.nombre || ''
				});
			});
			window.otCombinacionesLista = lista;
			return lista;
		});
	}

	function abrirModal($tr) {
		if (esProcesoNcONd()) {
			return;
		}
		if ($tr.hasClass('item-concepto-venta')) {
			alert('El lote y la curva se cargan en un renglón de mercadería.');
			return;
		}
		if (lineaVieneDePedido($tr)) {
			alert('Este renglón ya viene de un pedido. El lote se eligió al preparar el picking o la OT.');
			return;
		}
		var articuloId = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
		if (!(articuloId > 0)) {
			alert('Elegí primero el artículo del renglón.');
			$tr.find('.codigoarticulo').trigger('focus');
			return;
		}
		var sku = $tr.find('.codigoarticulo').val() || '';
		var desc = $tr.find('.descripcionarticulo').val() || '';
		if (String($tr.find('.lote_stock').val() || '').trim() !== '') {
			// Al reabrir, el detalle ya trae « · comb · lote N»: se saca para no repetirlo.
			desc = String(desc).split(' · ')[0];
		}
		limpiarModal();
		$('#factura_stock_lote_articulo_txt').text((sku + ' — ' + desc).replace(/^ — | — $/g, '') || ('Artículo #' + articuloId));
		$('#modalFacturaStockLote').data('tr', $tr.get(0));
		$('#modalFacturaStockLote').data('articulo-id', articuloId);
		$('#modalFacturaStockLote').data('sku', sku);
		$('#modalFacturaStockLote').data('descripcion', desc);

		var combId = parseInt($tr.find('.combinacion_id').val() || '0', 10) || 0;
		var lote = String($tr.find('.lote_stock').val() || '').trim();
		var depositoId = parseInt($tr.find('.deposito_linea').val() || '0', 10) || 0;
		var moduloId = parseInt($tr.find('.modulo_id').val() || '0', 10) || 0;
		var otId = parseInt($tr.find('.ordentrabajo_id').val() || '0', 10) || 0;

		$('#modalFacturaStockLote').modal('show');
		cargarCombinaciones(articuloId)
			.done(function (lista) {
				if (combId > 0) {
					var found = (lista || []).filter(function (c) { return parseInt(c.id, 10) === combId; })[0];
					if (found) {
						$('#factura_sl_combinacion_id').val(found.id);
						$('#factura_sl_combinacion_codigo').val(found.codigo || '');
						$('#factura_sl_combinacion_nombre').val(found.nombre || '');
					}
				}
				if (lote && lote !== '0' && depositoId > 0) {
					$('#factura_sl_lote').val(lote);
					$('#factura_sl_deposito_id').val(depositoId);
					$('#factura_sl_modulo_id').val(moduloId || '');
					$('#factura_sl_ordentrabajo_id').val(otId || '');
					cargarCurva();
				} else if (combId > 0) {
					cargarLotesInline(true);
				}
				setTimeout(function () {
					$('#factura_sl_combinacion_codigo').trigger('focus');
				}, 200);
			})
			.fail(function () {
				$('#modalFacturaStockLote').modal('hide');
				avisoTrasCerrarModal('No se pudieron cargar las combinaciones.');
			});
	}

	function contextoConsulta() {
		return {
			articuloId: parseInt($('#modalFacturaStockLote').data('articulo-id') || '0', 10) || 0,
			combinacionId: parseInt($('#factura_sl_combinacion_id').val() || '0', 10) || 0,
			sku: $('#modalFacturaStockLote').data('sku') || '',
			desc: $('#modalFacturaStockLote').data('descripcion') || '',
			comb: ($('#factura_sl_combinacion_codigo').val() || '') + ' ' + ($('#factura_sl_combinacion_nombre').val() || '')
		};
	}

	function pintarContextoLotes(data) {
		var ctx = contextoConsulta();
		var sku = (data && data.articulo_sku) ? String(data.articulo_sku) : ctx.sku;
		var desc = (data && data.articulo_descripcion) ? String(data.articulo_descripcion) : ctx.desc;
		var comb = (data && data.combinacion_nombre) ? String(data.combinacion_nombre) : String(ctx.comb || '').trim();
		var html = '<div class="clsp-banner">'
			+ '<div class="clsp-articulo">'
			+ (sku ? '<span class="clsp-sku">' + escaparHtml(sku) + '</span> — ' : '')
			+ escaparHtml(desc || 'Artículo')
			+ '</div>'
			+ (comb ? '<div class="clsp-meta">' + escaparHtml(comb) + '</div>' : '')
			+ '</div>';
		$('#consultalotesstockpicking-contexto').html(html);
	}

	function renderFilasLotes(filas, soloModulo) {
		var $tbody = $('#datoslotesstockpicking');
		$tbody.empty();
		if (!filas || !filas.length) {
			var hint = soloModulo
				? 'Sin lotes/OT con saldo para el módulo de la línea. Desmarcá «Solo módulo de la línea» para ver stock de otros módulos.'
				: 'Sin lotes/OT con saldo pendiente';
			$tbody.append('<tr><td colspan="7" class="text-center text-muted">' + hint + '</td></tr>');
			return;
		}
		$.each(filas, function (_i, fila) {
			var saldo = Number(fila.saldo || 0);
			var saldoTxt = saldo.toLocaleString('es-AR', { maximumFractionDigits: 0 });
			var moduloTxt = fila.modulo || (fila.modulo_id ? ('#' + fila.modulo_id) : '');
			var $tr = $('<tr/>');
			$tr.append($('<td/>').text(fila.lote || ''));
			var situacion = fila.situacion || '';
			var $sit = $('<td/>').text(situacion);
			if (fila.lista_entrega === false) {
				$sit.addClass('text-danger font-weight-bold');
			}
			$tr.append($sit);
			$tr.append($('<td/>').text(moduloTxt));
			$tr.append($('<td class="clsp-medidas"/>').text(fila.medidas || ''));
			$tr.append($('<td/>').text(fila.deposito || ''));
			$tr.append($('<td class="text-right"/>').html(
				'<strong style="font-size:1.1rem;color:#6E2C00;">' + escaparHtml(saldoTxt) + '</strong>'
			));
			if (fila.bloqueada) {
				$tr.addClass('text-muted');
				$tr.append($('<td class="text-nowrap small"/>').text(fila.bloqueada_motivo || 'Ya asignada a otro pedido'));
			} else {
				var $btn = $('<button type="button" class="btn btn-warning btn-sm eligeconsultalotesstockpicking">Elegir</button>');
				$btn.attr('data-lote', fila.lote || '');
				$btn.attr('data-deposito-id', parseInt(fila.deposito_id, 10) || 0);
				$btn.attr('data-deposito-etiqueta', fila.deposito || '');
				$btn.attr('data-origen', fila.origen === 'OT' ? 'OT' : 'L');
				$btn.attr('data-ordentrabajo-id', parseInt(fila.ordentrabajo_id, 10) || 0);
				$btn.attr('data-modulo-id', parseInt(fila.modulo_id, 10) || 0);
				$btn.attr('data-lista-entrega', fila.lista_entrega === false ? '0' : '1');
				$btn.attr('data-aviso-ot', fila.aviso_ot || '');
				$tr.append($('<td class="text-nowrap"/>').append($btn));
			}
			$tbody.append($tr);
		});
	}

	function buscarLotesStock(texto) {
		var ctx = contextoConsulta();
		if (ctx.articuloId <= 0 || ctx.combinacionId <= 0) {
			renderFilasLotes([]);
			$('#consultalotesstockpicking-contexto').html('<p class="clsp-error mb-0">Elegí artículo y combinación.</p>');
			return;
		}
		var soloModulo = $('#consultalotesstockpicking_solo_modulo').is(':checked');
		pintarContextoLotes(null);
		$('#datoslotesstockpicking').html(
			'<tr><td colspan="7" class="text-center text-muted"><i class="fa fa-spinner fa-spin"></i> Buscando…</td></tr>'
		);
		$.post(cfg.consultaLotes, {
			_token: token(),
			articulo_id: ctx.articuloId,
			combinacion_id: ctx.combinacionId,
			modulo_id: parseInt($('#factura_sl_modulo_id').val() || '0', 10) || 0,
			deposito_id: depositoCabeceraId(),
			solo_modulo_linea: soloModulo ? 1 : 0,
			texto: texto || ''
		}).done(function (data) {
			if (data && data.error) {
				renderFilasLotes([], soloModulo);
				$('#consultalotesstockpicking-contexto').html('<p class="clsp-error mb-0">' + escaparHtml(data.error) + '</p>');
				return;
			}
			pintarContextoLotes(data);
			renderFilasLotes((data && data.filas) || [], soloModulo);
		}).fail(function (xhr) {
			var msg = (xhr.responseJSON && xhr.responseJSON.error)
				? xhr.responseJSON.error
				: 'No se pudo consultar el stock';
			renderFilasLotes([], soloModulo);
			$('#consultalotesstockpicking-contexto').html('<p class="clsp-error mb-0">' + escaparHtml(msg) + '</p>');
		});
	}

	function abrirConsultaLotes() {
		var combId = parseInt($('#factura_sl_combinacion_id').val() || '0', 10) || 0;
		if (!(combId > 0)) {
			alert('Elegí la combinación antes de consultar el stock.');
			$('#factura_sl_combinacion_codigo').trigger('focus');
			return;
		}
		reabrirStockLoteTrasLote = true;
		$('#consultalotesstockpicking_solo_modulo').prop('checked', false);
		$('#consultalotesstockpicking').val('');
		$('#modalFacturaStockLote').modal('hide');
		setTimeout(function () {
			$('#consultalotesstockpickingModal').modal('show');
			buscarLotesStock('');
		}, 200);
	}

	function aplicarLoteElegido(fila) {
		var lote = String(fila.lote || '').trim();
		var depositoId = parseInt(fila.deposito_id || '0', 10) || 0;
		var moduloId = parseInt(fila.modulo_id || '0', 10) || 0;
		var otId = parseInt(fila.ordentrabajo_id || '0', 10) || 0;
		$('#factura_sl_lote').val(lote);
		$('#factura_sl_deposito_id').val(depositoId || '');
		$('#factura_sl_modulo_id').val(moduloId || '');
		$('#factura_sl_ordentrabajo_id').val(otId || '');
		$('#factura_sl_lote_detalle').val(fila.deposito || '');
		cargarCurva();
	}

	function renderLotesInline(filas) {
		var $tbody = $('#factura_sl_tbody_lotes').empty();
		if (!filas || !filas.length) {
			var depTxt = textoDepositoCabecera();
			$tbody.append(
				'<tr><td colspan="6" class="text-muted">Sin lotes de fábrica con saldo'
				+ (depTxt ? ' en ' + escaparHtml(depTxt) : '')
				+ '.</td></tr>'
			);
			return;
		}
		$.each(filas, function (_i, fila) {
			var saldo = Number(fila.saldo || 0);
			var $tr = $('<tr/>');
			$tr.append($('<td/>').text(fila.lote || ''));
			$tr.append($('<td/>').text(fila.modulo || ''));
			$tr.append($('<td/>').text(fila.medidas || ''));
			$tr.append($('<td/>').text(fila.deposito || ''));
			$tr.append($('<td class="text-right"/>').text(String(Math.round(saldo))));
			var $btn = $('<button type="button" class="btn btn-warning btn-sm factura-sl-elige-lote">Elegir</button>');
			$btn.data('fila', fila);
			if (fila.lista_entrega === false) {
				$tr.addClass('text-muted');
			}
			$tr.append($('<td class="text-nowrap"/>').append($btn));
			$tbody.append($tr);
		});
	}

	function cargarLotesInline(autoElegirUnico) {
		var ctx = contextoConsulta();
		var depId = depositoCabeceraId();
		var depTxt = textoDepositoCabecera();
		$('#factura_sl_deposito_txt').text(
			depTxt
				? 'Stock de fábrica en ' + depTxt + '.'
				: 'Elegí un depósito de fábrica en el comprobante.'
		);
		if (ctx.articuloId <= 0 || ctx.combinacionId <= 0) {
			limpiarLotesInline();
			return;
		}
		if (!(depId > 0)) {
			limpiarLotesInline('Elegí un depósito de fábrica en el comprobante.');
			return;
		}
		limpiarLotesInline('Buscando stock de fábrica…');
		$.post(cfg.consultaLotes, {
			_token: token(),
			articulo_id: ctx.articuloId,
			combinacion_id: ctx.combinacionId,
			deposito_id: depId,
			solo_modulo_linea: 0,
			texto: ''
		}).done(function (data) {
			if (data && data.error) {
				limpiarLotesInline(data.error);
				return;
			}
			var filas = (data && data.filas) || [];
			renderLotesInline(filas);
			if (autoElegirUnico && filas.length === 1 && filas[0].lista_entrega !== false) {
				aplicarLoteElegido(filas[0]);
			}
		}).fail(function (xhr) {
			var msg = (xhr.responseJSON && xhr.responseJSON.error)
				? xhr.responseJSON.error
				: 'No se pudo consultar el stock de fábrica.';
			limpiarLotesInline(msg);
		});
	}

	function pintarCurva(data) {
		var todos = (data && data.talles) ? data.talles : [];
		tallesCurva = todos.filter(function (t) {
			return Number(t.saldo || 0) > 0.0001;
		});
		var $head = $('#factura_sl_thead_talles').empty();
		var $saldos = $('#factura_sl_row_saldos').empty();
		var $cants = $('#factura_sl_row_cantidades').empty();
		if (!tallesCurva.length) {
			$head.append('<th class="factura-sl-curva-lbl">Talle</th><th class="text-danger">Sin talles con saldo en el lote</th>');
			$saldos.append('<td class="factura-sl-curva-lbl">Saldo</td><td></td>');
			$cants.append('<td class="factura-sl-curva-lbl">Cantidad</td><td></td>');
			return;
		}
		$head.append('<th class="factura-sl-curva-lbl">Talle</th>');
		$saldos.append('<td class="factura-sl-curva-lbl">Saldo</td>');
		$cants.append('<td class="factura-sl-curva-lbl">Cantidad</td>');
		tallesCurva.forEach(function (t, idx) {
			var nombre = t.nombre || t.talle_id;
			var saldo = Number(t.saldo || 0);
			$head.append($('<th class="text-center factura-sl-talle-col"></th>').text(nombre));
			$saldos.append($('<td class="text-center factura-sl-talle-col"></td>').text(String(Math.round(saldo))));
			var $inp = $('<input type="text" inputmode="numeric" autocomplete="off" class="form-control text-center sl-cant-talle">')
				.attr('data-talle-id', t.talle_id)
				.attr('data-talle-nombre', nombre)
				.attr('data-saldo', saldo)
				.attr('data-precio', t.precio || 0)
				.attr('data-listaprecio-id', t.listaprecio_id || '')
				.attr('data-incluyeimpuesto', t.incluyeimpuesto != null ? t.incluyeimpuesto : '')
				.attr('data-moneda-id', t.moneda_id || '')
				.val('');
			if (idx === 0) {
				$inp.attr('autofocus', 'autofocus');
			}
			$cants.append($('<td class="text-center factura-sl-talle-col"></td>').append($inp));
		});
		sumarParesModal();
	}

	function cargarCurva() {
		var articuloId = parseInt($('#modalFacturaStockLote').data('articulo-id') || '0', 10) || 0;
		var combId = parseInt($('#factura_sl_combinacion_id').val() || '0', 10) || 0;
		var lote = String($('#factura_sl_lote').val() || '').trim();
		var depositoId = parseInt($('#factura_sl_deposito_id').val() || '0', 10) || 0;
		var moduloId = parseInt($('#factura_sl_modulo_id').val() || '0', 10) || 0;
		var otId = parseInt($('#factura_sl_ordentrabajo_id').val() || '0', 10) || 0;
		if (!(combId > 0) || lote === '' || !(depositoId > 0)) {
			limpiarCurva();
			return;
		}
		$('#factura_sl_aviso_precio').text('Consultando curva…');
		$.post(cfg.curvaLote, {
			_token: token(),
			articulo_id: articuloId,
			combinacion_id: combId,
			modulo_id: moduloId,
			lote: lote,
			deposito_id: depositoId,
			ordentrabajo_id: otId,
			fecha: $('#fechafactura').val() || $('#fecha').val() || ''
		}).done(function (data) {
			if (data && data.error) {
				limpiarCurva();
				$('#factura_sl_aviso_precio').text(data.error);
				return;
			}
			if (data.modulo_id) {
				$('#factura_sl_modulo_id').val(data.modulo_id);
			}
			if (data.ordentrabajo_id) {
				$('#factura_sl_ordentrabajo_id').val(data.ordentrabajo_id);
			}
			var det = [];
			if (data.modulo) {
				det.push(data.modulo);
			}
			var depTxt = ((data.deposito_codigo || '') + ' ' + (data.deposito_nombre || '')).trim();
			if (depTxt) {
				det.push(depTxt);
			}
			$('#factura_sl_lote_detalle').val(det.join(' · '));
			pintarCurva(data);
			precargarCantidadesDesdeFila();
			$('#factura_sl_aviso_precio').text('');
			setTimeout(function () {
				$('#factura_sl_row_cantidades .sl-cant-talle').first().trigger('focus');
			}, 50);
		}).fail(function (xhr) {
			var msg = (xhr.responseJSON && xhr.responseJSON.error)
				? xhr.responseJSON.error
				: 'No se pudo leer la curva del lote.';
			limpiarCurva();
			$('#factura_sl_aviso_precio').text(msg);
		});
	}

	function aplicarFila($tr, datos) {
		$tr.attr('data-stock-lote-llenando', '1');
		$tr.find('.picking_pedido_combinacion_id, .picking_grupo_indice').val('');
		$tr.find('.pedido_combinacion_id, .ot_grupo_indice').val('');
		$tr.find('.ordentrabajo_id').val(datos.ordentrabajo_id || '');
		$tr.find('.articulo_id').val(datos.articulo_id || '');
		$tr.find('.articulo_id_previo, .articulo_id_previa').val(datos.articulo_id || '');
		$tr.find('.concepto_venta_id').val('');
		$tr.find('.codigoarticulo').val(datos.sku || '');
		$tr.find('.codigo_previo_articulo').val(datos.sku || '');
		$tr.find('.descripcionarticulo').val(datos.descripcion || '');
		$tr.find('.combinacion_id').val(datos.combinacion_id || '');
		$tr.find('.talle_id').val('');
		$tr.find('.modulo_id').val(datos.modulo_id || moduloAbiertoId);
		$tr.find('.lote_stock').val(datos.lote || '');
		$tr.find('.deposito_linea').val(datos.deposito_id || '');
		$tr.find('.curva_stock').val(JSON.stringify(datos.curva || {}));
		$tr.find('.cantidad').val(datos.cantidad != null ? datos.cantidad : '');
		$tr.find('.precio').val(datos.precio != null ? Number(datos.precio).toFixed(2) : '');
		if (datos.listaprecio_id) {
			$tr.find('.listaprecio_id').val(datos.listaprecio_id);
		}
		if (datos.incluyeimpuesto != null && datos.incluyeimpuesto !== '') {
			$tr.find('.incluyeimpuesto').val(datos.incluyeimpuesto);
		}
		if (datos.moneda_id) {
			$tr.find('.moneda_id').val(datos.moneda_id);
		}
		$tr.find('.cantidad').prop('readonly', true);
		if (typeof window.facturaAplicarPrecioEditableNc === 'function') {
			window.facturaAplicarPrecioEditableNc();
		} else if (!window.facturaPuedeModificarPrecioFactura) {
			$tr.find('.precio').prop('readonly', true);
		}
		$tr.find('.factura-ot-badge').text(badgeTexto(datos.combinacion_codigo, datos.lote, datos.talles || []));
		$tr.find('.factura-abrir-stock-lote').addClass('tiene-stock-lote');
		$tr.removeClass('item-concepto-venta');
		$tr.removeAttr('data-stock-lote-llenando');
	}

	function confirmar() {
		var $tr = $filaDestino();
		if (!$tr.length) {
			return;
		}
		var articuloId = parseInt($('#modalFacturaStockLote').data('articulo-id') || '0', 10) || 0;
		var combId = parseInt($('#factura_sl_combinacion_id').val() || '0', 10) || 0;
		var combCodigo = String($('#factura_sl_combinacion_codigo').val() || '').trim();
		var combNombre = String($('#factura_sl_combinacion_nombre').val() || '').trim();
		if (!(combId > 0)) {
			alert('Elegí la combinación (código + F1 / lupa).');
			$('#factura_sl_combinacion_codigo').trigger('focus');
			return;
		}
		var lote = String($('#factura_sl_lote').val() || '').trim();
		var depositoId = parseInt($('#factura_sl_deposito_id').val() || '0', 10) || 0;
		var moduloId = parseInt($('#factura_sl_modulo_id').val() || '0', 10) || moduloAbiertoId;
		var otId = parseInt($('#factura_sl_ordentrabajo_id').val() || '0', 10) || 0;
		if (lote === '' || lote === '0' || !(depositoId > 0)) {
			alert('Elegí el lote o la OT con F1 / lupa.');
			$('#factura_sl_lote').trigger('focus');
			return;
		}
		var filas = [];
		var errorSaldo = '';
		$('#factura_sl_row_cantidades .sl-cant-talle').each(function () {
			var cant = parseFloat($(this).val() || '0');
			if (isNaN(cant) || cant <= 0) {
				return;
			}
			if (Math.abs(cant - Math.round(cant)) > 0.001) {
				errorSaldo = 'La cantidad de cada talle va en pares enteros.';
				return;
			}
			cant = Math.round(cant);
			var saldo = parseFloat($(this).attr('data-saldo') || '0') || 0;
			var talleNombre = $(this).attr('data-talle-nombre') || '';
			if (cant - saldo > 0.0001) {
				errorSaldo = 'El talle ' + talleNombre + ' no tiene saldo suficiente en ese lote (hay ' + Math.round(saldo) + ').';
				return;
			}
			var talleId = parseInt($(this).attr('data-talle-id') || '0', 10) || 0;
			if (!(talleId > 0)) {
				return;
			}
			var precioTalle = parseFloat($(this).attr('data-precio') || '0') || 0;
			if (!(precioTalle > 0)) {
				errorSaldo = 'El talle ' + talleNombre + ' no tiene precio.';
				return;
			}
			filas.push({
				articulo_id: articuloId,
				sku: $('#modalFacturaStockLote').data('sku') || '',
				descripcion: $('#modalFacturaStockLote').data('descripcion') || '',
				combinacion_id: combId,
				combinacion_codigo: combCodigo || combNombre,
				talle_id: talleId,
				talle_nombre: talleNombre,
				modulo_id: moduloId,
				lote: lote,
				deposito_id: depositoId,
				ordentrabajo_id: otId,
				cantidad: cant,
				precio: precioTalle,
				listaprecio_id: $(this).attr('data-listaprecio-id') || '',
				incluyeimpuesto: $(this).attr('data-incluyeimpuesto'),
				moneda_id: $(this).attr('data-moneda-id') || ''
			});
		});
		if (errorSaldo) {
			alert(errorSaldo);
			return;
		}
		if (!filas.length) {
			alert('Indicá al menos un talle con cantidad mayor a cero.');
			$('#factura_sl_row_cantidades .sl-cant-talle').first().trigger('focus');
			return;
		}

		var grupos = agruparPorPrecio(filas);
		aplicarFila($tr, grupos[0]);
		for (var i = 1; i < grupos.length; i++) {
			$('#agrega_renglon').trigger('click');
			aplicarFila($('#tbody-tabla tr').last(), grupos[i]);
		}
		if (depositoId > 0 && !(parseInt($('#deposito_id').val() || '0', 10) > 0)) {
			$('#deposito_id').val(depositoId);
		}
		renumerar();
		actualizarVisibilidadBotones();
		$('#modalFacturaStockLote').modal('hide');
		recalcular();
	}

	function validarSubmitStockLote() {
		if (!window.FACTURA_STOCK_LOTE || !window.FACTURA_STOCK_LOTE.activo) {
			return true;
		}
		if (esProcesoNcONd()) {
			return true;
		}
		if (!(depositoCabeceraId() > 0)) {
			alert('Elegí un depósito de fábrica en el comprobante.');
			$('#deposito_id_codigo').trigger('focus');
			return false;
		}
		var ok = true;
		var $focus = null;
		$('#tbody-tabla tr').each(function () {
			var $tr = $(this);
			if ($tr.hasClass('nc-linea-excluida') || $tr.hasClass('item-concepto-venta')) {
				return;
			}
			var articuloId = parseInt($tr.find('.articulo_id').val() || '0', 10) || 0;
			if (!(articuloId > 0)) {
				return;
			}
			if (lineaVieneDePedido($tr)) {
				return;
			}
			var combId = parseInt($tr.find('.combinacion_id').val() || '0', 10) || 0;
			var talleId = parseInt($tr.find('.talle_id').val() || '0', 10) || 0;
			var lote = String($tr.find('.lote_stock').val() || '').trim();
			var depositoId = parseInt($tr.find('.deposito_linea').val() || '0', 10) || 0;
			var tieneCurva = curvaTienePares($tr.find('.curva_stock').val() || '');
			if (!(combId > 0) || (!(talleId > 0) && !tieneCurva) || lote === '' || lote === '0' || !(depositoId > 0)) {
				ok = false;
				if (!$focus) {
					$focus = $tr.find('.factura-abrir-stock-lote').length
						? $tr.find('.factura-abrir-stock-lote')
						: $tr.find('.codigoarticulo');
				}
			}
		});
		if (!ok) {
			alert('Cada renglón de mercadería tiene que salir de un lote con curva. Usá el botón de cubos: combinación, F1 de lote y talles.');
			if ($focus && $focus.length) {
				$focus.trigger('focus');
			}
			return false;
		}
		return true;
	}

	window.stockLoteValidarSubmit = validarSubmitStockLote;
	window.facturaStockLoteActualizarBotones = actualizarVisibilidadBotones;

	$(document).on('click', '.factura-abrir-stock-lote', function () {
		abrirModal($(this).closest('tr'));
	});

	$(document).on('input', '#factura_sl_row_cantidades .sl-cant-talle', sumarParesModal);
	$(document).on('keydown', '#factura_sl_row_cantidades .sl-cant-talle', function (e) {
		if (e.key !== 'Enter' && e.which !== 13) {
			return;
		}
		e.preventDefault();
		var $all = $('#factura_sl_row_cantidades .sl-cant-talle');
		var idx = $all.index(this);
		if (idx >= 0 && idx < $all.length - 1) {
			$all.eq(idx + 1).trigger('focus').trigger('select');
			return;
		}
		$('#factura_sl_confirmar').trigger('focus');
	});
	$(document).on('click', '#factura_sl_confirmar', confirmar);
	$(document).on('click', '#factura_sl_consulta_lote', abrirConsultaLotes);

	$(document).on('click', '.factura-sl-elige-lote', function () {
		var fila = $(this).data('fila') || {};
		if (fila.lista_entrega === false) {
			alert(fila.aviso_ot || 'La OT todavía no está lista para venta.');
			return;
		}
		aplicarLoteElegido(fila);
	});

	$(document).on('keydown', '#factura_sl_combinacion_codigo', function (e) {
		if (e.key === 'F1' || e.which === 112) {
			e.preventDefault();
			$(this).closest('.tm-combinacion-campo').find('.consultacombinacion').trigger('click');
			return;
		}
		if (e.key === 'Enter' || e.which === 13) {
			e.preventDefault();
			$('#factura_sl_lote').trigger('focus');
		}
	});

	$(document).on('keydown', '#factura_sl_lote', function (e) {
		if (e.key === 'F1' || e.which === 112) {
			e.preventDefault();
			abrirConsultaLotes();
			return;
		}
		if (e.key === 'Enter' || e.which === 13) {
			e.preventDefault();
			if (String($('#factura_sl_lote').val() || '').trim() !== ''
				&& parseInt($('#factura_sl_deposito_id').val() || '0', 10) > 0) {
				$('#factura_sl_row_cantidades .sl-cant-talle').first().trigger('focus');
			} else {
				abrirConsultaLotes();
			}
		}
	});

	$(document).on('combinacion:seleccionada', '#modalFacturaStockLote .tm-combinacion-campo', function (_e, data) {
		if (!data || data.todas) {
			return;
		}
		$('#factura_sl_lote').val('');
		$('#factura_sl_lote_detalle').val('');
		$('#factura_sl_ordentrabajo_id').val('');
		$('#factura_sl_deposito_id').val('');
		$('#factura_sl_modulo_id').val('');
		limpiarCurva();
		cargarLotesInline(true);
		setTimeout(function () {
			$('#factura_sl_lote').trigger('focus');
		}, 50);
	});

	$(document).on('click', '#consultalotesstockpickingModal .eligeconsultalotesstockpicking', function () {
		if (!$('#modalFacturaStockLote').length || !$('#modalFacturaStockLote').data('tr')) {
			return;
		}
		if (!reabrirStockLoteTrasLote) {
			return;
		}
		var $btn = $(this);
		if ($btn.attr('data-lista-entrega') === '0') {
			var aviso = $btn.attr('data-aviso-ot') || 'La OT todavía no está lista para venta.';
			$('#consultalotesstockpickingModal').modal('hide');
			avisoTrasCerrarModal(aviso, $('#factura_sl_lote'));
			return;
		}
		var lote = String($btn.attr('data-lote') || '').trim();
		var depositoId = parseInt($btn.attr('data-deposito-id') || '0', 10) || 0;
		var moduloId = parseInt($btn.attr('data-modulo-id') || '0', 10) || 0;
		var otId = parseInt($btn.attr('data-ordentrabajo-id') || '0', 10) || 0;
		var depTxt = $btn.attr('data-deposito-etiqueta') || '';
		$('#factura_sl_lote').val(lote);
		$('#factura_sl_deposito_id').val(depositoId || '');
		$('#factura_sl_modulo_id').val(moduloId || '');
		$('#factura_sl_ordentrabajo_id').val(otId || '');
		$('#factura_sl_lote_detalle').val(depTxt);
		reabrirStockLoteTrasLote = false;
		$('#consultalotesstockpickingModal').modal('hide');
		cargarCurva();
	});

	$(document).on('keyup', '#consultalotesstockpicking', function (e) {
		if (!reabrirStockLoteTrasLote) {
			return;
		}
		if (e.key === 'Enter' || e.which === 13) {
			return;
		}
		buscarLotesStock($(this).val());
	});

	$(document).on('keydown', '#consultalotesstockpicking', function (e) {
		if (!reabrirStockLoteTrasLote) {
			return;
		}
		if (e.key === 'Enter' || e.which === 13) {
			e.preventDefault();
			var $btn = $('#datoslotesstockpicking .eligeconsultalotesstockpicking').first();
			if ($btn.length) {
				$btn.trigger('click');
			}
		}
	});

	$(document).on('change', '#consultalotesstockpicking_solo_modulo', function () {
		if (!reabrirStockLoteTrasLote) {
			return;
		}
		buscarLotesStock($('#consultalotesstockpicking').val());
	});

	$(document).on('input', '#tbody-tabla .codigoarticulo', function () {
		var $tr = $(this).closest('tr');
		if ($tr.attr('data-stock-lote-llenando') === '1') {
			return;
		}
		if (String($tr.find('.combinacion_id').val() || '') === ''
			&& String($tr.find('.talle_id').val() || '') === ''
			&& String($tr.find('.lote_stock').val() || '') === ''
			&& String($tr.find('.curva_stock').val() || '') === '') {
			return;
		}
		if (lineaVieneDePedido($tr)) {
			return;
		}
		$tr.find('.combinacion_id, .talle_id, .modulo_id, .lote_stock, .deposito_linea, .curva_stock, .ordentrabajo_id').val('');
		$tr.find('.cantidad').prop('readonly', false);
		$tr.find('.factura-ot-badge').text('');
		$tr.find('.factura-abrir-stock-lote').removeClass('tiene-stock-lote');
	});

	$(document).on('change', '#tipotransaccion_id', actualizarVisibilidadBotones);
	$(document).on('click', '#agrega_renglon', function () {
		setTimeout(actualizarVisibilidadBotones, 0);
	});

	$('#consultalotesstockpickingModal').on('shown.bs.modal', function () {
		if (reabrirStockLoteTrasLote) {
			$('#consultalotesstockpicking').trigger('focus');
		}
	});

	$('#consultalotesstockpickingModal').on('hidden.bs.modal', function () {
		if (reabrirStockLoteTrasLote && $('#modalFacturaStockLote').data('tr')) {
			$('#modalFacturaStockLote').modal('show');
		}
		if (typeof window.liberarPantallaModalesBloqueados === 'function') {
			window.liberarPantallaModalesBloqueados();
		}
	});

	$('#modalFacturaStockLote').on('hidden.bs.modal', function () {
		if (typeof window.liberarPantallaModalesBloqueados === 'function') {
			window.liberarPantallaModalesBloqueados();
		}
	});

	$(function () {
		if (typeof window.activa_eventos_consultacombinacion === 'function') {
			window.activa_eventos_consultacombinacion();
		}
		actualizarVisibilidadBotones();
		setTimeout(actualizarVisibilidadBotones, 400);
	});
})();
