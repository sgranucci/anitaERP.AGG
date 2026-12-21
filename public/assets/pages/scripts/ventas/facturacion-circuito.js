/**
 * Filtro + autoasignación PV/tipo según circuito exportación vs local.
 * Fact admin / pedido / remito. No POS Ferli local ni gastro/estacionamiento AGG.
 *
 * Export: PV modo E/WSFEX + FAE/FAF (factura) + NCE/NDE/NCD (NC; NCD también local Ferli).
 */
(function (window, $) {
	'use strict';

	if (!$) {
		return;
	}

	var CODIGOS_AFIP_EXPORT = { 19: 1, 20: 1, 21: 1 };
	var ABREV_EXPORT_FACTURA = { FAE: 1, FAF: 1 };
	var ABREV_EXPORT_NC_ND = { NCE: 1, NDE: 1 };
	var ABREV_NC_COMPATIBLE_EXPORT = { NCD: 1 };

	function norm(s) {
		return String(s || '').trim().toUpperCase();
	}

	function codigoAfip(codigo) {
		var d = String(codigo || '').replace(/\D+/g, '');
		return d ? parseInt(d, 10) : 0;
	}

	function esWsFex(ws) {
		var w = String(ws || '').toLowerCase().trim();
		return w === 'wsfex_v1' || w === 'wsfex' || w === 'wsfexv1';
	}

	/** Exclusivo export (se oculta en circuito local). */
	function esTipoExportExclusivoFromData($opt) {
		var abrev = norm($opt.data('abreviatura') || $opt.attr('data-abreviatura'));
		var cod = codigoAfip($opt.data('codigo') || $opt.attr('data-codigo'));
		if (ABREV_EXPORT_FACTURA[abrev]) {
			return true;
		}
		if (CODIGOS_AFIP_EXPORT[cod]) {
			return true;
		}
		if (ABREV_EXPORT_NC_ND[abrev] && cod > 0 && cod < 200) {
			return true;
		}
		return false;
	}

	function esTipoPermitidoExportFromData($opt) {
		if (esTipoExportExclusivoFromData($opt)) {
			return true;
		}
		var abrev = norm($opt.data('abreviatura') || $opt.attr('data-abreviatura'));
		return !!ABREV_NC_COMPATIBLE_EXPORT[abrev];
	}

	function esPvExportFromData($opt) {
		// Canónico: WSFEX o modo E (export). No usar E solo como “electrónica” (AGG ya migró a C).
		if (esWsFex($opt.data('webservice') || $opt.attr('data-webservice'))) {
			return true;
		}
		return norm($opt.data('modofacturacion') || $opt.attr('data-modofacturacion')) === 'E';
	}

	function esWsArca(ws) {
		var w = String(ws || '').toLowerCase().trim();
		return w === 'wsmtxca' || w === 'mtxsca' || w === 'mtxca'
			|| w === 'wsfev1' || w === 'wsfe' || w === 'wsfe_v1'
			|| esWsFex(w);
	}

	/** CAE/CAEA/export o con webservice ARCA. Excluye Remitos R (modo M sin WS). */
	function esPvAptoFacturaFromData($opt) {
		var modo = norm($opt.data('modofacturacion') || $opt.attr('data-modofacturacion'));
		if (modo === 'C' || modo === 'A' || modo === 'E') {
			return true;
		}
		return esWsArca($opt.data('webservice') || $opt.attr('data-webservice'));
	}

	function esTipoExportExclusivoItem(item) {
		var abrev = norm(item.abreviatura);
		var cod = codigoAfip(item.codigo);
		if (ABREV_EXPORT_FACTURA[abrev]) {
			return true;
		}
		if (CODIGOS_AFIP_EXPORT[cod]) {
			return true;
		}
		if (ABREV_EXPORT_NC_ND[abrev] && cod > 0 && cod < 200) {
			return true;
		}
		return false;
	}

	function esTipoPermitidoExportItem(item) {
		if (esTipoExportExclusivoItem(item)) {
			return true;
		}
		return !!ABREV_NC_COMPATIBLE_EXPORT[norm(item.abreviatura)];
	}

	function esPvExportItem(item) {
		if (esWsFex(item.webservice)) {
			return true;
		}
		return norm(item.modofacturacion) === 'E';
	}

	function esPvAptoFacturaItem(item) {
		var modo = norm(item.modofacturacion);
		if (modo === 'C' || modo === 'A' || modo === 'E') {
			return true;
		}
		return esWsArca(item.webservice);
	}

	function esTipoRinFromData($opt) {
		return norm($opt.data('abreviatura') || $opt.attr('data-abreviatura')) === 'RIN';
	}

	function esTipoRinItem(item) {
		return norm(item && item.abreviatura) === 'RIN';
	}

	function tipoActualEsRin(ctx, $tipoSelect) {
		ctx = ctx || {};
		if (ctx.tipoAbreviatura !== undefined) {
			return norm(ctx.tipoAbreviatura) === 'RIN';
		}
		if ($tipoSelect && $tipoSelect.length) {
			if ($tipoSelect.is('select')) {
				var $sel = $tipoSelect.find('option:selected');
				return $sel.length ? esTipoRinFromData($sel) : false;
			}
			return norm($tipoSelect.attr('data-abreviatura')) === 'RIN';
		}
		var $tipo = $('#tipotransaccion_id');
		if (!$tipo.length) {
			return false;
		}
		if ($tipo.is('select')) {
			var $opt = $tipo.find('option:selected');
			return $opt.length ? esTipoRinFromData($opt) : false;
		}
		return norm($tipo.attr('data-abreviatura')) === 'RIN';
	}

	function esPvCaeOCaeaFromData($opt) {
		var modo = norm($opt.data('modofacturacion') || $opt.attr('data-modofacturacion'));
		return modo === 'C' || modo === 'A';
	}

	function esPvPermitidoRinFromData($opt) {
		if (esPvExportFromData($opt) || esPvCaeOCaeaFromData($opt)) {
			return false;
		}
		return true;
	}

	function esPvPermitidoRinItem(item) {
		if (esPvExportItem(item)) {
			return false;
		}
		var modo = norm(item.modofacturacion);
		return modo !== 'C' && modo !== 'A';
	}

	function codigoPvOption($opt) {
		var codigo = String($opt.data('codigo') || $opt.attr('data-codigo') || '').trim();
		if (codigo) {
			return codigo;
		}
		var texto = String($opt.text() || '');
		var corte = texto.indexOf('-');
		return corte > 0 ? texto.slice(0, corte).trim() : texto.trim();
	}

	function preferirPvRin($pvSelect) {
		if (!$pvSelect || !$pvSelect.length) {
			return;
		}
		var actual = String($pvSelect.val() || '');
		var $actual = actual ? $pvSelect.find('option[value="' + actual + '"]') : $();
		if ($actual.length && !$actual.prop('disabled')) {
			return;
		}
		var elegido = '';
		$pvSelect.find('option').each(function () {
			var $o = $(this);
			if (elegido || !$o.attr('value') || $o.prop('disabled')) {
				return;
			}
			var codigo = codigoPvOption($o).replace(/^0+/, '') || '0';
			if (codigo === '2001') {
				elegido = $o.attr('value');
			}
		});
		if (!elegido) {
			var $primero = $pvSelect.find('option').filter(function () {
				return !!$(this).attr('value') && !$(this).prop('disabled');
			}).first();
			elegido = $primero.attr('value') || '';
		}
		$pvSelect.val(elegido);
	}

	function documentoEsExport(codigo) {
		var c = norm(codigo);
		if (!c) {
			return false;
		}
		return c.indexOf('PEX') === 0 || c.indexOf('PEX') >= 0
			|| c.indexOf('REX') === 0 || c.indexOf('-REX') >= 0
			|| c.indexOf('FAE') === 0
			|| c.indexOf('FAF') === 0;
	}

	function tipoActualEsExport(ctx) {
		ctx = ctx || {};
		if (ctx.ignorarTipoActual) {
			return false;
		}
		var abrev = ctx.tipoAbreviatura;
		var codigo = ctx.tipoCodigo;
		if (abrev === undefined && codigo === undefined) {
			var $tipo = $('#tipotransaccion_id');
			if ($tipo.length) {
				abrev = $tipo.attr('data-abreviatura');
				codigo = $tipo.attr('data-codigo');
			}
		}
		return esTipoExportExclusivoItem({ abreviatura: abrev, codigo: codigo });
	}

	function resolverCircuito(ctx) {
		ctx = ctx || {};
		if (documentoEsExport(ctx.codigoDocumento)) {
			return 'exportacion';
		}
		if (norm(ctx.letraCliente) === 'E') {
			return 'exportacion';
		}
		if (ctx.tipoForceExport || tipoActualEsExport(ctx)) {
			return 'exportacion';
		}
		return 'local';
	}

	function formularioPermiteElegirExport() {
		var node = document.querySelector('#datosfactura');
		return !!(node && node.dataset && node.dataset.circuitoElegirExport === '1');
	}

	function filtrarSelect($select, circuito, esOkFn) {
		if (!$select || !$select.length) {
			return;
		}
		var valActual = $select.val();
		var primeroVisible = '';
		$select.find('option').each(function () {
			var $o = $(this);
			var v = $o.attr('value');
			if (!v) {
				$o.prop('disabled', false).show();
				return;
			}
			var ok = esOkFn($o);
			$o.prop('disabled', !ok);
			if (ok) {
				$o.show();
				if (!primeroVisible) {
					primeroVisible = v;
				}
			} else {
				$o.hide();
			}
		});
		var $sel = $select.find('option:selected');
		if ($sel.length && $sel.prop('disabled')) {
			$select.val(primeroVisible || '');
		} else if (!valActual && primeroVisible) {
			$select.val(primeroVisible);
		}
		$select.trigger('change.select2');
	}

	function catalogoTiposPagina() {
		var node = document.querySelector('#datosfactura');
		if (!node || !node.dataset || node.dataset.tipotransaccion === undefined || node.dataset.tipotransaccion === '') {
			return [];
		}
		try {
			var raw = JSON.parse(node.dataset.tipotransaccion || '[]');
			return Array.isArray(raw) ? raw : Object.keys(raw || {}).map(function (k) { return raw[k]; });
		} catch (e) {
			return [];
		}
	}

	function tipoPermitidoEnCircuito(item, circuito) {
		return circuito === 'exportacion'
			? esTipoPermitidoExportItem(item)
			: !esTipoExportExclusivoItem(item);
	}

	function idsPermitidosPagina() {
		var ctx = {
			letraCliente: ($('#letra_cliente_factura').val() || window.facturacionLetraCliente || ''),
			codigoDocumento: (window.facturacionCodigoDocumento || ''),
			ignorarTipoActual: true
		};
		var circuito = resolverCircuito(ctx);
		var clienteExport = norm(ctx.letraCliente) === 'E' || documentoEsExport(ctx.codigoDocumento);
		var elegirExport = formularioPermiteElegirExport() && !clienteExport;
		return catalogoTiposPagina().filter(function (item) {
			if (!item) {
				return false;
			}
			if (tipoPermitidoEnCircuito(item, circuito)) {
				return true;
			}
			// Alta de comprobante: FAF/FAE se puede tipear antes del cliente.
			return elegirExport && esTipoExportExclusivoItem(item);
		}).map(function (item) {
			return parseInt(item.id, 10) || 0;
		});
	}

	function aplicarTipoEnCampoConsulta($campo, circuito, ctx) {
		if (!$campo || !$campo.length || typeof window.aplicarTipotransaccionVentaPorItem !== 'function') {
			return;
		}
		var lista = catalogoTiposPagina().filter(function (item) {
			return item && tipoPermitidoEnCircuito(item, circuito);
		});
		if (!lista.length) {
			return;
		}
		var actual = String($campo.val() || '');
		var vacio = actual === '' || actual === '0';
		var elegido = null;
		if (circuito === 'exportacion') {
			if (ctx.preferTipoId) {
				elegido = lista.find(function (item) {
					return String(item.id) === String(ctx.preferTipoId);
				}) || null;
			}
			var preferAbrev = ['FAF', 'FAE', 'NCE', 'NDE', 'NCD'];
			for (var i = 0; i < preferAbrev.length && !elegido; i++) {
				var ab = preferAbrev[i];
				elegido = lista.find(function (item) {
					return norm(item.abreviatura) === ab;
				}) || null;
			}
			// Vacío = el operador está tipeando/limpiando: no forzar FAF/lista[0].
			if (!elegido && !vacio) {
				elegido = lista[0];
			}
		} else {
			elegido = lista.find(function (item) {
				return String(item.id) === actual;
			}) || null;
			if (!elegido && ctx.preferTipoId) {
				elegido = lista.find(function (item) {
					return String(item.id) === String(ctx.preferTipoId);
				}) || null;
			}
			// Vacío = tipando abreviatura (input limpia el id y dispara change). No pisar con FAC.
			if (!elegido && !vacio) {
				elegido = lista[0];
			}
		}
		if (!elegido || String(elegido.id) === actual) {
			return;
		}
		var $ctx = $campo.closest('.tm-tipotransaccion-venta-campo');
		window.aplicarTipotransaccionVentaPorItem(
			$ctx.length ? $ctx : $campo.parent(),
			elegido,
			!!window.facturaCircuitoListo
		);
	}

	/**
	 * @param {object} ctx { letraCliente, codigoDocumento, preferPvId, preferTipoId }
	 */
	function aplicar($tipoSelect, $pvSelect, ctx) {
		ctx = ctx || {};
		if (window.__aplicandoCircuitoFactura) {
			return resolverCircuito(ctx);
		}
		window.__aplicandoCircuitoFactura = true;
		try {
			return aplicarCircuito($tipoSelect, $pvSelect, ctx);
		} finally {
			window.__aplicandoCircuitoFactura = false;
		}
	}

	function aplicarCircuito($tipoSelect, $pvSelect, ctx) {
		var circuito = resolverCircuito(ctx);
		var esSelect = $tipoSelect && $tipoSelect.length && $tipoSelect.is('select');
		if (esSelect) {
			filtrarSelect($tipoSelect, circuito, function ($o) {
				return circuito === 'exportacion'
					? esTipoPermitidoExportFromData($o)
					: !esTipoExportExclusivoFromData($o);
			});
		} else if ($tipoSelect && $tipoSelect.length) {
			aplicarTipoEnCampoConsulta($tipoSelect, circuito, ctx);
		}
		var esRin = tipoActualEsRin(ctx, $tipoSelect);
		var pvAntes = $pvSelect && $pvSelect.length ? String($pvSelect.val() || '') : '';
		filtrarSelect($pvSelect, circuito, function ($o) {
			if (esRin) {
				return esPvPermitidoRinFromData($o);
			}
			var exp = esPvExportFromData($o);
			if (circuito === 'exportacion') {
				return exp;
			}
			return !exp && esPvAptoFacturaFromData($o);
		});
		if (esRin) {
			preferirPvRin($pvSelect);
		}

		if (circuito === 'exportacion' && esSelect) {
			var tipoOk = ctx.preferTipoId
				&& $tipoSelect.find('option[value="' + ctx.preferTipoId + '"]:not(:disabled)').length;
			if (tipoOk) {
				$tipoSelect.val(String(ctx.preferTipoId));
			} else {
				// Ferli FAF / Interforming FAE antes que NCD (dual)
				var preferAbrev = ['FAF', 'FAE', 'NCE', 'NDE', 'NCD'];
				var elegido = '';
				for (var i = 0; i < preferAbrev.length && !elegido; i++) {
					$tipoSelect.find('option:not(:disabled)').each(function () {
						if (elegido) {
							return;
						}
						if (norm($(this).data('abreviatura') || $(this).attr('data-abreviatura')) === preferAbrev[i]) {
							elegido = $(this).attr('value');
						}
					});
				}
				if (elegido) {
					$tipoSelect.val(elegido);
				}
			}
			$tipoSelect.trigger('change');
		}

		if ($pvSelect && $pvSelect.length) {
			var preferOk = !esRin && ctx.preferPvId
				&& $pvSelect.find('option[value="' + ctx.preferPvId + '"]:not(:disabled)').length;
			if (preferOk) {
				$pvSelect.val(String(ctx.preferPvId));
			} else if (esRin) {
				preferirPvRin($pvSelect);
			} else if (ctx.exigirEleccionPv) {
				var antesOk = pvAntes
					&& $pvSelect.find('option[value="' + pvAntes + '"]:not(:disabled)').length;
				if (!antesOk) {
					$pvSelect.val('');
				}
			}
			if (circuito === 'exportacion' || String($pvSelect.val() || '') !== pvAntes) {
				$pvSelect.trigger('change');
			}
		}

		return circuito;
	}

	/** Filtra arrays usados al armar options del modal (antes del append). */
	function filtrarListas(selTipos, selPvs, ctx) {
		var circuito = resolverCircuito(ctx);
		var tipos = (selTipos || []).filter(function (item) {
			return circuito === 'exportacion'
				? esTipoPermitidoExportItem(item)
				: !esTipoExportExclusivoItem(item);
		});
		var pvs = (selPvs || []).filter(function (item) {
			var exp = esPvExportItem(item);
			if (circuito === 'exportacion') {
				return exp;
			}
			// Manuales quedan en la lista para poder emitir RIN; aplicar() los oculta si el tipo no es RIN.
			return (!exp && esPvAptoFacturaItem(item)) || esPvPermitidoRinItem(item);
		});
		return { circuito: circuito, tipos: tipos, puntoventas: pvs };
	}

	function attrsTipoOption(item) {
		return ' data-abreviatura="' + (item.abreviatura || '') + '"'
			+ ' data-codigo="' + (item.codigo || '') + '"';
	}

	function attrsPvOption(item) {
		return ' data-codigo="' + (item.codigo || '') + '"'
			+ ' data-modofacturacion="' + (item.modofacturacion || '') + '"'
			+ ' data-webservice="' + (item.webservice || '') + '"';
	}

	window.FacturacionCircuitoAfip = {
		resolverCircuito: resolverCircuito,
		aplicar: aplicar,
		filtrarListas: filtrarListas,
		attrsTipoOption: attrsTipoOption,
		attrsPvOption: attrsPvOption,
		esTipoExportItem: esTipoExportExclusivoItem,
		esTipoPermitidoExportItem: esTipoPermitidoExportItem,
		esPvExportItem: esPvExportItem,
		esPvAptoFacturaItem: esPvAptoFacturaItem,
		esTipoRinItem: esTipoRinItem,
		esPvPermitidoRinItem: esPvPermitidoRinItem,
		documentoEsExport: documentoEsExport,
		idsPermitidosPagina: idsPermitidosPagina
	};

	$(function () {
		$(document).on('change', '#tipotransaccion_id', function () {
			var $tipo = $(this);
			var $pv = $tipo.closest('form, .modal, body').find('#puntoventa_id').first();
			if (!$pv.length) {
				$pv = $('#puntoventa_id');
			}
			if (!$pv.length || !window.FacturacionCircuitoAfip) {
				return;
			}
			window.FacturacionCircuitoAfip.aplicar($tipo, $pv, {
				letraCliente: ($('#letra_cliente_factura').val() || window.facturacionLetraCliente || ''),
				codigoDocumento: (window.facturacionCodigoDocumento || ''),
				tipoAbreviatura: $tipo.is('select')
					? ($tipo.find('option:selected').attr('data-abreviatura') || '')
					: ($tipo.attr('data-abreviatura') || ''),
				exigirEleccionPv: true
			});
		});
	});
})(window, window.jQuery);
