(function () {
    'use strict';

    var carpetaBase = typeof window.carpetaBase !== 'undefined' ? window.carpetaBase : '';
    var itemsActuales = [];
    var depositoCabeceraId = parseInt(window.recepcionProveedorDepositoCabeceraId, 10) || 0;
    var depositoCabeceraEmpresaId = parseInt(window.recepcionProveedorDepositoCabeceraEmpresaId, 10) || 0;
    var depositoCabeceraTipo = window.recepcionProveedorDepositoCabeceraTipo || '';
    var depositoCabeceraEmpresaNombre = window.recepcionProveedorDepositoCabeceraEmpresaNombre || '';
    var cargandoOc = false;
    var ultimoNumeroOcCargado = null;
    var centrocostoOcActivo = null;
    var COLSPAN_TABLA_ITEMS = 12;
    /** Tras traer remito Surmar: grilla solo con líneas del remito (resto OC oculto, sigue en el form). */
    var vistaSoloRemitoSurmar = false;

    function esModoDevolucion() {
        return !!window.recepcionProveedorModoDevolucion;
    }

    function esFormularioDevolucion($form) {
        $form = $form || $('#form-recepcion-proveedor');

        return $form.length && (esModoDevolucion() || String($form.find('[name="tipo"]').val() || '') === 'DEVOLUCION');
    }

    function urlConsultaOcRecepcion(ordencompraId) {
        var id = parseInt(ordencompraId, 10) || 0;
        if (id <= 0) {
            return '#';
        }

        return carpetaBase + '/compras/ordencompra/' + id + '/editar?origen=modal_consulta&vista=consulta';
    }

    function actualizarBotonConsultarOc() {
        if (!window.recepcionProveedorPuedeConsultarOc) {
            return;
        }
        var $btn = $('#btn-consultar-oc-recepcion');
        if (!$btn.length) {
            return;
        }
        var ocId = parseInt($('#ordencompra_id').val(), 10) || 0;
        if (ocId > 0) {
            $btn.attr('href', urlConsultaOcRecepcion(ocId)).removeClass('d-none');
        } else {
            $btn.attr('href', '#').addClass('d-none');
        }
    }

    window.recepcionProveedorActualizarBotonConsultarOc = actualizarBotonConsultarOc;

    function formatearPorcentajeDescuentoOc(valor) {
        var n = parseFloat(valor) || 0;
        if (n <= 0) {
            return '';
        }

        return n.toLocaleString('es-AR', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    function actualizarAvisoDescuentoOc(descuento) {
        var $aviso = $('#rp-aviso-descuento-oc');
        if (!$aviso.length) {
            return;
        }
        var pct = parseFloat(descuento) || 0;
        if (pct <= 0.000001) {
            $aviso.addClass('d-none');
            $('#rp-aviso-descuento-oc-texto').empty();

            return;
        }
        var texto = 'La orden de compra tiene un descuento general del '
            + '<strong>' + formatearPorcentajeDescuentoOc(pct) + '%</strong> '
            + 'aplicado neto en los precios unitarios de esta recepci\u00f3n '
            + '(coincide con factura y \u00faltima compra).';
        $('#rp-aviso-descuento-oc-texto').html(texto);
        $aviso.removeClass('d-none');
    }

    window.recepcionProveedorActualizarAvisoDescuentoOc = actualizarAvisoDescuentoOc;

    function colspanTablaItems() {
        var extraLote = window.recepcionProveedorGrabaLoteAnita ? 2 : 0;
        var extraPeso = window.recepcionProveedorPesoBulto ? 1 : 0;
        var extraTra = mostrarColumnaTra() ? 1 : 0;
        var base = (esModoDevolucion() ? 10 : COLSPAN_TABLA_ITEMS) + extraLote + extraPeso + extraTra;
        if ($('#tabla-items-recepcion th.ms-col-color-talle:visible').length > 0) {
            return base + 2;
        }
        return base;
    }

    function prepararItemsDevolucionEnEnvio() {
        itemsActuales.forEach(function (item, idx) {
            var cant = parseFloat(item.cantidad || 0) || 0;
            if (cant <= 0.000001) {
                item.accion_linea_oc = 'PENDIENTE';
                item.fl_cerrar_linea_oc = false;
                item.cantidad_rechazada = 0;
            } else {
                item.accion_linea_oc = 'RECIBIR';
            }
            sincronizarAccionEnItem(item);
            var accion = accionLineaItem(item);
            var $tr = $lineaPorIdx(idx);
            if ($tr.length) {
                $tr.find('.item-accion-linea-oc').val(accion);
                $tr.find('.item-fl-cerrar-linea-oc').val(accion === 'CERRAR' ? '1' : '0');
            }
        });
    }

    function validarItemsDevolucionAntesEnvio() {
        var errores = [];
        var lineasConCantidad = 0;

        itemsActuales.forEach(function (item, idx) {
            var cant = parseFloat(item.cantidad || 0) || 0;
            if (cant <= 0.000001) {
                return;
            }
            lineasConCantidad++;
            var max = parseFloat(
                item.cantidad_recepcionada_origen != null
                    ? item.cantidad_recepcionada_origen
                    : (item.cantidad_oc || 0)
            ) || 0;
            if (cant > max + 0.000001) {
                errores.push(
                    'Línea ' + (idx + 1) + ': cantidad a devolver (' + cant + ') supera lo disponible (' + max + ').'
                );
            }
        });

        if (lineasConCantidad === 0) {
            errores.unshift('Indique al menos una línea con cantidad a devolver.');
        }

        return errores;
    }
    var recepcionProveedorSubmitPendiente = null;

    function umCompraLinea(item) {
        var um = String((item && (item.ocr_unidad_compra || item.um_compra)) || '').trim();
        return um || 'bulto';
    }

    function umStockLinea(item) {
        var um = String((item && item.um_stock) || '').trim();
        return um || 'UN';
    }

    function formatearCantidadStock(n) {
        var s = (parseFloat(n) || 0).toFixed(6);
        return s.replace(/\.?0+$/, '') || '0';
    }

    function htmlCeldaConversion(item, cant, coef) {
        coef = coef > 0 ? coef : 1;
        var vacia = cantidadRecibidaVacia(cant);
        cant = parseFloat(cant) || 0;
        var umC = escHtml(umCompraLinea(item));
        var umS = escHtml(umStockLinea(item));
        var stock = vacia ? '' : formatearCantidadStock(cant * coef);
        var title = 'Cantidades en ' + umCompraLinea(item) + ' (remito). Al confirmar: stock = cantidad × '
            + coef + ' → ' + umStockLinea(item);
        var html = '<div class="celda-conversion-recepcion text-right" title="' + escHtml(title) + '">';
        html += '<span class="conv-compra d-block"><span class="conv-compra-um text-muted">' + umC + '</span> <strong class="conv-coef">×' + coef + '</strong></span>';
        html += '<span class="conv-stock d-block text-primary">→ <span class="conv-stock-um">' + umS + '</span> <span class="item-cant-stock">' + stock + '</span></span>';
        html += '</div>';
        return html;
    }

    function htmlInputCantidadConUm(claseInput, name, value, um, soloLectura) {
        var title = 'Unidad del remito: ' + um;
        var html = '<div class="input-group input-group-sm input-qty-um-recepcion" title="' + escHtml(title) + '">';
        html += '<input type="number" step="0.000001" min="0" class="form-control form-control-sm ' + claseInput + '" name="' + name + '" value="' + value + '" ' + (soloLectura ? 'readonly' : '') + '>';
        html += '<div class="input-group-append"><span class="input-group-text um-compra-suffix">' + escHtml(um) + '</span></div>';
        html += '</div>';
        return html;
    }

    function noPrecargarCantidadRecibida() {
        if (esModoDevolucion()) {
            return false;
        }
        // El Bierzo: tilde arriba de la grilla. Tildado = precargar pendiente (resto de empresas).
        var $chk = $('#rp_precargar_cantidades_oc');
        if ($chk.length) {
            return !$chk.prop('checked');
        }

        return !!window.recepcionProveedorNoPrecargarCantidad;
    }

    /** Pendiente OC sin contar este remito (pedido − ya ingresado en COM confirmadas). */
    function cantidadPendientePrecarga(item) {
        var oc = parseFloat(item && item.cantidad_oc ? item.cantidad_oc : 0) || 0;
        var ya = cantidadYaRecibidaOc(item);

        return Math.max(0, oc - ya);
    }

    /**
     * Ajusta cantidad recibida según el tilde Bierzo / parámetro de sistema.
     * Solo líneas de OC (no EXTRA). Usado al traer la OC y al cambiar el tilde.
     */
    function aplicarPoliticaCantidadPrecarga(lineas) {
        if (!lineas || !lineas.length) {
            return lineas;
        }
        var vaciar = noPrecargarCantidadRecibida();
        lineas.forEach(function (item) {
            if (!lineaEsDeOc(item)) {
                return;
            }
            if (vaciar) {
                item.cantidad = null;
                item.cantidad_stock = 0;
                return;
            }
            var pend = cantidadPendientePrecarga(item);
            item.cantidad = pend;
            item.cantidad_stock = pend * coefEfectivo(item);
        });

        return lineas;
    }

    function cantidadRecibidaVacia(valor) {
        if (!noPrecargarCantidadRecibida()) {
            return false;
        }
        if (valor === null || valor === undefined || valor === '') {
            return true;
        }
        var n = parseFloat(valor);

        return !isFinite(n) || Math.abs(n) < 0.0000001;
    }

    function textoInputCantidadRecibida(valor) {
        if (cantidadRecibidaVacia(valor)) {
            return '';
        }
        if (valor === null || valor === undefined || valor === '') {
            return 0;
        }

        return valor;
    }

    function leerCantidadInput(raw) {
        var s = raw === null || raw === undefined ? '' : String(raw).trim();
        if (s === '' || !isFinite(parseFloat(s))) {
            return noPrecargarCantidadRecibida() ? null : 0;
        }

        return parseFloat(s);
    }

    function cantidadTotalRecibida(item) {
        return (parseFloat(item.cantidad || 0) || 0) + (parseFloat(item.cantidad_rechazada || 0) || 0);
    }

    /** Cantidad ya recepcionada en COM confirmadas (no incluye este remito). */
    function cantidadYaRecibidaOc(item) {
        return parseFloat(item.cantidad_recibida || 0) || 0;
    }

    /** Acumulado OC: recepciones confirmadas + cantidad de este remito. */
    function cantidadTotalAcumuladaOc(item) {
        return cantidadYaRecibidaOc(item) + cantidadTotalRecibida(item);
    }

    function escHtml(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    function mostrarColumnaTra() {
        return !!window.recepcionProveedorMostrarTra && !esModoDevolucion();
    }

    function fmtNumeroTra(valor) {
        if (valor == null || valor === '') {
            return '';
        }
        var n = parseFloat(valor);
        if (isNaN(n)) {
            return escHtml(valor);
        }
        return n.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 4 });
    }

    function fmtFechaTra(valor) {
        var s = String(valor || '');
        var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1]) : escHtml(s);
    }

    function htmlDetalleTra(item) {
        var tras = item && item.tras ? item.tras : [];
        if (!tras.length) {
            return '<p class="small text-muted mb-0">No hay TRA confirmadas de este art&iacute;culo en el dep&oacute;sito de la COM hasta la siguiente recepci&oacute;n.</p>';
        }
        var html = '<table class="table table-sm table-bordered mb-0 bg-white rp-tra-tabla"><thead><tr>'
            + '<th>TRA</th><th>Fecha</th><th>Origen</th><th>Destino</th>'
            + '<th>SKU origen</th><th>UM</th><th class="text-right">Cant. orig.</th><th class="text-right">Costo orig.</th>'
            + '<th>SKU destino</th><th>UM dest.</th><th class="text-right">Cant. dest.</th><th class="text-right">Costo dest.</th>'
            + '<th class="text-right">Coef.</th><th>F&oacute;rmula</th></tr></thead><tbody>';
        tras.forEach(function (t) {
            var codigo = escHtml(t.codigo || ('#' + t.id));
            if (t.url_consulta) {
                codigo = '<a href="' + escHtml(t.url_consulta) + '" class="text-primary" target="_blank" rel="noopener">' + codigo + '</a>';
            }
            html += '<tr>'
                + '<td class="text-nowrap">' + codigo + '</td>'
                + '<td class="text-nowrap">' + fmtFechaTra(t.fecha) + '</td>'
                + '<td>' + escHtml(t.deposito_origen) + '</td>'
                + '<td>' + escHtml(t.deposito_destino) + '</td>'
                + '<td>' + escHtml(t.sku_origen) + '</td>'
                + '<td>' + escHtml(t.um_origen) + '</td>'
                + '<td class="text-right">' + fmtNumeroTra(t.cantidad_origen) + '</td>'
                + '<td class="text-right">' + fmtNumeroTra(t.precio_costo_origen) + '</td>'
                + '<td>' + escHtml(t.sku_destino) + '</td>'
                + '<td>' + escHtml(t.um_destino) + '</td>'
                + '<td class="text-right">' + fmtNumeroTra(t.cantidad_destino) + '</td>'
                + '<td class="text-right">' + fmtNumeroTra(t.precio_costo_destino) + '</td>'
                + '<td class="text-right">' + fmtNumeroTra(t.coeficienteconversion) + '</td>'
                + '<td>' + (t.fl_conversion_formula ? 'S&iacute;' : 'No') + '</td>'
                + '</tr>';
        });
        html += '</tbody></table>';
        return html;
    }

    function htmlCeldaTra(item, idx) {
        if (!mostrarColumnaTra()) {
            return '';
        }
        var nTra = parseInt(item.tra_cantidad || 0, 10) || 0;
        return '<td class="align-middle text-center col-tra">'
            + '<button type="button" class="btn btn-outline-secondary btn-xs rp-toggle-tra" data-idx="' + idx + '"'
            + ' aria-expanded="false" title="Ver TRA de este art&iacute;culo">'
            + '<i class="fa fa-plus-square-o"></i> ' + nTra + '</button></td>';
    }

    function empresaIdRecepcion() {
        return parseInt($('#empresa_id').val(), 10) || 0;
    }

    function puedeIntercompanyRecepcion() {
        return !!window.recepcionProveedorPuedeIntercompany;
    }

    function modoIntercompanyActivo() {
        return puedeIntercompanyRecepcion() && $('#rp_modo_intercompany').val() === '1';
    }

    function esTipoDepositoFormula(tipo) {
        var t = String(tipo || '').trim();
        return t === 'Formulas' || t === 'Fórmulas' || t === 'F' || t === '8';
    }

    function esDepositoCabeceraFormula() {
        if (!depositoCabeceraActivo()) {
            return false;
        }
        return esTipoDepositoFormula(depositoCabeceraTipo);
    }

    function lineaUsaConversionFormula(item) {
        return !!item.es_deposito_formula || (depositoCabeceraActivo() && esDepositoCabeceraFormula());
    }

    function aplicarMetadatosDepositoCabecera(data) {
        var $dep = $('#recepcion_deposito_id');
        if (!$dep.length) {
            return;
        }
        depositoCabeceraTipo = data && data.tipodeposito ? String(data.tipodeposito) : '';
        depositoCabeceraEmpresaId = parseInt(data && data.empresa_id, 10) || 0;
        depositoCabeceraEmpresaNombre = (data && data.empresa_nombre) ? String(data.empresa_nombre) : '';
        $dep.data('tipodeposito', depositoCabeceraTipo);
        $dep.data('empresa-id', depositoCabeceraEmpresaId || '');
        actualizarAvisoIntercompany();
    }

    function actualizarAvisoIntercompany() {
        var $aviso = $('#rp_aviso_intercompany');
        if (!$aviso.length) {
            return;
        }
        var empresaOc = empresaIdRecepcion();
        var esInter = depositoCabeceraActivo() > 0
            && depositoCabeceraEmpresaId > 0
            && empresaOc > 0
            && depositoCabeceraEmpresaId !== empresaOc;
        $aviso.toggleClass('d-none', !esInter);
        if (esInter) {
            $('#rp_aviso_intercompany_empresa').text(depositoCabeceraEmpresaNombre || 'otra empresa');
        }
    }

    function limpiarDepositoCabeceraRecepcion() {
        var $ctx = $('#tm_deposito_entrada');
        if ($ctx.length && typeof limpiarCamposDepositoEnFormulario === 'function') {
            limpiarCamposDepositoEnFormulario($ctx);
        }
        depositoCabeceraId = 0;
        depositoCabeceraEmpresaId = 0;
        depositoCabeceraTipo = '';
        aplicarMetadatosDepositoCabecera(null);
    }

    function depositoCabeceraValidoParaEmpresa(empresaId) {
        var depId = depositoCabeceraActivo();
        if (!depId || !empresaId) {
            return true;
        }
        if (modoIntercompanyActivo()) {
            return true;
        }
        if (depositoCabeceraEmpresaId > 0) {
            return depositoCabeceraEmpresaId === empresaId;
        }
        return true;
    }

    function sincronizarEmpresaDesdeOc(data) {
        var empresaNueva = parseInt(data.empresa_id, 10) || 0;
        var empresaAnterior = empresaIdRecepcion();
        if (data.empresa_nombre) {
            $('#empresa_nombre_oc').val(data.empresa_nombre).attr('title', data.empresa_nombre);
        } else if (empresaNueva <= 0) {
            $('#empresa_nombre_oc').val('').attr('title', '');
        }
        if (empresaNueva > 0) {
            window._omitirLimpiarDepositoAlCambiarEmpresa = true;
            $('#empresa_id').val(empresaNueva);
            window._omitirLimpiarDepositoAlCambiarEmpresa = false;
            window.recepcionProveedorEmpresaDesdeOc = true;
        } else {
            window.recepcionProveedorEmpresaDesdeOc = false;
        }
        if (empresaNueva > 0 && !depositoCabeceraValidoParaEmpresa(empresaNueva)) {
            limpiarDepositoCabeceraRecepcion();
        } else if (empresaNueva > 0 && empresaAnterior > 0 && empresaNueva !== empresaAnterior) {
            limpiarDepositoCabeceraRecepcion();
        }
    }

    function sincronizarImportacionDesdeOc(data) {
        var $panel = $('#rp-panel-importacion');
        if (!$panel.length) {
            return;
        }
        var tiene = !!(data && data.tiene_importacion);
        var id = data && data.importacion_id ? parseInt(data.importacion_id, 10) : 0;
        $('#rp_importacion_id').val(id || '');
        $('#rp_importacion_codigo').val((data && data.importacion_codigo) || '');
        $('#rp_importacion_estado').val((data && data.importacion_estado) || '');
        var incoterm = $.trim(((data && data.incoterm_abreviatura) || '') + ' ' + ((data && data.incoterm_nombre) || ''));
        $('#rp_incoterm').val(incoterm);
        $('#rp_numerodespacho').val((data && data.numerodespacho) || '');
        var $link = $('#rp_importacion_link');
        if (id > 0) {
            $link.attr('href', carpetaBase + '/compras/importacion/' + id + '/editar?origen=modal_consulta&vista=consulta')
                .removeClass('d-none');
        } else {
            $link.attr('href', '#').addClass('d-none');
        }
        if (tiene) {
            $panel.removeClass('d-none');
        } else {
            $panel.addClass('d-none');
        }
    }

    function depositoCabeceraActivo() {
        return parseInt($('#recepcion_deposito_id').val(), 10) || depositoCabeceraId || 0;
    }

    function coefEfectivo(item) {
        var coefProv = parseFloat(item.coeficiente_proveedor || item.coeficienteconversion || 1) || 1;
        var coefArt = parseFloat(item.coeficiente_articulo || 1) || 1;
        if (lineaUsaConversionFormula(item) && coefArt > 0) {
            return coefArt;
        }
        return coefProv;
    }

    function depositoLinea(item) {
        var cab = depositoCabeceraActivo();
        if (cab > 0) {
            return cab;
        }
        return parseInt(item.depositoentrega_id || item.deposito_id, 10) || 0;
    }

    function lineaAccionRequiereDeposito(item) {
        if (!item || lineaRequiereDefinicionEnGuardado(item)) {
            return false;
        }
        sincronizarAccionEnItem(item);

        return accionLineaItem(item) !== 'PENDIENTE';
    }

    function marcarDepositoCabeceraInvalido(invalido) {
        var $ctx = $('#tm_deposito_entrada');
        if (!$ctx.length) {
            return;
        }
        $ctx.toggleClass('border border-danger rounded px-2 py-1', !!invalido);
        $ctx.find('.codigodeposito').toggleClass('border-danger', !!invalido);
    }

    function enfocarDepositoCabeceraRecepcion() {
        if (typeof rpMostrarSolapa === 'function') {
            rpMostrarSolapa('#rp-solapa-principal', 'rp-boton-principal');
        }
        var $codigo = $('#tm_deposito_entrada .codigodeposito');
        if ($codigo.length) {
            $codigo.trigger('focus');
            return;
        }
        $('#tm_deposito_entrada .consultadeposito').trigger('focus');
    }

    function validarDepositoCabeceraRecepcion() {
        if (depositoCabeceraActivo() > 0) {
            marcarDepositoCabeceraInvalido(false);

            return null;
        }

        var lineasSinDep = [];
        itemsActuales.forEach(function (item, idx) {
            if (!lineaAccionRequiereDeposito(item)) {
                return;
            }
            if (depositoLinea(item) > 0) {
                return;
            }
            lineasSinDep.push(idx + 1);
        });

        if (!lineasSinDep.length) {
            marcarDepositoCabeceraInvalido(false);

            return null;
        }

        marcarDepositoCabeceraInvalido(true);
        var detalleLineas = lineasSinDep.length === 1
            ? 'la línea ' + lineasSinDep[0]
            : 'las líneas ' + lineasSinDep.join(', ');

        return 'Indique depósito general de entrada: ' + detalleLineas + ' no tiene depósito configurado en el artículo.';
    }

    function depositoLineaTexto(item) {
        var cab = depositoCabeceraActivo();
        if (cab > 0) {
            var descCab = $('#recepcion_deposito_id_descripcion').val() || ('ID ' + cab);
            return escHtml(descCab);
        }
        if (item.deposito_nombre) {
            return escHtml(item.deposito_nombre);
        }
        var depId = depositoLinea(item);
        return depId > 0 ? ('ID ' + depId) : '—';
    }

    function $lineaPorIdx(idx) {
        return $('#tbody-items-recepcion tr.item-recepcion-linea[data-idx="' + idx + '"]');
    }

    function $comentarioPorIdx(idx) {
        return $('#tbody-items-recepcion tr.item-recepcion-comentario-precio[data-idx="' + idx + '"]');
    }

    function $motivoRechazoPorIdx(idx) {
        return $('#tbody-items-recepcion tr.item-recepcion-motivo-rechazo[data-idx="' + idx + '"]');
    }

    function lineaTieneDiferenciaPrecio(precioOc, precioRec) {
        return Math.abs(parseFloat(precioRec || 0) - parseFloat(precioOc || 0)) >= 0.0001;
    }

    function badgesLinea(item) {
        var tipo = item.tipo_linea || 'OC';
        var html = '<span class="badge badge-secondary mr-1">' + escHtml(tipo) + '</span>';
        if (item.maneja_parte_unica) {
            html += '<span class="badge badge-info mr-1" title="Al confirmar se generará un NPU por unidad">NPU</span>';
        }
        if (lineaUsaConversionFormula(item)) {
            var insumo = item.articulo_stock_sku ? (' → ' + escHtml(item.articulo_stock_sku)) : '';
            html += '<span class="badge badge-primary mr-1" title="Conversión a insumo vía SKU alternativo">Fórmula' + insumo + '</span>';
        }
        return html;
    }

    function htmlCeldaArticulo(item, idx) {
        var tipo = item.tipo_linea || 'OC';
        var esExtra = tipo === 'EXTRA';
        var editableArt = esExtra && !window.recepcionProveedorSoloLectura && puedeAgregarArticuloExtraRecepcion();
        var html = '<div class="celda-articulo-recepcion d-flex align-items-center flex-nowrap mb-0">';
        html += badgesLinea(item);
        html += '<input type="hidden" class="articulo_id" name="items[' + idx + '][articulo_id]" value="' + (item.articulo_id || '') + '">';
        if (editableArt) {
            html += '<button type="button" title="Consulta artículos" class="btn-accion-tabla consultaarticulo tooltipsC flex-shrink-0" style="padding:1;">';
            html += '<i class="fa fa-search text-primary"></i></button>';
        }
        html += '<input type="text" class="codigoarticulo form-control form-control-sm flex-shrink-0" value="' + escHtml(item.sku || '') + '" ';
        html += (editableArt ? '' : 'readonly ') + 'autocomplete="off" placeholder="SKU">';
        html += '</div>';
        return html;
    }

    function lineaOcultableRestoOc(item) {
        return lineaEsDeOc(item) && !item._remito_carne_aplicado;
    }

    function attrOcultableRestoOc(item) {
        return lineaOcultableRestoOc(item) ? ' data-rp-ocultable-oc="1"' : '';
    }

    function contarLineasRemitoSurmar() {
        var n = 0;
        (itemsActuales || []).forEach(function (item) {
            if (item && item._remito_carne_aplicado) {
                n++;
            }
        });
        return n;
    }

    function actualizarUiVistaRemitoSurmar() {
        var $btn = $('#rp-toggle-vista-remito-surmar');
        var $hint = $('#rp-vista-remito-surmar-hint');
        var remito = contarLineasRemitoSurmar();
        var total = (itemsActuales || []).length;
        if (!$btn.length) {
            return;
        }
        if (remito <= 0) {
            vistaSoloRemitoSurmar = false;
            $btn.addClass('d-none').prop('disabled', true);
            $hint.addClass('d-none').text('');
            $('#tbody-items-recepcion').removeClass('rp-vista-solo-remito');
            return;
        }
        $btn.removeClass('d-none').prop('disabled', false);
        if (vistaSoloRemitoSurmar) {
            $btn.removeClass('btn-outline-secondary').addClass('btn-outline-primary');
            $btn.html('<i class="fa fa-list mr-1"></i>Ver toda la OC (' + total + ')');
            $hint.removeClass('d-none').text(
                'Mostrando ' + remito + ' ítem(s) del remito Surmar. El resto de la OC sigue en el comprobante (pendiente).'
            );
        } else {
            $btn.removeClass('btn-outline-primary').addClass('btn-outline-secondary');
            $btn.html('<i class="fa fa-filter mr-1"></i>Solo remito Surmar (' + remito + ')');
            $hint.removeClass('d-none').text('Vista: toda la OC (' + total + ' ítems).');
        }
    }

    function aplicarVistaRemitoSurmar() {
        var $tbody = $('#tbody-items-recepcion');
        if (vistaSoloRemitoSurmar && contarLineasRemitoSurmar() > 0) {
            $tbody.addClass('rp-vista-solo-remito');
        } else {
            vistaSoloRemitoSurmar = false;
            $tbody.removeClass('rp-vista-solo-remito');
        }
        actualizarUiVistaRemitoSurmar();
    }

    function activarVistaSoloRemitoSurmar() {
        if (contarLineasRemitoSurmar() <= 0) {
            vistaSoloRemitoSurmar = false;
        } else {
            vistaSoloRemitoSurmar = true;
        }
        aplicarVistaRemitoSurmar();
    }

    function desactivarVistaRemitoSurmar() {
        vistaSoloRemitoSurmar = false;
        aplicarVistaRemitoSurmar();
    }

    function htmlFilaComentarioPrecio(item, idx, mostrar) {
        var comentario = escHtml(item.comentario_precio || '');
        var style = mostrar ? '' : ' style="display:none;"';
        var html = '<tr class="item-recepcion-comentario-precio" data-idx="' + idx + '"' + attrOcultableRestoOc(item) + style + '>';
        html += '<td colspan="' + colspanTablaItems() + '" class="bg-transparent">';
        html += '<div class="d-flex align-items-center flex-wrap pl-4">';
        html += '<small class="text-warning mr-2 mb-1 font-weight-bold"><i class="fa fa-exclamation-triangle"></i> Diferencia de precio — comentario obligatorio:</small>';
        if (window.recepcionProveedorSoloLectura) {
            html += '<small class="text-body mb-1">' + (comentario || '—') + '</small>';
        } else {
            html += '<input type="text" class="form-control form-control-sm item-comentario-precio mb-1" name="items[' + idx + '][comentario_precio]" value="' + comentario + '" maxlength="255" placeholder="Motivo de la diferencia de precio">';
        }
        html += '</div></td></tr>';
        return html;
    }

    function htmlFilaMotivoRechazo(item, idx, mostrar) {
        var motivo = escHtml(item.motivorechazo || '');
        var style = mostrar ? '' : ' style="display:none;"';
        var html = '<tr class="item-recepcion-motivo-rechazo" data-idx="' + idx + '"' + attrOcultableRestoOc(item) + style + '>';
        html += '<td colspan="' + colspanTablaItems() + '" class="bg-transparent">';
        html += '<div class="d-flex align-items-center flex-wrap pl-4">';
        html += '<small class="text-muted mr-2 mb-1">Motivo rechazo (obligatorio si C.rech. &gt; 0):</small>';
        if (window.recepcionProveedorSoloLectura) {
            html += '<small class="text-body mb-1">' + (motivo || '—') + '</small>';
        } else {
            html += '<input type="text" class="form-control form-control-sm item-motivo-rechazo mb-1" name="items[' + idx + '][motivorechazo]" value="' + motivo + '" maxlength="255" placeholder="Motivo del rechazo">';
        }
        html += '</div></td></tr>';
        return html;
    }

    function $comentarioDiferenciaPorIdx(idx) {
        return $('#tbody-items-recepcion tr.item-recepcion-comentario-diferencia[data-idx="' + idx + '"]');
    }

    function accionLineaItem(item) {
        var tipo = item && (item.tipo_linea || 'OC');
        if (tipo === 'EXTRA') {
            return 'RECIBIR';
        }
        if (item && item.fl_cerrar_linea_oc && mostrarOpcionCerrarSaldoOc(item)) {
            return 'CERRAR';
        }
        if (cantidadTotalRecibida(item) > 0.000001) {
            return 'RECIBIR';
        }
        var explicita = String((item && item.accion_linea_oc) || '').toUpperCase();
        if (explicita === 'CERRAR') {
            return 'CERRAR';
        }
        if (explicita === 'PENDIENTE') {
            return 'PENDIENTE';
        }

        return 'PENDIENTE';
    }

    function mostrarSelectorAccionOcEnGrilla(item) {
        if (!item || !lineaEsDeOc(item)) {
            return false;
        }

        return cantidadTotalRecibida(item) <= 0.000001;
    }

    function htmlCeldaAccionOc(item, idx, soloLectura) {
        if (!mostrarSelectorAccionOcEnGrilla(item)) {
            if (cantidadTotalRecibida(item) > 0.000001) {
                return '<span class="text-muted small" title="Esta línea de la OC se recibió con cantidad en este remito">Recibida</span>';
            }

            return '';
        }
        var accion = String(item.accion_linea_oc || '').toUpperCase();
        var val = accion === 'CERRAR' ? 'CERRAR' : (accion === 'PENDIENTE' ? 'PENDIENTE' : '');
        if (soloLectura) {
            if (val === 'CERRAR') {
                return '<span class="badge badge-secondary" title="Cierra el saldo pendiente de esta línea en la OC">Cierra saldo</span>';
            }
            if (val === 'PENDIENTE') {
                return '<span class="badge badge-light border" title="La línea queda pendiente para otra entrega">Pendiente</span>';
            }

            return '<span class="text-muted">—</span>';
        }
        var html = '<select class="form-control form-control-sm item-accion-oc-select px-1" ';
        html += 'title="Opcional: si no hay cantidad, puede marcar pendiente o cierre antes de guardar">';
        html += '<option value=""' + (val === '' ? ' selected' : '') + '>—</option>';
        html += '<option value="PENDIENTE"' + (val === 'PENDIENTE' ? ' selected' : '') + '>Pendiente</option>';
        html += '<option value="CERRAR"' + (val === 'CERRAR' ? ' selected' : '') + '>Cierra saldo</option>';
        html += '</select>';

        return html;
    }

    function actualizarCeldaAccionOcFila(idx) {
        var item = itemsActuales[idx];
        var $tr = $lineaPorIdx(idx);
        if (!item || !$tr.length) {
            return;
        }
        $tr.find('td.col-acc-linea').html(htmlCeldaAccionOc(item, idx, !!window.recepcionProveedorSoloLectura));
    }

    function lineaRequiereDefinicionEnGuardado(item) {
        // Sin cantidad queda pendiente para otra entrega; no se obliga a cerrar la OC.
        return false;
    }

    function lineasQueRequierenDefinicionEnGuardado() {
        var out = [];
        itemsActuales.forEach(function (item, idx) {
            if (lineaRequiereDefinicionEnGuardado(item)) {
                out.push({ item: item, idx: idx });
            }
        });

        return out;
    }

    function mostrarOpcionCerrarSaldoOc(item) {
        if (!lineaEsDeOc(item)) {
            return false;
        }
        var oc = parseFloat(item.cantidad_oc || 0);
        var rec = cantidadTotalAcumuladaOc(item);

        return oc > 0.000001 && rec > 0.000001 && rec < oc - 0.0001;
    }

    function lineaTieneExcesoCantidadOc(item) {
        if (!item || !lineaEsDeOc(item)) {
            return false;
        }
        var oc = parseFloat(item.cantidad_oc || 0);
        var rec = cantidadTotalAcumuladaOc(item);

        return oc > 0.000001 && rec > oc + 0.0001;
    }

    function cantidadSaldoPendienteOc(item) {
        var oc = parseFloat(item.cantidad_oc || 0) || 0;

        return Math.max(0, oc - cantidadTotalAcumuladaOc(item));
    }

    function lineaEsRecepcionParcialConSaldo(item) {
        return mostrarOpcionCerrarSaldoOc(item);
    }

    function lineaEsDeOc(item) {
        return (item.tipo_linea || 'OC') !== 'EXTRA';
    }

    function sincronizarAccionEnItem(item) {
        if (!item) {
            return;
        }
        if (item.fl_cerrar_linea_oc && mostrarOpcionCerrarSaldoOc(item)) {
            item.accion_linea_oc = 'CERRAR';

            return;
        }
        if (cantidadTotalRecibida(item) > 0.000001) {
            item.accion_linea_oc = item.fl_cerrar_linea_oc && mostrarOpcionCerrarSaldoOc(item)
                ? 'CERRAR'
                : 'RECIBIR';
            if (!mostrarOpcionCerrarSaldoOc(item)) {
                item.fl_cerrar_linea_oc = false;
            }

            return;
        }
        var explicita = String(item.accion_linea_oc || '').toUpperCase();
        if (explicita === 'PENDIENTE') {
            item.fl_cerrar_linea_oc = false;

            return;
        }
        if (explicita === 'CERRAR') {
            item.fl_cerrar_linea_oc = true;

            return;
        }
        if (lineaRequiereDefinicionEnGuardado(item)) {
            item.accion_linea_oc = '';
            item.fl_cerrar_linea_oc = false;

            return;
        }
        item.accion_linea_oc = 'PENDIENTE';
        item.fl_cerrar_linea_oc = false;
    }

    function hayDiscrepanciasEnRecepcion() {
        var hay = false;
        itemsActuales.forEach(function (item) {
            sincronizarAccionEnItem(item);
            var accion = accionLineaItem(item);
            if (accion === 'CERRAR' && cantidadTotalRecibida(item) > 0.000001) {
                hay = true;
            }
            if (lineaTieneDiferenciaCantidad(item)) {
                hay = true;
            }
            var precioOc = precioOcItem(item);
            if (lineaTieneDiferenciaPrecio(precioOc, precioEfectivoLinea(item))) {
                hay = true;
            }
            if ((parseFloat(item.cantidad_rechazada || 0) || 0) > 0.000001) {
                hay = true;
            }
            var tipo = item.tipo_linea || 'OC';
            if (tipo === 'EXTRA' || tipo === 'SUSTITUTO') {
                hay = true;
            }
        });

        return hay;
    }

    function lineaTieneDiferenciaCantidad(item) {
        if (!item || !lineaEsDeOc(item)) {
            return false;
        }
        if (accionLineaItem(item) !== 'RECIBIR') {
            return false;
        }
        // Recepción parcial con saldo pendiente: no es diferencia (sigue el circuito COM).
        if (lineaEsRecepcionParcialConSaldo(item)) {
            return false;
        }
        return item.cantidad_oc > 0
            && Math.abs(cantidadTotalAcumuladaOc(item) - parseFloat(item.cantidad_oc)) >= 0.0001;
    }

    function lineaRequiereComentarioDiferencia(item) {
        var accion = accionLineaItem(item);
        if (accion === 'CERRAR') {
            return true;
        }

        return lineaTieneExcesoCantidadOc(item);
    }

    function lineaMuestraOpcionesSaldoParcial(item) {
        return lineaEsRecepcionParcialConSaldo(item);
    }

    function actualizarEstiloLineaPorAccion(idx) {
        var item = itemsActuales[idx];
        var $tr = $lineaPorIdx(idx);
        if (!item || !$tr.length || !lineaEsDeOc(item)) {
            return;
        }
        sincronizarAccionEnItem(item);
        var accion = accionLineaItem(item);
        $tr.find('.item-accion-linea-oc').val(item.accion_linea_oc || accion);
        $tr.find('.item-fl-cerrar-linea-oc').val(accion === 'CERRAR' ? '1' : '0');
        $tr.removeClass('table-secondary text-muted');
        if (accion === 'CERRAR') {
            $tr.addClass('table-secondary');
        } else if (accion === 'PENDIENTE') {
            $tr.addClass('text-muted');
        }
        actualizarComentarioDiferenciaFila(idx);
        actualizarComentarioPrecioFila(idx);
        actualizarCeldaAccionOcFila(idx);
    }

    function syncItemsDesdeDom() {
        $('#tbody-items-recepcion tr.item-recepcion-linea').each(function () {
            var idx = parseInt($(this).data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            item.cantidad = leerCantidadInput($(this).find('.item-cantidad').val());
            item.cantidad_rechazada = parseFloat($(this).find('.item-cant-rechazada').val()) || 0;
            if (window.recepcionProveedorGrabaLoteAnita) {
                item.lote_proveedor = $.trim($(this).find('.item-lote-proveedor').val() || '');
                item.fecha_vto = $(this).find('.item-fecha-vto').val() || '';
            }
            if (window.recepcionProveedorPesoBulto) {
                var pesoRaw = $.trim($(this).find('.item-peso-bulto').val() || '');
                item.peso_bulto = pesoRaw === '' ? '' : (parseFloat(pesoRaw) || 0);
            }
            item.motivorechazo = $.trim($(this).closest('tbody').find('tr.item-recepcion-motivo-rechazo[data-idx="' + idx + '"] .item-motivo-rechazo').val() || '');
            item.comentario_diferencia = $.trim($comentarioDiferenciaPorIdx(idx).find('.item-comentario-diferencia').val() || '');
            item.comentario_precio = $.trim($comentarioPorIdx(idx).find('.item-comentario-precio').val() || '');
            item.precio = parseFloat($(this).find('.item-precio').val()) || 0;
            sincronizarPrecioSolicitadoDesdeEdicion(item);
            $(this).find('.item-precio-solicitado').val(
                item.precio_solicitado != null && item.precio_solicitado !== '' ? item.precio_solicitado : ''
            );
            var $subDiff = $comentarioDiferenciaPorIdx(idx);
            if ($subDiff.find('.item-saldo-parcial-btn.active[data-val="CERRAR"]').length) {
                item.fl_cerrar_linea_oc = true;
            } else if ($subDiff.find('.item-saldo-parcial-btn').length) {
                item.fl_cerrar_linea_oc = false;
            }
            var $selAcc = $(this).find('.item-accion-oc-select');
            if ($selAcc.length) {
                var selVal = String($selAcc.val() || '');
                if (selVal === 'CERRAR') {
                    item.accion_linea_oc = 'CERRAR';
                    item.fl_cerrar_linea_oc = true;
                } else if (selVal === 'PENDIENTE') {
                    item.accion_linea_oc = 'PENDIENTE';
                    item.fl_cerrar_linea_oc = false;
                } else {
                    item.accion_linea_oc = '';
                    item.fl_cerrar_linea_oc = false;
                }
            }
            sincronizarAccionEnItem(item);
        });
    }

    function accionModalDesdeItem(item) {
        var v = String((item && item.accion_linea_oc) || '').toUpperCase();

        return v === 'CERRAR' ? 'CERRAR' : 'PENDIENTE';
    }

    function $filaModalAccion($trOrFila) {
        return $($trOrFila).closest('.modal-accion-linea-fila[data-modal-accion-idx]');
    }

    function leerAccionModalFila($fila) {
        return String($fila.find('.modal-accion-linea-valor').val() || 'PENDIENTE');
    }

    function aplicarAccionModalFila($fila, accion) {
        accion = accion === 'CERRAR' ? 'CERRAR' : 'PENDIENTE';
        $fila.find('.modal-accion-linea-valor').val(accion);
        $fila.find('.modal-accion-linea-opt').each(function () {
            var esEste = String($(this).data('val')) === accion;
            var esCerrar = accion === 'CERRAR';
            $(this).toggleClass('active', esEste);
            if (esCerrar) {
                $(this).toggleClass('btn-danger', esEste);
                $(this).toggleClass('btn-outline-danger', !esEste);
                $(this).removeClass('btn-secondary btn-outline-secondary');
            } else {
                $(this).toggleClass('btn-secondary', esEste);
                $(this).toggleClass('btn-outline-secondary', !esEste);
                $(this).removeClass('btn-danger btn-outline-danger');
            }
        });
    }

    function habilitarComentarioModalFila($fila) {
        var $coment = $fila.find('.modal-accion-linea-comentario');
        $coment.removeAttr('readonly').removeAttr('disabled').removeAttr('aria-disabled');
        $coment.prop('readonly', false).prop('disabled', false);
        $coment.css('pointer-events', 'auto');
    }

    function construirModalAccionLineasSinCantidad(lineas) {
        var html = '<div class="modal-accion-lineas-lista">';
        lineas.forEach(function (row) {
            var item = row.item;
            var idx = row.idx;
            var sku = escHtml(item.sku || ('Art.' + (item.articulo_id || '')));
            var descripcion = escHtml(item.descripcion || '');
            var accionInicial = accionModalDesdeItem(item);
            html += '<div class="modal-accion-linea-fila border rounded p-2 mb-2" data-modal-accion-idx="' + idx + '">';
            html += '<div class="d-flex flex-wrap align-items-start mb-2">';
            html += '<div class="mr-3 mb-1"><strong>' + sku + '</strong></div>';
            html += '<div class="flex-grow-1 small text-muted mb-1" title="' + descripcion + '">' + (descripcion || '&mdash;') + '</div>';
            html += '<div class="mb-1 text-nowrap">';
            html += htmlBadgeSaldoOc(item);
            html += '</div>';
            html += '</div>';
            html += '<div class="d-flex flex-wrap align-items-center mb-2">';
            html += '<span class="small text-muted mr-2 mb-1">Acci&oacute;n:</span>';
            html += '<input type="hidden" class="modal-accion-linea-valor" value="' + accionInicial + '">';
            html += '<div class="btn-group btn-group-sm mb-1" role="group">';
            html += '<button type="button" class="btn modal-accion-linea-opt ' + (accionInicial === 'PENDIENTE' ? 'btn-secondary active' : 'btn-outline-secondary') + '" data-val="PENDIENTE">Pendiente</button>';
            html += '<button type="button" class="btn modal-accion-linea-opt ' + (accionInicial === 'CERRAR' ? 'btn-danger active' : 'btn-outline-danger') + '" data-val="CERRAR">Cerrar OC</button>';
            html += '</div></div>';
            html += '<label class="small mb-1 d-block text-muted">Comentario (obligatorio si cierra la l&iacute;nea OC)</label>';
            html += '<textarea class="form-control form-control-sm modal-accion-linea-comentario" data-idx="' + idx + '" rows="2" maxlength="500" tabindex="0" placeholder="Indique motivo si cierra la l&iacute;nea OC"></textarea>';
            html += '</div>';
        });
        html += '</div>';

        return html;
    }

    function poblarValoresModalAccionLineas(lineas) {
        lineas.forEach(function (row) {
            var $fila = $('#modal-accion-lineas-sin-cantidad-lista .modal-accion-linea-fila[data-modal-accion-idx="' + row.idx + '"]');
            if (!$fila.length) {
                return;
            }
            $fila.find('.modal-accion-linea-comentario').val(row.item.comentario_diferencia || '');
            aplicarAccionModalFila($fila, accionModalDesdeItem(row.item));
            habilitarComentarioModalFila($fila);
        });
    }

    function sincronizarModalAccionLineasSinCantidad() {
        $('#modal-accion-lineas-sin-cantidad-lista .modal-accion-linea-fila[data-modal-accion-idx]').each(function () {
            var $fila = $(this);
            var accion = leerAccionModalFila($fila);
            var $coment = $fila.find('.modal-accion-linea-comentario');
            habilitarComentarioModalFila($fila);
            $coment.toggleClass('border-warning', accion === 'CERRAR');
            if (accion === 'CERRAR' && $.trim($coment.val() || '') === '') {
                $coment.attr('placeholder', 'Indique motivo del cierre (obligatorio)');
            } else {
                $coment.attr('placeholder', 'Indique motivo si cierra la l\u00ednea OC');
            }
        });
    }

    function mostrarModalAccionLineasSinCantidad() {
        var $modal = $('#modalAccionLineasSinCantidad');
        if (!$modal.length) {
            return;
        }
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $modal.modal({
            backdrop: 'static',
            focus: false,
            keyboard: true,
            show: true
        });
    }

    function initModalAccionLineasSinCantidad() {
        if (!$('#modalAccionLineasSinCantidad').length) {
            return;
        }
        $(document).on('click', '#modalAccionLineasSinCantidad .modal-accion-linea-opt', function (e) {
            e.preventDefault();
            var $fila = $filaModalAccion(this);
            var accion = String($(this).data('val') || 'PENDIENTE');
            aplicarAccionModalFila($fila, accion);
            sincronizarModalAccionLineasSinCantidad();
            if (accion === 'CERRAR') {
                var el = $fila.find('.modal-accion-linea-comentario').get(0);
                if (el) {
                    window.setTimeout(function () {
                        el.focus();
                        el.select();
                    }, 50);
                }
            }
        });
        $(document).on('mousedown touchstart', '#modalAccionLineasSinCantidad .modal-accion-linea-comentario', function () {
            habilitarComentarioModalFila($filaModalAccion(this));
        });
        $('#modalAccionLineasSinCantidad').on('shown.bs.modal', function () {
            $(document).off('focusin.modal');
            sincronizarModalAccionLineasSinCantidad();
        });
        $('#btn-modal-accion-lineas-aplicar').on('click', function () {
            var errores = [];
            $('#modal-accion-lineas-sin-cantidad-lista .modal-accion-linea-fila[data-modal-accion-idx]').each(function () {
                var idx = parseInt($(this).data('modal-accion-idx'), 10);
                var accion = leerAccionModalFila($(this));
                var coment = $.trim($(this).find('.modal-accion-linea-comentario').val() || '');
                var item = itemsActuales[idx];
                if (!item) {
                    return;
                }
                if (accion === 'CERRAR' && coment === '') {
                    errores.push('Línea ' + (idx + 1) + ': indique comentario para cerrar la línea OC.');
                    return;
                }
                item.accion_linea_oc = accion;
                item.fl_cerrar_linea_oc = accion === 'CERRAR';
                item.comentario_diferencia = accion === 'CERRAR' ? coment : '';
                $comentarioDiferenciaPorIdx(idx).find('.item-comentario-diferencia').val(item.comentario_diferencia || '');
                actualizarEstiloLineaPorAccion(idx);
            });
            if (errores.length) {
                window.alert(errores.join('\n'));
                return;
            }
            $('#modalAccionLineasSinCantidad').modal('hide');
            if (window.recepcionProveedorPendienteGuardarConfirmar) {
                window.recepcionProveedorPendienteGuardarConfirmar = false;
                recepcionProveedorSubmitPendiente = null;
                continuarFlujoConfirmarRecepcion(true);
                return;
            }
            if (recepcionProveedorSubmitPendiente) {
                window.recepcionProveedorEnviandoTrasModalAccion = true;
                recepcionProveedorSubmitPendiente.trigger('submit');
                recepcionProveedorSubmitPendiente = null;
            }
        });
    }

    function intentarSubmitRecepcion($form, e) {
        syncItemsDesdeDom();
        var submitter = e && e.originalEvent && e.originalEvent.submitter;
        if (submitter && $(submitter).hasClass('js-guardar-confirmar-recepcion')) {
            asegurarAccionConfirmarEnFormulario($form);
        }
        if (window.recepcionProveedorEnviandoTrasModalAccion) {
            window.recepcionProveedorEnviandoTrasModalAccion = false;
            return true;
        }
        if (esFormularioDevolucion($form)) {
            prepararItemsDevolucionEnEnvio();
            var erroresDevolucion = validarItemsDevolucionAntesEnvio();
            if (erroresDevolucion.length) {
                e.preventDefault();
                window.alert(erroresDevolucion.join('\n'));
                return false;
            }

            return true;
        }
        var avisoRemito = avisoRemitoCarneSinResolver();
        if (avisoRemito && submitter && $(submitter).hasClass('js-guardar-confirmar-recepcion')) {
            e.preventDefault();
            window.alert(avisoRemito);
            return false;
        }
        var pendientesDefinicion = lineasQueRequierenDefinicionEnGuardado();
        if (pendientesDefinicion.length) {
            e.preventDefault();
            $('#modal-accion-lineas-sin-cantidad-lista').html(construirModalAccionLineasSinCantidad(pendientesDefinicion));
            poblarValoresModalAccionLineas(pendientesDefinicion);
            sincronizarModalAccionLineasSinCantidad();
            recepcionProveedorSubmitPendiente = $form;
            mostrarModalAccionLineasSinCantidad();
            return false;
        }
        var errores = validarItemsRecepcionAntesEnvio();
        if (errores.length) {
            e.preventDefault();
            window.alert(errores.join('\n'));
            if (errores[0] && errores[0].indexOf('depósito general de entrada') !== -1) {
                enfocarDepositoCabeceraRecepcion();
            }
            return false;
        }

        return true;
    }

    function htmlFilaComentarioDiferencia(item, idx, mostrar) {
        var comentario = escHtml(item.comentario_diferencia || '');
        var style = mostrar ? '' : ' style="display:none;"';
        var esParcial = lineaEsRecepcionParcialConSaldo(item);
        var cerrarSaldo = !!(item && item.fl_cerrar_linea_oc);
        var saldoPend = esParcial ? cantidadSaldoPendienteOc(item) : 0;
        var html = '<tr class="item-recepcion-comentario-diferencia" data-idx="' + idx + '"' + attrOcultableRestoOc(item) + style + '>';
        html += '<td colspan="' + colspanTablaItems() + '" class="bg-transparent">';
        html += '<div class="d-flex align-items-center flex-wrap pl-4">';
        if (esParcial) {
            html += '<small class="text-muted mr-2 mb-1">Saldo restante <strong>' + saldoPend + '</strong> en OC:</small>';
            if (window.recepcionProveedorSoloLectura) {
                html += '<small class="mb-1 ' + (cerrarSaldo ? 'text-danger' : 'text-success') + '">'
                    + (cerrarSaldo ? 'Cierre de saldo OC' : 'Pendiente para otra entrega') + '</small>';
            } else {
                html += '<div class="btn-group btn-group-sm mb-1 mr-2 item-saldo-parcial-opt" role="group">';
                html += '<button type="button" class="btn item-saldo-parcial-btn '
                    + (cerrarSaldo ? 'btn-outline-secondary' : 'btn-success active') + '" data-val="PENDIENTE">Pendiente</button>';
                html += '<button type="button" class="btn item-saldo-parcial-btn '
                    + (cerrarSaldo ? 'btn-danger active' : 'btn-outline-danger') + '" data-val="CERRAR">Cerrar saldo</button>';
                html += '</div>';
            }
        }
        if (lineaRequiereComentarioDiferencia(item) || (esParcial && cerrarSaldo)) {
            html += '<small class="text-warning mr-2 mb-1 font-weight-bold"><i class="fa fa-exclamation-triangle"></i> Comentario obligatorio:</small>';
        }
        if (window.recepcionProveedorSoloLectura) {
            if (comentario) {
                html += '<small class="text-body mb-1">' + comentario + '</small>';
            }
        } else {
            var mostrarComent = lineaRequiereComentarioDiferencia(item) || (esParcial && cerrarSaldo);
            html += '<input type="text" class="form-control form-control-sm item-comentario-diferencia mb-1"'
                + (mostrarComent ? '' : ' style="display:none;"')
                + ' name="items[' + idx + '][comentario_diferencia]" value="' + comentario + '" maxlength="500"'
                + ' placeholder="' + (cerrarSaldo ? 'Motivo del cierre de saldo OC' : 'Motivo del exceso de cantidad') + '">';
        }
        html += '</div></td></tr>';

        return html;
    }

    function actualizarComentarioDiferenciaFila(idx) {
        var item = itemsActuales[idx];
        var $tr = $lineaPorIdx(idx);
        var $sub = $comentarioDiferenciaPorIdx(idx);
        if (!item || !$tr.length || !$sub.length) {
            return;
        }
        sincronizarAccionEnItem(item);
        var esParcial = lineaEsRecepcionParcialConSaldo(item);
        var requiere = lineaRequiereComentarioDiferencia(item);
        var cerrarSaldo = !!(item.fl_cerrar_linea_oc);
        if (esParcial) {
            $sub.show();
            $tr.toggleClass('table-warning', cerrarSaldo || requiere);
            if (!window.recepcionProveedorSoloLectura) {
                $sub.find('.item-saldo-parcial-btn').each(function () {
                    var val = String($(this).data('val') || '');
                    var activo = (val === 'CERRAR') === cerrarSaldo;
                    $(this).toggleClass('active', activo);
                    if (val === 'CERRAR') {
                        $(this).toggleClass('btn-danger', activo);
                        $(this).toggleClass('btn-outline-danger', !activo);
                    } else {
                        $(this).toggleClass('btn-success', activo);
                        $(this).toggleClass('btn-outline-secondary', !activo && val === 'PENDIENTE');
                    }
                });
                var $coment = $sub.find('.item-comentario-diferencia');
                if (cerrarSaldo || requiere) {
                    $coment.show();
                } else {
                    $coment.hide().val('');
                    item.comentario_diferencia = '';
                }
            }
        } else if (requiere) {
            $sub.show();
            $tr.addClass('table-warning');
            $sub.find('.item-comentario-diferencia').show();
        } else {
            $sub.hide();
            if (!$sub.find('.item-comentario-diferencia').prop('readonly')) {
                $sub.find('.item-comentario-diferencia').val('');
                item.comentario_diferencia = '';
            }
            $tr.removeClass('table-warning');
        }
    }

    function sincronizarColorTalleDesdeDom() {
        $('#tbody-items-recepcion tr.item-recepcion-linea').each(function () {
            var $tr = $(this);
            var idx = parseInt($tr.data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            var $color = $tr.find('.item-color-select');
            var $talle = $tr.find('.item-talle-select');
            if ($color.length) {
                item.color_id = $color.val() || null;
                $tr.find('.item-color-id').val(item.color_id || '');
            }
            if ($talle.length) {
                item.talle_id = $talle.val() || null;
                $tr.find('.item-talle-id').val(item.talle_id || '');
            }
        });
    }

    function validarItemsRecepcionAntesEnvio() {
        var errores = [];
        sincronizarColorTalleDesdeDom();
        var errDeposito = validarDepositoCabeceraRecepcion();
        if (errDeposito) {
            errores.push(errDeposito);
        }
        var tieneAccion = false;
        itemsActuales.forEach(function (item, idx) {
            if (lineaRequiereDefinicionEnGuardado(item)) {
                return;
            }
            sincronizarAccionEnItem(item);
            var accion = accionLineaItem(item);
            if (accion !== 'PENDIENTE') {
                tieneAccion = true;
            }
            if (accion === 'RECIBIR') {
                var cant = parseFloat(item.cantidad || 0) || 0;
                var rech = parseFloat(item.cantidad_rechazada || 0) || 0;
                if (cant <= 0 && rech <= 0) {
                    errores.push('Línea ' + (idx + 1) + ': indique cantidad recibida o rechazada.');
                }
                if (rech > 0 && $.trim(item.motivorechazo || '') === '') {
                    errores.push('Línea ' + (idx + 1) + ': indique motivo de rechazo.');
                }
            }
            if (lineaRequiereComentarioDiferencia(item) && $.trim(item.comentario_diferencia || '') === '') {
                errores.push('Línea ' + (idx + 1) + ': indique comentario (diferencia de cantidad o cierre de línea OC).');
            }
            var precioOc = precioOcItem(item);
            var precioRec = precioEfectivoLinea(item);
            if (lineaTieneDiferenciaPrecio(precioOc, precioRec) && $.trim(item.comentario_precio || '') === '') {
                errores.push('Línea ' + (idx + 1) + ': indique comentario de diferencia de precio.');
            }
            if ((item.tipo_linea || 'OC') === 'EXTRA' && !puedeAgregarArticuloExtraRecepcion()
                && accion !== 'PENDIENTE') {
                errores.push('Línea ' + (idx + 1) + ': no tiene permiso para artículos extra fuera de la OC.');
            }
            var cantStock = parseFloat(item.cantidad || 0) || 0;
            if (itemManejaColorTalle(item) && cantStock > 0.000001) {
                if (!(parseInt(item.color_id, 10) > 0) || !(parseInt(item.talle_id, 10) > 0)) {
                    errores.push('Línea ' + (idx + 1) + ': indique color y talle (el artículo maneja stock por color/talle).');
                }
            }
        });
        if (!tieneAccion) {
            errores.unshift('Indique al menos una línea a recibir, rechazar o cerrar en la OC.');
        }
        var errImpuestoInterno = validarImpuestoInternoCigarrillos();
        if (errImpuestoInterno) {
            errores.push(errImpuestoInterno);
        }

        return errores;
    }

    function construirResumenConfirmarRecepcion() {
        var filas = [];
        itemsActuales.forEach(function (item) {
            sincronizarAccionEnItem(item);
            var accion = accionLineaItem(item);
            var sku = item.sku || ('Art.' + (item.articulo_id || ''));
            var tipo = item.tipo_linea || 'OC';
            if (accion === 'CERRAR') {
                filas.push({
                    tipo: 'danger',
                    texto: sku + ' — cierre de saldo OC'
                        + (item.comentario_diferencia ? ': ' + item.comentario_diferencia : '')
                });
            }
            if (lineaTieneDiferenciaCantidad(item)) {
                var yaRec = cantidadYaRecibidaOc(item);
                var enRemito = cantidadTotalRecibida(item);
                var textoDiff = sku + ': pedido OC ' + item.cantidad_oc;
                if (yaRec > 0.000001) {
                    textoDiff += ', ya recepcionado ' + yaRec;
                }
                textoDiff += ', este remito ' + enRemito;
                if (accion === 'CERRAR') {
                    textoDiff += ' — cierre de saldo OC';
                } else if (lineaEsRecepcionParcialConSaldo(item)) {
                    textoDiff += ' — saldo ' + cantidadSaldoPendienteOc(item) + ' pendiente';
                }
                if (item.comentario_diferencia) {
                    textoDiff += ' — ' + item.comentario_diferencia;
                }
                filas.push({
                    tipo: accion === 'CERRAR' ? 'danger' : 'warning',
                    texto: textoDiff
                });
            }
            var precioOc = precioOcItem(item);
            if (lineaTieneDiferenciaPrecio(precioOc, precioEfectivoLinea(item))) {
                filas.push({
                    tipo: 'warning',
                    texto: sku + ': precio OC ' + precioOc + ' vs remito/fact. ' + precioEfectivoLinea(item)
                        + (item.comentario_precio ? ' — ' + item.comentario_precio : '')
                });
            }
            if ((parseFloat(item.cantidad_rechazada || 0) || 0) > 0) {
                filas.push({
                    tipo: 'danger',
                    texto: sku + ': rechazada ' + item.cantidad_rechazada
                        + (item.motivorechazo ? ' — ' + item.motivorechazo : '')
                });
            }
            if (tipo === 'EXTRA') {
                filas.push({ tipo: 'warning', texto: sku + ' — artículo extra (no está en la OC) x ' + cantidadTotalRecibida(item) });
            } else if (tipo === 'SUSTITUTO') {
                filas.push({ tipo: 'info', texto: sku + ' — sustituto de línea OC' });
            }
        });

        return { filas: filas };
    }

    function enviarConfirmacionRecepcion($formConfirmar) {
        if (window.RecepcionProveedorConfirmar && typeof window.RecepcionProveedorConfirmar.enviarConfirmacionRecepcion === 'function') {
            window.RecepcionProveedorConfirmar.enviarConfirmacionRecepcion($formConfirmar);
            return;
        }
        if (!$formConfirmar || !$formConfirmar.length) {
            return;
        }
        $formConfirmar.get(0).submit();
    }

    function limpiarAccionConfirmarEnFormulario($form) {
        if (!$form || !$form.length) {
            return;
        }
        $form.find('input[name="accion"][data-rp-accion-confirmar="1"]').remove();
    }

    function asegurarAccionConfirmarEnFormulario($form) {
        if (!$form || !$form.length) {
            return;
        }
        var $hidden = $form.find('input[name="accion"][data-rp-accion-confirmar="1"]');
        if (!$hidden.length) {
            $form.append($('<input>', {
                type: 'hidden',
                name: 'accion',
                value: 'confirmar'
            }).attr('data-rp-accion-confirmar', '1'));
            return;
        }
        $hidden.val('confirmar');
    }

    function formularioPideConfirmarAlGuardar($form) {
        return $form && $form.length
            && $form.find('input[name="accion"][data-rp-accion-confirmar="1"]').val() === 'confirmar';
    }

    function enviarGuardarYConfirmarRecepcion() {
        var $form = $('#form-recepcion-proveedor');
        if (!$form.length) {
            return;
        }
        asegurarAccionConfirmarEnFormulario($form);
        $form.trigger('submit');
    }

    function mostrarResumenConfirmarRecepcion() {
        var resumen = construirResumenConfirmarRecepcion();
        var html = '<ul class="list-unstyled mb-0">';
        resumen.filas.forEach(function (f) {
            var cls = f.tipo === 'danger' ? 'text-danger' : (f.tipo === 'warning' ? 'text-warning' : 'text-muted');
            html += '<li class="mb-1 ' + cls + '"><i class="fa fa-circle fa-xs mr-1"></i> ' + escHtml(f.texto) + '</li>';
        });
        html += '</ul>';
        $('#modal-confirmar-recepcion-resumen').html(html);
        $('#modalConfirmarRecepcionDiferencias').modal('show');
    }

    function avisoRemitoCarneSinResolver() {
        var pend = window.recepcionRemitoCarnePendiente || {};
        var n = parseInt(pend.sin_articulo, 10) || 0;
        if (n <= 0) {
            return '';
        }
        var skus = (pend.skus_sin_articulo || []).filter(Boolean);
        var texto = 'Hay ' + n + ' renglón(es) del remito Surmar que no se cargaron';
        if (skus.length) {
            texto += ' (' + skus.join(', ') + ')';
        }
        if (parseInt(pend.sin_permiso_extra, 10) > 0) {
            texto += '. No tiene permiso para agregar artículos fuera de la OC.';
        } else {
            texto += '. No confirme hasta resolverlos o quitarlos del remito.';
        }
        return texto;
    }

    function continuarFlujoConfirmarRecepcion(guardarYConfirmar) {
        syncItemsDesdeDom();
        var avisoRemito = avisoRemitoCarneSinResolver();
        if (avisoRemito) {
            window.alert(avisoRemito);
            return;
        }
        var pendientesDefinicion = lineasQueRequierenDefinicionEnGuardado();
        if (pendientesDefinicion.length) {
            if (guardarYConfirmar) {
                $('#modal-accion-lineas-sin-cantidad-lista').html(construirModalAccionLineasSinCantidad(pendientesDefinicion));
                poblarValoresModalAccionLineas(pendientesDefinicion);
                sincronizarModalAccionLineasSinCantidad();
                window.recepcionProveedorPendienteGuardarConfirmar = true;
                recepcionProveedorSubmitPendiente = $('#form-recepcion-proveedor');
                mostrarModalAccionLineasSinCantidad();
                return;
            }
            window.alert('Guarde la recepci\u00f3n: hay l\u00edneas sin cantidad que requieren indicar pendiente o cierre.');
            return;
        }
        var errores = validarItemsRecepcionAntesEnvio();
        if (errores.length) {
            window.alert(errores.join('\n'));
            return;
        }
        window.recepcionProveedorConfirmarAlGuardar = !!guardarYConfirmar;
        if (!hayDiscrepanciasEnRecepcion()) {
            var msg = guardarYConfirmar
                ? '¿Guardar y confirmar la recepción? Se generará movimiento de stock y asiento contable.'
                : '¿Confirmar recepción? Se generará movimiento de stock y asiento contable.';
            if (window.confirm(msg)) {
                if (guardarYConfirmar) {
                    enviarGuardarYConfirmarRecepcion();
                } else {
                    enviarConfirmacionRecepcion($('#form-recepcion-confirmar'));
                }
            }
            return;
        }
        mostrarResumenConfirmarRecepcion();
    }

    function initConfirmarRecepcionModal() {
        if (window.recepcionProveedorSoloLectura) {
            return;
        }
        $(document).on('click', '#btn-confirmar-recepcion-proveedor, button[form="form-recepcion-confirmar"]', function (e) {
            e.preventDefault();
            window.recepcionProveedorConfirmarAlGuardar = false;
            continuarFlujoConfirmarRecepcion(false);
        });
        $(document).on('click', '.js-guardar-confirmar-recepcion', function (e) {
            e.preventDefault();
            continuarFlujoConfirmarRecepcion(true);
        });
        $(document).on('click', '#form-recepcion-proveedor button[type="submit"]:not(.js-guardar-confirmar-recepcion), button[form="form-recepcion-proveedor"]:not(.js-guardar-confirmar-recepcion)', function () {
            window.recepcionProveedorConfirmarAlGuardar = false;
            window.recepcionProveedorPendienteGuardarConfirmar = false;
            limpiarAccionConfirmarEnFormulario($('#form-recepcion-proveedor'));
        });
        $('#btn-modal-confirmar-recepcion-aceptar').on('click', function () {
            var $modal = $('#modalConfirmarRecepcionDiferencias');
            var $btn = $(this);
            var hecho = false;
            var continuar = function () {
                if (hecho) {
                    return;
                }
                hecho = true;
                $btn.prop('disabled', false);
                if (window.recepcionProveedorConfirmarAlGuardar || !$('#form-recepcion-confirmar').length) {
                    enviarGuardarYConfirmarRecepcion();
                    return;
                }
                enviarConfirmacionRecepcion($('#form-recepcion-confirmar'));
            };
            $btn.prop('disabled', true);
            $modal.one('hidden.bs.modal', continuar);
            $modal.modal('hide');
            window.setTimeout(continuar, 400);
        });
    }

    function actualizarMotivoRechazoFila(idx) {
        var $tr = $lineaPorIdx(idx);
        var $sub = $motivoRechazoPorIdx(idx);
        if (!$tr.length || !$sub.length) {
            return;
        }
        var rech = parseFloat($tr.find('.item-cant-rechazada').val()) || 0;
        if (rech > 0.000001) {
            $sub.show();
            $tr.addClass('table-danger');
        } else {
            $sub.hide();
            if (!$sub.find('.item-motivo-rechazo').prop('readonly')) {
                $sub.find('.item-motivo-rechazo').val('');
            }
            if (itemsActuales[idx]) {
                itemsActuales[idx].motivorechazo = '';
            }
            var item = itemsActuales[idx];
            var precioOc = precioOcItem(item);
            var precioRec = precioEfectivoLinea(item);
            var cantDiff = lineaTieneDiferenciaCantidad(item);
            if (!lineaTieneDiferenciaPrecio(precioOc, precioRec) && !cantDiff
                && item && item.tipo_linea !== 'EXTRA' && item.tipo_linea !== 'SUSTITUTO') {
                $tr.removeClass('table-danger table-warning');
            } else if (lineaTieneDiferenciaPrecio(precioOc, precioRec) || cantDiff) {
                $tr.removeClass('table-danger').addClass('table-warning');
            }
        }
    }

    function actualizarComentarioPrecioFila(idx) {
        var $tr = $lineaPorIdx(idx);
        var $sub = $comentarioPorIdx(idx);
        if (!$tr.length || !$sub.length) {
            return;
        }
        var item = itemsActuales[idx];
        var precioOc = precioOcItem(item);
        var precioRec = precioEfectivoLinea(item);
        var diff = lineaTieneDiferenciaPrecio(precioOc, precioRec);
        if (diff) {
            $sub.show();
            $tr.addClass('table-warning');
        } else {
            $sub.hide();
            if (!$sub.find('.item-comentario-precio').prop('readonly')) {
                $sub.find('.item-comentario-precio').val('');
            }
            if (item && item.tipo_linea !== 'EXTRA' && item.tipo_linea !== 'SUSTITUTO') {
                if (!lineaTieneDiferenciaCantidad(item)) {
                    $tr.removeClass('table-warning');
                }
            }
        }
    }

    function recalcularLinea($tr, item) {
        var rawCant = $tr.find('.item-cantidad').val();
        var cant = parseFloat(rawCant) || 0;
        var stockTxt = (noPrecargarCantidadRecibida() && String(rawCant || '').trim() === '')
            ? ''
            : formatearCantidadStock(cant * coefEfectivo(item));
        var coef = coefEfectivo(item);
        $tr.find('[name*="[coeficienteconversion]"]').val(coef);
        $tr.find('.conv-coef').text('×' + coef);
        $tr.find('.conv-compra-um').text(umCompraLinea(item));
        $tr.find('.conv-stock-um').text(umStockLinea(item));
        $tr.find('.item-cant-stock').text(stockTxt);
        $tr.find('.um-compra-suffix').text(umCompraLinea(item));
        $tr.find('.input-qty-um-recepcion').attr('title', 'Unidad del remito: ' + umCompraLinea(item));
        $tr.find('.celda-conversion-recepcion').attr('title',
            'Cantidades en ' + umCompraLinea(item) + ' (remito). Al confirmar: stock = cantidad × '
            + coef + ' → ' + umStockLinea(item));
        actualizarImporteLineaEnFila($tr, item);
    }

    window.recepcionProveedorRefrescarLinea = function (idx) {
        var item = itemsActuales[idx];
        var $tr = $lineaPorIdx(idx);
        if (item && $tr.length) {
            recalcularLinea($tr, item);
        }
    };

    function recalcularTodasLasLineas() {
        itemsActuales.forEach(function (item, idx) {
            var $tr = $lineaPorIdx(idx);
            if ($tr.length) {
                recalcularLinea($tr, item);
                $tr.find('.item-deposito-texto').html(depositoLineaTexto(item));
                $tr.find('[name*="[deposito_id]"]').val(depositoLinea(item) > 0 ? depositoLinea(item) : '');
            }
        });
    }

    function monedaIdItem(item, idx) {
        var id = parseInt(item && item.moneda_id, 10);
        if (id > 0) {
            return id;
        }
        if (idx > 0 && itemsActuales[0]) {
            id = parseInt(itemsActuales[0].moneda_id, 10);
            if (id > 0) {
                return id;
            }
        }

        return 1;
    }

    function cotizacionItem(item, idx) {
        var cot = parseFloat(item && item.cotizacion);
        if (cot > 0) {
            return cot;
        }
        if (typeof idx === 'number' && idx > 0 && itemsActuales[0]) {
            cot = parseFloat(itemsActuales[0].cotizacion);
            if (cot > 0) {
                return cot;
            }
        }

        return 1;
    }

    function fechaRecepcionForm() {
        return (($('#fecha').val() || $('input[name="fecha"]').val() || '') + '').substring(0, 10);
    }

    function sincronizarCotizacionDom(idx) {
        var item = itemsActuales[idx];
        if (!item) {
            return;
        }
        var cot = parseFloat(item.cotizacion);
        if (!(cot > 0)) {
            cot = 1;
            item.cotizacion = cot;
        }
        var $tr = $('#tbody-items-recepcion tr.item-recepcion-linea[data-idx="' + idx + '"]');
        if (!$tr.length) {
            return;
        }
        $tr.find('.item-cotizacion').val(cot);
        $tr.find('input[name="items[' + idx + '][cotizacion]"]').val(cot);
    }

    /**
     * Cotización venta del día (cron BNA) por moneda y fecha de recepción.
     * Agrupa por moneda para minimizar requests.
     */
    function refrescarCotizacionesDia(cb, soloSiFalta) {
        if (window.recepcionProveedorSoloLectura || esModoDevolucion()) {
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }
        var fecha = fechaRecepcionForm();
        if (!fecha || !itemsActuales.length) {
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }

        var porMoneda = {};
        itemsActuales.forEach(function (item, idx) {
            var mid = parseInt(item.moneda_id, 10) || 1;
            var cotActual = parseFloat(item.cotizacion);
            if (soloSiFalta && cotActual > 1.0001) {
                return;
            }
            if (!porMoneda[mid]) {
                porMoneda[mid] = [];
            }
            porMoneda[mid].push(idx);
        });

        var monedas = Object.keys(porMoneda);
        if (!monedas.length) {
            itemsActuales.forEach(function (_item, idx) {
                sincronizarCotizacionDom(idx);
            });
            actualizarTotalRecepcion();
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }

        var pending = monedas.length;
        monedas.forEach(function (midStr) {
            var mid = parseInt(midStr, 10);
            $.getJSON(carpetaBase + '/stock/recepcion-proveedor/api/cotizacion-moneda-fecha', {
                fecha: fecha,
                moneda_id: mid
            })
                .done(function (res) {
                    var cot = parseFloat(res && res.cotizacion);
                    if (!(cot > 0)) {
                        cot = 1;
                    }
                    (porMoneda[midStr] || []).forEach(function (idx) {
                        if (itemsActuales[idx]) {
                            itemsActuales[idx].cotizacion = cot;
                        }
                    });
                })
                .fail(function () {
                    (porMoneda[midStr] || []).forEach(function (idx) {
                        if (itemsActuales[idx] && !(parseFloat(itemsActuales[idx].cotizacion) > 0)) {
                            itemsActuales[idx].cotizacion = 1;
                        }
                    });
                })
                .always(function () {
                    pending -= 1;
                    if (pending <= 0) {
                        itemsActuales.forEach(function (_item, idx) {
                            sincronizarCotizacionDom(idx);
                        });
                        actualizarTotalRecepcion();
                        if (typeof cb === 'function') {
                            cb();
                        }
                    }
                });
        });
    }

    function refrescarCotizacionLinea(idx, cb) {
        if (window.recepcionProveedorSoloLectura || esModoDevolucion()) {
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }
        var item = itemsActuales[idx];
        if (!item) {
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }
        var mid = parseInt(item.moneda_id, 10) || 1;
        var fecha = fechaRecepcionForm();
        if (!fecha) {
            sincronizarCotizacionDom(idx);
            actualizarTotalRecepcion();
            if (typeof cb === 'function') {
                cb();
            }
            return;
        }
        $.getJSON(carpetaBase + '/stock/recepcion-proveedor/api/cotizacion-moneda-fecha', {
            fecha: fecha,
            moneda_id: mid
        })
            .done(function (res) {
                var cot = parseFloat(res && res.cotizacion);
                item.cotizacion = cot > 0 ? cot : 1;
            })
            .fail(function () {
                if (!(parseFloat(item.cotizacion) > 0)) {
                    item.cotizacion = 1;
                }
            })
            .always(function () {
                sincronizarCotizacionDom(idx);
                actualizarTotalRecepcion();
                if (typeof cb === 'function') {
                    cb();
                }
            });
    }

    function abreviaturaMoneda(monedaId) {
        var id = parseInt(monedaId, 10);
        var monedas = window.recepcionProveedorMonedas || [];
        for (var i = 0; i < monedas.length; i++) {
            if (parseInt(monedas[i].id, 10) === id) {
                return monedas[i].abreviatura || String(id);
            }
        }

        return String(id);
    }

    var sincronizandoImporteLinea = false;
    var sincronizandoModalLineaPrecio = false;

    function precioOcItem(item) {
        if (!item) {
            return 0;
        }
        if (item.precio_ordencompra != null && item.precio_ordencompra !== '') {
            return parseFloat(item.precio_ordencompra) || 0;
        }

        return parseFloat(item.precio || 0) || 0;
    }

    function redondearImporteLinea(n) {
        return Math.round((parseFloat(n) || 0) * 100) / 100;
    }

    function redondearPrecioUnitario(n) {
        return Math.round((parseFloat(n) || 0) * 1000000) / 1000000;
    }

    function actualizarImporteLineaEnFila($tr, item) {
        if (!$tr || !$tr.length || !item) {
            return;
        }
        var importe = importeLineaRecepcion(item);
        sincronizandoImporteLinea = true;
        $tr.find('.item-importe-linea').val(importe.toFixed(2));
        $tr.find('.item-importe-linea-text').text(formatearImporteRecepcion(importe));
        sincronizandoImporteLinea = false;
    }

    function sincronizarPrecioDesdeImporte(item, importe, cantidad) {
        cantidad = parseFloat(cantidad) || 0;
        importe = redondearImporteLinea(importe);
        var base = cantidad * factorPesoBulto(item);
        if (base > 0.000001) {
            item.precio = redondearPrecioUnitario(importe / base);
        } else {
            item.precio = 0;
        }

        return importe;
    }

    function aplicarPreciosLinea(idx, cantidad, precio, importeOpcional, comentarioPrecio, precioSolicitado) {
        var item = itemsActuales[idx];
        var $tr = $lineaPorIdx(idx);
        if (!item || !$tr.length) {
            return;
        }

        item.cantidad = parseFloat(cantidad) || 0;
        if (importeOpcional !== undefined && importeOpcional !== null && !isNaN(importeOpcional)) {
            sincronizarPrecioDesdeImporte(item, importeOpcional, item.cantidad);
        } else {
            item.precio = redondearPrecioUnitario(precio);
        }

        if (precioSolicitado !== undefined && precioSolicitado !== null) {
            item.precio_solicitado = redondearPrecioUnitario(precioSolicitado);
        } else {
            sincronizarPrecioSolicitadoDesdeEdicion(item);
        }

        if (comentarioPrecio !== undefined) {
            item.comentario_precio = comentarioPrecio;
        }

        $tr.find('.item-cantidad').val(textoInputCantidadRecibida(item.cantidad));
        $tr.find('.item-precio').val(item.precio);
        $tr.find('.item-precio-solicitado').val(
            item.precio_solicitado != null && item.precio_solicitado !== '' ? item.precio_solicitado : ''
        );
        var $subComent = $comentarioPorIdx(idx);
        if ($subComent.length) {
            $subComent.find('.item-comentario-precio').val(item.comentario_precio || '');
        }
        actualizarImporteLineaEnFila($tr, item);
        recalcularLinea($tr, item);
        actualizarComentarioPrecioFila(idx);
        actualizarMotivoRechazoFila(idx);
        actualizarTotalRecepcion();
        if (!puedeModificarPrecioRecepcion()) {
            var $celdaPrecio = $tr.find('td').eq(esModoDevolucion() ? 6 : 7);
            if ($celdaPrecio.length) {
                $celdaPrecio.html(htmlCeldaPrecioUnitario(item, idx, false));
            }
        }
    }

    function puedeModificarPrecioRecepcion() {
        return !!window.recepcionProveedorPuedeModificarPrecio;
    }

    /**
     * Sin permiso de precio la grilla igual se puede editar (OC anual / factura del mes).
     * El backend solo conserva esa diferencia si viaja en precio_solicitado.
     */
    function sincronizarPrecioSolicitadoDesdeEdicion(item) {
        if (!item) {
            return;
        }
        if (puedeModificarPrecioRecepcion()) {
            item.precio_solicitado = null;
            return;
        }
        var precio = redondearPrecioUnitario(item.precio);
        item.precio = precio;
        item.precio_solicitado = precio;
    }

    function actualizarPrecioSolicitadoEnFila($tr, item) {
        sincronizarPrecioSolicitadoDesdeEdicion(item);
        if ($tr && $tr.length) {
            $tr.find('.item-precio-solicitado').val(
                item.precio_solicitado != null && item.precio_solicitado !== '' ? item.precio_solicitado : ''
            );
        }
    }

    function puedeAgregarArticuloExtraRecepcion() {
        return !!window.recepcionProveedorPuedeAgregarArticuloExtra;
    }

    function precioEfectivoLinea(item) {
        if (puedeModificarPrecioRecepcion()) {
            return parseFloat(item.precio || 0) || 0;
        }
        var solicitado = item.precio_solicitado != null && item.precio_solicitado !== ''
            ? parseFloat(item.precio_solicitado)
            : null;
        if (solicitado !== null && !isNaN(solicitado) && solicitado > 0) {
            return solicitado;
        }

        return parseFloat(item.precio || 0) || 0;
    }

    function htmlCeldaPrecioUnitario(item, idx, soloLectura) {
        var precioOc = parseFloat(item.precio_ordencompra != null ? item.precio_ordencompra : item.precio) || 0;
        var precio = parseFloat(item.precio || 0) || precioOc;
        var precioSolicitado = item.precio_solicitado != null && item.precio_solicitado !== ''
            ? parseFloat(item.precio_solicitado)
            : null;
        var precioMostrar = precio;
        if (!puedeModificarPrecioRecepcion() && precioSolicitado !== null && !isNaN(precioSolicitado)
            && Math.abs(precioSolicitado - precioOc) >= 0.0001) {
            precioMostrar = precioSolicitado;
        }
        var solHidden = '';
        if (!puedeModificarPrecioRecepcion()) {
            solHidden = precioSolicitado !== null && !isNaN(precioSolicitado)
                ? precioSolicitado
                : precioMostrar;
        }
        var htmlOc = '';
        if (!puedeModificarPrecioRecepcion() && precioOc > 0 && Math.abs(precioMostrar - precioOc) >= 0.0001) {
            htmlOc = '<small class="d-block text-muted text-right" title="Precio original de la OC">'
                + 'OC: ' + formatearImporteRecepcion(precioOc) + '</small>';
        }

        if (soloLectura) {
            return '<span class="text-right d-block item-precio-text">' + formatearImporteRecepcion(precioMostrar) + '</span>'
                + '<input type="hidden" class="item-precio" name="items[' + idx + '][precio]" value="' + precioMostrar + '">'
                + htmlOc
                + '<input type="hidden" class="item-precio-solicitado" name="items[' + idx + '][precio_solicitado]" value="'
                + solHidden + '">';
        }

        return '<input type="number" step="0.000001" min="0" class="form-control form-control-sm text-right item-precio input-precio-recepcion" name="items[' + idx + '][precio]" value="' + precioMostrar + '">'
            + '<input type="hidden" class="item-precio-solicitado" name="items[' + idx + '][precio_solicitado]" value="' + solHidden + '">'
            + htmlOc;
    }

    function htmlCeldaImporteLinea(item, idx, soloLectura) {
        var importe = importeLineaRecepcion(item);
        var html = '<div class="celda-importe-linea">';
        var importeSoloLectura = soloLectura;
        if (importeSoloLectura) {
            html += '<div class="d-flex align-items-center justify-content-end">';
            html += '<span class="item-importe-linea-text font-weight-bold mr-1">' + formatearImporteRecepcion(importe) + '</span>';
            html += '<button type="button" class="btn btn-sm btn-info btn-linea-precio-modal" data-idx="' + idx + '" title="Ver detalle de precios">';
            html += '<span class="fa fa-calculator"></span></button>';
            html += '</div>';
        } else {
            html += '<div class="input-group input-group-sm input-importe-grupo-recepcion">';
            html += '<input type="number" step="0.01" min="0" class="form-control text-right item-importe-linea input-importe-linea-recepcion font-weight-bold" value="' + importe.toFixed(2) + '" title="Total línea (doble clic para detalle)">';
            html += '<div class="input-group-append">';
            html += '<button type="button" class="btn btn-info btn-linea-precio-modal" data-idx="' + idx + '" title="Detalle de precios">';
            html += '<span class="fa fa-calculator"></span></button>';
            html += '</div></div>';
        }
        html += '</div>';

        return html;
    }

    function actualizarAvisoDiffModalLineaPrecio(precioOc, precioRec) {
        var $aviso = $('#modal-linea-precio-diff-aviso');
        var $wrapComent = $('#modal-linea-precio-comentario-wrap');
        var soloLectura = !!window.recepcionProveedorSoloLectura;
        var diff = lineaTieneDiferenciaPrecio(precioOc, precioRec);
        if ($aviso.length) {
            if (diff) {
                $aviso.removeClass('d-none').text('El precio de recepción difiere del precio de la OC. Indique el motivo antes de aplicar.');
            } else {
                $aviso.addClass('d-none').text('');
            }
        }
        if ($wrapComent.length) {
            if (diff && !soloLectura) {
                $wrapComent.removeClass('d-none');
            } else {
                $wrapComent.addClass('d-none');
                if (!diff && !soloLectura) {
                    $('#modal-linea-comentario-precio').val('');
                }
            }
        }
    }

    function abrirModalLineaPrecio(idx) {
        var item = itemsActuales[idx];
        if (!item || !$('#modalRecepcionLineaPrecio').length) {
            return;
        }

        var soloLectura = !!window.recepcionProveedorSoloLectura;
        var precioOc = precioOcItem(item);
        var precioMostrar = puedeModificarPrecioRecepcion()
            ? (parseFloat(item.precio || 0) || 0)
            : precioOc;
        var precioSolicitado = item.precio_solicitado != null && item.precio_solicitado !== ''
            ? parseFloat(item.precio_solicitado)
            : precioMostrar;
        $('#modal-linea-precio-idx').val(idx);
        $('#modalRecepcionLineaPrecioTitulo').text('Precios de la línea ' + (idx + 1));
        $('#modal-linea-precio-subtitulo').text(
            (item.sku || '') + (item.descripcion ? ' — ' + item.descripcion : '')
        );
        $('#modalRecepcionLineaPrecio').data('precio-oc', precioOc);
        $('#modal-linea-precio-oc').val(formatearImporteRecepcion(precioOc));
        $('#modal-linea-um-compra').text(umCompraLinea(item));
        $('#modal-linea-cantidad').val(parseFloat(item.cantidad || 0) || 0).prop('readonly', soloLectura);
        var $lblPrecioUnit = $('#modal-linea-precio-unit-label');
        if ($lblPrecioUnit.length) {
            $lblPrecioUnit.text(
                puedeModificarPrecioRecepcion() || soloLectura
                    ? 'Precio recepción (unit.)'
                    : 'Precio factura/remito (unit.)'
            );
        }
        $('#modal-linea-precio-unit').val(
            puedeModificarPrecioRecepcion() || soloLectura ? precioMostrar : precioSolicitado
        ).prop('readonly', soloLectura);
        $('#modal-linea-importe').val(importeLineaRecepcion(item).toFixed(2)).prop('readonly', soloLectura);
        $('#modal-linea-comentario-precio').val(item.comentario_precio || '').prop('readonly', soloLectura);
        $('#btn-modal-linea-precio-aplicar').toggle(!soloLectura);
        actualizarAvisoDiffModalLineaPrecio(
            precioOc,
            puedeModificarPrecioRecepcion() || soloLectura ? precioMostrar : precioSolicitado
        );
        $('#modalRecepcionLineaPrecio').modal('show');
    }

    function aplicarModalLineaPrecio() {
        if (window.recepcionProveedorSoloLectura) {
            return;
        }
        var idx = parseInt($('#modal-linea-precio-idx').val(), 10);
        if (isNaN(idx)) {
            return;
        }
        var cant = parseFloat($('#modal-linea-cantidad').val()) || 0;
        var precioIngresado = parseFloat($('#modal-linea-precio-unit').val()) || 0;
        var importe = parseFloat($('#modal-linea-importe').val());
        var precioOc = parseFloat($('#modalRecepcionLineaPrecio').data('precio-oc')) || 0;
        var comentario = $.trim($('#modal-linea-comentario-precio').val() || '');
        var item = itemsActuales[idx] || {};
        var precio = precioIngresado;
        var precioSolicitado = null;

        if (!puedeModificarPrecioRecepcion()) {
            precio = precioIngresado;
            precioSolicitado = precioIngresado;
            if (lineaTieneDiferenciaPrecio(precioOc, precioSolicitado) && comentario === '') {
                alert('Indique el motivo de la diferencia de precio respecto a la OC.');
                $('#modal-linea-comentario-precio').trigger('focus');
                return;
            }
            item.precio_solicitado = precioSolicitado;
        } else if (lineaTieneDiferenciaPrecio(precioOc, precio) && comentario === '') {
            alert('Indique el motivo de la diferencia de precio respecto a la OC.');
            $('#modal-linea-comentario-precio').trigger('focus');
            return;
        }

        aplicarPreciosLinea(idx, cant, precio, importe, comentario, precioSolicitado);
        $('#modalRecepcionLineaPrecio').modal('hide');
    }

    function factorPesoBulto(item) {
        if (!window.recepcionProveedorPesoBulto || !item) {
            return 1;
        }
        var peso = parseFloat(item.peso_bulto || 0) || 0;

        return peso > 0 ? peso : 1;
    }

    function importeLineaRecepcion(item) {
        var cant = parseFloat(item.cantidad || 0) || 0;
        var precio = precioEfectivoLinea(item);

        return Math.round(cant * factorPesoBulto(item) * precio * 100) / 100;
    }

    function formatearImporteRecepcion(n) {
        return (parseFloat(n) || 0).toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function tipoArticuloCigarrilloId() {
        var id = parseInt(window.recepcionProveedorTipoarticuloCigarrilloId, 10);
        return id > 0 ? id : null;
    }

    function lineaEsCigarrilloRecibida(item) {
        var tipoCig = tipoArticuloCigarrilloId();
        if (!tipoCig || !item) {
            return false;
        }
        if (parseInt(item.tipoarticulo_id, 10) !== tipoCig) {
            return false;
        }
        if (esModoDevolucion()) {
            return false;
        }
        if (accionLineaItem(item) === 'PENDIENTE') {
            return false;
        }
        return (parseFloat(item.cantidad || 0) || 0) > 0.000001;
    }

    function recepcionHayCigarrillosRecibidos() {
        return (itemsActuales || []).some(function (item) {
            return lineaEsCigarrilloRecibida(item);
        });
    }

    function actualizarCampoImpuestoInterno() {
        var $wrap = $('#recepcion-impuesto-interno-wrap');
        if (!$wrap.length || window.recepcionProveedorSoloLectura && !$wrap.find('#recepcion-impuesto-interno').length) {
            if ($wrap.length) {
                $wrap.toggle(recepcionHayCigarrillosRecibidos());
            }
            return;
        }
        var visible = recepcionHayCigarrillosRecibidos();
        $wrap.toggle(visible);
        var $input = $('#recepcion-impuesto-interno');
        if ($input.length) {
            $input.prop('required', visible);
            if (!visible) {
                $input.val('');
            }
        }
    }

    function validarImpuestoInternoCigarrillos() {
        if (esModoDevolucion() || !recepcionHayCigarrillosRecibidos()) {
            return null;
        }
        var $input = $('#recepcion-impuesto-interno');
        if (!$input.length) {
            return null;
        }
        var raw = $.trim($input.val());
        if (raw === '') {
            return 'Indique el impuesto interno de la factura (hay l\u00edneas con cigarrillos recibidos).';
        }
        var valor = parseFloat(raw.replace(',', '.'));
        if (isNaN(valor) || valor < 0) {
            return 'El impuesto interno debe ser un importe num\u00e9rico mayor o igual a cero.';
        }
        return null;
    }

    function actualizarTotalRecepcion() {
        var $total = $('#recepcion-total-recepcion');
        if (!$total.length) {
            return;
        }

        var totalesPorMoneda = {};
        (itemsActuales || []).forEach(function (item) {
            var importe = importeLineaRecepcion(item);
            if (Math.abs(importe) < 0.000001) {
                return;
            }
            var monedaId = parseInt(item.moneda_id, 10) || monedaIdItem(item, 0);
            totalesPorMoneda[monedaId] = (totalesPorMoneda[monedaId] || 0) + importe;
        });

        var claves = Object.keys(totalesPorMoneda);
        if (!claves.length) {
            $total.text('—');
            return;
        }

        var partes = claves.map(function (monedaId) {
            var total = Math.round(totalesPorMoneda[monedaId] * 100) / 100;
            return abreviaturaMoneda(monedaId) + ' ' + formatearImporteRecepcion(total);
        });

        $total.text(partes.join(' · '));
        actualizarCampoImpuestoInterno();
    }

    function htmlMonedaCotizacion(item, idx) {
        var monedaId = monedaIdItem(item, idx);
        var cot = cotizacionItem(item, idx);
        item.moneda_id = monedaId;
        item.cotizacion = cot;
        var soloLectura = window.recepcionProveedorSoloLectura || esModoDevolucion();
        var html = '<div class="celda-moneda-cot-recepcion">';
        if (soloLectura) {
            html += '<span class="d-block text-nowrap">' + escHtml(abreviaturaMoneda(monedaId)) + '</span>';
            html += '<span class="d-block text-muted small">' + cot + '</span>';
            html += '<input type="hidden" name="items[' + idx + '][moneda_id]" value="' + monedaId + '">';
            html += '<input type="hidden" name="items[' + idx + '][cotizacion]" value="' + cot + '">';
        } else {
            html += '<select class="form-control form-control-sm item-moneda" name="items[' + idx + '][moneda_id]">';
            (window.recepcionProveedorMonedas || []).forEach(function (m) {
                var mid = parseInt(m.id, 10);
                html += '<option value="' + mid + '"' + (mid === monedaId ? ' selected' : '') + '>' + escHtml(m.abreviatura || mid) + '</option>';
            });
            html += '</select>';
            html += '<input type="number" step="0.000001" min="0.000001" class="form-control form-control-sm item-cotizacion" name="items[' + idx + '][cotizacion]" value="' + cot + '" title="Cotizaci&oacute;n">';
        }
        html += '</div>';

        return html;
    }

    function textoFechaEntregaLinea(item) {
        var raw = String((item && item.fechaentrega) || '').trim();
        var m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!m || raw.indexOf('0000-00-00') === 0) {
            return '';
        }

        return m[3] + '/' + m[2] + '/' + m[1];
    }

    function htmlFechaEntregaLinea(item) {
        var txt = textoFechaEntregaLinea(item);
        if (!txt) {
            return '';
        }

        return '<small class="item-fecha-entrega d-block" title="Fecha de entrega de la l&iacute;nea">ent. ' + escHtml(txt) + '</small>';
    }

    function formatearCantidadOc(n) {
        var v = parseFloat(n);
        if (isNaN(v)) {
            return '—';
        }
        return String(v).replace(/\.?0+$/, function (m) {
            return m.indexOf('.') === 0 ? '' : m;
        }) || '0';
    }

    function htmlBadgeSaldoOc(item) {
        var oc = parseFloat(item.cantidad_oc);
        if (isNaN(oc)) {
            return '<span class="badge badge-light">Cant. OC: &mdash;</span>';
        }
        var yaRec = cantidadYaRecibidaOc(item);
        var pend = Math.max(0, oc - yaRec);
        var html = '<span class="badge badge-light">Pedida: ' + formatearCantidadOc(oc) + '</span>';
        if (yaRec > 0.000001) {
            html += ' <span class="badge badge-info">Ingr.: ' + formatearCantidadOc(yaRec) + '</span>';
        }
        if (pend > 0.000001) {
            html += ' <span class="badge badge-warning">Pend.: ' + formatearCantidadOc(pend) + '</span>';
        }

        return html;
    }

    function fechaVtoInput(item) {
        var v = item && item.fecha_vto ? String(item.fecha_vto) : '';
        var m = v.match(/^(\d{4}-\d{2}-\d{2})/);
        return m ? m[1] : '';
    }

    function htmlCeldasLote(item, idx, soloLectura) {
        if (!window.recepcionProveedorGrabaLoteAnita) {
            return '';
        }
        var ro = soloLectura ? ' readonly' : '';
        var lote = escHtml(item.lote_proveedor || '');
        var html = '<td class="align-middle">';
        html += '<input type="text" maxlength="14" class="form-control form-control-sm item-lote-proveedor" name="items[' + idx + '][lote_proveedor]" value="' + lote + '" title="Lote del proveedor"' + ro + '>';
        html += '</td>';
        html += '<td class="align-middle">';
        html += '<input type="date" class="form-control form-control-sm item-fecha-vto" name="items[' + idx + '][fecha_vto]" value="' + fechaVtoInput(item) + '" title="Vencimiento del lote"' + ro + '>';
        html += '</td>';
        return html;
    }

    function htmlCeldaCantidadOc(item) {
        var oc = parseFloat(item.cantidad_oc);
        if (isNaN(oc)) {
            return '—';
        }
        var yaRec = cantidadYaRecibidaOc(item);
        var pend = Math.max(0, oc - yaRec);
        var html = '<span class="d-block font-weight-bold">' + formatearCantidadOc(oc) + '</span>';
        html += '<small class="text-muted d-block">pedida</small>';
        if (yaRec > 0.000001) {
            html += '<small class="text-info d-block">ingr. ' + formatearCantidadOc(yaRec) + '</small>';
        }
        if (pend > 0.000001) {
            html += '<small class="text-warning d-block">pend. ' + formatearCantidadOc(pend) + '</small>';
        }

        return html;
    }

    function htmlCamposOcultosLinea(item, idx, depId, tipo) {
        item.moneda_id = monedaIdItem(item, idx);
        item.cotizacion = cotizacionItem(item, idx);
        var html = '';
        html += '<input type="hidden" name="items[' + idx + '][deposito_id]" value="' + (depId > 0 ? depId : '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][tipo_linea]" value="' + escHtml(tipo) + '">';
        html += '<input type="hidden" name="items[' + idx + '][cantidad_oc]" value="' + (item.cantidad_oc != null ? item.cantidad_oc : '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][cantidad_recibida]" value="' + (item.cantidad_recibida != null ? item.cantidad_recibida : '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ordencompra_articulo_id]" value="' + (item.ordencompra_articulo_id || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ordencompra_articulo_sustituido_id]" value="' + (item.ordencompra_articulo_sustituido_id || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][descuento]" value="' + (item.descuento || 0) + '">';
        html += '<input type="hidden" name="items[' + idx + '][centrocosto_id]" value="' + (item.centrocosto_id || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][penvp_orden]" value="' + (item.penvp_orden || item.orden || idx + 1) + '">';
        html += '<input type="hidden" name="items[' + idx + '][penvp_nro_interno]" value="' + (item.penvp_nro_interno || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ocr_codigo_proveedor]" value="' + escHtml(item.ocr_codigo_proveedor || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ocr_descripcion_proveedor]" value="' + escHtml(item.ocr_descripcion_proveedor || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ocr_codigobarra]" value="' + escHtml(item.ocr_codigobarra || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][ocr_unidad_compra]" value="' + escHtml(item.ocr_unidad_compra || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][unidadmedida_id]" value="' + (parseInt(item.unidadmedida_id, 10) || '') + '">';
        html += '<input type="hidden" name="items[' + idx + '][coeficienteconversion]" value="' + coefEfectivo(item) + '">';
        html += '<input type="hidden" name="items[' + idx + '][precio_ordencompra]" value="' + (item.precio_ordencompra != null ? item.precio_ordencompra : '') + '">';
        html += '<input type="hidden" class="item-color-id" name="items[' + idx + '][color_id]" value="' + (item.color_id || '') + '">';
        html += '<input type="hidden" class="item-talle-id" name="items[' + idx + '][talle_id]" value="' + (item.talle_id || '') + '">';
        html += '<input type="hidden" class="item-maneja-stock-color-talle" name="items[' + idx + '][maneja_stock_color_talle]" value="' + (itemManejaColorTalle(item) ? '1' : '0') + '">';
        if (esModoDevolucion()) {
            html += '<input type="hidden" name="items[' + idx + '][cantidad_rechazada]" value="0">';
            if (item.cantidad_recepcionada_origen != null && item.cantidad_recepcionada_origen !== '') {
                html += '<input type="hidden" name="items[' + idx + '][cantidad_recepcionada_origen]" value="' + (parseFloat(item.cantidad_recepcionada_origen) || 0) + '">';
            }
        }
        sincronizarAccionEnItem(item);
        html += '<input type="hidden" class="item-accion-linea-oc" name="items[' + idx + '][accion_linea_oc]" value="' + escHtml(accionLineaItem(item)) + '">';
        html += '<input type="hidden" class="item-fl-cerrar-linea-oc" name="items[' + idx + '][fl_cerrar_linea_oc]" value="' + (accionLineaItem(item) === 'CERRAR' ? '1' : '0') + '">';

        return html;
    }

    function actualizarLinksArticuloGrilla() {
        if (typeof actualizarLinkEditarArticulo !== 'function') {
            return;
        }
        $('#tbody-items-recepcion tr.item-recepcion-linea').each(function () {
            var articuloId = parseInt($(this).find('.articulo_id').val(), 10) || 0;
            actualizarLinkEditarArticulo($(this), articuloId);
        });
    }

    function renderItems(items) {
        itemsActuales = items || [];
        window.itemsActualesRecepcion = itemsActuales;
        var $tbody = $('#tbody-items-recepcion');
        $tbody.empty();
        if (!itemsActuales.length) {
            actualizarTotalRecepcion();
            actualizarCampoImpuestoInterno();
            return;
        }
        itemsActuales.forEach(function (item, idx) {
            var precioOc = parseFloat(item.precio_ordencompra != null ? item.precio_ordencompra : item.precio || 0);
            var precioRec = parseFloat(item.precio || 0);
            var precioDiff = lineaTieneDiferenciaPrecio(precioOc, precioRec);
            var cantDiff = lineaTieneDiferenciaCantidad(item);
            var cantRech = parseFloat(item.cantidad_rechazada || 0) || 0;
            var accion = accionLineaItem(item);
            var tipo = item.tipo_linea || 'OC';
            var rowClass = (precioDiff || cantDiff || tipo === 'EXTRA' || tipo === 'SUSTITUTO') ? 'table-warning' : '';
            if (accion === 'CERRAR') {
                rowClass = 'table-secondary';
            }
            if (accion === 'PENDIENTE' && lineaEsDeOc(item)) {
                rowClass = 'text-muted';
            }
            if (cantRech > 0.000001) {
                rowClass = 'table-danger';
            }
            var extraClass = tipo === 'EXTRA' ? ' item-recepcion-extra' : '';
            var coef = coefEfectivo(item);
            var umCompra = umCompraLinea(item);
            var depId = depositoLinea(item);
            var soloLectura = window.recepcionProveedorSoloLectura;
            var soloLecturaCantidad = soloLectura && !esModoDevolucion();
            var soloLecturaOtros = soloLectura || esModoDevolucion();
            var maxDevolucion = parseFloat(item.cantidad_recepcionada_origen || 0) || 0;
            var html = '<tr class="item-recepcion-linea' + extraClass + ' ' + rowClass + '" data-idx="' + idx + '"' + attrOcultableRestoOc(item) + '>';
            html += '<td class="align-middle">' + (idx + 1) + htmlCamposOcultosLinea(item, idx, depId, tipo) + '</td>';
            html += htmlCeldaTra(item, idx);
            html += '<td class="align-middle">' + htmlCeldaArticulo(item, idx) + '</td>';
            html += '<td class="align-middle"><input type="text" class="descripcionarticulo form-control form-control-sm" value="' + escHtml(item.descripcion || '') + '" readonly title="' + escHtml(item.descripcion || '') + '">';
            html += htmlFechaEntregaLinea(item);
            html += '</td>';
            html += htmlCeldasLote(item, idx, soloLectura);
            html += htmlCeldasColorTalle(item, idx, tipo, soloLecturaOtros);
            html += '<td class="text-right align-middle">';
            if (esModoDevolucion()) {
                html += '<span class="d-block">' + (maxDevolucion > 0 ? maxDevolucion : '—') + '</span>';
                html += '<small class="text-muted">disponible</small>';
            } else {
                html += htmlCeldaCantidadOc(item);
            }
            html += '</td>';
            html += '<td class="align-middle">';
            html += htmlInputCantidadConUm('item-cantidad input-qty-recepcion', 'items[' + idx + '][cantidad]', textoInputCantidadRecibida(item.cantidad), umCompra, soloLecturaCantidad);
            if (esModoDevolucion() && maxDevolucion > 0) {
                html += '<small class="text-muted d-block">m&aacute;x. ' + maxDevolucion + '</small>';
            }
            html += '</td>';
            if (window.recepcionProveedorPesoBulto) {
                var pesoValor = item.peso_bulto != null && item.peso_bulto !== '' ? item.peso_bulto : '';
                html += '<td class="align-middle">';
                html += '<input type="number" step="0.000001" min="0" class="form-control form-control-sm text-right item-peso-bulto" name="items[' + idx + '][peso_bulto]" value="' + pesoValor + '" ' + (soloLectura ? 'readonly' : '') + ' title="Peso de cada bulto. El total es bultos &times; peso &times; precio.">';
                html += '</td>';
            }
            if (!esModoDevolucion()) {
                html += '<td class="align-middle">' + htmlInputCantidadConUm('item-cant-rechazada input-qty-rech-recepcion', 'items[' + idx + '][cantidad_rechazada]', (item.cantidad_rechazada || 0), umCompra, soloLectura) + '</td>';
            }
            html += '<td class="align-middle">' + htmlCeldaConversion(item, item.cantidad, coef) + '</td>';
            html += '<td class="align-middle">' + htmlCeldaPrecioUnitario(item, idx, soloLecturaOtros) + '</td>';
            html += '<td class="align-middle">' + htmlCeldaImporteLinea(item, idx, soloLecturaOtros) + '</td>';
            html += '<td class="align-middle">' + htmlMonedaCotizacion(item, idx) + '</td>';
            html += '<td class="align-middle"><span class="item-deposito-texto">' + depositoLineaTexto(item) + '</span></td>';
            if (!esModoDevolucion()) {
                html += '<td class="align-middle text-center col-acc-linea">';
                if (!soloLectura && tipo === 'EXTRA' && puedeAgregarArticuloExtraRecepcion()) {
                    html += '<button type="button" class="btn btn-xs btn-danger btn-quitar-linea" data-idx="' + idx + '" title="Quitar l&iacute;nea"><i class="fa fa-trash"></i></button>';
                } else {
                    html += htmlCeldaAccionOc(item, idx, soloLectura);
                }
                html += '</td>';
            }
            html += '</tr>';
            if (mostrarColumnaTra()) {
                html += '<tr class="item-recepcion-tra-detalle d-none" data-idx="' + idx + '"' + attrOcultableRestoOc(item) + '>'
                    + '<td colspan="' + colspanTablaItems() + '">' + htmlDetalleTra(item) + '</td></tr>';
            }
            if (!esModoDevolucion()) {
                html += htmlFilaComentarioPrecio(item, idx, precioDiff || !!item.comentario_precio);
                html += htmlFilaComentarioDiferencia(item, idx, lineaRequiereComentarioDiferencia(item)
                    || lineaEsRecepcionParcialConSaldo(item)
                    || !!item.comentario_diferencia);
                html += htmlFilaMotivoRechazo(item, idx, cantRech > 0.000001 || !!item.motivorechazo);
            }
            $tbody.append(html);
            actualizarEstiloLineaPorAccion(idx);
        });
        actualizarVisibilidadColorTalle();
        actualizarLinksArticuloGrilla();
        actualizarTotalRecepcion();
        actualizarCampoImpuestoInterno();
        aplicarVistaRemitoSurmar();
    }

    function itemManejaColorTalle(item) {
        if (!item) {
            return false;
        }
        if (item.maneja_stock_color_talle === true || item.maneja_stock_color_talle === 1 || item.maneja_stock_color_talle === '1') {
            return true;
        }
        return !!(parseInt(item.color_id, 10) || parseInt(item.talle_id, 10));
    }

    function actualizarVisibilidadColorTalle() {
        var activo = false;
        (itemsActuales || []).forEach(function (item) {
            if (itemManejaColorTalle(item)) {
                activo = true;
            }
        });
        $('#tabla-items-recepcion .ms-col-color-talle').toggle(activo);
    }

    function opcionesSelectColorTalle(lista, placeholder, selectedId) {
        var html = '<option value="">' + placeholder + '</option>';
        var sel = selectedId ? String(selectedId) : '';
        (lista || []).forEach(function (opt) {
            html += '<option value="' + opt.id + '"' + (String(opt.id) === sel ? ' selected' : '') + '>'
                + escHtml(opt.nombre || '') + '</option>';
        });
        return html;
    }

    function htmlCeldasColorTalle(item, idx, _tipo, soloLectura) {
        var maneja = itemManejaColorTalle(item);
        var colorNom = item.color_nombre || '';
        var talleNom = item.talle_nombre || '';
        var colorId = item.color_id || '';
        var talleId = item.talle_id || '';
        var estilo = maneja ? '' : ' style="display:none;"';
        var html = '';

        if (maneja && !soloLectura) {
            html += '<td class="align-middle ms-col-color-talle"' + estilo + '>';
            html += '<select class="form-control form-control-sm item-color-select" data-idx="' + idx + '">';
            html += opcionesSelectColorTalle(window.msColoresOpciones || [], '— Color —', colorId);
            html += '</select></td>';
            html += '<td class="align-middle ms-col-color-talle"' + estilo + '>';
            html += '<select class="form-control form-control-sm item-talle-select" data-idx="' + idx + '">';
            html += opcionesSelectColorTalle(window.msTallesOpciones || [], '— Talle —', talleId);
            html += '</select></td>';
            return html;
        }

        html += '<td class="align-middle ms-col-color-talle small"' + estilo + '>' + escHtml(colorNom || (colorId ? String(colorId) : '—')) + '</td>';
        html += '<td class="align-middle ms-col-color-talle small"' + estilo + '>' + escHtml(talleNom || (talleId ? String(talleId) : '—')) + '</td>';
        return html;
    }

    function cargarOc(mostrarAlertaSiVacio, opciones) {
        opciones = opciones || {};
        var numeroOc = parseInt($('#numero_oc_buscar').val(), 10);
        var ocId = parseInt(opciones.ordencompra_id || $('#ordencompra_id').val(), 10) || 0;
        var forzar = !!opciones.forzar;

        if (!ocId && !numeroOc) {
            if (mostrarAlertaSiVacio !== false) {
                alert('Ingrese número de OC o elíjala desde la búsqueda');
            }
            return;
        }
        if (cargandoOc) {
            return;
        }
        if (!forzar && ultimoNumeroOcCargado === numeroOc && $('#ordencompra_id').val()) {
            return;
        }
        cargandoOc = true;
        var params = ocId ? { ordencompra_id: ocId } : { numero_oc: numeroOc };
        params.fecha = fechaRecepcionForm() || '';
        $.getJSON(carpetaBase + '/stock/recepcion-proveedor/api/precarga-oc', params)
            .done(function (data) {
                ultimoNumeroOcCargado = data.numeroordencompra || numeroOc;
                $('#ordencompra_id').val(data.ordencompra_id);
                $('#numero_oc_buscar').val(data.numeroordencompra || numeroOc);
                $('#proveedor_id').val(data.proveedor_id || '');
                $('#proveedor_nombre').val(data.proveedor_nombre);
                if (typeof window.recepcionProveedorRefrescarFiltroProveedorOc === 'function') {
                    window.recepcionProveedorRefrescarFiltroProveedorOc();
                }
                centrocostoOcActivo = parseInt(data.centrocosto_id, 10) || null;
                if (!centrocostoOcActivo && data.lineas && data.lineas.length) {
                    centrocostoOcActivo = parseInt(data.lineas[0].centrocosto_id, 10) || null;
                }
                sincronizarEmpresaDesdeOc(data);
                sincronizarImportacionDesdeOc(data);
                actualizarAvisoDescuentoOc(data.descuento_ordencompra);
                aplicarPoliticaCantidadPrecarga(data.lineas || []);
                desactivarVistaRemitoSurmar();
                renderItems(data.lineas);
                refrescarCotizacionesDia(null, true);
                actualizarBotonConsultarOc();
            })
            .fail(function (xhr) {
                ultimoNumeroOcCargado = null;
                centrocostoOcActivo = null;
                $('#ordencompra_id').val('');
                sincronizarImportacionDesdeOc({});
                actualizarAvisoDescuentoOc(0);
                actualizarBotonConsultarOc();
                alert(xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error al cargar OC');
            })
            .always(function () {
                cargandoOc = false;
            });
    }

    window.recepcionProveedorCargarOc = cargarOc;

    function initCargaOcPorTeclado() {
        var $numeroOc = $('#numero_oc_buscar');
        if (!$numeroOc.length || $numeroOc.prop('readonly')) {
            return;
        }

        $numeroOc.on('keydown.recepprovOc', function (e) {
            if (e.key === 'Enter' || e.keyCode === 13) {
                e.preventDefault();
                // Enter explícito: siempre recargar desde servidor (precios/cantidades OC pueden haber cambiado).
                cargarOc(true, { forzar: true });
                return;
            }
            if (e.key === 'Tab' || e.keyCode === 9) {
                if (!e.shiftKey && parseInt($numeroOc.val(), 10)) {
                    cargarOc(false, { forzar: true });
                }
            }
        });
    }

    function enfocarNumeroOcRecepcion(seleccionar) {
        var $numeroOc = $('#numero_oc_buscar');
        if (!$numeroOc.length || $numeroOc.prop('readonly') || window.recepcionProveedorSoloLectura) {
            return false;
        }
        var el = $numeroOc[0];
        if (!el || typeof el.focus !== 'function') {
            return false;
        }
        el.focus();
        if (seleccionar && typeof el.select === 'function') {
            el.select();
        }
        return true;
    }

    function debeEnfocarNumeroOcAlInicio(paramsUrl) {
        if (window.recepcionProveedorSoloLectura) {
            return false;
        }
        if (paramsUrl.get('solapa')) {
            return false;
        }
        if (paramsUrl.get('enfocar_oc') === '1') {
            return true;
        }

        return !window.recepcionProveedorId;
    }

    function programarFocoInicialNumeroOc(paramsUrl) {
        if (!debeEnfocarNumeroOcAlInicio(paramsUrl)) {
            return;
        }
        var seleccionar = paramsUrl.get('enfocar_oc') === '1';
        var intentar = function () {
            enfocarNumeroOcRecepcion(seleccionar);
        };
        window.setTimeout(intentar, 150);
        $(window).one('load.recepProvFocoOc', intentar);
    }

    function sincronizarItemExtraDesdeDom($tr) {
        var idx = parseInt($tr.data('idx'), 10);
        var item = itemsActuales[idx];
        if (!item || item.tipo_linea !== 'EXTRA') {
            return;
        }
        item.articulo_id = parseInt($tr.find('.articulo_id').val(), 10) || null;
        item.sku = ($tr.find('.codigoarticulo').val() || '').trim();
        item.descripcion = $tr.find('.descripcionarticulo').val() || '';
        recalcularLinea($tr, item);
        $tr.find('[name*="[deposito_id]"]').val(depositoLinea(item) > 0 ? depositoLinea(item) : '');
        $tr.find('.item-deposito-texto').html(depositoLineaTexto(item));
    }

    function aplicarCatalogoApAItemExtra(item, itemAp, dataArticulo) {
        if (!item) {
            return;
        }
        if (!itemAp) {
            // Sin filas en articulo_proveedor: se mantienen datos del maestro.
            return;
        }
        if (itemAp.nombre_articulo_proveedor) {
            item.descripcion = itemAp.nombre_articulo_proveedor;
        } else if (dataArticulo && (dataArticulo.descripcion || dataArticulo.nombre)) {
            item.descripcion = dataArticulo.descripcion || dataArticulo.nombre;
        }
        if (itemAp.um_compra_abreviatura) {
            item.um_compra = itemAp.um_compra_abreviatura;
        }
        var coef = parseFloat(itemAp.coeficiente_conversion);
        if (isFinite(coef) && coef > 0) {
            item.coeficiente_proveedor = coef;
            item.coeficienteconversion = coef;
        }
        if (itemAp.codigo_articulo_proveedor) {
            item.codigo_proveedor = itemAp.codigo_articulo_proveedor;
        }
        item.articulo_proveedor_id = itemAp.articulo_proveedor_id || null;
    }

    function agregarLineaExtra() {
        if (!puedeAgregarArticuloExtraRecepcion()) {
            alert('No tiene permiso para agregar artículos fuera de la orden de compra.');
            return;
        }
        if (!$('#ordencompra_id').val()) {
            alert('Cargue primero una orden de compra.');
            return;
        }
        syncItemsDesdeDom();
        itemsActuales.push({
            tipo_linea: 'EXTRA',
            articulo_id: null,
            sku: '',
            descripcion: '',
            cantidad: noPrecargarCantidadRecibida() ? null : 1,
            cantidad_rechazada: 0,
            lote_proveedor: '',
            peso_bulto: '',
            fecha_vto: '',
            accion_linea_oc: '',
            fl_cerrar_linea_oc: false,
            comentario_diferencia: '',
            motivorechazo: '',
            cantidad_oc: null,
            precio: 0,
            precio_ordencompra: 0,
            coeficienteconversion: 1,
            coeficiente_proveedor: 1,
            coeficiente_articulo: 1,
            um_compra: 'bulto',
            um_stock: 'UN',
            deposito_id: depositoCabeceraActivo() || null,
            depositoentrega_id: null,
            es_deposito_formula: false,
            moneda_id: monedaIdItem(itemsActuales[0] || {}, 0),
            cotizacion: cotizacionItem(itemsActuales[0] || {}, 0),
            centrocosto_id: centrocostoOcActivo,
            comentario_precio: '',
            maneja_parte_unica: false,
            color_id: null,
            talle_id: null,
            color_nombre: '',
            talle_nombre: '',
            maneja_stock_color_talle: false,
        });
        renderItems(itemsActuales);
        window.setTimeout(function () {
            $('#tbody-items-recepcion tr.item-recepcion-extra').last().find('.codigoarticulo').trigger('focus');
        }, 0);
    }

    window.onArticuloSeleccionado = function (dataArticulo, ctx) {
        if (!dataArticulo || !ctx || !ctx.row) {
            return;
        }
        var $tr = $(ctx.row);
        if (!$tr.hasClass('item-recepcion-linea')) {
            return;
        }
        var idx = parseInt($tr.data('idx'), 10);
        var item = itemsActuales[idx];
        if (!item || item.tipo_linea !== 'EXTRA') {
            return;
        }
        item.articulo_id = dataArticulo.id;
        item.sku = dataArticulo.sku || '';
        item.descripcion = dataArticulo.descripcion || dataArticulo.nombre || '';
        item.depositoentrega_id = dataArticulo.depositoentrega_id || null;
        item.coeficiente_articulo = parseFloat(dataArticulo.coeficienteconversion || 1) || 1;
        if (dataArticulo.unidadesdemedidas) {
            item.um_stock = dataArticulo.unidadesdemedidas.abreviatura
                || dataArticulo.unidadesdemedidas.nombre
                || item.um_stock
                || 'UN';
        }
        // Solo si hay filas en articulo_proveedor para el proveedor de la cabecera.
        var provCabRec = parseInt($('#proveedor_id').val(), 10) || 0;
        if (provCabRec > 0 && window.ArticuloProveedorOperativo) {
            window.ArticuloProveedorOperativo.fetch({
                articuloId: dataArticulo.id,
                proveedorId: provCabRec,
                restrictivo: true
            }).done(function (resp) {
                var elegido = (resp && resp.elegido) || ((resp && resp.proveedores && resp.proveedores.length === 1)
                    ? resp.proveedores[0]
                    : null);
                if (resp && resp.opcion === 'modal' && resp.proveedores && resp.proveedores.length) {
                    window.ArticuloProveedorOperativo.abrirModal(resp.proveedores, {
                        titulo: 'Elegir código del proveedor',
                        subtitulo: 'El artículo tiene datos en articulo_proveedor. Elija el código de compra.'
                    }).done(function (itemAp) {
                        aplicarCatalogoApAItemExtra(item, itemAp, dataArticulo);
                        renderItems(itemsActuales);
                    });
                    return;
                }
                aplicarCatalogoApAItemExtra(item, elegido, dataArticulo);
                renderItems(itemsActuales);
            });
        }
        item.maneja_parte_unica = String(dataArticulo.numeroparte || '0') === '1';
        var manejaCt = !!(dataArticulo.maneja_stock_color_talle === true
            || dataArticulo.maneja_stock_color_talle === 1
            || dataArticulo.maneja_stock_color_talle === '1');
        var modoCt = null;
        (itemsActuales || []).forEach(function (it, i) {
            if (i === idx || !it || !it.articulo_id) {
                return;
            }
            if (modoCt === null) {
                modoCt = itemManejaColorTalle(it);
            }
        });
        if (modoCt !== null && modoCt !== manejaCt) {
            alert(modoCt
                ? 'Este comprobante es de stock por color/talle. No puede cargar artículos sin esa gestión.'
                : 'Este comprobante no admite artículos con stock por color/talle.');
            item.articulo_id = null;
            item.sku = '';
            item.descripcion = '';
            item.color_id = null;
            item.talle_id = null;
            item.color_nombre = '';
            item.talle_nombre = '';
            item.maneja_stock_color_talle = false;
            renderItems(itemsActuales);
            return;
        }
        item.maneja_stock_color_talle = manejaCt;
        if (!manejaCt) {
            item.color_id = null;
            item.talle_id = null;
            item.color_nombre = '';
            item.talle_nombre = '';
        }
        if (!item.moneda_id || parseInt(item.moneda_id, 10) <= 0) {
            item.moneda_id = monedaIdItem(itemsActuales[0] || {}, 0);
        }
        item.cotizacion = cotizacionItem(item, idx);
        renderItems(itemsActuales);
        $tr = $('#tbody-items-recepcion tr.item-recepcion-linea[data-idx="' + idx + '"]');
        recalcularLinea($tr, item);
        $tr.find('[name*="[deposito_id]"]').val(depositoLinea(item) > 0 ? depositoLinea(item) : '');
        $tr.find('.item-deposito-texto').html(depositoLineaTexto(item));
        actualizarComentarioPrecioFila(idx);
    };

    $(function () {
        $(document).on('click', '.rp-toggle-tra', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var idx = parseInt($(this).data('idx'), 10);
            var $det = $('#tbody-items-recepcion tr.item-recepcion-tra-detalle[data-idx="' + idx + '"]');
            var abierto = !$det.hasClass('d-none');
            $det.toggleClass('d-none', abierto);
            $(this).attr('aria-expanded', abierto ? 'false' : 'true');
            $(this).find('i').toggleClass('fa-plus-square-o', abierto).toggleClass('fa-minus-square-o', !abierto);
        });

        if (typeof activa_eventos_consultadeposito === 'function') {
            activa_eventos_consultadeposito();
        }
        if (typeof activa_eventos_consultaarticulo === 'function') {
            activa_eventos_consultaarticulo();
        }

        window.payloadExtraConsultaDeposito = function () {
            if (modoIntercompanyActivo()) {
                return { intercompany: 1 };
            }
            return {};
        };

        window.onDepositoAplicadoEnFormulario = function (data, $ctx) {
            if ($ctx && $ctx.attr('id') === 'tm_deposito_entrada') {
                var ocEmpresa = empresaIdRecepcion();
                var depEmpresa = parseInt(data && data.empresa_id, 10) || 0;
                if (!modoIntercompanyActivo()
                    && window.recepcionProveedorEmpresaDesdeOc
                    && ocEmpresa > 0 && depEmpresa > 0 && depEmpresa !== ocEmpresa) {
                    alert('El depósito debe pertenecer a la empresa de la orden de compra. Active "Ver depósitos de otras empresas" para ingresar en un depósito intercompany.');
                    limpiarDepositoCabeceraRecepcion();
                    return;
                }
                aplicarMetadatosDepositoCabecera(data || null);
            }
            depositoCabeceraId = depositoCabeceraActivo();
            renderItems(itemsActuales);
        };

        $('#recepcion_deposito_id').on('change', function () {
            marcarDepositoCabeceraInvalido(false);
            depositoCabeceraId = depositoCabeceraActivo();
            if (!depositoCabeceraId) {
                depositoCabeceraEmpresaId = 0;
                depositoCabeceraEmpresaNombre = '';
                depositoCabeceraTipo = '';
                aplicarMetadatosDepositoCabecera(null);
            }
            actualizarAvisoIntercompany();
            renderItems(itemsActuales);
        });

        $('#rp_btn_intercompany').on('click', function () {
            var $modo = $('#rp_modo_intercompany');
            var activo = $modo.val() !== '1';
            $modo.val(activo ? '1' : '0');
            $(this).toggleClass('btn-outline-secondary', !activo)
                .toggleClass('btn-warning', activo)
                .html(activo
                    ? '<i class="fa fa-building"></i> Mostrando dep&oacute;sitos de todas las empresas'
                    : '<i class="fa fa-building"></i> Ver dep&oacute;sitos de otras empresas');
            if ($('#consultadepositoModal').hasClass('show') && typeof buscar_datos_deposito === 'function') {
                buscar_datos_deposito($('#consultadeposito').val());
            }
        });

        $(document).on('click', '#rp-toggle-vista-remito-surmar', function () {
            if (contarLineasRemitoSurmar() <= 0) {
                return;
            }
            vistaSoloRemitoSurmar = !vistaSoloRemitoSurmar;
            aplicarVistaRemitoSurmar();
        });

        window.recepcionProveedorEmpresaDesdeOc = !!(window.recepcionProveedorOrdencompraIdInicial && window.recepcionProveedorEmpresaIdInicial);
        if (depositoCabeceraId > 0 && depositoCabeceraEmpresaId > 0) {
            aplicarMetadatosDepositoCabecera({
                tipodeposito: $('#recepcion_deposito_id').data('tipodeposito') || '',
                empresa_id: depositoCabeceraEmpresaId,
                empresa_nombre: depositoCabeceraEmpresaNombre,
            });
        }
        actualizarAvisoIntercompany();

        if (window.recepcionProveedorItemsInicial && window.recepcionProveedorItemsInicial.length) {
            renderItems(window.recepcionProveedorItemsInicial);
            refrescarCotizacionesDia(null, true);
        }

        if (window.recepcionProveedorOrdencompraIdInicial) {
            $('#ordencompra_id').val(window.recepcionProveedorOrdencompraIdInicial);
        }
        if (window.recepcionProveedorNumeroOcInicial) {
            ultimoNumeroOcCargado = window.recepcionProveedorNumeroOcInicial;
        }
        actualizarAvisoDescuentoOc(window.recepcionProveedorDescuentoOcInicial || 0);
        actualizarBotonConsultarOc();

        var $formRecepcion = $('#form-recepcion-proveedor');

        function fechaRecepcionValida() {
            var $fecha = $formRecepcion.find('[name="fecha"]');
            if (!$fecha.length || $fecha.prop('readonly')) {
                return true;
            }
            var val = String($fecha.val() || '').trim();
            if (val === '') {
                return true;
            }
            var hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            var partes = val.split('-');
            if (partes.length !== 3) {
                return true;
            }
            var ingresada = new Date(
                parseInt(partes[0], 10),
                parseInt(partes[1], 10) - 1,
                parseInt(partes[2], 10)
            );
            if (ingresada > hoy) {
                window.alert('La fecha de recepción no puede ser posterior a hoy.');
                $fecha.focus();
                return false;
            }
            return true;
        }

        if ($formRecepcion.length) {
            $formRecepcion.on('submit.recepcionFecha', function (e) {
                if (!fechaRecepcionValida()) {
                    e.preventDefault();
                    return;
                }
                if (!intentarSubmitRecepcion($formRecepcion, e)) {
                    return;
                }
                if (formularioPideConfirmarAlGuardar($formRecepcion)) {
                    $formRecepcion.attr('data-mensaje-grabacion', 'Confirmando recepción…');
                }
            });
        }

        initModalAccionLineasSinCantidad();
        initConfirmarRecepcionModal();

        if ($formRecepcion.length && $formRecepcion.find('[name="tipo"]').val() === 'DEVOLUCION') {
            $formRecepcion.on('submit.recepcionDevolucionConfirm', function (e) {
                if (window.recepcionProveedorEnviandoTrasModal) {
                    return true;
                }
                if (window.recepcionProveedorModalCatalogoHabilitado) {
                    return true;
                }
                if (!window.confirm('¿Confirmar devolución? Generará salida de stock.')) {
                    e.preventDefault();
                }
            });
        }

        initCargaOcPorTeclado();
        $('#btn-agregar-extra').on('click', agregarLineaExtra);

        // El Bierzo: tilde precarga pendiente OC ↔ cantidades en blanco.
        $('#rp_precargar_cantidades_oc').on('change', function () {
            if (!itemsActuales.length) {
                return;
            }
            syncItemsDesdeDom();
            aplicarPoliticaCantidadPrecarga(itemsActuales);
            renderItems(itemsActuales);
            actualizarTotalRecepcion();
            actualizarCampoImpuestoInterno();
        });

        $(document).on('click', '.btn-quitar-linea', function () {
            var idx = parseInt($(this).data('idx'), 10);
            itemsActuales.splice(idx, 1);
            renderItems(itemsActuales);
        });

        $(document).on('change', '#tbody-items-recepcion .item-color-select, #tbody-items-recepcion .item-talle-select', function () {
            var $sel = $(this);
            var idx = parseInt($sel.data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            var $tr = $sel.closest('tr');
            if ($sel.hasClass('item-color-select')) {
                item.color_id = $sel.val() || null;
                item.color_nombre = $sel.find('option:selected').text() || '';
                if (item.color_nombre.indexOf('—') === 0) {
                    item.color_nombre = '';
                }
                $tr.find('.item-color-id').val(item.color_id || '');
            } else {
                item.talle_id = $sel.val() || null;
                item.talle_nombre = $sel.find('option:selected').text() || '';
                if (item.talle_nombre.indexOf('—') === 0) {
                    item.talle_nombre = '';
                }
                $tr.find('.item-talle-id').val(item.talle_id || '');
            }
        });

        $(document).on('change.recepprovArtSku', '#tbody-items-recepcion tr.item-recepcion-extra .codigoarticulo', function () {
            sincronizarItemExtraDesdeDom($(this).closest('tr.item-recepcion-linea'));
        });

        $(document).on('keydown.recepprovArtEnter', '#tbody-items-recepcion tr.item-recepcion-extra .codigoarticulo', function (e) {
            if (e.key === 'Enter' || e.keyCode === 13) {
                e.preventDefault();
                $(this).trigger('change');
            }
        });

        $(document).on('input', '.item-cantidad, .item-precio, .item-cant-rechazada, .item-peso-bulto', function () {
            var $tr = $(this).closest('tr.item-recepcion-linea');
            var idx = parseInt($tr.data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            if ($(this).hasClass('item-cant-rechazada')) {
                item.cantidad_rechazada = parseFloat($(this).val()) || 0;
                actualizarMotivoRechazoFila(idx);
            } else if ($(this).hasClass('item-cantidad')) {
                item.cantidad = leerCantidadInput($(this).val());
            } else if ($(this).hasClass('item-precio')) {
                item.precio = parseFloat($(this).val()) || 0;
                actualizarPrecioSolicitadoEnFila($tr, item);
            } else if ($(this).hasClass('item-peso-bulto')) {
                var pesoTxt = $.trim($(this).val() || '');
                item.peso_bulto = pesoTxt === '' ? '' : (parseFloat(pesoTxt) || 0);
            }
            if (cantidadTotalRecibida(item) <= 0.000001 && lineaEsDeOc(item)) {
                if (String(item.accion_linea_oc || '').toUpperCase() !== 'CERRAR') {
                    item.fl_cerrar_linea_oc = false;
                }
            }
            sincronizarAccionEnItem(item);
            recalcularLinea($tr, item);
            actualizarEstiloLineaPorAccion(idx);
            actualizarComentarioPrecioFila(idx);
            actualizarTotalRecepcion();
            actualizarCampoImpuestoInterno();
        });

        $(document).on('change', '.item-accion-oc-select', function () {
            var idx = parseInt($(this).closest('tr.item-recepcion-linea').data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            var val = String($(this).val() || '');
            if (val === 'CERRAR') {
                item.accion_linea_oc = 'CERRAR';
                item.fl_cerrar_linea_oc = true;
            } else if (val === 'PENDIENTE') {
                item.accion_linea_oc = 'PENDIENTE';
                item.fl_cerrar_linea_oc = false;
                item.comentario_diferencia = '';
            } else {
                item.accion_linea_oc = '';
                item.fl_cerrar_linea_oc = false;
                item.comentario_diferencia = '';
            }
            actualizarEstiloLineaPorAccion(idx);
            actualizarCampoImpuestoInterno();
        });

        $(document).on('click', '.item-saldo-parcial-btn', function (e) {
            e.preventDefault();
            var idx = parseInt($(this).closest('tr.item-recepcion-comentario-diferencia').data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            var val = String($(this).data('val') || 'PENDIENTE');
            item.fl_cerrar_linea_oc = val === 'CERRAR';
            if (val === 'PENDIENTE') {
                item.comentario_diferencia = '';
            }
            sincronizarAccionEnItem(item);
            actualizarEstiloLineaPorAccion(idx);
        });

        $(document).on('input', '.item-comentario-diferencia', function () {
            var idx = parseInt($(this).closest('tr').data('idx'), 10);
            var item = itemsActuales[idx];
            if (item) {
                item.comentario_diferencia = $.trim($(this).val() || '');
            }
        });

        $(document).on('input', '.item-comentario-precio', function () {
            var idx = parseInt($(this).closest('tr').data('idx'), 10);
            var item = itemsActuales[idx];
            if (item) {
                item.comentario_precio = $.trim($(this).val() || '');
            }
        });

        $(document).on('input', '.item-importe-linea', function () {
            if (sincronizandoImporteLinea) {
                return;
            }
            var $tr = $(this).closest('tr.item-recepcion-linea');
            var idx = parseInt($tr.data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            item.cantidad = leerCantidadInput($tr.find('.item-cantidad').val());
            var importe = parseFloat($(this).val()) || 0;
            sincronizarPrecioDesdeImporte(item, importe, item.cantidad);
            $tr.find('.item-precio').val(item.precio);
            actualizarPrecioSolicitadoEnFila($tr, item);
            actualizarComentarioPrecioFila(idx);
            actualizarTotalRecepcion();
        });

        $(document).on('click', '.btn-linea-precio-modal', function (e) {
            e.preventDefault();
            abrirModalLineaPrecio(parseInt($(this).data('idx'), 10));
        });

        $(document).on('dblclick', '.item-importe-linea, .item-importe-linea-text', function () {
            var $tr = $(this).closest('tr.item-recepcion-linea');
            var idx = parseInt($tr.data('idx'), 10);
            if (!isNaN(idx)) {
                abrirModalLineaPrecio(idx);
            }
        });

        $('#btn-modal-linea-precio-aplicar').on('click', aplicarModalLineaPrecio);

        $('#modal-linea-precio-unit').on('input', function () {
            if (sincronizandoModalLineaPrecio) {
                return;
            }
            sincronizandoModalLineaPrecio = true;
            var cant = parseFloat($('#modal-linea-cantidad').val()) || 0;
            var precio = parseFloat($(this).val()) || 0;
            var idxModal = parseInt($('#modal-linea-precio-idx').val(), 10);
            var peso = factorPesoBulto(itemsActuales[idxModal] || null);
            var importe = redondearImporteLinea(cant * peso * precio);
            $('#modal-linea-importe').val(importe.toFixed(2));
            var precioOc = parseFloat($('#modalRecepcionLineaPrecio').data('precio-oc')) || 0;
            actualizarAvisoDiffModalLineaPrecio(precioOc, precio);
            sincronizandoModalLineaPrecio = false;
        });

        $('#modal-linea-importe').on('input', function () {
            if (sincronizandoModalLineaPrecio) {
                return;
            }
            sincronizandoModalLineaPrecio = true;
            var cant = parseFloat($('#modal-linea-cantidad').val()) || 0;
            var importe = parseFloat($(this).val()) || 0;
            var idxModal = parseInt($('#modal-linea-precio-idx').val(), 10);
            var base = cant * factorPesoBulto(itemsActuales[idxModal] || null);
            var precio = base > 0.000001 ? redondearPrecioUnitario(importe / base) : 0;
            $('#modal-linea-precio-unit').val(precio);
            var precioOc = parseFloat($('#modalRecepcionLineaPrecio').data('precio-oc')) || 0;
            actualizarAvisoDiffModalLineaPrecio(precioOc, precio);
            sincronizandoModalLineaPrecio = false;
        });

        $('#modal-linea-cantidad').on('input', function () {
            if (sincronizandoModalLineaPrecio) {
                return;
            }
            sincronizandoModalLineaPrecio = true;
            var cant = parseFloat($(this).val()) || 0;
            var precio = parseFloat($('#modal-linea-precio-unit').val()) || 0;
            var idxModal = parseInt($('#modal-linea-precio-idx').val(), 10);
            var peso = factorPesoBulto(itemsActuales[idxModal] || null);
            $('#modal-linea-importe').val(redondearImporteLinea(cant * peso * precio).toFixed(2));
            sincronizandoModalLineaPrecio = false;
        });

        $(document).on('change', '.item-moneda', function () {
            var $tr = $(this).closest('tr.item-recepcion-linea');
            var idx = parseInt($tr.data('idx'), 10);
            var item = itemsActuales[idx];
            if (item) {
                item.moneda_id = parseInt($(this).val(), 10) || 1;
                refrescarCotizacionLinea(idx);
            } else {
                actualizarTotalRecepcion();
            }
        });

        $('#fecha').on('change', function () {
            refrescarCotizacionesDia();
        });

        $(document).on('input change', '.item-cotizacion', function () {
            var $tr = $(this).closest('tr.item-recepcion-linea');
            var idx = parseInt($tr.data('idx'), 10);
            var item = itemsActuales[idx];
            if (!item) {
                return;
            }
            var cot = parseFloat($(this).val());
            item.cotizacion = cot > 0 ? cot : 1;
        });

        function comprimirImagenParaOcr(file) {
            return new Promise(function (resolve) {
                if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                    resolve(file);
                    return;
                }
                var maxAncho = 2400;
                var calidad = 0.88;
                var reader = new FileReader();
                reader.onload = function (ev) {
                    var img = new Image();
                    img.onload = function () {
                        var ancho = img.width;
                        var alto = img.height;
                        if (ancho > maxAncho) {
                            alto = Math.round(alto * (maxAncho / ancho));
                            ancho = maxAncho;
                        }
                        var canvas = document.createElement('canvas');
                        canvas.width = ancho;
                        canvas.height = alto;
                        var ctx = canvas.getContext('2d');
                        if (!ctx) {
                            resolve(file);
                            return;
                        }
                        ctx.drawImage(img, 0, 0, ancho, alto);
                        canvas.toBlob(function (blob) {
                            if (!blob) {
                                resolve(file);
                                return;
                            }
                            var nombre = (file.name || 'ocr.jpg').replace(/\.[^.]+$/, '') + '.jpg';
                            resolve(new File([blob], nombre, { type: 'image/jpeg', lastModified: Date.now() }));
                        }, 'image/jpeg', calidad);
                    };
                    img.onerror = function () {
                        resolve(file);
                    };
                    img.src = ev.target.result;
                };
                reader.onerror = function () {
                    resolve(file);
                };
                reader.readAsDataURL(file);
            });
        }

        function mostrarPanelOcrDebug(res) {
            var $wrap = $('#ocr-debug-wrap');
            var $pre = $('#ocr_debug_json');
            if (!$wrap.length || !$pre.length) {
                return;
            }
            var texto = res && res.ocr_texto_puro ? String(res.ocr_texto_puro).trim() : '';
            var lineasParseadas = res && res.ocr_lineas_parseadas ? res.ocr_lineas_parseadas : null;
            if (!texto && (!lineasParseadas || !lineasParseadas.length)) {
                $wrap.addClass('d-none');
                $pre.text('');
                return;
            }
            var debug = {
                ocr_estado: res.ocr_estado || null,
                numero_oc_detectado: res.numero_oc_detectado || null,
                ocr_lineas_detectadas: res.ocr_lineas_detectadas || 0,
                resumen: res.resumen || null,
                ocr_texto_puro: res.ocr_texto_puro || '',
                ocr_lineas_parseadas: lineasParseadas || [],
            };
            $pre.text(JSON.stringify(debug, null, 2));
            $wrap.removeClass('d-none');
            $('#ocr-debug-panel').collapse('hide');
            $('#ocr-debug-toggle').addClass('collapsed').attr('aria-expanded', 'false');
        }

        $('#ocr-debug-panel').on('show.bs.collapse', function () {
            $('#ocr-debug-toggle .ocr-debug-chevron')
                .removeClass('fa-chevron-right')
                .addClass('fa-chevron-down');
        }).on('hide.bs.collapse', function () {
            $('#ocr-debug-toggle .ocr-debug-chevron')
                .removeClass('fa-chevron-down')
                .addClass('fa-chevron-right');
        });

        function csrfRecepcion() {
            return $('input[name=_token]').val()
                || $('meta[name="csrf-token"]').attr('content')
                || '';
        }

        function descartarDecisionOcrPendiente() {
            var decisionId = parseInt($('#ai_decision_id').val() || '0', 10);
            var url = $('#archivo_ocr').data('descartar-url');
            if (!decisionId || !url || window.recepcionOcrGuardando) {
                return;
            }
            $('#ai_decision_id').val('');
            $('#ai_sugerencia_hash').val('');
            try {
                $.ajax({
                    url: url,
                    method: 'POST',
                    data: { _token: csrfRecepcion(), decision_id: decisionId },
                    dataType: 'json',
                    async: true,
                });
            } catch (e) {
                // ignore
            }
        }

        function aplicarResultadoOcr(res) {
            // Nueva lectura: descarta la sugerencia previa si el usuario no llegó a guardar.
            if ($('#ai_decision_id').val() && String($('#ai_decision_id').val()) !== String(res.ai_decision_id || '')) {
                descartarDecisionOcrPendiente();
            }
            mostrarPanelOcrDebug(res);
            if (res.ai_decision_id) {
                $('#ai_decision_id').val(res.ai_decision_id);
            }
            if (res.ai_sugerencia_hash) {
                $('#ai_sugerencia_hash').val(res.ai_sugerencia_hash);
            }
            $('#origen_carga').val('OCR');
            var $score = $('#ocr-ai-score');
            if (res.ai_score != null) {
                var pct = Math.round(parseFloat(res.ai_score) * 100);
                var adv = (res.advertencias || []).join(' · ');
                $score.removeClass('d-none').text(
                    'Confianza OCR/match: ' + pct + '%' + (adv ? ' — ' + adv : '')
                );
            } else {
                $score.addClass('d-none').empty();
            }
            if (res.numero_oc_detectado) {
                $('#numero_oc_buscar').val(res.numero_oc_detectado);
                ultimoNumeroOcCargado = res.numero_oc_detectado;
            } else if (res.numeroordencompra) {
                $('#numero_oc_buscar').val(res.numeroordencompra);
                ultimoNumeroOcCargado = res.numeroordencompra;
            }
            if (res.ordencompra_id) {
                $('#ordencompra_id').val(res.ordencompra_id);
            }
            if (res.proveedor_nombre) {
                $('#proveedor_nombre').val(res.proveedor_nombre);
            }
            if (res.proveedor_id) {
                $('#proveedor_id').val(res.proveedor_id);
                if (typeof window.recepcionProveedorRefrescarFiltroProveedorOc === 'function') {
                    window.recepcionProveedorRefrescarFiltroProveedorOc();
                }
            }
            if (res.empresa_id || res.empresa_nombre) {
                sincronizarEmpresaDesdeOc(res);
                sincronizarImportacionDesdeOc(res);
            }
            if (res.lineas && res.lineas.length) {
                renderItems(res.lineas);
            }
            actualizarAvisoDescuentoOc(res.descuento_ordencompra);
            actualizarBotonConsultarOc();
            var msg = 'OCR ' + (res.ocr_estado || 'OK');
            if (res.numero_oc_detectado) {
                msg += '\nOC detectada: ' + res.numero_oc_detectado;
            }
            if (res.ocr_lineas_detectadas) {
                msg += '\nLíneas detectadas en documento: ' + res.ocr_lineas_detectadas;
            }
            if (res.resumen) {
                msg += '\n' + res.resumen;
            }
            alert(msg);
        }

        function enviarArchivoOcr($input, file) {
            var fd = new FormData();
            fd.append('archivo', file);
            fd.append('_token', $('input[name=_token]').val());

            var url;
            if (window.recepcionProveedorId) {
                url = carpetaBase + '/stock/recepcion-proveedor/' + window.recepcionProveedorId + '/ocr';
            } else {
                url = carpetaBase + '/stock/recepcion-proveedor/ocr-preview';
                var ocId = parseInt($('#ordencompra_id').val(), 10) || 0;
                var numeroOc = parseInt($('#numero_oc_buscar').val(), 10) || 0;
                if (ocId) {
                    fd.append('ordencompra_id', ocId);
                }
                if (numeroOc) {
                    fd.append('numero_oc', numeroOc);
                }
            }

            $input.prop('disabled', true);
            $.ajax({
                url: url,
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                timeout: 180000,
            }).done(function (res) {
                aplicarResultadoOcr(res);
            }).fail(function (xhr) {
                var err = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error OCR';
                if (xhr.status === 413) {
                    err = 'El archivo es demasiado grande para el servidor. Intente de nuevo; la imagen se comprime automáticamente.';
                }
                alert(err);
            }).always(function () {
                $input.prop('disabled', false).val('');
            });
        }

        $('#archivo_ocr').on('change', function () {
            if (!this.files || !this.files[0]) {
                return;
            }
            var $input = $(this);
            var fileOriginal = this.files[0];
            comprimirImagenParaOcr(fileOriginal).then(function (file) {
                if (file !== fileOriginal && file.size) {
                    console.log('OCR: imagen comprimida ' + Math.round(fileOriginal.size / 1024) + 'KB → ' + Math.round(file.size / 1024) + 'KB');
                }
                enviarArchivoOcr($input, file);
            });
        });

        $('#form-recepcion-proveedor').on('submit', function () {
            window.recepcionOcrGuardando = true;
        });

        window.addEventListener('pagehide', function () {
            if (!window.recepcionOcrGuardando) {
                descartarDecisionOcrPendiente();
            }
        });

        function rpMostrarSolapa(sel, btnId) {
            $('.rp-solapa').hide();
            $(sel).show();
            $('.rp-tab-solapa').removeClass('active font-weight-bold btn-primary btn-info');
            var $btn = $('#' + btnId);
            if ($btn.length) {
                $btn.addClass('active font-weight-bold');
            }
        }

        $('#rp-boton-principal').on('click', function () {
            rpMostrarSolapa('#rp-solapa-principal', 'rp-boton-principal');
        });
        $('#rp-boton-archivos').on('click', function () {
            rpMostrarSolapa('#rp-solapa-archivos', 'rp-boton-archivos');
        });
        $('#rp-boton-historia-estados').on('click', function () {
            rpMostrarSolapa('#rp-solapa-historia-estados', 'rp-boton-historia-estados');
        });
        $('#rp-boton-asiento-contable').on('click', function () {
            rpMostrarSolapa('#rp-solapa-asiento-contable', 'rp-boton-asiento-contable');
        });
        $('#rp-boton-ingresos').on('click', function () {
            rpMostrarSolapa('#rp-solapa-ingresos', 'rp-boton-ingresos');
        });
        $('#rp-boton-validacion').on('click', function () {
            rpMostrarSolapa('#rp-solapa-validacion', 'rp-boton-validacion');
        });
        $(document).on('click', '.js-rp-abrir-validacion', function () {
            rpMostrarSolapa('#rp-solapa-validacion', 'rp-boton-validacion');
        });

        $('#btn-cambiar-oc-recepcion').on('click', function () {
            rpMostrarSolapa('#rp-solapa-principal', 'rp-boton-principal');
            $('#btn-consulta-oc-recepcion-modal').trigger('click');
        });

        var paramsUrl = new URLSearchParams(window.location.search);
        if (paramsUrl.get('enfocar_oc') === '1') {
            rpMostrarSolapa('#rp-solapa-principal', 'rp-boton-principal');
        } else if (paramsUrl.get('solapa') === 'archivos') {
            rpMostrarSolapa('#rp-solapa-archivos', 'rp-boton-archivos');
        } else if (paramsUrl.get('solapa') === 'estados') {
            rpMostrarSolapa('#rp-solapa-historia-estados', 'rp-boton-historia-estados');
        } else if (paramsUrl.get('solapa') === 'asiento') {
            rpMostrarSolapa('#rp-solapa-asiento-contable', 'rp-boton-asiento-contable');
        } else if (paramsUrl.get('solapa') === 'ingresos') {
            rpMostrarSolapa('#rp-solapa-ingresos', 'rp-boton-ingresos');
        } else if (paramsUrl.get('solapa') === 'validacion') {
            rpMostrarSolapa('#rp-solapa-validacion', 'rp-boton-validacion');
        }

        programarFocoInicialNumeroOc(paramsUrl);

        $('#rp-agrega-renglon-archivo').on('click', function (event) {
            event.preventDefault();
            var tpl = $('#rp-template-renglon-archivo').html();
            if (!tpl) {
                return;
            }
            $('#rp-tbody-tabla-archivo').append(tpl);
        });

        $(document).on('click', '#rp-tbody-tabla-archivo .rp-eliminararchivo', function (event) {
            event.preventDefault();
            $(this).closest('tr.item-archivo-recepcion').remove();
        });

        $(document).on('click', '.eliminar-archivo-recepcion', function (event) {
            event.preventDefault();
            $(this).closest('.recepcion-archivo-item').remove();
        });
    });

    /**
     * Antes de aplicar un remito otra vez: saca clones previos y limpia
     * cantidad/lote/vto que había dejado la consulta anterior (no acumula).
     */
    function resetItemsAntesRemitoCarne() {
        syncItemsDesdeDom();
        var vistosOc = {};
        var limpios = [];
        itemsActuales.forEach(function (item) {
            if (item._remito_carne_clon || item._remito_carne_extra) {
                return;
            }
            if (lineaEsDeOc(item)) {
                var ocId = parseInt(item.ordencompra_articulo_id, 10) || 0;
                if (ocId > 0) {
                    if (vistosOc[ocId]) {
                        return;
                    }
                    vistosOc[ocId] = true;
                }
                item.cantidad = null;
                item.cantidad_stock = null;
                item.cantidad_rechazada = 0;
                item.lote_proveedor = '';
                item.fecha_vto = '';
                item.peso_bulto = '';
                item.comentario_diferencia = '';
                item.fl_cerrar_linea_oc = false;
                item.accion_linea_oc = '';
                delete item._remito_carne_aplicado;
                delete item._remito_carne_clon;
            }
            limpios.push(item);
        });
        itemsActuales = limpios;
    }

    function plantillaParaExtraRemito() {
        var plantilla = null;
        (itemsActuales || []).forEach(function (item) {
            if (!plantilla && lineaEsDeOc(item)) {
                plantilla = item;
            }
        });
        return plantilla || {};
    }

    function crearItemExtraDesdeRemito(lin, plantilla) {
        var coef = parseFloat(lin.coeficienteconversion);
        if (!isFinite(coef) || coef <= 0) {
            coef = parseFloat(plantilla.coeficienteconversion) || 1;
        }
        var precio = parseFloat(plantilla.precio);
        if (!isFinite(precio) || precio < 0) {
            precio = 0;
        }
        var extra = {
            tipo_linea: 'EXTRA',
            articulo_id: parseInt(lin.articulo_id, 10) || 0,
            sku: lin.sku || '',
            descripcion: lin.descripcion || '',
            cantidad: null,
            cantidad_stock: null,
            cantidad_rechazada: 0,
            lote_proveedor: '',
            peso_bulto: '',
            fecha_vto: '',
            accion_linea_oc: '',
            fl_cerrar_linea_oc: false,
            comentario_diferencia: '',
            motivorechazo: '',
            cantidad_oc: null,
            ordencompra_articulo_id: null,
            precio: precio,
            precio_ordencompra: 0,
            coeficienteconversion: coef,
            coeficiente_proveedor: coef,
            coeficiente_articulo: coef,
            unidadmedida_id: parseInt(lin.unidadmedida_id, 10) || plantilla.unidadmedida_id || null,
            um_compra: plantilla.um_compra || 'bulto',
            um_stock: plantilla.um_stock || 'UN',
            deposito_id: plantilla.deposito_id || depositoCabeceraActivo() || null,
            depositoentrega_id: plantilla.depositoentrega_id || null,
            es_deposito_formula: false,
            moneda_id: plantilla.moneda_id || monedaIdItem(plantilla, 0),
            cotizacion: plantilla.cotizacion || cotizacionItem(plantilla, 0),
            centrocosto_id: plantilla.centrocosto_id || centrocostoOcActivo,
            comentario_precio: '',
            maneja_parte_unica: false,
            color_id: null,
            talle_id: null,
            color_nombre: '',
            talle_nombre: '',
            maneja_stock_color_talle: false,
            _remito_carne_extra: true
        };
        // Artículo de la OC sin saldo: conserva precio, coeficiente y depósito de su propia línea.
        if (lin.datos_oc) {
            $.each(lin.datos_oc, function (campo, valor) {
                if (valor !== null && valor !== undefined && valor !== '') {
                    extra[campo] = valor;
                }
            });
            if (!lin.datos_oc.es_deposito_formula) {
                extra.articulo_stock_id = null;
                extra.articulo_stock_sku = null;
            }
        }
        return extra;
    }

    function aplicarCantidadLoteRemitoEnItem(item, lin) {
        var cantidad = parseFloat(lin.cantidad_sugerida);
        if (!isFinite(cantidad) || cantidad < 0) {
            cantidad = 0;
        }
        item.cantidad = cantidad;
        item.cantidad_stock = cantidad * coefEfectivo(item);
        var lote = $.trim(lin.lote_proveedor || '');
        var tropa = parseInt(lin.tropa, 10) || 0;
        if (lote === '' && tropa > 0) {
            lote = String(tropa);
        }
        var loteAplicado = false;
        if (lote !== '') {
            item.lote_proveedor = lote.substring(0, 14);
            loteAplicado = true;
        }
        var fechaVto = $.trim(lin.fecha_vto || '');
        if (fechaVto) {
            item.fecha_vto = fechaVto.substring(0, 10);
        }
        item._remito_carne_aplicado = true;
        return loteAplicado;
    }

    window.recepcionRemitoCarnePendiente = { sin_articulo: 0, extras: 0, skus_sin_articulo: [] };

    function lineaOcEnGrilla(ocLineaId, articuloId) {
        var encontrada = 0;
        (itemsActuales || []).forEach(function (candidato) {
            if (encontrada || !lineaEsDeOc(candidato)) {
                return;
            }
            var id = parseInt(candidato.ordencompra_articulo_id, 10) || 0;
            if (id > 0 && (ocLineaId ? id === ocLineaId : parseInt(candidato.articulo_id, 10) === articuloId)) {
                encontrada = id;
            }
        });
        return encontrada;
    }

    // La grilla puede estar desactualizada respecto del saldo que vio el servidor.
    function ajustarLineaRemitoAGrilla(lin) {
        var articuloId = parseInt(lin.articulo_id, 10) || 0;
        var ocLineaId = parseInt(lin.ordencompra_articulo_id, 10) || 0;
        if (!articuloId || (ocLineaId <= 0 && !lin.sin_saldo_oc)) {
            return;
        }
        if (ocLineaId > 0 && lineaOcEnGrilla(ocLineaId, articuloId)) {
            return;
        }
        var otra = lineaOcEnGrilla(0, articuloId);
        if (otra) {
            lin.ordencompra_articulo_id = otra;
            lin.tipo_linea = 'OC';
            lin.fuera_oc = false;
            lin.sin_saldo_oc = false;
        }
    }

    window.recepcionProveedorAplicarRemitoCarne = function (lineas) {
        resetItemsAntesRemitoCarne();

        var aplicadas = 0;
        var extras = 0;
        var extrasSinSaldo = 0;
        var sinArticulo = 0;
        var sinPermisoExtra = 0;
        var lotes = 0;
        var skusSinArticulo = [];
        var indicesUsados = {};
        var plantillaExtra = plantillaParaExtraRemito();
        (lineas || []).forEach(function (lin) {
            ajustarLineaRemitoAGrilla(lin);
            var articuloId = parseInt(lin.articulo_id, 10) || 0;
            var ocLineaId = parseInt(lin.ordencompra_articulo_id, 10) || 0;
            var skuLin = $.trim(lin.sku || '');
            if (!articuloId) {
                sinArticulo++;
                if (skuLin !== '') {
                    skusSinArticulo.push(skuLin);
                }
                return;
            }
            var fueraOc = ocLineaId <= 0 || !!lin.fuera_oc;
            var item = null;
            if (fueraOc) {
                if (!puedeAgregarArticuloExtraRecepcion()) {
                    sinArticulo++;
                    sinPermisoExtra++;
                    if (skuLin !== '') {
                        skusSinArticulo.push(skuLin);
                    }
                    return;
                }
                item = crearItemExtraDesdeRemito(lin, plantillaExtra);
                itemsActuales.push(item);
                extras++;
                if (lin.sin_saldo_oc) {
                    extrasSinSaldo++;
                }
            } else {
                var itemIdx = -1;
                var plantillaIdx = -1;
                itemsActuales.forEach(function (candidato, idx) {
                    if (!lineaEsDeOc(candidato)) {
                        return;
                    }
                    var mismoOc = ocLineaId && parseInt(candidato.ordencompra_articulo_id, 10) === ocLineaId;
                    var mismoArt = !ocLineaId && parseInt(candidato.articulo_id, 10) === articuloId;
                    if (!mismoOc && !mismoArt) {
                        return;
                    }
                    if (plantillaIdx < 0) {
                        plantillaIdx = idx;
                    }
                    if (itemIdx < 0 && !indicesUsados[idx]) {
                        itemIdx = idx;
                    }
                });
                if (itemIdx >= 0) {
                    item = itemsActuales[itemIdx];
                    indicesUsados[itemIdx] = true;
                } else if (plantillaIdx >= 0) {
                    // Mismo SKU con varios lotes: clona el renglón OC (como Anita).
                    item = $.extend(true, {}, itemsActuales[plantillaIdx]);
                    item.cantidad = null;
                    item.cantidad_stock = null;
                    item.cantidad_rechazada = 0;
                    item.lote_proveedor = '';
                    item.fecha_vto = '';
                    item.peso_bulto = '';
                    item.comentario_diferencia = '';
                    item.fl_cerrar_linea_oc = false;
                    item.accion_linea_oc = '';
                    item._remito_carne_clon = true;
                    delete item._remito_carne_aplicado;
                    itemsActuales.push(item);
                    indicesUsados[itemsActuales.length - 1] = true;
                }
            }
            if (!item) {
                sinArticulo++;
                if (skuLin !== '') {
                    skusSinArticulo.push(skuLin);
                }
                return;
            }
            if (aplicarCantidadLoteRemitoEnItem(item, lin)) {
                lotes++;
            }
            aplicadas++;
        });
        if (aplicadas > 0) {
            vistaSoloRemitoSurmar = true;
        }
        window.recepcionRemitoCarnePendiente = {
            sin_articulo: sinArticulo,
            extras: extras,
            sin_permiso_extra: sinPermisoExtra,
            skus_sin_articulo: skusSinArticulo
        };
        renderItems(itemsActuales);

        return {
            aplicadas: aplicadas,
            extras: extras,
            extras_sin_saldo: extrasSinSaldo,
            sin_articulo: sinArticulo,
            sin_permiso_extra: sinPermisoExtra,
            skus_sin_articulo: skusSinArticulo,
            lotes: lotes
        };
    };

    function partirReferenciaSurmar(texto) {
        var t = $.trim(texto || '');
        var conGuion = t.match(/(\d{1,5})\s*[-–]\s*0*(\d+)/);
        if (conGuion) {
            return {
                punto: String(parseInt(conGuion[1], 10)),
                numero: String(parseInt(conGuion[2], 10))
            };
        }
        var solo = t.match(/^(?:REM\s+)?0*(\d+)$/i);
        if (solo) {
            return { punto: '', numero: String(parseInt(solo[1], 10)) };
        }
        return null;
    }

    window.recepcionReferenciaSurmarRefrescar = function () {
        var $box = $('#rp-surmar-referencia');
        if (!$box.length) {
            return;
        }
        var surmar = /surmar/i.test($('#proveedor_nombre').val() || '');
        var $factura = $('#numerofactura');
        var $punto = $('#surmar_punto_remito');
        var $numero = $('#surmar_numero_remito');
        var $ayuda = $('#rp-ayuda-factura');
        var $label = $('#rp-label-factura-remito');
        if (surmar) {
            var partes = partirReferenciaSurmar($factura.val());
            if (partes && !$.trim($numero.val() || '')) {
                $numero.val(partes.numero);
                if (partes.punto) {
                    $punto.val(partes.punto);
                }
            }
            $box.removeClass('d-none');
            $punto.prop('disabled', false);
            $numero.prop('disabled', false);
            $factura.addClass('d-none').prop('disabled', true);
            $ayuda.addClass('d-none');
            $label.text('Nº remito');
            return;
        }
        var punto = parseInt($punto.val(), 10) || 0;
        var numero = String($numero.val() || '').replace(/\D/g, '').replace(/^0+/, '');
        if (punto > 0 && numero && $factura.prop('disabled')) {
            $factura.val('REM ' + punto + '-' + numero);
        }
        $box.addClass('d-none');
        $punto.prop('disabled', true);
        $numero.prop('disabled', true);
        $factura.removeClass('d-none').prop('disabled', false);
        $ayuda.removeClass('d-none');
        $label.text('Nº factura remito');
    };
})();
