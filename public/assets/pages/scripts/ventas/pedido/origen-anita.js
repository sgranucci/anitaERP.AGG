/**
 * Pedido nacido en Anita (El Bierzo): solo lectura salvo reparto, fecha de entrega y cajas reales.
 * El servidor ignora el resto del formulario; esto evita que el usuario cargue cambios que no se graban.
 * Se usa readonly (no disabled) para que el formulario siga serializando lo que la facturación necesita.
 */
(function ($) {
	'use strict';

	var EDITABLES = '#codigotransporte, #fechaentrega, #totalcajaspedido';
	var BOTONES_OCULTOS = [
		'#agrega_renglon',
		'.anulaitem',
		'.eliminar',
		'.botonsincargo',
		'.consultaarticulo',
		'.consultacliente',
		'.consultazonavta',
		'#btn-cambiar-lugarentrega'
	].join(', ');

	// Los modales (factura, remito, consultas) están dentro del form y tienen que seguir operando.
	function fueraDeModal() {
		return !$(this).closest('.modal').length;
	}

	function bloquear() {
		var $form = $('#formgeneral');
		if (!$form.length || $form.attr('data-pedido-origen-anita') !== '1') {
			return;
		}

		$form.find('input, textarea').filter(fueraDeModal)
			.not('[type=hidden], [type=submit], [type=button]').not(EDITABLES)
			.prop('readonly', true)
			.attr('tabindex', '-1')
			.addClass('pedido-origen-anita-bloqueado');

		$form.find('select').filter(fueraDeModal).not(EDITABLES)
			.attr('tabindex', '-1')
			.css('pointer-events', 'none')
			.addClass('pedido-origen-anita-bloqueado bg-light');

		$form.find(BOTONES_OCULTOS).filter(fueraDeModal).hide();
	}

	$(function () {
		bloquear();
		// crear.js completa datos del cliente y renglones con setTimeout después de cargar.
		setTimeout(bloquear, 1500);
		setTimeout(bloquear, 4000);
	});
})(jQuery);
