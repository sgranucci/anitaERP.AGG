var cuentacontablexcodigo;
var nombrecontablexcodigo;
var codigocontablexcodigo;
var totalDebeAsiento = 0;
var totalHaberAsiento = 0;

	/** Marca la línea (y el asiento) como edición manual para no regenerarlo al grabar. */
	function marcaAsientoLineaManual($tr) {
		if (!$tr || !$tr.length) {
			return;
		}
		$tr.find('.carga_cuentacontable_manual').val('S');
		window.flAsientoEditadoManual = true;
	}

	window.marcaAsientoLineaManual = marcaAsientoLineaManual;
	window.asientoTieneEdicionManual = function () {
		if (window.flAsientoEditadoManual === true) {
			return true;
		}
		var manual = false;
		$('#cuenta-asiento-table .carga_cuentacontable_manual, #tbody-cuenta-asiento-table .carga_cuentacontable_manual').each(function () {
			var v = String($(this).val() || '').toUpperCase().trim();
			if (v !== '' && v !== 'N' && v !== '0') {
				manual = true;
				return false;
			}
		});
		return manual;
	};

	function esTeclaF1Asiento(e) {
		return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
	}

	function esTeclaEnterAsiento(e) {
		return e && (e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13);
	}

	function modalConsultaCuentaAsientoAbierto() {
		var $modal = $('#consultacuentaModal');
		return window.__asientoAbriendoModalCuenta
			|| (typeof abriendoModalCuentaContable !== 'undefined' && abriendoModalCuentaContable)
			|| ($modal.length > 0 && ($modal.hasClass('show') || $modal.hasClass('in') || $modal.is(':visible')));
	}

	function apuntarPtrsConsultaCuentaAsiento($tr) {
		cuentacontablexcodigo = $tr.find('.cuentacontable_id');
		nombrecontablexcodigo = $tr.find('.nombrecuentacontable');
		codigocontablexcodigo = $tr.find('.codigoasiento');
		if (typeof ptrCuentacontableContext !== 'undefined') {
			ptrCuentacontableContext = $tr;
		}
		window.ptrIeCpFilaCuentaConcepto = null;
	}

	function abrirConsultaCuentaAsientoFila($tr, opciones) {
		var empresaId = $('#empresa_id').val();
		if (!empresaId) {
			alert('Debe ingresar empresa');
			return;
		}
		opciones = opciones || {};
		var texto = opciones.texto != null ? String(opciones.texto) : '';
		apuntarPtrsConsultaCuentaAsiento($tr);
		window.__asientoConsultaCuentaOrigen = true;
		window.__asientoAbriendoModalCuenta = true;
		if (typeof abriendoModalCuentaContable !== 'undefined') {
			abriendoModalCuentaContable = true;
		}
		if (typeof consultaCuentaContableCaretAlFinal !== 'undefined') {
			consultaCuentaContableCaretAlFinal = !!opciones.caretAlFinal;
		}
		$('#consultacuentacontable').val(texto);
		if (!texto) {
			$('#datoscuentas').html('');
		}
		$('#consultaempresa_id').val(empresaId);
		$('#consultacuentaModal').modal('show');
		if (typeof buscar_datos === 'function') {
			buscar_datos(texto);
		}
	}

	function limpiarCuentaAsientoEnFila($tr, conservarCodigo) {
		if (!$tr || !$tr.length) {
			return;
		}
		$tr.find('.cuentacontable_id, .cuentacontable_id_previa').val('');
		$tr.find('.nombrecuentacontable').val('');
		$tr.find('.codigo_previo_cuentacontable').val('');
		if (!conservarCodigo) {
			$tr.find('.codigoasiento').val('');
		}
	}

	function aplicarCuentaAsientoEnFila($tr, data) {
		if (!$tr || !$tr.length || !data || !(parseInt(data.id, 10) > 0)) {
			return;
		}
		$tr.find('.cuentacontable_id').val(data.id);
		$tr.find('.cuentacontable_id_previa').val(data.id);
		if (data.codigo != null && data.codigo !== '') {
			$tr.find('.codigoasiento').val(data.codigo);
			$tr.find('.codigo_previo_cuentacontable').val(data.codigo);
		} else {
			$tr.find('.codigo_previo_cuentacontable').val($tr.find('.codigoasiento').val());
		}
		$tr.find('.nombrecuentacontable').val(data.nombre || '');
		$tr.find('.codigoasiento').removeData('asiento-codigo-invalido');
		$tr.removeAttr('data-saldo-sugerido');
		marcaAsientoLineaManual($tr);
	}

	function refrescarCcAsientoTrasCuenta($tr, data) {
		var $codigo = $tr.find('.codigoasiento');
		var cuentaId = parseInt((data && data.id) || $tr.find('.cuentacontable_id').val() || '0', 10) || 0;
		if (cuentaId <= 0) {
			return $.Deferred().resolve().promise();
		}
		var ccPrevio = parseInt($tr.find('.centrocostoasiento_id_previo').val() || '0', 10) || 0;
		if (data && data.manejaccosto !== undefined) {
			var manejaCc = data.manejaccosto === 'S' || data.manejaccosto === '1' || data.manejaccosto === 1;
			if (!manejaCc) {
				$tr.find('.centrocostoasiento').empty().append('<option value="0" selected>Sin CC</option>').attr('readonly', true);
				$tr.find('.centrocostoasiento_id_previo, .centrocosto_id_previo').val('0');
				return $.Deferred().resolve().promise();
			}
			$tr.find('.centrocostoasiento').attr('readonly', false);
		}
		return completarCentroCostoAsiento($codigo, cuentaId, ccPrevio);
	}

	function enfocarCampoAsiento(el) {
		if (!el) {
			return;
		}
		setTimeout(function () {
			var $el = $(el);
			if ($el.hasClass('select2-hidden-accessible')) {
				var $sel = $el.next('.select2-container').find('.select2-selection').first();
				if ($sel.length) {
					$sel.trigger('focus');
					return;
				}
			}
			el.focus();
			if (typeof el.select === 'function' && el.tagName === 'INPUT' && el.type !== 'hidden') {
				el.select();
			}
		}, 0);
	}

	function centrocostoAsientoRequiereEleccion($tr) {
		var $cc = $tr.find('.centrocostoasiento');
		if (!$cc.length || $cc.prop('disabled') || $cc.prop('readonly')) {
			return false;
		}
		return $cc.find('option').filter(function () {
			var v = String(this.value || '').trim();
			return v !== '' && v !== '0';
		}).length > 0;
	}

	function centrocostoAsientoPendiente($tr) {
		if (!centrocostoAsientoRequiereEleccion($tr)) {
			return false;
		}
		var cc = String($tr.find('.centrocostoasiento').val() || '').trim();
		return cc === '' || cc === '0';
	}

	function enfocarSiguienteTrasCuentaAsiento($tr) {
		if (centrocostoAsientoPendiente($tr)) {
			var elCc = $tr.find('.centrocostoasiento').get(0);
			if (typeof window.abrirListaCentroCosto === 'function') {
				window.abrirListaCentroCosto(elCc);
			} else {
				enfocarCampoAsiento(elCc);
			}
			return;
		}
		var moneda = $tr.find('.monedaasiento').get(0);
		if (moneda && !moneda.disabled) {
			enfocarCampoAsiento(moneda);
			return;
		}
		var debe = $tr.find('.debeasiento')[0];
		if (debe && !debe.disabled && !debe.readOnly) {
			enfocarCampoAsiento(debe);
			return;
		}
		var haber = $tr.find('.haberasiento')[0];
		if (haber && !haber.disabled && !haber.readOnly) {
			enfocarCampoAsiento(haber);
		}
	}

	function avisarCuentaAsientoInvalida($input) {
		var $modal = $('#consultacuentaModal');
		if ($modal.length && ($modal.hasClass('show') || $modal.is(':visible'))) {
			$modal.modal('hide');
		}
		setTimeout(function () {
			alert('No existe la cuenta');
			enfocarCampoAsiento($input[0]);
		}, 0);
	}

	function filaAsientoDesdePtrCuenta() {
		if (!codigocontablexcodigo || !codigocontablexcodigo.length) {
			return $();
		}
		var nodo = codigocontablexcodigo.get(0);
		if (!nodo || !document.contains(nodo)) {
			return $();
		}
		return $(nodo).closest('tr.item-cuenta-asiento');
	}

	function resolverCodigoAsiento($input, opciones) {
		opciones = opciones || {};
		var alertar = opciones.alertar === true;
		var avanzar = opciones.avanzar === true;
		var onDone = typeof opciones.onDone === 'function' ? opciones.onDone : function () {};
		var $tr = $input.closest('tr.item-cuenta-asiento');
		var codigoNuevo = String($input.val() || '').trim();
		var empresaId = $('#empresa_id').val();
		var codigoAnt = String($tr.find('.codigo_previo_cuentacontable').val() || '').trim();
		var idActual = parseInt($tr.find('.cuentacontable_id').val() || '0', 10) || 0;

		if (modalConsultaCuentaAsientoAbierto()) {
			onDone(false);
			return;
		}

		if (!codigoNuevo) {
			limpiarCuentaAsientoEnFila($tr, true);
			onDone(false);
			return;
		}

		if (!empresaId) {
			if (alertar) {
				alert('Debe ingresar empresa');
			}
			onDone(false);
			return;
		}

		if (codigoNuevo === codigoAnt && idActual > 0) {
			if (avanzar) {
				enfocarSiguienteTrasCuentaAsiento($tr);
			}
			onDone(true);
			return;
		}

		var urlCta = carpetaBase + '/contable/cuentacontable/leercuentacontableporcodigo/'
			+ empresaId + '/' + encodeURIComponent(codigoNuevo);

		$.get(urlCta, function (data) {
			if (typeof cuentaContableEstaInhabilitada === 'function' && cuentaContableEstaInhabilitada(data)) {
				$input.data('asiento-codigo-invalido', 1);
				limpiarCuentaAsientoEnFila($tr, true);
				if (alertar) {
					alert(mensajeCuentaContableInhabilitada(data));
				}
				onDone(false);
				return;
			}
			if (data && parseInt(data.id, 10) > 0) {
				aplicarCuentaAsientoEnFila($tr, data);
				$.when(refrescarCcAsientoTrasCuenta($tr, data)).always(function () {
					if (avanzar) {
						enfocarSiguienteTrasCuentaAsiento($tr);
					}
					onDone(true);
				});
				return;
			}
			$input.data('asiento-codigo-invalido', 1);
			limpiarCuentaAsientoEnFila($tr, true);
			if (alertar) {
				avisarCuentaAsientoInvalida($input);
			}
			onDone(false);
		}).fail(function () {
			$input.data('asiento-codigo-invalido', 1);
			limpiarCuentaAsientoEnFila($tr, true);
			if (alertar) {
				avisarCuentaAsientoInvalida($input);
			}
			onDone(false);
		});
	}

	function aplicarEleccionModalCuentaAsiento(data) {
		var $tr = filaAsientoDesdePtrCuenta();
		if (!$tr.length) {
			return false;
		}
		aplicarCuentaAsientoEnFila($tr, data);
		$.when(refrescarCcAsientoTrasCuenta($tr, data)).always(function () {
			enfocarSiguienteTrasCuentaAsiento($tr);
		});
		return true;
	}

	function activarTecladoGrillaAsiento() {
		if (window.__asientoTecladoActivo) {
			return;
		}
		window.__asientoTecladoActivo = true;

		document.addEventListener('keydown', function (e) {
			var target = e.target;
			if (!target || !target.closest) {
				return;
			}
			var tabla = target.closest('#cuenta-asiento-table');
			if (!tabla) {
				return;
			}
			var $tr = $(target).closest('tr.item-cuenta-asiento');
			if (!$tr.length) {
				return;
			}

			if (esTeclaF1Asiento(e)) {
				if (!$(target).is('.codigoasiento, .nombrecuentacontable, .consultacuenta')) {
					return;
				}
				if (target.readOnly && !$(target).hasClass('nombrecuentacontable')) {
					return;
				}
				if (modalConsultaCuentaAsientoAbierto()) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				if (typeof e.stopImmediatePropagation === 'function') {
					e.stopImmediatePropagation();
				}
				abrirConsultaCuentaAsientoFila($tr);
				return;
			}

			if (!esTeclaEnterAsiento(e)) {
				return;
			}
			if (modalConsultaCuentaAsientoAbierto() || (target.closest && target.closest('.modal'))) {
				return;
			}

			var campo = target;
			var $containerSel = $(target).closest('.select2-container');
			if ($containerSel.length) {
				if ($containerSel.hasClass('select2-container--open')) {
					return;
				}
				var sel = $containerSel.prev('select').get(0);
				if (!sel) {
					return;
				}
				campo = sel;
				$tr = $(campo).closest('tr.item-cuenta-asiento');
				if (!$tr.length) {
					return;
				}
			}

			if (campo.tagName === 'TEXTAREA' || campo.tagName === 'BUTTON') {
				return;
			}

			var $input = $(campo);
			var navegaAsiento = $input.is(
				'.codigoasiento, .centrocostoasiento, .monedaasiento, .debeasiento, .haberasiento, .cotizacionasiento, .observacionasiento'
			);
			if (!navegaAsiento) {
				return;
			}
			if ((campo.readOnly && !$input.hasClass('codigoasiento')) || campo.disabled) {
				return;
			}

			e.preventDefault();
			e.stopPropagation();
			if (typeof e.stopImmediatePropagation === 'function') {
				e.stopImmediatePropagation();
			}

			manejarEnterCampoAsientoIe(campo);
		}, true);
	}

	function camposNavAsientoFila($tr) {
		var out = [];
		['.codigoasiento', '.centrocostoasiento', '.monedaasiento', '.debeasiento', '.haberasiento', '.cotizacionasiento', '.observacionasiento'].forEach(function (sel) {
			var el = $tr.find(sel).get(0);
			if (!el || el.disabled) {
				return;
			}
			if (el.readOnly && !$(el).hasClass('codigoasiento')) {
				return;
			}
			if ($(el).hasClass('centrocostoasiento') && !centrocostoAsientoRequiereEleccion($tr)) {
				return;
			}
			out.push(el);
		});
		return out;
	}

	function avanzarCampoAsientoIe(actual) {
		var $tr = $(actual).closest('tr.item-cuenta-asiento');
		if (!$tr.length) {
			return;
		}
		if ($(actual).hasClass('debeasiento')) {
			var debe = parseMontoAsiento(actual.value);
			var haber = parseMontoAsiento($tr.find('.haberasiento').val());
			if (debe > 0.009 || haber > 0.009) {
				var cot = $tr.find('.cotizacionasiento').get(0);
				if (cot && !cot.disabled && !cot.readOnly) {
					enfocarCampoAsiento(cot);
					return;
				}
			}
		}
		var campos = camposNavAsientoFila($tr);
		var idx = campos.indexOf(actual);
		if (idx >= 0 && idx < campos.length - 1) {
			enfocarCampoAsiento(campos[idx + 1]);
			return;
		}
		var $siguiente = $tr.next('tr.item-cuenta-asiento');
		if ($siguiente.length) {
			enfocarCampoAsiento($siguiente.find('.codigoasiento').get(0));
			return;
		}
		agregaRenglonCuentaAsiento({ preventDefault: function () {} });
	}

	function eliminarRenglonAsientoVacio($tr) {
		if (!$tr || !$tr.length) {
			return;
		}
		var $filas = $('#tbody-cuenta-asiento-table tr.item-cuenta-asiento');
		if ($filas.length <= 1) {
			limpiarCuentaAsientoEnFila($tr, false);
			$tr.find('.debeasiento, .haberasiento, .observacionasiento').val('');
			$tr.removeAttr('data-saldo-sugerido');
			sumaMontoAsiento();
			enfocarCampoAsiento($tr.find('.codigoasiento').get(0));
			return;
		}
		var $prev = $tr.prev('tr.item-cuenta-asiento');
		var $sig = $tr.next('tr.item-cuenta-asiento');
		$tr.remove();
		window.flAsientoEditadoManual = true;
		actualizaRenglonesCuentaAsiento();
		sumaMontoAsiento();
		actualizarSaldoSugeridoAsientoIe();
		var $foco = $prev.length ? $prev : $sig;
		if ($foco.length) {
			enfocarCampoAsiento($foco.find('.codigoasiento').get(0));
		}
	}

	function manejarEnterCampoAsientoIe(target) {
		var $t = $(target);
		var $tr = $t.closest('tr.item-cuenta-asiento');

		if ($t.hasClass('codigoasiento')) {
			var codigo = String($t.val() || '').trim();
			if (codigo === '') {
				if (!filaAsientoTieneCuenta($tr)) {
					eliminarRenglonAsientoVacio($tr);
					return;
				}
				abrirConsultaCuentaAsientoFila($tr);
				return;
			}
			$t.data('asiento-enter-procesado', 1);
			resolverCodigoAsiento($t, { alertar: true, avanzar: true });
			return;
		}

		if ($t.hasClass('centrocostoasiento')) {
			var cc = String($t.val() || '').trim();
			if (centrocostoAsientoRequiereEleccion($tr) && (cc === '' || cc === '0')) {
				alert('Seleccione el centro de costo');
				enfocarCampoAsiento(target);
				return;
			}
			avanzarCampoAsientoIe(target);
			return;
		}

		if ($t.hasClass('monedaasiento')) {
			if (!String($t.val() || '').trim()) {
				alert('Seleccione la moneda');
				enfocarCampoAsiento(target);
				return;
			}
			avanzarCampoAsientoIe(target);
			return;
		}

		if ($t.hasClass('debeasiento')) {
			if (parseMontoAsiento($t.val()) < -0.000001) {
				alert('El importe del Debe no puede ser negativo');
				enfocarCampoAsiento(target);
				return;
			}
			sumaMontoAsiento();
			actualizarSaldoSugeridoAsientoIe();
			avanzarCampoAsientoIe(target);
			return;
		}

		if ($t.hasClass('haberasiento')) {
			var haber = parseMontoAsiento($t.val());
			var debeFila = parseMontoAsiento($tr.find('.debeasiento').val());
			if (haber < -0.000001) {
				alert('El importe del Haber no puede ser negativo');
				enfocarCampoAsiento(target);
				return;
			}
			if (debeFila <= 0.009 && haber <= 0.009) {
				alert('Ingrese un importe en el Debe o en el Haber');
				enfocarCampoAsiento($tr.find('.debeasiento').get(0) || target);
				return;
			}
			sumaMontoAsiento();
			actualizarSaldoSugeridoAsientoIe();
			avanzarCampoAsientoIe(target);
			return;
		}

		if ($t.hasClass('cotizacionasiento')) {
			if (!(parseMontoAsiento($t.val()) > 0)) {
				alert('Ingrese la cotización');
				enfocarCampoAsiento(target);
				return;
			}
			sumaMontoAsiento();
			avanzarCampoAsientoIe(target);
			return;
		}

		if ($t.hasClass('observacionasiento')) {
			avanzarCampoAsientoIe(target);
		}
	}

    $(function () {
        $('#agrega_renglon_asiento').on('click', agregaRenglonCuentaAsiento);
		$(document).on('click', '.eliminar_cuenta_asiento', borraRenglonCuentaAsiento);
		$(document).on('change', '.centrocostoasiento', function () {
			var n = parseInt($(this).val() || '0', 10) || 0;
			$(this).closest('tr').find('.centrocostoasiento_id_previo, .centrocosto_id_previo').val(n > 0 ? String(n) : '0');
		});

		activa_eventosAsiento(true);

		// Completa centros de costo al abrir asiento
		$("#tbody-cuenta-asiento-table .codigoasiento").each(function(index) {
			var codigo = $(this);
			var cuentacontable_id = $(this).parents("tr").find(".cuentacontable_id").val();
			var centrocosto_id = $(this).parents("tr").find(".centrocostoasiento_id_previo").val();

			completarCentroCostoAsiento(codigo, cuentacontable_id, centrocosto_id);
		});

		// Muestra sumatoria de montos del asiento
		if (window.AsientoMontosFormato) {
			AsientoMontosFormato.initEnContenedor('#tbody-cuenta-asiento-table');
		}
		sumaMontoAsiento();

		$(document).on('asiento:monto-actualizado', function () {
			if ($('#tbody-cuenta-asiento-table').length) {
				sumaMontoAsiento();
			}
		});
    });

	function activa_eventosAsiento(flInicio)
	{
		activarTecladoGrillaAsiento();

		if (window.__asientoExtEventosActivos) {
			return;
		}
		window.__asientoExtEventosActivos = true;

		$(document)
			.off('change.asientoExt blur.asientoExt', '#cuenta-asiento-table .codigoasiento')
			.on('change.asientoExt blur.asientoExt', '#cuenta-asiento-table .codigoasiento', function (event) {
				var $input = $(this);
				if ($input.data('asiento-enter-procesado')) {
					$input.removeData('asiento-enter-procesado');
					return;
				}
				if (modalConsultaCuentaAsientoAbierto()) {
					return;
				}
				var pegado = $input.data('cta-pegado-codigo') === 1;
				if (pegado) {
					$input.removeData('cta-pegado-codigo');
				}
				if ($input.data('asiento-validar-pendiente')) {
					return;
				}
				$input.data('asiento-validar-pendiente', 1);
				window.setTimeout(function () {
					$input.removeData('asiento-validar-pendiente');
					if (!document.contains($input[0])) {
						return;
					}
					if (!pegado && (!document.hasFocus() || document.activeElement === $input[0])) {
						return;
					}
					if (modalConsultaCuentaAsientoAbierto()) {
						return;
					}
					var codigoActual = String($input.val() || '').trim();
					var codigoPrevio = String($input.closest('tr').find('.codigo_previo_cuentacontable').val() || '').trim();
					if (codigoActual === codigoPrevio) {
						return;
					}
					resolverCodigoAsiento($input, { alertar: false, avanzar: false });
				}, 0);
			});

		$(document)
			.off('input.asientoExt', '#cuenta-asiento-table .codigoasiento')
			.on('input.asientoExt', '#cuenta-asiento-table .codigoasiento', function () {
				var $input = $(this);
				$input.removeData('asiento-codigo-invalido');
				if (this.readOnly || this.disabled) {
					return;
				}
				var texto = $.trim(this.value || '');
				if (texto === '' || $input.data('cta-pegado-codigo') === 1) {
					return;
				}
				if (!$('#empresa_id').val()) {
					return;
				}
				var $tr = $input.closest('tr.item-cuenta-asiento');
				if (!$tr.length) {
					return;
				}
				$('#consultacuentacontable').val(texto);
				if (modalConsultaCuentaAsientoAbierto()) {
					if (typeof buscar_datos === 'function') {
						buscar_datos(texto);
					}
					return;
				}
				abrirConsultaCuentaAsientoFila($tr, { texto: texto, caretAlFinal: true });
			});

		$(document)
			.off('click.asientoExt', '#cuenta-asiento-table .consultacuenta')
			.on('click.asientoExt', '#cuenta-asiento-table .consultacuenta', function (event) {
				event.preventDefault();
				var $tr = $(this).closest('tr.item-cuenta-asiento');
				if (!$tr.length) {
					return;
				}
				abrirConsultaCuentaAsientoFila($tr);
			});

		$('#consultacuentaModal')
			.off('shown.bs.modal.asientoExt')
			.on('shown.bs.modal.asientoExt', function () {
				window.__asientoAbriendoModalCuenta = false;
				$(this).find('[autofocus]').focus();
			})
			.off('hidden.bs.modal.asientoExt')
			.on('hidden.bs.modal.asientoExt', function () {
				window.__asientoAbriendoModalCuenta = false;
				setTimeout(function () {
					window.__asientoConsultaCuentaOrigen = false;
				}, 0);
			});

		$(document)
			.off('click.asientoExtElige', '.eligeconsultacuentacontable')
			.on('click.asientoExtElige', '.eligeconsultacuentacontable', function () {
				if (!window.__asientoConsultaCuentaOrigen) {
					return;
				}
				var $trModal = $(this).closest('tr');
				var data = {
					id: $.trim($trModal.find('.cuentacontable_id').first().text()),
					codigo: $.trim($trModal.find('.codigocuentacontable').first().text()),
					nombre: $.trim($trModal.find('.nombrecuentacontable').first().text()),
				};
				if (aplicarEleccionModalCuentaAsiento(data)) {
					$('#consultacuentaModal').modal('hide');
				}
			});

		$(document)
			.off('change.asientoExt input.asientoExt', '#cuenta-asiento-table .debeasiento')
			.on('change.asientoExt input.asientoExt', '#cuenta-asiento-table .debeasiento', function (event) {
				event.preventDefault();
				var $tr = $(this).closest('tr');
				exclusividadDebeHaberFilaAsiento($tr, 'debe');
				if (event.type === 'change') {
					soltarSaldoSugeridoSiLoEdito($tr);
					marcaAsientoLineaManual($tr);
				}
				sumaMontoAsiento();
				actualizarSaldoSugeridoAsientoIe();
			});

		$(document)
			.off('change.asientoExt input.asientoExt', '#cuenta-asiento-table .haberasiento')
			.on('change.asientoExt input.asientoExt', '#cuenta-asiento-table .haberasiento', function (event) {
				event.preventDefault();
				var $tr = $(this).closest('tr');
				exclusividadDebeHaberFilaAsiento($tr, 'haber');
				if (event.type === 'change') {
					soltarSaldoSugeridoSiLoEdito($tr);
					marcaAsientoLineaManual($tr);
				}
				sumaMontoAsiento();
				actualizarSaldoSugeridoAsientoIe();
			});

		$(document)
			.off('change.asientoExt input.asientoExt', '#cuenta-asiento-table .cotizacionasiento')
			.on('change.asientoExt input.asientoExt', '#cuenta-asiento-table .cotizacionasiento', function (event) {
				event.preventDefault();
				sumaMontoAsiento();
			});

		$(document)
			.off('change.asientoExt', '#cuenta-asiento-table .monedaasiento')
			.on('change.asientoExt', '#cuenta-asiento-table .monedaasiento', function (event) {
				event.preventDefault();
				leeCotizacionAsiento(this);
			});
	}

	function esPantallaIngresoEgresoAsiento() {
		var action = String($('#form-general').attr('action') || '');
		return action.indexOf('ingresoegreso') !== -1;
	}

	/** Haber − Debe del resto del asiento. Positivo: falta al Debe. Negativo: falta al Haber. */
	function saldoPendienteContrapartidaAsiento($trExcluir) {
		var debe = 0;
		var haber = 0;
		$('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').each(function () {
			if ($trExcluir && this === $trExcluir[0]) {
				return;
			}
			debe += parseMontoAsiento($(this).find('.debeasiento').val());
			haber += parseMontoAsiento($(this).find('.haberasiento').val());
		});
		return Math.round((haber - debe) * 100) / 100;
	}

	function filaAsientoTieneCuenta($tr) {
		var id = parseInt($tr.find('.cuentacontable_id').val() || '0', 10) || 0;
		var codigo = String($tr.find('.codigoasiento').val() || '').trim();
		return id > 0 || codigo !== '';
	}

	function soltarSaldoSugeridoSiLoEdito($tr) {
		if (!$tr || !$tr.length || String($tr.attr('data-saldo-sugerido') || '') !== '1') {
			return;
		}
		var dif = saldoPendienteContrapartidaAsiento($tr);
		var esperadoDebe = dif > 0.009 ? Math.round(dif * 100) / 100 : 0;
		var esperadoHaber = dif < -0.009 ? Math.round(Math.abs(dif) * 100) / 100 : 0;
		var actualDebe = parseMontoAsiento($tr.find('.debeasiento').val());
		var actualHaber = parseMontoAsiento($tr.find('.haberasiento').val());
		if (Math.abs(actualDebe - esperadoDebe) > 0.009 || Math.abs(actualHaber - esperadoHaber) > 0.009) {
			$tr.removeAttr('data-saldo-sugerido');
		}
	}

	function escribirSaldoSugeridoEnFila($tr, dif) {
		var textoDebe = dif > 0.009 ? formateaMontoTotalAsiento(dif) : '';
		var textoHaber = dif < -0.009 ? formateaMontoTotalAsiento(Math.abs(dif)) : '';
		var $debe = $tr.find('.debeasiento');
		var $haber = $tr.find('.haberasiento');
		var cambio = false;
		if ($debe.val() !== textoDebe) {
			$debe.val(textoDebe);
			cambio = true;
		}
		if ($haber.val() !== textoHaber) {
			$haber.val(textoHaber);
			cambio = true;
		}
		return cambio;
	}

	/**
	 * I/E: el renglón nuevo trae lo que falta para cerrar la contrapartida
	 * (total de la operación menos lo ya imputado). Sigue el saldo hasta que
	 * eligen cuenta o editan el importe a mano.
	 */
	function precargarSaldoContrapartidaAsiento($tr) {
		if (!esPantallaIngresoEgresoAsiento() || !$tr || !$tr.length) {
			return;
		}
		$('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').removeAttr('data-saldo-sugerido');
		$tr.attr('data-saldo-sugerido', '1');
		if (escribirSaldoSugeridoEnFila($tr, saldoPendienteContrapartidaAsiento($tr))) {
			sumaMontoAsiento();
		}
	}

	function actualizarSaldoSugeridoAsientoIe() {
		if (!esPantallaIngresoEgresoAsiento() || window._ieActualizandoSaldoSugerido) {
			return;
		}
		var $filas = $('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').filter(function () {
			return String($(this).attr('data-saldo-sugerido') || '') === '1';
		});
		if (!$filas.length) {
			return;
		}
		window._ieActualizandoSaldoSugerido = true;
		var cambio = false;
		$filas.each(function () {
			var $tr = $(this);
			if (filaAsientoTieneCuenta($tr)) {
				$tr.removeAttr('data-saldo-sugerido');
				return;
			}
			var activo = document.activeElement;
			if (activo && ($tr.find('.debeasiento')[0] === activo || $tr.find('.haberasiento')[0] === activo)) {
				return;
			}
			if (escribirSaldoSugeridoEnFila($tr, saldoPendienteContrapartidaAsiento($tr))) {
				cambio = true;
			}
		});
		window._ieActualizandoSaldoSugerido = false;
		if (cambio) {
			sumaMontoAsiento();
		}
	}

    function agregaRenglonCuentaAsiento(event){
    	event.preventDefault();
    	let renglon = $('#template-renglon-cuenta-asiento').html();
		let $filasAsiento = $("#tbody-cuenta-asiento-table tr.item-cuenta-asiento");
		let monedaDefault = $filasAsiento.first().find('.monedaasiento').val();
		let detalleDefault = $filasAsiento.last().find('.observacionasiento').val() || '';

    	$("#tbody-cuenta-asiento-table").append(renglon);
    	actualizaRenglonesCuentaAsiento();

		// Default de moneda = 1.er renglón (sin bloquear mezcla: pantallas de proceso / otros sistemas)
		let $nuevo = $("#tbody-cuenta-asiento-table").children().last();
		if ((detalleDefault || '').trim().length) {
			$nuevo.find('.observacionasiento').val(detalleDefault);
		}
		if (monedaDefault) {
			$nuevo.find('.monedaasiento').val(monedaDefault);
			var cotDefault = $("#tbody-cuenta-asiento-table").children(':first').find('.cotizacionasiento').val();
			if (cotDefault) {
				$nuevo.find('.cotizacionasiento').val(cotDefault);
			}
			leeCotizacionAsiento($nuevo.find('.monedaasiento'));
		}
		marcaAsientoLineaManual($nuevo);

		activa_eventosAsiento(false);

		if (window.AsientoMontosFormato) {
			AsientoMontosFormato.initEnContenedor($("#tbody-cuenta-asiento-table tr.item-cuenta-asiento").last());
		}

		precargarSaldoContrapartidaAsiento($nuevo);
		enfocarCampoAsiento($nuevo.find('.codigoasiento').get(0));
    }

	window.asientoExternoBorrarUltimaLineaSiCuentaVacia = function () {
		var $ultima = $('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').last();
		if (!$ultima.length || filaAsientoTieneCuenta($ultima)) {
			return false;
		}
		eliminarRenglonAsientoVacio($ultima);
		return true;
	};

    function borraRenglonCuentaAsiento(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
		window.flAsientoEditadoManual = true;
    	actualizaRenglonesCuentaAsiento();
		sumaMontoAsiento();
		actualizarSaldoSugeridoAsientoIe();
    }

    function actualizaRenglonesCuentaAsiento() {
    	var item = 1;

    	$("#tbody-cuenta-asiento-table .iicuentacontable").each(function() {
    		$(this).val(item++);
    	});
    }

	function urlCentrocostoCuentaContable(cuentacontable_id, centrocosto_id) {
		var url = carpetaBase+'/contable/cuentacontable/leercuentacontablecentrocosto/'+cuentacontable_id;
		var cc = parseInt(centrocosto_id || '0', 10) || 0;
		if (cc > 0) {
			url += (url.indexOf('?') === -1 ? '?' : '&') + 'incluir=' + cc;
		}
		return url;
	}

	function llenarSelectCentroCostoAsiento($sel, data, centrocosto_id) {
		if (typeof window.llenarSelectCentrosCostoCuenta === 'function') {
			return window.llenarSelectCentrosCostoCuenta($sel, data, centrocosto_id);
		}

		if (data === "No maneja centro de costo" || data === "Cuenta inexistente") {
			$sel.empty();
			$sel.append('<option value="0" selected>Sin CC</option>');
			$sel.attr("readonly", true);
			return;
		}

		var cta = $.map(data, function(value, index){
			return [value];
		});
		$sel.empty();
		$sel.append('<option value="">-- Seleccione CC --</option>');
		var seleccionado = false;
		$.each(cta, function(index,value){
			if (value.id == centrocosto_id) {
				$sel.append('<option value="'+value.id+'" selected>'+value.codigo+'-'+value.nombre+'</option>');
				seleccionado = true;
			} else {
				$sel.append('<option value="'+value.id+'">'+value.codigo+'-'+value.nombre+'</option>');
			}
		});
		if (!seleccionado && cta.length === 1) {
			$sel.find('option[value=""]').remove();
			$sel.append('<option value="'+cta[0].id+'" selected>'+cta[0].codigo+'-'+cta[0].nombre+'</option>');
			seleccionado = true;
		}
		if (!seleccionado && parseInt(centrocosto_id || '0', 10) > 0) {
			$sel.append('<option value="'+centrocosto_id+'" selected>'+centrocosto_id+'</option>');
		}
		$sel.attr("readonly", false);
	}

	// Devuelve la promesa del $.get para que el llamador pueda esperar el alta de los CC.
	function completarCentroCostoAsiento(ptrcodigo, cuentacontable_id, centrocosto_id){
		return $.get(urlCentrocostoCuentaContable(cuentacontable_id, centrocosto_id), function(data){
			llenarSelectCentroCostoAsiento($(ptrcodigo).parents("tr").find('.centrocostoasiento'), data, centrocosto_id);
        });
    }

	function leeCentroCostoAsiento(ptr) 
	{
		var codigo = $(ptr);
		var codigo_ant = $(ptr).parents("tr").find(".codigo_previo_cuentacontable").val();
		var codigo_nuevo = codigo.val();

		if (codigo_nuevo != codigo_ant)
		{
			let empresa_id = $("#empresa_id").val();

			if (!empresa_id)
				alert("Debe ingresar empresa");
			else
			{
				let url_cta = carpetaBase+'/contable/cuentacontable/leercuentacontableporcodigo/'+empresa_id+'/'+codigo_nuevo;

				return $.get(url_cta, function(data){
					if (typeof cuentaContableEstaInhabilitada === 'function' && cuentaContableEstaInhabilitada(data)) {
						alert(mensajeCuentaContableInhabilitada(data));
						$(codigo).val('');
						$(codigo).parents("tr").find('.cuentacontable_id').val('');
						return;
					}
					var $trCc = $(codigo).parents("tr");
					$trCc.find('.cuentacontable_id').val(data.id);
					$trCc.find(".cuentacontable_id_previa").val(data.id);
					$trCc.find(".nombrecuentacontable").val(data.nombre);
					$trCc.find(".codigo_previo_cuentacontable").val(codigo_nuevo);
					if (data.manejaccosto === 'S')
					{
						$trCc.find('.centrocostoasiento').attr("readonly", false);

						var ccPrevio = parseInt($trCc.find('.centrocostoasiento_id_previo').val() || '0', 10) || 0;
						completarCentroCosto(codigo, data.id, ccPrevio);
					}
					else
					{
						$trCc.find('.centrocostoasiento').empty();
						$trCc.find('.centrocostoasiento').append('<option value="0" selected>Sin CC</option>');
						$trCc.find('.centrocostoasiento').attr("readonly", true);
					}
				});
			}
		}
	}

	function completarCentroCosto(ptrcodigo, cuentacontable_id, centrocosto_id){
		return $.get(urlCentrocostoCuentaContable(cuentacontable_id, centrocosto_id), function(data){
			llenarSelectCentroCostoAsiento($(ptrcodigo).parents("tr").find('.centrocostoasiento'), data, centrocosto_id);
        });
    }

	function controlaCentroCosto()
	{
		var flError = false;

		$("#tbody-cuenta-asiento-table .centrocostoasiento").each(function () {
			var $sel = $(this);
			if ($sel.prop('disabled') || $sel.is('[readonly]')) {
				return;
			}
			var val = String($sel.val() || '').trim();
			if (val !== '' && val !== '0') {
				return;
			}
			var requiereCc = $sel.find('option').filter(function () {
				var v = String(this.value || '').trim();
				return v !== '' && v !== '0';
			}).length > 0;
			if (requiereCc) {
				flError = true;
				return false;
			}
		});

		return flError;
	}

	function leeCotizacionAsiento(ptr)
	{
		let fecha = (typeof window.asientoFechaIso === 'function')
			? window.asientoFechaIso()
			: $('#fecha_iso').val() || $('#fecha').val();
		let moneda_id = $(ptr).parents("tr").find('.monedaasiento').val();
		let url_cot = carpetaBase+'/configuracion/leercotizacion/'+fecha+'/'+moneda_id;
	
		$.get(url_cot, function(data){
			var $cot = $(ptr).parents("tr").find('.cotizacionasiento');
			$cot.val(data.cotizacionventa);
			if (window.AsientoMontosFormato) {
				AsientoMontosFormato.formatearInput($cot[0]);
			}
			sumaMontoAsiento();
		});
	}

	function parseMontoArAsiento(valor) {
		if (valor == null || valor === '') {
			return 0;
		}
		var t = String(valor).trim().replace(/\s/g, '');
		if (t.indexOf(',') >= 0) {
			t = t.replace(/\./g, '').replace(',', '.');
		} else if (/^\d{1,3}(\.\d{3})+$/.test(t)) {
			t = t.replace(/\./g, '');
		}
		var n = parseFloat(t);
		return isNaN(n) ? 0 : Math.round(n * 100) / 100;
	}

	function parseMontoAsiento(valor) {
		if (window.AsientoMontosFormato && window.AsientoMontosFormato.parseDecimal) {
			return AsientoMontosFormato.parseDecimal(valor);
		}
		return parseMontoArAsiento(valor);
	}

	function formateaMontoTotalAsiento(n) {
		if (window.AsientoMontosFormato && window.AsientoMontosFormato.fmt) {
			return AsientoMontosFormato.fmt(n);
		}
		return Number(n || 0).toLocaleString('es-AR', {
			minimumFractionDigits: 2,
			maximumFractionDigits: 2
		});
	}

	/**
	 * Una línea no puede tener Debe y Haber juntos (OPP 46358: el balance
	 * aparentaba cerrar y ERP/Anita guardaban importes distintos).
	 */
	function exclusividadDebeHaberFilaAsiento($tr, origen) {
		if (!$tr || !$tr.length) {
			return;
		}
		var $debe = $tr.find('.debeasiento');
		var $haber = $tr.find('.haberasiento');
		var debe = parseMontoAsiento($debe.val());
		var haber = parseMontoAsiento($haber.val());
		if (!(debe > 0.000001) || !(haber > 0.000001)) {
			return;
		}
		if (origen === 'debe') {
			$haber.val('');
		} else {
			$debe.val('');
		}
	}

	/**
	 * @returns {{ok:boolean, mensaje?:string, $tr?:JQuery}}
	 */
	function validarLineasAsientoSinDebeYHaber() {
		var mala = null;
		$('#tbody-cuenta-asiento-table tr.item-cuenta-asiento').each(function (idx) {
			var $tr = $(this);
			var debe = parseMontoAsiento($tr.find('.debeasiento').val());
			var haber = parseMontoAsiento($tr.find('.haberasiento').val());
			if (debe > 0.000001 && haber > 0.000001) {
				mala = { n: idx + 1, $tr: $tr };
				return false;
			}
		});
		if (!mala) {
			return { ok: true };
		}
		return {
			ok: false,
			mensaje: 'La línea ' + mala.n + ' del asiento tiene importe en Debe y en Haber. Deje solo un lado.',
			$tr: mala.$tr
		};
	}

	window.validarLineasAsientoSinDebeYHaber = validarLineasAsientoSinDebeYHaber;
	window.exclusividadDebeHaberFilaAsiento = exclusividadDebeHaberFilaAsiento;

	function sumaMontoAsiento()
	{
		let totalDebeAsiento = 0;
		let totalHaberAsiento = 0;
		// Con monedas mezcladas, totales en la moneda del primer renglón con importe
		// (misma regla que AsientoBalanceSupport::totalesEnMonedaPrimeraLinea).
		let monedaBase = null;
		let cotizacionBase = 0;

		$("#tbody-cuenta-asiento-table tr").each(function() {
			let $tr = $(this);
			let debe = parseMontoAsiento($tr.find('.debeasiento').val());
			let haber = parseMontoAsiento($tr.find('.haberasiento').val());

			if (!(debe > 0.000001) && !(haber > 0.000001)) {
				return;
			}

			let moneda = parseInt($tr.find('.monedaasiento').val() || '0', 10) || 0;
			let cotizacion = parseMontoAsiento($tr.find('.cotizacionasiento').val());
			if (monedaBase === null) {
				monedaBase = moneda;
				cotizacionBase = cotizacion;
			}

			let coef = 1;
			if (moneda > 0 && monedaBase > 0 && moneda !== monedaBase) {
				let cot = moneda === 1 ? cotizacionBase : cotizacion;
				if (cot > 1.0001 && typeof calculaCoeficienteMoneda === 'function') {
					coef = calculaCoeficienteMoneda(monedaBase, moneda, cot);
				}
			}

			if (debe > 0.000001) {
				totalDebeAsiento += debe * coef;
			}
			if (haber > 0.000001) {
				totalHaberAsiento += haber * coef;
			}
		});

		totalDebeAsiento = Math.round(totalDebeAsiento * 100) / 100;
		totalHaberAsiento = Math.round(totalHaberAsiento * 100) / 100;

		$("#totaldebeasiento").val(formateaMontoTotalAsiento(totalDebeAsiento));
		$("#totalhaberasiento").val(formateaMontoTotalAsiento(totalHaberAsiento));
	}

	window.sumaMontoAsiento = sumaMontoAsiento;
