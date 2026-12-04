window.PreferenciasFacturacionUsuario = {
	token: function () {
		return $('meta[name="csrf-token"]').attr('content') || $('#csrf_token').val() || '';
	},
	opcionSelected: function (defaultId, itemId) {
		if (defaultId === undefined || defaultId === null || defaultId === '') {
			return '';
		}
		return String(defaultId) === String(itemId) ? ' selected="selected"' : '';
	},
	esTipoFceSeleccionado: function ($sel) {
		$sel = $sel && $sel.length ? $sel : $('#tipotransaccion_id');
		var $opt = ($sel.is('select')) ? $sel.find('option:selected') : $sel;
		if (!$opt.length || !$opt.val()) {
			return false;
		}
		var abr = String($opt.attr('data-abreviatura') || '').toUpperCase();
		if (abr === 'FCE' || abr === 'NCE' || abr === 'DCE') {
			return true;
		}
		var txt = $sel.is('select')
			? String($opt.text() || '')
			: String($sel.closest('.tm-tipotransaccion-venta-campo').find('.nombretipotransaccionventa').val() || '');
		txt = txt.toUpperCase();
		return /(^|[\s\-])FCE([\s\-]|$)/.test(txt)
			|| txt.indexOf('FACTURA DE CRÉDITO') !== -1
			|| txt.indexOf('FACTURA DE CREDITO') !== -1;
	},
	guardar: function (campo) {
		if (!window.FACTURA_URLS || !window.FACTURA_URLS.preferencias) {
			return;
		}
		campo = campo || '';
		var payload = { _token: window.PreferenciasFacturacionUsuario.token() };
		var tipo = '';
		var pv = '';
		var pvRemito = '';

		// Solo el campo que cambió: evitar que el PV remito pise el de factura (o viceversa).
		if (!campo || campo === 'tipotransaccion_id') {
			tipo = $('#tipotransaccion_id').val() || '';
			if (window.PreferenciasFacturacionUsuario.esTipoFceSeleccionado($('#tipotransaccion_id'))) {
				tipo = '';
			}
			if (tipo) {
				payload.tipotransaccion_id = tipo;
			}
		}
		if (!campo || campo === 'puntoventa_id') {
			pv = $('#puntoventa_id').val() || '';
			if (pv) {
				payload.puntoventa_id = pv;
			}
		}
		if (!campo || campo === 'puntoventaremito_id') {
			pvRemito = $('#puntoventaremito_id').val() || '';
			if (pvRemito) {
				payload.puntoventaremito_id = pvRemito;
			}
		}
		if (!payload.tipotransaccion_id && !payload.puntoventa_id && !payload.puntoventaremito_id) {
			return;
		}
		$.post(window.FACTURA_URLS.preferencias, payload);
		if (tipo) {
			$('#tipotransacciondefault_id').val(tipo);
		}
		if (pv) {
			$('#puntoventadefault_id').val(pv);
		}
		if (pvRemito) {
			$('#puntoventaremitodefault_id').val(pvRemito);
		}
	},
	enlazarCambios: function () {
		$(document)
			.off('change.prefFact', '#tipotransaccion_id, #puntoventa_id, #puntoventaremito_id')
			.on('change.prefFact', '#tipotransaccion_id, #puntoventa_id, #puntoventaremito_id', function () {
				window.PreferenciasFacturacionUsuario.guardar(this.id);
			});
	}
};

$(function () {
	if (window.PreferenciasFacturacionUsuario) {
		window.PreferenciasFacturacionUsuario.enlazarCambios();
	}
});
