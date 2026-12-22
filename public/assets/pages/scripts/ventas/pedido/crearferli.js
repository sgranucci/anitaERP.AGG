// Scripts para carga de pedidos

	if (typeof window.clienteEstaHabilitadoParaFacturacion !== 'function') {
		window.clienteEstaHabilitadoParaFacturacion = function (estado) {
			var e = String(estado || '').toUpperCase();
			// 0 = Activo, R = Regularizado (facturable pese a ARCA)
			return e === '0' || e === 'R';
		};
	}

	function etiquetaEstadoClienteParaFactura(estadocliente, nombretiposuspensioncliente) {
		var nombre = String(nombretiposuspensioncliente || '').trim();
		if (nombre) {
			return nombre;
		}
		var e = String(estadocliente || '').toUpperCase();
		if (e === '1') {
			return 'Suspendido';
		}
		if (e === 'R') {
			return 'Regularizado';
		}
		if (e === '0' || e === '') {
			return 'Activo';
		}
		return e || '(sin detalle)';
	}

	var talles_txt;
	var medidas_txt;
	var precios_txt;
	var tallesid_txt;
	var talles2_txt;
	var medidas2_txt;
	var precios2_txt;
	var tallesid2_txt;
	var cantidadMedidas = 0;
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
	/** Si la fila ya tiene picking, no se pueden sumar/cambiar pares sin quitarlo. */
	var medidasPickingLock = { activo: false, facturado: false, pares: 0, modulo: 1 };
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

	function mostrarOverlayFacturarPedidoFerli(titulo) {
		var overlay = document.getElementById('pedido-ferli-facturar-overlay');
		if (!overlay) {
			console.warn('pedido-ferli-facturar-overlay no encontrado en el DOM');
			return;
		}
		if (titulo) {
			var t = document.getElementById('pedido-ferli-facturar-overlay-titulo');
			if (t) t.textContent = titulo;
		}
		overlay.classList.remove('d-none');
		overlay.style.display = 'flex';
		overlay.style.zIndex = '10050';
		overlay.setAttribute('aria-hidden', 'false');
	}

	function ocultarOverlayFacturarPedidoFerli() {
		var overlay = document.getElementById('pedido-ferli-facturar-overlay');
		if (!overlay) return;
		overlay.classList.add('d-none');
		overlay.style.display = '';
		overlay.setAttribute('aria-hidden', 'true');
	}

	window.addEventListener('pageshow', ocultarOverlayFacturarPedidoFerli);
	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') ocultarOverlayFacturarPedidoFerli();
	});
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
	var tallesfactura2_txt=[];
	var medidasfactura2_txt=[]; 
	var preciosfactura2_txt=[]; 
	var tallesidfactura2_txt=[];
	var titulofactura_txt=[];
	var offFactura;
	var modalActivo;
	var descuentoCliente;
	
	function completarCliente_Entrega(cliente_id){
		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}
        var loc_id;
		var lugarentrega = $("#lugarentrega").val();
        $.get(''+carpetaBase+'/ventas/leercliente_entrega/'+cliente_id, function(data){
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

    function completarCombinaciones(articulo, combinacion_id, flsinfiltro){
        var comb_id;
		var articulo_id = $(articulo).val();
		var fl_todas_las_combinaciones = $(articulo).parents("tr").find('input:checkbox[class=checkCombinacion]:checked').val();
		var fl_todos_los_articulos = $(articulo).parents("tr").find('input:checkbox[class=checkSinFiltro]:checked').val();

		// Si marca boton de todas las combinaciones trae sin filtrar las activas o esta leyendo todos los articulos sin filtrar
		if (fl_todas_las_combinaciones == 'on' || fl_todos_los_articulos == 'on' || flsinfiltro)
			var url_comb = ''+carpetaBase+'/stock/leercombinaciones/';
		else
			var url_comb = ''+carpetaBase+'/stock/leercombinacionesactivas/';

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
        $.get(''+carpetaBase+'/stock/leermodulos/'+articulo_id+'/'+modulo_id, function(data){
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
		talles2_txt = "";
		medidas2_txt = "";
		precios2_txt = "";
		tallesid2_txt = "";
		nombre_modulo = "";
		modulo_actual = 1;

		// Lee talles del modulo (devuelve jqXHR para poder esperar N ítems al facturar)
		return $.get(''+carpetaBase+'/stock/leertalles/'+modulo_id, function(data){
			var flEncontro, flHayMedidas;

           	var tall = $.map(data, function(value, index){
               	return [value];
           	});
			talles_txt = "<table class='table-bordered table-striped'><tr>";
			medidas_txt = "<tr>";
			precios_txt = "<tr>";
			tallesid_txt = "<tr>";
			talles2_txt = "<table class='table-bordered table-striped'><tr>";
			medidas2_txt = "<tr>";
			precios2_txt = "<tr>";
			tallesid2_txt = "<tr>";

			// Arma variables modal
			cantidadmodal_txt = " autofocus ";
			cantidadMedidas = 0;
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

			talles2_txt = talles2_txt + "</tr>";
			medidas2_txt = medidas2_txt + "</tr>";
			precios2_txt = precios2_txt + "</tr>";
			tallesid2_txt = tallesid2_txt + "</tr>";

			if (flFactura)
			{
				tallesfactura_txt[offFactura] = talles_txt;
				medidasfactura_txt[offFactura] = medidas_txt;
				preciosfactura_txt[offFactura] = precios_txt;
				tallesidfactura_txt[offFactura] = tallesid_txt;
				tallesfactura2_txt[offFactura] = talles2_txt;
				medidasfactura2_txt[offFactura] = medidas2_txt;
				preciosfactura2_txt[offFactura] = precios2_txt;
				tallesidfactura2_txt[offFactura] = tallesid2_txt;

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
		
		cantidadMedidas++;

		if (cantidadMedidas > 20)
		{
			talles2_txt = talles2_txt + "<th><input name='medidasportalles[]' class='medidasportalles' style='width:30px; text-align:center; background-color   : #D2D8DC;' type='text' readonly value='"+Ptalle+"'></input></th>";

			if (!flAnulacionItem)
				nombre = "cantidadesportalles";
			else
				nombre = "cantidadesportallesa";
			
			medidas2_txt = medidas2_txt + "<th><input name='"+nombre+"[]' "+cantidadmodal_txt+" class='"+nombre+"' style='width:30px;' type='text' value='"+Pcant+"'></input></th>";

			precios2_txt = precios2_txt + "<th><input name='preciosportalles[]' class='preciosportalles' style='width:50px;' value='"+Pprec+"'></input></th>";
			tallesid2_txt = tallesid2_txt + "<th><input name='tallesid[]' class='tallesid' type='hidden' value='"+Ptalle_id+"'></input></th>";
			cantidadmodal_txt = "";		
		}
		else
		{
			talles_txt = talles_txt + "<th><input name='medidasportalles[]' class='medidasportalles' style='width:30px; text-align:center; background-color   : #D2D8DC;' type='text' readonly value='"+Ptalle+"'></input></th>";

			if (!flAnulacionItem)
				nombre = "cantidadesportalles";
			else
				nombre = "cantidadesportallesa";
			
			medidas_txt = medidas_txt + "<th><input name='"+nombre+"[]' "+cantidadmodal_txt+" class='"+nombre+"' style='width:30px;' type='text' value='"+Pcant+"'></input></th>";

			precios_txt = precios_txt + "<th><input name='preciosportalles[]' class='preciosportalles' style='width:50px;' value='"+Pprec+"'></input></th>";
			tallesid_txt = tallesid_txt + "<th><input name='tallesid[]' class='tallesid' type='hidden' value='"+Ptalle_id+"'></input></th>";
			cantidadmodal_txt = "";
		}
	}

	function asignaPrecio(Particulo_id, Ptalle_id, alTerminar, Pcombinacion_id)
	{
		dpr = [];
		dlp = [];
		dii = [];
		dmo = [];
		var url = ''+carpetaBase+'/stock/asignaprecio/'+Particulo_id+'/'+Ptalle_id;
		if (Pcombinacion_id) {
			url += '/' + Pcombinacion_id;
		}
        $.get(url, function(data){
           	var prec = $.map(data, function(value, index){
               	return [value];
           	});
           	$.each(prec, function(index,value){
				dpr.push(value.precio);
				dlp.push(value.listaprecio_id);
				dii.push(value.incluyeimpuesto);
				dmo.push(value.moneda_id);
			});
			if (typeof alTerminar === 'function') {
				alTerminar();
			}
		});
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

		// Marca items como facturados, completa combinaciones y modulos al abrir pedido
		marcaItemFacturado();
		activa_eventos(true);
		TotalParesPedido();
	});

	function marcaItemFacturado()
	{
		// Completa combinaciones y modulos al abrir pedido
		$("#tbody-tabla .otcodigo").each(function(index) {
			let ordentrabajo = $(this).val();
			let ot = this;
			let tilde = $(this).parents("tr").find(".checkImpresion");
			let pedido_combinacion_id = $(this).parents("tr").find(".ids").val();
			let articulo = $(this).parents("tr").find(".articulo");
			let combinacion = $(this).parents("tr").find(".combinacion");

			if (ordentrabajo > 0)
			{
				articulo.prop('disabled', 'disabled');
				combinacion.prop('disabled', 'disabled');
			}
			else
			{
				articulo.prop('disabled', false);
				combinacion.prop('disabled', false);
			}
			
			// Busca si tiene factura asociada
			var listarUri = carpetaBase+'/ventas/estadoot/'+ordentrabajo+'/'+pedido_combinacion_id;
			$.get(listarUri, function(data){
				
				if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
				{
					$(ot).css("background-color","red");
						$(ot).css("font-weight","900");

					$(tilde).prop("checked",false);
				}
			});
		});
	}

	function activa_eventos(flInicio)
	{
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
			$(document).off('change', '.desc_combinacion');
			$(document).off('change', '.desc_modulo');
			$(document).off('change', '.cantidadesportalles');
		}

		$('.articulo').on('click', function (event) {

			armaSelectArticulo(this, this, 1);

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
				let historiaanulacion = $(this).parents("tr").find(".historiaanulacion").val();

				if (historiaanulacion)
				{
					alert("No puede facturar un item anulado");
					$(tilde).prop("checked",false);
					return;
				}
				// No deja factura cliente stock
				if (cliente_id == CLIENTE_STOCK_ID)
				{
					alert("No puede facturar cliente STOCK");
					$(tilde).prop("checked",false);
					return;
				}
				// Debe chequear estado del cliente (Activo y Regularizado pueden facturar)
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
				var listarUri = carpetaBase+'/ventas/estadoot/'+ordentrabajo+'/'+pedido_combinacion_id;
            
				$.get(listarUri, function(data){
					if (data.terminada != 'si')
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

    	$('.consultaSKU').on('click', function (event) {
        	articuloxsku = $(this).parents("tr").find(".articulo");

        	// Abre modal de consulta
        	$("#articuloxskuModal").modal('show');
	
			var selectxsku = $("#articuloxsku_id");
        	armaSelectArticulo(selectxsku, articuloxsku, 2);
    	});

    	$('#aceptaarticuloxskuModal').on('click', function () {
        	var articulo_id = $('#articuloxsku_id').val();

        	$(articuloxsku).val(articulo_id);

        	armaSelectArticulo(articuloxsku, articuloxsku, 2);

            completarCombinaciones(articuloxsku, 0, false);
            completarModulos(articuloxsku, 0);

			//* Asigna nuevo articulo
			$(this).parents("tr").find(".articulo_id_previo").val($(articuloxsku).val());
	
        	$('#articuloxskuModal').modal('hide');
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

			var $trCantidad = $(this).parents("tr");
			articulo_id = $trCantidad.find(".articulo").val();
			descripcion_articulo = $trCantidad.find(".articulo option:selected").text();
			modulo_id = $trCantidad.find(".modulo").val();
			combinacion_id = $trCantidad.find(".combinacion").val();
			nombre_combinacion = $trCantidad.find(".combinacion option:selected").text();

			var pickingLock = filaTienePickingAtrapado($trCantidad);
			medidasPickingLock = {
				activo: !!pickingLock.activo,
				facturado: !!pickingLock.facturado,
				pares: parseFloat($(this).val()) || 0,
				modulo: modulo_actual > 0 ? modulo_actual : 1
			};

			// Lee tabla de medidas
			var val_medida = $trCantidad.find(".medidas").val();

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
			if (cantidadMedidas > 20)
  				modal.find('#medidasModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt+
												talles2_txt+medidas2_txt+precios2_txt+tallesid2_txt);
			else
				modal.find('#medidasModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt);
			sumaPares(modalActivo, 'cantidadesportalles');
			muestraTotalPares();
			aplicarLockMedidasPickingEnModal(!!medidasPickingLock.activo);
			if (medidasPickingLock.activo) {
				pickingAviso(
					mensajeNoCambiarParesConPicking(medidasPickingLock.pares, medidasPickingLock.facturado),
					'error'
				);
			}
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

			if (medidasPickingLock.activo && medidasPickingLock.modulo > 0) {
				$("#cantmodulo").val(medidasPickingLock.modulo);
				modulo_actual = medidasPickingLock.modulo;
			}
			aplicarLockMedidasPickingEnModal(!!medidasPickingLock.activo);

        	$("#cantmodulo").off('change');

			$("#cantmodulo").on('change', function () {
				var cantmodulo = parseFloat($("#cantmodulo").val());
				if (!cantmodulo || cantmodulo <= 0) {
					return;
				}

				if (medidasPickingLock.activo && cantmodulo > medidasPickingLock.modulo + 0.0001) {
					pickingAviso(
						mensajeNoCambiarParesConPicking(medidasPickingLock.pares, medidasPickingLock.facturado),
						'error'
					);
					$("#cantmodulo").val(medidasPickingLock.modulo);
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
			sumaPares(modalActivo, 'cantidadesportalles');
			if (medidasPickingLock.activo && Math.abs(totPares - medidasPickingLock.pares) > 0.0001) {
				pickingAviso(
					mensajeNoCambiarParesConPicking(medidasPickingLock.pares, medidasPickingLock.facturado),
					'error'
				);
				return;
			}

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
			var filaCantidad = cantidad;

			asignaPrecio(articulo_id, jsonTallesId, function () {
				var off = 0;
				var jsonMedidas = [];
				for (let i in med)
				{
					if (cant[i] == '')
						cant[i] = 0;
					jsonMedidas.push({
						medida: med[i],
						cantidad: cant[i],
						precio: dpr[i],
						listaprecio: dlp[i],
						incluyeimpuesto: dii[i],
						moneda: dmo[i],
						talle_id: talleid[i]
					});
					if (dpr[i] > 0)
						off = i;
				}

				$(filaCantidad).parents('tr').find('.medidas').val(JSON.stringify(jsonMedidas));

				var pre = fNumero(dpr[off], 2);
				var lis = fNumero(dlp[off], 0);
				var inc = fNumero(dii[off], 0);
				var mon = fNumero(dmo[off], 0);
				if (pre === 'NaN' || pre < 0 || pre > 9999999999)
					pre = 0;

				$(filaCantidad).parents('tr').find('.precio').val(pre);
				$(filaCantidad).parents('tr').find('.listaprecio_id').val(lis);
				$(filaCantidad).parents('tr').find('.incluyeimpuesto').val(inc);
				$(filaCantidad).parents('tr').find('.moneda_id').val(mon);
			}, combinacion_id);

			$('#medidasModal').modal('hide');

			// Asigna total de pares a la cantidad del item en el formulario
			sumaPares(modalActivo, 'cantidadesportalles');
			muestraTotalPares();
			$(cantidad).val(totPares);
			TotalParesPedido();
		});

		$('#medidasModal').on('hidden.bs.modal', function () {

			// Inicializa variables modal
			talles_txt = "";
			medidas_txt = "";
			precios_txt = "";
			tallesid_txt = "";
			talles2_txt = "";
			medidas2_txt = "";
			precios2_txt = "";
			tallesid2_txt = "";
			medidasPickingLock = { activo: false, facturado: false, pares: 0, modulo: 1 };
			aplicarLockMedidasPickingEnModal(false);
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
			var cantidad = $(pedido_combinacion).parents('tr').find('.cantidad').val();
			
			if (ordentrabajo_stock_codigo == '')
				ordentrabajo_stock_codigo = 0;

			// Elimina caracteres especiales de la leyenda
			var pattern = /[\^*@!"#$%&/,()=?¡!¿'\\]/gi;
			leyenda = leyenda.replace(pattern, ' ');

			if (ordentrabajo_stock_codigo > 0)
			{
				var listarUri = carpetaBase+'/ventas/controlaordentrabajostock/'+ordentrabajo_stock_codigo+'/'+articulo_id+'/'+combinacion_id;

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
							var listarUri = carpetaBase+'/ventas/guardaordenestrabajo/pedido/'+
											$(pedido_combinacion).val()+'/on/'+ordentrabajo_stock_codigo+'/'+data.deposito_id+'/'+leyenda;
						else
							var listarUri = carpetaBase+'/ventas/guardaordenestrabajo/pedido/'+
											$(pedido_combinacion).val()+'/off/'+ordentrabajo_stock_codigo+'/'+data.deposito_id+'/'+leyenda;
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
					var listarUri = carpetaBase+'/ventas/guardaordenestrabajo/pedido/'
									+$(pedido_combinacion).val()+'/on/'+ordentrabajo_stock_codigo+'/1/'+leyenda;
				else
					var listarUri = carpetaBase+'/ventas/guardaordenestrabajo/pedido/'
									+$(pedido_combinacion).val()+'/off/'+ordentrabajo_stock_codigo+'/1/'+leyenda;
	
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

	function TotalParesPedido()
	{
		totPares = 0;

		$(".cantidad").each(function() {
			if (parseFloat($(this).val()) >= 1 && parseFloat($(this).val()) <= 999999)
				totPares += parseFloat($(this).val());
		});
		$("#totalparespedido").val(totPares.toFixed(0));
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
        $(document).on('click', '.generaot', generaOt);
        $(document).on('click', '.imprimeot', imprimeOt);
        $(document).on('click', '.anulaitem', anulaItem);
		$(document).on('click', '.historiaitem', historiaItem);

		// Si no tiene items agrega el primero
		if(!$('.item-pedido').length)
			agregaRenglon();

		let cliente_id = $("#cliente_id").val();
		if (cliente_id == CLIENTE_STOCK_ID)
			$("#divlote").show();
		else
			$("#divlote").hide();
    });

    function agregaRenglon(){
		if (event != undefined)
        	event.preventDefault();
        var renglon = $('#template-renglon').html();

        $("#tbody-tabla").append(renglon);
        actualizaRenglones();

		activa_eventos(false);
    }

    function imprimeOt() {
		var ot = $(this).parents("tr").find(".ot").val();

		if (ot == 0 || ot == -1) {
			alert("No puede listar OT");
			return;
		}

		$.ajax({
			url: carpetaBase + '/ventas/emisionot-impresora/' + encodeURIComponent(ot),
			method: 'GET',
			dataType: 'json',
			headers: {
				'X-Requested-With': 'XMLHttpRequest',
				Accept: 'application/json',
			},
		})
			.done(function (data) {
				if (data && data.ok) {
					alert(data.mensaje || 'OT EMITIDA CORRECTAMENTE');
					return;
				}
				alert((data && data.mensaje) || 'No se pudo imprimir la OT.');
			})
			.fail(function (xhr) {
				var msg = 'No se pudo imprimir la OT.';
				if (xhr.responseJSON && xhr.responseJSON.mensaje) {
					msg = xhr.responseJSON.mensaje;
				}
				alert(msg);
			});
	}

    function generaOt() {
		var ot = $(this).parents("tr").find(".ot").val();
		var tiposuspension_id = $('#tiposuspension_id').val();
		var tipoalta = $('#tipoalta').val();

        pedido_combinacion = $(this).parents("tr").find(".ids");
		if (ot > 0)
			alert("No puede volver a generar OT");
		else
		{
			if (window.clientePoliticaComercial && !window.clientePoliticaComercial.permiteOperacion('boleta'))
				alert(window.clientePoliticaComercial.mensaje('boleta'));
			else
			{
				if (tipoalta == 'P')
					alert('No puede generar ot a cliente provisorio');
				else
				{
					if (pedido_combinacion.val() == 0)
					{
						alert('No puede generar ot sin grabar el nuevo item');
					}
					else
					{
						var leyenda = $(this).parents("tr").find(".observacion").val();
						$("#leyendaot").val(leyenda);
		
						$("#crearOrdenTrabajoModal").modal('show');
					}
				}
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
	  	let pedido_combinacion_id = $(this).parents("tr").find(".ids").val();

	  	itemAnulacion = $(this).parents('tr').find('.item');
	  	itemAnulacionId = $(this).parents('tr').find('.ids').val();
	  	botonAnulacion = $(this).parents('tr').find('.ianulaItem');

	  	flAnulacionItem = true;

		// Busca si tiene factura asociada
		var listarUri = carpetaBase+'/ventas/estadoot/'+codigoAnulacionOt+'/'+pedido_combinacion_id;

		$.get(listarUri, function(data){
			
			if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
			{
				alert("OT ya facturada "+data.numerofactura);
			}
			else
			{
				armaMedidas(itemAnulacionOt);

				setTimeout(() => {
					$("#anulacionModal").modal('show');
				}, 300);	
			}
		}).fail(function(){
			flAnulacionItem = false;
			alert("No se pudo verificar el estado de la OT. No se puede anular el item.");
		});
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
		if (cantidadMedidas > 20)
			modal.find('#anulacionModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt+
										  talles2_txt+medidas2_txt+precios2_txt+tallesid2_txt);
	  	else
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
        $.get(''+carpetaBase+'/ventas/anularitempedido/'+itemAnulacionId+'/'+codigoAnulacionOt+'/'+motivoAnulacionId+'/'+nuevoClienteId, function(data){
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
		talles2_txt = "";
		medidas2_txt = "";
		precios2_txt = "";
		tallesid2_txt = "";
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

		if (cantidadMedidas > 20)
			modal.find('#historiaModal').append(talles_txt+medidas_txt+precios_txt+tallesid_txt+
										  talles2_txt+medidas2_txt+precios2_txt+tallesid2_txt);
	  	else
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
		talles2_txt = "";
		medidas2_txt = "";
		precios2_txt = "";
		tallesid2_txt = "";
	});

    function borraRenglon() {
        event.preventDefault();
		var $tr = $(this).parents('tr');
		ordentrabajo = $tr.find('.otcodigo').val();
		let pedido_combinacion_id = $tr.find(".ids").val();
		var selfBtn = this;

		var quitarRenglon = function () {
			if (!confirm("¿Desea borrar renglon?")) {
				return;
			}
			$tr.remove();
			actualizaRenglones();
			TotalParesPedido();
		};

		// Sin OT: no hay factura OT; el save limpia stock/picking si aplica.
		if (!ordentrabajo || ordentrabajo === '0' || ordentrabajo === '') {
			quitarRenglon();
			return;
		}

		var listarUri = carpetaBase+'/ventas/estadoot/'+ordentrabajo+'/'+pedido_combinacion_id;
		$.get(listarUri)
			.done(function(data){
				if (data.numerofactura != -1 && data.numerofactura != -2 && data.numerofactura != -3)
				{
					alert("OT ya facturada "+data.numerofactura);
					return;
				}
				quitarRenglon();
			})
			.fail(function(){
				// Si falla la consulta, deja confirmar (backend corta si está facturada).
				quitarRenglon();
			});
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

		let listarUri = carpetaBase+'/ventas/listarprefactura/'+pedidoId+'/'+checksId+'/'+descuentoLinea;
		document.location.href= listarUri;
	}

	function generaFactura()
	{
		let itemId, otId;
		
		tallesfactura_txt = [];
		medidasfactura_txt = [];
		preciosfactura_txt = [];
		tallesidfactura_txt = [];
		tallesfactura2_txt = [];
		medidasfactura2_txt = [];
		preciosfactura2_txt = [];
		tallesidfactura2_txt = [];
		titulofactura_txt = [];
		offFactura = 0;
		cantItem = 0;
		pedido_combinacion_ids = [];
		ordentrabajo_ids = [];

		var $checks = $("#tbody-tabla .checkImpresion:checked");
		if (!$checks.length) {
			alert('Marque al menos una línea del pedido para facturar (casilla a la derecha de la fila).');
			return;
		}

		cliente_id = $("#cliente_id").val();
		nombrecliente = ($("#nombrecliente").val() || '').toString().trim();
		if (!nombrecliente) {
			nombrecliente = ($("#codigocliente").val() || '').toString().trim();
		}
		descuentoCliente = $('#descuento').val();

		// Acumula filas válidas; completarTalles es async (leertalles) y no puede
		// dispararse en paralelo ni abrir el modal a los 300ms (solo cargaba 1 ítem).
		var pendientes = [];
		$checks.each(function(){
			var $tr = $(this).parents('tr');
			ordentrabajo = $tr.find('.otcodigo').val();
			itemId = $tr.find('.ids').val();
			if (!otFacturada(ordentrabajo, itemId))
			{
				pedido_combinacion_ids.push(itemId);

				otId = $tr.find('.ot').val();
				ordentrabajo_ids.push(otId);

				var val_medida = $tr.find(".medidas").val();
				var medidasFila = [];
				var cantidadesFila = [];
				var preciosFila = [];

				if (val_medida != '')
				{
					var tbl_medidas = JSON.parse(val_medida);
					$.each(tbl_medidas, function(index,value){
						medidasFila.push(value.talle_id);
						cantidadesFila.push(value.cantidad);
						preciosFila.push(value.precio);
					});
				}

				pendientes.push({
					check: this,
					modulo_id: $tr.find(".modulo").val(),
					medidas: medidasFila,
					cantidades: cantidadesFila,
					precios: preciosFila
				});
				cantItem = cantItem + 1;
			}
		});

		if (!pedido_combinacion_ids.length) {
			alert('No hay líneas válidas para facturar entre las marcadas.');
			return;
		}

		mostrarOverlayFacturarPedidoFerli('Preparando ' + pendientes.length + ' ítem(s)…');

		var cadena = $.Deferred().resolve().promise();
		$.each(pendientes, function(_, fila) {
			cadena = cadena.then(function() {
				return completarTalles(fila.modulo_id, fila.check, fila.medidas, fila.cantidades, fila.precios);
			});
		});

		cadena.then(
			function() {
				ocultarOverlayFacturarPedidoFerli();
				if (window.clienteAvisos
					&& typeof window.clienteAvisos.antesDeFacturar === 'function'
					&& !window.clienteAvisos.antesDeFacturar($('#cliente_id').val())) {
					return;
				}
				$("#facturarOrdenTrabajoModal").modal('show');
			},
			function() {
				ocultarOverlayFacturarPedidoFerli();
				alert('No se pudieron cargar las medidas de todos los ítems a facturar. Reintente.');
			}
		);
	}

	// Carga modal de facturacion
	$(document).on('shown.bs.modal', '#facturarOrdenTrabajoModal', function() {
		var modal = $(this);
		modalActivo = "facturarOrdenTrabajoModal";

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
		if (typeof window.prefijarLugarEntregaFacturaOt === 'function') {
			window.prefijarLugarEntregaFacturaOt(
				$('#cliente_entrega_id').val() || '',
				String($('#lugarentrega').val() || '').trim()
			);
		}
		if (typeof window.prefijarClienteFacturaOt === 'function') {
			window.prefijarClienteFacturaOt(cliente_id);
		}
		modal.find('.modal-title').text('Factura PEDIDO '+numeroPedido);
		modal.find('#facturarMedidasModal').empty();
		modal.find('#descuentopie').val(descuentoCliente);

    	// Lee punto de venta si es de exportacion
    	leePuntoVenta(puntoVentaDefault);

		alert('Va a facturar ' + offFactura + ' ítem' + (offFactura === 1 ? '' : 's'));
		
		for (i = 0; i < offFactura; i++)
		{
				modal.find('#facturarMedidasModal').append(titulofactura_txt[i]+tallesfactura_txt[i]+medidasfactura_txt[i]+preciosfactura_txt[i]+tallesidfactura_txt[i]+
					tallesfactura2_txt[i]+medidasfactura2_txt[i]+preciosfactura2_txt[i]+tallesidfactura2_txt[i]);
		}

		// Arma select de tipos de transacciones
		selectTipoTransaccion.empty();
		selectTipoTransaccion.append('<option value="">-- Seleccionar tipo de transacción --</option>');
		$.each(sel_tipotransaccion, function(obj, item) {
			if (tipoTransaccionDefault == item.id)
				op = 'selected="selected"';
			else
				op = '';
			selectTipoTransaccion.append('<option value="' + item.id + '"'+op+'>' + item.abreviatura + '-' + item.nombre + '</option>');
		});

		// Arma select de puntos de venta
		selectPuntoVenta.empty();
		selectPuntoVenta.append('<option value="">-- Seleccionar punto de venta --</option>');
		$.each(sel_puntoventa, function(obj, item) {
			if (puntoVentaDefault == item.id)
				op = 'selected="selected"';
			else
				op = '';
			selectPuntoVenta.append('<option value="' + item.id + '"'+op+'>' + item.codigo + '-' + item.nombre + '</option>');
		});

		// Arma select de puntos de venta del remito
		selectPuntoVentaRemito.empty();
		selectPuntoVentaRemito.append('<option value="">-- Seleccionar punto de venta --</option>');
		$.each(sel_puntoventaremito, function(obj, item) {
			if (puntoVentaRemitoDefault == item.id)
				op = 'selected="selected"';
			else
				op = '';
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

		let _cant = 1;

		if (modulo_actual != 1)
			$("#facturarcantmodulo").val(modulo_actual);
		else
			$("#facturarcantmodulo").val(_cant);

		// Multiplica por la cantidad de modulos a cada cantidad por talle
		$("#facturarMedidasModal .cantidadesportalles").each(function(index) {
			var cantidad = $(this).val();
				
			$(this).val(cantidad);
			
		});
		
		sumaPares(modalActivo, 'cantidadesportalles');
		muestraTotalPares();
	});

	// Cierra modal medidas
	$('#cierraFacturarOrdenTrabajoModal').on('click', function () {
		tallesfactura_txt = [];
		medidasfactura_txt = [];
		preciosfactura_txt = [];
		tallesidfactura_txt = [];
		tallesfactura2_txt = [];
		medidasfactura2_txt = [];
		preciosfactura2_txt = [];
		tallesidfactura2_txt = [];
		titulofactura_txt = [];
		offFactura = 0;
		$('#facturarOrdenTrabajoModal').modal('hide');
	});

	// Acepta modal
	$('#aceptaFacturarOrdenTrabajoModal').on('click', function () {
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

		if (cantidadbulto < 1 || cantidadbulto > 999999)
		{
			alert("No permite facturar sin cargar bultos");
			return false;
		}

		if ($('#div_incoterm').is(':visible') && !String(incoterm_id || '').trim()) {
			alert('Factura de exportación: indique Incoterms (FOB, CIF, EXW, etc.).');
			$('#incoterm_id').focus();
			return false;
		}
		if ($('#div_formapago').is(':visible') && !String(formapago_id || '').trim()) {
			alert('Factura de exportación: indique la forma de pago.');
			$('#formapago_id').focus();
			return false;
		}

		if (typeof window.validarClienteFacturaOt === 'function' && !window.validarClienteFacturaOt()) {
			return false;
		}
		if (typeof window.validarLugarEntregaFacturaOt === 'function' && !window.validarLugarEntregaFacturaOt()) {
			return false;
		}

		var lugarEntregaFerli = (typeof window.datosLugarEntregaFacturaOt === 'function')
			? window.datosLugarEntregaFacturaOt()
			: { cliente_entrega_id: '', lugarentrega: '' };

		// Overlay antes de cerrar el modal (evita quedar tapado / JS cacheado viejo)
		mostrarOverlayFacturarPedidoFerli('Generando factura…');
		$('#facturarOrdenTrabajoModal').modal('hide');

		function pathRetornoOrigenFerli() {
			try {
				return window.location.pathname + window.location.search;
			} catch (e) {
				return '';
			}
		}

		function urlImpresionConRetornoFerli(url) {
			var path = pathRetornoOrigenFerli();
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

		$.post(carpetaBase+'/ventas/facturarItemOt',
				{
					pedido_combinacion_id: pedido_combinacion_ids,
					ordentrabajo_id: ordentrabajo_ids,
					tipotransaccion_id: tipotransaccion_id,
					puntoventa_id: puntoventa_id,
					fechafactura: fechafactura,
					descuentopie: descuentopie,
					descuentoimportepie: descuentoimportepie,
					descuentolinea: descuentolinea,
					leyendafactura: leyendafactura,
					cantidadbulto: cantidadbulto,
					puntoventaremito_id: puntoventaremito_id,
					formapago_id: formapago_id,
					incoterm_id: incoterm_id,
					mercaderia: mercaderia,
					leyendaexportacion: leyendaexportacion,
					con_envios: $('#con_envios').is(':checked') ? 1 : 0,
					cliente_id: window.clienteIdFacturaOt(),
					cliente_entrega_id: lugarEntregaFerli.cliente_entrega_id || '',
					lugarentrega: lugarEntregaFerli.lugarentrega || '',
					retorno_index: pathRetornoOrigenFerli(),
					_token: token
				})
				.done(function(data, status){
					// data.error == '' es éxito; string suelto o error ausente no debe alertar "undefined"
					var errMsg = (typeof data === 'string')
						? data
						: (data && data.error != null ? String(data.error) : '');
					if (errMsg !== '') {
						alert(errMsg);
						// ERP ya emitió CAE: marcar ítem facturado para no reintentar AFIP
						if (data && data.anita_ok === false && data.factura) {
							$("#facturarOrdenTrabajoModal").modal('hide');
							marcaItemFacturado();
							var urlImpresionAnita = (data && data.impresion_url) ? String(data.impresion_url).trim() : '';
							if (urlImpresionAnita) {
								window.location = urlImpresionConRetornoFerli(urlImpresionAnita);
								return;
							}
						}
					} else {
						var urlImpresion = (data && data.impresion_url) ? String(data.impresion_url).trim() : '';
						var avisoImpresion = (data && data.aviso_impresion) ? String(data.aviso_impresion) : '';
						if (avisoImpresion) {
							alert("Factura Número: " + data.factura + "\n" + avisoImpresion);
						} else if (!urlImpresion) {
							alert("Factura Número: " + data.factura + "\nEstado: " + status);
						}

						$("#facturarOrdenTrabajoModal").modal('hide');

						// Marca como facturados los items
						marcaItemFacturado();
						if (urlImpresion) {
							window.location = urlImpresionConRetornoFerli(urlImpresion);
							return;
						}
					}
				})
				.fail(function(xhr){
					var msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
						? (xhr.responseJSON.message || xhr.responseJSON.error)
						: (xhr.responseText || 'Error al generar la factura');
					alert(msg);
				})
				.always(function(){
					ocultarOverlayFacturarPedidoFerli();
				});
	});

	$('#facturarOrdenTrabajoModal').on('hidden.bs.modal', function () {

		// Inicializa variables modal
		talles_txt = "";
		medidas_txt = "";
		precios_txt = "";
		tallesid_txt = "";
		talles2_txt = "";
		medidas2_txt = "";
		precios2_txt = "";
		tallesid2_txt = "";
	});

	$('#puntoventa_id').on('change', function () {
		let puntoventa_id = $('#puntoventa_id').val();

		// Lee punto de venta si es de exportacion
		leePuntoVenta(puntoventa_id);
	});

	function leePuntoVenta(puntoventa_id)
	{
		var listarUri = carpetaBase+'/ventas/chequeapuntoventa/'+puntoventa_id;

		$.get(listarUri, function(data){
			
			if ((data.modofacturacion == 'E' || /^(wsfex_v1|wsfex|wsfexv1)$/i.test(String(data.webservice || '').trim())))
			{
				$('#div_formapago').show();
				$('#div_mercaderia').show();
				$('#div_incoterm').show();
				$('#div_leyendaexportacion').show();
			}
			else
			{
				$('#div_formapago').hide();
				$('#div_mercaderia').hide();
				$('#div_incoterm').hide();
				$('#div_leyendaexportacion').hide();
			}
		});
	}

	function completaDatosCliente()
	{
		var clienteId = $("#cliente_id").val();

		if (!clienteId || !$.isNumeric(clienteId) || parseInt(clienteId, 10) <= 0) {
			return;
		}

		completarCliente_Entrega(clienteId);
		asignaDatosCliente(clienteId, true);
		setTimeout(function () {
			muestraTipoSuspension();
		}, 1500);
	}

   	function asignaDatosCliente(cliente_id, flCambioCliente){
		if (!cliente_id || !$.isNumeric(cliente_id) || parseInt(cliente_id, 10) <= 0) {
			return;
		}
        $.get(''+carpetaBase+'/ventas/leercliente/'+cliente_id, function(data){
            var datoscli = $.map(data, function(value, index){
                return [value];
            });
            const vendedor_id = datoscli[1];
            const transporte_id = datoscli[2];
            const condicionventa_id = datoscli[3];
            const descuento = datoscli[4];
			const tiposuspension_id = datoscli[5];

			if (flCambioCliente)
			{
				$('#vendedor_id').val(vendedor_id);
				$('#transporte_id').val(transporte_id);
				$('#condicionventa_id').val(condicionventa_id);
				$('#descuento').val(descuento);
			}
			$('#tiposuspension_id').val(tiposuspension_id);
			if (data.politica_comercial && window.clientePoliticaComercial) {
				window.clientePoliticaComercial.setActual(data.politica_comercial);
			}
			if (Object.prototype.hasOwnProperty.call(data, 'avisos')) {
				window.__clienteAvisosIniciales = data.avisos || [];
			}
		});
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

	function otFacturada(ordentrabajo, pedido_combinacion_id)
	{
		// Busca si tiene factura asociada
		var listarUri = carpetaBase+'/ventas/estadoot/'+ordentrabajo+'/'+pedido_combinacion_id;
            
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

	function pickingAviso(msg, tipo) {
		tipo = tipo || 'success';
		if (window.toastr && typeof toastr[tipo] === 'function') {
			toastr[tipo](msg, '', { timeOut: tipo === 'error' ? 8000 : 2500, closeButton: true });
			return;
		}
		if (window.Biblioteca && typeof Biblioteca.notificaciones === 'function') {
			Biblioteca.notificaciones(msg, 'Picking', tipo === 'error' ? 'danger' : tipo);
			return;
		}
		if (tipo === 'error') {
			alert(msg);
		}
	}

	function mensajeNoCambiarParesConPicking(paresReservados, facturado) {
		var paresTxt = (Math.round(paresReservados) === paresReservados)
			? String(Math.round(paresReservados))
			: String(paresReservados);
		if (facturado) {
			return 'La línea ya está facturada por picking (' + paresTxt
				+ ' pares). No se pueden sumar ni cambiar pares.';
		}
		return 'La línea ya está preparada en picking (' + paresTxt
			+ ' pares reservados). No se pueden sumar pares: quitá el picking,'
			+ ' cambiá la cantidad y volvé a prepararla.';
	}

	function filaTienePickingAtrapado($tr) {
		var $box = $tr.find('.picking-box');
		if (!$box.length) {
			return { activo: false, facturado: false };
		}
		var facturado = $box.attr('data-picking-facturado') === 'S';
		var marcado = $box.attr('data-picking-marcado') === 'S';
		return { activo: marcado || facturado, facturado: facturado };
	}

	function aplicarLockMedidasPickingEnModal(activo) {
		var $cantModulo = $('#cantmodulo');
		var $cants = $('#medidasModal .cantidadesportalles');
		if (activo) {
			$cantModulo.prop('readonly', true).attr('title', 'Quitá el picking para cambiar módulos');
			$cants.prop('readonly', true).attr('title', 'Quitá el picking para cambiar pares');
		} else {
			$cantModulo.prop('readonly', false).removeAttr('title');
			$cants.prop('readonly', false).removeAttr('title');
		}
	}

	function actualizarUiPicking($tr, estado, codigoAsignado) {
		var $box = $tr.find('.picking-box');
		if (!$box.length) {
			return;
		}
		$box.attr('data-estado', estado);
		$box.attr('data-picking-marcado', (estado === 'preparado' || estado === 'facturado') ? 'S' : 'N');
		$box.attr('data-picking-facturado', estado === 'facturado' ? 'S' : 'N');

		var badgeClass = 'badge-secondary';
		var badgeText = 'Pendiente';
		if (estado === 'preparado') {
			badgeClass = 'badge-warning';
			badgeText = 'Preparado';
		} else if (estado === 'facturado') {
			badgeClass = 'badge-success';
			badgeText = 'Facturado';
		}
		$box.find('.picking-estado').html('<span class="badge ' + badgeClass + ' picking-estado-badge">' + badgeText + '</span>');

		var pickingCodigo = parseInt(codigoAsignado, 10)
			|| parseInt($box.attr('data-picking-codigo'), 10)
			|| parseInt($('#picking_activo_codigo').val(), 10)
			|| 0;
		if ((estado === 'preparado' || estado === 'facturado') && pickingCodigo > 0) {
			$box.attr('data-picking-codigo', pickingCodigo);
		}
		var $nro = $box.find('.picking-nro');
		if ((estado === 'preparado' || estado === 'facturado') && pickingCodigo > 0) {
			$nro.removeClass('d-none').text('Picking #' + pickingCodigo);
		} else if (estado === 'pendiente') {
			$box.attr('data-picking-codigo', '');
			$nro.addClass('d-none').text('');
		}

		var $lote = $box.find('.picking-lote');
		var $dep = $box.find('.picking-deposito');
		var $lupa = $box.find('.consulta-lotes-stock-picking');
		$box.find('small.picking-facturado-msg, small.picking-ayuda').remove();
		$box.find('.guarda-picking').remove();

		if (estado === 'facturado') {
			$lote.prop('readonly', true);
			$dep.prop('disabled', true);
			$lupa.prop('disabled', true);
			$box.append('<small class="text-muted d-block picking-facturado-msg">Ya facturado</small>');
		} else if (estado === 'preparado') {
			$lote.prop('readonly', true);
			$dep.prop('disabled', true);
			$lupa.prop('disabled', true);
			$box.append(
				'<button type="button" title="Quitar picking y devolver stock al lote/OT" class="btn btn-sm btn-outline-secondary btn-block guarda-picking tooltipsC">' +
				'<i class="fa fa-undo"></i> Quitar</button>' +
				'<small class="text-muted d-block picking-ayuda" title="Stock ya descontado del lote/OT">Stock descontado (atrapado)</small>'
			);
		} else {
			$lote.prop('readonly', false);
			$dep.prop('disabled', false);
			$lupa.prop('disabled', false);
			$box.append(
				'<button type="button" title="Preparar y descontar stock del lote/OT" class="btn btn-sm btn-outline-primary btn-block guarda-picking tooltipsC">' +
				'<i class="fa fa-check"></i> Preparar</button>' +
				'<small class="text-muted d-block picking-ayuda">F1 trae el lote y el depósito del stock</small>'
			);
		}

		$tr.removeClass('picking-row-preparado picking-row-facturado');
		if (estado === 'preparado') {
			$tr.addClass('picking-row-preparado');
		} else if (estado === 'facturado') {
			$tr.addClass('picking-row-facturado');
		}
	}

	var preparacionPickingPendiente = null;

	function aplicarPickingActivo(id, codigo) {
		$('#picking_activo_id').val(id || 0);
		$('#picking_activo_codigo').val(codigo || 0);
		if (codigo) {
			$('#picking_activo_etiqueta').text('Picking #' + codigo);
		}
	}

	function postMarcarPicking($tr, $btn, lote, depositoId, ordentrabajoId, token, pickingId, pickingCodigo) {
		$.post(carpetaBase + '/stock/picking-pedido/marcar', {
			pedido_combinacion_id: parseInt($tr.find('.ids').val(), 10) || 0,
			picking_lote_codigo: lote,
			picking_deposito_id: depositoId,
			picking_ordentrabajo_id: ordentrabajoId,
			picking_id: pickingId || 0,
			picking_codigo: pickingCodigo || 0,
			_token: token
		})
			.done(function (data) {
				if (data.error) {
					pickingAviso(data.error, 'error');
					$btn.prop('disabled', false);
					return;
				}
				aplicarPickingActivo(data.picking_id, data.picking_codigo);
				actualizarUiPicking($tr, 'preparado', data.picking_codigo);
				pickingAviso(data.aviso || ('Línea preparada' + (data.picking_codigo ? (' en picking #' + data.picking_codigo) : '') + '. Stock descontado del lote/OT.'));
			})
			.fail(function (xhr) {
				pickingAviso((xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Error al marcar picking', 'error');
				$btn.prop('disabled', false);
			});
	}

	function renderModalAsignarPicking(filas) {
		var $tbody = $('#modal-asignar-picking-filas');
		$tbody.empty();
		$.each(filas, function (_i, fila) {
			var $tr = $('<tr/>');
			if (fila.es_actual) {
				$tr.addClass('table-warning');
			}
			$tr.append($('<td/>').text(fila.codigo || ''));
			$tr.append($('<td/>').text(fila.fecha || ''));
			$tr.append($('<td class="text-right"/>').text(fila.lineas_pendientes != null ? fila.lineas_pendientes : ''));
			var clientes = fila.clientes || '';
			if (fila.es_actual) {
				clientes = (clientes ? clientes + ' · ' : '') + 'actual';
			}
			$tr.append($('<td/>').text(clientes));
			var $btn = $('<button type="button" class="btn btn-warning btn-sm elige-asignar-picking">Elegir</button>');
			$btn.attr('data-id', fila.id || 0);
			$btn.attr('data-codigo', fila.codigo || 0);
			$tr.append($('<td class="text-nowrap"/>').append($btn));
			$tbody.append($tr);
		});
	}

	function prepararLineaPicking($tr, $btn, lote, depositoId, ordentrabajoId, token) {
		$.post(carpetaBase + '/stock/picking-pedido/abiertos', { _token: token })
			.done(function (data) {
				var filas = (data && data.filas) ? data.filas : [];
				if (filas.length > 1) {
					preparacionPickingPendiente = {
						$tr: $tr,
						$btn: $btn,
						lote: lote,
						depositoId: depositoId,
						ordentrabajoId: ordentrabajoId,
						token: token
					};
					renderModalAsignarPicking(filas);
					$('#modal-asignar-picking').modal('show');
					return;
				}
				var id = filas.length === 1 ? (parseInt(filas[0].id, 10) || 0) : (parseInt($('#picking_activo_id').val(), 10) || 0);
				var codigo = filas.length === 1 ? (parseInt(filas[0].codigo, 10) || 0) : (parseInt($('#picking_activo_codigo').val(), 10) || 0);
				postMarcarPicking($tr, $btn, lote, depositoId, ordentrabajoId, token, id, codigo);
			})
			.fail(function () {
				postMarcarPicking(
					$tr,
					$btn,
					lote,
					depositoId,
					ordentrabajoId,
					token,
					parseInt($('#picking_activo_id').val(), 10) || 0,
					parseInt($('#picking_activo_codigo').val(), 10) || 0
				);
			});
	}

	$(document).on('click', '.elige-asignar-picking', function () {
		if (!preparacionPickingPendiente) {
			return;
		}
		var ctx = preparacionPickingPendiente;
		preparacionPickingPendiente = null;
		$('#modal-asignar-picking').modal('hide');
		postMarcarPicking(
			ctx.$tr,
			ctx.$btn,
			ctx.lote,
			ctx.depositoId,
			ctx.ordentrabajoId,
			ctx.token,
			parseInt($(this).attr('data-id'), 10) || 0,
			parseInt($(this).attr('data-codigo'), 10) || 0
		);
	});

	$(document).on('hidden.bs.modal', '#modal-asignar-picking', function () {
		if (!preparacionPickingPendiente) {
			return;
		}
		if (preparacionPickingPendiente.$btn) {
			preparacionPickingPendiente.$btn.prop('disabled', false);
		}
		preparacionPickingPendiente = null;
	});

	$(document).on('keydown', '#modal-asignar-picking', function (e) {
		if (e.key !== 'Enter' && e.keyCode !== 13) {
			return;
		}
		var $elige = $('#modal-asignar-picking-filas .elige-asignar-picking').first();
		if (!$elige.length) {
			return;
		}
		e.preventDefault();
		$elige.trigger('click');
	});

	$(document).on('click', '#btn-asignar-picking-nuevo', function () {
		if (!preparacionPickingPendiente) {
			return;
		}
		var ctx = preparacionPickingPendiente;
		var $nuevo = $(this);
		$nuevo.prop('disabled', true);
		$.post(carpetaBase + '/stock/picking-pedido/crear', { _token: ctx.token })
			.done(function (data) {
				$nuevo.prop('disabled', false);
				if (data.error) {
					pickingAviso(data.error, 'error');
					return;
				}
				preparacionPickingPendiente = null;
				$('#modal-asignar-picking').modal('hide');
				postMarcarPicking(ctx.$tr, ctx.$btn, ctx.lote, ctx.depositoId, ctx.ordentrabajoId, ctx.token, data.id, data.codigo);
			})
			.fail(function (xhr) {
				$nuevo.prop('disabled', false);
				pickingAviso((xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'No se pudo crear el picking', 'error');
			});
	});

	$(document).on('click', '#btn-nuevo-picking-pedido', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);
		$.post(carpetaBase + '/stock/picking-pedido/crear', {
			_token: $('#csrf_token').val()
		})
			.done(function (data) {
				$btn.prop('disabled', false);
				if (data.error) {
					pickingAviso(data.error, 'error');
					return;
				}
				$('#picking_activo_id').val(data.id || 0);
				$('#picking_activo_codigo').val(data.codigo || 0);
				$('#picking_activo_etiqueta').text('Picking #' + (data.codigo || ''));
				pickingAviso('Picking #' + data.codigo + ' creado. Las líneas que prepares ahora entran en ese número.');
			})
			.fail(function (xhr) {
				$btn.prop('disabled', false);
				pickingAviso((xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'No se pudo crear el picking', 'error');
			});
	});

	// Marca / desmarca picking en línea de pedido (AJAX)
	$(document).on('click', '.guarda-picking', function () {
		var $btn = $(this);
		var $tr = $btn.closest('tr');
		var $box = $tr.find('.picking-box');
		var pedidoCombinacionId = parseInt($tr.find('.ids').val(), 10) || 0;
		if (pedidoCombinacionId <= 0) {
			pickingAviso('Guarde el pedido antes de marcar picking', 'error');
			return;
		}

		var estado = ($box.attr('data-estado') || 'pendiente');
		if (estado === 'facturado') {
			return;
		}

		var lote = ($tr.find('.picking-lote').val() || '').trim();
		var depositoId = parseInt($tr.find('.picking-deposito').val(), 10) || 0;
		var ordentrabajoId = parseInt($tr.find('.picking-ordentrabajo-id').val(), 10) || 0;
		var token = $('#csrf_token').val();
		$btn.prop('disabled', true);

		if (estado === 'pendiente') {
			if (!lote || lote === '0') {
				$btn.prop('disabled', false);
				pickingAviso('Indique el número de OT stock / lote a preparar', 'error');
				return;
			}
			if (depositoId <= 0 && typeof window.completarDepositoPickingDesdeStock === 'function') {
				window.completarDepositoPickingDesdeStock($tr, lote, function (res) {
					var dep = res && parseInt(res.depositoId, 10) || 0;
					if (dep > 0) {
						var ot = res && parseInt(res.ordentrabajoId, 10) || ordentrabajoId;
						prepararLineaPicking($tr, $btn, lote, dep, ot, token);
						return;
					}
					$btn.prop('disabled', false);
					if (res && res.varios) {
						return;
					}
					pickingAviso('Elegí el lote/OT con F1 para traer el depósito del stock', 'error');
				});
				return;
			}
			if (depositoId <= 0) {
				$btn.prop('disabled', false);
				pickingAviso('Elegí el lote/OT con F1 para traer el depósito del stock', 'error');
				return;
			}
			prepararLineaPicking($tr, $btn, lote, depositoId, ordentrabajoId, token);
		} else {
			$.post(carpetaBase + '/stock/picking-pedido/desmarcar', {
				pedido_combinacion_id: pedidoCombinacionId,
				_token: token
			})
				.done(function (data) {
					if (data.error) {
						pickingAviso(data.error, 'error');
						$btn.prop('disabled', false);
						return;
					}
					$tr.find('.picking-lote').val('');
					$tr.find('.picking-deposito').val('0');
					$tr.find('.picking-deposito-asignado').addClass('d-none').text('');
					actualizarUiPicking($tr, 'pendiente');
					pickingAviso('Picking quitado; stock devuelto al lote/OT');
				})
				.fail(function (xhr) {
					pickingAviso((xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Error al desmarcar picking', 'error');
					$btn.prop('disabled', false);
				});
		}
	});
