var ptrTransporteContext;

function buscar_datos_transporte(consulta) {
    $.ajax({
        url: carpetaBase+'/ventas/transporte/consultatransporte',
        type: 'POST',
        dataType: 'HTML',
	    headers: {
        	'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    	},
        data: {
            consulta: consulta,
        },
    })
    .done (function(respuesta) {
		const resp = respuesta.replace(/\\/g, '');
        $("#datostransporte").html("");
        $("#datostransporte").html(resp);
    })
    .fail (function() {
        console.log("error");
    });
}

function aplicarTransporteEnContexto($ctx, data) {
    if ($ctx && $ctx.length) {
        $ctx.find('.transporte_id').first().val(data.id);
        $ctx.find('.codigotransporte').first().val(data.codigo);
        $ctx.find('.nombretransporte').first().val(data.nombre);
        if ($ctx.find('#transporte_id').length && typeof window.actualizarAvisoDepositoFacturacion === 'function') {
            window.actualizarAvisoDepositoFacturacion(data.id, { sincronizarCampo: true });
        }
        return;
    }

    $('#transporte_id').val(data.id);
    $('#codigotransporte').val(data.codigo);
    $('#nombretransporte').val(data.nombre);
    if (typeof window.actualizarAvisoDepositoFacturacion === 'function') {
        window.actualizarAvisoDepositoFacturacion(data.id, { sincronizarCampo: true });
    }
}

function limpiarTransporteEnContexto($ctx) {
    if ($ctx && $ctx.length) {
        $ctx.find('.transporte_id').first().val('');
        $ctx.find('.codigotransporte').first().val('');
        $ctx.find('.nombretransporte').first().val('');
        if ($ctx.find('#transporte_id').length && typeof window.actualizarAvisoDepositoFacturacion === 'function') {
            window.actualizarAvisoDepositoFacturacion(0, { sincronizarCampo: true });
        }
        return;
    }

    $('#transporte_id').val('');
    $('#codigotransporte').val('');
    $('#nombretransporte').val('');
    if (typeof window.actualizarAvisoDepositoFacturacion === 'function') {
        window.actualizarAvisoDepositoFacturacion(0, { sincronizarCampo: true });
    }
}

function opcionesFocusTrasEnterTransporte($ctx) {
    var opts = {};
    if ($ctx && $ctx.length && $ctx.closest('#tab-lugares-entrega, #cuotas-table').length) {
        return opts;
    }
    // COT guía Ferli: después del expreso va el CUIT del chofer.
    if ($('#card-cot-guia').length && $('#cuit_chofer').length) {
        opts.focusSiguiente = '#cuit_chofer';
        return opts;
    }
    if ($('#codigozonavta').length) {
        opts.focusSiguiente = '#codigozonavta';
    } else if (window.FL_FACTURA_LAYOUT_PEDIDO || ($('#formgeneral').attr('data-factura-proceso') === 'factura' && $('#itemspedido-table').length)) {
        // Factura: seguir remito → condición → depósito; recién el último salta al artículo.
        var $codigo = ($ctx && $ctx.length) ? $ctx.find('.codigotransporte').first() : $('#codigotransporte');
        opts.focusSiguienteDesde = $codigo.get(0) || null;
    }
    return opts;
}

function camposEnfocablesFormularioFactura() {
    var root = document.getElementById('formgeneral');
    if (!root) {
        return [];
    }
    var nodos = root.querySelectorAll(
        'input:not([type="hidden"]):not([readonly]):not([disabled]), select:not([disabled])'
    );
    return Array.prototype.filter.call(nodos, function (el) {
        if (!el || el.tagName === 'TEXTAREA') {
            return false;
        }
        return el.offsetParent !== null;
    });
}

function enfocarSiguienteCampoTrasTransporte(desdeEl) {
    var campos = camposEnfocablesFormularioFactura();
    var idx = desdeEl ? campos.indexOf(desdeEl) : -1;
    var next = (idx >= 0 && idx < campos.length - 1) ? campos[idx + 1] : null;
    if (next) {
        try {
            next.focus();
        } catch (e) {
            return;
        }
        if (typeof next.select === 'function' && (next.type === 'text' || next.type === '' || next.type === 'number' || next.type === 'date')) {
            next.select();
        }
        return;
    }
    if (typeof window.enfocarPrimerCampoItemsFactura === 'function') {
        window.enfocarPrimerCampoItemsFactura();
    }
}

function enfocarTrasValidarTransporte(opciones) {
    opciones = opciones || {};
    if (opciones.focusSiguienteDesde) {
        setTimeout(function () {
            enfocarSiguienteCampoTrasTransporte(opciones.focusSiguienteDesde);
        }, 0);
        return;
    }
    if (opciones.focusPrimerArticuloFactura && typeof window.enfocarPrimerCampoItemsFactura === 'function') {
        setTimeout(function () {
            window.enfocarPrimerCampoItemsFactura();
        }, 0);
        return;
    }
    if (!opciones.focusSiguiente) {
        return;
    }
    var $next = $(opciones.focusSiguiente);
    if ($next.length) {
        setTimeout(function () {
            $next.trigger('focus');
            if ($next[0] && typeof $next[0].select === 'function') {
                $next[0].select();
            }
        }, 0);
    }
}

function resolverPorCodigoTransporte(codigo, $ctx, opciones) {
    opciones = opciones || {};
    var cod = $.trim(codigo);
    var $codigoInput = ($ctx && $ctx.length)
        ? $ctx.find('.codigotransporte').first()
        : $('#codigotransporte');
    var focusSiguiente = function () {
        enfocarTrasValidarTransporte(opciones);
    };
    var quedarEnCodigo = function () {
        if ($codigoInput.length) {
            setTimeout(function () {
                $codigoInput.trigger('focus');
                if ($codigoInput[0] && typeof $codigoInput[0].select === 'function') {
                    $codigoInput[0].select();
                }
            }, 0);
        }
    };

    if (cod === '') {
        limpiarTransporteEnContexto($ctx);
        focusSiguiente();
        return;
    }

    var urlRes = carpetaBase + '/ventas/leertransporte/' + encodeURIComponent(cod);
    $.get(urlRes, function(data) {
        if (data && data.id) {
            aplicarTransporteEnContexto($ctx, data);
            if ($ctx && $ctx.length && $ctx.closest('#asignarKilosRemitoModal').length) {
                $('#asigna_kilos_porcentaje').trigger('focus');
                return;
            }
            focusSiguiente();
        } else {
            limpiarTransporteEnContexto($ctx);
            quedarEnCodigo();
        }
    }).fail(function() {
        limpiarTransporteEnContexto($ctx);
        quedarEnCodigo();
    });
}

function abrirModalConsultaTransporteDesdeInput($input) {
    ptrTransporteContext = $input.closest('.tm-transporte-campo');
    if (!ptrTransporteContext.length) {
        ptrTransporteContext = null;
    }
    $('#consultatransporteModal').modal('show');
    buscar_datos_transporte('');
}

function esTeclaF1Transporte(e) {
    return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112);
}

function modalConsultaTransporteAbierto() {
    var m = document.getElementById('consultatransporteModal');
    return !!(m && (m.classList.contains('show') || m.classList.contains('in')));
}

/** Eleva z-index / backdrop cuando la consulta se abre sobre otro modal (ej. Asignar kilos). */
function apilarModalConsultaTransporteSiAnidado() {
    var visibles = document.querySelectorAll('.modal.show, .modal.in').length;
    if (visibles < 2) {
        return;
    }
    var $m = $('#consultatransporteModal');
    var zHijo = 1040 + (10 * visibles);
    $m.data('transporteModalApilado', true);
    $m.css('z-index', zHijo);
    setTimeout(function () {
        $('.modal-backdrop').last().css('z-index', zHijo - 1);
    }, 0);
}

function desapilarModalConsultaTransporteSiAnidado() {
    var $m = $('#consultatransporteModal');
    if (!$m.data('transporteModalApilado')) {
        return;
    }
    $m.removeData('transporteModalApilado');
    $m.css('z-index', '');
    if (document.querySelectorAll('.modal.show, .modal.in').length > 0) {
        $('body').addClass('modal-open');
    }
}

function contextoTransporteEnAsignaKilos() {
    return !!(ptrTransporteContext && ptrTransporteContext.length
        && ptrTransporteContext.closest('#asignarKilosRemitoModal').length);
}

function manejarF1CodigoTransporteCapture(e) {
    if (!esTeclaF1Transporte(e)) {
        return;
    }
    var target = e.target;
    if (!target || !target.classList || !target.classList.contains('codigotransporte')) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    if (modalConsultaTransporteAbierto()) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    abrirModalConsultaTransporteDesdeInput($(target));
}

function manejarEnterCodigoTransporteCapture(e) {
    if (!(e && (e.key === 'Enter' || e.which === 13 || e.keyCode === 13))) {
        return;
    }
    var target = e.target;
    if (!target || !target.classList || !target.classList.contains('codigotransporte')) {
        return;
    }
    if (target.readOnly || target.disabled) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    var $input = $(target);
    var $ctx = $input.closest('.tm-transporte-campo');
    resolverPorCodigoTransporte($input.val(), $ctx.length ? $ctx : null, opcionesFocusTrasEnterTransporte($ctx));
}

if (!window.__transporteF1CaptureActivo) {
    document.addEventListener('keydown', manejarF1CodigoTransporteCapture, true);
    document.addEventListener('keydown', manejarEnterCodigoTransporteCapture, true);
    window.__transporteF1CaptureActivo = true;
}

$('input').keydown(function (e) {
    if (e.which !== 13 && e.key !== 'Enter') {
        return;
    }
    // Dejar pasar Enter en códigos / campos que validan por su propio handler.
    // Sin esto, return false corta el bubbling y los handlers en document no corren
    // (ej. CUIT chofer / dominio / grilla en COT guía).
    if ($(this).is([
        '.codigotransporte',
        '.codigodeposito',
        '#consultadeposito',
        '.codigoreparto',
        '#filtro_reparto',
        '.codigozonavta',
        '#cuit_chofer',
        '.input-cuit-chofer-guia',
        '#dominio',
        '#numero_guia',
        '#fecha',
        '.linea-factura-codigo',
        '.linea-bultos',
        '.linea-cantidad',
        '.linea-valor',
    ].join(', '))) {
        return;
    }
    e.preventDefault();
    return false;
});

var consultaTransporteUx = null;

function activa_eventos_consultatransporte()
{
    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        consultaTransporteUx = window.ConsultaModalUx.activar({
            ns: 'transporte',
            modalSelector: '#consultatransporteModal',
            buscadorSelector: '#consultatransporte',
            tbodySelector: '#datostransporte',
            eligeSelector: '.eligeconsultatransporte',
            aceptaSelector: '#aceptaconsultatransporteModal',
            buscar: buscar_datos_transporte,
            liveSearch: true,
            onShown: function (api) {
                apilarModalConsultaTransporteSiAnidado();
                api.enfocarBuscador();
            },
        });
    }

    $(document).off('click.transporte', '.consultatransporte').on('click.transporte', '.consultatransporte', function (event) {
        event.preventDefault();
        ptrTransporteContext = $(this).closest('.tm-transporte-campo');
        if (!ptrTransporteContext.length) {
            ptrTransporteContext = null;
        }
        $("#consultatransporteModal").modal('show');
        buscar_datos_transporte('');
    });

    $('#consultatransporteModal').off('hidden.bs.modal.transporteStack').on('hidden.bs.modal.transporteStack', function () {
        desapilarModalConsultaTransporteSiAnidado();
        if (contextoTransporteEnAsignaKilos()) {
            setTimeout(function () {
                $('#asigna_kilos_porcentaje').trigger('focus');
            }, 50);
        }
    });

    $(document).off('click.eligeconsultatransporte').on('click.eligeconsultatransporte', '.eligeconsultatransporte', function () {
        let $tr = $(this).parents("tr");
        let data = {
            id: $.trim($tr.find(".id").html()),
            nombre: $.trim($tr.find(".nombre").html()),
            codigo: $.trim($tr.find(".codigo").html()),
        };

        aplicarTransporteEnContexto(ptrTransporteContext, data);

        var enAsignaKilos = contextoTransporteEnAsignaKilos();
        $('#consultatransporteModal').modal('hide');
        if (enAsignaKilos) {
            setTimeout(function () {
                $('#asigna_kilos_porcentaje').trigger('focus');
            }, 50);
        }
        // No enfocar #fechaentrega tras elegir reparto (evita cambio accidental de fecha).
    });

    $(document).off('keydown.transporteF1Enter', '.codigotransporte').on('keydown.transporteF1Enter', '.codigotransporte', function (e) {
        if (esTeclaF1Transporte(e)) {
            if (modalConsultaTransporteAbierto()) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            abrirModalConsultaTransporteDesdeInput($(this));
            return;
        }
        if (e.which !== 13 && e.key !== 'Enter') {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        var $ctx = $(this).closest('.tm-transporte-campo');
        resolverPorCodigoTransporte($(this).val(), $ctx.length ? $ctx : null, opcionesFocusTrasEnterTransporte($ctx));
    });

    $(document).off('change.transporte blur.transporte', '.codigotransporte')
        .on('change.transporte blur.transporte', '.codigotransporte', function (event) {
            if (event.type === 'blur' && !$(this).closest('.tm-transporte-campo').length && this.id !== 'codigotransporte') {
                return;
            }

            event.preventDefault();
            var $ctx = $(this).closest('.tm-transporte-campo');
            resolverPorCodigoTransporte($(this).val(), $ctx.length ? $ctx : null);
        });

    // Consulta de transportes
    $('.consultadesdetransporte').off('click.transporteDesde').on('click.transporteDesde', function (event) {
        ptrTransporteContext = null;
        $("#consultatransporteModal").modal('show');
    });

    $('#codigodesdetransporte').off('change.transporteDesde').on('change.transporteDesde', function (event) {
        event.preventDefault();

        let codigotransporte = $("#codigodesdetransporte").val();
        let url_res = carpetaBase+'/ventas/leertransporte/'+codigotransporte;

        $.get(url_res, function(data){
            if (data)
            {
                $("#desdetransporte_id").val(data.id);
                $("#nombredesdetransporte").val(data.nombre);
                $("#codigodesdetransporte").val(data.codigo);
            }
        });
    });    

    // Consulta de transportes
    $('.consultahastatransporte').off('click.transporteHasta').on('click.transporteHasta', function (event) {
        ptrTransporteContext = null;
        $("#consultatransporteModal").modal('show');
    });

    $('#codigohastatransporte').off('change.transporteHasta').on('change.transporteHasta', function (event) {
        event.preventDefault();

        let codigotransporte = $("#codigohastatransporte").val();
        let url_res = carpetaBase+'/ventas/leertransporte/'+codigotransporte;

        $.get(url_res, function(data){
            if (data)
            {
                $("#hastatransporte_id").val(data.id);
                $("#nombrehastatransporte").val(data.nombre);
                $("#codigohastatransporte").val(data.codigo);
            }
        });
    });        
}



