
    function completarLetra(condicioniva_id){
		var condiva = $("#condicioniva_query").val();
		const replace = '"';
		var data = condiva.replace(/&quot;/g, replace);
		var dataP = JSON.parse(data);

		$.each(dataP, (index, value) => {
			if (value['id'] == condicioniva_id)
				$("#letra").val(value['letra']);
  		});
	}

    function restaurarSolapasTrasErrorServidor() {
        if (!$('.alert-danger').length || typeof mostrarSolapaDelPrimerCampoInvalido !== 'function') {
            return;
        }

        var invalido = document.querySelector('#form-general [required]:invalid')
            || document.querySelector('#form-general .is-invalid');

        if (!invalido && typeof camposObligatoriosEnFormulario === 'function' && typeof valorCampoObligatorio === 'function') {
            var form = document.getElementById('form-general');
            if (form) {
                camposObligatoriosEnFormulario(form).some(function (campo) {
                    if (typeof campoObligatorioDebeValidarse === 'function' && !campoObligatorioDebeValidarse(campo)) {
                        return false;
                    }
                    if (!valorCampoObligatorio(campo)) {
                        invalido = campo;
                        return true;
                    }
                    return false;
                });
            }
        }

        if (invalido) {
            mostrarSolapaDelPrimerCampoInvalido(invalido);
            if (typeof enfocarCampoInvalido === 'function') {
                enfocarCampoInvalido(invalido);
            }
        }
    }

    $(function () {
        restaurarSolapasTrasErrorServidor();

        $("#condicioniva_id").change(function(){
            var  condicioniva_id = $(this).val();
            completarLetra(condicioniva_id);
        });

        $("#tipodocumento_id").change(function(){
            var tipodocumento_id = $(this).val();
            var texto = $("#tipodocumento_id option:selected").text();

            if (texto == "CUIT")
            {
                var $nro = $('#numerodocumento');
                $nro.attr('placeholder', 'XX-XXXXXXXX-X');

                if ($nro.val() && typeof formatarCUIT === 'function') {
                    formatarCUIT($nro[0]);
                }

                $nro.off('input.cuitFormat').on('input.cuitFormat', function() {
                    formatarCUIT(this);
                    if (typeof window.verificarClienteDocumentoDuplicado === 'function') {
                        var digitos = (this.value || '').replace(/\D+/g, '');
                        if (digitos.length === 11) {
                            window.verificarClienteDocumentoDuplicado({ debounce: false });
                        }
                    }
                });
            }
            else
            {
                $('#numerodocumento').removeAttr('placeholder');

                $('#numerodocumento').off('input.cuitFormat');
            }

            $('#numerodocumento').focus();
        });

        function puedeHabilitarClienteSuspendido() {
            var flag = $('#form-general').attr('data-puede-habilitar-cliente');
            if (flag === undefined || flag === null || flag === '') {
                return true;
            }
            return String(flag) === '1';
        }

        $("#botonestado").click(function(){
            var estado = String($("#estado").val() || '0');

            // Activo o Regularizado: abre el modal para suspender (o volver a Activo si está R).
            if (estado === '0' || estado === 'R') {
                $("#suspensionModal").modal('show');
                return;
            }

            if (estado === '1') {
                if (!puedeHabilitarClienteSuspendido()) {
                    alert('No tiene permiso para habilitar clientes suspendidos.');
                    return;
                }
                if (confirm('¿Reactivar el cliente como Activo?')) {
                    aplicarEstadoClienteEnFormulario('0');
                }
                return;
            }

            aplicarEstadoClienteEnFormulario('0');
        });

        function condicionivaBajaImpuestosId() {
            var $cfg = $('#cliente-arca-config, #cliente-arca-validacion-config, .js-cliente-arca-validacion-config').first();
            if (!$cfg.length) {
                return 7;
            }
            return parseInt($cfg.data('condicioniva-baja-id') || $cfg.attr('data-condicioniva-baja-id') || '7', 10);
        }

        function clienteTieneCondicionivaBajaImpuestos() {
            var bajaId = condicionivaBajaImpuestosId();
            var condId = parseInt($('#condicioniva_id').val() || '0', 10);
            return bajaId > 0 && condId === bajaId;
        }

        function $cfgClienteArcaValidacion() {
            return $('.js-cliente-arca-validacion-config, #cliente-arca-validacion-config').first();
        }

        function $botonesRegularizarCliente() {
            return $('.js-btn-regularizar-cliente, #btn-regularizar-cliente, #btn-regularizar-arca, #btn-regularizar-suspension');
        }

        function puedeRegularizarClienteSegunReglas() {
            if (clienteTieneCondicionivaBajaImpuestos()) {
                return false;
            }
            var estado = String($('#estado').val() || '0');
            if (estado === 'R') {
                return false;
            }
            var padronConProblemas = window.clientePadronArcaConProblemas === true;
            var alertaPadronVisible = $('#arca-impuestos-alerta').is(':visible');
            // Activo con problemas de padrón ARCA, o suspendido, o ya no Regularizado.
            return padronConProblemas || alertaPadronVisible || estado === '1' || estado !== 'R';
        }

        function descripcionEstadoCliente(estado) {
            if (estado === '1') {
                return 'Suspendido';
            }
            if (estado === 'R') {
                return 'Regularizado';
            }
            return 'Activo';
        }

        function aplicarEstadoClienteEnFormulario(estado) {
            estado = String(estado || '0');
            $("#estado").val(estado);

            var $btn = $("#botonestado");
            if ($btn.length) {
                $btn.removeClass('btn-info btn-danger btn-warning btn-success');
                if (estado === 'R') {
                    $btn.addClass('btn-warning');
                } else if (estado === '1') {
                    $btn.addClass('btn-danger');
                } else {
                    $btn.addClass('btn-info');
                }
                $btn.html("<i class='fa fa-bell'></i>&nbsp;Estado " + descripcionEstadoCliente(estado));
            }

            if (estado === 'R' || estado === '0') {
                $('#tiposuspension_id').val('');
            }

            if (typeof muestraTipoSuspension === 'function') {
                muestraTipoSuspension();
            }

            actualizarUiRegularizarCliente();
        }

        function regularizarClienteEnFormulario() {
            if (String($("#estado").val() || '') === 'R') {
                return;
            }
            if (clienteTieneCondicionivaBajaImpuestos()) {
                alert('No se puede regularizar un cliente con condición IVA Baja de impuestos.');
                return;
            }
            if (!confirm('¿Regularizar el cliente (estado R)? Podrá pedirse y facturarse pese a observaciones ARCA/APOC. Debe grabar para persistir.')) {
                return;
            }
            aplicarEstadoClienteEnFormulario('R');
        }

        function actualizarUiRegularizarCliente() {
            var puedeRegularizar = puedeRegularizarClienteSegunReglas();

            $botonesRegularizarCliente().each(function () {
                var $el = $(this);
                if (puedeRegularizar) {
                    $el.removeClass('d-none').css('display', 'inline-block');
                } else {
                    $el.hide();
                }
            });

            var $btnModal = $('#btn-regularizar-arca-modal');
            if ($btnModal.length) {
                if ($cfgClienteArcaValidacion().length && puedeRegularizar) {
                    $btnModal.removeClass('d-none').show();
                } else {
                    $btnModal.addClass('d-none');
                }
            }
        }

        window.marcarPadronArcaClienteConProblemas = function (conProblemas) {
            window.clientePadronArcaConProblemas = !!conProblemas;
            actualizarUiRegularizarCliente();
        };
        window.marcarPadronArcaClienteConProblemas = window.marcarPadronArcaClienteConProblemas;

        window.aplicarEstadoClienteEnFormulario = aplicarEstadoClienteEnFormulario;
        window.regularizarClienteEnFormulario = regularizarClienteEnFormulario;
        window.actualizarUiRegularizarCliente = actualizarUiRegularizarCliente;

        $('#condicioniva_id').on('change.regularizarCliente', function () {
            actualizarUiRegularizarCliente();
        });

        $('#btn-regularizar-cliente, #btn-regularizar-arca, #btn-regularizar-arca-modal, #btn-regularizar-suspension').on('click', function (e) {
            e.preventDefault();
            regularizarClienteEnFormulario();
            $('#suspensionModal').modal('hide');
            $('#arca-impuestos-validacion-modal').modal('hide');
        });

        aplicarEstadoClienteEnFormulario(String($("#estado").val() || '0'));

        $('#tabs-cliente a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
            var target = $(e.target).attr('href');

            if (target === '#tab-lugares-entrega') {
                activaEventoEntrega();
                if (typeof actualizaRenglones === 'function') {
                    actualizaRenglones();
                }
            }

            if (target === '#tab-leyendas' || target === '#tab-seguimiento') {
                $("#leyenda").focus();
            }

            if (target === '#tab-articulos-suspendidos') {
                $('#articulo-suspendido-table').find('tr').last().find('.codigoarticulo').focus();
            }

            if (target === '#tab-cm05') {
                $('#cm05-table').find('tr').last().find('.codigoprovincia').focus();
            }

            if (target === '#tab-exclusion-percepcion') {
                $('#exclusion-percepcion-table').find('tr').last().find('.tipoexclusion').focus();
            }
        });
	                     
        muestraEmiteNotaDeCredito();

        $(document)
            .off('click.emiteNcCliente', '#botonemitenc')
            .on('click.emiteNcCliente', '#botonemitenc', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                if ($btn.data('emiteNcBusy')) {
                    return;
                }
                var cliente_id = parseInt($('#cliente_id').val() || $('#form-general').attr('data-cliente-id') || '0', 10) || 0;
                if (cliente_id <= 0) {
                    alert('No se pudo determinar el cliente para cambiar Emite NC.');
                    return;
                }
                var url = carpetaBase + '/ventas/cliente/emitenc/' + cliente_id;
                $btn.data('emiteNcBusy', 1).prop('disabled', true);
                $.getJSON(url)
                    .done(function (resp) {
                        var valor = (resp && resp.emitenotadecredito)
                            ? String(resp.emitenotadecredito)
                            : '';
                        var emite = valor.toLowerCase() === 'emite nota de credito';
                        $btn.removeClass('btn-danger btn-success');
                        $('#iconoemitenc').removeClass('fa-times fa-check');
                        if (emite) {
                            $btn.addClass('btn-success');
                            $('#iconoemitenc').addClass('fa-check');
                            $('#emitenotadecredito').val('Emite Nota de Credito');
                        } else {
                            $btn.addClass('btn-danger');
                            $('#iconoemitenc').addClass('fa-times');
                            $('#emitenotadecredito').val('No Emite Nota de Credito');
                        }
                        if (resp && resp.aviso) {
                            alert(String(resp.aviso));
                        }
                    })
                    .fail(function (xhr) {
                        var msg = 'No se pudo cambiar Emite NC.';
                        if (xhr && xhr.status === 403) {
                            msg = 'No tenés permiso para modificar Emite NC en clientes.';
                        } else if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                            msg = String(xhr.responseJSON.message);
                        } else if (xhr && xhr.responseText && String(xhr.responseText).indexOf('<') < 0) {
                            msg = String(xhr.responseText).substring(0, 300);
                        } else if (xhr && xhr.status === 500) {
                            msg = 'Error del servidor al actualizar Emite NC. Si el botón no cambió, reintentá en unos segundos.';
                        } else if (xhr && xhr.status) {
                            msg += ' (HTTP ' + xhr.status + ')';
                        }
                        alert(msg);
                    })
                    .always(function () {
                        $btn.data('emiteNcBusy', 0).prop('disabled', false);
                    });
            });
	                     
        activa_eventos(true);        

        $('#nombre').on('input', function() {
            filtraCaracteresEspeciales(this);
        });

        // Controla apertura modal de suspensión / cambio de estado
        $('#suspensionModal').on('show.bs.modal', function () {
            var modal = $(this);
            var nombre = $("#nombre").val();
            var estado = String($("#estado").val() || '0');
            var tiposuspension_id = $('#tiposuspension_id').val() || '';

            var tituloModal = estado === 'R'
                ? ('Estado del cliente ' + nombre + ' (Regularizado)')
                : ('Suspensión del cliente ' + nombre);
            modal.find('.modal-title').text(tituloModal);
            $('#modaltiposuspension_id').val(tiposuspension_id);

            var $btnActivar = $('#btn-activar-suspension');
            if ($btnActivar.length) {
                if (estado === 'R') {
                    $btnActivar.show();
                } else {
                    $btnActivar.hide();
                }
            }
        });

        $('#btn-activar-suspension').on('click', function () {
            aplicarEstadoClienteEnFormulario('0');
            $('#suspensionModal').modal('hide');
        });

        // Acepta modal de suspension de cliente
        $('#aceptasuspensionModal').on('click', function () {
            var tiposuspension_id = $('#modaltiposuspension_id').val();

            // Pasa tipo de suspension al form
            $('#tiposuspension_id').val(tiposuspension_id);

            aplicarEstadoClienteEnFormulario('1');
            muestraTipoSuspension();

            $('#suspensionModal').modal('hide');
        });

		var condicioniva_id = $("#condicioniva_id").val();
        completarLetra(condicioniva_id);

        if ($('#tipodocumento_id option:selected').text().trim() === 'CUIT') {
            var $nroDoc = $('#numerodocumento');
            if ($nroDoc.val() && typeof formatarCUIT === 'function') {
                formatarCUIT($nroDoc[0]);
            }
        }

        // Muestra tipo de suspension
        muestraTipoSuspension();
        
        $('#agrega_renglon').on('click', function (event) {
            event.preventDefault();
            if (typeof agregaRenglonEntrega === 'function') {
                agregaRenglonEntrega();
            }
        });
        $(document).on('click', '#tab-lugares-entrega .eliminar', function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (typeof borraRenglonEntrega === 'function') {
                borraRenglonEntrega($(this));
            }
        });
        $('#agrega_renglon_archivo').on('click', agregaRenglonArchivo);
        $(document).on('click', '.eliminararchivo', borraRenglonArchivo);
        $(document).on('click', '.eliminar-archivo-cliente', borraTarjetaArchivoCliente);
        $('#agrega_renglon_seguimiento').on('click', agregaRenglonSeguimiento);
        $(document).on('click', '.eliminar_seguimiento', borraRenglonSeguimiento);
        $('#agrega_renglon_articulo_suspendido').on('click', agregaRenglonArticuloSuspendido);
        $(document).on('click', '.eliminar_articulo_suspendido', borraRenglonArticuloSuspendido);        
        $('#agrega_renglon_cm05').on('click', agregaRenglonCm05);
        $(document).on('click', '.eliminar_cm05', borraRenglonCm05);
        $(document).on('blur', '#cm05-table .coeficiente', formatearCoeficienteCm05Input);
        aplicarFormatoCoeficientesCm05();
        $('#form-general').on('submit', aplicarFormatoCoeficientesCm05);
        $('#agrega_renglon_exclusion_percepcion').on('click', agregaRenglonExclusionPercepcion);
        $(document).on('click', '.eliminar_exclusion_percepcion', borraRenglonExclusionPercepcion);
        $(document).on('change', '#exclusion-percepcion-table .tipoexclusion', function () {
            aplicarTipoExclusionFila($(this).closest('tr'));
        });
        $(document).on('blur', '#exclusion-percepcion-table .porcentajeexclusion', formatearPorcentajeExclusionInput);
        $('#exclusion-percepcion-table tbody tr').each(function () {
            aplicarTipoExclusionFila($(this));
        });
        aplicarFormatoPorcentajesExclusion();
        $('#form-general').on('submit', aplicarFormatoPorcentajesExclusion);
    });

	function activa_eventos(flInicio)
	{
		// Si esta agregando items desactiva los eventos
		if (!flInicio)
		{
		}

		// Activa eventos de consulta
		activa_eventos_consultaarticulo();
        activa_eventos_consultalocalidad();
        activa_eventos_consultaprovincia();
        activa_eventos_consultazonavta();
        activa_eventos_consultavendedor();
        activa_eventos_consultacobrador();
        activa_eventos_consultadistribuidor();
        activa_eventos_consultalistaprecio();
        activa_eventos_consulta_cuentacontable();
        activa_eventos_consultatransporte();
    }

    function muestraEmiteNotaDeCredito()
    {
        let emiteNotaDeCredito = $("#emitenotadecredito").val();

        $('#botonemitenc').removeClass('btn-danger'); 
        $('#iconoemitenc').removeClass('fa-times'); 
        $('#botonemitenc').removeClass('btn-success'); 
        $('#iconoemitenc').removeClass('fa-check');

        if (emiteNotaDeCredito == 'Emite Nota de Credito')
        {
            $('#botonemitenc').addClass('btn-success'); 
            $('#iconoemitenc').addClass('fa-check'); 
        }
        else
        {
            $('#botonemitenc').addClass('btn-danger'); 
            $('#iconoemitenc').addClass('fa-times');
        }
    }

    function muestraTipoSuspension()
    {
        var estadoCli = ($('#estado').val() || '').toString().toUpperCase();
        if (estadoCli === 'R') {
            $('#tiposuspension_id').val('');
            $('#nombretiposuspension').text('');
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

    function agregaRenglon(){
    	event.preventDefault();
        if (typeof agregaRenglonEntrega === 'function') {
            agregaRenglonEntrega();
        }
    }

    function borraRenglon() {
    	event.preventDefault();
        if (typeof borraRenglonEntrega === 'function') {
            borraRenglonEntrega($(this));
        }
    }

    function agregaRenglonArchivo(event){
    	event.preventDefault();
    	var renglon = $('#template-renglon-archivo').html();

    	$("#tbody-tabla-archivo").append(renglon);
        activa_eventos(false);
    }

    function borraRenglonArchivo(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
    }

    function borraTarjetaArchivoCliente(event) {
        event.preventDefault();
        var $wrap = $(this).closest('.cliente-archivo-item');
        if ($wrap.length) {
            $wrap.remove();
            return;
        }
        $(this).closest('.col-md-6').remove();
    }

    function actualizaArchivo(elem) {
	  	var fn = $(elem).val();
		var filename = fn.match(/[^\\/]*$/)[0]; // remove C:\fakename

		$(elem).parents("tr").find(".nombresanteriores").val(filename);
	}

   function agregaRenglonSeguimiento(){
    	event.preventDefault();
    	var renglon = $('#template-renglon-seguimiento').html();

    	$("#tbody-tabla-seguimiento").append(renglon);
        activa_eventos(false);
    }

    function borraRenglonSeguimiento(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
    }

    function actualizaSeguimiento(elem) {
    	var item = 1;

    	$("#tbody-tabla-seguimiento .iiseguimiento").each(function() {
    		$(this).val(item++);
    	});
	}

   function agregaRenglonArticuloSuspendido(event){
    	event.preventDefault();
    	var renglon = $('#template-renglon-articulo-suspendido').html();

    	$("#tbody-tabla-articulo-suspendido").append(renglon);
        activa_eventos(false);

        $('#articulo-suspendido-table').find('tr').last().find('.codigoarticulo').focus();
    }

    function borraRenglonArticuloSuspendido(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
    }

    function actualizaArticuloSuspendido(elem) {
    	var item = 1;

    	$("#tbody-tabla-articulo-suspendido .iiarticulo-suspendido").each(function() {
    		$(this).val(item++);
    	});
	}    

    function formatearCoeficienteCm05(valor) {
        if (valor === '' || valor === null || typeof valor === 'undefined') {
            return '';
        }

        var texto = String(valor).trim().replace(',', '.');
        if (texto === '') {
            return '';
        }

        var num = parseFloat(texto);
        if (isNaN(num)) {
            return valor;
        }

        if (num < 0) {
            num = 0;
        } else if (num > 100) {
            num = 100;
        }

        return num.toFixed(4);
    }

    function formatearCoeficienteCm05Input() {
        var formateado = formatearCoeficienteCm05($(this).val());
        if (formateado !== '') {
            $(this).val(formateado);
        }
    }

    function aplicarFormatoCoeficientesCm05() {
        $('#cm05-table .coeficiente').each(function() {
            var formateado = formatearCoeficienteCm05($(this).val());
            if (formateado !== '') {
                $(this).val(formateado);
            }
        });
    }

    function agregaRenglonCm05(){
    	event.preventDefault();
    	var renglon = $('#template-renglon-cm05').html();

    	$("#tbody-tabla-cm05").append(renglon);
        activa_eventos(false);

        $('#cm05-table').find('tr').last().find('.codigoprovincia').focus();
    }

    function borraRenglonCm05(event) {
    	event.preventDefault();
    	$(this).parents('tr').remove();
    }

    function actualizaCm05(elem) {
    	var item = 1;

    	$("#tbody-tabla-cm05 .iicm05").each(function() {
    		$(this).val(item++);
    	});
	}

    function formatearPorcentajeExclusion(valor) {
        if (valor === undefined || valor === null) {
            return '';
        }
        var texto = String(valor).trim().replace(',', '.');
        if (texto === '') {
            return '';
        }
        var num = parseFloat(texto);
        if (isNaN(num)) {
            return valor;
        }
        if (num < 0) {
            num = 0;
        } else if (num > 100) {
            num = 100;
        }
        return num.toFixed(4);
    }

    function formatearPorcentajeExclusionInput() {
        var formateado = formatearPorcentajeExclusion($(this).val());
        if (formateado !== '') {
            $(this).val(formateado);
        }
    }

    function aplicarFormatoPorcentajesExclusion() {
        $('#exclusion-percepcion-table .porcentajeexclusion').each(function () {
            var formateado = formatearPorcentajeExclusion($(this).val());
            if (formateado !== '') {
                $(this).val(formateado);
            }
        });
    }

    function aplicarTipoExclusionFila($fila) {
        if (!$fila || !$fila.length) {
            return;
        }
        var tipo = ($fila.find('.tipoexclusion').val() || '').toUpperCase();
        var esIva = tipo === 'IVA';
        var $codigo = $fila.find('.codigoprovincia');
        var $nombre = $fila.find('.nombreprovincia');
        var $id = $fila.find('.provincia_id');
        var $idPrevia = $fila.find('.provincia_id_previa');
        var $codigoPrevio = $fila.find('.codigo_previo_provincia');
        var $lupa = $fila.find('.consultaprovincia');
        $codigo.prop('readonly', esIva);
        $lupa.prop('disabled', esIva);
        if (esIva) {
            $id.val('');
            $idPrevia.val('');
            $codigo.val('');
            $codigoPrevio.val('');
            $nombre.val('');
        }
    }

    function agregaRenglonExclusionPercepcion() {
        event.preventDefault();
        var renglon = $('#template-renglon-exclusion-percepcion').html();
        $("#tbody-tabla-exclusion-percepcion").append(renglon);
        activa_eventos(false);
        var $fila = $('#exclusion-percepcion-table').find('tr').last();
        aplicarTipoExclusionFila($fila);
        $fila.find('.tipoexclusion').focus();
    }

    function borraRenglonExclusionPercepcion(event) {
        event.preventDefault();
        $(this).parents('tr').remove();
    }

    function csrfCliente() {
        return $('meta[name="csrf-token"]').attr('content') || '';
    }

    function mostrarErrorRecodificar(mensaje) {
        var $error = $('#recodificar-error');
        if (!mensaje) {
            $error.addClass('d-none').text('');
            return;
        }
        $error.removeClass('d-none').text(mensaje);
    }

    function alternarModoRecodificar() {
        var manual = $('#recodificar-modo').val() === 'manual';
        $('#recodificar-bloque-secuencia').toggleClass('d-none', manual);
        $('#recodificar-bloque-manual').toggleClass('d-none', !manual);
    }

    $(document)
        .off('click.recodificarCliente', '#btn-recodificar-cliente')
        .on('click.recodificarCliente', '#btn-recodificar-cliente', function (e) {
            e.preventDefault();
            mostrarErrorRecodificar('');
            $('#recodificar-codigo-actual').text($('#codigo').val() || '');
            $('#recodificar-modo').val('secuencia');
            $('#recodificar-codigo-manual').val('');
            alternarModoRecodificar();
            $('#modal-recodificar-cliente').modal('show');
        });

    $(document)
        .off('change.recodificarCliente', '#recodificar-modo')
        .on('change.recodificarCliente', '#recodificar-modo', alternarModoRecodificar);

    $(document)
        .off('click.recodificarCliente', '#btn-confirmar-recodificar-cliente')
        .on('click.recodificarCliente', '#btn-confirmar-recodificar-cliente', function (e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.data('busy')) {
                return;
            }
            var clienteId = parseInt($('#form-general').attr('data-cliente-id') || '0', 10) || 0;
            if (clienteId <= 0) {
                mostrarErrorRecodificar('No se pudo determinar el cliente.');
                return;
            }
            var modo = $('#recodificar-modo').val() || 'secuencia';
            var payload = {
                modo: modo,
                secuencia_codigo: $('#recodificar-secuencia').val() || '',
                codigo: ($('#recodificar-codigo-manual').val() || '').toString().trim()
            };
            if (modo === 'manual' && payload.codigo === '') {
                mostrarErrorRecodificar('Indique el código nuevo.');
                return;
            }
            $btn.data('busy', 1).prop('disabled', true);
            mostrarErrorRecodificar('');
            $.ajax({
                url: carpetaBase + '/ventas/cliente/' + clienteId + '/recodificar',
                method: 'POST',
                data: payload,
                headers: { 'X-CSRF-TOKEN': csrfCliente() }
            }).done(function (resp) {
                if (!resp || !resp.ok) {
                    mostrarErrorRecodificar((resp && resp.mensaje) ? String(resp.mensaje) : 'No se pudo recodificar.');
                    return;
                }
                $('#codigo').val(resp.codigo);
                $('#modal-recodificar-cliente').modal('hide');
                window.location.reload();
            }).fail(function (xhr) {
                var msg = 'No se pudo recodificar.';
                if (xhr && xhr.responseJSON && xhr.responseJSON.mensaje) {
                    msg = String(xhr.responseJSON.mensaje);
                } else if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                    msg = String(xhr.responseJSON.message);
                } else if (xhr && xhr.status === 403) {
                    msg = 'No tiene permiso para recodificar el cliente.';
                }
                mostrarErrorRecodificar(msg);
            }).always(function () {
                $btn.data('busy', 0).prop('disabled', false);
            });
        });    
