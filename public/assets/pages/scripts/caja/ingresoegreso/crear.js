var cuentacajaxcodigo;
var nombrexcodigo;
var codigoxcodigo;
var totalDebe = 0;
var totalHaber = 0;
var totalDebeAsiento = 0;
var totalHaberAsiento = 0;
var totalMoneda=[];
var idMoneda=[];
var descripcionMoneda=[];
var flCrear;
var flModificaAsiento;
var ingresoEgresoAbrevTipo = '';
var ABREV_TRANSFERENCIA_IE = 'TRA';
var ABREV_CANJE_CHEQUE_IE = 'CANJE';
var ABREV_OPV_IE = 'OPV';
var ABREV_MULTICHEQUE_IE = 'IMC';
var metaMultichequeIe = (function () {
	var el = document.getElementById('ie-multicheque-meta');
	if (!el) {
		return { disponible: false, cuentacaja_id: 0, codigo: '', nombre: '' };
	}
	try {
		return JSON.parse(el.textContent || '{}') || {};
	} catch (e) {
		return { disponible: false, cuentacaja_id: 0, codigo: '', nombre: '' };
	}
})();
var montoPendienteSp = 0;
var retencionesSpIe = 0;
var contrapartidaSpIe = 0;
var brutoSpIe = 0;
   
    $(function () {
        $('#agrega_renglon_cuenta').on('click', agregaRenglonCuenta);
        $(document).on('click', '.eliminar_cuenta', borraRenglonCuenta);
		$('#ie-agrega-renglon-archivo').on('click', agregaRenglonArchivo);
        $(document).on('click', '.ie-eliminararchivo', borraRenglonArchivo);
		$(document).on('click', '.eliminar-archivo-ie', function (e) {
			e.preventDefault();
			$(this).closest('.ie-archivo-item').remove();
		});

		// admin/crear.js monta jQuery Validate y no ignora .modal: los required de
		// liquidación tarjeta (dentro de #form-general) disparaban «Falta: Tarjeta»
		// aunque la OPP ya se grababa por AJAX.
		reforzarIgnoreModalesValidateIe();

		flCrear = document.getElementById("crear");
		flModificaAsiento = false;
		montoPendienteSp = parseFloat($('#solicitudpago_monto_pendiente').val() || '0') || 0;
		retencionesSpIe = parseFloat($('#solicitudpago_monto_pendiente').attr('data-retenciones') || '0') || 0;
		contrapartidaSpIe = parseFloat($('#solicitudpago_monto_pendiente').attr('data-contrapartida') || '0') || 0;
		brutoSpIe = parseFloat($('#solicitudpago_monto_pendiente').attr('data-bruto') || '0') || 0;
		if (parseInt($('#solicitudpago_id').val() || '0', 10) > 0) {
			// Forzar regeneración del asiento desde cuentas de la SP
			flModificaAsiento = true;
		}

		buscaTipoTransaccionCaja();
		activa_eventos(true);
		if (typeof activaEventosChequesIngresoEgreso === 'function') {
			activaEventosChequesIngresoEgreso();
		}
		initModoUsoIe();

		function marcarSolapaIeActiva($boton) {
			$('#tabs-ingresoegreso .nav-link').removeClass('active');
			$boton.addClass('active');
		}

		function ocultarSolapasIe() {
			$(".form1").hide();
			$(".form2").hide();
			$(".form3").hide();
			$(".form4").hide();
			$(".formasientoexterno").hide();
			$(".form6").hide();
		}

		$("#botonform1").click(function(e){
			e.preventDefault();
			ocultarSolapasIe();
			$(".form1").show();
			marcarSolapaIeActiva($(this));
        });
		$("#botonform2").click(function(e){
			e.preventDefault();
			ocultarSolapasIe();
			$(".form2").show();
			marcarSolapaIeActiva($(this));
        });
		$("#botonform3").click(function(e){
			e.preventDefault();
			if (esOperacionVariaIngresoEgreso()) {
				alert('La operación varia (OPV) no admite comprobantes. Armá solo el asiento contable.');
				return;
			}
			ocultarSolapasIe();
			$(".form3").show();
			marcarSolapaIeActiva($(this));
        });
		$("#botonform4").click(function(e){
			e.preventDefault();
			ocultarSolapasIe();
			$(".form4").show();
			marcarSolapaIeActiva($(this));
        });
		$("#botonform5").click(function(e){
			e.preventDefault();
			if (esPagoSolicitudPagoIe()) {
				flModificaAsiento = true;
			}
			// Solo genera el asiento cuando se crea la operacion
			if (flCrear || flModificaAsiento)
				generaAsientoContable();

			ocultarSolapasIe();
			$(".formasientoexterno").show();
			marcarSolapaIeActiva($(this));
        });
		$("#botonform6").click(function(e){
			e.preventDefault();
			ocultarSolapasIe();
			$(".form6").show();
			marcarSolapaIeActiva($(this));
        });

		$("#boton-copia-ie").click(function(){
			$('#copiaringresoegresoModal').modal('show');
        });

		$('#aceptacopiaringresoegresoModal').on('click', function () {

			$('#copiaringresoegresoModal').modal('hide');

			let url = carpetaBase+'/caja/copiar_ingresoegreso';

			$.post(url, {_token: $('input[name=_token]').val(), 
						id: $('#id').val(),
						fecha: $('#fechacopia').val()}, function(data)
						{ 
							alert("TRANSACCION DE CAJA COPIADA CORRECTAMENTE GENERO EL ID:"+data.caja_movimiento_id+" NUMERO: "+data.numerotransaccion); 
						});
    	});

		$('#cierracopiaringresoegresoModal').on('click', function () {
			$('#copiaringresoegresoModal').modal('hide');
		});

		// La reversión (fecha incluida) la confirma anular_revertir.js.

		// Alta: 1 renglón vacío. Transferencia (TRA) pasa a 2 vía asegurarRenglonesCuentaPorTipo.
		if (flCrear && $("#tbody-cuenta-table .item-cuenta").length === 0) {
			agregaUnRenglon();
		}
		asegurarRenglonesCuentaPorTipo();
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.initEnContenedor === 'function') {
			AsientoMontosFormato.initEnContenedor('#cuenta-table');
		}

		// Lee monedas. sumaMonto corre a los 300 ms: si llega antes, la etiqueta
		// no puede quedar en "undefined". Al volver el listado se recalcula.
		$.get(carpetaBase+'/configuracion/leermoneda', function(data){
			var monedas = $.map(data, function(value, index){
				return [value];
			});
			idMoneda = [];
			descripcionMoneda = [];
			$.each(monedas, function(index,value){
				idMoneda.push(value.id);
				descripcionMoneda[value.id] = value.abreviatura;
			});
			sumaMonto();
		});

		// Muestra sumatoria de montos del ingreso egreso
		setTimeout(() => {
			alinearCotizacionesAsientoDesdeCajaIe();
			sumaMonto();
		}, 300);

		$( "#botonform0" ).click(function() {
			if (window.ieGrabacionEnCurso) {
				return;
			}
			iniciarBannerGrabacionIe();

			let flError = false;

			$("#tbody-cuenta-table .item-cuenta").each(function() {
				var $trCta = $(this);
				var $monCta = $trCta.find('.moneda');
				if (renglonCuentaVacio($trCta)) {
					$monCta.prop('required', false);
					return;
				}
				$monCta.prop('required', true);
				if ($monCta.val() === '') {
					alert("Debe ingresar moneda en la cuenta de caja. Si paga solo con cheque emitido, deje el renglón de cuentas de caja vacío o elimínelo.");
					flError = true;
					$monCta.trigger('focus');
					return false;
				}
			});

			$("#tbody-cheque-emitido-table .item-cheque-emitido").each(function () {
				var $trCh = $(this);
				var montoCh = parseTotalAsientoCampo($trCh.find('.montocheque_emitido').val());
				if (!(montoCh > 0.000001)) {
					return;
				}
				if (!$trCh.find('.moneda_emitido_id').val()) {
					alert("Debe ingresar moneda en el cheque emitido.");
					flError = true;
					return false;
				}
			});

			if (!flError && esCanjeChequesIngresoEgreso() && !validarReemplazosCanjeChequesIe()) {
				flError = true;
			}

			if (!flError && esMultichequeIngresoEgreso()) {
				sincronizarLineaCajaMultichequeIe();
				if (totalChequesRecibidosIe() <= 0.009) {
					alert('Ingreso Multicheque: cargue al menos un cheque recibido con importe.');
					flError = true;
					$('#botonform2').trigger('click');
				}
			}

			sumaMonto();

			if (esTransferenciaIngresoEgreso()) {
				if (!validarBalanceCajaTransferencia()) {
					flError = true;
				}
			}

			if (!flError && !validarMontoSolicitudPagoIe()) {
				flError = true;
			}

			if (!flError && !validarCotizacionUnicaIe()) {
				flError = true;
			}
	
			if (flError) {
				liberarBannerGrabacionIe();
				return;
			}

			// OPV: asiento manual; no regenerar desde cuentas de caja.
			if (esOperacionVariaIngresoEgreso()) {
				flModificaAsiento = false;
				continuarGrabacionTrasValidaciones();
				return;
			}

			// Transferencia: regenera asiento on-the-fly y luego valida/graba
			if (esTransferenciaIngresoEgreso()) {
				flModificaAsiento = true;
				generaAsientoContable(function (ok) {
					if (!ok) {
						liberarBannerGrabacionIe();
						return;
					}
					sumaMontoAsiento();
					if (!validarBalanceAsientoTransferencia()) {
						liberarBannerGrabacionIe();
						muestraVentanaAsiento();
						return;
					}
					continuarGrabacionTrasValidaciones();
				});
				return;
			}

			// Valida montos asiento
			sumaMontoAsiento();

			// Regenera asiento si cambió caja/cheques (incluye OP solo con cheque emitido)
			// o si es pago SP (el asiento de la solicitud trae su banco; si se eligió
			// otra cuenta financiera hay que regenerarlo, OP 125043).
			if (flModificaAsiento || (esPagoSolicitudPagoIe() && !asientoIeBalanceado())) {
				flModificaAsiento = true;
				generaAsientoContable(function (ok) {
					if (!ok) {
						liberarBannerGrabacionIe();
						return;
					}
					sumaMontoAsiento();
					if (!validarBalanceAsientoIe()) {
						liberarBannerGrabacionIe();
						muestraVentanaAsiento();
						return;
					}
					continuarGrabacionTrasValidaciones();
				});
				return;
			}

			if (!validarBalanceAsientoIe())
			{
				flError = true;
				muestraVentanaAsiento();
			}
	
			if (!flError)
			{
				continuarGrabacionTrasValidaciones();
			} else {
				liberarBannerGrabacionIe();
			}
		});

		function continuarGrabacionTrasValidaciones()
		{
			if (esOperacionVariaIngresoEgreso()) {
				if (typeof window.limpiarComprobantesIvaIngresoEgreso === 'function') {
					window.limpiarComprobantesIvaIngresoEgreso();
				} else {
					$('#comprobantes_ivacompra_json').val('[]');
				}
				continuarGrabacionIngresoEgreso(totalDebe, totalHaber, parseTotalAsientoCampo($("#totaldebeasiento").val()));
				return;
			}

			if (typeof window.obtenerComprobantesIvaIngresoEgreso === 'function') {
				$('#comprobantes_ivacompra_json').val(JSON.stringify(window.obtenerComprobantesIvaIngresoEgreso()));
			}

			var comprobantesIva = typeof window.obtenerComprobantesIvaIngresoEgreso === 'function'
				? window.obtenerComprobantesIvaIngresoEgreso()
				: [];
			if (comprobantesIva.length > 0 && typeof window.validarComprobantesIvaContraCaja === 'function') {
				window.validarComprobantesIvaContraCaja(function (valido) {
					if (!valido) {
						liberarBannerGrabacionIe();
						return;
					}
					continuarGrabacionIngresoEgreso(totalDebe, totalHaber, parseTotalAsientoCampo($("#totaldebeasiento").val()));
				});
				return;
			}

			continuarGrabacionIngresoEgreso(totalDebe, totalHaber, parseTotalAsientoCampo($("#totaldebeasiento").val()));
		}

		function continuarGrabacionIngresoEgreso(totalDebe, totalHaber, totalDebeAsiento)
		{
			var flError = false;

			if (!validarBalanceAsientoIe()) {
				liberarBannerGrabacionIe();
				muestraVentanaAsiento();
				return;
			}

			if (esOperacionVariaIngresoEgreso()) {
				limpiarCuentasCajaOpvIe();
				sumaMontoAsiento();
				totalDebeAsiento = parseTotalAsientoCampo($("#totaldebeasiento").val());
				var totalHaberAsientoOpv = parseTotalAsientoCampo($("#totalhaberasiento").val());
				var totalAsientoOpv = totalDebeAsiento >= totalHaberAsientoOpv ? totalDebeAsiento : totalHaberAsientoOpv;
				if (totalAsientoOpv <= 0.02) {
					alert('La operación varia (OPV) requiere un asiento contable con importe.');
					flError = true;
					muestraVentanaAsiento();
				} else if (Math.abs(totalDebeAsiento - totalHaberAsientoOpv) > 0.02) {
					alert('El asiento de la operación varia no está balanceado (Debe ≠ Haber).');
					flError = true;
					muestraVentanaAsiento();
				}
			} else {
			// Una sola cuenta de caja en 0 + asiento con importe → copiar total asiento al monto
			copiarTotalAsientoAUnicaCuentaCajaSiCorresponde();
			sumaMonto();
			totalDebe = parseTotalAsientoCampo($("#totaldebe").val());
			totalHaber = parseTotalAsientoCampo($("#totalhaber").val());
			sumaMontoAsiento();
			totalDebeAsiento = parseTotalAsientoCampo($("#totaldebeasiento").val());
			var totalHaberAsientoCmp = parseTotalAsientoCampo($("#totalhaberasiento").val());
			var totalAsientoCmp = totalDebeAsiento >= totalHaberAsientoCmp ? totalDebeAsiento : totalHaberAsientoCmp;
			var totalOperacionCmp = (totalDebe >= totalHaber) ? totalDebe : totalHaber;
			var asientoEsperado = totalOperacionCmp;
			var porEncimaDeLaCaja = retencionesSpIe + contrapartidaSpIe + gastosLiquidacionTarjetaIe();
			if (porEncimaDeLaCaja > 0.009) {
				asientoEsperado = Math.round((totalOperacionCmp + porEncimaDeLaCaja) * 100) / 100;
			}

			if (totalAsientoCmp > 0.02 && totalOperacionCmp <= 0.02) {
				alert('Debe cargar el monto en las cuentas de caja. El asiento tiene importe pero las cuentas de caja quedaron en cero.');
				flError = true;
				muestraVentanaAsiento();
			} else if (totalOperacionCmp > 0.02 && totalAsientoCmp <= 0.02) {
				alert('Debe generar el asiento contable. Las cuentas de caja tienen importe pero el asiento quedó en cero.');
				flError = true;
				muestraVentanaAsiento();
			} else if (totalOperacionCmp > 0.02 && Math.abs(asientoEsperado - totalAsientoCmp) > 0.02) {
				// Solo discrepancia si la caja ya tenía (o quedó con) monto ≠ 0
				alert('Problemas en el asiento, no coincide el monto total de la operación con el asiento contable');
				flError = true;
				muestraVentanaAsiento();
			}

			if (!flError) {
				var hayCuentaSinMonto = false;
				$("#tbody-cuenta-table .item-cuenta").each(function () {
					var cta = parseInt($(this).find('.cuentacaja_id').val() || '0', 10) || 0;
					var monto = parseTotalAsientoCampo($(this).find('.monto').val());
					if (cta > 0 && Math.abs(monto) < 0.000001) {
						hayCuentaSinMonto = true;
					}
				});
				if (hayCuentaSinMonto) {
					alert('Ingrese un monto en todas las cuentas de caja seleccionadas.');
					flError = true;
				}
			}
			}

			if (!flError)
			{
				// Valida el ingreso de los centros de costo
				$("#cuenta-asiento-table .item-cuenta-asiento").each(function() {
					var ctaAsiento = parseInt($(this).find('.cuentacontable_id').val() || '0', 10) || 0;
					if (ctaAsiento <= 0) {
						return;
					}
					centrocostoasiento_id = $(this).find(".centrocostoasiento").val();
	
					if (!$.isNumeric(centrocostoasiento_id))
						flError = true;
				});
	
				if (flError)
				{
					alert('No puede grabar sin cargar los centros de costo');
					muestraVentanaAsiento();
				}
			}
	
			if (!flError) {
				$( "#form-general" ).submit();
			} else {
				liberarBannerGrabacionIe();
			}
		}
    });

	function esTeclaF1CuentaIe(e) {
		return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
	}

	function esTeclaEnterCuentaIe(e) {
		return e && (e.key === 'Enter' || e.keyCode === 13 || e.which === 13);
	}

	function modalConsultaCuentacajaAbiertoIe() {
		var $m = $('#consultacuentacajaModal');
		return $m.length && ($m.hasClass('show') || $m.is(':visible'));
	}

	function apuntarPtrsConsultaCuentaDesdeFila($tr) {
		cuentacajaxcodigo = $tr.find('.cuentacaja_id');
		nombrexcodigo = $tr.find('.nombre');
		codigoxcodigo = $tr.find('.codigo');
	}

	function abrirConsultaCuentaCajaFila($tr) {
		var empresa_id = $('#empresa_id').val();
		if (!empresa_id) {
			alert('Debe ingresar empresa');
			return;
		}
		window.consultaCuentacajaSoloTarjeta = false;
		window.ieLiquidacionTarjetaDestinoCaja = null;
		apuntarPtrsConsultaCuentaDesdeFila($tr);
		$('#consultacuentacaja').val('');
		$('#datoscuentacaja').html('');
		$('#consultacuentacajaModal').modal('show');
	}

	function setMonedaEnFilaIe($tr, monedaId) {
		var valor = monedaId ? String(monedaId) : '';
		$tr.find('.moneda').val(valor);
		$tr.find('.moneda_id_cuenta').val(valor);
	}

	function limpiarCuentaEnFilaIe($tr) {
		$tr.find('.cuentacaja_id, .cuentacaja_id_previa').val('');
		$tr.find('.codigo, .codigo_previo, .nombre').val('');
		setMonedaEnFilaIe($tr, '');
	}

	function aplicarCuentaCajaEnFilaIe($tr, data) {
		if (!$tr || !$tr.length || !data || !(parseInt(data.id, 10) > 0)) {
			return;
		}
		$tr.find('.cuentacaja_id').val(data.id);
		$tr.find('.cuentacaja_id_previa').val(data.id);
		$tr.find('.codigo').val(data.codigo != null ? data.codigo : $tr.find('.codigo').val());
		$tr.find('.codigo_previo').val(data.codigo != null ? data.codigo : $tr.find('.codigo').val());
		$tr.find('.nombre').val(data.nombre || '');
		if (data.moneda_id) {
			setMonedaEnFilaIe($tr, data.moneda_id);
			leeCotizacion($tr.find('.moneda'));
		}
		aplicarMontoDefaultSpSiCorresponde($tr);
		flModificaAsiento = true;
		sumaMonto();
	}

	window.aplicarCuentaNetoLiquidacionTarjeta = function (cuenta, cobrado) {
		var $filas = $('#tbody-cuenta-table tr.item-cuenta');
		var $fila = $filas.filter(function () {
			return (parseInt($(this).find('.cuentacaja_id').val() || '0', 10) || 0) > 0
				|| $.trim($(this).find('.codigo').val() || '') !== '';
		}).first();
		if (!$fila.length) {
			$fila = $filas.first();
		}
		if (!$fila.length) {
			agregaUnRenglon();
			$fila = $('#tbody-cuenta-table tr.item-cuenta').last();
		}
		aplicarCuentaCajaEnFilaIe($fila, cuenta || {});
		var $monto = $fila.find('.monto');
		var n = Number(cobrado);
		if (isNaN(n)) {
			n = 0;
		}
		$monto.val(String(n));
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.formatearInput === 'function') {
			AsientoMontosFormato.formatearInput($monto[0]);
		}
		$monto.trigger('change');
	};

	function enfocarCampoCuentaIe(el) {
		if (!el) {
			return;
		}
		setTimeout(function () {
			el.focus();
			if (typeof el.select === 'function' && el.tagName === 'INPUT' && el.type !== 'hidden') {
				el.select();
			}
		}, 0);
	}

	function listarCamposNavCuentaIe() {
		var out = [];
		$('#tbody-cuenta-table .item-cuenta').each(function () {
			$(this).find('.codigo, .monto, .cotizacion, .observacion').each(function () {
				if (this.disabled || this.readOnly) {
					return;
				}
				if (this.offsetParent === null) {
					return;
				}
				out.push(this);
			});
		});
		return out;
	}

	function siguienteCampoNavCuentaIe(actual) {
		var campos = listarCamposNavCuentaIe();
		var idx = campos.indexOf(actual);
		if (idx >= 0 && idx < campos.length - 1) {
			return campos[idx + 1];
		}
		return null;
	}

	function validarCodigoCuentaCajaIe($input, callback) {
		var $tr = $input.closest('tr.item-cuenta');
		var codigoNuevo = String($input.val() || '').trim();
		var empresaId = $('#empresa_id').val();

		if (!callback) {
			callback = function () {};
		}

		if (codigoNuevo === '') {
			limpiarCuentaEnFilaIe($tr);
			callback(false);
			return;
		}

		if (!empresaId) {
			alert('Debe ingresar empresa');
			callback(false);
			return;
		}

		var urlCta = carpetaBase + '/caja/cuentacaja/leercuentacajaporcodigo/' + encodeURIComponent(codigoNuevo);

		$.get(urlCta, { empresa_id: empresaId })
			.done(function (data) {
				if (data && parseInt(data.id, 10) > 0) {
					aplicarCuentaCajaEnFilaIe($tr, data);
					callback(true);
					return;
				}
				alert('No existe la cuenta de caja');
				limpiarCuentaEnFilaIe($tr);
				callback(false);
			})
			.fail(function (xhr) {
				var msg = 'No existe la cuenta de caja';
				if (xhr.responseJSON && xhr.responseJSON.error) {
					msg = xhr.responseJSON.error;
				}
				alert(msg);
				limpiarCuentaEnFilaIe($tr);
				callback(false);
			});
	}

	function setMontoCuentaIe($input, numero) {
		if (!$input || !$input.length) {
			return;
		}
		var n = Number(numero);
		if (isNaN(n)) {
			n = 0;
		}
		$input.val(String(n));
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.formatearInput === 'function') {
			AsientoMontosFormato.formatearInput($input[0]);
		}
	}

	function validarMontoCuentaIe(input) {
		var raw = String(input.value || '').trim();
		if (raw === '') {
			alert('Ingrese un monto');
			return false;
		}
		var valor = parseTotalAsientoCampo(raw);
		if (isNaN(valor) || Math.abs(valor) < 0.000001) {
			alert('Monto inválido');
			return false;
		}
		return true;
	}

	function validarCotizacionCuentaIe(input) {
		var raw = String(input.value || '').trim();
		if (raw === '') {
			alert('Ingrese la cotización');
			return false;
		}
		var valor = parseTotalAsientoCampo(raw);
		if (isNaN(valor) || valor <= 0) {
			alert('Cotización inválida');
			return false;
		}
		return true;
	}

	function avanzarTrasCampoCuentaIe(input) {
		var next = siguienteCampoNavCuentaIe(input);
		if (next) {
			enfocarCampoCuentaIe(next);
			return;
		}
		agregaUnRenglon();
	}

	function minimoRenglonesCuentaCajaIe() {
		if (esOperacionVariaIngresoEgreso()) {
			return 0;
		}
		return esTransferenciaIngresoEgreso() ? 2 : 1;
	}

	function eliminarRenglonCuentaCajaVacio($tr) {
		if (!$tr || !$tr.length) {
			return;
		}
		var $filas = $('#tbody-cuenta-table tr.item-cuenta');
		if ($filas.length <= minimoRenglonesCuentaCajaIe()) {
			limpiarCuentaEnFilaIe($tr);
			$tr.find('.monto, .observacion').val('');
			$tr.find('.cotizacion').val('0');
			sumaMonto();
			flModificaAsiento = true;
			enfocarCampoCuentaIe($tr.find('.codigo').get(0));
			return;
		}
		var $prev = $tr.prev('tr.item-cuenta');
		var $sig = $tr.next('tr.item-cuenta');
		$tr.remove();
		actualizaRenglonesCuenta();
		sumaMonto();
		flModificaAsiento = true;
		var $foco = $prev.length ? $prev : $sig;
		if ($foco.length) {
			enfocarCampoCuentaIe($foco.find('.codigo').get(0));
		}
	}

	function manejarEnterCampoCuentaIe(input) {
		var $input = $(input);

		if ($input.hasClass('codigo')) {
			var codigo = String($input.val() || '').trim();
			if (codigo === '') {
				var $trVacia = $input.closest('tr.item-cuenta');
				var ctaId = parseInt($trVacia.find('.cuentacaja_id').val() || '0', 10) || 0;
				if (ctaId <= 0) {
					eliminarRenglonCuentaCajaVacio($trVacia);
					return;
				}
				abrirConsultaCuentaCajaFila($trVacia);
				return;
			}
			validarCodigoCuentaCajaIe($input, function (ok) {
				if (ok) {
					leeCotizacion(input);
					avanzarTrasCampoCuentaIe(input);
				} else {
					enfocarCampoCuentaIe(input);
				}
			});
			return;
		}

		if ($input.hasClass('monto')) {
			if (!validarMontoCuentaIe(input)) {
				enfocarCampoCuentaIe(input);
				return;
			}
			leeCotizacion(input);
			sumaMonto();
			flModificaAsiento = true;
			avanzarTrasCampoCuentaIe(input);
			return;
		}

		if ($input.hasClass('cotizacion')) {
			if (!validarCotizacionCuentaIe(input)) {
				enfocarCampoCuentaIe(input);
				return;
			}
			sumaMonto();
			flModificaAsiento = true;
			avanzarTrasCampoCuentaIe(input);
			return;
		}

		if ($input.hasClass('observacion')) {
			avanzarTrasCampoCuentaIe(input);
		}
	}

	function activarTecladoGrillaCuentaIe() {
		if (window.__ieCuentaTecladoActivo) {
			return;
		}
		window.__ieCuentaTecladoActivo = true;

		document.addEventListener('keydown', function (e) {
			var target = e.target;
			if (!target || !target.closest) {
				return;
			}
			var tabla = target.closest('#cuenta-table');
			if (!tabla) {
				return;
			}
			var $tr = $(target).closest('tr.item-cuenta');
			if (!$tr.length) {
				return;
			}

			if (esTeclaF1CuentaIe(e)) {
				if (!$(target).hasClass('codigo') && !$(target).hasClass('nombre')) {
					return;
				}
				if (target.readOnly && !$(target).hasClass('nombre')) {
					return;
				}
				if (modalConsultaCuentacajaAbiertoIe()) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				if (typeof e.stopImmediatePropagation === 'function') {
					e.stopImmediatePropagation();
				}
				abrirConsultaCuentaCajaFila($tr);
				return;
			}

			if (!esTeclaEnterCuentaIe(e)) {
				return;
			}
			if (modalConsultaCuentacajaAbiertoIe() || document.querySelector('.modal.show')) {
				return;
			}
			if (target.tagName === 'TEXTAREA' || target.tagName === 'BUTTON' || target.tagName === 'SELECT') {
				return;
			}
			if (!$(target).is('.codigo, .monto, .cotizacion, .observacion')) {
				return;
			}
			if (target.readOnly || target.disabled) {
				return;
			}

			e.preventDefault();
			e.stopPropagation();
			if (typeof e.stopImmediatePropagation === 'function') {
				e.stopImmediatePropagation();
			}
			manejarEnterCampoCuentaIe(target);
		}, true);
	}

	function activa_eventos(flInicio)
	{
		// Si esta agregando items desactiva los eventos
		if (!flInicio)
		{
			$('#cuenta-table .consultacuentacaja').off('click');
			$('#cuenta-table .codigo').off('change');
			$('#cuenta-table .monto').off('change');
			$('#cuenta-table .moneda').off('change');
			$('#tipotransaccion_caja_id').off('change');
			$('#proveedor_id').off('change');
			$('#servicioterrestre_id').off('change');
			$('.tipocomision').off('change');
			$('#cuenta-table .cotizacion').off('change');
		}

		// Activa eventos de consulta
		activa_eventos_consultaproveedor();
		activa_eventos_consultaconceptogasto();
		if (typeof activa_eventos_consulta_cbu_pago === 'function') {
			activa_eventos_consulta_cbu_pago();
		}
		activarTecladoGrillaCuentaIe();

		$('#tipotransaccion_caja_id').on('change', function (event) {
			event.preventDefault();

			buscaTipoTransaccionCaja();
			flModificaAsiento = true;
			sumaMonto();
		});
		
		$('#cuenta-table .codigo').on('change', function (event) {
			event.preventDefault();
			var $input = $(this);
			validarCodigoCuentaCajaIe($input, function (ok) {
				if (ok) {
					leeCotizacion($input[0]);
					enfocarCampoCuentaIe($input.closest('tr').find('.monto')[0]);
				} else {
					enfocarCampoCuentaIe($input[0]);
				}
			});
		});

		$('#cuenta-table .consultacuentacaja').on('click', function (event) {
			event.preventDefault();
			abrirConsultaCuentaCajaFila($(this).closest('tr.item-cuenta'));
    	});

		$('#consultacuentacajaModal').off('shown.bs.modal.ieCuenta').on('shown.bs.modal.ieCuenta', function () {
			$(this).find('#consultacuentacaja, [autofocus]').first().focus();
		});

    	$('#aceptaconsultacuentacajaModal').off('click.ieCuenta').on('click.ieCuenta', function () {
        	$('#consultacuentacajaModal').modal('hide');
    	});

    	$(document).off('click.ieCuentaElige', '.eligeconsultacuentacaja').on('click.ieCuentaElige', '.eligeconsultacuentacaja', function () {
			if (window.ieLiquidacionTarjetaDestinoCaja) {
				var destinoLt = window.ieLiquidacionTarjetaDestinoCaja;
				window.ieLiquidacionTarjetaDestinoCaja = null;
				window.consultaCuentacajaSoloTarjeta = false;
				var $filaLt = $(this).closest('tr');
				var idLt = $.trim($filaLt.find('.cuentacaja_id').text() || $filaLt.children().eq(0).text());
				var codigoLt = $.trim($filaLt.find('.codigo').text());
				var nombreLt = $.trim($filaLt.find('.nombre').text());
				if (destinoLt.id) {
					$(destinoLt.id).val(idLt).attr('data-moneda-id', $.trim($filaLt.find('.moneda_id').text())).trigger('change');
				}
				if (destinoLt.codigo) {
					$(destinoLt.codigo).val(codigoLt);
				}
				if (destinoLt.nombre) {
					$(destinoLt.nombre).val(nombreLt);
				}
				$('#consultacuentacajaModal').modal('hide');
				return;
			}
			if (typeof cuentacajaxcodigoEmitido !== 'undefined' && cuentacajaxcodigoEmitido && cuentacajaxcodigoEmitido.length) {
				var $trE = cuentacajaxcodigoEmitido;
				var dataE = {
					id: $(this).parents("tr").find(".cuentacaja_id").text() || $(this).parents("tr").children().first().text(),
					nombre: $(this).parents("tr").find(".nombre").text(),
					codigo: $(this).parents("tr").find(".codigo").text(),
					moneda_id: $(this).parents("tr").find(".moneda_id").html()
				};
				if (typeof aplicarCuentaChequeEmitido === 'function') {
					aplicarCuentaChequeEmitido($trE, dataE, false);
				} else {
					$trE.find('.cuentacaja_emitido_id').val(dataE.id);
					$trE.find('.codigo_emitido').val(dataE.codigo);
					$trE.find('.nombre_emitido').val(dataE.nombre);
					$trE.find('.moneda_emitido_id').val(dataE.moneda_id);
				}
				if (typeof cargarEmisionChequeEmitido === 'function') {
					cargarEmisionChequeEmitido($trE, { forzarNumero: true });
				}
				cuentacajaxcodigoEmitido = null;
				$('#consultacuentacajaModal').modal('hide');
				flModificaAsiento = true;
				return;
			}
			if (typeof cuentacajaxcodigoReemplazo !== 'undefined' && cuentacajaxcodigoReemplazo && cuentacajaxcodigoReemplazo.length) {
				var $trR = cuentacajaxcodigoReemplazo;
				var dataR = {
					id: $(this).parents("tr").find(".cuentacaja_id").text() || $(this).parents("tr").children().first().text(),
					nombre: $(this).parents("tr").find(".nombre").text(),
					codigo: $(this).parents("tr").find(".codigo").text(),
					moneda_id: $(this).parents("tr").find(".moneda_id").html()
				};
				if (typeof aplicarCuentaChequeReemplazo === 'function') {
					aplicarCuentaChequeReemplazo($trR, dataR, false);
				} else {
					$trR.find('.cuentacaja_reemplazo_id').val(dataR.id);
					$trR.find('.codigo_reemplazo').val(dataR.codigo);
					$trR.find('.nombre_reemplazo').val(dataR.nombre);
					if (dataR.moneda_id) {
						$trR.find('.moneda_reemplazo_id').val(dataR.moneda_id);
					}
				}
				if (typeof cargarEmisionChequeReemplazo === 'function') {
					cargarEmisionChequeReemplazo($trR, { forzarNumero: true });
				}
				cuentacajaxcodigoReemplazo = null;
				$('#consultacuentacajaModal').modal('hide');
				flModificaAsiento = true;
				return;
			}
			if (!cuentacajaxcodigo || !cuentacajaxcodigo.length) {
				return;
			}
			var seleccion = $(this).parents("tr").children().html();
			var nombre = $(this).parents("tr").find(".nombre").html();
			var codigo = $(this).parents("tr").find(".codigo").html();
			var moneda_id = $(this).parents("tr").find(".moneda_id").html();
			var $tr = $(cuentacajaxcodigo).closest('tr.item-cuenta');

			aplicarCuentaCajaEnFilaIe($tr, {
				id: seleccion,
				codigo: codigo,
				nombre: nombre,
				moneda_id: moneda_id
			});
		
			$('#consultacuentacajaModal').modal('hide');
			flModificaAsiento = true;
			enfocarCampoCuentaIe($tr.find('.monto')[0]);
		});

		$('#cuenta-table .monto').on('change', function (event) {
			event.preventDefault();
			leeCotizacion(this);
			sumaMonto();
			flModificaAsiento = true;
		});

		$('#cuenta-table .moneda').on('change', function (event) {
			event.preventDefault();
			leeCotizacion(this);
			flModificaAsiento = true;
		});

		$('#cuenta-table .cotizacion').on('change', function (event) {
			event.preventDefault();
			var monedaId = $(this).closest('tr').find('.moneda').val();
			sincronizarCotizacionMonedaIe(monedaId, parseTotalAsientoCampo($(this).val()), this);
			sumaMonto();
			flModificaAsiento = true;
		});
	}

	function muestraVentanaAsiento()
	{
		if (totalDebeAsiento == 0 && totalHaberAsiento == 0)
			generaAsientoContable();

		$(".form1").hide();
		$(".form2").hide();
		$(".form3").hide();
		$(".form4").hide();
		$(".formasientoexterno").show();
		$(".form6").hide();
		$('#tabs-ingresoegreso .nav-link').removeClass('active');
		$('#botonform5').addClass('active');
	}

    function agregaRenglonCuenta(event){
    	event.preventDefault();

		agregaUnRenglon();
	}

	function agregaUnRenglon()
	{
    	let renglon = $('#template-renglon-cuenta').html();
		let monedaDefault = $("#tbody-cuenta-table").children(':first').find('.moneda').val();

    	$("#tbody-cuenta-table").append(renglon);
    	actualizaRenglonesCuenta();

		//let ptrUltimoRenglon = $("#tbody-cuenta-table").last().find('.moneda');

		// Lee cotizacion de la moneda
		//leeCotizacion(ptrUltimoRenglon);

		// Hace focus sobre el primer elemento de la tabla
		let ptrUltimoRenglon = $("#tbody-cuenta-table tr:last");
		aplicarMontoDefaultSpSiCorresponde(ptrUltimoRenglon);
		$(ptrUltimoRenglon).find('.codigo').focus();

		activa_eventos(false);

		flModificaAsiento = true;
		sumaMonto();
    }

    function borraRenglonCuenta(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
    	actualizaRenglonesCuenta();
		sumaMonto();
		flModificaAsiento = true;
    }

    function actualizaRenglonesCuenta() {
    	var item = 1;

    	$("#tbody-cuenta-table .iicuenta").each(function() {
    		$(this).val(item++);
    	});
    }

	function agregaRenglonArchivo(){
    	event.preventDefault();
    	var renglon = $('#ie-template-renglon-archivo').html();
    	if (!renglon) {
    		return;
    	}
    	$("#ie-tbody-tabla-archivo").append(renglon);
    }

    function borraRenglonArchivo() {
    	event.preventDefault();
    	var $tbody = $('#ie-tbody-tabla-archivo');
    	var $fila = $(this).closest('tr.item-archivo-ie');
    	if ($tbody.find('tr.item-archivo-ie').length <= 1) {
    		$fila.find('input[type=file]').val('');
    		return;
    	}
    	$fila.remove();
    }

    function actualizaArchivo(elem) {
	  	var fn = $(elem).val();
		var filename = fn.match(/[^\\/]*$/)[0]; // remove C:\fakename

		$(elem).parents("tr").find(".nombresanteriores").val(filename);
	}

	function leeCotizacion(ptr)
	{
		let fecha = $('#fecha').val();
		let moneda_id = $(ptr).parents("tr").find('.moneda').val();

		if (moneda_id > 0)
		{
			let url_cot = carpetaBase+'/configuracion/leercotizacion/'+fecha+'/'+moneda_id;
		
			$.get(url_cot, function(data){
				var $cot = $(ptr).parents("tr").find('.cotizacion');
				$cot.val(data.cotizacionventa);
				if (window.AsientoMontosFormato && typeof AsientoMontosFormato.formatearInput === 'function') {
					AsientoMontosFormato.formatearInput($cot[0]);
				}
				sincronizarCotizacionMonedaIe(moneda_id, parseTotalAsientoCampo($cot.val()), $cot[0]);
				sumaMonto();
			});
		}
	}

	function abreviaturaMonedaIe(monedaId)
	{
		var id = String(monedaId || '');
		if (id !== '' && descripcionMoneda[id]) {
			return descripcionMoneda[id];
		}
		var texto = '';
		$("#tbody-cuenta-table .moneda").each(function () {
			if (String($(this).val() || '') !== id) {
				return;
			}
			var opt = $.trim($(this).find('option:selected').text() || '');
			if (opt !== '' && opt !== '-- Seleccionar --') {
				texto = opt;
				return false;
			}
		});
		return texto !== '' ? texto : '';
	}

	function sumaMonto()
	{
		let monedaDefault = $("#tbody-cuenta-table").children(':first').find('.moneda').val();
		var wrapper = $(".totales-por-moneda");

		totalDebe = 0;
		totalHaber = 0;

		// Inicializa totales por moneda
		idMoneda.forEach(function(moneda, indice, array) {
			totalMoneda[moneda] = 0;
		});

		$("#tbody-cuenta-table .monto").each(function() {
            let valor = parseTotalAsientoCampo($(this).val());
			if (isNaN(valor)) {
				valor = 0;
			}
			let moneda = $(this).parents("tr").find('.moneda').val();
			let cotizacion = parseTotalAsientoCampo($(this).parents("tr").find('.cotizacion').val());
			if (isNaN(cotizacion)) {
				cotizacion = 0;
			}
			let coef = calculaCoeficienteMoneda(monedaDefault, moneda, cotizacion);
			if (typeof coef !== 'number' || isNaN(coef) || !isFinite(coef)) {
				coef = 1;
			}

            if (valor >= 0)
                totalDebe += valor * coef;
			else
			{
				if (valor > -999999999999 && valor < 0)
					totalHaber += Math.abs(valor) * coef;
			}

			if (moneda === '' || moneda == null) {
				return;
			}
			if (typeof totalMoneda[moneda] !== 'number' || isNaN(totalMoneda[moneda])) {
				totalMoneda[moneda] = 0;
			}
			totalMoneda[moneda] += valor;
        });

		$("#totaldebe").val(totalDebe.toFixed(2));
		$("#totalhaber").val(totalHaber.toFixed(2));

		if (typeof sumaMontosChequesIngresoEgreso === 'function') {
			var extraCheques = sumaMontosChequesIngresoEgreso();
			if (extraCheques.extraDebe) {
				totalDebe += extraCheques.extraDebe;
				$("#totaldebe").val(totalDebe.toFixed(2));
			}
			if (extraCheques.extraHaber) {
				totalHaber += extraCheques.extraHaber;
				$("#totalhaber").val(totalHaber.toFixed(2));
			}
		}

		if (monedaDefault > 0)
		{
			let abrev = abreviaturaMonedaIe(monedaDefault);
			let label = "Total Debe en "+abrev;
			$("#labeltotaldebe").html(label);

			label = "Total Haber en "+abrev;
			$("#labeltotalhaber").html(label);
		}

		// Muestra totales por moneda
		$(wrapper).empty();

		idMoneda.forEach(function(moneda, indice, array) {
			let detalleLabel = 'Total '+abreviaturaMonedaIe(moneda);

			if (typeof totalMoneda[moneda] === 'number' && !isNaN(totalMoneda[moneda]) && totalMoneda[moneda] != 0)
			{
				$(wrapper).append('<label class="col-lg-2 col-form-label">'+detalleLabel+'</label>');
				$(wrapper).append('<input type="text" class="form-control col-lg-1" readonly value="'+totalMoneda[moneda].toFixed(2)+'" />');
			}
		});

		actualizarAvisoMontoSpIe();
	}

	/**
	 * Parte del asiento de liquidación que no está en la caja:
	 * min(bruto, gastos). Con neto a favor asiento=bruto; con gastos > bruto asiento=gastos.
	 */
	function gastosLiquidacionTarjetaIe()
	{
		var lista = typeof window.obtenerComprobantesIvaIngresoEgreso === 'function'
			? window.obtenerComprobantesIvaIngresoEgreso()
			: [];
		var gastos = 0;
		var bruto = 0;
		(lista || []).forEach(function (c) {
			if (!c || !(c.liquidacion_tarjeta || c.tipo_tesoreria === 'LIQUIDACION_TARJETA')) {
				return;
			}
			var n = parseFloat(c.total);
			if (!isNaN(n) && n > 0) {
				gastos += n;
			}
			var b = parseFloat(c.bruto_cupones);
			if (!isNaN(b) && b > 0) {
				bruto += b;
			}
		});
		gastos = Math.round(gastos * 100) / 100;
		bruto = Math.round(bruto * 100) / 100;
		if (bruto <= 0) {
			return gastos;
		}
		if (gastos <= 0) {
			return bruto;
		}
		return Math.round(Math.min(bruto, gastos) * 100) / 100;
	}

	/**
	 * Si hay exactamente 1 cuenta de caja con monto 0 y el asiento tiene total,
	 * copia ese total al monto de la cuenta (1er pantalla).
	 */
	function copiarTotalAsientoAUnicaCuentaCajaSiCorresponde()
	{
		var $filas = [];
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var cta = parseInt($(this).find('.cuentacaja_id').val() || '0', 10) || 0;
			if (cta > 0) {
				$filas.push($(this));
			}
		});
		if ($filas.length !== 1) {
			return false;
		}
		var $tr = $filas[0];
		var montoActual = parseTotalAsientoCampo($tr.find('.monto').val());
		if (Math.abs(montoActual) > 0.000001) {
			return false;
		}
		sumaMontoAsiento();
		var debe = parseTotalAsientoCampo($("#totaldebeasiento").val());
		var haber = parseTotalAsientoCampo($("#totalhaberasiento").val());
		var totalAsiento = debe >= haber ? debe : haber;
		var porEncimaDeLaCaja = retencionesSpIe + contrapartidaSpIe + gastosLiquidacionTarjetaIe();
		if (porEncimaDeLaCaja > 0.009) {
			totalAsiento = Math.round((totalAsiento - porEncimaDeLaCaja) * 100) / 100;
		}
		if (!(totalAsiento > 0.02)) {
			return false;
		}
		setMontoCuentaIe($tr.find('.monto'), totalAsiento);
		return true;
	}

	function generaAsientoContable(onDone)
	{
		let token = $("meta[name='csrf-token']").attr("content");
		let datosCuentasCaja=[];
		let datosCuentasContables=[];
		var wrapper = $(".container-asiento");
		let tipotransaccion_caja_id = $("#tipotransaccion_caja_id").val();
		let conceptogasto_id = $("#conceptogasto_id").val();
		let empresa_id = $('#empresa_id').val();
		var callback = typeof onDone === 'function' ? onDone : null;

		// OPV: el asiento lo arma el usuario; no pisarlo con la grilla de caja.
		if (esOperacionVariaIngresoEgreso()) {
			flModificaAsiento = false;
			if (callback) {
				callback(true);
			}
			return;
		}

		if (!empresa_id)
		{
			alert("Debe asignar empresa");
			if (callback) {
				callback(false);
			}
			return;
		}

		if (!tipotransaccion_caja_id)
		{
			alert("Debe asignar tipo de transaccion de caja");
			if (callback) {
				callback(false);
			}
			return;
		}

		// Genera datos de las cuentas de caja cargadas (omite renglones vacíos)
		$("#cuenta-table .item-cuenta").each(function() {
			if (renglonCuentaVacio($(this))) {
				return;
			}
			cuentacaja_ids = $(this).find(".cuentacaja_id").val();
			moneda_ids = $(this).find(".moneda").val();

			montos = parseTotalAsientoCampo($(this).find(".monto").val());

			debes = haberes = ' ';
			if (montos > 0)
				debes = montos;

			if (montos < 0)
				haberes = Math.abs(montos);

			cotizaciones = parseTotalAsientoCampo($(this).find(".cotizacion").val());
			observaciones = $(this).find(".observacion").val();

			datosCuentasCaja.push({
				cuentacaja_ids,
				moneda_ids,
				montos,
				debes,
				haberes,
				cotizaciones,
				observaciones
			});
		});
		datosCuentasCaja = JSON.stringify(datosCuentasCaja);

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
				var $refFactura = $(this).find(".comprobante_ref");
				var comprobante_refs = $refFactura.val() || $refFactura.attr('data-valor') || '';

				datosCuentasContables.push({
					cuentacontable_ids,
					centrocostoasiento_ids,
					monedaasiento_ids,
					debeasientos,
					haberasientos,
					cotizacionasientos,
					observacionasientos,
					carga_cuentacontable_manuales,
					comprobante_refs
				});
			});
		}
		datosCuentasContables = JSON.stringify(datosCuentasContables);

		var datosChequesEmitidos = typeof serializarChequesEmitidos === 'function' ? serializarChequesEmitidos() : '[]';
		var datosChequesRecibidos = typeof serializarChequesRecibidos === 'function' ? serializarChequesRecibidos() : '[]';
		var datosChequesReemplazo = typeof serializarChequesReemplazo === 'function' ? serializarChequesReemplazo() : '[]';
		var comprobantesIvaJson = typeof window.obtenerComprobantesIvaIngresoEgreso === 'function'
			? JSON.stringify(window.obtenerComprobantesIvaIngresoEgreso())
			: ($('#comprobantes_ivacompra_json').val() || '[]');
		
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
				detalle: $('#detalle').val(),
				conceptogasto_id: conceptogasto_id,
				empresa_id: empresa_id,
				fecha: $('#fecha').val(),
				solicitudpago_id: $('#solicitudpago_id').val() || '',
				datoscaja: datosCuentasCaja,
				datoscontables: datosCuentasContables,
				datoscheques_emitidos: datosChequesEmitidos,
				datoscheques_recibidos: datosChequesRecibidos,
				datoscheques_reemplazo: datosChequesReemplazo,
				comprobantes_ivacompra_json: comprobantesIvaJson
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
						// Factura de la que salió la línea: se conserva aunque se cambie la cuenta.
						let comprobanteRef = $('<div>').text(value.comprobante_ref || '').html().replace(/"/g, '&quot;');

						$(wrapper).append('<tr class="item-cuenta-asiento">'+
							'<td>'+
								'<div class="form-group row" id="cuentacontable">'+
								'<input type="hidden" name="cuenta[]" class="form-control iicuentacontable" readonly value="1" />'+
								'<input type="hidden" class="cuentacontable_id" name="cuentacontable_ids[]" value="'+cuentaContableId+'" >'+
								'<input type="hidden" class="cuentacontable_id_previa" name="cuentacontable_id_previa[]" value="'+cuentaContableId+'" >'+
								'<button type="button" title="Consulta cuentas (F1)" style="padding:1;" class="btn-accion-tabla consultacuenta tooltipsC">'+
									'<i class="fa fa-search text-primary"></i>'+
								'</button>'+
								'<input type="text" style="WIDTH: 100px;HEIGHT: 38px" class="codigoasiento form-control" name="codigoasientos[]" value="'+cuentaContableCodigo+'" title="Código: Enter valida, F1 consulta" autocomplete="off">'+
								'<input type="hidden" class="codigo_previo_cuentacontable" name="codigo_previo_cuentacontables[]" value="'+cuentaContableCodigo+'" >'+
								'<input type="hidden" class="carga_cuentacontable_manual" name="carga_cuentacontable_manuales[]" value="'+cargaCuentacontableManual+'" >'+
								'</div>'+
							'</td>'+				
                        	'<td>'+
                            	'<input type="text" style="WIDTH: 250px;HEIGHT: 38px" class="nombrecuentacontable form-control" name="nombrecuentacontables[]" value="'+nombreCuentaContable+'" readonly>'+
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
								'<input type="text" inputmode="decimal" name="debeasientos[]" class="form-control text-right debeasiento" value="'+debe+'">'+
							'</td>'+
							'<td>'+
								'<input type="text" inputmode="decimal" name="haberasientos[]" class="form-control text-right haberasiento" value="'+haber+'">'+
							'</td>'+
							'<td>'+
								'<input type="text" inputmode="decimal" name="cotizacionasientos[]" class="form-control text-right cotizacionasiento" value="'+cotizacion+'" readonly>'+
							'</td>'+
							'<td>'+
								'<input type="text" name="observacionasientos[]" class="form-control observacionasiento" value="'+observacion+'">'+
							'</td>'+
							'<td>'+
								'<select name="comprobante_refs[]" class="form-control comprobante_ref" data-valor="'+comprobanteRef+'">'+
									'<option value="">&mdash;</option>'+
								'</select>'+
							'</td>'+
							'<td>'+
								'<button type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_cuenta_asiento tooltipsC">'+
									'<i class="fa fa-times-circle text-danger"></i>'+
								'</button>'+
							'</td>'+
						'</tr>'
						);
					});

					// Columna Factura: opciones y valor de cada línea según las facturas cargadas.
					if (typeof window.ieRefrescarSelectoresFacturaAsiento === 'function') {
						window.ieRefrescarSelectoresFacturaAsiento();
					}
					alinearCotizacionesAsientoDesdeCajaIe();

					// Rellena select de moneda y centros de costo (respeta CC de la SP).
					// Los CC llegan por AJAX: se juntan las promesas para no validar antes.
					var promesasCentroCosto = [];
					$("#cuenta-asiento-table .item-cuenta-asiento").each(function() {
						armaSelectMoneda(this);

						var $tr = $(this);
						var codigoPtr = $tr.find(".codigoasiento");
						var cuentaId = parseInt($tr.find(".cuentacontable_id").val() || '0', 10) || 0;
						var ccPrevio = parseInt($tr.find(".centrocostoasiento_id_previo").val() || '0', 10) || 0;
						if (cuentaId > 0 && typeof completarCentroCostoAsiento === 'function') {
							promesasCentroCosto.push(completarCentroCostoAsiento(codigoPtr, cuentaId, ccPrevio));
						} else if (cuentaId > 0 && typeof completarCentroCosto === 'function') {
							promesasCentroCosto.push(completarCentroCosto(codigoPtr, cuentaId, ccPrevio));
						} else {
							promesasCentroCosto.push(leeCentroCostoAsiento(codigoPtr));
						}
					});

					$.when.apply($, promesasCentroCosto).always(function () {
						// Suma totales del asiento
						sumaMontoAsiento();

						totalDebeAsiento = parseTotalAsientoCampo($("#totaldebeasiento").val());
						totalHaberAsiento = parseTotalAsientoCampo($("#totalhaberasiento").val());
						flModificaAsiento = false;
						if (callback) {
							callback(true);
						}
					});
				}
				else {
					alert((data && data.errores) ? data.errores : "Error en generación del asiento contable");
					if (callback) {
						callback(false);
					}
				}
			},
			error: function (r) {
				var msg = "Error grave en generación del asiento contable";
				if (r && r.responseJSON && r.responseJSON.message) {
					msg = r.responseJSON.message;
				} else if (r && r.responseText) {
					try {
						var j = JSON.parse(r.responseText);
						if (j.message) {
							msg = j.message;
						}
					} catch (e) {}
				}
				alert(msg);
				if (callback) {
					callback(false);
				}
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

		idMoneda.forEach(function(moneda) {
			var selected = String(moneda) === String(moneda_id) ? ' selected' : '';
			select.append('<option value="'+moneda+'"'+selected+'>'+descripcionMoneda[moneda]+'</option>');
		});

		if (moneda_id !== '' && moneda_id != null)
		{
			select.val(String(moneda_id));
		}
	}

	$("#form-general").on('submit.ieGrabarAjax', function (e) {
		e.preventDefault();
		e.stopImmediatePropagation();
		reforzarIgnoreModalesValidateIe();
		var $form = $(this);
		var validator = $form.data('validator');
		if (validator && typeof validator.form === 'function' && !validator.form()) {
			liberarBannerGrabacionIe();
			return;
		}
		if ($form.data('ie-ajax-enviado')) {
			return;
		}
		$form.data('ie-ajax-enviado', true);
		if (!window.ieGrabacionEnCurso) {
			iniciarBannerGrabacionIe();
		}
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.normalizarAntesDeEnviar === 'function') {
			AsientoMontosFormato.normalizarAntesDeEnviar(this);
		}
		let token = $("meta[name='csrf-token']").attr("content");
		let id = $("#id").val();
		var url;

		$.ajaxSetup({
			beforeSend: BeforeSend,
			complete: CompleteFunc,
		});

		var parametros=new FormData($form[0])

		parametros.append('_token', token);

		if (id != '')
			url = carpetaBase+"/caja/actualizaringresoegreso/"+id;
		else
			url = carpetaBase+"/caja/ingresoegreso";

		//realizamos la petición ajax con la función de jquery
		$.ajax({
			type: "POST",
			url: url,
			data: parametros,
			contentType: false, //importante enviar este parametro en false
			processData: false, //importante enviar este parametro en false
			success: function (data) {
				if (data.mensaje == 'ok') {
					// Overlay fuera ya: si el redirect tarda o el PDF abre otra pestaña,
					// el banner no debe quedar girando. ie-ajax-enviado sigue true.
					liberarBannerGrabacionIe({ mantenerBloqueoEnvio: true });
					if (window.AnitaGrabacion && typeof AnitaGrabacion.ocultar === 'function') {
						AnitaGrabacion.ocultar();
					}
					if (window.toastr && typeof toastr.clear === 'function') {
						toastr.clear();
					}
					alert("Se grabó transacción de caja con éxito");
					if (data.url_comprobante_pdf) {
						window.open(data.url_comprobante_pdf, '_blank');
					}
					var listarUri = data.redirect_url;
					if (!listarUri) {
						let origen = $('#origen').val();
						if (origen == 'solicitudpago') {
							listarUri = carpetaBase + "/solicitudpago/solicitudpago";
						} else if (origen == 'movimientocaja') {
							listarUri = carpetaBase + "/caja/movimientocaja";
						} else {
							listarUri = carpetaBase + "/caja/ingresoegreso";
						}
					}
					window.location.href = listarUri;
					return;
				}

				var detalle = data.errores || data.error || data.message || '';
				$("#form-general").data('ie-ajax-enviado', false);
				liberarBannerGrabacionIe();
				alert(detalle ? ("Error de grabación: " + detalle) : "Error de grabación");
			},
			error :function( data ) {
				$("#form-general").data('ie-ajax-enviado', false);
				liberarBannerGrabacionIe();
				if( data.status === 422 ) {
					var msg = "Error de grabación, verifique los datos";
					if (data.responseJSON && data.responseJSON.errors) {
						var errs = data.responseJSON.errors;
						var parts = [];
						Object.keys(errs).forEach(function (k) {
							parts = parts.concat(errs[k]);
						});
						if (parts.length) {
							msg = parts.join("\n");
						}
					} else if (data.responseJSON && data.responseJSON.message) {
						msg = data.responseJSON.message;
					}
					alert(msg);
				}
				else
				{
					alert("Error de grabación "+data.status);
				}
			}
		});
	});
	priorizarHandlerSubmitIeGrabar();

	function reforzarIgnoreModalesValidateIe()
	{
		var $form = $('#form-general');
		var validator = $form.data('validator');
		if (!validator || !validator.settings) {
			return;
		}
		var extra = '.modal :input, .modal select, .modal textarea';
		var actual = String(validator.settings.ignore || '');
		if (actual.indexOf('.modal') === -1) {
			validator.settings.ignore = actual ? (actual + ', ' + extra) : extra;
		}
	}

	/** El handler AJAX de I/E debe correr antes que jQuery Validate. */
	function priorizarHandlerSubmitIeGrabar()
	{
		var form = document.getElementById('form-general');
		if (!form || !($ && $._data)) {
			return;
		}
		var eventos = $._data(form, 'events');
		if (!eventos || !eventos.submit || eventos.submit.length < 2) {
			return;
		}
		var lista = eventos.submit;
		var idx = -1;
		for (var i = 0; i < lista.length; i++) {
			if (lista[i] && lista[i].namespace === 'ieGrabarAjax') {
				idx = i;
				break;
			}
		}
		if (idx > 0) {
			lista.unshift(lista.splice(idx, 1)[0]);
		}
	}
	
	function iniciarBannerGrabacionIe()
	{
		if (window.ieGrabacionEnCurso) {
			return false;
		}
		window.ieGrabacionEnCurso = true;
		$('#botonform0').prop('disabled', true).addClass('disabled');
		var form = document.getElementById('form-general');
		if (window.AnitaGrabacion) {
			if (form && typeof AnitaGrabacion.marcar === 'function') {
				AnitaGrabacion.marcar(form);
			} else if (typeof AnitaGrabacion.mostrar === 'function') {
				var titulo = (form && form.getAttribute('data-mensaje-grabacion')) || 'Grabando OP…';
				AnitaGrabacion.mostrar(titulo);
			}
			return true;
		}
		var ui = window.IngresoEgresoAnularRevertirUi;
		if (ui && ui.mostrarProcesando) {
			ui.mostrarProcesando('Grabando OP…', 'No cierre ni recargue. Cada envío extra genera una OP duplicada en Anita.');
		}
		return true;
	}

	/**
	 * @param {{mantenerBloqueoEnvio?: boolean}} [opciones]
	 *   mantenerBloqueoEnvio: oculta el banner pero deja botón/flag bloqueados (éxito → redirect).
	 */
	function liberarBannerGrabacionIe(opciones)
	{
		opciones = opciones || {};
		var mantenerBloqueo = !!opciones.mantenerBloqueoEnvio;
		if (!mantenerBloqueo) {
			window.ieGrabacionEnCurso = false;
			$('#botonform0').prop('disabled', false).removeClass('disabled');
		}
		if (window.AnitaGrabacion && typeof AnitaGrabacion.liberar === 'function') {
			AnitaGrabacion.liberar();
		} else {
			var ui = window.IngresoEgresoAnularRevertirUi;
			if (ui && ui.ocultarProcesando) {
				ui.ocultarProcesando();
			}
		}
	}

	function BeforeSend()
	{
		$("#loading").show();
	}
	
	function CompleteFunc()
	{
		$("#loading").hide();
	}

	function buscaTipoTransaccionCaja()
	{
		let $opt = $('#tipotransaccion_caja_id option:selected');
		ingresoEgresoAbrevTipo = String($opt.data('abreviatura') || '').toUpperCase();
		actualizarAvisoTransferenciaIe();

		let tipotransaccion_caja_id = $('#tipotransaccion_caja_id').val();
		if (!tipotransaccion_caja_id) {
			return;
		}
		let url = carpetaBase+'/caja/leertipotransaccion_caja/'+tipotransaccion_caja_id;

		$.get(url, function(data){
			if (data.id > 0)
			{
				ingresoEgresoAbrevTipo = String(data.abreviatura || '').toUpperCase();
				actualizarAvisoTransferenciaIe();

				if (data.signo == 'E' && !esTransferenciaIngresoEgreso() && !esCanjeChequesIngresoEgreso() && !esOperacionVariaIngresoEgreso() && !esMultichequeIngresoEgreso())
				{
					$("#div-ordenservicio").show();
					$("#div-conceptogasto").show();
					$("#div-proveedor").show();
					$("#div-cbu-pago-ie").show();
				}
				else
				{
					$("#div-ordenservicio").hide();
					$("#div-conceptogasto").hide();
					$("#div-proveedor").hide();
					$("#div-cbu-pago-ie").hide();
					if (esTransferenciaIngresoEgreso() || esCanjeChequesIngresoEgreso() || esOperacionVariaIngresoEgreso() || esMultichequeIngresoEgreso()) {
						$('#ordenservicio_id').val('');
						$('#conceptogasto_id').val('');
						if (typeof limpiarProveedorEnPantalla === 'function') {
							limpiarProveedorEnPantalla();
						} else {
							$('#proveedor_id').val('');
							$('#codigoproveedor').val('');
							$('#nombreproveedor').val('');
						}
						if (typeof window.ProveedorCbuPago !== 'undefined' && window.ProveedorCbuPago.limpiar) {
							window.ProveedorCbuPago.limpiar();
						}
					}
				}
				actualizarAvisoMultichequeIe();
				if (esMultichequeIngresoEgreso()) {
					sincronizarLineaCajaMultichequeIe();
				}
			}
			else
			{
				alert("No existe el tipo de transaccion de caja");
				return;
			}
		});
	}

	function esTransferenciaIngresoEgreso()
	{
		if (ingresoEgresoAbrevTipo === ABREV_TRANSFERENCIA_IE) {
			return true;
		}
		var op = $('#tipotransaccion_caja_id option:selected').data('operacion');
		return String(op || '').toUpperCase() === 'T';
	}

	function esCanjeChequesIngresoEgreso()
	{
		if (ingresoEgresoAbrevTipo === ABREV_CANJE_CHEQUE_IE) {
			return true;
		}
		var $opt = $('#tipotransaccion_caja_id option:selected');
		var abr = String($opt.data('abreviatura') || '').toUpperCase();
		var op = String($opt.data('operacion') || '').toUpperCase();
		return abr === ABREV_CANJE_CHEQUE_IE || op === 'J';
	}

	function esOperacionVariaIngresoEgreso()
	{
		if (ingresoEgresoAbrevTipo === ABREV_OPV_IE) {
			return true;
		}
		var $opt = $('#tipotransaccion_caja_id option:selected');
		var abr = String($opt.data('abreviatura') || $opt.attr('data-abreviatura') || '').toUpperCase();
		var op = String($opt.data('operacion') || $opt.attr('data-operacion') || '').toUpperCase();
		return abr === ABREV_OPV_IE || op === 'V';
	}
	window.esOperacionVariaIngresoEgreso = esOperacionVariaIngresoEgreso;

	function esMultichequeIngresoEgreso()
	{
		if (ingresoEgresoAbrevTipo === ABREV_MULTICHEQUE_IE) {
			return true;
		}
		var $opt = $('#tipotransaccion_caja_id option:selected');
		var abr = String($opt.data('abreviatura') || $opt.attr('data-abreviatura') || '').toUpperCase();
		return abr === ABREV_MULTICHEQUE_IE;
	}
	window.esMultichequeIngresoEgreso = esMultichequeIngresoEgreso;

	function actualizarAvisoMultichequeIe()
	{
		var $aviso = $('#aviso-multicheque-ie');
		if (!$aviso.length) {
			return;
		}
		$aviso.toggle(esMultichequeIngresoEgreso());
	}

	function totalChequesRecibidosIe()
	{
		var total = 0;
		$('#tbody-cheque-recibido-table tr.item-cheque-recibido').each(function () {
			var v = parseTotalAsientoCampo($(this).find('.montocheque_recibido').val());
			if (v > 0) {
				total += v;
			}
		});
		return Math.round(total * 100) / 100;
	}

	function sincronizarLineaCajaMultichequeIe()
	{
		if (!esMultichequeIngresoEgreso()) {
			return;
		}
		var cuentaId = parseInt(metaMultichequeIe.cuentacaja_id || '0', 10);
		if (!(cuentaId > 0)) {
			return;
		}
		var total = totalChequesRecibidosIe();
		var $tbody = $('#tbody-cuenta-table');
		var $tr = $tbody.find('.item-cuenta').first();
		if (!$tr.length) {
			return;
		}
		$tbody.find('.item-cuenta').slice(1).remove();
		$tr.find('.cuentacaja_id').val(cuentaId);
		$tr.find('.cuentacaja_id_previa').val(cuentaId);
		$tr.find('.codigo').val(metaMultichequeIe.codigo || '');
		$tr.find('.codigo_previo').val(metaMultichequeIe.codigo || '');
		$tr.find('.nombre').val(metaMultichequeIe.nombre || '');
		$tr.find('.observacion').val('Ingreso Multicheque');
		var monto = total > 0.009 ? (-1 * total) : '';
		if (typeof setMontoCuentaIe === 'function') {
			setMontoCuentaIe($tr.find('.monto'), monto === '' ? 0 : monto);
		} else {
			$tr.find('.monto').val(monto);
		}
		if (typeof actualizaRenglonesCuenta === 'function') {
			actualizaRenglonesCuenta();
		}
		if (typeof sumaMonto === 'function') {
			sumaMonto();
		}
	}
	window.sincronizarLineaCajaMultichequeIe = sincronizarLineaCajaMultichequeIe;

	function limpiarCuentasCajaOpvIe()
	{
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var $tr = $(this);
			$tr.find('.cuentacaja_id, .cuentacaja_id_previa, .codigo, .codigo_previo, .nombre').val('');
			$tr.find('.monto, .observacion').val('');
			$tr.find('.cotizacion').val('0');
		});
		$("#tbody-cuenta-table .item-cuenta").slice(1).remove();
		if (typeof actualizaRenglonesCuenta === 'function') {
			actualizaRenglonesCuenta();
		}
		if (typeof sumaMonto === 'function') {
			sumaMonto();
		}
	}

	function validarReemplazosCanjeChequesIe()
	{
		var completos = 0;
		var mensaje = '';
		$('#tbody-cheque-reemplazo-table tr.item-cheque-reemplazo').each(function () {
			var $tr = $(this);
			var idAnulado = parseInt($tr.find('.cheque_anulado_id').val() || '0', 10) || 0;
			if (idAnulado <= 0) {
				return;
			}
			var nro = String($tr.find('.numerocheque_reemplazo').val() || '').trim();
			var monto = parseTotalAsientoCampo($tr.find('.montocheque_reemplazo').val());
			var origen = String($tr.find('.origen_reemplazo').val() || 'R').toUpperCase();
			if (origen === 'T') {
				if (!(monto > 0.000001)) {
					mensaje = 'Indique el importe de la transferencia que reemplaza el cheque.';
					if (typeof enfocarCampoCheque === 'function') {
						enfocarCampoCheque($tr.find('.montocheque_reemplazo')[0]);
					}
					return false;
				}
				if (!(parseInt($tr.find('.cuentacaja_reemplazo_id').val() || '0', 10) > 0)) {
					mensaje = 'Indique la cuenta de banco de la transferencia que reemplaza el cheque.';
					if (typeof enfocarCampoCheque === 'function') {
						enfocarCampoCheque($tr.find('.codigo_reemplazo')[0]);
					}
					return false;
				}
				completos++;
				return;
			}
			if (nro === '' || !(monto > 0.000001)) {
				mensaje = 'Complete número e importe del cheque de reemplazo en cada renglón de anulación.';
				if (typeof enfocarCampoCheque === 'function') {
					enfocarCampoCheque($tr.find(nro === '' ? '.numerocheque_reemplazo' : '.montocheque_reemplazo')[0]);
				}
				return false;
			}
			if (origen === 'E' && !(parseInt($tr.find('.cuentacaja_reemplazo_id').val() || '0', 10) > 0)) {
				mensaje = 'Indique la cuenta de tesorería del cheque de reemplazo emitido.';
				if (typeof enfocarCampoCheque === 'function') {
					enfocarCampoCheque($tr.find('.codigo_reemplazo')[0]);
				}
				return false;
			}
			if (origen !== 'E' && !(parseInt($tr.find('.banco_reemplazo_id').val() || '0', 10) > 0)) {
				mensaje = 'Indique el banco del cheque de reemplazo recibido.';
				if (typeof enfocarCampoCheque === 'function') {
					enfocarCampoCheque($tr.find('.codigobanco_reemplazo')[0]);
				}
				return false;
			}
			completos++;
		});
		if (mensaje) {
			alert(mensaje);
			return false;
		}
		if (completos === 0) {
			alert('Canje de cheques: cargue al menos un cheque a anular con su reemplazo.');
			return false;
		}
		return true;
	}

	function esPagoSolicitudPagoIe()
	{
		return parseInt($('#solicitudpago_id').val() || '0', 10) > 0;
	}

	function asientoIeBalanceado()
	{
		totalDebeAsiento = parseTotalAsientoCampo($("#totaldebeasiento").val());
		totalHaberAsiento = parseTotalAsientoCampo($("#totalhaberasiento").val());
		return !(Math.abs(totalDebeAsiento - totalHaberAsiento) > 0.02 || totalDebeAsiento < 0.02);
	}

	function validarBalanceAsientoIe()
	{
		if (typeof window.validarLineasAsientoSinDebeYHaber === 'function') {
			var ambos = window.validarLineasAsientoSinDebeYHaber();
			if (!ambos.ok) {
				alert(ambos.mensaje);
				if (ambos.$tr && ambos.$tr.length) {
					var foco = ambos.$tr.find('.haberasiento').get(0) || ambos.$tr.find('.debeasiento').get(0);
					if (foco && typeof enfocarCampoAsiento === 'function') {
						enfocarCampoAsiento(foco);
					} else if (foco) {
						foco.focus();
					}
				}
				return false;
			}
		}
		if (!asientoIeBalanceado()) {
			alert('Problemas en el asiento, no coincide el debe con el haber');
			return false;
		}
		return true;
	}

	function totalOperacionCajaActualIe()
	{
		return totalDebe > totalHaber ? totalDebe : totalHaber;
	}

	function restoMontoPendienteSpIe($trExcluir)
	{
		if (!(montoPendienteSp > 0)) {
			return 0;
		}
		var usado = 0;
		$('#tbody-cuenta-table .item-cuenta').each(function () {
			if ($trExcluir && $trExcluir.length && this === $trExcluir[0]) {
				return;
			}
			usado += Math.abs(parseTotalAsientoCampo($(this).find('.monto').val()));
		});
		return Math.round((montoPendienteSp - usado) * 100) / 100;
	}

	function aplicarMontoDefaultSpSiCorresponde($tr)
	{
		if (!(montoPendienteSp > 0) || !$tr || !$tr.length) {
			return;
		}
		var $monto = $tr.find('.monto');
		var actual = parseTotalAsientoCampo($monto.val());
		if (Math.abs(actual) > 0.000001) {
			return;
		}
		var resto = restoMontoPendienteSpIe($tr);
		if (resto > 0.009) {
			setMontoCuentaIe($monto, resto);
		}
	}

	function validarMontoSolicitudPagoIe()
	{
		if (!(montoPendienteSp > 0.009)) {
			return true;
		}
		var actual = totalOperacionCajaActualIe();
		if (Math.abs(actual - montoPendienteSp) > 0.02) {
			var detalle = 'el monto pendiente de la solicitud (' + montoPendienteSp.toFixed(2) + ')';
			if (retencionesSpIe > 0.009) {
				detalle = 'el importe a transferir (' + montoPendienteSp.toFixed(2)
					+ ', monto ' + brutoSpIe.toFixed(2) + ' menos retenciones ' + retencionesSpIe.toFixed(2) + ')';
			} else if (contrapartidaSpIe > 0.009 && Math.abs(montoPendienteSp - brutoSpIe) > 0.02) {
				detalle = 'el importe a egresar (' + montoPendienteSp.toFixed(2)
					+ ', monto ' + brutoSpIe.toFixed(2) + ' menos contrapartida ' + contrapartidaSpIe.toFixed(2) + ')';
			}
			alert(
				'El total del pago (' + actual.toFixed(2) + ') debe ser exactamente ' + detalle
				+ '. No puede ser ni mayor ni menor.'
			);
			return false;
		}
		return true;
	}

	function actualizarAvisoMontoSpIe()
	{
		var $aviso = $('#aviso-monto-sp-ie');
		if (!(montoPendienteSp > 0.009)) {
			$aviso.addClass('d-none').text('');
			return;
		}
		if (!$aviso.length) {
			$('.totales-por-moneda').before(
				'<div id="aviso-monto-sp-ie" class="alert py-2 mb-2"></div>'
			);
			$aviso = $('#aviso-monto-sp-ie');
		}
		var actual = totalOperacionCajaActualIe();
		var diff = Math.round((actual - montoPendienteSp) * 100) / 100;
		var etiqueta = retencionesSpIe > 0.009
			? ('A transferir: ' + montoPendienteSp.toFixed(2) + ' (monto ' + brutoSpIe.toFixed(2) + ' − retenciones ' + retencionesSpIe.toFixed(2) + ')')
			: (contrapartidaSpIe > 0.009 && Math.abs(montoPendienteSp - brutoSpIe) > 0.02
				? ('A egresar: ' + montoPendienteSp.toFixed(2) + ' (SP ' + brutoSpIe.toFixed(2) + ' − contrapartida ' + contrapartidaSpIe.toFixed(2) + ')')
				: ('Monto fijo SP: ' + montoPendienteSp.toFixed(2)));
		var txt = etiqueta + ' — cargado: ' + actual.toFixed(2);
		if (Math.abs(diff) <= 0.02) {
			$aviso.removeClass('d-none alert-warning alert-danger').addClass('alert-success')
				.text(txt + ' (ok)');
		} else if (diff < 0) {
			$aviso.removeClass('d-none alert-success alert-danger').addClass('alert-warning')
				.text(txt + ' — faltan ' + Math.abs(diff).toFixed(2));
		} else {
			$aviso.removeClass('d-none alert-success alert-warning').addClass('alert-danger')
				.text(txt + ' — sobran ' + diff.toFixed(2));
		}
	}

	function actualizarAvisoTransferenciaIe()
	{
		if (esTransferenciaIngresoEgreso()) {
			$('#aviso-transferencia-ie').show();
		} else {
			$('#aviso-transferencia-ie').hide();
		}
		if (esOperacionVariaIngresoEgreso()) {
			$('#aviso-opv-ie').show();
			$('#ie-card-cuentas-caja').hide();
			$('#botonform3').closest('.nav-item').hide();
			limpiarCuentasCajaOpvIe();
			if (typeof window.limpiarComprobantesIvaIngresoEgreso === 'function') {
				window.limpiarComprobantesIvaIngresoEgreso();
			} else {
				$('#comprobantes_ivacompra_json').val('[]');
			}
			if ($('.form3').is(':visible')) {
				$('#botonform5').trigger('click');
			}
			flModificaAsiento = false;
		} else {
			$('#aviso-opv-ie').hide();
			$('#ie-card-cuentas-caja').show();
			$('#botonform3').closest('.nav-item').show();
		}
		asegurarRenglonesCuentaPorTipo();
	}

	function cantidadRenglonesCuenta()
	{
		return $("#tbody-cuenta-table .item-cuenta").length;
	}

	function renglonCuentaVacio($tr)
	{
		if (!$tr || !$tr.length) {
			return true;
		}
		var cta = parseInt($tr.find('.cuentacaja_id').val() || '0', 10);
		var codigo = String($tr.find('.codigo').val() || '').trim();
		var monto = parseTotalAsientoCampo($tr.find('.monto').val());
		return cta <= 0 && codigo === '' && (isNaN(monto) || Math.abs(monto) < 0.000001);
	}

	/**
	 * TRA: al menos 2 renglones. Resto: 1 por defecto (quita solo vacíos sobrantes).
	 */
	function asegurarRenglonesCuentaPorTipo()
	{
		if (esOperacionVariaIngresoEgreso()) {
			limpiarCuentasCajaOpvIe();
			return;
		}

		if (esTransferenciaIngresoEgreso()) {
			while (cantidadRenglonesCuenta() < 2) {
				agregaUnRenglon();
			}
			return;
		}

		while (cantidadRenglonesCuenta() > 1) {
			var $last = $("#tbody-cuenta-table .item-cuenta").last();
			if (!$last.length || !renglonCuentaVacio($last)) {
				break;
			}
			$last.remove();
		}
		if (cantidadRenglonesCuenta() === 0 && flCrear) {
			agregaUnRenglon();
		} 		else {
			actualizaRenglonesCuenta();
		}
	}

	function parseTotalAsientoCampo(val)
	{
		if (window.AsientoMontosFormato && typeof AsientoMontosFormato.parseDecimal === 'function') {
			return AsientoMontosFormato.parseDecimal(val, 6);
		}
		if (typeof parseMontoAsiento === 'function') {
			return parseMontoAsiento(val);
		}
		var n = parseFloat(String(val || '').replace(/\./g, '').replace(',', '.'));
		return isNaN(n) ? 0 : n;
	}

	function importeEnPesosIe(monto, moneda, cotizacion)
	{
		var monedaId = parseInt(moneda || '1', 10) || 1;
		var importe = Number(monto) || 0;
		if (monedaId <= 1) {
			return Math.round(importe * 100) / 100;
		}
		var cot = Number(cotizacion) || 0;
		if (cot <= 1.0001) {
			cot = 1;
		}
		return Math.round(importe * cot * 100) / 100;
	}

	function totalesCajaTransferenciaEnPesos()
	{
		var debe = 0;
		var haber = 0;
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var cta = parseInt($(this).find('.cuentacaja_id').val() || '0', 10);
			var monto = parseTotalAsientoCampo($(this).find('.monto').val());
			if (cta <= 0 || Math.abs(monto) < 0.000001) {
				return;
			}
			var pesos = importeEnPesosIe(
				monto,
				$(this).find('.moneda').val() || $(this).find('.moneda_id_cuenta').val(),
				parseTotalAsientoCampo($(this).find('.cotizacion').val())
			);
			if (pesos >= 0) {
				debe += pesos;
			} else {
				haber += Math.abs(pesos);
			}
		});
		return { debe: Math.round(debe * 100) / 100, haber: Math.round(haber * 100) / 100 };
	}

	function totalesAsientoTransferenciaEnPesos()
	{
		var debe = 0;
		var haber = 0;
		$("#tbody-cuenta-asiento-table tr").each(function () {
			var debeLin = parseTotalAsientoCampo($(this).find('.debeasiento').val());
			var haberLin = parseTotalAsientoCampo($(this).find('.haberasiento').val());
			var moneda = $(this).find('.monedaasiento').val();
			var cot = parseTotalAsientoCampo($(this).find('.cotizacionasiento').val());
			debe += importeEnPesosIe(debeLin, moneda, cot);
			haber += importeEnPesosIe(haberLin, moneda, cot);
		});
		return { debe: Math.round(debe * 100) / 100, haber: Math.round(haber * 100) / 100 };
	}

	function monedaLocalIe(monedaId)
	{
		var id = parseInt(monedaId || '0', 10) || 0;
		return id <= 1;
	}

	function sincronizarCotizacionMonedaIe(monedaId, cotizacion, origen)
	{
		if (monedaLocalIe(monedaId) || !(cotizacion > 1.0001)) {
			return;
		}
		var tasa = cotizacion;
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var $tr = $(this);
			if (String($tr.find('.moneda').val() || '') !== String(monedaId)) {
				return;
			}
			var $cot = $tr.find('.cotizacion');
			if (origen && $cot[0] === origen) {
				return;
			}
			$cot.val(tasa);
			if (window.AsientoMontosFormato && typeof AsientoMontosFormato.formatearInput === 'function') {
				AsientoMontosFormato.formatearInput($cot[0]);
			}
		});
		$("#tbody-cuenta-asiento-table .cotizacionasiento").each(function () {
			var $tr = $(this).closest('tr');
			if (String($tr.find('.monedaasiento').val() || '') !== String(monedaId)) {
				return;
			}
			$(this).val(tasa);
			if (window.AsientoMontosFormato && typeof AsientoMontosFormato.formatearInput === 'function') {
				AsientoMontosFormato.formatearInput(this);
			}
		});
		$('.cotizacioncheque_emitido, .cotizacioncheque_recibido, .cotizacioncheque_reemplazo').each(function () {
			var $tr = $(this).closest('tr');
			var moneda = $tr.find('.moneda_emitido_id, .monedacheque_recibido_id, .moneda_reemplazo_id').val();
			if (String(moneda || '') !== String(monedaId)) {
				return;
			}
			$(this).val(tasa);
		});
	}

	function alinearCotizacionesAsientoDesdeCajaIe()
	{
		var vistas = {};
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var monedaId = $(this).find('.moneda').val();
			if (monedaLocalIe(monedaId) || vistas[monedaId]) {
				return;
			}
			var cot = parseTotalAsientoCampo($(this).find('.cotizacion').val());
			if (cot > 1.0001) {
				vistas[monedaId] = true;
				sincronizarCotizacionMonedaIe(monedaId, cot, null);
			}
		});
		$("#tbody-cuenta-asiento-table .cotizacionasiento").prop('readonly', true);
	}

	function validarCotizacionUnicaIe()
	{
		alinearCotizacionesAsientoDesdeCajaIe();
		var tasas = {};
		var conflicto = '';
		function mirar(monedaId, cotizacion, donde) {
			if (monedaLocalIe(monedaId) || !(cotizacion > 1.0001)) {
				return;
			}
			if (tasas[monedaId] == null) {
				tasas[monedaId] = cotizacion;
				return;
			}
			if (Math.abs(tasas[monedaId] - cotizacion) >= 0.02) {
				conflicto = 'La cotización de una misma moneda tiene que ser única en la operación. '
					+ donde + ' tiene ' + cotizacion + ' y otra línea tiene ' + tasas[monedaId] + '.';
			}
		}
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var monto = parseTotalAsientoCampo($(this).find('.monto').val());
			if (Math.abs(monto) < 0.000001) {
				return;
			}
			mirar($(this).find('.moneda').val(), parseTotalAsientoCampo($(this).find('.cotizacion').val()), 'Una cuenta de caja');
		});
		if (conflicto !== '') {
			alert(conflicto);
			return false;
		}
		return true;
	}

	function validarBalanceCajaTransferencia()
	{
		sumaMonto();
		var totales = totalesCajaTransferenciaEnPesos();
		var hayEntrada = totales.debe > 0.02;
		var haySalida = totales.haber > 0.02;
		var lineas = 0;
		$("#tbody-cuenta-table .item-cuenta").each(function () {
			var cta = parseInt($(this).find('.cuentacaja_id').val() || '0', 10);
			var monto = parseTotalAsientoCampo($(this).find('.monto').val());
			if (cta > 0 && Math.abs(monto) > 0.000001) {
				lineas++;
			}
		});
		if (lineas < 2 || !hayEntrada || !haySalida) {
			alert('Transferencia: cargue al menos una cuenta con monto positivo (entrada) y otra con monto negativo (salida).');
			return false;
		}
		if (Math.abs(totales.debe - totales.haber) > 0.02) {
			alert('Transferencia: las cuentas de caja deben quedar balanceadas (entradas = salidas).');
			return false;
		}
		return true;
	}

	function validarBalanceAsientoTransferencia()
	{
		sumaMontoAsiento();
		var caja = totalesCajaTransferenciaEnPesos();
		var asiento = totalesAsientoTransferenciaEnPesos();
		if (Math.abs(asiento.debe - asiento.haber) > 0.02 || asiento.debe < 0.02) {
			alert('Transferencia: el asiento contable debe estar balanceado (Debe = Haber).');
			return false;
		}
		if (Math.abs(asiento.debe - caja.debe) > 0.02) {
			alert('Transferencia: el total del asiento debe coincidir con el total de la operación de caja.');
			return false;
		}
		return true;
	}

	/**
	 * Cards de modo de uso (general / TRA / canje cheques): filtra tipos y orienta solapas.
	 */
	function initModoUsoIe()
	{
		if (esPagoSolicitudPagoIe()) {
			return;
		}
		var $root = $('#ie-modo-uso');
		if (!$root.length) {
			return;
		}
		var $hidden = $('#ie_modo_uso');
		var $etiqueta = $('#ie-modo-etiqueta');
		var $select = $('#tipotransaccion_caja_id');
		if (!$select.data('ie-options-cache')) {
			$select.data('ie-options-cache', $select.find('option').clone(true));
		}

		function etiquetas(modo) {
			if (modo === 'transferencia') return 'Escenario: Transferencia entre cuentas';
			if (modo === 'canje_cheques') return 'Escenario: Canje / reemplazo de cheques';
			if (modo === 'liquidacion_tarjeta') return 'Escenario: Cobranza de tarjeta';
			if (modo === 'multicheque') return 'Escenario: Ingreso Multicheque';
			if (modo === 'operacion_varia') return 'Escenario: Operación varia';
			return 'Escenario: Operación general';
		}

		function filtrarTipos(modo) {
			var $cache = $select.data('ie-options-cache');
			var valorActual = $select.val();
			$select.empty();
			$cache.each(function () {
				var $opt = $(this).clone(true);
				var op = String($opt.attr('data-operacion') || '').toUpperCase();
				var abr = String($opt.attr('data-abreviatura') || '').toUpperCase();
				var val = $opt.attr('value');
				if (!val) {
					$select.append($opt);
					return;
				}
				var ok = true;
				if (modo === 'transferencia') {
					ok = abr === 'TRA' || op === 'T';
				} else if (modo === 'canje_cheques') {
					ok = abr === ABREV_CANJE_CHEQUE_IE || op === 'J';
				} else if (modo === 'multicheque') {
					ok = abr === ABREV_MULTICHEQUE_IE;
				} else if (modo === 'operacion_varia') {
					ok = abr === ABREV_OPV_IE || op === 'V';
				} else {
					ok = op !== 'T' && abr !== 'TRA' && op !== 'J' && abr !== ABREV_CANJE_CHEQUE_IE
						&& abr !== ABREV_MULTICHEQUE_IE
						&& abr !== ABREV_OPV_IE && op !== 'V';
				}
				if (ok) {
					$select.append($opt);
				}
			});
			if (modo === 'canje_cheques') {
				var $canje = $select.find('option').filter(function () {
					var a = String($(this).attr('data-abreviatura') || '').toUpperCase();
					var o = String($(this).attr('data-operacion') || '').toUpperCase();
					return a === ABREV_CANJE_CHEQUE_IE || o === 'J';
				}).first();
				if ($canje.length) {
					$select.val($canje.attr('value'));
				} else if ($select.find('option[value="' + valorActual + '"]').length) {
					$select.val(valorActual);
				} else {
					var $firstCanje = $select.find('option[value!=""]').first();
					if ($firstCanje.length) {
						$select.val($firstCanje.attr('value'));
					}
				}
			} else if (modo === 'multicheque') {
				var $imc = $select.find('option').filter(function () {
					return String($(this).attr('data-abreviatura') || '').toUpperCase() === ABREV_MULTICHEQUE_IE;
				}).first();
				if ($imc.length) {
					$select.val($imc.attr('value'));
				} else if ($select.find('option[value="' + valorActual + '"]').length) {
					$select.val(valorActual);
				} else {
					var $firstImc = $select.find('option[value!=""]').first();
					if ($firstImc.length) {
						$select.val($firstImc.attr('value'));
					}
				}
			} else if (modo === 'operacion_varia') {
				var $opv = $select.find('option').filter(function () {
					var a = String($(this).attr('data-abreviatura') || '').toUpperCase();
					var o = String($(this).attr('data-operacion') || '').toUpperCase();
					return a === ABREV_OPV_IE || o === 'V';
				}).first();
				if ($opv.length) {
					$select.val($opv.attr('value'));
				} else if ($select.find('option[value="' + valorActual + '"]').length) {
					$select.val(valorActual);
				} else {
					var $firstOpv = $select.find('option[value!=""]').first();
					if ($firstOpv.length) {
						$select.val($firstOpv.attr('value'));
					}
				}
			} else if (modo === 'liquidacion_tarjeta') {
				var $cob = $select.find('option').filter(function () {
					return String($(this).attr('data-abreviatura') || '').toUpperCase() === 'COB';
				}).first();
				if ($cob.length) {
					$select.val($cob.attr('value'));
				} else if ($select.find('option[value="' + valorActual + '"]').length) {
					$select.val(valorActual);
				}
			} else if ($select.find('option[value="' + valorActual + '"]').length) {
				$select.val(valorActual);
			} else {
				var $first = $select.find('option[value!=""]').first();
				if ($first.length) {
					$select.val($first.attr('value'));
				}
			}
			$select.trigger('change');
		}

		function aplicar(modo) {
			$root.find('.ie-modo-card').each(function () {
				var on = $(this).attr('data-modo') === modo;
				$(this).toggleClass('is-selected', on);
				$(this).attr('aria-pressed', on ? 'true' : 'false');
			});
			if ($hidden.length) {
				$hidden.val(modo);
			}
			if ($etiqueta.length) {
				$etiqueta.text(etiquetas(modo));
			}
			filtrarTipos(modo);
			if (modo === 'canje_cheques') {
				setTimeout(function () {
					var tieneEmpresa = typeof empresaIngresoEgresoId === 'function'
						? !!empresaIngresoEgresoId()
						: !!String($('#empresa_id').val() || '').trim();
					if (!tieneEmpresa) {
						if (typeof actualizarAvisoEmpresaReemplazo === 'function') {
							actualizarAvisoEmpresaReemplazo();
						}
						alert('Para canje / reemplazo de cheques indique primero la empresa en Datos principales');
						if (typeof irADatosPrincipalesEmpresa === 'function') {
							irADatosPrincipalesEmpresa();
						} else {
							$('#botonform1').trigger('click');
						}
						return;
					}
					$('#botonform2').trigger('click');
					var $tabReemp = $('#tabs-cheques-ingresoegreso a[href="#panel-cheques-reemplazo"]');
					if ($tabReemp.length) {
						$tabReemp.trigger('click');
					}
					if (typeof actualizarAvisoEmpresaReemplazo === 'function') {
						actualizarAvisoEmpresaReemplazo();
					}
					if ($('#tbody-cheque-reemplazo-table tr.item-cheque-reemplazo').length === 0
						&& typeof agregaRenglonChequeReemplazo === 'function') {
						agregaRenglonChequeReemplazo({ preventDefault: function () {} });
					}
				}, 50);
			}
			if (modo === 'multicheque') {
				setTimeout(function () {
					$('#botonform2').trigger('click');
					var $tabRec = $('#tabs-cheques-ingresoegreso a[href="#panel-cheques-recibidos"]');
					if ($tabRec.length) {
						$tabRec.trigger('click');
					}
					sincronizarLineaCajaMultichequeIe();
					actualizarAvisoMultichequeIe();
					if ($('#tbody-cheque-recibido-table tr.item-cheque-recibido').length === 0
						&& typeof agregaRenglonChequeRecibido === 'function') {
						agregaRenglonChequeRecibido({ preventDefault: function () {} });
					}
				}, 50);
			}
			if (modo === 'operacion_varia') {
				setTimeout(function () {
					$('#botonform5').trigger('click');
				}, 50);
			}
		}

		$root.find('.ie-modo-card').on('click', function () {
			var modo = $(this).attr('data-modo');
			aplicar(modo);
			if (modo === 'liquidacion_tarjeta') {
				$('#botonform3').trigger('click');
				if (typeof window.abrirLiquidacionTarjetaIe === 'function') {
					window.abrirLiquidacionTarjetaIe();
				}
			}
		});

		$(document).on('input change', '.montocheque_recibido, .monedacheque_recibido_id', function () {
			if (esMultichequeIngresoEgreso()) {
				sincronizarLineaCajaMultichequeIe();
			}
		});
		$(document).on('click', '#agrega_renglon_cheque_recibido, .eliminar_cheque_recibido', function () {
			if (esMultichequeIngresoEgreso()) {
				setTimeout(sincronizarLineaCajaMultichequeIe, 30);
			}
		});

		var inicial = $root.attr('data-flujo-inicial') || ($hidden.val() || 'general');
		aplicar(inicial);

		var $empresaIe = $('#empresa_id');
		$empresaIe.data('empresa-prev', $empresaIe.val());
		$empresaIe.on('change', function () {
			if ($empresaIe.data('empresa-restaurando')) {
				return;
			}
			var previa = String($empresaIe.data('empresa-prev') || '');
			var actual = String($empresaIe.val() || '');
			if (previa === actual) {
				return;
			}
			var hayCuenta = false;
			$('.cuentacaja_id, .cuentacaja_emitido_id, .cuentacaja_reemplazo_id').each(function () {
				if (parseInt($(this).val() || '0', 10) > 0) {
					hayCuenta = true;
				}
			});
			if (!hayCuenta) {
				$empresaIe.data('empresa-prev', actual);
				return;
			}
			$empresaIe.data('empresa-restaurando', true);
			$empresaIe.val(previa).trigger('change');
			$empresaIe.data('empresa-restaurando', false);
			alert('Quite las cuentas de caja antes de cambiar de empresa. Un movimiento no puede mezclar cuentas de otra empresa.');
		});
	}

