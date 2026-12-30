$(function () {
    var $alertaContabilizar = $('#cp-alerta-contabilizar');
    if ($alertaContabilizar.length && $alertaContabilizar.offset()) {
        $('html, body').animate({ scrollTop: Math.max(0, $alertaContabilizar.offset().top - 80) }, 250);
    }

    if (!$('#form-comprobante-proveedor').length) {
        return;
    }

    var $form = $('#form-comprobante-proveedor');
    var comprobanteId = parseInt($form.attr('data-comprobante-id') || $form.data('comprobanteId') || '0', 10);

    function soloDigitosCampoNumeracion(campo) {
        if (!campo) {
            return;
        }
        var limpio = String(campo.value || '').replace(/\D+/g, '');
        if (campo.value !== limpio) {
            campo.value = limpio;
        }
    }

    $form.on('input', '#sucursal, #numerocomprobante', function () {
        soloDigitosCampoNumeracion(this);
    });
    // Deuda CC importada: la cabecera trae total y la grilla de conceptos viene vacía.
    // No pisar ese total hasta que el operador cargue un monto.
    var totalCabeceraInicial = 0;
    var conceptosConMontoTocados = false;
    var contabilizado = String($form.attr('data-contabilizado') || $form.data('contabilizado') || '0') === '1';
    // Preferir attr(): jQuery .data() a veces no lee data-preview-url en kebab-case.
    var previewUrl = String($form.attr('data-preview-url') || $form.data('previewUrl') || '').trim();
    var puedeEditarConceptoIva = String($form.attr('data-puede-editar-concepto-iva') || $form.data('puedeEditarConceptoIva') || '0') === '1';
    var urlEditarConceptoIvaTpl = String($form.attr('data-url-editar-concepto-iva') || $form.data('urlEditarConceptoIva') || '');
    var previewTimer = null;
    var previewSeq = 0;
    var previewXhr = null;
    /** Último payload enviado: evita re-POST idéntico (refrescos inmediato en ráfaga). */
    var previewPayloadEnviado = null;
    /** Espera tras el último cambio antes de pegarle al server (antes 280 ms; keystrokes saturaban FPM). */
    var PREVIEW_DEBOUNCE_MS = 480;
    /**
     * Las acciones «inmediatas» (cuenta, centro de costo, Enter, solapa) se juntan
     * en esta ventana: una edición dispara varios handlers en el mismo instante.
     */
    var PREVIEW_COALESCER_MS = 80;
    /** Marca del último POST real. Entre dos envíos no baja de PREVIEW_DEBOUNCE_MS. */
    var previewUltimoEnvioMs = 0;
    /** Fila cuyo centro de costo hay que abrir tras cargar la cuenta. */
    var cpCcAbrir = null;
    var cpCcAutoHecho = {};
    /** @type {Object.<string, {id:number, codigo:string, nombre:string}>} */
    var cuentasAsientoManualPorConcepto = {};
    /**
     * Cuentas de reparto elegidas en cualquiera de los dos previews (Conceptos o Asiento).
     * El refresh AJAX puede devolver el renglón sin cuenta si el POST leyó el otro panel.
     * @type {Object.<string, {id:number, codigo:string, nombre:string}>}
     */
    var cuentasDebeGastoManualPorIdx = {};
    var conceptosMeta = {};
    /** Reparto multi-cuenta Debe gasto (solapa Asiento). */
    var debeGastoActivo = false;
    /** Líneas pendientes de mostrar (Agregar/Quitar antes del refresh AJAX). */
    var debeGastoPendiente = null;
    /**
     * Pedido de «Agregar/Quitar cuenta» que debe llegar al POST aunque sincronizar
     * limpie debeGastoPendiente (p. ej. find('#wrap') fallaba con ids duplicados).
     * @type {Array|null}
     */
    var debeGastoPedidoAgregar = null;
    /** Evita loop si el preview no trae las filas de «Agregar cuenta». */
    var debeGastoReintentoPendiente = false;
    /** true mientras se edita un importe de reparto (evita preview que tumba la grilla). */
    var editandoDebeGastoImporte = false;
    /**
     * Último reparto Debe gasto que estuvo en pantalla. Si un preview vuelve sin esas filas
     * (cambio de solapa, error del servidor), se reenvía desde acá en vez de borrarse.
     * @type {Array|null}
     */
    var repartoGastoRecordado = null;
    /** Firma del reparto guardado (carga de la factura). null hasta el primer preview con asiento. */
    var repartoGastoBase = null;
    /** true si el reparto en pantalla difiere de lo guardado. */
    var repartoGastoSinGuardar = false;
    /** true cuando el envío del formulario sigue su curso (no es una salida sin guardar). */
    var cpFormularioNavegando = false;

        try {
            conceptosMeta = JSON.parse($('#cp-conceptos-cuenta-meta').text() || '{}');
        } catch (e) {
            conceptosMeta = {};
        }

    var TIPOS_NETO = ['N', 'G', 'E'];
    var TIPO_IMPUESTO_INTERNO = 'T';
    var CODIGOS_IMPUESTO_INTERNO = ['5', '510'];
    var CODIGOS_EXENTO_NO_GRAVADO = ['1'];
    var CODIGOS_DESCUENTO = ['80', '81'];

    function esExento(tipoconcepto, codigo) {
        if (String(tipoconcepto || '').toUpperCase() === 'E') {
            return true;
        }
        var cod = String(codigo == null ? '' : codigo).trim();
        return cod !== '' && CODIGOS_EXENTO_NO_GRAVADO.indexOf(cod) >= 0;
    }

    function parseMonto(val) {
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.parseDecimal === 'function') {
            return window.AsientoMontosFormato.parseDecimal(val);
        }
        var n = parseFloat(String(val || '').replace(/\./g, '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }

    totalCabeceraInicial = parseMonto($('#total').val() || '0');
    $(document).on('input', '#tbody-concepto-table .monto', function () {
        conceptosConMontoTocados = true;
    });

    function formatearInputMontoEn($root) {
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.initEnContenedor === 'function') {
            window.AsientoMontosFormato.initEnContenedor($root && $root.length ? $root[0] : document);
        }
    }

    function mostrarSolapa(sel) {
        var paneId = String(sel || '').replace(/^#/, '');
        if (!paneId) {
            return;
        }
        var $link = $('#cp-tabs-comprobante .nav-link[href="#' + paneId + '"]');
        if ($link.length && typeof $link.tab === 'function') {
            $link.tab('show');
            return;
        }
        // Fallback legacy (por si falta Bootstrap tabs)
        $('.cp-solapa').hide().removeClass('show active');
        $('#' + paneId).show().addClass('show active');
    }

    function enfocarMontoFilaConcepto($row) {
        var monto = $row && $row.length ? $row.find('.monto').get(0) : null;
        if (!monto || monto.disabled || monto.readOnly) {
            return;
        }
        setTimeout(function () {
            try {
                monto.focus();
                if (typeof monto.select === 'function') {
                    monto.select();
                }
            } catch (errMonto) {
                // ignore
            }
        }, 0);
    }

    function enfocarPrimerConceptoCp() {
        setTimeout(function () {
            var $filas = $('#tbody-concepto-table tr.item-concepto');
            var montoPrecargado = null;
            $filas.each(function () {
                var $row = $(this);
                var id = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
                var codigoFila = String($row.find('.codigo_concepto_ivacompra').val() || '').trim();
                if (id <= 0 && codigoFila === '') {
                    return;
                }
                var monto = $row.find('.monto').get(0);
                if (!monto || monto.disabled || monto.readOnly || !$(monto).is(':visible')) {
                    return;
                }
                montoPrecargado = monto;
                return false;
            });
            if (montoPrecargado) {
                try {
                    montoPrecargado.focus();
                    if (typeof montoPrecargado.select === 'function') {
                        montoPrecargado.select();
                    }
                } catch (errMonto) {
                    // ignore
                }
                return;
            }
            var codigo = null;
            $filas.find('.codigo_concepto_ivacompra').each(function () {
                if (this.disabled || this.readOnly || !$(this).is(':visible')) {
                    return;
                }
                codigo = this;
                return false;
            });
            if (codigo) {
                try {
                    codigo.focus();
                    if (typeof codigo.select === 'function') {
                        codigo.select();
                    }
                } catch (errCodigo) {
                    // ignore
                }
                return;
            }
            var btn = document.getElementById('agrega_renglon_concepto');
            if (btn && !btn.disabled) {
                btn.focus();
            }
        }, 0);
    }

    function abrirSolapaConceptosConFoco() {
        var yaActiva = $('#cp-boton-conceptos').hasClass('active');
        mostrarSolapa('#cp-solapa-conceptos');
        if (yaActiva) {
            enfocarPrimerConceptoCp();
        }
    }

    function abrirSolapaCom() {
        if ($('#cp-solapa-recepciones-com').length) {
            mostrarSolapa('#cp-solapa-recepciones-com');
            actualizarUiRecepcionesCom();
            return;
        }
        if ($('#cp-solapa-recepciones-com-inline').length) {
            mostrarSolapa('#cp-solapa-principal');
            $('html, body').animate({
                scrollTop: $('#cp-solapa-recepciones-com-inline').offset().top - 80
            }, 200);
            actualizarUiRecepcionesCom();
        }
    }

    function abrirSolapaOc() {
        if ($('#cp-solapa-ordencompra').length) {
            mostrarSolapa('#cp-solapa-ordencompra');
        }
    }

    function marcarTabActivo(btnDomId) {
        var $b = $('#' + btnDomId);
        if ($b.length && $b.hasClass('nav-link') && typeof $b.tab === 'function') {
            $b.tab('show');
        }
    }

    function esModoAsignaRecepcion() {
        return $('#modo_carga').val() === 'ASIGNA_RECEPCION';
    }

    function normalizarTextoTipo(val) {
        return String(val || '')
            .toUpperCase()
            .trim()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function tipoGenericoComprobante() {
        var abrev = normalizarTextoTipo($('#tipotransaccion_compra_id_abreviatura').val());
        var nombre = normalizarTextoTipo($('#tipotransaccion_compra_id_descripcion').val());
        if (abrev.indexOf('NC') === 0) {
            return 'NC';
        }
        if (abrev.indexOf('ND') === 0) {
            return 'ND';
        }
        if (abrev.indexOf('REC') === 0) {
            return 'REC';
        }
        if (abrev.length >= 3) {
            var ini = abrev.charAt(0);
            if (ini === 'C' && abrev !== 'COM' && abrev !== 'COV') {
                return 'NC';
            }
            if (ini === 'D') {
                return 'ND';
            }
        }
        if (/NOTA\s+DE\s+DEBITO|\bND\b/.test(nombre)) {
            return 'ND';
        }
        if (/NOTA\s+DE\s+CREDITO|\bNC\b/.test(nombre)) {
            return 'NC';
        }
        if (/\bRECIBO\b/.test(nombre)) {
            return 'REC';
        }
        return 'FC';
    }

    function tipoNoExigeCom() {
        var t = tipoGenericoComprobante();
        return t === 'NC' || t === 'ND'
            || String($form.attr('data-sin-com-por-tipo') || '') === '1';
    }

    function mensajeSinComPorTipo(tipo) {
        if (tipo === 'ND') {
            return 'Las notas de débito no requieren recepción COM.';
        }
        if (tipo === 'NC') {
            return 'Las notas de crédito no requieren recepción COM.';
        }
        return 'Este tipo de comprobante no requiere recepción COM.';
    }

    function setModoCargaSinRecepcion(mensaje) {
        var $modo = $('#modo_carga');
        if (!$modo.length) {
            return;
        }
        $modo.val('SIN_RECEPCION');
        var $txt = $modo.siblings('input.form-control[readonly]').first();
        if ($txt.length) {
            $txt.val('Gasto sin recepción');
        }
        var $help = $modo.siblings('small.form-text').first();
        if ($help.length && mensaje) {
            $help.text(mensaje);
        }
        if ($modo.is('select')) {
            $modo.trigger('change');
        } else {
            toggleBloqueRecepcionesCom();
        }
    }

    function aplicarExcepcionComPorTipo() {
        var tipo = tipoGenericoComprobante();
        var abrev = normalizarTextoTipo($('#tipotransaccion_compra_id_abreviatura').val());
        var detectado = tipo === 'NC' || tipo === 'ND';
        if (detectado) {
            $form.attr('data-sin-com-por-tipo', '1');
        } else if (abrev !== '') {
            $form.attr('data-sin-com-por-tipo', '0');
        }
        if (String($form.attr('data-sin-com-por-tipo') || '') !== '1') {
            return;
        }
        setModoCargaSinRecepcion(mensajeSinComPorTipo(tipo));
        $('#cp-boton-recepciones-com').closest('.nav-item').hide();
        $('#cp-bloque-recepciones-com').hide();
    }

    function contratoImputacionManual() {
        return String($form.attr('data-contrato-imputacion') || '') === 'manual'
            && String($form.attr('data-contrato-vigente') || '') === '1'
            && String($form.attr('data-contrato-requiere-recepcion') || '') !== '1';
    }

    function contratoImputacionArticulos() {
        return String($form.attr('data-contrato-imputacion') || '') === 'articulos'
            && String($form.attr('data-contrato-vigente') || '') === '1'
            && String($form.attr('data-contrato-requiere-recepcion') || '') !== '1';
    }

    function contratoCuentaManualDatos() {
        return {
            id: parseInt($form.attr('data-contrato-cuentacontable-id') || '0', 10) || 0,
            codigo: String($form.attr('data-contrato-cuentacontable-codigo') || ''),
            nombre: String($form.attr('data-contrato-cuentacontable-nombre') || '')
        };
    }

    function cuentaDebeDesdeMeta(conceptoId) {
        var meta = conceptosMeta[conceptoId] || {};
        var empresaIdForm = parseInt($('#empresa_id').val() || '0', 10) || 0;
        var cuentaDebe = parseInt(meta.cuenta_debe_id || '0', 10) || 0;
        if (meta.cuentas_por_empresa && empresaIdForm > 0 && meta.cuentas_por_empresa[empresaIdForm]) {
            cuentaDebe = parseInt(meta.cuentas_por_empresa[empresaIdForm], 10) || 0;
        }
        return {
            id: cuentaDebe,
            codigo: String(meta.cuenta_debe_codigo || ''),
            nombre: String(meta.cuenta_debe_nombre || '')
        };
    }

    function setCuentaDebeEnFila($row, datos) {
        var $campo = $row.find('.cp-celda-cuenta-debe');
        if (!$campo.length) {
            return;
        }
        var id = parseInt((datos && datos.id) || '0', 10) || 0;
        $campo.find('.cuentacontable_id').val(id > 0 ? String(id) : '');
        $campo.find('.codigocuentacontable').val(id > 0 ? String((datos && datos.codigo) || '') : '');
        $campo.find('.nombrecuentacontable').val(id > 0 ? String((datos && datos.nombre) || '') : '');
        if (typeof actualizarLinkEditarCuentaContable === 'function') {
            actualizarLinkEditarCuentaContable($campo, id);
        }
        actualizarVisibilidadEditorCuentaDebe($row);
    }

    function cuentaNcForzada() {
        var id = parseInt($form.attr('data-nc-cuenta-forzada-id') || '0', 10) || 0;
        if (id <= 0) {
            return null;
        }
        return {
            id: id,
            codigo: String($form.attr('data-nc-cuenta-forzada-codigo') || ''),
            nombre: String($form.attr('data-nc-cuenta-forzada-nombre') || '')
        };
    }

    function tieneOrdenCompra() {
        var fromData = parseInt($form.attr('data-ordencompra-id') || '0', 10) || 0;
        if (fromData > 0) {
            return true;
        }
        return (parseInt($('#ordencompra_id').val() || $('input[name="ordencompra_id"]').val() || '0', 10) || 0) > 0;
    }

    /**
     * La cuenta no se edita en la grilla de conceptos.
     * Neto: artículos de la OC, contrato, o solapa Asiento contable.
     * Impuestos: maestro del concepto.
     */
    function esImpuestoInterno(tipoConcepto, codigo) {
        if (String(tipoConcepto || '').toUpperCase() === TIPO_IMPUESTO_INTERNO) {
            return true;
        }
        var cod = String(codigo || '').trim();
        return cod !== '' && CODIGOS_IMPUESTO_INTERNO.indexOf(cod) >= 0;
    }

    function comSeleccionadasIncluyenIi() {
        var incluye = false;
        $('.cp-com-check:checked').each(function () {
            if (String($(this).closest('.cp-com-fila').attr('data-incluye-ii') || '') === '1') {
                incluye = true;
            }
        });
        return incluye;
    }

    function revierteProvisionCom(tipoConcepto, codigo) {
        if (esImpuestoInterno(tipoConcepto, codigo)) {
            return comSeleccionadasIncluyenIi();
        }
        var tipo = String(tipoConcepto || '').toUpperCase();
        return TIPOS_NETO.indexOf(tipo) >= 0;
    }

    function reglaCubreCuentaDebeSinEditor(tipoConcepto, codigo) {
        var tipo = String(tipoConcepto || '');
        var esNeto = TIPOS_NETO.indexOf(tipo) >= 0 && !esImpuestoInterno(tipo, codigo);
        if (esModoAsignaRecepcion() && revierteProvisionCom(tipo, codigo)) {
            return true;
        }
        // OC asociada: neto → cuentas de artículos (igual FAC diferencia / contrato).
        if (tieneOrdenCompra() && esNeto && !contratoImputacionManual()) {
            return true;
        }
        return false;
    }

    function cuentaPreasignadaPorRegla($row) {
        var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
        if (conceptoId <= 0) {
            return null;
        }
        var meta = conceptosMeta[conceptoId] || {};
        var tipo = String(meta.tipoconcepto || '');
        var codigo = String(meta.codigo || '');
        var esNeto = TIPOS_NETO.indexOf(tipo) >= 0 && !esImpuestoInterno(tipo, codigo);

        if (reglaCubreCuentaDebeSinEditor(tipo, codigo)) {
            return { id: -1, codigo: '', nombre: '', via: 'regla' };
        }

        if (contratoImputacionManual() && esNeto) {
            var contrato = contratoCuentaManualDatos();
            if (contrato.id > 0) {
                return contrato;
            }
            return null;
        }

        var desdeMeta = cuentaDebeDesdeMeta(conceptoId);
        if (desdeMeta.id > 0) {
            return desdeMeta;
        }

        return null;
    }

    function filaMuestraEditorCuentaDebe() {
        // La cuenta no se edita al lado del concepto: va en Asiento contable o en el maestro.
        return false;
    }

    function actualizarVisibilidadEditorCuentaDebe($row) {
        var $campo = $row.find('.cp-celda-cuenta-debe');
        if (!$campo.length) {
            return;
        }
        if (filaMuestraEditorCuentaDebe($row)) {
            $campo.removeClass('d-none');
        } else {
            $campo.addClass('d-none');
        }
    }

    function actualizarColumnaCuentaDebe() {
        var algunaVisible = false;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            actualizarVisibilidadEditorCuentaDebe($row);
            if (filaMuestraEditorCuentaDebe($row)) {
                algunaVisible = true;
            }
        });
        $('#concepto-table thead .cp-th-cuenta-debe').toggleClass('d-none', !algunaVisible);
    }

    function aplicarCuentaContratoEnFila($row, forzar) {
        if (!contratoImputacionManual()) {
            return;
        }
        var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
        var meta = conceptosMeta[conceptoId] || {};
        var tipo = String(meta.tipoconcepto || '');
        var codigo = String(meta.codigo || '');
        // Solo neto: IVA/percepciones usan la cuenta del maestro, no la del contrato.
        var esNeto = TIPOS_NETO.indexOf(tipo) >= 0 && !esImpuestoInterno(tipo, codigo);
        if (!esNeto) {
            return;
        }
        var datos = contratoCuentaManualDatos();
        if (datos.id <= 0) {
            actualizarVisibilidadEditorCuentaDebe($row);
            actualizarColumnaCuentaDebe();
            return;
        }
        var actual = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
        if (!forzar && actual > 0) {
            actualizarVisibilidadEditorCuentaDebe($row);
            actualizarColumnaCuentaDebe();
            return;
        }
        setCuentaDebeEnFila($row, datos);
        actualizarColumnaCuentaDebe();
    }

    function aplicarCuentaConceptoEnFila($row, forzar) {
        var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
        var meta = conceptosMeta[conceptoId] || {};
        var tipo = String(meta.tipoconcepto || '');
        var codigo = String(meta.codigo || '');
        var esNeto = TIPOS_NETO.indexOf(tipo) >= 0 && !esImpuestoInterno(tipo, codigo);
        // Contrato manual: solo el neto toma la cuenta del contrato.
        if (contratoImputacionManual() && esNeto) {
            aplicarCuentaContratoEnFila($row, forzar);
            return;
        }
        // Neto cubierto por OC/COM: no precargar la cuenta del maestro (sale de artículos OC;
        // el override solo se setea desde la solapa Asiento contable).
        // NC/ND enviada con otra cuenta: esa cuenta manda sobre los artículos de la OC.
        var cuentaNc = cuentaNcForzada();
        if (esNeto && cuentaNc) {
            setCuentaDebeEnFila($row, cuentaNc);
            actualizarColumnaCuentaDebe();
            return;
        }
        if (conceptoId > 0 && reglaCubreCuentaDebeSinEditor(tipo, codigo)) {
            if (forzar) {
                setCuentaDebeEnFila($row, { id: 0, codigo: '', nombre: '' });
            } else {
                actualizarVisibilidadEditorCuentaDebe($row);
            }
            actualizarColumnaCuentaDebe();
            return;
        }
        var actual = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
        if (!forzar && actual > 0) {
            actualizarVisibilidadEditorCuentaDebe($row);
            actualizarColumnaCuentaDebe();
            return;
        }
        if (conceptoId <= 0) {
            setCuentaDebeEnFila($row, { id: 0, codigo: '', nombre: '' });
            actualizarColumnaCuentaDebe();
            return;
        }
        setCuentaDebeEnFila($row, cuentaDebeDesdeMeta(conceptoId));
        actualizarColumnaCuentaDebe();
    }

    function actualizarBadgeAsiento(tieneProblema) {
        var $tab = $('#cp-boton-asiento-contable');
        if (!$tab.length) {
            return;
        }
        $tab.find('.cp-badge-asiento-error').remove();
        if (tieneProblema) {
            $tab.find('.badge-success').remove();
            $tab.append('<span class="badge badge-warning ml-1 cp-badge-asiento-error" title="Revise el cuadre antes de contabilizar">!</span>');
        }
    }

    function actualizarBadgeConceptos(tieneProblema) {
        var $tab = $('#cp-boton-conceptos');
        if (!$tab.length) {
            return;
        }
        $tab.find('.cp-badge-conceptos-error').remove();
        if (tieneProblema) {
            $tab.append('<span class="badge badge-warning ml-1 cp-badge-conceptos-error" title="Revise coherencia neto gravado / IVA">!</span>');
        }
    }

    function lineasConceptosDesdeFormulario() {
        var lineas = [];
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10);
            var monto = parseMonto($row.find('.monto').val() || '0');
            if (conceptoId <= 0 || monto === 0) {
                return;
            }
            lineas.push({ concepto_ivacompra_id: conceptoId, monto: monto });
        });
        return lineas;
    }

    function validarCoherenciaConceptosPantalla() {
        if (typeof window.ConceptosIvacompraCoherencia === 'undefined') {
            return { valido: true, errores: [], advertencias: [] };
        }
        enriquecerMetaGravadosDesdeFormulas();
        return window.ConceptosIvacompraCoherencia.validar(lineasConceptosDesdeFormulario(), conceptosMeta);
    }

    function renderBannerCoherenciaConceptos(result) {
        var $err = $('#cp-conceptos-iva-coherencia-banner');
        var $aviso = $('#cp-conceptos-iva-coherencia-aviso');
        if (!$err.length) {
            return;
        }

        if (result.errores && result.errores.length) {
            var htmlErr = '<strong><i class="fa fa-exclamation-triangle"></i> Coherencia IVA:</strong><ul class="mb-0 mt-1 pl-3">';
            result.errores.forEach(function (msg) {
                htmlErr += '<li>' + $('<div>').text(msg).html() + '</li>';
            });
            htmlErr += '</ul>';
            $err.removeClass('d-none').html(htmlErr);
        } else {
            $err.addClass('d-none').empty();
        }

        if (result.advertencias && result.advertencias.length) {
            var htmlAv = '<strong><i class="fa fa-info-circle"></i> </strong>' + $('<div>').text(result.advertencias[0]).html();
            $aviso.removeClass('d-none').html(htmlAv);
        } else {
            $aviso.addClass('d-none').empty();
        }

        actualizarBadgeConceptos(!result.valido);
    }

    function marcarAvisosConceptosLocales() {
        $('#tbody-concepto-table tr.item-concepto').removeClass('table-warning');
        actualizarColumnaCuentaDebe();
    }

    function formularioSinDatosParaAsiento() {
        var hayMontoConcepto = false;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var monto = parseMonto($(this).find('.monto, .js-monto-ar').first().val() || '0');
            if (Math.abs(monto) >= 0.0001) {
                hayMontoConcepto = true;
                return false;
            }
        });
        // Sin conceptos con monto: no pedir preview (evita «No hay conceptos…» y vaciar el asiento).
        if (!hayMontoConcepto) {
            return true;
        }
        var proveedorId = parseInt($('#proveedor_id').val() || '0', 10) || 0;
        if (proveedorId > 0) {
            return false;
        }
        var total = parseMonto($('#total').val() || '0');
        return Math.abs(total) < 0.0001;
    }

    function renderBannerAvisos(avisos, error) {
        var $banner = $('#cp-asiento-avisos-banner');
        if (!$banner.length) {
            return;
        }

        // Alta vacía: no molestar con "seleccione proveedor / faltan conceptos".
        if (formularioSinDatosParaAsiento()) {
            $banner.addClass('d-none').empty();
            return;
        }

        var mensajes = [];
        var vistos = {};
        function pushUnico(msg) {
            var texto = String(msg || '').trim();
            var clave = texto.toLowerCase();
            if (!texto || vistos[clave]) {
                return;
            }
            vistos[clave] = true;
            mensajes.push(texto);
        }
        if (error) {
            pushUnico(error);
        }
        (avisos || []).forEach(function (aviso) {
            if (aviso && aviso.mensaje) {
                pushUnico(aviso.mensaje);
            }
        });

        if (mensajes.length === 0) {
            $banner.addClass('d-none').empty();
            return;
        }

        var html = '<strong><i class="fa fa-exclamation-triangle"></i> Asiento contable:</strong><ul class="mb-0 mt-1 pl-3">';
        mensajes.forEach(function (msg) {
            html += '<li>' + $('<div>').text(msg).html() + '</li>';
        });
        html += '</ul>';
        $banner.removeClass('d-none').html(html);
    }

    function aplicarAvisosProveedor(avisos) {
        var $aviso = $('#cp-aviso-proveedor-cuenta');
        if (!$aviso.length) {
            return;
        }

        var proveedorId = parseInt($('#proveedor_id').val() || '0', 10) || 0;
        var sinSeleccionar = (avisos || []).some(function (a) {
            return a && a.tipo === 'proveedor_sin_seleccionar';
        });
        var sinCuenta = (avisos || []).some(function (a) {
            return a && (a.tipo === 'proveedor_sin_cuenta' || a.tipo === 'proveedor_sin_cuenta_me');
        });

        // Sin proveedor elegido: no mostrar "Sin cuenta…" (es engañoso; el banner del asiento ya avisa).
        if (proveedorId <= 0 || sinSeleccionar) {
            $aviso.addClass('d-none').text('');
            return;
        }
        if (sinCuenta) {
            $aviso.removeClass('d-none').text('Sin cuenta contable de proveedores');
        } else {
            $aviso.addClass('d-none').text('');
        }
    }

    function targetsPreviewAsiento() {
        return $('.cp-asiento-preview-target');
    }

    /**
     * El asiento se renderiza en 2 targets (solapa Asiento + solapa Conceptos).
     * Los selectores por id (#tabla-…, #cp-asiento-tabla-wrap) matchean AMBOS y
     * duplicaban debe_gasto en el POST. Siempre operar sobre un solo root.
     */
    function $rootPreviewAsiento() {
        var $body = $('#cp-asiento-preview-body');
        if ($body.length) {
            return $body;
        }
        return targetsPreviewAsiento().first();
    }

    function $wrapAsientoTabla() {
        // Clase: hay 2 wraps con el mismo id (Conceptos + Asiento); #id solo matchea el primero.
        var $root = $rootPreviewAsiento();
        var $wrap = $root.find('.cp-asiento-tabla-wrap').first();
        if ($wrap.length) {
            return $wrap;
        }
        return $root.find('#cp-asiento-tabla-wrap').first();
    }

    function $wrapsAsientoTabla() {
        var $porClase = targetsPreviewAsiento().find('.cp-asiento-tabla-wrap');
        if ($porClase.length) {
            return $porClase;
        }
        // Fallback legacy si el HTML aún no trae la clase.
        return targetsPreviewAsiento().find('[id="cp-asiento-tabla-wrap"]');
    }

    function $filasDebeGasto() {
        return $rootPreviewAsiento().find('tr.cp-debe-gasto-row');
    }

    function exentoIntegraTotal(totalDoc, sumaSinExento, sumaExento) {
        if (Math.abs(sumaExento) <= 0.005) {
            return false;
        }
        if (!(totalDoc > 0)) {
            return true;
        }
        var tol = 1;
        // Solo EXENTO: no descartar (tol=1 + totalDoc=1 daba falso positivo y dejaba total=1).
        if (Math.abs(sumaSinExento) <= tol) {
            return true;
        }
        var cierraSin = Math.abs(sumaSinExento - totalDoc) <= tol;
        var cierraCon = Math.abs(sumaSinExento + sumaExento - totalDoc) <= tol;
        if (cierraSin && !cierraCon) {
            return false;
        }
        return true;
    }

    function sincronizarTotalesDesdeConceptos() {
        var total = 0;
        var subtotal = 0;
        var hayLineas = false;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10);
            var monto = parseMonto($row.find('.monto').val() || '0');
            if (conceptoId <= 0 || Math.abs(monto) < 0.0001) {
                return;
            }
            hayLineas = true;
            total += monto;
            var tip = String((conceptosMeta[conceptoId] || {}).tipoconcepto || '').toUpperCase();
            if (TIPOS_NETO.indexOf(tip) >= 0) {
                subtotal += monto;
            }
        });
        if (!hayLineas) {
            if (comprobanteId > 0 && !conceptosConMontoTocados && Math.abs(totalCabeceraInicial) >= 0.0001) {
                return;
            }
            var fmtVacio = function (n) {
                if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
                    return window.AsientoMontosFormato.fmt(n);
                }
                return (Math.round(n * 100) / 100).toLocaleString('es-AR', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            };
            if ($('#total').length) {
                $('#total').val(fmtVacio(0)).trigger('change.cpWscdc');
            }
            if ($('#subtotal').length) {
                $('#subtotal').val(fmtVacio(0));
            }
            sincronizarCuotasDesdeTotal(0);
            return;
        }
        var fmt = function (n) {
            if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
                return window.AsientoMontosFormato.fmt(n);
            }
            return (Math.round(n * 100) / 100).toLocaleString('es-AR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        };
        total = Math.round(total * 100) / 100;
        subtotal = Math.round(subtotal * 100) / 100;
        var sumaConceptos = total;
        var precargaTotal = parseFloat($formPrecarga().attr('data-precarga-total') || '0') || 0;
        var precargaId = parseInt($formPrecarga().attr('data-precarga-id') || '0', 10) || 0;
        if (precargaId > 0 && precargaTotal > 0.05) {
            total = Math.round(precargaTotal * 100) / 100;
        }
        if ($('#total').length) {
            $('#total').val(fmt(total)).trigger('change.cpWscdc');
        }
        if ($('#subtotal').length && Math.abs(subtotal) > 0.0001) {
            $('#subtotal').val(fmt(subtotal));
        }
        sincronizarCuotasDesdeTotal(total);
        avisarDesvioVsPrecarga(sumaConceptos);
    }

    function $formPrecarga() {
        var $form = $('#form-comprobante-proveedor');
        if ($form.length) {
            return $form;
        }
        return $('form[data-precarga-id]').first();
    }

    /**
     * Si cambian conceptos/total, las cuotas tienen que ir de la mano (misma proporción).
     */
    function sincronizarCuotasDesdeTotal(total) {
        var $rows = $('#tbody-cuotas-table tr.item-cuota');
        if (!$rows.length) {
            return;
        }
        total = Math.round((parseFloat(total) || 0) * 100) / 100;
        var fmt = function (n) {
            if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
                return window.AsientoMontosFormato.fmt(n);
            }
            return (Math.round(n * 100) / 100).toLocaleString('es-AR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        };
        if (!(total > 0)) {
            $rows.each(function () {
                var $input = $(this).find('[name="cuota_monto[]"]');
                if ($input.length && !$input.prop('readonly')) {
                    $input.val(fmt(0));
                }
            });
            return;
        }

        var montos = [];
        var suma = 0;
        $rows.each(function () {
            var m = Math.abs(parseMonto($(this).find('[name="cuota_monto[]"]').val() || '0'));
            montos.push(m);
            suma += m;
        });
        suma = Math.round(suma * 100) / 100;
        if (Math.abs(suma - total) < 0.005) {
            return;
        }

        var n = $rows.length;
        if (n === 1) {
            var $unico = $rows.first().find('[name="cuota_monto[]"]');
            if ($unico.length && !$unico.prop('readonly')) {
                $unico.val(fmt(total));
            }
            return;
        }

        // Residual de centavos (p. ej. 0,02 USD): última cuota. No reescalar el plan.
        if (Math.abs(suma - total) <= 0.05) {
            var resto = 0;
            $rows.each(function (i) {
                if (i === n - 1) {
                    return;
                }
                resto += Math.abs(parseMonto($(this).find('[name="cuota_monto[]"]').val() || '0'));
            });
            var $last = $rows.last().find('[name="cuota_monto[]"]');
            if ($last.length && !$last.prop('readonly')) {
                $last.val(fmt(Math.round((total - resto) * 100) / 100));
            }
            return;
        }

        var asignado = 0;
        $rows.each(function (i) {
            var $input = $(this).find('[name="cuota_monto[]"]');
            if (!$input.length || $input.prop('readonly')) {
                return;
            }
            var nuevo;
            if (suma < 0.0001) {
                nuevo = i === 0 ? total : 0;
            } else if (i === n - 1) {
                nuevo = Math.round((total - asignado) * 100) / 100;
            } else {
                nuevo = Math.round(total * (montos[i] / suma) * 100) / 100;
                asignado += nuevo;
            }
            $input.val(fmt(nuevo));
        });
    }

    function avisarDesvioVsPrecarga(total) {
        var $form = $('#form-comprobante-proveedor');
        if (!$form.length) {
            $form = $('form[data-precarga-id]').first();
        }
        var precargaId = parseInt($form.attr('data-precarga-id') || '0', 10) || 0;
        var precargaTotal = parseFloat($form.attr('data-precarga-total') || '0') || 0;
        var $banner = $('#cp-banner-desvio-precarga');
        if (!precargaId || !(precargaTotal > 0)) {
            if ($banner.length) {
                $banner.hide().empty();
            }
            return;
        }
        total = Math.round((parseFloat(total) || 0) * 100) / 100;
        var diff = Math.round(Math.abs(total - precargaTotal) * 100) / 100;
        if (diff <= 0.05) {
            if ($banner.length) {
                $banner.hide().empty();
            }
            return;
        }
        if (!$banner.length) {
            $banner = $('<div id="cp-banner-desvio-precarga" class="alert alert-danger mx-3 mt-2"></div>');
            $form.prepend($banner);
        }
        $banner.html(
            '<strong>Total distinto a la precarga #' + precargaId + '.</strong> '
            + 'Factura: ' + formatearMonto(total) + ' · Precarga: ' + formatearMonto(precargaTotal)
            + ' · Diferencia: ' + formatearMonto(diff)
            + '. Si el PDF está mal, corregí la precarga; el grabado será rechazado.'
        ).show();
    }

    /**
     * Hay dos previews del asiento (solapa Conceptos + solapa Asiento) con el mismo HTML.
     * Si se itera en orden DOM, el editor vacío del otro panel pisa la cuenta recién elegida.
     * Agregar por concepto y preferir la que tenga cuenta cargada.
     * Además se conserva un mapa local: el AJAX del preview reemplaza el HTML y, si un
     * request viejo llega sin la cuenta, la selección no debe perderse.
     */
    function recordarCuentaAsientoManual(conceptoId, datos) {
        conceptoId = parseInt(conceptoId, 10) || 0;
        if (conceptoId <= 0) {
            return;
        }
        var id = parseInt((datos && datos.id) || '0', 10) || 0;
        if (id > 0) {
            cuentasAsientoManualPorConcepto[String(conceptoId)] = {
                id: id,
                codigo: String((datos && datos.codigo) || ''),
                nombre: String((datos && datos.nombre) || '')
            };
            return;
        }
        delete cuentasAsientoManualPorConcepto[String(conceptoId)];
    }

    function aplicarCuentasAsientoManualesEnEditores() {
        $.each(cuentasAsientoManualPorConcepto, function (conceptoIdStr, datos) {
            var conceptoId = parseInt(conceptoIdStr, 10) || 0;
            var id = parseInt((datos && datos.id) || '0', 10) || 0;
            if (conceptoId <= 0 || id <= 0) {
                return;
            }
            $('.cp-asiento-cuenta-editable[data-concepto-ivacompra-id="' + conceptoId + '"]').each(function () {
                var $campo = $(this);
                $campo.find('.cuentacontable_id').val(String(id));
                $campo.find('.codigocuentacontable').val(String((datos && datos.codigo) || ''));
                var nombreSync = String((datos && datos.nombre) || '');
                $campo.find('.nombrecuentacontable').val(nombreSync).attr('title', nombreSync);
                if (typeof actualizarLinkEditarCuentaContable === 'function') {
                    actualizarLinkEditarCuentaContable($campo, id);
                }
            });
            if (netoCubiertoPorOrdenCompra(conceptoId)) {
                return;
            }
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var $row = $(this);
                if (parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) !== conceptoId) {
                    return;
                }
                setCuentaDebeEnFila($row, datos);
            });
        });
    }

    function datosCuentaDesdeEditor($campo) {
        return {
            id: parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0,
            codigo: String($campo.find('.codigocuentacontable').val() || ''),
            nombre: String($campo.find('.nombrecuentacontable').val() || '')
        };
    }

    function netoCubiertoPorOrdenCompra(conceptoId) {
        var meta = conceptosMeta[conceptoId] || {};
        return reglaCubreCuentaDebeSinEditor(String(meta.tipoconcepto || ''), String(meta.codigo || ''));
    }

    function conceptoNetoSinCuentaMaestro(conceptoId) {
        conceptoId = parseInt(conceptoId, 10) || 0;
        if (conceptoId <= 0) {
            return false;
        }
        var meta = conceptosMeta[conceptoId] || {};
        var tipo = String(meta.tipoconcepto || '');
        var codigo = String(meta.codigo || '');
        if (TIPOS_NETO.indexOf(tipo) < 0 || esImpuestoInterno(tipo, codigo)) {
            return false;
        }
        return cuentaDebeDesdeMeta(conceptoId).id <= 0;
    }

    function escribirCuentaEnEditorNeto($campo, datos) {
        var id = parseInt((datos && datos.id) || '0', 10) || 0;
        if (id <= 0) {
            return;
        }
        $campo.find('.cuentacontable_id').val(String(id));
        $campo.find('.codigocuentacontable').val(String((datos && datos.codigo) || ''));
        var nombreEditor = String((datos && datos.nombre) || '');
        $campo.find('.nombrecuentacontable').val(nombreEditor).attr('title', nombreEditor);
        if (typeof actualizarLinkEditarCuentaContable === 'function') {
            actualizarLinkEditarCuentaContable($campo, id);
        }
    }

    /**
     * Un neto con cuenta (ej. exento) precarga los otros netos vacíos.
     * No pisa un renglón que ya tiene otra cuenta, ni copia la cuenta de maestro del IVA.
     */
    function precargarCuentaEnNetosVacios() {
        var fuente = null;

        $('.cp-asiento-cuenta-editable').each(function () {
            if (fuente) {
                return;
            }
            var $campo = $(this);
            var conceptoId = parseInt($campo.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
            if (!conceptoNetoSinCuentaMaestro(conceptoId)) {
                return;
            }
            var datos = datosCuentaDesdeEditor($campo);
            if (datos.id > 0) {
                fuente = datos;
            }
        });

        if (!fuente) {
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                if (fuente) {
                    return;
                }
                var $row = $(this);
                var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
                if (!conceptoNetoSinCuentaMaestro(conceptoId)) {
                    return;
                }
                var id = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
                if (id <= 0) {
                    return;
                }
                fuente = {
                    id: id,
                    codigo: String($row.find('.cp-celda-cuenta-debe .codigocuentacontable').val() || ''),
                    nombre: String($row.find('.cp-celda-cuenta-debe .nombrecuentacontable').val() || '')
                };
            });
        }

        if (!fuente || fuente.id <= 0) {
            return;
        }

        $('.cp-asiento-cuenta-editable').each(function () {
            var $campo = $(this);
            var conceptoId = parseInt($campo.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
            if (!conceptoNetoSinCuentaMaestro(conceptoId)) {
                return;
            }
            if ((parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0) > 0) {
                return;
            }
            escribirCuentaEnEditorNeto($campo, fuente);
            recordarCuentaAsientoManual(conceptoId, fuente);
        });

        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
            if (!conceptoNetoSinCuentaMaestro(conceptoId) || netoCubiertoPorOrdenCompra(conceptoId)) {
                return;
            }
            if ((parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0) > 0) {
                return;
            }
            setCuentaDebeEnFila($row, fuente);
            recordarCuentaAsientoManual(conceptoId, fuente);
        });
        marcarAvisosConceptosLocales();
    }

    function sincronizarCuentasAsientoAConceptos() {
        precargarCuentaEnNetosVacios();
        var porConcepto = {};
        $('.cp-asiento-cuenta-editable').each(function () {
            var $campo = $(this);
            // Filas de reparto multi-cuenta: no son un concepto_ivacompra_id confiable.
            if ($campo.data('debe-gasto') || $campo.closest('tr.cp-debe-gasto-row').length) {
                return;
            }
            var conceptoId = parseInt($campo.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
            if (conceptoId <= 0) {
                return;
            }
            var cuentaId = parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0;
            var datos = {
                id: cuentaId,
                codigo: String($campo.find('.codigocuentacontable').val() || ''),
                nombre: String($campo.find('.nombrecuentacontable').val() || '')
            };
            var prev = porConcepto[conceptoId];
            if (!prev || (cuentaId > 0 && prev.id <= 0)) {
                porConcepto[conceptoId] = datos;
            }
        });
        $.each(cuentasAsientoManualPorConcepto, function (conceptoIdStr, datos) {
            var conceptoId = parseInt(conceptoIdStr, 10) || 0;
            var id = parseInt((datos && datos.id) || '0', 10) || 0;
            if (conceptoId <= 0 || id <= 0) {
                return;
            }
            var prev = porConcepto[conceptoId];
            if (!prev || prev.id <= 0) {
                porConcepto[conceptoId] = {
                    id: id,
                    codigo: String((datos && datos.codigo) || ''),
                    nombre: String((datos && datos.nombre) || '')
                };
            }
        });

        // Reparto debe_gasto: si el neto del concepto quedó sin cuenta, copiar la 1ª del gasto.
        var fuenteGasto = null;
        $filasDebeGasto().each(function () {
            if (fuenteGasto) {
                return;
            }
            var $campo = $(this).find('.cp-asiento-cuenta-editable').first();
            var id = parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0;
            if (id <= 0) {
                return;
            }
            fuenteGasto = {
                id: id,
                codigo: String($campo.find('.codigocuentacontable').val() || ''),
                nombre: String($campo.find('.nombrecuentacontable').val() || '')
            };
        });
        if (fuenteGasto && fuenteGasto.id > 0) {
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var $row = $(this);
                var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
                if (!conceptoNetoSinCuentaMaestro(conceptoId)) {
                    return;
                }
                var actual = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
                if (actual > 0) {
                    return;
                }
                if (!porConcepto[conceptoId] || porConcepto[conceptoId].id <= 0) {
                    porConcepto[conceptoId] = fuenteGasto;
                }
            });
        }

        $.each(porConcepto, function (conceptoIdStr, datos) {
            var conceptoId = parseInt(conceptoIdStr, 10) || 0;
            if (conceptoId <= 0) {
                return;
            }
            // Solo volcar si hay cuenta: un panel vacío no debe borrar la del renglón.
            // Neto cubierto por la OC: la cuenta del gasto sale de los artículos y se abre por centro.
            if (datos.id <= 0 || netoCubiertoPorOrdenCompra(conceptoId)) {
                return;
            }
            recordarCuentaAsientoManual(conceptoId, datos);
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var $row = $(this);
                if (parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) !== conceptoId) {
                    return;
                }
                setCuentaDebeEnFila($row, datos);
            });
        });
    }

    function serializarFormularioPreview() {
        sincronizarCuentasAsientoAConceptos();
        sincronizarTotalesDesdeConceptos();
        sincronizarDebeGastoHiddenDesdeTabla();

        // Armar payload explícito: montos en decimal (evita es-AR y desfase de #total).
        // `_method` (PUT del form de edición) haría que Laravel enrute el POST como PUT → 405.
        // Debe-gasto: una sola fuente (appendDebeGastoParams). Vaciar hidden antes para no
        // duplicar si el filtro de serializeArray fallara.
        $('#cp-debe-gasto-hidden').empty();

        var params = $form.serializeArray().filter(function (p) {
            return p.name !== '_method'
                && p.name !== 'montos[]'
                && p.name !== 'concepto_ivacompra_ids[]'
                && p.name !== 'cuentacontabledebe_ids[]'
                && p.name !== 'concepto_centrocosto_ids[]'
                && p.name !== 'debe_gasto_cuenta_ids[]'
                && p.name !== 'debe_gasto_importes[]'
                && p.name !== 'debe_gasto_centrocosto_ids[]'
                && p.name !== 'total'
                && p.name !== 'subtotal';
        });

        var total = 0;
        var subtotal = 0;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10);
            var monto = parseMonto($row.find('.monto').val() || '0');
            params.push({ name: 'concepto_ivacompra_ids[]', value: String(conceptoId > 0 ? conceptoId : '') });
            params.push({ name: 'montos[]', value: conceptoId > 0 ? String(monto) : '' });
            var cuentaDebeId = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
            params.push({ name: 'cuentacontabledebe_ids[]', value: cuentaDebeId > 0 ? String(cuentaDebeId) : '' });
            // Mismo orden que los renglones: si un concepto se abrió en 2 CC, cada uno viaja aparte.
            var ccId = parseInt($row.find('.cp-concepto-centrocosto').val() || '0', 10) || 0;
            params.push({
                name: 'concepto_centrocosto_ids[]',
                value: conceptoId > 0 && ccId > 0 ? String(ccId) : ''
            });
            if (conceptoId <= 0 || Math.abs(monto) < 0.0001) {
                return;
            }
            total += monto;
            var tip = String((conceptosMeta[conceptoId] || {}).tipoconcepto || '');
            if (TIPOS_NETO.indexOf(tip) >= 0) {
                subtotal += monto;
            }
        });

        total = Math.round(total * 100) / 100;
        subtotal = Math.round(subtotal * 100) / 100;
        if (total > 0) {
            params.push({ name: 'total', value: String(total) });
        } else {
            params.push({ name: 'total', value: String(parseMonto($('#total').val() || '0')) });
        }
        if (subtotal > 0) {
            params.push({ name: 'subtotal', value: String(subtotal) });
        } else {
            params.push({ name: 'subtotal', value: String(parseMonto($('#subtotal').val() || '0')) });
        }

        appendDebeGastoParams(params);

        return $.param(params);
    }

    function filaDebeGastoEsImporteEditado($row) {
        if (!$ultimoDebeGastoImporteEditado || !$ultimoDebeGastoImporteEditado.length || !$row || !$row.length) {
            return false;
        }
        var $editada = $ultimoDebeGastoImporteEditado.closest('tr.cp-debe-gasto-row');
        return $editada.length > 0 && $row.get(0) === $editada.get(0);
    }

    function leerFilaDebeGasto($row) {
        var $campo = $row.find('.cp-asiento-cuenta-editable').first();
        var cuentaId = parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0;
        var $imp = $row.find('.cp-debe-gasto-importe');
        var importe = $imp.length
            ? parseMonto($imp.val() || '0')
            : parseMonto($row.find('td').eq(2).text() || '0');
        return {
            cuenta_id: cuentaId,
            codigo: String($campo.find('.codigocuentacontable').val() || ''),
            nombre: String($campo.find('.nombrecuentacontable').val() || ''),
            importe: Math.round(Math.abs(importe) * 100) / 100,
            centrocosto_id: leerCentrocostoAsientoFila($row),
            enConceptos: $row.closest('#cp-asiento-preview-conceptos').length > 0,
            importeEditado: filaDebeGastoEsImporteEditado($row)
        };
    }

    /**
     * Los dos previews tienen las mismas filas. Leer solo la solapa Asiento
     * perdía la cuenta cargada a la derecha, en Conceptos (error «renglón de gasto #2»).
     * Se fusiona por data-debe-gasto-idx y se queda la cuenta que esté cargada.
     */
    function leerDebeGastoDesdeTabla() {
        var porIdx = {};
        var orden = [];
        targetsPreviewAsiento().find('tr.cp-debe-gasto-row').each(function () {
            var $row = $(this);
            var idx = parseInt($row.attr('data-debe-gasto-idx') || '0', 10) || 0;
            var key = idx > 0 ? ('i' + idx) : ('d' + orden.length);
            var parsed = leerFilaDebeGasto($row);
            if (!porIdx[key]) {
                orden.push(key);
                porIdx[key] = parsed;
                return;
            }
            var prev = porIdx[key];
            if ((prev.cuenta_id || 0) <= 0 && parsed.cuenta_id > 0) {
                prev.cuenta_id = parsed.cuenta_id;
                prev.codigo = parsed.codigo;
                prev.nombre = parsed.nombre;
            }
            if (parsed.importeEditado) {
                prev.importe = parsed.importe;
                prev.importeEditado = true;
            } else if (!prev.importeEditado) {
                if (parsed.enConceptos && Math.abs(parsed.importe - prev.importe) >= 0.01) {
                    prev.importe = parsed.importe;
                } else if (prev.importe <= 0 && parsed.importe > 0) {
                    prev.importe = parsed.importe;
                }
            }
            if (parsed.enConceptos) {
                prev.enConceptos = true;
            }
            // El preview vive en 2 paneles (Conceptos suele ir primero en el DOM).
            // Si el operador cambia el CC en Asiento, no debe ganar el valor viejo del otro panel.
            if (parsed.centrocosto_id > 0) {
                if ((prev.centrocosto_id || 0) <= 0) {
                    prev.centrocosto_id = parsed.centrocosto_id;
                } else if (!parsed.enConceptos && prev.centrocosto_id !== parsed.centrocosto_id) {
                    prev.centrocosto_id = parsed.centrocosto_id;
                }
            }
        });
        return orden.map(function (key) {
            var l = porIdx[key];
            var idxNum = key.charAt(0) === 'i' ? (parseInt(key.slice(1), 10) || 0) : 0;
            var mem = idxNum > 0 ? cuentasDebeGastoManualPorIdx[String(idxNum)] : null;
            var cuentaId = l.cuenta_id || 0;
            var codigo = l.codigo;
            var nombre = l.nombre;
            if (mem && cuentaId <= 0 && (parseInt(mem.id, 10) || 0) > 0) {
                cuentaId = parseInt(mem.id, 10) || 0;
                codigo = String(mem.codigo || '');
                nombre = String(mem.nombre || '');
            }
            return {
                cuenta_id: cuentaId,
                codigo: codigo,
                nombre: nombre,
                importe: l.importe,
                centrocosto_id: l.centrocosto_id || 0
            };
        });
    }

    /**
     * «Agregar cuenta» deja filas en memoria antes de que el preview las pinte.
     * Si el DOM ya tiene todas las filas, manda el DOM (ahí está la cuenta del panel Conceptos).
     */
    function lineasDebeGastoParaEnviar() {
        var vivas = leerDebeGastoDesdeTabla();
        var pedido = debeGastoPendiente && debeGastoPendiente.length
            ? debeGastoPendiente
            : (debeGastoPedidoAgregar && debeGastoPedidoAgregar.length ? debeGastoPedidoAgregar : null);
        if (pedido && pedido.length > vivas.length) {
            for (var i = 0; i < pedido.length; i++) {
                var v = vivas[i];
                if (!v) {
                    continue;
                }
                if ((parseInt(pedido[i].cuenta_id, 10) || 0) <= 0 && v.cuenta_id > 0) {
                    pedido[i].cuenta_id = v.cuenta_id;
                    pedido[i].codigo = v.codigo;
                    pedido[i].nombre = v.nombre;
                }
            }
            return pedido;
        }
        if (vivas.length) {
            return vivas;
        }
        return pedido || [];
    }

    function recordarCuentaDebeGasto(idx, datos) {
        idx = parseInt(idx, 10) || 0;
        if (idx <= 0) {
            return;
        }
        var id = parseInt((datos && datos.id) || '0', 10) || 0;
        if (id <= 0) {
            delete cuentasDebeGastoManualPorIdx[String(idx)];
            return;
        }
        cuentasDebeGastoManualPorIdx[String(idx)] = {
            id: id,
            codigo: String((datos && datos.codigo) || ''),
            nombre: String((datos && datos.nombre) || '')
        };
    }

    function recordarCuentasDebeGastoDesdeLineas(lineas) {
        cuentasDebeGastoManualPorIdx = {};
        (lineas || []).forEach(function (l, i) {
            var id = parseInt(l.cuenta_id, 10) || 0;
            if (id <= 0) {
                return;
            }
            cuentasDebeGastoManualPorIdx[String(i + 1)] = {
                id: id,
                codigo: String(l.codigo || ''),
                nombre: String(l.nombre || '')
            };
        });
    }

    /** Copia la cuenta al mismo renglón del otro preview, sin disparar change. */
    function espejarCuentaDebeGasto(idx, datos, $origen) {
        idx = parseInt(idx, 10) || 0;
        if (idx <= 0) {
            return;
        }
        var id = parseInt((datos && datos.id) || '0', 10) || 0;
        $('.cp-asiento-cuenta-editable[data-debe-gasto-idx="' + idx + '"]').each(function () {
            if ($origen && $origen.length && this === $origen.get(0)) {
                return;
            }
            var $campo = $(this);
            $campo.find('.cuentacontable_id').val(id > 0 ? String(id) : '');
            $campo.find('.codigocuentacontable').val(id > 0 ? String((datos && datos.codigo) || '') : '');
            var nombreGasto = id > 0 ? String((datos && datos.nombre) || '') : '';
            $campo.find('.nombrecuentacontable').val(nombreGasto).attr('title', nombreGasto);
            if (typeof actualizarLinkEditarCuentaContable === 'function') {
                actualizarLinkEditarCuentaContable($campo, id);
            }
        });
    }

    function aplicarCuentasDebeGastoManualesEnEditores() {
        $.each(cuentasDebeGastoManualPorIdx, function (idx, datos) {
            var id = parseInt((datos && datos.id) || '0', 10) || 0;
            if (id <= 0) {
                return;
            }
            $('.cp-asiento-cuenta-editable[data-debe-gasto-idx="' + idx + '"]').each(function () {
                var $campo = $(this);
                if ((parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0) > 0) {
                    return;
                }
                escribirCuentaEnEditorNeto($campo, datos);
            });
        });
    }

    /** Semilla para «Agregar cuenta»: debe_gasto o neto_manual; si no hay filas, una vacía con el neto. */
    function leerSemillaDebeGasto() {
        var lineas = leerDebeGastoDesdeTabla();
        if (lineas.length) {
            return lineas;
        }
        var $wrap = $wrapAsientoTabla();
        var neto = parseFloat($wrap.attr('data-neto-imputable-gasto') || $wrap.data('neto-imputable-gasto') || '0') || 0;
        var mejor = null;
        targetsPreviewAsiento().find('tr.cp-asiento-linea-editable').each(function () {
            var $row = $(this);
            if ($row.hasClass('cp-debe-gasto-row')) {
                return;
            }
            var $campo = $row.find('.cp-asiento-cuenta-editable').first();
            var cuentaId = parseInt($campo.find('.cuentacontable_id').val() || '0', 10) || 0;
            var importe = parseMonto($row.find('td').eq(2).text() || '0');
            if (Math.abs(importe) < 0.0001 && neto > 0) {
                importe = neto;
            }
            var candidato = {
                cuenta_id: cuentaId,
                codigo: String($campo.find('.codigocuentacontable').val() || ''),
                nombre: String($campo.find('.nombrecuentacontable').val() || ''),
                importe: Math.round(Math.abs(importe) * 100) / 100,
                centrocosto_id: 0
            };
            if (!mejor || (mejor.cuenta_id <= 0 && cuentaId > 0)) {
                mejor = candidato;
            }
        });
        if (mejor) {
            return [mejor];
        }
        if (neto > 0) {
            return [{ cuenta_id: 0, codigo: '', nombre: '', importe: Math.round(neto * 100) / 100, centrocosto_id: 0 }];
        }
        return [];
    }

    /**
     * COM, OC de artículos, anticipo y contrato manual arman el Debe solos.
     * El atributo lo pone el preview: si no es 1, el reparto manual no existe.
     * @return {'si'|'no'|'ausente'}
     */
    function estadoRepartoGastoPantalla() {
        var $wraps = $wrapsAsientoTabla();
        if (!$wraps.length) {
            return 'ausente';
        }
        var permitido = false;
        $wraps.each(function () {
            if (String($(this).attr('data-permite-reparto-gasto') || '') === '1') {
                permitido = true;
            }
        });
        return permitido ? 'si' : 'no';
    }

    function descartarRepartoGastoManual(olvidarCuentas) {
        // No tumbar un «Agregar cuenta» en vuelo (el POST siguiente debe llevar el pedido).
        if (debeGastoPedidoAgregar && debeGastoPedidoAgregar.length) {
            debeGastoActivo = true;
            if (!debeGastoPendiente || !debeGastoPendiente.length) {
                debeGastoPendiente = debeGastoPedidoAgregar;
            }
            return;
        }
        debeGastoActivo = false;
        debeGastoPendiente = null;
        // Decisión explícita (COM, OC, anticipo, contrato o tipo sin asiento): el reparto ya no aplica.
        repartoGastoRecordado = null;
        if (olvidarCuentas) {
            cuentasDebeGastoManualPorIdx = {};
        }
        $('#cp-debe-gasto-hidden').empty();
        actualizarSinGuardarReparto([]);
    }

    function copiaRepartoGasto(lineas) {
        return (lineas || []).map(function (l) {
            return {
                cuenta_id: l.cuenta_id || 0,
                codigo: l.codigo || '',
                nombre: l.nombre || '',
                importe: l.importe || 0,
                centrocosto_id: l.centrocosto_id || 0
            };
        });
    }

    /** Firma comparable del reparto (cuenta, importe y CC). */
    function firmaRepartoGasto(lineas) {
        return JSON.stringify((lineas || []).map(function (l) {
            return [
                l.cuenta_id || 0,
                Math.round((parseFloat(l.importe) || 0) * 100),
                l.centrocosto_id || 0
            ];
        }));
    }

    /** Compara el reparto que se enviaría con el guardado y prende/apaga el aviso de salida. */
    function actualizarSinGuardarReparto(lineasAEnviar) {
        if (repartoGastoBase === null) {
            return;
        }
        repartoGastoSinGuardar = firmaRepartoGasto(lineasAEnviar) !== repartoGastoBase;
    }

    /**
     * Reenvía el último reparto visto cuando el DOM ya no lo trae y el servidor no lo descartó
     * (preview con error, o respuesta sin la tabla del asiento).
     */
    function reponerRepartoGastoRecordado() {
        if (!repartoGastoRecordado || !repartoGastoRecordado.length) {
            return false;
        }
        if (debeGastoPendiente || debeGastoPedidoAgregar) {
            return false;
        }
        debeGastoPendiente = copiaRepartoGasto(repartoGastoRecordado);
        debeGastoActivo = true;
        escribirDebeGastoHidden(lineasDebeGastoParaEnviar());
        actualizarSinGuardarReparto(lineasDebeGastoParaEnviar());
        return true;
    }

    function appendDebeGastoParams(params) {
        // Factura con COM u OC: no mandar debe_gasto (no debe pisar la provisión ni las cuentas de artículos).
        var estadoEnvio = estadoRepartoGastoPantalla();
        if (estadoEnvio === 'no' || (estadoEnvio !== 'si' && !tipoActualGeneraAsiento())) {
            return;
        }
        if (!debeGastoActivo && !debeGastoPendiente && !debeGastoPedidoAgregar) {
            return;
        }
        var lineas = lineasDebeGastoParaEnviar();
        if (!lineas.length) {
            // Marca presencia vacía para que el backend limpie el reparto.
            params.push({ name: 'debe_gasto_cuenta_ids[]', value: '' });
            params.push({ name: 'debe_gasto_importes[]', value: '' });
            return;
        }
        lineas.forEach(function (l) {
            params.push({ name: 'debe_gasto_cuenta_ids[]', value: l.cuenta_id > 0 ? String(l.cuenta_id) : '' });
            params.push({ name: 'debe_gasto_importes[]', value: String(l.importe) });
            params.push({ name: 'debe_gasto_centrocosto_ids[]', value: l.centrocosto_id > 0 ? String(l.centrocosto_id) : '' });
        });
    }

    function escribirDebeGastoHidden(lineas) {
        var $box = $('#cp-debe-gasto-hidden');
        if (!$box.length) {
            return;
        }
        $box.empty();
        if (!debeGastoActivo) {
            return;
        }
        if (!lineas || !lineas.length) {
            $box.append($('<input type="hidden" name="debe_gasto_cuenta_ids[]">').val(''));
            $box.append($('<input type="hidden" name="debe_gasto_importes[]">').val(''));
            return;
        }
        lineas.forEach(function (l) {
            $box.append($('<input type="hidden" name="debe_gasto_cuenta_ids[]">').val(
                l.cuenta_id > 0 ? String(l.cuenta_id) : ''
            ));
            $box.append($('<input type="hidden" name="debe_gasto_importes[]">').val(String(l.importe || 0)));
            $box.append($('<input type="hidden" name="debe_gasto_centrocosto_ids[]">').val(
                l.centrocosto_id > 0 ? String(l.centrocosto_id) : ''
            ));
        });
    }

    function sincronizarDebeGastoHiddenDesdeTabla() {
        var estado = estadoRepartoGastoPantalla();
        // Error de preview o respuesta sin la tabla del asiento, con tipo que sí genera asiento:
        // no tirar el reparto cargado. Se reenvía lo último que se vio en pantalla.
        if (estado === 'ausente' && tipoActualGeneraAsiento()) {
            if (reponerRepartoGastoRecordado()) {
                return;
            }
            // Sin nada que reponer: mismo criterio de antes, salvo un «Agregar» en vuelo.
            if (debeGastoPendiente || debeGastoPedidoAgregar) {
                return;
            }
            descartarRepartoGastoManual(false);
            return;
        }
        if (estado !== 'si') {
            // COM / OC / anticipo / contrato (o tipo sin asiento): olvidar el reparto manual.
            descartarRepartoGastoManual(estado === 'no');
            return;
        }
        var $wrap = $wrapAsientoTabla();
        var tieneRepartoPersistido = String($wrap.attr('data-tiene-reparto-gasto') || $wrap.data('tiene-reparto-gasto') || '') === '1';
        var vivas = leerDebeGastoDesdeTabla();
        if (vivas.length) {
            repartoGastoRecordado = copiaRepartoGasto(vivas);
        } else if (repartoGastoRecordado && repartoGastoRecordado.length
            && !debeGastoPendiente && !debeGastoPedidoAgregar) {
            // El preview volvió sin las filas del reparto (al cambiar de solapa): reponerlas.
            debeGastoPendiente = copiaRepartoGasto(repartoGastoRecordado);
        }
        // Solo activar si el usuario partió cuentas (pendiente) o el backend ya devolvió
        // origen debe_gasto. Un neto_manual solo NO debe mandar debe_gasto.
        // Siempre reescribir el hidden desde los dos paneles: el pendiente de «Agregar»
        // no debe tapar la cuenta cargada después en el preview de Conceptos.
        if (debeGastoPendiente || debeGastoPedidoAgregar || tieneRepartoPersistido || vivas.length) {
            debeGastoActivo = true;
            escribirDebeGastoHidden(lineasDebeGastoParaEnviar());
            actualizarAvisoSumaDebeGasto();
            actualizarSinGuardarReparto(lineasDebeGastoParaEnviar());
            return;
        }
        debeGastoActivo = false;
        escribirDebeGastoHidden([]);
        actualizarAvisoSumaDebeGasto();
        actualizarSinGuardarReparto([]);
    }

    /**
     * Destildado (default): no reparte el neto al agregar, quitar o editar cuentas.
     * El tilde vive en los dos paneles; el valor persiste fuera del HTML que pisa el preview.
     */
    function recalcularProrrateoDebeGasto() {
        return String($('#cp-debe-gasto-recalcular-prorrateo').val() || '0') === '1';
    }

    function aplicarEstadoRecalcularProrrateoEnPantalla() {
        var on = recalcularProrrateoDebeGasto();
        $('.cp-debe-gasto-recalcular-prorrateo').prop('checked', on);
    }

    function resumenSumaDebeGasto() {
        var $wrap = $wrapAsientoTabla();
        var neto = 0;
        if ($wrap.length) {
            neto = parseFloat($wrap.attr('data-neto-imputable-gasto') || $wrap.data('neto-imputable-gasto') || '0') || 0;
        }
        var lineas = leerDebeGastoDesdeTabla();
        if (!lineas.length && debeGastoPendiente) {
            lineas = debeGastoPendiente;
        }
        if (!lineas.length && debeGastoPedidoAgregar) {
            lineas = debeGastoPedidoAgregar;
        }
        var suma = 0;
        lineas.forEach(function (l) { suma += l.importe; });
        suma = Math.round(suma * 100) / 100;
        neto = Math.round(Math.abs(neto) * 100) / 100;
        return {
            lineas: lineas,
            suma: suma,
            neto: neto,
            diff: Math.round((suma - neto) * 100) / 100
        };
    }

    function actualizarAvisoSumaDebeGasto() {
        var $avisos = targetsPreviewAsiento().find('.cp-debe-gasto-aviso-suma, #cp-debe-gasto-aviso-suma');
        var $wrap = $wrapAsientoTabla();
        if (!$avisos.length || !$wrap.length) {
            actualizarTotalesAsientoEnVivo();
            return false;
        }
        var resumen = resumenSumaDebeGasto();
        if (!resumen.lineas.length) {
            $avisos.removeClass('text-danger').addClass('text-muted').text('');
            actualizarTotalesAsientoEnVivo();
            return true;
        }
        if (Math.abs(resumen.diff) <= 0.05) {
            $avisos.removeClass('text-danger').addClass('text-muted').text(
                'Suma gasto: ' + fmtMontoLocal(resumen.suma) + ' (ok)'
            );
            actualizarTotalesAsientoEnVivo();
            return true;
        }
        var texto;
        if (resumen.diff > 0.05) {
            texto = 'Suma gasto: ' + fmtMontoLocal(resumen.suma)
                + ' supera el neto ' + fmtMontoLocal(resumen.neto)
                + ' (exceso ' + fmtMontoLocal(resumen.diff) + ')';
        } else {
            texto = 'Suma gasto: ' + fmtMontoLocal(resumen.suma)
                + ' — falta ' + fmtMontoLocal(Math.abs(resumen.diff))
                + ' para el neto ' + fmtMontoLocal(resumen.neto);
        }
        $avisos.removeClass('text-muted').addClass('text-danger').text(texto);
        actualizarTotalesAsientoEnVivo();
        return false;
    }

    /**
     * Recalcula Totales Debe/Haber en pantalla al editar importes de gasto,
     * sin esperar al preview AJAX.
     */
    function actualizarTotalesAsientoEnVivo() {
        targetsPreviewAsiento().each(function () {
            var $panel = $(this);
            var $tabla = $panel.find('#tabla-asiento-comprobante-proveedor').first();
            var $debeCell = $panel.find('.cp-asiento-total-debe').first();
            var $haberCell = $panel.find('.cp-asiento-total-haber').first();
            if (!$tabla.length || !$debeCell.length) {
                return;
            }
            var sumaDebe = 0;
            $tabla.find('tbody tr').each(function () {
                var $tr = $(this);
                var $imp = $tr.find('.cp-debe-gasto-importe');
                if ($imp.length) {
                    sumaDebe += parseMonto($imp.val() || '0');
                    return;
                }
                var $tds = $tr.children('td');
                if ($tds.length < 3) {
                    return;
                }
                // Columna Debe (índice 2); ignorar filas solo-Haber.
                sumaDebe += parseMonto(String($tds.eq(2).text() || '').trim());
            });
            sumaDebe = Math.round(sumaDebe * 100) / 100;

            var $wrap = $panel.find('.cp-asiento-tabla-wrap, #cp-asiento-tabla-wrap').first();
            var totalComp = parseFloat($wrap.attr('data-total-comprobante') || '0') || 0;
            var sumaHaber = 0;
            $tabla.find('tbody tr').each(function () {
                var $tds = $(this).children('td');
                if ($tds.length < 4) {
                    return;
                }
                sumaHaber += parseMonto(String($tds.eq(3).text() || '').trim());
            });
            sumaHaber = Math.round(sumaHaber * 100) / 100;
            if (sumaHaber < 0.0001 && totalComp > 0) {
                sumaHaber = Math.round(totalComp * 100) / 100;
            }

            $debeCell.text(fmtMontoLocal(sumaDebe));
            if ($haberCell.length) {
                $haberCell.text(fmtMontoLocal(sumaHaber));
            }
            var descuadre = Math.abs(sumaDebe - sumaHaber) > 0.05;
            $debeCell.toggleClass('text-danger', descuadre);
            $haberCell.toggleClass('text-danger', descuadre);
        });
    }

    function setImporteDebeGastoInput($inp, monto) {
        if (!$inp || !$inp.length) {
            return;
        }
        var txt = fmtMontoLocal(Math.round(Math.abs(monto) * 100) / 100);
        var idx = parseInt($inp.closest('tr').attr('data-debe-gasto-idx') || '0', 10) || 0;
        if (idx > 0) {
            targetsPreviewAsiento()
                .find('tr.cp-debe-gasto-row[data-debe-gasto-idx="' + idx + '"] .cp-debe-gasto-importe')
                .val(txt);
            return;
        }
        $inp.val(txt);
    }

    /**
     * Al editar un importe de gasto, completa el otro (o el último) para cerrar el neto.
     * Con 2 cuentas: el no editado = neto − editado.
     * Con N>2: el último no editado absorbe el residual.
     */
    function completarResidualDebeGasto($inputEditado) {
        if (!$inputEditado || !$inputEditado.length) {
            return false;
        }
        var $tabla = $inputEditado.closest('table');
        var $wrap = $inputEditado.closest('#cp-asiento-tabla-wrap');
        if (!$tabla.length || !$wrap.length) {
            return false;
        }
        if (!recalcularProrrateoDebeGasto()) {
            return false;
        }
        var neto = parseFloat($wrap.attr('data-neto-imputable-gasto') || $wrap.data('neto-imputable-gasto') || '0') || 0;
        neto = Math.round(Math.abs(neto) * 100) / 100;
        if (neto < 0.0001) {
            return false;
        }
        var $inputs = $tabla.find('.cp-debe-gasto-importe');
        if ($inputs.length < 2) {
            return false;
        }
        var editado = Math.round(Math.abs(parseMonto($inputEditado.val() || '0')) * 100) / 100;
        setImporteDebeGastoInput($inputEditado, editado);

        var $otros = $inputs.filter(function () {
            return this !== $inputEditado.get(0);
        });
        if (!$otros.length) {
            return false;
        }

        var sumaFijos = editado;
        $otros.each(function (i) {
            if (i === $otros.length - 1) {
                return;
            }
            sumaFijos += Math.round(Math.abs(parseMonto($(this).val() || '0')) * 100) / 100;
        });
        var residual = Math.round((neto - sumaFijos) * 100) / 100;
        if (residual < 0) {
            residual = 0;
        }
        setImporteDebeGastoInput($otros.last(), residual);
        return true;
    }

    function capturarDebeGastoPendienteDesdeTabla() {
        if (!$filasDebeGasto().length && !debeGastoActivo && !debeGastoPendiente) {
            return;
        }
        debeGastoActivo = true;
        debeGastoPendiente = leerDebeGastoDesdeTabla();
        escribirDebeGastoHidden(debeGastoPendiente);
    }

    function sumaDebeGastoCuadraConNeto() {
        if (!$filasDebeGasto().length && !debeGastoPendiente) {
            return true;
        }
        return actualizarAvisoSumaDebeGasto();
    }

    function fmtMontoLocal(n) {
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
            return window.AsientoMontosFormato.fmt(n);
        }
        return (Math.round(n * 100) / 100).toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function redistribuirImportesDebeGasto(lineas, neto) {
        neto = Math.round(Math.abs(neto) * 100) / 100;
        var n = lineas.length;
        if (n <= 0) {
            return lineas;
        }
        if (n === 1) {
            lineas[0].importe = neto;
            return lineas;
        }
        var base = Math.floor((neto / n) * 100) / 100;
        var asignado = 0;
        for (var i = 0; i < n; i++) {
            if (i === n - 1) {
                lineas[i].importe = Math.round((neto - asignado) * 100) / 100;
            } else {
                lineas[i].importe = base;
                asignado = Math.round((asignado + base) * 100) / 100;
            }
        }
        return lineas;
    }

    function agregarCuentaDebeGasto() {
        var estado = estadoRepartoGastoPantalla();
        if (estado !== 'si') {
            alert(
                estado === 'ausente'
                    ? 'Espere a que cargue el preview del asiento e intente de nuevo.'
                    : 'No se puede agregar cuenta de gasto en este comprobante (el neto viene de COM, OC, anticipo o contrato).'
            );
            return;
        }
        var $wrap = $wrapAsientoTabla();
        var neto = parseFloat($wrap.attr('data-neto-imputable-gasto') || $wrap.data('neto-imputable-gasto') || '0') || 0;
        var lineas = leerSemillaDebeGasto();
        if (!lineas.length) {
            alert('No hay neto de gasto para repartir. Cargue conceptos IVA primero.');
            return;
        }
        // Nueva cuenta vacía (no exige que la primera ya tenga cuenta cargada).
        lineas.push({
            cuenta_id: 0,
            codigo: '',
            nombre: '',
            importe: 0,
            centrocosto_id: 0
        });
        if (recalcularProrrateoDebeGasto()) {
            lineas = redistribuirImportesDebeGasto(lineas, neto);
        }
        recordarCuentasDebeGastoDesdeLineas(lineas);
        debeGastoActivo = true;
        debeGastoPendiente = lineas;
        debeGastoPedidoAgregar = lineas.slice();
        debeGastoReintentoPendiente = true;
        pendienteFocoCuentaAsientoVacia = true;
        escribirDebeGastoHidden(lineas);
        actualizarAvisoSumaDebeGasto();
        programarPreviewAsiento(PREVIEW_COALESCER_MS);
    }

    function quitarCuentaDebeGasto($row) {
        if (estadoRepartoGastoPantalla() !== 'si') {
            return;
        }
        var $wrap = $wrapAsientoTabla();
        var neto = parseFloat($wrap.attr('data-neto-imputable-gasto') || $wrap.data('neto-imputable-gasto') || '0') || 0;
        var idxQuitar = parseInt($row.attr('data-debe-gasto-idx') || '0', 10) || 0;
        var lineas = [];
        leerDebeGastoDesdeTabla().forEach(function (l, i) {
            if (idxQuitar > 0 && (i + 1) === idxQuitar) {
                return;
            }
            lineas.push(l);
        });
        if (!lineas.length) {
            return;
        }
        if (recalcularProrrateoDebeGasto()) {
            lineas = redistribuirImportesDebeGasto(lineas, neto);
        }
        recordarCuentasDebeGastoDesdeLineas(lineas);
        debeGastoActivo = true;
        debeGastoPendiente = lineas;
        debeGastoPedidoAgregar = lineas.slice();
        debeGastoReintentoPendiente = true;
        escribirDebeGastoHidden(lineas);
        programarPreviewAsiento(PREVIEW_COALESCER_MS);
    }

    /** true tras entrar a solapa Asiento: enfocar 1ª cuenta vacía cuando llegue el preview. */
    var pendienteFocoCuentaAsientoVacia = false;

    function enfocarPrimeraCuentaAsientoVacia() {
        var $root = $rootPreviewAsiento();
        if (!$root.length) {
            return false;
        }
        var $campoVacio = $root.find('.cp-asiento-cuenta-editable').filter(function () {
            return (parseInt($(this).find('.cuentacontable_id').val() || '0', 10) || 0) <= 0;
        }).first();
        if (!$campoVacio.length) {
            return false;
        }
        var $codigo = $campoVacio.find('.codigocuentacontable').first();
        if (!$codigo.length || $codigo.prop('disabled') || $codigo.prop('readonly')) {
            return false;
        }
        setTimeout(function () {
            try {
                $codigo.trigger('focus').select();
            } catch (errFocus) {
                // ignore
            }
        }, 0);
        return true;
    }

    function leerCentrocostoAsientoFila($row) {
        var $sel = $row.find('.cp-asiento-centrocosto').first();
        if (!$sel.length) {
            return 0;
        }
        return parseInt($sel.val() || '0', 10) || 0;
    }

    function codigoCcDesdeTextoOpcion(texto) {
        var t = String(texto || '').trim();
        if (!t || t.indexOf('—') === 0 || t.indexOf('Seleccione') >= 0) {
            return '';
        }
        // "210 — Nombre" o "210-Nombre" o solo "210"
        var m = t.match(/^(\S+)/);
        return m ? m[1] : t;
    }

    function pintarCodigoCcConcepto($row, ccId, codigo) {
        if (!$row || !$row.length) {
            return;
        }
        ccId = parseInt(ccId || '0', 10) || 0;
        codigo = String(codigo || '').trim();
        var $hidden = $row.find('.cp-concepto-centrocosto');
        var $label = $row.find('.cp-concepto-cc-codigo');
        $hidden.val(ccId > 0 ? String(ccId) : '');
        $hidden.attr('data-cc-codigo', codigo);
        if (!$label.length) {
            return;
        }
        if (ccId > 0 && codigo !== '') {
            $label.text(codigo).removeClass('text-muted').addClass('font-weight-bold');
        } else if (ccId > 0) {
            $label.text(String(ccId)).removeClass('text-muted').addClass('font-weight-bold');
        } else {
            $label.text('—').removeClass('font-weight-bold').addClass('text-muted');
        }
    }

    function escribirCentrocostoConcepto(conceptoId, ccId, $soloFila, codigoCc) {
        conceptoId = parseInt(conceptoId, 10) || 0;
        if (conceptoId <= 0) {
            return;
        }
        var $filas = $soloFila && $soloFila.length
            ? $soloFila
            : $('#tbody-concepto-table tr.item-concepto');
        $filas.each(function () {
            var id = parseInt($(this).find('.concepto_ivacompra_id').val() || '0', 10) || 0;
            if (id !== conceptoId) {
                return;
            }
            pintarCodigoCcConcepto($(this), ccId, codigoCc || '');
        });
    }

    /**
     * Con un concepto abierto en N centros, el asiento trae N filas del mismo concepto_ivacompra_id.
     * El índice entre esas filas del asiento debe mapear 1:1 a la solapa Conceptos.
     * Sin $soloFila, escribirCentrocostoConcepto pisa TODOS los renglones con el mismo CC.
     *
     * Importante: el preview se clona en 2 paneles (Conceptos + Asiento). Contar filas en
     * ambos duplicaba el índice (0..3 con 2 CC) y el 2.º renglón de Asiento no alineaba
     * con ningún concepto → el CC elegido no se grababa y el preview volvía al anterior.
     */
    function filaConceptoAlineadaAAsiento($rowAsiento, conceptoId) {
        conceptoId = parseInt(conceptoId, 10) || 0;
        if (!$rowAsiento || !$rowAsiento.length || conceptoId <= 0) {
            return $();
        }
        var $filasConc = filasConceptoPorId(conceptoId);
        if (!$filasConc.length) {
            return $();
        }
        if ($filasConc.length === 1) {
            return $filasConc;
        }
        var $root = $rowAsiento.closest('.cp-asiento-preview-target');
        if (!$root.length) {
            $root = $rootPreviewAsiento();
        }
        var $asientoMismo = $root.find('tr[data-concepto-ivacompra-id="' + conceptoId + '"]');
        var idxConc = $asientoMismo.index($rowAsiento);
        if (idxConc < 0 || idxConc >= $filasConc.length) {
            return $();
        }
        return $filasConc.eq(idxConc);
    }

    /** Estado del modal «Prorratear cuenta por CC». */
    var cpProrratearCtx = {
        conceptoId: 0,
        cuentaId: 0,
        importeTotal: 0,
        centrosDisponibles: [],
        etiquetaCuenta: '',
        etiquetaConcepto: ''
    };

    function formatearMontoProrrateo(n) {
        return formatearMontoConcepto(n);
    }

    function parsePorcentajeProrrateo(val) {
        var t = String(val || '').trim().replace('%', '').replace(/\s/g, '');
        if (t === '') {
            return 0;
        }
        // 70,5 o 70.5
        if (t.indexOf(',') >= 0 && t.indexOf('.') >= 0) {
            t = t.replace(/\./g, '').replace(',', '.');
        } else if (t.indexOf(',') >= 0) {
            t = t.replace(',', '.');
        }
        var n = parseFloat(t);
        return isNaN(n) ? 0 : n;
    }

    function formatearPorcentajeProrrateo(n) {
        n = Math.round((parseFloat(n) || 0) * 100) / 100;
        if (Math.abs(n - Math.round(n)) < 0.0001) {
            return String(Math.round(n));
        }
        return String(n).replace('.', ',');
    }

    function prorratearAutoActivo() {
        return $('#cp-prorratear-auto').is(':checked');
    }

    /** Evita bucles % ↔ importe al sincronizar el modal. */
    var cpProrratearSyncLock = false;

    function filasConceptoPorId(conceptoId) {
        conceptoId = parseInt(conceptoId, 10) || 0;
        return $('#tbody-concepto-table tr.item-concepto').filter(function () {
            return (parseInt($(this).find('.concepto_ivacompra_id').val() || '0', 10) || 0) === conceptoId;
        });
    }

    function importeTotalConcepto(conceptoId) {
        var suma = 0;
        filasConceptoPorId(conceptoId).each(function () {
            suma += parseMonto($(this).find('.monto').val() || '0');
        });
        return Math.round(suma * 100) / 100;
    }

    function llenarSelectCcProrrateo($sel, elegido) {
        elegido = parseInt(elegido || '0', 10) || 0;
        var lista = cpProrratearCtx.centrosDisponibles || [];
        $sel.empty();
        if (lista.length !== 1) {
            $sel.append('<option value="">— Seleccione CC —</option>');
        }
        $.each(lista, function (_, value) {
            var id = parseInt(value.id, 10) || 0;
            if (id <= 0) {
                return;
            }
            var texto = $.trim((value.codigo || '') + (value.nombre ? ' — ' + value.nombre : ''));
            var $opt = $('<option/>').val(String(id)).text(texto || String(id));
            if (id === elegido) {
                $opt.prop('selected', true);
            }
            $sel.append($opt);
        });
        if (elegido > 0 && $sel.find('option[value="' + elegido + '"]').length === 0) {
            $sel.append($('<option/>').val(String(elegido)).text('#' + elegido).prop('selected', true));
        }
        if (elegido > 0) {
            $sel.val(String(elegido));
        }
    }

    function agregarFilaProrrateo(ccId, importe) {
        var tpl = document.getElementById('cp-prorratear-template-fila');
        if (!tpl || !tpl.content) {
            return $();
        }
        var $row = $(tpl.content.cloneNode(true));
        llenarSelectCcProrrateo($row.find('.cp-prorratear-cc'), ccId || 0);
        var $imp = $row.find('.cp-prorratear-importe');
        var $pct = $row.find('.cp-prorratear-pct');
        if (importe !== undefined && importe !== null && String(importe) !== '') {
            var impNum = parseFloat(importe) || 0;
            $imp.val(formatearMontoProrrateo(impNum));
            var total = Math.abs(cpProrratearCtx.importeTotal || 0);
            if (total > 0.0001) {
                $pct.val(formatearPorcentajeProrrateo((impNum / total) * 100));
            }
        }
        if (prorratearAutoActivo()) {
            $imp.prop('readonly', true);
            $pct.prop('readonly', true);
        }
        $('#cp-prorratear-tbody').append($row);
        formatearInputMontoEn($('#cp-prorratear-tbody tr.cp-prorratear-fila').last());
        return $('#cp-prorratear-tbody tr.cp-prorratear-fila').last();
    }

    function leerTrozosProrrateoModal() {
        var trozos = [];
        var vistos = {};
        $('#cp-prorratear-tbody tr.cp-prorratear-fila').each(function () {
            var $sel = $(this).find('.cp-prorratear-cc');
            var cc = parseInt($sel.val() || '0', 10) || 0;
            var importe = Math.round(Math.abs(parseMonto($(this).find('.cp-prorratear-importe').val() || '0')) * 100) / 100;
            var pct = parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0');
            if (cc <= 0) {
                return;
            }
            if (vistos[cc]) {
                trozos._duplicado = true;
                return;
            }
            vistos[cc] = true;
            trozos.push({
                centrocosto_id: cc,
                importe: importe,
                porcentaje: pct,
                codigo: codigoCcDesdeTextoOpcion($sel.find('option:selected').text())
            });
        });
        return trozos;
    }

    function sumaPorcentajesProrrateoModal() {
        var suma = 0;
        $('#cp-prorratear-tbody tr.cp-prorratear-fila').each(function () {
            if ((parseInt($(this).find('.cp-prorratear-cc').val() || '0', 10) || 0) <= 0) {
                return;
            }
            suma += parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0');
        });
        return Math.round(suma * 100) / 100;
    }

    /**
     * A partir de los % cargados arma importes; el último renglón con CC absorbe el redondeo
     * para que la suma de pesos iguale el total (útil con 70/10/20).
     */
    function recalcularImportesDesdePorcentajesProrrateo() {
        if (cpProrratearSyncLock || prorratearAutoActivo()) {
            return;
        }
        var total = Math.round(Math.abs(cpProrratearCtx.importeTotal || 0) * 100) / 100;
        if (total <= 0) {
            return;
        }
        var $todas = $('#cp-prorratear-tbody tr.cp-prorratear-fila');
        if (!$todas.length) {
            return;
        }
        var $conCc = $todas.filter(function () {
            return (parseInt($(this).find('.cp-prorratear-cc').val() || '0', 10) || 0) > 0;
        });
        cpProrratearSyncLock = true;
        // Primero: % → importe en todas las filas (sirve aunque falte elegir el CC).
        $todas.each(function () {
            var pct = parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0');
            var parte = Math.round((total * pct / 100) * 100) / 100;
            if (parte < 0) {
                parte = 0;
            }
            $(this).find('.cp-prorratear-importe').val(
                pct > 0 || parte > 0 ? formatearMontoProrrateo(parte) : ''
            );
        });
        // Si los % de filas con CC suman ~100, el último CC cierra centavos.
        if ($conCc.length >= 1) {
            var sumaPctCc = 0;
            $conCc.each(function () {
                sumaPctCc += parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0');
            });
            sumaPctCc = Math.round(sumaPctCc * 100) / 100;
            if (Math.abs(sumaPctCc - 100) <= 0.05) {
                var asignado = 0;
                $conCc.each(function (i) {
                    var pct = parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0');
                    var parte;
                    if (i === $conCc.length - 1) {
                        parte = Math.round((total - asignado) * 100) / 100;
                    } else {
                        parte = Math.round((total * pct / 100) * 100) / 100;
                        asignado = Math.round((asignado + parte) * 100) / 100;
                    }
                    if (parte < 0) {
                        parte = 0;
                    }
                    $(this).find('.cp-prorratear-importe').val(formatearMontoProrrateo(parte));
                });
            }
        }
        formatearInputMontoEn($('#cp-prorratear-tbody'));
        cpProrratearSyncLock = false;
    }

    function sincronizarPorcentajesDesdeImportesProrrateo() {
        if (cpProrratearSyncLock) {
            return;
        }
        var total = Math.abs(cpProrratearCtx.importeTotal || 0);
        cpProrratearSyncLock = true;
        $('#cp-prorratear-tbody tr.cp-prorratear-fila').each(function () {
            var importe = Math.abs(parseMonto($(this).find('.cp-prorratear-importe').val() || '0'));
            var $pct = $(this).find('.cp-prorratear-pct');
            if (total <= 0.0001) {
                $pct.val('');
                return;
            }
            if ((parseInt($(this).find('.cp-prorratear-cc').val() || '0', 10) || 0) <= 0 && importe < 0.0001) {
                $pct.val('');
                return;
            }
            $pct.val(formatearPorcentajeProrrateo((importe / total) * 100));
        });
        cpProrratearSyncLock = false;
    }

    function actualizarAvisoProrrateoModal() {
        var total = Math.round(Math.abs(cpProrratearCtx.importeTotal || 0) * 100) / 100;
        var trozos = leerTrozosProrrateoModal();
        var suma = 0;
        trozos.forEach(function (t) {
            suma += t.importe;
        });
        suma = Math.round(suma * 100) / 100;
        var sumaPct = sumaPorcentajesProrrateoModal();
        $('#cp-prorratear-suma').text(formatearMontoProrrateo(suma));
        $('#cp-prorratear-suma-pct').text(formatearPorcentajeProrrateo(sumaPct));
        var $aviso = $('#cp-prorratear-aviso');
        var diff = Math.round((suma - total) * 100) / 100;
        if (trozos._duplicado) {
            $aviso.removeClass('text-success text-muted').addClass('text-danger')
                .text('Hay centros de costo repetidos.');
            return false;
        }
        if (trozos.length === 0) {
            $aviso.removeClass('text-success text-danger').addClass('text-muted')
                .text('Elija al menos un centro de costo.');
            return false;
        }
        if (Math.abs(diff) > 0.009) {
            var hintPct = '';
            if (Math.abs(sumaPct - 100) > 0.05) {
                hintPct = ' (suma %: ' + formatearPorcentajeProrrateo(sumaPct) + ')';
            }
            $aviso.removeClass('text-success text-muted').addClass('text-danger')
                .text('La suma (' + formatearMontoProrrateo(suma) + ') debe igualar '
                    + formatearMontoProrrateo(total) + '.' + hintPct);
            return false;
        }
        $aviso.removeClass('text-danger text-muted').addClass('text-success')
            .text('Suma correcta'
                + (Math.abs(sumaPct - 100) <= 0.05 ? ' (100 %).' : '.'));
        return true;
    }

    function repartirIgualProrrateoModal() {
        if (!prorratearAutoActivo()) {
            actualizarAvisoProrrateoModal();
            return;
        }
        var total = Math.round(Math.abs(cpProrratearCtx.importeTotal || 0) * 100) / 100;
        var $filas = $('#cp-prorratear-tbody tr.cp-prorratear-fila').filter(function () {
            return (parseInt($(this).find('.cp-prorratear-cc').val() || '0', 10) || 0) > 0;
        });
        var n = $filas.length;
        if (n <= 0) {
            sincronizarPorcentajesDesdeImportesProrrateo();
            actualizarAvisoProrrateoModal();
            return;
        }
        var base = Math.floor((total * 100) / n) / 100;
        var pctBase = Math.floor((10000) / n) / 100;
        var asignado = 0;
        var pctAsignado = 0;
        cpProrratearSyncLock = true;
        $filas.each(function (i) {
            var parte;
            var pct;
            if (i === n - 1) {
                parte = Math.round((total - asignado) * 100) / 100;
                pct = Math.round((100 - pctAsignado) * 100) / 100;
            } else {
                parte = base;
                pct = pctBase;
                asignado = Math.round((asignado + parte) * 100) / 100;
                pctAsignado = Math.round((pctAsignado + pct) * 100) / 100;
            }
            $(this).find('.cp-prorratear-importe').val(formatearMontoProrrateo(parte));
            $(this).find('.cp-prorratear-pct').val(formatearPorcentajeProrrateo(pct));
        });
        // Filas sin CC quedan en 0 si auto.
        $('#cp-prorratear-tbody tr.cp-prorratear-fila').each(function () {
            if ((parseInt($(this).find('.cp-prorratear-cc').val() || '0', 10) || 0) <= 0) {
                $(this).find('.cp-prorratear-importe').val(formatearMontoProrrateo(0));
                $(this).find('.cp-prorratear-pct').val('');
            }
        });
        cpProrratearSyncLock = false;
        actualizarAvisoProrrateoModal();
    }

    function sincronizarReadonlyImportesProrrateo() {
        var auto = prorratearAutoActivo();
        $('#cp-prorratear-tbody .cp-prorratear-importe').prop('readonly', auto);
        $('#cp-prorratear-tbody .cp-prorratear-pct').prop('readonly', auto);
        if (auto) {
            repartirIgualProrrateoModal();
        } else {
            actualizarAvisoProrrateoModal();
        }
    }

    function cargarCentrosCuentaProrrateo(cuentaId) {
        var diferido = $.Deferred();
        cuentaId = parseInt(cuentaId || '0', 10) || 0;
        if (cuentaId <= 0) {
            diferido.resolve([]);
            return diferido.promise();
        }
        var base = typeof window.carpetaBase !== 'undefined' ? window.carpetaBase : '';
        $.get(base + '/contable/cuentacontable/leercuentacontablecentrocosto/' + cuentaId)
            .done(function (data) {
                var lista = [];
                if ($.isArray(data)) {
                    lista = data;
                } else if (data && $.isArray(data.data)) {
                    lista = data.data;
                } else if (data && $.isArray(data.centros)) {
                    lista = data.centros;
                }
                var reales = [];
                $.each(lista, function (_, value) {
                    var id = parseInt(value && value.id ? value.id : '0', 10) || 0;
                    if (id > 0) {
                        reales.push({
                            id: id,
                            codigo: String((value && value.codigo) || ''),
                            nombre: String((value && value.nombre) || '')
                        });
                    }
                });
                diferido.resolve(reales);
            })
            .fail(function () {
                diferido.resolve([]);
            });
        return diferido.promise();
    }

    function lineasDebeGastoMismaCuenta(cuentaId) {
        cuentaId = parseInt(cuentaId, 10) || 0;
        if (cuentaId <= 0) {
            return [];
        }
        return leerDebeGastoDesdeTabla().filter(function (l) {
            return (parseInt(l.cuenta_id, 10) || 0) === cuentaId;
        });
    }

    function importeTotalDebeGastoCuenta(cuentaId) {
        var suma = 0;
        lineasDebeGastoMismaCuenta(cuentaId).forEach(function (l) {
            suma += Math.abs(parseFloat(l.importe) || 0);
        });
        return Math.round(suma * 100) / 100;
    }

    function armarFilasInicialesProrrateo(existentes) {
        if (existentes.length >= 2) {
            $('#cp-prorratear-auto').prop('checked', false);
            existentes.forEach(function (t) {
                agregarFilaProrrateo(t.centrocosto_id, t.importe);
            });
            sincronizarReadonlyImportesProrrateo();
            return;
        }
        var ccInicial = existentes.length === 1 ? (existentes[0].centrocosto_id || 0) : 0;
        var nDefault = Math.min(5, Math.max(2, cpProrratearCtx.centrosDisponibles.length || 5));
        $('#cp-prorratear-n').val(String(nDefault));
        for (var i = 0; i < nDefault; i++) {
            agregarFilaProrrateo(i === 0 ? ccInicial : 0, '');
        }
        sincronizarReadonlyImportesProrrateo();
    }

    function abrirModalProrratearCuenta(opts) {
        opts = opts || {};
        var modo = String(opts.modo || 'concepto');
        var conceptoId = parseInt(opts.conceptoId || '0', 10) || 0;
        var cuentaId = parseInt(opts.cuentaId || '0', 10) || 0;
        if (cuentaId <= 0 || contabilizado) {
            return;
        }
        if (modo !== 'debe_gasto' && conceptoId <= 0) {
            return;
        }

        var total = 0;
        var etiquetaSecundaria = '';
        var existentes = [];

        if (modo === 'debe_gasto') {
            total = importeTotalDebeGastoCuenta(cuentaId);
            if (Math.abs(total) < 0.0001) {
                alert('No hay importe para prorratear en esta cuenta de gasto.');
                return;
            }
            etiquetaSecundaria = $.trim('Cuenta de gasto'
                + (opts.observacion ? ' · ' + opts.observacion : ''));
            lineasDebeGastoMismaCuenta(cuentaId).forEach(function (l) {
                var cc = parseInt(l.centrocosto_id, 10) || 0;
                var monto = Math.round(Math.abs(parseFloat(l.importe) || 0) * 100) / 100;
                if (cc > 0 || monto > 0) {
                    existentes.push({ centrocosto_id: cc, importe: monto });
                }
            });
        } else {
            total = importeTotalConcepto(conceptoId);
            if (Math.abs(total) < 0.0001) {
                // Fallback: suma de líneas del asiento con ese concepto.
                var sumaAsiento = 0;
                targetsPreviewAsiento().find('tr[data-concepto-ivacompra-id="' + conceptoId + '"]').each(function () {
                    var $tds = $(this).children('td');
                    sumaAsiento += Math.abs(parseMonto(String($tds.eq(2).text() || '').trim()));
                });
                total = Math.round(sumaAsiento * 100) / 100;
            }
            if (Math.abs(total) < 0.0001) {
                alert('No hay importe para prorratear en este concepto.');
                return;
            }

            var meta = conceptosMeta[conceptoId] || {};
            var $primera = filasConceptoPorId(conceptoId).first();
            var codigoConcepto = String(($primera.find('.codigo_concepto_ivacompra').val() || meta.codigo || '')).trim();
            var nombreConcepto = String(($primera.find('.nombre_concepto_ivacompra').val() || meta.nombre || '')).trim();
            etiquetaSecundaria = $.trim((codigoConcepto ? codigoConcepto + ' ' : '') + nombreConcepto
                + (opts.observacion ? ' · ' + opts.observacion : ''));

            filasConceptoPorId(conceptoId).each(function () {
                var cc = parseInt($(this).find('.cp-concepto-centrocosto').val() || '0', 10) || 0;
                var monto = Math.round(Math.abs(parseMonto($(this).find('.monto').val() || '0')) * 100) / 100;
                if (cc > 0 || monto > 0) {
                    existentes.push({ centrocosto_id: cc, importe: monto });
                }
            });
        }

        cpProrratearCtx = {
            modo: modo,
            conceptoId: conceptoId,
            cuentaId: cuentaId,
            importeTotal: total,
            centrosDisponibles: [],
            etiquetaCuenta: $.trim((opts.cuentaCodigo || '') + (opts.cuentaNombre ? ' — ' + opts.cuentaNombre : '')),
            etiquetaConcepto: etiquetaSecundaria,
            cuentaCodigo: String(opts.cuentaCodigo || ''),
            cuentaNombre: String(opts.cuentaNombre || '')
        };

        $('#cp-prorratear-cuenta-label').text(cpProrratearCtx.etiquetaCuenta || ('Cuenta #' + cuentaId));
        $('#cp-prorratear-concepto-label').text(cpProrratearCtx.etiquetaConcepto || '');
        $('#cp-prorratear-importe-label').text(formatearMontoProrrateo(total));
        $('#cp-prorratear-tbody').empty();
        $('#cp-prorratear-aviso').removeClass('text-danger text-success').addClass('text-muted').text('');
        $('#cp-prorratear-sin-cc').addClass('d-none');
        $('#cp-prorratear-auto').prop('checked', true);
        $('#cp-prorratear-n').val('5');

        cargarCentrosCuentaProrrateo(cuentaId).done(function (centros) {
            cpProrratearCtx.centrosDisponibles = centros || [];
            if (!cpProrratearCtx.centrosDisponibles.length) {
                $('#cp-prorratear-sin-cc').removeClass('d-none');
            }
            armarFilasInicialesProrrateo(existentes);
            $('#cp-prorratear-cuenta-modal').modal('show');
        });
    }

    function aplicarProrrateoDebeGastoAlAsiento(trozos) {
        if (estadoRepartoGastoPantalla() !== 'si') {
            alert('El reparto de gasto no está disponible en este comprobante.');
            return;
        }
        var cuentaId = parseInt(cpProrratearCtx.cuentaId || '0', 10) || 0;
        if (cuentaId <= 0) {
            return;
        }
        var codigo = String(cpProrratearCtx.cuentaCodigo || '');
        var nombre = String(cpProrratearCtx.cuentaNombre || '');
        var lineasActuales = leerDebeGastoDesdeTabla();
        if (!lineasActuales.length && debeGastoPendiente && debeGastoPendiente.length) {
            lineasActuales = debeGastoPendiente.slice();
        }
        var otras = [];
        var plantilla = null;
        lineasActuales.forEach(function (l) {
            if ((parseInt(l.cuenta_id, 10) || 0) === cuentaId) {
                if (!plantilla) {
                    plantilla = l;
                }
                return;
            }
            otras.push(l);
        });
        if (!plantilla) {
            plantilla = {
                cuenta_id: cuentaId,
                codigo: codigo,
                nombre: nombre,
                importe: 0,
                centrocosto_id: 0
            };
        }
        if (!codigo) {
            codigo = String(plantilla.codigo || '');
        }
        if (!nombre) {
            nombre = String(plantilla.nombre || '');
        }

        var nuevas = otras.slice();
        trozos.forEach(function (t) {
            nuevas.push({
                cuenta_id: cuentaId,
                codigo: codigo,
                nombre: nombre,
                importe: Math.round(Math.abs(parseFloat(t.importe) || 0) * 100) / 100,
                centrocosto_id: parseInt(t.centrocosto_id, 10) || 0
            });
        });

        recordarCuentasDebeGastoDesdeLineas(nuevas);
        debeGastoActivo = true;
        debeGastoPendiente = nuevas;
        debeGastoPedidoAgregar = nuevas.slice();
        debeGastoReintentoPendiente = true;
        escribirDebeGastoHidden(nuevas);
        $('#cp-prorratear-cuenta-modal').modal('hide');
        mostrarSolapa('#cp-solapa-asiento-contable');
        window.refrescarPreviewAsiento(true);
    }

    function aplicarProrrateoCuentaAlAsiento() {
        if (!actualizarAvisoProrrateoModal()) {
            alert('Corrija los importes o los centros de costo antes de aplicar.');
            return;
        }
        var trozos = leerTrozosProrrateoModal();
        if (!trozos.length || trozos._duplicado) {
            return;
        }
        if (String(cpProrratearCtx.modo || '') === 'debe_gasto') {
            aplicarProrrateoDebeGastoAlAsiento(trozos);
            return;
        }

        var conceptoId = cpProrratearCtx.conceptoId;
        var $existentes = filasConceptoPorId(conceptoId);
        if (!$existentes.length) {
            alert('No se encontraron renglones del concepto en la solapa Conceptos.');
            return;
        }

        var $plantilla = $existentes.first();
        var codigo = String($plantilla.find('.codigo_concepto_ivacompra').val() || '');
        var nombre = String($plantilla.find('.nombre_concepto_ivacompra').val() || '');
        var cuentaDebeId = parseInt($plantilla.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
        var cuentaDebeCodigo = String($plantilla.find('.cp-celda-cuenta-debe .codigocuentacontable').val() || '');
        var cuentaDebeNombre = String($plantilla.find('.cp-celda-cuenta-debe .nombrecuentacontable').val() || '');
        var meta = $.extend({}, conceptosMeta[conceptoId] || {}, {
            id: conceptoId,
            codigo: codigo,
            nombre: nombre,
            cuenta_debe_id: cuentaDebeId || (conceptosMeta[conceptoId] && conceptosMeta[conceptoId].cuenta_debe_id) || 0,
            cuenta_debe_codigo: cuentaDebeCodigo,
            cuenta_debe_nombre: cuentaDebeNombre
        });

        $existentes.remove();
        trozos.forEach(function (t) {
            agregarFilaConcepto(meta, t.importe);
            var $nueva = $('#tbody-concepto-table tr.item-concepto').last();
            escribirCentrocostoConcepto(conceptoId, t.centrocosto_id, $nueva, t.codigo || '');
            if (cuentaDebeId > 0) {
                $nueva.find('.cp-celda-cuenta-debe .cuentacontable_id').val(String(cuentaDebeId));
                $nueva.find('.cp-celda-cuenta-debe .codigocuentacontable').val(cuentaDebeCodigo);
                $nueva.find('.cp-celda-cuenta-debe .nombrecuentacontable').val(cuentaDebeNombre);
            }
        });
        actualizarColumnaCuentaDebe();
        marcarAvisosConceptosLocales();
        $('#cp-prorratear-cuenta-modal').modal('hide');
        mostrarSolapa('#cp-solapa-asiento-contable');
        window.refrescarPreviewAsiento(true);
    }

    $(document).on('click', '.cp-prorratear-cuenta', function (e) {
        e.preventDefault();
        var $btn = $(this);
        abrirModalProrratearCuenta({
            modo: String($btn.attr('data-modo') || 'concepto'),
            conceptoId: parseInt($btn.attr('data-concepto-ivacompra-id') || '0', 10) || 0,
            cuentaId: parseInt($btn.attr('data-cuenta-id') || '0', 10) || 0,
            cuentaCodigo: String($btn.attr('data-cuenta-codigo') || ''),
            cuentaNombre: String($btn.attr('data-cuenta-nombre') || ''),
            observacion: String($btn.attr('data-observacion') || '')
        });
    });

    $(document).on('click', '#cp-prorratear-agregar-fila', function (e) {
        e.preventDefault();
        agregarFilaProrrateo(0, '');
        sincronizarReadonlyImportesProrrateo();
    });

    $(document).on('click', '#cp-prorratear-preparar-n', function (e) {
        e.preventDefault();
        var n = parseInt($('#cp-prorratear-n').val() || '0', 10) || 0;
        if (n < 1) {
            n = 1;
        }
        if (n > 30) {
            n = 30;
        }
        $('#cp-prorratear-n').val(String(n));
        var previos = leerTrozosProrrateoModal().filter(function (t) {
            return t.centrocosto_id > 0;
        });
        $('#cp-prorratear-tbody').empty();
        for (var i = 0; i < n; i++) {
            var prev = previos[i] || {};
            agregarFilaProrrateo(prev.centrocosto_id || 0, prorratearAutoActivo() ? '' : (prev.importe || ''));
        }
        sincronizarReadonlyImportesProrrateo();
    });

    $(document).on('click', '.cp-prorratear-quitar', function (e) {
        e.preventDefault();
        var $tbody = $('#cp-prorratear-tbody');
        if ($tbody.find('tr.cp-prorratear-fila').length <= 1) {
            $(this).closest('tr').find('.cp-prorratear-cc').val('');
            $(this).closest('tr').find('.cp-prorratear-importe').val('');
            $(this).closest('tr').find('.cp-prorratear-pct').val('');
            sincronizarReadonlyImportesProrrateo();
            return;
        }
        $(this).closest('tr').remove();
        sincronizarReadonlyImportesProrrateo();
    });

    $(document).on('change', '#cp-prorratear-auto', function () {
        sincronizarReadonlyImportesProrrateo();
    });

    $(document).on('change', '#cp-prorratear-tbody .cp-prorratear-cc', function () {
        if (prorratearAutoActivo()) {
            repartirIgualProrrateoModal();
        } else {
            // Si ya hay % cargados (70/10/20), recalcular pesos al elegir el CC.
            var hayPct = false;
            $('#cp-prorratear-tbody tr.cp-prorratear-fila').each(function () {
                if (parsePorcentajeProrrateo($(this).find('.cp-prorratear-pct').val() || '0') > 0) {
                    hayPct = true;
                    return false;
                }
            });
            if (hayPct) {
                recalcularImportesDesdePorcentajesProrrateo();
            }
            actualizarAvisoProrrateoModal();
        }
    });

    $(document).on('input change', '#cp-prorratear-tbody .cp-prorratear-pct', function () {
        if (prorratearAutoActivo() || cpProrratearSyncLock) {
            return;
        }
        recalcularImportesDesdePorcentajesProrrateo();
        actualizarAvisoProrrateoModal();
    });

    $(document).on('blur', '#cp-prorratear-tbody .cp-prorratear-pct', function () {
        if (prorratearAutoActivo() || cpProrratearSyncLock) {
            return;
        }
        var $pct = $(this);
        var n = parsePorcentajeProrrateo($pct.val() || '0');
        if (String($pct.val() || '').trim() !== '') {
            $pct.val(formatearPorcentajeProrrateo(n));
        }
        // Con % cerca de 100, el último CC absorbe el redondeo de centavos.
        if (Math.abs(sumaPorcentajesProrrateoModal() - 100) <= 0.05) {
            recalcularImportesDesdePorcentajesProrrateo();
        }
        actualizarAvisoProrrateoModal();
    });

    $(document).on('input change blur', '#cp-prorratear-tbody .cp-prorratear-importe', function () {
        if (prorratearAutoActivo() || cpProrratearSyncLock) {
            return;
        }
        sincronizarPorcentajesDesdeImportesProrrateo();
        actualizarAvisoProrrateoModal();
    });

    $(document).on('click', '#cp-prorratear-aplicar', function (e) {
        e.preventDefault();
        // Si cargaron % a 100, forzar pesos con residual antes de validar.
        if (!prorratearAutoActivo() && Math.abs(sumaPorcentajesProrrateoModal() - 100) <= 0.05) {
            recalcularImportesDesdePorcentajesProrrateo();
        }
        aplicarProrrateoCuentaAlAsiento();
    });

    function filaPideAbrirCentroCosto($row, pedido) {
        if (!pedido || !$row || !$row.length || !$row.is(':visible')) {
            return false;
        }
        if (pedido.tipo === 'gasto') {
            return (parseInt($row.attr('data-debe-gasto-idx') || '0', 10) || 0) === pedido.id;
        }
        return (parseInt($row.attr('data-concepto-ivacompra-id') || '0', 10) || 0) === pedido.id;
    }

    function aplicarCentrosCostoEnPreview() {
        if (typeof window.cargarCentrosCostoEnSelect !== 'function') {
            return;
        }
        var pedido = cpCcAbrir;
        cpCcAbrir = null;
        $('.cp-asiento-centrocosto').each(function () {
            var $ya = $(this);
            var $filaYa = $ya.closest('tr');
            if (String($filaYa.attr('data-origen') || '') === 'impuesto') {
                return;
            }
            var ccYa = parseInt($ya.attr('data-cc-actual') || '0', 10) || 0;
            var conceptoYa = parseInt($filaYa.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
            if (conceptoYa > 0 && ccYa > 0) {
                var $filaConc = filaConceptoAlineadaAAsiento($filaYa, conceptoYa);
                if (!$filaConc.length) {
                    return;
                }
                var codigoYa = codigoCcDesdeTextoOpcion($ya.find('option:selected').text())
                    || String($ya.find('option[value="' + ccYa + '"]').text() || '');
                escribirCentrocostoConcepto(
                    conceptoYa,
                    ccYa,
                    $filaConc,
                    codigoCcDesdeTextoOpcion(codigoYa)
                );
            }
        });
        $('.cp-asiento-centrocosto').each(function () {
            var $sel = $(this);
            var cuentaId = parseInt($sel.attr('data-cuenta-id') || '0', 10) || 0;
            var actual = parseInt($sel.attr('data-cc-actual') || $sel.val() || '0', 10) || 0;
            var $row = $sel.closest('tr');
            window.cargarCentrosCostoEnSelect($sel, cuentaId, actual).done(function (res) {
                if (!res || !res.maneja) {
                    $sel.closest('td').text('—');
                    return;
                }
                var esIva = String($row.attr('data-origen') || '') === 'impuesto';
                var conceptoId = parseInt($row.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
                var codigoRes = codigoCcDesdeTextoOpcion($sel.find('option:selected').text());
                var $filaConc = (!esIva && conceptoId > 0)
                    ? filaConceptoAlineadaAAsiento($row, conceptoId)
                    : $();
                if ($filaConc.length && res.id > 0) {
                    escribirCentrocostoConcepto(conceptoId, res.id, $filaConc, codigoRes);
                }
                if (!esIva && res.auto && res.id > 0 && res.id !== actual) {
                    // Incluir índice de fila (solo este panel): misma cuenta abierta en 2 CC.
                    var $rootFila = $row.closest('.cp-asiento-preview-target');
                    var idxFila = $rootFila.find('tr').index($row);
                    var claveAuto = String(cuentaId) + ':' + String(idxFila) + ':' + String(res.id);
                    if (cpCcAutoHecho[claveAuto]) {
                        return;
                    }
                    cpCcAutoHecho[claveAuto] = true;
                    $sel.attr('data-cc-actual', String(res.id));
                    if ($row.hasClass('cp-debe-gasto-row')) {
                        sincronizarDebeGastoHiddenDesdeTabla();
                    }
                    if ($filaConc.length) {
                        escribirCentrocostoConcepto(
                            conceptoId,
                            res.id,
                            $filaConc,
                            codigoCcDesdeTextoOpcion($sel.find('option:selected').text())
                        );
                    }
                    window.refrescarPreviewAsiento(true);
                    return;
                }
                if (pedido && filaPideAbrirCentroCosto($row, pedido) && res.cantidad > 1 && (res.id <= 0)) {
                    if (typeof window.abrirListaCentroCosto === 'function') {
                        window.abrirListaCentroCosto($sel.get(0));
                    }
                }
            });
        });
    }

    function trasRenderPreviewAsiento() {
        aplicarCuentasDebeGastoManualesEnEditores();
        aplicarEstadoRecalcularProrrateoEnPantalla();
        var pendienteAntes = debeGastoPendiente && debeGastoPendiente.length
            ? debeGastoPendiente
            : (debeGastoPedidoAgregar && debeGastoPedidoAgregar.length ? debeGastoPedidoAgregar : null);
        var cantPendiente = pendienteAntes ? pendienteAntes.length : 0;
        debeGastoPendiente = null;
        sincronizarDebeGastoHiddenDesdeTabla();
        // Primer preview con tabla del asiento: lo que trae es lo guardado. Desde acá se mide «sin guardar».
        if (repartoGastoBase === null && estadoRepartoGastoPantalla() === 'si') {
            repartoGastoBase = firmaRepartoGasto(leerDebeGastoDesdeTabla());
            repartoGastoSinGuardar = false;
        }
        var cantVivas = leerDebeGastoDesdeTabla().length;
        // «Agregar cuenta» mandó N líneas pero el HTML volvió con menos: reenviar una vez.
        if (cantPendiente > cantVivas && pendienteAntes && pendienteAntes.length && debeGastoReintentoPendiente) {
            debeGastoReintentoPendiente = false;
            debeGastoActivo = true;
            debeGastoPendiente = pendienteAntes;
            debeGastoPedidoAgregar = pendienteAntes.slice();
            escribirDebeGastoHidden(pendienteAntes);
            actualizarAvisoSumaDebeGasto();
            programarPreviewAsiento(PREVIEW_COALESCER_MS);
            return;
        }
        debeGastoReintentoPendiente = false;
        if (cantVivas >= cantPendiente || cantPendiente === 0) {
            debeGastoPedidoAgregar = null;
        }
        aplicarCentrosCostoEnPreview();
        formatearInputMontoEn($('#cp-asiento-preview-body'));
        formatearInputMontoEn($('#cp-asiento-preview-conceptos'));
        if (typeof window.activa_eventos_consultacuentacontable === 'function') {
            window.activa_eventos_consultacuentacontable();
        }
        if (pendienteFocoCuentaAsientoVacia) {
            pendienteFocoCuentaAsientoVacia = false;
            enfocarPrimeraCuentaAsientoVacia();
        }
    }

    function recargarPreviewAsiento() {
        if (contabilizado || !previewUrl) {
            if (!previewUrl && window.console && console.warn) {
                console.warn('CP preview: falta data-preview-url en #form-comprobante-proveedor');
            }
            return;
        }

        // Alta vacía / sin montos: no pegarle al backend (evita asiento_preview_error
        // «No hay conceptos con monto», comprobante_id 0, total 0).
        if (formularioSinDatosParaAsiento()) {
            var $targetsVacios = targetsPreviewAsiento();
            if ($targetsVacios.length) {
                $targetsVacios.css('opacity', 1).removeData('loading');
            }
            actualizarBadgeAsiento(false);
            return;
        }

        // Consulta de proveedor en curso (código escrito, id todavía vacío): no reemplazar el asiento
        // con un error de cuenta que desaparece cuando vuelve el GET.
        var proveedorIdActual = parseInt($('#proveedor_id').val() || '0', 10) || 0;
        var codigoProveedorActual = String($('#codigoproveedor').val() || '').trim();
        if (proveedorIdActual <= 0 && codigoProveedorActual !== '') {
            return;
        }

        var payloadPreview = serializarFormularioPreview();
        // Mismo payload que el último POST: no repetir (varios refrescarPreviewAsiento(true) en ráfaga).
        if (previewPayloadEnviado !== null && previewPayloadEnviado === payloadPreview) {
            return;
        }

        var seq = ++previewSeq;
        var $targets = targetsPreviewAsiento();
        if ($targets.length) {
            $targets.data('loading', 1);
            $targets.css('opacity', 0.55);
        }

        if (previewXhr && previewXhr.readyState !== 4) {
            previewXhr.abort();
        }

        previewPayloadEnviado = payloadPreview;
        previewUltimoEnvioMs = Date.now();
        previewXhr = $.ajax({
            url: previewUrl,
            type: 'POST',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val()
            },
            data: payloadPreview
        })
            .done(function (res) {
                if (seq !== previewSeq) {
                    return;
                }
                // Preservar foco de cabecera (proveedor, etc.): role=alert / re-render no debe sacarlo.
                var focoAntes = document.activeElement;
                var focoId = (focoAntes && focoAntes.id) ? focoAntes.id : '';
                var focoEsCabecera = !!(focoAntes && (
                    focoId === 'codigoproveedor'
                    || focoId === 'empresa_id'
                    || focoId === 'numerocomprobante'
                    || focoId === 'fechacomprobante'
                    || focoId === 'fechavencimiento'
                    || $(focoAntes).closest('#cp-solapa-principal').length
                ));

                if ($targets.length && res && typeof res.html === 'string') {
                    // No reemplazar un asiento válido por el error «sin conceptos» de un request viejo
                    // o de un formulario aún incompleto (deja la solapa vacía).
                    var errorPreview = String(res.error || '');
                    var wipePorSinConceptos = errorPreview.indexOf('No hay conceptos con monto') >= 0;
                    if (wipePorSinConceptos && formularioSinDatosParaAsiento()) {
                        $targets.css('opacity', 1).removeData('loading');
                        actualizarBadgeAsiento(false);
                        return;
                    }
                    if (wipePorSinConceptos && $targets.find('table tbody tr.cp-asiento-linea-editable, table tbody tr td .cp-asiento-cuenta-editable').length) {
                        $targets.css('opacity', 1).removeData('loading');
                        return;
                    }
                    $targets.html(res.html);
                    // El HTML nuevo puede venir sin la cuenta si un request viejo ganó la carrera;
                    // reaplicar la elección manual del operador.
                    aplicarCuentasAsientoManualesEnEditores();
                    trasRenderPreviewAsiento();
                }
                $targets.css('opacity', 1).removeData('loading');
                var ahora = new Date();
                var hh = String(ahora.getHours()).padStart(2, '0');
                var mm = String(ahora.getMinutes()).padStart(2, '0');
                var ss = String(ahora.getSeconds()).padStart(2, '0');
                $('#cp-preview-asiento-status').text('Actualizado ' + hh + ':' + mm + ':' + ss);
                renderBannerAvisos(res.avisos || [], res.error || null);
                aplicarAvisosProveedor(res.avisos || []);
                var coherencia = validarCoherenciaConceptosPantalla();
                var hayProblemaAsiento = !formularioSinDatosParaAsiento()
                    && !!(res.error || (res.avisos && res.avisos.length) || !coherencia.valido);
                actualizarBadgeAsiento(hayProblemaAsiento);

                if (focoEsCabecera && focoId) {
                    var elFoco = document.getElementById(focoId);
                    if (elFoco && document.activeElement !== elFoco) {
                        try {
                            elFoco.focus();
                        } catch (errRestoreFocus) {
                            // ignore
                        }
                    }
                }
            })
            .fail(function (xhr, status) {
                if (seq !== previewSeq) {
                    return;
                }
                $targets.css('opacity', 1).removeData('loading');
                if (status === 'abort') {
                    return;
                }
                // Permitir reintento del mismo payload tras error de red/HTTP.
                previewPayloadEnviado = null;
                var msg = 'No se pudo actualizar el preview del asiento';
                if (xhr && xhr.status) {
                    msg += ' (HTTP ' + xhr.status + ')';
                }
                $('#cp-preview-asiento-status').text('Error al actualizar');
                renderBannerAvisos([], msg);
            });
    }

    function tipoActualGeneraAsiento() {
        var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
        if (typeof window.cpTipoGeneraAsiento === 'function') {
            return window.cpTipoGeneraAsiento(tipoId);
        }
        return true;
    }

    function aplicarUiAsientoPorTipo() {
        var genera = tipoActualGeneraAsiento();
        var $ui = $('.cp-asiento-ui');
        var $colIva = $('#cp-conceptos-col-iva');
        if (genera) {
            $ui.removeClass('d-none');
            $colIva.removeClass('col-12').addClass('col-lg-6');
        } else {
            $ui.addClass('d-none');
            $colIva.removeClass('col-lg-6').addClass('col-12');
            $('#cp-asiento-avisos-banner').addClass('d-none').empty();
            // Si estaba en la solapa asiento, volver a datos.
            if ($('#cp-solapa-asiento-contable').hasClass('active')
                || $('#cp-boton-asiento-contable').hasClass('active')) {
                $('#cp-boton-principal').tab('show');
            }
        }
    }

    function programarPreviewAsiento(esperaMs) {
        if (contabilizado) {
            return;
        }
        // Aunque el tipo no genere asiento (FAI, FAM, NDA, etc.) el total de cabecera
        // tiene que seguir a los conceptos: es readonly y V04 lo compara al grabar.
        sincronizarTotalesDesdeConceptos();
        if (!tipoActualGeneraAsiento()) {
            $('#cp-asiento-avisos-banner').addClass('d-none').empty();
            return;
        }
        marcarAvisosConceptosLocales();
        renderBannerCoherenciaConceptos(validarCoherenciaConceptosPantalla());
        var espera = typeof esperaMs === 'number' ? esperaMs : PREVIEW_DEBOUNCE_MS;
        if (previewUltimoEnvioMs > 0) {
            var falta = PREVIEW_DEBOUNCE_MS - (Date.now() - previewUltimoEnvioMs);
            if (falta > espera) {
                espera = falta;
            }
        }
        clearTimeout(previewTimer);
        previewTimer = setTimeout(function () {
            previewTimer = null;
            recargarPreviewAsiento();
        }, espera);
    }

    /**
     * Campos que no cambian el asiento (o ya tienen handler propio).
     * Evita POST de preview por cada tecla en cabecera/observaciones/archivos.
     */
    function debeIgnorarParaPreview($el) {
        if (!$el || !$el.length) {
            return true;
        }
        if ($el.closest('.modal').length) {
            return true;
        }
        if ($el.is(':file') || $el.attr('type') === 'file') {
            return true;
        }
        if ($el.closest('.cp-asiento-cuenta-editable').length || $el.hasClass('cp-asiento-centrocosto')) {
            return true;
        }
        if ($el.hasClass('cp-debe-gasto-importe')) {
            return true;
        }
        var name = String($el.attr('name') || $el.attr('id') || '').toLowerCase();
        if (/observ|coment|archivo|nombrearchivo|busqueda|filtro|password/.test(name)) {
            return true;
        }
        return false;
    }

    window.refrescarPreviewAsiento = function (inmediato) {
        // «Inmediato» junta la cascada de handlers de una misma acción (80 ms)
        // y, si ya hubo un POST hace menos de 480 ms, espera el resto.
        programarPreviewAsiento(inmediato ? PREVIEW_COALESCER_MS : PREVIEW_DEBOUNCE_MS);
    };

    $('#cp-tabs-comprobante a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
        var href = $(e.target).attr('href') || '';
        if (href === '#cp-solapa-recepciones-com') {
            actualizarUiRecepcionesCom();
        }
        if (href === '#cp-solapa-asiento-contable' || href === '#cp-solapa-conceptos') {
            if (href === '#cp-solapa-asiento-contable') {
                pendienteFocoCuentaAsientoVacia = true;
            }
            if (href === '#cp-solapa-conceptos') {
                enfocarPrimerConceptoCp();
            }
            window.refrescarPreviewAsiento(true);
            // Fallback si el preview no vuelve a renderizar (ya estaba al día).
            if (href === '#cp-solapa-asiento-contable') {
                setTimeout(function () {
                    if (pendienteFocoCuentaAsientoVacia) {
                        pendienteFocoCuentaAsientoVacia = false;
                        enfocarPrimeraCuentaAsientoVacia();
                    }
                }, 400);
            }
        }
    });

    $('#agrega_renglon_concepto').on('click', function (e) {
        e.preventDefault();
        var renglon = $('#template-renglon-concepto').html();
        var $nuevo = $(renglon);
        $('#tbody-concepto-table').append($nuevo);
        if (contratoImputacionManual()) {
            aplicarCuentaContratoEnFila($nuevo, true);
        } else {
            $nuevo.find('.cp-celda-cuenta-debe').addClass('d-none');
            actualizarColumnaCuentaDebe();
        }
        formatearInputMontoEn($nuevo);
        setTimeout(function () {
            $nuevo.find('.codigo_concepto_ivacompra').trigger('focus').select();
        }, 0);
        // Renglón vacío: no refrescar asiento (evita abortar un preview en curso).
    });

    $('#agrega_renglon_cp_articulo').on('click', function (e) {
        e.preventDefault();
        var tpl = document.getElementById('template-renglon-cp-articulo');
        if (!tpl || !tpl.content) {
            return;
        }
        var $nuevo = $(tpl.content.cloneNode(true));
        $('#tbody-cp-articulo-table').append($nuevo);
        formatearInputMontoEn($('#tbody-cp-articulo-table tr.item-cp-articulo').last());
        setTimeout(function () {
            $('#tbody-cp-articulo-table tr.item-cp-articulo').last().find('.codigoarticulo').trigger('focus').select();
        }, 0);
    });

    $(document).on('click', '.eliminar_cp_articulo', function (e) {
        e.preventDefault();
        $(this).closest('tr').remove();
    });

    if (typeof activa_eventos_consultaarticulo === 'function') {
        activa_eventos_consultaarticulo();
    }

    // F1 / Enter en SKU de la solapa Artículos (mismo patrón que conceptos IVA).
    function esTeclaF1ArticuloCp(e) {
        return e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112 || e.which === 112);
    }

    function abrirConsultaArticuloDesdeCodigoCp($input) {
        var $btn = $input.closest('tr.item-cp-articulo').find('.consultaarticulo').first();
        if ($btn.length) {
            $btn.trigger('click');
            return;
        }
        $input.closest('td').find('.consultaarticulo').first().trigger('click');
    }

    $(document).on('keydown', '#cp-articulo-table .codigoarticulo', function (e) {
        if (esTeclaF1ArticuloCp(e)) {
            e.preventDefault();
            e.stopPropagation();
            if ($('#consultaarticuloModal').hasClass('show') || $('#consultaarticuloModal').is(':visible')) {
                return;
            }
            abrirConsultaArticuloDesdeCodigoCp($(this));
            return;
        }
        if (e.key !== 'Enter' && e.which !== 13) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        var $input = $(this);
        var sku = String($input.val() || '').trim();
        if (sku === '') {
            abrirConsultaArticuloDesdeCodigoCp($input);
            return;
        }
        // Dispara el resolver por SKU de stock/articulo/consulta.js
        $input.trigger('change');
        var $next = $input.closest('tr.item-cp-articulo').find('input[name="articulo_codigos_proveedor[]"]');
        if ($next.length) {
            setTimeout(function () {
                $next.trigger('focus').select();
            }, 50);
        }
    });

    if (!window.__cpArticuloF1CaptureActivo) {
        document.addEventListener('keydown', function (e) {
            if (!esTeclaF1ArticuloCp(e)) {
                return;
            }
            if (!$('#form-comprobante-proveedor').length && !$('#cp-articulo-table').length) {
                return;
            }
            var t = e.target;
            if (!t || !t.classList || !t.classList.contains('codigoarticulo')) {
                return;
            }
            if (!t.closest || !t.closest('#cp-articulo-table')) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            abrirConsultaArticuloDesdeCodigoCp($(t));
        }, true);
        window.__cpArticuloF1CaptureActivo = true;
    }

    $(document).on('click', '.eliminar_concepto', function (e) {
        e.preventDefault();
        $(this).closest('tr').remove();
        programarPreviewAsiento();
    });

    $(document).on('keydown', '#tbody-concepto-table .monto', function (e) {
        if (e.key !== 'Enter' && e.which !== 13) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        var $row = $(this).closest('tr');
        aplicarAlicuotasDesdeGravado($row);
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.formatearInput === 'function') {
            window.AsientoMontosFormato.formatearInput(this);
        }
        var coherencia = validarCoherenciaConceptosPantalla();
        renderBannerCoherenciaConceptos(coherencia);
        marcarAvisosConceptosLocales();
        // No agregar renglón vacío al Enter: abortaba el preview y podía confundir al grabar.
        sincronizarTotalesDesdeConceptos();
        window.refrescarPreviewAsiento(true);
        var $siguienteMonto = $row.nextAll('tr.item-concepto').find('.monto').filter(function () {
            return !this.disabled;
        }).first();
        if ($siguienteMonto.length) {
            $siguienteMonto.trigger('focus').select();
            return;
        }
        $(this).trigger('blur');
    });

    $(document).on('change', '#tbody-concepto-table .monto', function () {
        aplicarAlicuotasDesdeGravado($(this).closest('tr.item-concepto'));
    });

    $(document).on('click', '#cp-refrescar-preview-conceptos', function (e) {
        e.preventDefault();
        window.refrescarPreviewAsiento(true);
    });

    $(document).on('click', '#cp-ir-solapa-asiento', function (e) {
        e.preventDefault();
        mostrarSolapa('#cp-solapa-asiento-contable');
    });

    function formatearMonto(n) {
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
            return window.AsientoMontosFormato.fmt(n);
        }
        return (Math.round(n * 100) / 100).toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function importeComparableComDesdeConceptos() {
        var letra = String($('#letra').val() || '').toUpperCase().trim();
        var total = 0;
        var gravado = 0;
        var exento = 0;
        var impuestoInterno = 0;
        var sumaSinExento = 0;
        var hayLineas = false;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10);
            var monto = parseMonto($row.find('.monto').val() || '0');
            if (conceptoId <= 0 || Math.abs(monto) < 0.0001) {
                return;
            }
            hayLineas = true;
            total += monto;
            var meta = conceptosMeta[conceptoId] || {};
            var tip = String(meta.tipoconcepto || '').toUpperCase();
            var codigo = String(meta.codigo || '');
            if (esImpuestoInterno(tip, codigo)) {
                impuestoInterno += monto;
                sumaSinExento += monto;
            } else if (esExento(tip, codigo)) {
                exento += monto;
            } else if (TIPOS_NETO.indexOf(tip) >= 0) {
                gravado += monto;
                sumaSinExento += monto;
            } else {
                sumaSinExento += monto;
            }
        });
        if (!hayLineas) {
            return 0;
        }
        if (letra !== '' && letra !== 'A') {
            return Math.round(total * 100) / 100;
        }
        var totalDoc = parseMonto($('#total').val() || '0');
        if (exentoIntegraTotal(totalDoc, sumaSinExento, exento)) {
            gravado += exento;
        }
        if (gravado <= 0) {
            var subtotal = parseMonto($('#subtotal').val() || '0');
            if (subtotal > 0) {
                gravado = subtotal;
            }
        } else {
            var subtotalNeto = parseMonto($('#subtotal').val() || '0');
            if (subtotalNeto > 0 && Math.abs(subtotalNeto - gravado) <= 1) {
                gravado = subtotalNeto;
            }
        }
        if (gravado <= 0) {
            return Math.round(total * 100) / 100;
        }
        if (comSeleccionadasIncluyenIi()) {
            return Math.round((gravado + impuestoInterno) * 100) / 100;
        }
        return Math.round(gravado * 100) / 100;
    }

    function textoPlano(valor) {
        return String(valor == null ? '' : valor)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    /**
     * Ya facturado a restar de las COM marcadas: facturas de esas recepciones
     * (una sola vez si una factura está en más de una) y, si la OC es anticipada,
     * el anticipo sin COM (con entregas parciales, la parte de cada COM marcada).
     * No incluye facturas del legajo ligadas a otra COM.
     */
    function yaFacturadoDeSeleccion($bloque) {
        var mapa = {};
        try {
            mapa = JSON.parse($bloque.attr('data-ya-facturado-por-com') || '{}');
        } catch (errMapa) {
            mapa = {};
        }
        if (!mapa || typeof mapa !== 'object') {
            mapa = {};
        }
        var porId = {};
        $('.cp-com-check:checked').each(function () {
            var id = String($(this).closest('.cp-com-fila').attr('data-recepcion-id') || '');
            var items = mapa[id] || [];
            if (!Array.isArray(items)) {
                return;
            }
            items.forEach(function (item) {
                var cid = parseInt(item && item.id, 10) || 0;
                if (cid <= 0) {
                    return;
                }
                porId[cid] = item;
            });
        });
        var suma = 0;
        var etiquetas = [];
        Object.keys(porId).forEach(function (cid) {
            suma += parseFloat(porId[cid].importe) || 0;
            if (porId[cid].etiqueta) {
                etiquetas.push(textoPlano(porId[cid].etiqueta));
            }
        });
        var anticipadas = 0;
        if ($bloque.attr('data-oc-anticipada') === '1') {
            var anticipoPorCom = null;
            try {
                anticipoPorCom = JSON.parse($bloque.attr('data-anticipo-por-com') || 'null');
            } catch (errAnticipo) {
                anticipoPorCom = null;
            }
            if (anticipoPorCom && typeof anticipoPorCom === 'object') {
                $('.cp-com-check:checked').each(function () {
                    var id = String($(this).closest('.cp-com-fila').attr('data-recepcion-id') || '');
                    anticipadas += parseFloat(anticipoPorCom[id]) || 0;
                });
            } else {
                anticipadas = parseFloat($bloque.attr('data-anticipadas-sin-com')) || 0;
            }
        }
        if (Math.abs(anticipadas) > 0.005) {
            etiquetas.push('anticipo sin COM ' + formatearMonto(anticipadas));
        }
        return {
            importe: Math.round((suma + anticipadas) * 100) / 100,
            etiquetas: etiquetas
        };
    }

    function actualizarUiRecepcionesCom() {
        var $bloque = $('#cp-bloque-recepciones-com');
        if (!$bloque.length) {
            return;
        }

        var modo = $('#modo_carga').val();
        if (modo === 'ASIGNA_RECEPCION') {
            $bloque.show();
        } else {
            $bloque.hide();
        }

        var toleranciaPct = parseFloat($bloque.attr('data-tolerancia-pct')) || 0;
        var importeRef = importeComparableComDesdeConceptos();
        if (!(importeRef > 0)) {
            importeRef = parseFloat($bloque.attr('data-importe-ref')) || 0;
        } else {
            $bloque.attr('data-importe-ref', String(importeRef));
        }
        var yaSeleccion = yaFacturadoDeSeleccion($bloque);
        var yaFacturado = yaSeleccion.importe;
        var cupoNc = parseFloat($bloque.attr('data-cupo-nc')) || 0;
        var ncSinImporte = $bloque.attr('data-nc-sin-importe') === '1';

        var sumaCom = 0;
        var checks = 0;
        $('.cp-com-check:checked').each(function () {
            checks++;
            var $fila = $(this).closest('.cp-com-fila');
            sumaCom += parseFloat($fila.attr('data-importe-com')) || 0;
            var id = String($fila.attr('data-recepcion-id'));
            $('.cp-com-articulos-bloque[data-recepcion-id="' + id + '"]').show();
        });
        $('.cp-com-check:not(:checked)').each(function () {
            var id = String($(this).closest('.cp-com-fila').attr('data-recepcion-id'));
            $('.cp-com-articulos-bloque[data-recepcion-id="' + id + '"]').hide();
        });

        if (checks > 0) {
            $('#cp-com-articulos-vacio').hide();
        } else {
            $('#cp-com-articulos-vacio').show();
        }

        var $resumen = $('#cp-com-resumen-diferencia');
        if (checks === 0) {
            $resumen
                .removeClass('alert-success alert-warning alert-danger')
                .addClass('alert-secondary')
                .html('<i class="fa fa-info-circle"></i> Seleccione al menos una recepción COM.')
                .show();
            return;
        }

        var sumaComDisponible = Math.max(0, sumaCom - yaFacturado);
        var excesoBruto = Math.max(0, Math.round((importeRef - sumaComDisponible) * 100) / 100);
        var cupoEfectivo = cupoNc;
        if (ncSinImporte && excesoBruto > 0.005) {
            cupoEfectivo = Math.max(cupoEfectivo, excesoBruto);
        }
        var cupoAplicado = Math.min(excesoBruto, Math.max(0, cupoEfectivo));
        var importeEfectivo = Math.round((importeRef - cupoAplicado) * 100) / 100;
        var diff = Math.abs(importeEfectivo - sumaComDisponible);
        var pct = sumaComDisponible > 0.00001 ? (diff / Math.abs(sumaComDisponible)) * 100 : (diff > 0.05 ? 100 : 0);
        var okCentavos = diff <= 0.05;
        var okTol = okCentavos || pct <= toleranciaPct + 0.0001;
        var cls = okTol ? 'alert-success' : 'alert-danger';
        var detalleYa = '';
        if (yaFacturado > 0.005) {
            detalleYa = ' − ya facturado en esta recepción <strong>' + formatearMonto(yaFacturado) + '</strong>';
            if (yaSeleccion.etiquetas.length) {
                detalleYa += ' (' + yaSeleccion.etiquetas.join(', ') + ')';
            }
            detalleYa += ' = disponible <strong>' + formatearMonto(sumaComDisponible) + '</strong>';
        }
        var msg;
        if (okTol && okCentavos) {
            msg = 'La factura está bien: el neto <strong>' + formatearMonto(importeRef) +
                '</strong> coincide con la provisión de la COM seleccionada (<strong>' +
                formatearMonto(sumaCom) + '</strong>' + detalleYa + ').';
            if (cupoAplicado > 0.005 && excesoBruto > 0.05) {
                msg += ' El excedente está cubierto por una NC del legajo.';
            }
        } else {
            msg = 'Provisión de la COM seleccionada: <strong>' + formatearMonto(sumaCom) + '</strong>' + detalleYa;
            msg += ' · Neto factura: <strong>' + formatearMonto(importeRef) + '</strong>';
            if (cupoAplicado > 0.005) {
                if (ncSinImporte && cupoNc < excesoBruto - 0.005) {
                    msg += ' · NC del legajo pendiente de carga (sin importe) cubre el exceso';
                } else {
                    msg += ' · Cupo NC legajo: <strong>' + formatearMonto(cupoAplicado) + '</strong>' +
                        ' (neto efectivo <strong>' + formatearMonto(importeEfectivo) + '</strong>)';
                }
            }
            msg += ' · Diferencia: <strong>' + formatearMonto(diff) +
                '</strong> (' + formatearMonto(pct) + '%) · Tolerancia: ' + formatearMonto(toleranciaPct) + '%';
            if (!okTol) {
                msg += ' — <strong>fuera de tolerancia</strong> (al guardar se devolverá el legajo a Compras).';
            } else if (cupoAplicado > 0.005 && excesoBruto > 0.05) {
                msg += ' — cubierto por NC del legajo; el excedente neto se prorratea en el asiento sobre artículos OC.';
            } else if (!okCentavos && diff > 0) {
                msg += ' — dentro de tolerancia; el excedente neto se prorratea en el asiento sobre artículos COM.';
            }
        }
        $resumen.removeClass('alert-secondary alert-success alert-warning alert-danger').addClass(cls).html(msg).show();
    }

    function toggleBloqueRecepcionesCom() {
        actualizarUiRecepcionesCom();
        programarPreviewAsiento();
    }

    $('#modo_carga').on('change', function () {
        toggleBloqueRecepcionesCom();
        actualizarColumnaCuentaDebe();
        marcarAvisosConceptosLocales();
    });
    toggleBloqueRecepcionesCom();

    // change/blur: cabecera, selects, etc. (no cada tecla).
    $form.on('change', 'input, select, textarea', function () {
        var $el = $(this);
        if (debeIgnorarParaPreview($el)) {
            return;
        }
        programarPreviewAsiento();
    });
    // input solo en montos de concepto: el operador espera ver el asiento al tipear importes.
    $form.on('input', '#tbody-concepto-table .monto', function () {
        var $el = $(this);
        if (debeIgnorarParaPreview($el)) {
            return;
        }
        programarPreviewAsiento();
    });

    /** Último input de gasto tocado (para completar residual tras formato es-AR). */
    var $ultimoDebeGastoImporteEditado = $();

    // Tras formatear es-AR en blur (montos_formato.js dispara asiento:monto-actualizado).
    $(document).on('asiento:monto-actualizado', function () {
        if (editandoDebeGastoImporte) {
            editandoDebeGastoImporte = false;
            if ($ultimoDebeGastoImporteEditado.length) {
                completarResidualDebeGasto($ultimoDebeGastoImporteEditado);
            }
            capturarDebeGastoPendienteDesdeTabla();
            if (!sumaDebeGastoCuadraConNeto()) {
                return;
            }
        }
        window.refrescarPreviewAsiento(true);
    });

    $(document).on('change', '#tbody-concepto-table .concepto_ivacompra_id, #tbody-concepto-table .monto, #tbody-concepto-table .cp-celda-cuenta-debe .cuentacontable_id', function () {
        marcarAvisosConceptosLocales();
        actualizarUiRecepcionesCom();
        programarPreviewAsiento();
    });

    $(document).on('change', '.cp-asiento-cuenta-editable .cuentacontable_id', function () {
        var $campo = $(this).closest('.cp-asiento-cuenta-editable');
        var $filaCc = $campo.closest('tr');
        if ($campo.data('debe-gasto') || $campo.closest('tr.cp-debe-gasto-row').length) {
            cpCcAbrir = {
                tipo: 'gasto',
                id: parseInt($filaCc.attr('data-debe-gasto-idx') || $campo.attr('data-debe-gasto-idx') || '0', 10) || 0
            };
            var idxGasto = parseInt($campo.attr('data-debe-gasto-idx') || $campo.closest('tr').attr('data-debe-gasto-idx') || '0', 10) || 0;
            var datosGasto = datosCuentaDesdeEditor($campo);
            recordarCuentaDebeGasto(idxGasto, datosGasto);
            espejarCuentaDebeGasto(idxGasto, datosGasto, $campo);
            sincronizarDebeGastoHiddenDesdeTabla();
            window.refrescarPreviewAsiento(true);
            return;
        }
        var conceptoId = parseInt($campo.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
        cpCcAbrir = { tipo: 'concepto', id: conceptoId };
        recordarCuentaAsientoManual(conceptoId, {
            id: parseInt($(this).val() || '0', 10) || 0,
            codigo: String($campo.find('.codigocuentacontable').val() || ''),
            nombre: String($campo.find('.nombrecuentacontable').val() || '')
        });
        sincronizarCuentasAsientoAConceptos();
        marcarAvisosConceptosLocales();
        window.refrescarPreviewAsiento(true);
    });

    $(document).on('change', '.cp-asiento-centrocosto', function () {
        var $sel = $(this);
        var cc = parseInt($sel.val() || '0', 10) || 0;
        var $row = $sel.closest('tr');
        var conceptoId = parseInt($row.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
        var idx = parseInt($row.attr('data-debe-gasto-idx') || '0', 10) || 0;
        var codigoCcSel = codigoCcDesdeTextoOpcion($sel.find('option:selected').text());
        var textoCcSel = String($sel.find('option:selected').text() || '').trim();
        cpCcAbrir = null;
        $sel.attr('data-cc-actual', cc > 0 ? String(cc) : '');
        if (conceptoId > 0) {
            var $filaConcSel = filaConceptoAlineadaAAsiento($row, conceptoId);
            if ($filaConcSel.length) {
                escribirCentrocostoConcepto(conceptoId, cc, $filaConcSel, codigoCcSel);
            }
        }
        var conceptoMultiCc = conceptoId > 0 && filasConceptoPorId(conceptoId).length > 1;
        var cuentaIdFila = parseInt($row.attr('data-cuenta-id') || '0', 10) || 0;
        var origenFila = String($row.attr('data-origen') || '');
        $('.cp-asiento-centrocosto').each(function () {
            if (this === $sel.get(0)) {
                return;
            }
            var $otroSel = $(this);
            var $otra = $otroSel.closest('tr');
            var mismoGasto = idx > 0 && (parseInt($otra.attr('data-debe-gasto-idx') || '0', 10) || 0) === idx;
            var mismoConcepto = !conceptoMultiCc
                && conceptoId > 0
                && (parseInt($otra.attr('data-concepto-ivacompra-id') || '0', 10) || 0) === conceptoId;
            // Neto / gasto → impuesto interno de la misma cuenta (misma sala A&B).
            var origenOtra = String($otra.attr('data-origen') || '');
            var mismaCuentaIi = cuentaIdFila > 0
                && (parseInt($otra.attr('data-cuenta-id') || '0', 10) || 0) === cuentaIdFila
                && (
                    (origenFila === 'neto_manual' || origenFila === 'debe_gasto')
                    && origenOtra === 'impuesto_interno'
                );
            if (mismoGasto || mismoConcepto || mismaCuentaIi) {
                // El otro panel puede no tener aún la opción (select cargado async).
                if (cc > 0 && $otroSel.find('option[value="' + cc + '"]').length === 0) {
                    $otroSel.append(
                        $('<option/>').val(String(cc)).text(textoCcSel || String(cc))
                    );
                }
                $otroSel.val(cc > 0 ? String(cc) : '');
                $otroSel.attr('data-cc-actual', cc > 0 ? String(cc) : '');
                if (mismaCuentaIi) {
                    var conceptoIi = parseInt($otra.attr('data-concepto-ivacompra-id') || '0', 10) || 0;
                    if (conceptoIi > 0) {
                        escribirCentrocostoConcepto(
                            conceptoIi,
                            cc,
                            null,
                            codigoCcDesdeTextoOpcion($otroSel.find('option:selected').text())
                        );
                    }
                }
            }
        });
        if ($row.hasClass('cp-debe-gasto-row')) {
            // Fijar el reparto en memoria con el CC nuevo antes del POST del preview.
            capturarDebeGastoPendienteDesdeTabla();
            sincronizarDebeGastoHiddenDesdeTabla();
        }
        window.refrescarPreviewAsiento(true);
    });

    $(document).on('change', '.cp-debe-gasto-recalcular-prorrateo', function () {
        $('#cp-debe-gasto-recalcular-prorrateo').val($(this).is(':checked') ? '1' : '0');
        aplicarEstadoRecalcularProrrateoEnPantalla();
    });

    $(document).on('click', '.cp-debe-gasto-agregar, #cp-debe-gasto-agregar', function (e) {
        e.preventDefault();
        e.stopPropagation();
        agregarCuentaDebeGasto();
    });

    $(document).on('click', '.cp-debe-gasto-quitar', function (e) {
        e.preventDefault();
        quitarCuentaDebeGasto($(this).closest('tr.cp-debe-gasto-row'));
    });

    $(document).on('focus', '.cp-debe-gasto-importe', function () {
        var el = this;
        setTimeout(function () {
            try {
                el.select();
            } catch (errSel) {
                // ignore
            }
        }, 0);
    });

    $(document).on('input', '.cp-debe-gasto-importe', function () {
        editandoDebeGastoImporte = true;
        $ultimoDebeGastoImporteEditado = $(this);
        capturarDebeGastoPendienteDesdeTabla();
        actualizarAvisoSumaDebeGasto();
    });

    $(document).on('change blur', '.cp-debe-gasto-importe', function () {
        editandoDebeGastoImporte = true;
        $ultimoDebeGastoImporteEditado = $(this);
        completarResidualDebeGasto($(this));
        capturarDebeGastoPendienteDesdeTabla();
        if (!sumaDebeGastoCuadraConNeto()) {
            return;
        }
        window.refrescarPreviewAsiento(true);
    });

    // Enter en importe de gasto: formatear, validar suma vs neto y refrescar (como monto en conceptos).
    $(document).on('keydown', '.cp-debe-gasto-importe', function (e) {
        if (e.key !== 'Enter' && e.which !== 13) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        var $input = $(this);
        editandoDebeGastoImporte = true;
        $ultimoDebeGastoImporteEditado = $input;
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.formatearInput === 'function') {
            window.AsientoMontosFormato.formatearInput(this);
        }
        completarResidualDebeGasto($input);
        capturarDebeGastoPendienteDesdeTabla();
        var cuadra = sumaDebeGastoCuadraConNeto();
        actualizarAvisoSumaDebeGasto();
        if (!cuadra) {
            try {
                $input.trigger('focus').select();
            } catch (errFocusImp) {
                // ignore
            }
            return;
        }
        window.refrescarPreviewAsiento(true);
        var $row = $input.closest('tr.cp-debe-gasto-row');
        var $nextImp = $row.nextAll('tr.cp-debe-gasto-row').first().find('.cp-debe-gasto-importe');
        if ($nextImp.length) {
            try {
                $nextImp.trigger('focus').select();
            } catch (errNextImp) {
                // ignore
            }
            return;
        }
        var $nextCuenta = $row.nextAll('tr.cp-asiento-linea-editable').first()
            .find('.cp-asiento-cuenta-editable .codigocuentacontable');
        if ($nextCuenta.length) {
            try {
                $nextCuenta.trigger('focus').select();
            } catch (errNextCta) {
                // ignore
            }
            return;
        }
        $input.trigger('blur');
    });

    function ymdFechaCarga(valor) {
        return String(valor || '').substring(0, 10);
    }

    // Tope futuro: solo si la fecha impresa es posterior a hoy; llega hasta ella, sin pasar de hoy + tolerancia.
    function topeContabilizacionFuturo(hoy, comp, dias) {
        if (!comp || comp <= hoy) {
            return hoy;
        }
        var limite = sumarDiasYmd(hoy, dias);
        if (!limite) {
            return hoy;
        }
        return comp <= limite ? comp : limite;
    }

    function techoFechaContabilizacion(hoy, guardada, comp, minOp, diasFuturo) {
        var tope = hoy;
        if (guardada && guardada < tope) {
            tope = guardada;
        }
        if (comp && comp > tope && comp <= hoy) {
            tope = comp;
        }
        if (comp && comp > hoy) {
            var topeFuturo = topeContabilizacionFuturo(hoy, comp, parseInt(diasFuturo, 10) || 0);
            if (topeFuturo > tope) {
                tope = topeFuturo;
            }
        }
        if (minOp && minOp > tope && minOp <= hoy) {
            tope = minOp;
        }
        return tope;
    }

    function sumarDiasYmd(ymd, dias) {
        var p = String(ymd || '').split('-');
        if (p.length !== 3) {
            return '';
        }
        var fecha = new Date(Date.UTC(Number(p[0]), Number(p[1]) - 1, Number(p[2])));
        if (isNaN(fecha.getTime())) {
            return '';
        }
        fecha.setUTCDate(fecha.getUTCDate() + (parseInt(dias, 10) || 0));
        var mes = String(fecha.getUTCMonth() + 1).padStart(2, '0');
        var dia = String(fecha.getUTCDate()).padStart(2, '0');
        return fecha.getUTCFullYear() + '-' + mes + '-' + dia;
    }

    function topeFechaComprobanteContraIva(ancla, dias, maxFuturo) {
        var tope = sumarDiasYmd(ancla, dias);
        if (maxFuturo && tope && tope > maxFuturo) {
            return maxFuturo;
        }
        return tope;
    }

    function mensajeFechaComprobantePosterior(dias) {
        if ((parseInt(dias, 10) || 0) > 0) {
            return 'La fecha del comprobante no puede ser más de ' + dias + ' días posterior a la fecha de contabilización.';
        }
        return 'La fecha del comprobante no puede ser posterior a la fecha de contabilización.';
    }

    function fechaCubiertaPorAperturaComprobante(ivaEl, ivaYmd) {
        var crudo = String(ivaEl.getAttribute('data-aperturas') || '').trim();
        if (!crudo || !ivaYmd) {
            return false;
        }
        var rangos;
        try {
            rangos = JSON.parse(crudo);
        } catch (e) {
            return false;
        }
        if (!Array.isArray(rangos)) {
            return false;
        }
        for (var i = 0; i < rangos.length; i++) {
            var desde = ymdFechaCarga(rangos[i] && rangos[i].desde);
            var hasta = ymdFechaCarga(rangos[i] && rangos[i].hasta);
            if (desde && hasta && ivaYmd >= desde && ivaYmd <= hasta) {
                return true;
            }
        }
        return false;
    }

    function avisoPeriodoCerradoComprobante(ivaEl, ivaYmd) {
        var cierre = ymdFechaCarga(ivaEl.getAttribute('data-cierre-hasta'));
        var guardada = ymdFechaCarga(ivaEl.getAttribute('data-fecha-guardada'));
        var textoServidor = String($('#cp-aviso-periodo-cerrado-texto').attr('data-texto-inicial') || '').trim();
        if (textoServidor && guardada && ivaYmd === guardada) {
            return textoServidor;
        }
        var fechaTxt = (function (ymd) {
            var p = String(ymd || '').split('-');
            return p.length === 3 ? (p[2] + '/' + p[1] + '/' + p[0]) : ymd;
        })(ivaYmd);
        var cierreTxt = cierre ? (function (ymd) {
            var p = String(ymd || '').split('-');
            return p.length === 3 ? (p[2] + '/' + p[1] + '/' + p[0]) : ymd;
        })(cierre) : '';
        var aviso = cierreTxt
            ? ('El período contable está cerrado hasta el ' + cierreTxt
                + '. No puede registrar operaciones con fecha ' + fechaTxt
                + ' en Cuentas a pagar (facturas de proveedor).'
                + ' Solicite una apertura programada al encargado de contaduría.')
            : ('El período contable está cerrado. No puede registrar operaciones con fecha ' + fechaTxt
                + ' en Cuentas a pagar (facturas de proveedor).'
                + ' Solicite una apertura programada al encargado de contaduría.');
        return aviso
            + ' Mientras el período esté cerrado no se puede actualizar el comprobante,'
            + ' ni cambiar cuentas o centros de costo.';
    }

    function mostrarAvisoPeriodoCerrado(texto) {
        var $aviso = $('#cp-aviso-periodo-cerrado');
        if (!$aviso.length) {
            return;
        }
        var limpio = String(texto || '').trim();
        if (!limpio) {
            $aviso.addClass('d-none');
            return;
        }
        $('#cp-aviso-periodo-cerrado-texto').text(limpio);
        $aviso.removeClass('d-none');
    }

    function mensajeFechasCargaComprobante() {
        var compEl = document.getElementById('fechacomprobante');
        var ivaEl = document.getElementById('fechaiva');
        if (!compEl || !ivaEl) {
            return '';
        }
        var comp = ymdFechaCarga(compEl.value);
        var iva = ymdFechaCarga(ivaEl.value);
        var hoy = ymdFechaCarga(ivaEl.getAttribute('data-hoy'));
        var guardada = ymdFechaCarga(ivaEl.getAttribute('data-fecha-guardada'));
        var minOp = ymdFechaCarga(ivaEl.getAttribute('data-min-operable'));
        if (!hoy) {
            hoy = ymdFechaCarga(ivaEl.getAttribute('max')) || comp;
        }
        var diasTol = parseInt(compEl.getAttribute('data-tolerancia-dias') || '0', 10) || 0;
        var topeIva = techoFechaContabilizacion(hoy, guardada, comp, minOp, diasTol);
        var maxFuturo = ymdFechaCarga(compEl.getAttribute('data-max-futuro'));
        // La fecha impresa no lleva max nativo: con valor 30/10 y tope 04/11, Chrome
        // no deja pasar el mes a noviembre (intentaría 30/11). La tolerancia se valida acá.
        if (compEl.hasAttribute('max')) {
            compEl.removeAttribute('max');
        }
        // Reescribir max/min con el mismo valor reinicia el año en Chrome de Windows (queda 0004).
        if (topeIva && ivaEl.max !== topeIva) {
            ivaEl.max = topeIva;
        }
        if (minOp && topeIva && minOp <= topeIva) {
            if (ivaEl.min !== minOp) {
                ivaEl.min = minOp;
            }
        } else if (ivaEl.hasAttribute('min')) {
            ivaEl.removeAttribute('min');
        }
        var ivaFutura = !!(iva && topeIva && iva > topeIva);
        var cierreHasta = ymdFechaCarga(ivaEl.getAttribute('data-cierre-hasta'));
        var ivaCerrada = !!(iva && cierreHasta && iva <= cierreHasta && !fechaCubiertaPorAperturaComprobante(ivaEl, iva));
        var topeCompContraIva = iva ? topeFechaComprobanteContraIva(iva, diasTol, '') : '';
        var compMuyFutura = !!(comp && maxFuturo && comp > maxFuturo);
        var compPosterior = !compMuyFutura && !!(comp && topeCompContraIva && comp > topeCompContraIva);
        function ymdADia(ymd) {
            var p = String(ymd || '').split('-');
            return p.length === 3 ? (p[2] + '/' + p[1] + '/' + p[0]) : ymd;
        }
        var avisoIva = '';
        if (ivaFutura) {
            avisoIva = 'La fecha de contabilización no puede ser posterior al ' + ymdADia(topeIva) + '.';
        } else if (ivaCerrada) {
            avisoIva = avisoPeriodoCerradoComprobante(ivaEl, iva);
        }
        mostrarAvisoPeriodoCerrado(ivaCerrada ? avisoIva : '');
        ivaEl.setCustomValidity(avisoIva);
        var avisoComp = '';
        if (compMuyFutura) {
            avisoComp = 'La fecha del comprobante no puede ser posterior al ' + ymdADia(maxFuturo) + '. Revisá el año o el mes.';
        } else if (compPosterior) {
            avisoComp = mensajeFechaComprobantePosterior(diasTol);
        }
        compEl.setCustomValidity(avisoComp);
        $(ivaEl).toggleClass('is-invalid', !!(avisoIva));
        $(compEl).toggleClass('is-invalid', !!(avisoComp));
        if (avisoIva) {
            return avisoIva;
        }
        if (avisoComp) {
            return avisoComp;
        }
        return '';
    }

    /**
     * Corta antes de enviar solo si el preview confirma que la cuenta maneja centro de costo.
     * El resto de los casos los resuelve el servidor al grabar.
     */
    function mensajeConceptoCcRepetido() {
        var grupos = {};
        var manejanCentro = {};
        targetsPreviewAsiento().find('tr[data-maneja-cc="1"]').each(function () {
            manejanCentro[parseInt($(this).attr('data-cuenta-id') || '0', 10) || 0] = true;
        });
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
            var ccId = parseInt($row.find('.cp-concepto-centrocosto').val() || '0', 10) || 0;
            var monto = Math.abs(parseMonto($row.find('.monto').val() || '0'));
            var cuentaId = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
            if (conceptoId <= 0 || ccId <= 0 || monto < 0.0001 || !manejanCentro[cuentaId]) {
                return;
            }
            var clave = 'c:' + conceptoId + ':' + cuentaId + ':' + ccId;
            if (!grupos[clave]) {
                grupos[clave] = {
                    nombre: String($row.find('.nombre_concepto_ivacompra').val() || ('concepto #' + conceptoId)),
                    cc: String($row.find('.cp-concepto-centrocosto').attr('data-cc-codigo') || ccId),
                    montos: []
                };
            }
            grupos[clave].montos.push(monto);
        });
        if (typeof leerDebeGastoDesdeTabla === 'function') {
            leerDebeGastoDesdeTabla().forEach(function (l) {
                var cuentaId = parseInt(l.cuenta_id, 10) || 0;
                var ccId = parseInt(l.centrocosto_id, 10) || 0;
                var importe = Math.abs(parseFloat(l.importe) || 0);
                if (ccId <= 0 || importe < 0.0001 || !manejanCentro[cuentaId]) {
                    return;
                }
                var clave = 'g:' + cuentaId + ':' + ccId;
                if (!grupos[clave]) {
                    grupos[clave] = {
                        nombre: String(l.codigo || '') + ' ' + String(l.nombre || ('cuenta #' + cuentaId)),
                        cc: String(ccId),
                        montos: []
                    };
                }
                grupos[clave].montos.push(importe);
            });
        }
        var aviso = '';
        $.each(grupos, function (_clave, g) {
            if (aviso || !g.montos || g.montos.length < 2) {
                return;
            }
            var min = Math.min.apply(null, g.montos);
            var max = Math.max.apply(null, g.montos);
            if ((max - min) > 1) {
                return;
            }
            aviso = 'No se puede grabar: «' + String(g.nombre).trim() + '» está '
                + g.montos.length + ' veces con la misma cuenta y el centro de costo ' + g.cc
                + ' e importes iguales. Si es un prorrateo, cada renglón tiene que ir a un centro distinto'
                + ' (solapa Asiento → Prorratear cuenta por CC).'
                + ' Si todo corresponde al mismo centro, unifique el importe en un solo renglón.';
        });
        return aviso;
    }

    // Solo change: input corre en cada dígito del año y, en Chrome de Windows, deja el año en 000X.
    $('#fechacomprobante, #fechaiva').on('change', mensajeFechasCargaComprobante);
    mensajeFechasCargaComprobante();

    $form.on('submit', function (e) {
        var avisoFechas = mensajeFechasCargaComprobante();
        if (avisoFechas) {
            e.preventDefault();
            alert(avisoFechas);
            return;
        }
        // Siempre volcar cuenta/CC del preview a los conceptos ocultos antes de enviar.
        // En import Anita contabilizado sin asiento el form podía venir congelado
        // (data-contabilizado=1) y el return temprano descartaba la cuenta del neto.
        sincronizarCuentasAsientoAConceptos();
        sincronizarDebeGastoHiddenDesdeTabla();
        // El total es readonly y sale de los conceptos. En tipos sin asiento el preview
        // no lo recalcula: si no se vuelca acá, se graba 0 y el Libro IVA corta por V04.
        sincronizarTotalesDesdeConceptos();
        var avisoCcRepetido = mensajeConceptoCcRepetido();
        if (avisoCcRepetido) {
            e.preventDefault();
            mostrarSolapa('#cp-solapa-conceptos');
            marcarTabActivo('cp-boton-conceptos');
            alert(avisoCcRepetido);
            return;
        }
        var conPagos = String($form.attr('data-edicion-cuentas-con-pagos') || '') === '1';
        if (conPagos) {
            var totalNuevo = parseMonto($('#total').val() || '0');
            if (Math.abs(totalNuevo - totalCabeceraInicial) > 0.01) {
                e.preventDefault();
                mostrarSolapa('#cp-solapa-conceptos');
                marcarTabActivo('cp-boton-conceptos');
                alert('La factura tiene pagos: el total tiene que quedar en ' + fmtMontoLocal(totalCabeceraInicial)
                    + ' y los conceptos suman ' + fmtMontoLocal(totalNuevo) + '.');
                return;
            }
        }
        if (contabilizado || conPagos) {
            return;
        }

        if (estadoRepartoGastoPantalla() === 'si') {
            var resumenGasto = resumenSumaDebeGasto();
            if (resumenGasto.lineas.length && resumenGasto.diff > 0.05) {
                e.preventDefault();
                mostrarSolapa('#cp-solapa-asiento-contable');
                marcarTabActivo('cp-boton-asiento-contable');
                actualizarAvisoSumaDebeGasto();
                alert(
                    'La suma de las cuentas de gasto (' + fmtMontoLocal(resumenGasto.suma)
                    + ') supera el neto (' + fmtMontoLocal(resumenGasto.neto) + ').'
                    + '\n\nAjustá los importes: con «Recalcular prorrateo» destildado no se reparten solos.'
                );
                return;
            }
        }

        var modo = $('#modo_carga').val();
        if (!tipoNoExigeCom() && modo === 'ASIGNA_RECEPCION' && $('#cp-bloque-recepciones-com').length) {
            if ($('.cp-com-check:checked').length === 0) {
                e.preventDefault();
                if ($('#cp-solapa-recepciones-com').length) {
                    mostrarSolapa('#cp-solapa-recepciones-com');
                    marcarTabActivo('cp-boton-recepciones-com');
                }
                alert('Debe seleccionar al menos una recepción COM para asociar a la factura del legajo.');
                return;
            }
        }
        var coherencia = validarCoherenciaConceptosPantalla();
        renderBannerCoherenciaConceptos(coherencia);
        if (!coherencia.valido) {
            e.preventDefault();
            mostrarSolapa('#cp-solapa-conceptos');
            marcarTabActivo('cp-boton-conceptos');
            alert(coherencia.errores.join('\n'));
            return;
        }

        var submitter = (e.originalEvent && e.originalEvent.submitter) ? e.originalEvent.submitter : null;
        var accionContabilizar = submitter
            && String($(submitter).attr('name') || '') === 'accion'
            && String($(submitter).val() || '') === 'contabilizar';
        if (accionContabilizar && tipoActualGeneraAsiento() && !tieneOrdenCompra() && modo !== 'ASIGNA_RECEPCION') {
            var hayDebeGastoConCuenta = false;
            leerDebeGastoDesdeTabla().forEach(function (l) {
                if ((parseInt(l.cuenta_id, 10) || 0) > 0) {
                    hayDebeGastoConCuenta = true;
                }
            });
            if (!hayDebeGastoConCuenta) {
                $.each(cuentasAsientoManualPorConcepto, function (conceptoIdStr, datos) {
                    if ((parseInt((datos && datos.id) || '0', 10) || 0) > 0) {
                        hayDebeGastoConCuenta = true;
                        return false;
                    }
                });
            }
            var faltaCuentaNeto = false;
            var nombreNetoSinCuenta = '';
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var $row = $(this);
                var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
                var monto = parseMonto($row.find('.monto').val() || '0');
                if (conceptoId <= 0 || Math.abs(monto) < 0.0001) {
                    return;
                }
                if (!conceptoNetoSinCuentaMaestro(conceptoId)) {
                    return;
                }
                var cuentaId = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
                if (cuentaId <= 0) {
                    var manual = cuentasAsientoManualPorConcepto[String(conceptoId)];
                    cuentaId = parseInt((manual && manual.id) || '0', 10) || 0;
                }
                if (cuentaId <= 0) {
                    faltaCuentaNeto = true;
                    nombreNetoSinCuenta = String((conceptosMeta[conceptoId] || {}).nombre || ('concepto #' + conceptoId));
                    return false;
                }
            });
            if (faltaCuentaNeto && !hayDebeGastoConCuenta) {
                e.preventDefault();
                mostrarSolapa('#cp-solapa-asiento-contable');
                marcarTabActivo('cp-boton-asiento-contable');
                pendienteFocoCuentaAsientoVacia = true;
                window.refrescarPreviewAsiento(true);
                alert(
                    'Para contabilizar sin OC hay que indicar la cuenta del neto «'
                    + nombreNetoSinCuenta
                    + '» en la solapa Asiento contable (línea editable o + Agregar cuenta de gasto).'
                    + '\n\nSi solo Guardás, queda en borrador hasta Contabilizar.'
                );
                return;
            }
        }

        if (contratoImputacionManual()) {
            var faltaCuenta = false;
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var $row = $(this);
                var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10);
                var monto = parseMonto($row.find('.monto').val() || '0');
                if (conceptoId <= 0 || monto <= 0) {
                    return;
                }
                var meta = conceptosMeta[conceptoId] || {};
                if (TIPOS_NETO.indexOf(String(meta.tipoconcepto || '')) < 0) {
                    return;
                }
                var cuentaId = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
                if (cuentaId <= 0) {
                    cuentaId = contratoCuentaManualDatos().id;
                }
                if (cuentaId <= 0) {
                    faltaCuenta = true;
                }
            });
            if (faltaCuenta) {
                e.preventDefault();
                mostrarSolapa('#cp-solapa-conceptos');
                marcarTabActivo('cp-boton-conceptos');
                alert('El contrato exige una cuenta contable del neto. Cárguela en el contrato.');
            }
        }
    });

    trasRenderPreviewAsiento();

    $(document).on('cp:concepto-ivacompra-elegido', function (e, data) {
        var $row = (typeof ptrConceptoIvacompraId !== 'undefined' && ptrConceptoIvacompraId && ptrConceptoIvacompraId.length)
            ? ptrConceptoIvacompraId.closest('tr.item-concepto')
            : $();
        if ($row.length && data && data.id) {
            var id = parseInt(data.id, 10) || 0;
            if (id > 0) {
                conceptosMeta[id] = $.extend({}, conceptosMeta[id] || {}, {
                    tipoconcepto: String(data.tipoconcepto || (conceptosMeta[id] && conceptosMeta[id].tipoconcepto) || ''),
                    nombre: String(data.nombre || (conceptosMeta[id] && conceptosMeta[id].nombre) || ''),
                    codigo: String(data.codigo || (conceptosMeta[id] && conceptosMeta[id].codigo) || ''),
                    impuesto_tasa: parseFloat(data.impuesto_tasa || (conceptosMeta[id] && conceptosMeta[id].impuesto_tasa) || 0) || 0,
                    formula: String(data.formula || (conceptosMeta[id] && conceptosMeta[id].formula) || ''),
                    formula_codigo_base: String(data.formula_codigo_base || (conceptosMeta[id] && conceptosMeta[id].formula_codigo_base) || ''),
                    formula_coeficiente: parseFloat(data.formula_coeficiente || (conceptosMeta[id] && conceptosMeta[id].formula_coeficiente) || 0) || 0,
                    cuenta_debe_id: parseInt(data.cuenta_debe_id || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_id) || '0', 10) || 0,
                    cuenta_debe_codigo: String(data.cuenta_debe_codigo || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_codigo) || ''),
                    cuenta_debe_nombre: String(data.cuenta_debe_nombre || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_nombre) || ''),
                    cuentas_por_empresa: data.cuentas_por_empresa || (conceptosMeta[id] && conceptosMeta[id].cuentas_por_empresa) || {}
                });
            }
            aplicarCuentaConceptoEnFila($row, true);
            marcarAvisosConceptosLocales();
        }
        var $codigoElegido = $row.find('.codigo_concepto_ivacompra');
        if ($codigoElegido.length && $codigoElegido.data('cp-foco-monto-tras-resolver')) {
            $codigoElegido.removeData('cp-foco-monto-tras-resolver');
            if (data && data.id) {
                enfocarMontoFilaConcepto($row);
            }
        }
        programarPreviewAsiento();
    });

    $(document).on('click', '.js-cp-ir-conceptos-desde-asiento', function (e) {
        e.preventDefault();
        mostrarSolapa('#cp-solapa-conceptos');
        marcarTabActivo('cp-boton-conceptos');
    });

    function actualizarAbreviaturaTipoComprobante() {
        // Compat: la abreviatura vive en el campo modal (.abreviaturatipotransaccioncompra).
        var abrev = String($('#tipotransaccion_compra_id_abreviatura').val() || '').trim();
        if ($('#cp-tipotransaccion-abreviatura').length) {
            $('#cp-tipotransaccion-abreviatura').val(abrev);
        }
    }

    function formatearMontoConcepto(n) {
        if (window.AsientoMontosFormato && typeof window.AsientoMontosFormato.fmt === 'function') {
            return window.AsientoMontosFormato.fmt(n);
        }
        return (Math.round((n || 0) * 100) / 100).toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function esAltaSinPrecarga() {
        return !(parseInt(String($form.attr('data-precarga-id') || '0'), 10) > 0);
    }

    /**
     * Sin precarga: al cargar el gravado (ej. COMPRAS 21% código 2), completa la alícuota
     * cuya fórmula Anita es con(2)*0.21 (IVA 21%).
     */
    function aplicarAlicuotasDesdeGravado($rowOrigen) {
        if (!esAltaSinPrecarga() || !$rowOrigen || !$rowOrigen.length) {
            return;
        }
        var codigoBase = String($rowOrigen.find('.codigo_concepto_ivacompra').val() || '').trim();
        if (codigoBase === '') {
            return;
        }
        var montoGravado = parseMonto($rowOrigen.find('.monto').val() || '0');
        var huboCambio = false;

        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            if ($row.is($rowOrigen)) {
                return;
            }
            var id = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
            if (id <= 0) {
                return;
            }
            var meta = conceptosMeta[id] || {};
            var codigoFormula = String(meta.formula_codigo_base || '').trim();
            var coef = parseFloat(meta.formula_coeficiente || 0) || 0;
            if (codigoFormula === '' || coef <= 0) {
                return;
            }
            if (codigoFormula !== codigoBase) {
                return;
            }
            var $monto = $row.find('.monto');
            if ($monto.prop('readonly') || $monto.prop('disabled')) {
                return;
            }
            var iva = Math.round(montoGravado * coef * 100) / 100;
            var nuevoTxt = iva > 0 || montoGravado === 0 ? formatearMontoConcepto(iva) : '';
            if (String($monto.val() || '') !== nuevoTxt) {
                $monto.val(nuevoTxt);
                huboCambio = true;
            }
        });

        return huboCambio;
    }

    function limpiarFilasConceptos() {
        $('#tbody-concepto-table').empty();
    }

    function enriquecerMetaGravadosDesdeFormulas() {
        var porCodigo = {};
        Object.keys(conceptosMeta || {}).forEach(function (id) {
            var meta = conceptosMeta[id] || {};
            var cod = String(meta.codigo || '').trim();
            if (cod) {
                porCodigo[cod] = id;
            }
        });
        Object.keys(conceptosMeta || {}).forEach(function (id) {
            var meta = conceptosMeta[id] || {};
            var base = String(meta.formula_codigo_base || '').trim();
            var coef = parseFloat(meta.formula_coeficiente || 0) || 0;
            if (!base || !(coef > 0)) {
                return;
            }
            var tipoI = String(meta.tipoconcepto || '').toUpperCase();
            if (tipoI !== 'I' && tipoI !== 'G' && tipoI !== 'E') {
                meta.tipoconcepto = 'I';
            }
            if (!(parseFloat(meta.impuesto_tasa || 0) > 0)) {
                meta.impuesto_tasa = Math.round(coef * 100000) / 1000;
            }
            conceptosMeta[id] = meta;

            var gravadoId = porCodigo[base];
            if (!gravadoId || !conceptosMeta[gravadoId]) {
                return;
            }
            var gMeta = conceptosMeta[gravadoId];
            var tipoG = String(gMeta.tipoconcepto || '').toUpperCase();
            if (tipoG !== 'G' && tipoG !== 'E') {
                gMeta.tipoconcepto = 'G';
            }
            if (!(parseFloat(gMeta.impuesto_tasa || 0) > 0)) {
                gMeta.impuesto_tasa = Math.round(coef * 100000) / 1000;
            }
            conceptosMeta[gravadoId] = gMeta;
        });
    }

    function agregarFilaConcepto(concepto, monto) {
        var tpl = document.getElementById('template-renglon-concepto');
        if (!tpl || !tpl.content) {
            return;
        }
        var $row = $(tpl.content.cloneNode(true));
        var id = parseInt(concepto && concepto.id ? concepto.id : '0', 10) || 0;
        $row.find('.concepto_ivacompra_id').val(id > 0 ? String(id) : '');
        var codigoTxt = String((concepto && concepto.codigo) || '');
        var $codigo = $row.find('.codigo_concepto_ivacompra');
        $codigo.val(codigoTxt);
        if (id > 0 && codigoTxt !== '') {
            $codigo.data('codigo-resuelto', codigoTxt);
        }
        $row.find('.nombre_concepto_ivacompra').val((concepto && concepto.nombre) || '');
        var montoTxt = '';
        if (monto !== undefined && monto !== null && String(monto) !== '') {
            montoTxt = formatearMontoConcepto(parseFloat(monto) || 0);
        }
        $row.find('.monto').val(montoTxt);
                if (id > 0 && concepto) {
            conceptosMeta[id] = $.extend({}, conceptosMeta[id] || {}, {
                tipoconcepto: String(concepto.tipoconcepto || ''),
                nombre: String(concepto.nombre || ''),
                codigo: String(concepto.codigo || ''),
                impuesto_tasa: parseFloat(concepto.impuesto_tasa || 0) || 0,
                formula: String(concepto.formula || ''),
                formula_codigo_base: String(concepto.formula_codigo_base || ''),
                formula_coeficiente: parseFloat(concepto.formula_coeficiente || 0) || 0,
                cuenta_debe_id: parseInt(concepto.cuenta_debe_id || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_id) || concepto.cuentacontable_id || '0', 10) || 0,
                cuenta_debe_codigo: String(concepto.cuenta_debe_codigo || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_codigo) || ''),
                cuenta_debe_nombre: String(concepto.cuenta_debe_nombre || (conceptosMeta[id] && conceptosMeta[id].cuenta_debe_nombre) || ''),
                cuentacontable_id: concepto.cuentacontable_id || null,
                cuentas_por_empresa: concepto.cuentas_por_empresa || (conceptosMeta[id] && conceptosMeta[id].cuentas_por_empresa) || {}
            });
        }
        if (contratoImputacionManual()) {
            aplicarCuentaContratoEnFila($row, true);
        } else if (id > 0) {
            aplicarCuentaConceptoEnFila($row, true);
        } else {
            $row.find('.cp-celda-cuenta-debe').addClass('d-none');
        }
        $('#tbody-concepto-table').append($row);
        actualizarColumnaCuentaDebe();
    }

    function numeroOcComprobante() {
        var $f = $('#form-comprobante-proveedor');
        var n = String(($f.length ? $f.attr('data-numero-oc') : '') || '').trim();
        if (n) {
            return n;
        }
        return String($('#numeroordencompra').val() || $('input[name="numeroordencompra"]').val() || '').trim();
    }

    var precargaConceptosTipoSeq = 0;

    function renglonesConceptoActuales() {
        var out = [];
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var cid = parseInt(String($(this).find('.concepto_ivacompra_id').val() || '0'), 10) || 0;
            if (cid > 0) {
                out.push({ id: cid, monto: parseMonto($(this).find('.monto').val() || '0'), $tr: $(this) });
            }
        });
        return out;
    }

    function precargarConceptosPorTipo(tipoId, forzar) {
        var id = parseInt(tipoId || '0', 10) || 0;
        if (id <= 0 || contabilizado) {
            return;
        }
        // forzar: el operador cambió el tipo. Hay que traer los conceptos de ese tipo.
        // Sin forzar (alta con grilla vacía): no pisar renglones ya valuados o elegidos.
        var reemplazar = !!forzar;
        var habiaConceptos = hayConceptosCargados();
        if (!reemplazar) {
            var hayMontos = false;
            $('#tbody-concepto-table tr.item-concepto').each(function () {
                var monto = parseMonto($(this).find('.monto').val() || '0');
                if (Math.abs(monto) >= 0.0001) {
                    hayMontos = true;
                }
            });
            if (hayMontos || habiaConceptos) {
                return;
            }
        }

        var previos = reemplazar ? renglonesConceptoActuales() : [];
        var seq = ++precargaConceptosTipoSeq;
        var $aviso = $('#cp-conceptos-tipo-aviso');
        var base = typeof window.carpetaBase !== 'undefined' ? window.carpetaBase : '';
        var params = {};
        var numeroOc = numeroOcComprobante();
        if (numeroOc) {
            params.numero_oc = numeroOc;
        }
        var letra = String($('#letra').val() || '').toUpperCase().trim().charAt(0);
        if (letra) {
            params.letra = letra;
        }
        if (previos.length) {
            params['desde_ids[]'] = previos.map(function (p) { return p.id; });
        }
        var totalCabeceraAntes = parseMonto($('#total').val() || '0');
        $.getJSON(base + '/compras/tipotransaccion_compra/' + id + '/conceptos-iva', params)
            .done(function (res) {
                if (seq !== precargaConceptosTipoSeq) {
                    return;
                }
                var lista = (res && res.conceptos) || [];
                var esProrrateo = !!(res && res.prorrateo_multi_cc);
                // Prorrateadas (FPB/…): unión de conceptos de los CC de la OC. No se reemplaza.
                if (reemplazar && habiaConceptos && res && res.prorrateado) {
                    if ($aviso.length) {
                        $aviso.removeClass('d-none').html(
                            '<i class="fa fa-info-circle"></i> Tipo prorrateado: se conservaron los conceptos y montos cargados.'
                        );
                    }
                    programarPreviewAsiento();
                    return;
                }
                if (!lista.length) {
                    if (reemplazar && habiaConceptos) {
                        if ($aviso.length) {
                            $aviso.removeClass('d-none').html(
                                '<i class="fa fa-info-circle"></i> El tipo no tiene conceptos IVA cargados. Se conservaron los renglones actuales.'
                            );
                        }
                        programarPreviewAsiento();
                        return;
                    }
                    limpiarFilasConceptos();
                    agregarFilaConcepto({}, '');
                    if ($aviso.length) {
                        var msgVacio = numeroOc
                            ? 'El tipo no tiene conceptos IVA (ni unión desde la OC). Agréguelos manualmente.'
                            : 'El tipo no tiene conceptos IVA configurados. Si es FPB/prorrateado multi-CC, vinculá la OC.';
                        $aviso.removeClass('d-none').html(
                            '<i class="fa fa-info-circle"></i> ' + msgVacio
                        );
                    }
                } else {
                    var equivalencias = (res && res.equivalencias) || {};
                    var idsLista = {};
                    lista.forEach(function (c) {
                        var cid = parseInt(String(c && c.id ? c.id : '0'), 10) || 0;
                        if (cid > 0) {
                            idsLista[cid] = true;
                        }
                    });
                    // Monto de cada renglón anterior → concepto del tipo (mismo id o equivalente).
                    var montoPorConcepto = {};
                    var movidos = 0;
                    var sobrantes = [];
                    previos.forEach(function (p) {
                        var destino = parseInt(String(equivalencias[p.id] || p.id), 10) || 0;
                        if (idsLista[destino]) {
                            montoPorConcepto[destino] = (montoPorConcepto[destino] || 0) + p.monto;
                            if (destino !== p.id && Math.abs(p.monto) >= 0.0001) {
                                movidos++;
                            }
                        } else if (Math.abs(p.monto) >= 0.0001) {
                            sobrantes.push(p.$tr.detach());
                        }
                    });

                    limpiarFilasConceptos();
                    var vistos = {};
                    var agregados = 0;
                    lista.forEach(function (c) {
                        var cid = parseInt(String(c && c.id ? c.id : '0'), 10) || 0;
                        var codigo = String((c && c.codigo) || '').trim();
                        var clave = cid > 0 ? ('id:' + cid) : (codigo ? ('cod:' + codigo) : '');
                        if (clave && vistos[clave]) {
                            return;
                        }
                        if (clave) {
                            vistos[clave] = true;
                        }
                        var monto = (cid > 0 && montoPorConcepto[cid] !== undefined)
                            ? Math.round(montoPorConcepto[cid] * 100) / 100
                            : '';
                        agregarFilaConcepto(c, monto);
                        agregados++;
                    });
                    sobrantes.forEach(function ($tr) {
                        $('#tbody-concepto-table').append($tr);
                    });
                    if (sobrantes.length) {
                        actualizarColumnaCuentaDebe();
                    }
                    enriquecerMetaGravadosDesdeFormulas();
                    if ($aviso.length) {
                        var letraMsg = letra === 'C'
                            ? ' Letra C: solo monotributo / exento (sin gravados ni IVA).'
                            : (letra ? ' Letra ' + letra + ': sin compras monotributistas.' : '');
                        var msgOk = (res && res.plantilla_modo === 'fino')
                            ? 'La OC tiene un solo centro: se cargaron los conceptos de '
                                + (res.plantilla_fino || 'ese tipo')
                                + '. Complete los montos que correspondan y quite el resto.'
                            : (esProrrateo
                            ? 'Conceptos de la OC (unión de centros). Complete los montos que correspondan y quite el resto.'
                            : (reemplazar && habiaConceptos
                                ? 'Se cargaron los conceptos del tipo elegido.'
                                    + (movidos ? ' ' + movidos + ' monto(s) pasaron al concepto equivalente del tipo.' : '')
                                : 'Conceptos del tipo de comprobante. Complete los montos.'));
                        var html = '<i class="fa fa-check-circle"></i> ' + msgOk + letraMsg
                            + (agregados ? ' (' + agregados + ')' : '');
                        if (sobrantes.length) {
                            html += '<br><i class="fa fa-exclamation-triangle text-warning"></i> '
                                + sobrantes.length + ' renglón(es) con monto no tienen equivalente en este tipo/letra y quedaron al final. '
                                + 'Si son IVA, no se va a poder grabar: páselos al concepto del tipo.';
                        }
                        $aviso.removeClass('d-none').html(html);
                    }
                }
                // Plantilla en $0: no llevar a 0 el total/cuotas de una precarga API/IA/portal.
                if (!(Math.abs(totalCabeceraAntes) >= 0.0001)) {
                    sincronizarTotalesDesdeConceptos();
                }
                programarPreviewAsiento();
            })
            .fail(function () {
                if (seq !== precargaConceptosTipoSeq) {
                    return;
                }
                if ($aviso.length) {
                    $aviso.removeClass('d-none').html(
                        '<i class="fa fa-exclamation-triangle"></i> No se pudieron precargar los conceptos del tipo.'
                    );
                }
            });
    }

    window.payloadExtraConsultaTipotransaccionCompra = function () {
        var cc = parseInt(String(window.cpCentrocostoOcId || '0'), 10) || 0;
        var fromCampo = parseInt(
            String($('.tm-tipotransaccion-compra-campo').first().attr('data-centrocosto-id') || '0'),
            10
        ) || 0;
        var id = cc || fromCampo;
        var extra = id > 0 ? { centrocosto_id: id } : {};
        var numeroOc = numeroOcComprobante();
        if (numeroOc) {
            extra.numero_oc = numeroOc;
        }
        return extra;
    };

    function hayConceptosCargados() {
        var hay = false;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            if (parseInt(String($(this).find('.concepto_ivacompra_id').val() || '0'), 10) > 0) {
                hay = true;
                return false;
            }
        });
        return hay;
    }

    function tipoActualNumeracionAutomatica() {
        var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
        if (typeof window.cpTipoNumeracionAutomatica === 'function') {
            return window.cpTipoNumeracionAutomatica(tipoId);
        }
        return false;
    }

    function aplicarUiNumeracionAutomaticaPorTipo() {
        var esAlta = !window.cpEsEdicion;
        var auto = esAlta && tipoActualNumeracionAutomatica();
        var $suc = $('#sucursal');
        var $nro = $('#numerocomprobante');
        var $hint = $('#cp-numeracion-auto-hint');
        if (auto) {
            $suc.prop('required', false).attr('placeholder', '0');
            $nro.prop('required', false).attr('placeholder', 'Auto');
            $hint.removeClass('d-none');
        } else {
            $suc.prop('required', true).removeAttr('placeholder');
            $nro.prop('required', true).removeAttr('placeholder');
            $hint.addClass('d-none');
        }
    }

    function alCambiarTipoComprobante(tipoId) {
        actualizarAbreviaturaTipoComprobante();
        aplicarExcepcionComPorTipo();
        aplicarUiAsientoPorTipo();
        aplicarUiNumeracionAutomaticaPorTipo();
        // El tipo nuevo trae sus conceptos (FGA → FNS). Si ese tipo no tiene
        // conceptos cargados, se dejan los renglones que ya estaban.
        precargarConceptosPorTipo(tipoId, true);
        if (tipoActualGeneraAsiento()) {
            programarPreviewAsiento();
        }
    }

    if (typeof activa_eventos_consultatipotransaccioncompra === 'function') {
        activa_eventos_consultatipotransaccioncompra();
    }

    actualizarAbreviaturaTipoComprobante();
    aplicarExcepcionComPorTipo();
    aplicarUiAsientoPorTipo();
    aplicarUiNumeracionAutomaticaPorTipo();

    $(document).on('cp:tipotransaccion-compra-elegido', function (e, tipoId) {
        alCambiarTipoComprobante(tipoId);
    });

    // Alta con tipo y grilla vacía (sin IDs): plantilla del tipo. No corre si ya hay renglones.
    (function precargaInicialConceptosTipo() {
        if (contabilizado) {
            return;
        }
        var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
        if (tipoId <= 0) {
            return;
        }
        var filas = $('#tbody-concepto-table tr.item-concepto').length;
        var conConcepto = 0;
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            if (parseInt(String($(this).find('.concepto_ivacompra_id').val() || '0'), 10) > 0) {
                conConcepto++;
            }
        });
        if (filas === 0 || conConcepto === 0) {
            precargarConceptosPorTipo(tipoId, true);
        }
    })();

    // Compat legado: si queda un select (otras pantallas), mantener el aviso.
    $('#tipotransaccion_compra_id').on('change', function () {
        if ($(this).is('select')) {
            alCambiarTipoComprobante($(this).val());
        }
    });

    $(document).on('change', '#cp-bloque-recepciones-com input[type=checkbox]', function () {
        actualizarUiRecepcionesCom();
        actualizarColumnaCuentaDebe();
        programarPreviewAsiento();
    });

    // Archivos adjuntos
    function aplicarScanEnFilasArchivo() {
        var filas = $('#cp-tbody-tabla-archivo tr.item-archivo-cp');
        filas.each(function (i) {
            var $fila = $(this);
            var $sel = $fila.find('select.cp-archivo-tipo');
            $fila.find('.cp-archivo-tipo-fijo').remove();
            $sel.prop('disabled', false);
            if (!$sel.attr('name')) {
                $sel.attr('name', 'archivo_tipos[]');
            }
            var esScan = !tieneOrdenCompra() && i === 0;
            if (esScan) {
                $sel.val('FACTURA').prop('disabled', true).removeAttr('name');
                $sel.after('<input type="hidden" name="archivo_tipos[]" value="FACTURA" class="cp-archivo-tipo-fijo">');
            }
        });
    }

    $('#cp-agrega-renglon-archivo').on('click', function (e) {
        e.preventDefault();
        var tpl = document.getElementById('cp-template-renglon-archivo');
        if (tpl && tpl.content) {
            $('#cp-tbody-tabla-archivo').append(tpl.content.cloneNode(true));
            var $filas = $('#cp-tbody-tabla-archivo tr.item-archivo-cp');
            if (!tieneOrdenCompra() && $filas.length > 1) {
                $filas.last().find('select.cp-archivo-tipo').val('ADJUNTO');
            }
            aplicarScanEnFilasArchivo();
        }
    });

    // Alta: un renglón listo + preview local del PDF factura.
    if ($('#cp-tbody-tabla-archivo').length && !$('#cp-tbody-tabla-archivo tr').length
        && String($form.attr('data-comprobante-id') || '') === '') {
        $('#cp-agrega-renglon-archivo').trigger('click');
    } else {
        aplicarScanEnFilasArchivo();
    }

    function actualizarPreviewLocalArchivoCp() {
        var $box = $('#cp-archivo-preview-local');
        var $iframe = $('#cp-archivo-preview-iframe');
        if (!$box.length || !$iframe.length) {
            return;
        }
        var file = null;
        $('#cp-tbody-tabla-archivo tr.item-archivo-cp').each(function () {
            var tipo = String($(this).find('.cp-archivo-tipo').val() || '');
            var input = $(this).find('.cp-nombrearchivos').get(0);
            if ((tipo === 'FACTURA' || tipo === 'ORIGEN_IA') && input && input.files && input.files[0]) {
                file = input.files[0];
                return false;
            }
        });
        if (!file || String(file.type || '').indexOf('pdf') < 0) {
            $box.addClass('d-none');
            $iframe.attr('src', 'about:blank');
            return;
        }
        try {
            var url = URL.createObjectURL(file);
            $iframe.attr('src', url);
            $box.removeClass('d-none');
        } catch (errPrev) {
            $box.addClass('d-none');
        }
    }

    $(document).on('change', '#cp-tbody-tabla-archivo .cp-nombrearchivos, #cp-tbody-tabla-archivo .cp-archivo-tipo', function () {
        actualizarPreviewLocalArchivoCp();
    });

    $(document).on('click', '.cp-eliminararchivo', function (e) {
        e.preventDefault();
        $(this).closest('tr').remove();
        actualizarPreviewLocalArchivoCp();
    });

    $(document).on('click', '.cp-eliminar-archivo', function (e) {
        e.preventDefault();
        $(this).closest('.cp-archivo-item').remove();
    });

    if (typeof activa_eventos_consultaproveedor === 'function') {
        activa_eventos_consultaproveedor();
    }

    (function initProveedorArcaComprobante() {
        var $cfg = $('#cp-proveedor-arca-config');
        if (!$cfg.length || typeof window.ArcaPadronValidacionAsync === 'undefined') {
            return;
        }

        window.cpLimpiarAvisoProveedorArca = function () {
            window.ArcaPadronValidacionAsync.limpiarUltimoModal();
        };

        window.cpValidarProveedorArca = function (proveedorId, condicionivaId) {
            var id = parseInt(proveedorId || '0', 10);
            if (id <= 0) {
                window.cpLimpiarAvisoProveedorArca();
                return;
            }
            window.ArcaPadronValidacionAsync.encolar({
                $config: $cfg,
                proveedorId: id,
                condicionivaId: condicionivaId,
                suspenderUi: false,
            });
        };

        var proveedorInicial = parseInt($('#proveedor_id').val() || '0', 10);
        if (proveedorInicial > 0) {
            window.cpValidarProveedorArca(proveedorInicial);
        }
    })();

    (function initProveedorArcaApocComprobante() {
        var $cfg = $('#cp-proveedor-arca-apoc-config');
        if (!$cfg.length || typeof window.ArcaApocValidacionAsync === 'undefined') {
            return;
        }

        var habilitado = String($cfg.data('arca-apoc-habilitado') || '0') === '1';
        var seq = 0;
        var estado = { id: 0, ok: true, mensaje: '' };
        var pendienteSubmit = false;
        var pendienteSubmitter = null;
        var $slot = $('#cp-apoc-async-slot');

        function botonesGrabar() {
            return $('button[type="submit"][form="form-comprobante-proveedor"], #form-comprobante-proveedor button[type="submit"]');
        }

        function pintar(tipo, mensaje) {
            if (!mensaje) {
                $slot.addClass('d-none').removeClass('alert alert-info alert-danger alert-warning').empty();
                return;
            }
            var cls = tipo === 'error' ? 'alert-danger' : (tipo === 'aviso' ? 'alert-warning' : 'alert-info');
            $slot
                .removeClass('d-none alert-info alert-danger alert-warning')
                .addClass('alert ' + cls + ' py-2 mb-2')
                .text(mensaje);
        }

        function deshabilitarGrabar(titulo) {
            botonesGrabar().each(function () {
                var $b = $(this);
                if ($b.prop('disabled') && !$b.attr('data-cp-apoc-lock')) {
                    return;
                }
                $b.attr('data-cp-apoc-lock', '1').prop('disabled', true);
                if (titulo) {
                    $b.attr('title', titulo);
                }
            });
        }

        function habilitarGrabar() {
            var hayDuplicado = $('#cp-aviso-duplicado-cabecera-slot').children().length
                || $('#cp-aviso-anita-async-slot').children().length;
            botonesGrabar().filter('[data-cp-apoc-lock]').each(function () {
                var $b = $(this);
                $b.removeAttr('data-cp-apoc-lock');
                if (hayDuplicado && $b.hasClass('js-cp-contabilizar')) {
                    return;
                }
                $b.prop('disabled', false).removeAttr('title');
            });
        }

        function reenviarPendiente() {
            if (!pendienteSubmit) {
                return;
            }
            pendienteSubmit = false;
            var submitter = pendienteSubmitter;
            pendienteSubmitter = null;
            if (typeof $form[0].requestSubmit === 'function') {
                if (submitter) {
                    try {
                        $form[0].requestSubmit(submitter);
                        return;
                    } catch (err) {
                        //
                    }
                }
                $form[0].requestSubmit();
            } else {
                $form.trigger('submit');
            }
        }

        function mensajeApoc(json) {
            json = json || {};
            if (json.message) {
                return String(json.message);
            }
            if (json.validacion && json.validacion.mensaje) {
                return String(json.validacion.mensaje);
            }
            return 'El proveedor figura en la base de facturas apócrifas de ARCA.';
        }

        function esApocrifo(json) {
            json = json || {};
            if (json.facturas_apocrifas) {
                return true;
            }
            return !!(json.validacion && json.validacion.es_apocrifo);
        }

        function aplicarResultado(json) {
            json = json || {};
            if (esApocrifo(json) || json.ok === false) {
                estado.ok = false;
                estado.mensaje = mensajeApoc(json);
                pendienteSubmit = false;
                pendienteSubmitter = null;
                pintar('error', estado.mensaje);
                deshabilitarGrabar(estado.mensaje);
                return;
            }
            estado.ok = true;
            estado.mensaje = '';
            if (json.validacion && json.validacion.error_servicio) {
                pintar('aviso', json.validacion.mensaje || json.message || 'Consulta de facturas apócrifas no disponible. Puede grabar.');
            } else {
                pintar('', '');
            }
            habilitarGrabar();
            reenviarPendiente();
        }

        window.cpLimpiarAvisoProveedorArcaApoc = function () {
            window.ArcaApocValidacionAsync.limpiarUltimoModal();
            pintar('', '');
        };

        window.cpValidarProveedorArcaApoc = function (proveedorId) {
            var id = parseInt(proveedorId || '0', 10);
            if (!habilitado || id <= 0) {
                seq += 1;
                estado = { id: id, ok: true, mensaje: '' };
                window.cpLimpiarAvisoProveedorArcaApoc();
                habilitarGrabar();
                return;
            }
            if (estado.id === id && estado.ok === true) {
                return;
            }
            if (estado.id === id && estado.ok === false) {
                deshabilitarGrabar(estado.mensaje);
                return;
            }
            var my = ++seq;
            estado = { id: id, ok: null, mensaje: '' };
            pintar('loading', 'Consultando facturas apócrifas en ARCA…');
            deshabilitarGrabar('Consultando facturas apócrifas en ARCA…');
            window.ArcaApocValidacionAsync.encolar({
                $config: $cfg,
                proveedorId: id,
                suspenderUi: false,
                onResult: function (json) {
                    if (my !== seq) {
                        return;
                    }
                    aplicarResultado(json);
                }
            });
        };

        $form.on('submit.cpApocGate', function (e) {
            if (!habilitado) {
                return;
            }
            var id = parseInt($('#proveedor_id').val() || '0', 10);
            if (id <= 0) {
                return;
            }
            if (estado.id === id && estado.ok === true) {
                return;
            }
            e.preventDefault();
            e.stopImmediatePropagation();
            if (estado.id === id && estado.ok === false) {
                pendienteSubmit = false;
                alert(estado.mensaje || 'El proveedor figura en la base de facturas apócrifas de ARCA.');
                return;
            }
            pendienteSubmit = true;
            pendienteSubmitter = (e.originalEvent && e.originalEvent.submitter) || pendienteSubmitter;
            pintar('loading', 'Consultando facturas apócrifas en ARCA antes de grabar…');
            if (estado.id !== id || estado.ok === true) {
                estado.ok = null;
                window.cpValidarProveedorArcaApoc(id);
            }
        });

        var proveedorInicial = parseInt($('#proveedor_id').val() || '0', 10);
        if (proveedorInicial > 0) {
            window.cpValidarProveedorArcaApoc(proveedorInicial);
        }
    })();

    var paramsUrl = new URLSearchParams(window.location.search);
    var solapaUrl = paramsUrl.get('solapa') || '';
    if (solapaUrl === 'asiento' && $('#cp-solapa-asiento-contable').length) {
        mostrarSolapa('#cp-solapa-asiento-contable');
        marcarTabActivo('cp-boton-asiento-contable');
    } else if (solapaUrl === 'oc' && $('#cp-solapa-ordencompra').length) {
        abrirSolapaOc();
    } else if (solapaUrl === 'com' && $('#cp-solapa-recepciones-com').length) {
        abrirSolapaCom();
    } else if (solapaUrl === 'archivos' && $('#cp-solapa-archivos').length) {
        mostrarSolapa('#cp-solapa-archivos');
        marcarTabActivo('cp-boton-archivos');
    }
    // Importante: NO llamar tab('show') al abrir en Datos principales.
    // Bootstrap enfoca el <a.nav-link> y saca el cursor del código de proveedor.

    (function initCabeceraFocoEnterYLetra() {
        function focusablesCabeceraCp() {
            return $('#cp-solapa-principal').find('input, select, textarea').filter(function () {
                var $el = $(this);
                if (!$el.is(':visible')) {
                    return false;
                }
                if ($el.is(':disabled') || $el.prop('readonly')) {
                    return false;
                }
                var type = String($el.attr('type') || '').toLowerCase();
                if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || type === 'file') {
                    return false;
                }
                if (String($el.attr('tabindex') || '') === '-1') {
                    return false;
                }
                return true;
            });
        }

        function focusSiguienteCampoCp(desde) {
            var $desde = $(desde);
            if (!$desde.length) {
                return;
            }
            var $focusables = focusablesCabeceraCp();
            var idx = $focusables.index($desde);
            if (idx < 0 || idx >= $focusables.length - 1) {
                return;
            }
            setTimeout(function () {
                var $next = $focusables.eq(idx + 1);
                $next.trigger('focus');
                if ($next.is('input:not([type=checkbox]):not([type=radio]), textarea')) {
                    $next.trigger('select');
                }
            }, 0);
        }

        /** Saltos explícitos de cabecera (número → fecha → vencimiento). */
        function focusCampoCabeceraPorId(id) {
            var $dest = $('#' + id);
            if (!$dest.length || $dest.prop('disabled') || !$dest.is(':visible')) {
                return false;
            }
            setTimeout(function () {
                $dest.trigger('focus');
                if ($dest.is('input:not([type=checkbox]):not([type=radio]), textarea')) {
                    $dest.trigger('select');
                }
            }, 0);
            return true;
        }

        /** Enter en fechas type=date: Chromium no deja mover tramos por JS. */
        function avanzarParteFechaOSiguienteCampo(target) {
            if (!target || (target.id !== 'fechacomprobante' && target.id !== 'fechaiva' && target.id !== 'fechavencimiento')) {
                return false;
            }
            var id = target.id;
            if (id === 'fechacomprobante') {
                var iva = document.getElementById('fechaiva');
                if (iva && !iva.disabled && $(iva).is(':visible')) {
                    setTimeout(function () {
                        try {
                            iva.focus();
                        } catch (errIva) {
                            // ignore
                        }
                    }, 0);
                    return true;
                }
            }
            if (id === 'fechacomprobante' || id === 'fechaiva') {
                var venc = document.getElementById('fechavencimiento');
                if (venc && !venc.disabled && $(venc).is(':visible')) {
                    setTimeout(function () {
                        try {
                            venc.focus();
                            if (typeof venc.showPicker === 'function') {
                                // no abrir calendario: solo foco
                            }
                        } catch (errF) {
                            // ignore
                        }
                    }, 0);
                    return true;
                }
            }
            // Vencimiento → destino mercadería (provincia).
            if (focusCampoCabeceraPorId('provincia_destino_codigo')
                || focusCampoCabeceraPorId('codigoprovincia')) {
                return true;
            }
            focusSiguienteCampoCp(target);
            return true;
        }

        // Flechas: el navegador mueve tramos; no hace falta simular clicks.
        function avanzarFocoCabeceraTrasEnter(target) {
            if (!target) {
                return;
            }
            var id = target.id || '';
            if (id === 'numerocomprobante') {
                var fechaEl = document.getElementById('fechacomprobante');
                if (fechaEl && !fechaEl.disabled && $(fechaEl).is(':visible')) {
                    setTimeout(function () {
                        try {
                            fechaEl.focus();
                        } catch (errFecha) {
                            // ignore
                        }
                    }, 0);
                    return;
                }
            }
            if (id === 'fechacomprobante' || id === 'fechaiva' || id === 'fechavencimiento') {
                if (avanzarParteFechaOSiguienteCampo(target)) {
                    return;
                }
            }
            focusSiguienteCampoCp(target);
        }

        window.focusSiguienteCampoCp = focusSiguienteCampoCp;

        // Una sola cuota: el vencimiento de cabecera y el de la grilla son el mismo.
        // Si no se copian, al guardar la cuota vieja pisa el vencimiento editado.
        function cuotaVencimientoUnica() {
            var $inputs = $('#tbody-cuotas-table input[name="cuota_fechavencimiento[]"]');
            if ($inputs.length !== 1) {
                return $();
            }
            return $inputs.eq(0);
        }

        $('#fechavencimiento').on('change.cpVencimientoUnico', function () {
            var $cuota = cuotaVencimientoUnica();
            if ($cuota.length) {
                $cuota.val(this.value);
            }
        });

        $(document).on('change.cpVencimientoUnico', '#tbody-cuotas-table input[name="cuota_fechavencimiento[]"]', function () {
            var $cuota = cuotaVencimientoUnica();
            if (!$cuota.length || $cuota[0] !== this) {
                return;
            }
            var $cab = $('#fechavencimiento');
            if ($cab.length && !$cab.prop('disabled')) {
                $cab.val(this.value);
            }
        });

        function letraDesdeProveedorJson(data) {
            if (!data) {
                return '';
            }
            var letra = '';
            if (data.condicionivas && data.condicionivas.letra != null) {
                letra = data.condicionivas.letra;
            } else if (data.letra != null) {
                letra = data.letra;
            }
            return String(letra || '').toUpperCase().trim().charAt(0);
        }

        function aplicarLetraDesdeProveedor(data) {
            var $letra = $('#letra');
            if (!$letra.length || $letra.prop('readonly') || $letra.prop('disabled')) {
                return;
            }
            var letra = letraDesdeProveedorJson(data);
            if (letra) {
                var previa = String($letra.val() || '').toUpperCase().trim().charAt(0);
                $letra.val(letra);
                if (previa !== letra) {
                    alCambiarLetraComprobante();
                }
            }
        }

        function forzarLetraMayuscula() {
            var $letra = $('#letra');
            if (!$letra.length) {
                return;
            }
            var v = String($letra.val() || '').toUpperCase().trim().charAt(0);
            if (String($letra.val() || '') !== v) {
                $letra.val(v);
            }
        }

        function alCambiarLetraComprobante() {
            if (contabilizado) {
                return;
            }
            var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
            if (tipoId > 0) {
                precargarConceptosPorTipo(tipoId, true);
            }
        }

        $('#letra')
            .off('input.cpLetraMayuscula blur.cpLetraMayuscula change.cpLetraConceptos')
            .on('input.cpLetraMayuscula blur.cpLetraMayuscula', function () {
                var v = String($(this).val() || '').toUpperCase().replace(/[^A-Z]/g, '').charAt(0);
                $(this).val(v);
            })
            .on('change.cpLetraConceptos', function () {
                alCambiarLetraComprobante();
            });

        function severidadProveedorSuspendido() {
            var $cfg = $('#cp-proveedor-suspendido-config');
            if ($cfg.length) {
                return String($cfg.data('severidad') || window.cpProveedorSuspendidoSeveridad || 'bloquear');
            }
            return String(window.cpProveedorSuspendidoSeveridad || 'bloquear');
        }

        function mensajeProveedorSuspendido(severidad) {
            var $cfg = $('#cp-proveedor-suspendido-config');
            if (severidad === 'avisar') {
                return $cfg.length
                    ? String($cfg.data('mensaje-aviso') || 'El proveedor está suspendido. Se permite cargar el comprobante.')
                    : 'El proveedor está suspendido. Se permite cargar el comprobante.';
            }
            return $cfg.length
                ? String($cfg.data('mensaje-bloqueo') || 'El proveedor está suspendido. No se puede cargar el comprobante.')
                : 'El proveedor está suspendido. No se puede cargar el comprobante.';
        }

        function mostrarAvisoProveedorSuspendido(data) {
            var $aviso = $('#cp-aviso-proveedor-suspendido');
            if (!$aviso.length) {
                return true;
            }
            var suspendido = String((data && data.estado) || '') === 'Suspendido';
            var severidad = severidadProveedorSuspendido();
            if (!suspendido) {
                $aviso.addClass('d-none');
                return true;
            }
            if (severidad === 'avisar') {
                $aviso
                    .removeClass('alert-danger')
                    .addClass('alert-warning')
                    .text(mensajeProveedorSuspendido('avisar'))
                    .removeClass('d-none');
                return true;
            }
            $aviso
                .removeClass('alert-warning')
                .addClass('alert-danger')
                .text(mensajeProveedorSuspendido('bloquear'))
                .addClass('d-none');
            if (typeof limpiarProveedorEnPantallaManteniendoCodigo === 'function') {
                limpiarProveedorEnPantallaManteniendoCodigo();
            } else {
                $('#proveedor_id').val('');
                $('#nombreproveedor, #descripcionproveedor, .descripcionproveedor').val('');
            }
            if (typeof avisarProveedorNoCargado === 'function') {
                avisarProveedorNoCargado(mensajeProveedorSuspendido('bloquear'));
            } else {
                alert(mensajeProveedorSuspendido('bloquear'));
            }
            return false;
        }

        window.afterProveedorConsultaOk = function (data, $input) {
            if (!mostrarAvisoProveedorSuspendido(data)) {
                if (typeof window.afterProveedorConsultaFail === 'function') {
                    window.afterProveedorConsultaFail($input);
                }
                return;
            }
            aplicarLetraDesdeProveedor(data);
            var $codigo = $input && $input.length ? $input : $('#codigoproveedor');
            if (!$codigo.data('cp-avanzar-tras-ok')) {
                return;
            }
            $codigo.removeData('cp-avanzar-tras-ok');

            var avanzar = function () {
                focusSiguienteCampoCp($codigo);
            };
            var $modal = $('#consultaproveedorModal');
            // Tras Elegir en el modal, esperar el cierre para no perder el foco en el backdrop.
            if ($modal.length && $modal.hasClass('show')) {
                $modal.one('hidden.bs.modal.cpFocoProveedor', function () {
                    setTimeout(avanzar, 0);
                });
                return;
            }
            setTimeout(avanzar, 0);
        };

        window.afterProveedorConsultaFail = function ($input) {
            var $codigo = $input && $input.length ? $input : $('#codigoproveedor');
            $codigo.removeData('cp-avanzar-tras-ok');
        };

        window.afterTipotransaccionCompraEnterOk = function (data, target) {
            if (!data || !data.id || !target) {
                return;
            }
            focusSiguienteCampoCp(target);
        };

        function esCampoConsultaEspecial(el) {
            if (!el) {
                return false;
            }
            if (el.classList && el.classList.contains('codigoproveedor')) {
                return true;
            }
            if (el.id === 'codigoproveedor') {
                return true;
            }
            if (el.classList && el.classList.contains('abreviaturatipotransaccioncompra')) {
                return true;
            }
            if (el.classList && el.classList.contains('codigoprovincia')) {
                return true;
            }
            if (el.id === 'codigoprovincia' || el.id === 'provincia_destino_codigo') {
                return true;
            }
            return false;
        }

        function validarCampoCabeceraAntesDeAvanzar(target) {
            if (!target) {
                return true;
            }
            var id = target.id || '';
            if (id === 'letra') {
                forzarLetraMayuscula();
                if (!String(target.value || '').trim()) {
                    alert('Indique la letra del comprobante.');
                    target.focus();
                    return false;
                }
            }
            if (id === 'sucursal' && String(target.value || '').trim() === '') {
                alert('Indique el punto de venta / sucursal.');
                target.focus();
                return false;
            }
            if (id === 'numerocomprobante') {
                var nro = parseInt(target.value || '0', 10);
                if (!(nro > 0)) {
                    alert('Indique el número de comprobante.');
                    target.focus();
                    return false;
                }
            }
            if (id === 'empresa_id' && target.tagName === 'SELECT' && !String(target.value || '').trim()) {
                alert('Seleccione la empresa.');
                target.focus();
                return false;
            }
            if (id === 'fechacomprobante' && !String(target.value || '').trim()) {
                alert('Indique la fecha del comprobante.');
                target.focus();
                return false;
            }
            if (target.required && !String(target.value || '').trim() && target.tagName === 'SELECT') {
                alert('Complete el campo antes de continuar.');
                target.focus();
                return false;
            }
            return true;
        }

        var formEl = document.getElementById('form-comprobante-proveedor');
        if (formEl && !formEl.dataset.cpEnterNav) {
            formEl.dataset.cpEnterNav = '1';
            formEl.addEventListener('keydown', function (e) {
                if (!(e.key === 'Enter' || e.code === 'Enter' || e.keyCode === 13 || e.which === 13)) {
                    return;
                }
            var target = e.target;
            if (!target) {
                return;
            }
            if (target.classList && target.classList.contains('codigo_concepto_ivacompra')
                && target.closest && target.closest('#tbody-concepto-table')) {
                var codigoConcepto = String(target.value || '').trim();
                var $codigoConcepto = $(target);
                var $filaConcepto = $codigoConcepto.closest('tr.item-concepto');
                var resueltoConcepto = String($codigoConcepto.data('codigo-resuelto') || '');
                var idConcepto = parseInt($filaConcepto.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
                if (codigoConcepto !== '' && resueltoConcepto === codigoConcepto && idConcepto > 0) {
                    e.preventDefault();
                    e.stopPropagation();
                    enfocarMontoFilaConcepto($filaConcepto);
                    return;
                }
                if (codigoConcepto !== '') {
                    $codigoConcepto.data('cp-foco-monto-tras-resolver', 1);
                }
                return;
            }
            if (!$(target).closest('#cp-solapa-principal').length) {
                return;
            }
            if (target.id === 'leyenda') {
                if (e.shiftKey) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                abrirSolapaConceptosConFoco();
                return;
            }
            if (target.tagName === 'TEXTAREA') {
                return;
            }
                if (target.tagName === 'BUTTON' || target.type === 'submit' || target.type === 'button') {
                    return;
                }
                if (esCampoConsultaEspecial(target)) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                if (!validarCampoCabeceraAntesDeAvanzar(target)) {
                    return;
                }
                // Número: verificar duplicado (ERP/Anita) antes de avanzar, como en Anita.
                if (target.id === 'numerocomprobante'
                    && typeof window.cpVerificarDuplicadoCabecera === 'function') {
                    window.cpOmitirBlurDuplicadoCabecera = true;
                    window.cpVerificarDuplicadoCabecera({ alertar: true }).done(function (res) {
                        if (res && res.duplicado) {
                            try {
                                target.focus();
                            } catch (errFocusDup) {
                                // ignore
                            }
                            return;
                        }
                        avanzarFocoCabeceraTrasEnter(target);
                    });
                    return;
                }
                avanzarFocoCabeceraTrasEnter(target);
            }, true);
        }

        function programarFocoInicialCabeceraCp() {
            // Alta: siempre código de proveedor (empresa suele venir precargada).
            if (String($form.attr('data-comprobante-id') || '') !== '') {
                return;
            }
            if ((parseInt($('#proveedor_id').val() || '0', 10) || 0) > 0) {
                return;
            }
            // Si abrieron otra solapa por query, no pelear el foco.
            if (solapaUrl && solapaUrl !== 'principal') {
                return;
            }

            function elCodigoProveedor() {
                return document.querySelector('#form-comprobante-proveedor #codigoproveedor')
                    || document.getElementById('codigoproveedor');
            }

            function intentarFocoProveedor(forzar) {
                var el = elCodigoProveedor();
                if (!el || el.disabled || el.readOnly) {
                    return false;
                }
                var ae = document.activeElement;
                // No pisar si el usuario ya tipeó en otro campo de la cabecera.
                if (!forzar && ae && ae !== el && ae !== document.body && ae !== document.documentElement
                    && $(ae).closest('#cp-solapa-principal').length
                    && ae.id !== 'empresa_id'
                    && ae.tagName !== 'A'
                    && String(ae.value || '').length > 0) {
                    return true;
                }
                try {
                    el.focus();
                    if (typeof el.select === 'function') {
                        el.select();
                    }
                } catch (errFocus) {
                    // ignore
                }
                return document.activeElement === el;
            }

            intentarFocoProveedor(true);
            [0, 50, 150, 400].forEach(function (ms) {
                setTimeout(function () {
                    intentarFocoProveedor(false);
                }, ms);
            });
            // Por si Bootstrap u otro plugin enfoca el nav-link al final del ready.
            $(window).one('load', function () {
                setTimeout(function () {
                    intentarFocoProveedor(false);
                }, 0);
            });
        }

        programarFocoInicialCabeceraCp();
        enriquecerMetaGravadosDesdeFormulas();
    })();

    formatearInputMontoEn($form);

    (function initCotizacionDiaComprobante() {
        if (contabilizado) {
            return;
        }
        var carpetaBase = typeof window.carpetaBase !== 'undefined' ? window.carpetaBase : '';
        var cotizacionManual = false;
        var refrescoXhr = null;
        var $cot = $('#cotizacion');
        var origenInicial = String($cot.data('cotizacion-origen') || '');
        // Si viene de precarga/factura, no pisar el valor al refrescar del día.
        if (origenInicial === 'precarga' || origenInicial === 'factura') {
            cotizacionManual = true;
        }

        function monedaIdForm() {
            return parseInt($('#moneda_id').val() || '1', 10) || 1;
        }

        function fechaComprobanteForm() {
            return (($('#fechacomprobante').val() || '') + '').substring(0, 10);
        }

        // Mientras se tipea el año (0026, 0202…) el date ya trae valor: no consultar
        // cotización con una fecha anterior al mínimo del campo.
        function fechaComprobanteValidaParaCotizacion(fecha) {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
                return false;
            }
            var min = String($('#fechacomprobante').attr('min') || '');
            return !(min && fecha < min);
        }

        function actualizarHintDia(cotDia, cotFactura) {
            var $hint = $('#cp-cotizacion-dia-hint');
            if (!$hint.length) {
                return;
            }
            var mid = monedaIdForm();
            var diaTxt = (cotDia > 1) ? cotDia.toFixed(4).replace('.', ',') : '—';
            if (mid <= 1) {
                $hint.html('Pesos: se graba la cotización del día (dólar): <strong id="cp-cotizacion-dia-valor">' + diaTxt + '</strong>');
                return;
            }
            var html = 'Cotización del día (venta): <strong id="cp-cotizacion-dia-valor">' + diaTxt + '</strong>';
            if (cotFactura && cotFactura > 1 && Math.abs(cotFactura - cotDia) > 0.0000005) {
                html += ' · En factura/precarga: <strong id="cp-cotizacion-factura-valor">'
                    + cotFactura.toFixed(4).replace('.', ',') + '</strong> (campo usa la de factura/precarga)';
            }
            $hint.html(html);
        }

        function actualizarHintAnticipoSinComMoneda() {
            var $aviso = $('#cp-aviso-cotizacion-anticipo-me');
            if (!$aviso.length) {
                return;
            }
            var ocAnticipada = String($form.attr('data-oc-anticipada') || '0') === '1';
            var ocMonedaId = parseInt($form.attr('data-oc-moneda-id') || '0', 10) || 0;
            var ocAbr = String($form.attr('data-oc-moneda-abr') || '').trim() || ('ID' + ocMonedaId);
            var modo = String($('#modo_carga').val() || '');
            var sinRecepcion = modo !== 'ASIGNA_RECEPCION';
            var mid = monedaIdForm();
            var mostrar = ocAnticipada && sinRecepcion && ocMonedaId > 0 && mid !== ocMonedaId;
            $('#cp-aviso-cotizacion-anticipo-me-oc').text(ocAbr);
            $aviso.toggleClass('d-none', !mostrar);
        }

        function refrescarCotizacionDia(opciones) {
            opciones = opciones || {};
            var forzarCampo = !!opciones.forzarCampo;
            var mid = monedaIdForm();
            var fecha = fechaComprobanteForm();
            if (refrescoXhr && refrescoXhr.readyState !== 4) {
                refrescoXhr.abort();
            }
            if (!fechaComprobanteValidaParaCotizacion(fecha)) {
                if (fecha) {
                    $('#cp-cotizacion-dia-hint').html(
                        '<span class="text-danger">Revise la fecha del comprobante: no se puede tomar la cotización del día.</span>'
                    );
                }
                return;
            }
            refrescoXhr = $.getJSON(carpetaBase + '/compras/comprobante-proveedor/api/cotizacion-moneda-fecha', {
                fecha: fecha,
                moneda_id: mid
            }).done(function (res) {
                var cot = parseFloat(res && res.cotizacion);
                if (!(cot > 0)) {
                    return;
                }
                var cotActual = parseFloat($cot.val() || '0') || 0;
                var cotFacturaAttr = parseFloat($cot.attr('data-cotizacion-factura') || '0') || 0;
                actualizarHintDia(cot, cotFacturaAttr > 1 ? cotFacturaAttr : (cotActual > 1 ? cotActual : null));
                // Completar si no hay cotización; no pisar la de factura/precarga.
                if (forzarCampo || (!cotizacionManual && cotActual <= 1)) {
                    $cot.val(cot);
                    $cot.attr('data-cotizacion-origen', 'dia');
                }
            });
        }

        $cot.on('input change', function () {
            cotizacionManual = true;
            $cot.attr('data-cotizacion-origen', 'manual');
        });

        $('#fechacomprobante, #moneda_id').on('change', function () {
            cotizacionManual = false;
            $cot.attr('data-cotizacion-factura', '');
            refrescarCotizacionDia({ forzarCampo: true });
            actualizarHintAnticipoSinComMoneda();
            if (!contabilizado) {
                programarPreviewAsiento();
            }
        });

        $('#modo_carga').on('change', actualizarHintAnticipoSinComMoneda);
        actualizarHintAnticipoSinComMoneda();

        $('#fechaiva').on('change', function () {
            if (!contabilizado) {
                programarPreviewAsiento();
            }
        });

        // Al abrir: traer cotización del día (hint + campo si falta).
        refrescarCotizacionDia({ forzarCampo: false });
    })();

    (function initVerificarDuplicadoCabecera() {
        if (contabilizado) {
            return;
        }
        var verificarUrl = String($form.attr('data-verificar-duplicado-url') || '').trim();
        if (!verificarUrl) {
            return;
        }

        var ultimoAvisoKey = '';
        var seqDup = 0;

        function payloadCabecera() {
            var precargaId = parseInt($form.attr('data-precarga-id') || '0', 10) || 0;
            var anitaNro = parseInt($form.attr('data-anita-nro') || '0', 10) || 0;
            return {
                empresa_id: parseInt($('#empresa_id').val() || '0', 10) || 0,
                proveedor_id: parseInt($('#proveedor_id').val() || '0', 10) || 0,
                tipotransaccion_compra_id: parseInt($('#tipotransaccion_compra_id').val() || '0', 10) || 0,
                letra: String($('#letra').val() || '').toUpperCase().trim().charAt(0) || '',
                sucursal: parseInt($('#sucursal').val() || '0', 10) || 0,
                numerocomprobante: parseInt($('#numerocomprobante').val() || '0', 10) || 0,
                excluir_comprobante_id: comprobanteId > 0 ? comprobanteId : undefined,
                excluir_precarga_id: precargaId > 0 ? precargaId : undefined,
                excluir_anita_nro_interno: anitaNro > 0 ? anitaNro : undefined,
                es_fce: $('#es_fce').is(':checked') ? 1 : 0
            };
        }

        function clavePayload(p) {
            return [
                p.empresa_id,
                p.proveedor_id,
                p.tipotransaccion_compra_id,
                p.letra,
                p.sucursal,
                p.numerocomprobante,
                p.es_fce
            ].join('|');
        }

        function limpiarAvisoDup() {
            $('#cp-aviso-duplicado-cabecera-slot').empty();
            $('#cp-aviso-intercompany-cabecera-slot').empty();
            if (!$('#cp-aviso-anita-async-slot').children().length) {
                $('.js-cp-contabilizar').not('[data-cp-apoc-lock]').prop('disabled', false).removeAttr('title');
            }
            ultimoAvisoKey = '';
            $('#numerocomprobante').removeAttr('data-cp-duplicado-key');
            $('#numerocomprobante').removeAttr('data-cp-intercompany-key');
        }

        function aplicarAvisoIntercompany(res, opts) {
            opts = opts || {};
            var key = opts.key || '';
            var slot = $('#cp-aviso-intercompany-cabecera-slot');
            if (!res || !res.aviso_intercompany) {
                slot.empty();
                $('#numerocomprobante').removeAttr('data-cp-intercompany-key');
                return false;
            }
            if (res.html_intercompany) {
                slot.html(res.html_intercompany);
            }
            if (opts.alertar !== false && key && key !== String($('#numerocomprobante').attr('data-cp-intercompany-key') || '')) {
                $('#numerocomprobante').attr('data-cp-intercompany-key', key);
                if (!res.duplicado) {
                    setTimeout(function () {
                        alert(res.mensaje_intercompany || 'Misma factura cargada en otra empresa.');
                    }, 0);
                }
            }
            return true;
        }

        function aplicarDuplicado(res, opts) {
            opts = opts || {};
            var key = opts.key || '';
            aplicarAvisoIntercompany(res, opts);
            if (!res || !res.duplicado) {
                $('#cp-aviso-duplicado-cabecera-slot').empty();
                if (!$('#cp-aviso-anita-async-slot').children().length) {
                    $('.js-cp-contabilizar').not('[data-cp-apoc-lock]').prop('disabled', false).removeAttr('title');
                }
                if (!(res && res.aviso_intercompany)) {
                    ultimoAvisoKey = '';
                    $('#numerocomprobante').removeAttr('data-cp-duplicado-key');
                }
                return false;
            }
            if (res.html) {
                if (res.fuente === 'anita') {
                    $('#cp-aviso-anita-async-slot').html(res.html);
                    $('#cp-aviso-duplicado-cabecera-slot').empty();
                } else {
                    $('#cp-aviso-duplicado-cabecera-slot').html(res.html);
                }
            }
            if (res.bloquea_contabilizar) {
                $('.js-cp-contabilizar').prop('disabled', true)
                    .attr('title', 'Factura duplicada: no se puede contabilizar');
            }
            if (opts.alertar !== false && key && key !== ultimoAvisoKey) {
                ultimoAvisoKey = key;
                $('#numerocomprobante').attr('data-cp-duplicado-key', key);
                setTimeout(function () {
                    alert(res.mensaje || 'Esta factura ya está cargada.');
                }, 0);
            }
            return true;
        }

        window.cpVerificarDuplicadoCabecera = function (opts) {
            opts = opts || {};
            var p = payloadCabecera();
            var key = clavePayload(p);
            if (!(p.empresa_id > 0
                && p.proveedor_id > 0
                && p.tipotransaccion_compra_id > 0
                && p.letra
                && p.numerocomprobante > 0)) {
                return $.Deferred().resolve({ ok: true, listo: false, duplicado: false }).promise();
            }
            var mySeq = ++seqDup;
            var deferred = $.Deferred();
            $.getJSON(verificarUrl, p)
                .done(function (res) {
                    if (mySeq === seqDup) {
                        aplicarDuplicado(res, { alertar: opts.alertar !== false, key: key });
                    }
                    deferred.resolve(res || { ok: true, duplicado: false });
                })
                .fail(function () {
                    deferred.resolve({ ok: true, listo: false, duplicado: false });
                });
            return deferred.promise();
        };

        $('#numerocomprobante, #letra, #sucursal').on('input', function () {
            var keyActual = clavePayload(payloadCabecera());
            var keyMarcada = String($('#numerocomprobante').attr('data-cp-duplicado-key') || '');
            if (keyMarcada && keyMarcada !== keyActual) {
                limpiarAvisoDup();
            }
        });

        $('#numerocomprobante').on('blur', function () {
            if (window.cpOmitirBlurDuplicadoCabecera) {
                window.cpOmitirBlurDuplicadoCabecera = false;
                return;
            }
            window.cpVerificarDuplicadoCabecera({ alertar: true });
        });

        $('#letra, #sucursal, #empresa_id, #proveedor_id, #tipotransaccion_compra_id, #es_fce').on('change', function () {
            if (parseInt($('#numerocomprobante').val() || '0', 10) > 0) {
                window.cpVerificarDuplicadoCabecera({ alertar: true });
            }
        });
        $(document).on('change.cpProveedorCargado', '#proveedor_id', function () {
            if (parseInt($('#numerocomprobante').val() || '0', 10) > 0) {
                window.cpVerificarDuplicadoCabecera({ alertar: true });
            }
        });
    })();

    (function initAvisoAnitaYSyncOcCom() {
        var avisoUrl = String($form.attr('data-aviso-anita-url') || '').trim();
        var anitaNro = parseInt($form.attr('data-anita-nro') || '0', 10) || 0;

        function aplicarAvisoAnita(res) {
            if (!res || !res.html) {
                return;
            }
            $('#cp-aviso-anita-async-slot').html(res.html);
            $('.js-cp-contabilizar').prop('disabled', true).attr('title', 'Factura ya cargada: no se puede contabilizar');
        }

        if (comprobanteId > 0) {
            if (avisoUrl && !contabilizado && anitaNro <= 0) {
                $.getJSON(avisoUrl, { comprobante_id: comprobanteId }).done(aplicarAvisoAnita);
            }
            return;
        }
        var precargaId = parseInt($form.attr('data-precarga-id') || '0', 10) || 0;
        var ordencompraId = parseInt($form.attr('data-ordencompra-id') || '0', 10) || 0;
        var numeroOc = String($form.attr('data-numero-oc') || '').replace(/\D/g, '');
        var syncUrl = String($form.attr('data-sync-oc-com-url') || '').trim();
        var precargaCargadaUrl = String($form.attr('data-precarga-cargada-url') || '').trim();
        var formPristine = true;
        $form.on('input change', function () {
            formPristine = false;
        });

        if (precargaId > 0 && avisoUrl) {
            $.getJSON(avisoUrl, { precarga_id: precargaId }).done(function (res) {
                aplicarAvisoAnita(res);
                if (res && res.ya_marcada && precargaCargadaUrl) {
                    window.location.href = precargaCargadaUrl;
                }
            });
        }

        if (!syncUrl || (ordencompraId <= 0 && numeroOc === '')) {
            return;
        }

        var $banner = $('#cp-sync-oc-com-banner');
        var $texto = $('#cp-sync-oc-com-texto');
        $banner.removeClass('d-none');
        $.getJSON(syncUrl, {
            precarga_id: precargaId > 0 ? precargaId : undefined,
            ordencompra_id: ordencompraId > 0 ? ordencompraId : undefined
        }).done(function (res) {
            if (!res || !res.ok) {
                $banner.addClass('d-none');
                return;
            }
            if (res.reload) {
                $texto.text(res.mensaje || 'Se actualizó la OC/COM desde Anita. Recargando…');
                if (formPristine) {
                    window.location.reload();
                    return;
                }
                $banner.removeClass('alert-info').addClass('alert-warning');
                $texto.text((res.mensaje || 'Se importó OC/COM desde Anita.') + ' Recargá la pantalla para verlas.');
                $banner.find('.fa-spinner').removeClass('fa-spinner fa-spin').addClass('fa-exclamation-triangle');
                return;
            }
            $banner.addClass('d-none');
        }).fail(function () {
            $banner.removeClass('alert-info').addClass('alert-warning');
            $texto.text('No se pudo consultar OC/COM en Anita. Podés seguir cargando la factura.');
            $banner.find('.fa-spinner').removeClass('fa-spinner fa-spin').addClass('fa-exclamation-triangle');
        });
    })();

    function cpFmtMonto(n) {
        if (n === null || n === undefined || n === '') {
            return '—';
        }
        var x = Number(n);
        if (isNaN(x)) {
            return '—';
        }
        return x.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function cpFilasOVacias($tbody, rowsHtml) {
        $tbody.html(rowsHtml || '<tr><td colspan="3" class="text-muted text-center">Sin registros</td></tr>');
    }

    $(document).on('click', '.js-cp-ver-legajo', function () {
        var $btn = $(this);
        var url = $btn.data('url-paquete');
        var numero = $btn.data('numero') || '';
        var actual = {
            precargaId: parseInt($btn.data('precarga-id'), 10) || 0,
            comprobanteId: parseInt($btn.data('comprobante-id'), 10) || 0,
            letra: String($('#letra').val() || $btn.data('letra') || '').toUpperCase().trim(),
            sucursal: parseInt($('#sucursal').val() || $btn.data('sucursal'), 10) || 0,
            nro: parseInt($('#numerocomprobante').val() || $btn.data('nro'), 10) || 0
        };
        if (!url) {
            return;
        }
        $('#modalCpVerLegajo .modal-title').text('Legajo OC ' + numero);
        $('#cp-legajo-anticipada-banner').addClass('d-none');
        cpFilasOVacias($('#cp-legajo-facturas-body'), '<tr><td colspan="3" class="text-muted text-center">Cargando…</td></tr>');
        cpFilasOVacias($('#cp-legajo-comprobantes-body'), '<tr><td colspan="3" class="text-muted text-center">Cargando…</td></tr>');
        cpFilasOVacias($('#cp-legajo-coms-body'), '<tr><td colspan="4" class="text-muted text-center">Cargando…</td></tr>');
        cpFilasOVacias($('#cp-legajo-devoluciones-body'), '<tr><td colspan="3" class="text-muted text-center">Cargando…</td></tr>');
        $('#modalCpVerLegajo').modal('show');

        function coincideDoc(item) {
            if (!item) {
                return false;
            }
            if (actual.precargaId > 0 && (parseInt(item.id, 10) === actual.precargaId || parseInt(item.precarga_id, 10) === actual.precargaId)) {
                return true;
            }
            if (actual.comprobanteId > 0 && parseInt(item.id, 10) === actual.comprobanteId) {
                return true;
            }
            if (actual.nro <= 0) {
                return false;
            }
            return String(item.letra || '').toUpperCase().trim() === actual.letra
                && parseInt(item.sucursal, 10) === actual.sucursal
                && parseInt(item.numerocomprobante, 10) === actual.nro;
        }

        function badgeEnCarga() {
            return ' <span class="badge badge-primary ml-1">En carga</span>';
        }

        $.getJSON(url).done(function (p) {
            if (p && p.es_anticipada) {
                $('#cp-legajo-anticipada-banner').removeClass('d-none');
                var maxAnt = parseInt(p.anticipo_max_facturas, 10) || 1;
                var planCant = parseInt(p.anticipo_plan_cantidad, 10) || 0;
                var permiteVarias = !!p.anticipo_permite_varias || maxAnt > 1;
                if (permiteVarias) {
                    $('#cp-legajo-anticipada-regla').html(
                        '— según <em>comprobantes a venir</em> se admiten hasta <strong>'
                        + maxAnt
                        + '</strong> factura(s) de anticipo'
                        + (planCant > 0 ? ' (' + planCant + ' cuota/s del plan)' : '')
                        + '; el % contractual se controla acumulado (± tolerancia).'
                    );
                } else {
                    $('#cp-legajo-anticipada-regla').html(
                        '— solo se admite <strong>una</strong> factura de anticipo, por el % contractual de la OC (± tolerancia).'
                    );
                }
                var detallePct = '';
                if (p.pct_anticipo && Number(p.pct_anticipo) > 0) {
                    detallePct = ' Anticipo esperado: '
                        + Number(p.pct_anticipo).toFixed(2).replace('.', ',')
                        + '%';
                    if (p.importe_anticipo_esperado != null) {
                        detallePct += ' ≈ $'
                            + Number(p.importe_anticipo_esperado).toLocaleString('es-AR', {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            });
                    }
                    detallePct += '.';
                } else {
                    detallePct = ' Falta cargar el % de anticipo en la OC.';
                }
                $('#cp-legajo-anticipada-pct-detalle').text(detallePct);
            } else {
                $('#cp-legajo-anticipada-pct-detalle').text('');
            }
            if (p && p.url_oc) {
                $('#cp-legajo-abrir-oc').attr('href', p.url_oc).removeClass('d-none');
            } else {
                $('#cp-legajo-abrir-oc').addClass('d-none');
            }

            var facHtml = '';
            (p.facturas || []).forEach(function (f) {
                var esActual = coincideDoc(f);
                var doc = String(f.etiqueta || ('#' + f.id));
                var origen = String(f.origen_label || '');
                if (origen) {
                    var suffix = ' (' + origen + ')';
                    if (doc.slice(-suffix.length) === suffix) {
                        doc = doc.slice(0, -suffix.length);
                    }
                }
                if (f.url_pdf) {
                    doc = '<a href="' + f.url_pdf + '" target="_blank" rel="noopener">' + doc + '</a>';
                }
                if (esActual) {
                    doc += badgeEnCarga();
                }
                if (origen) {
                    doc += '<div class="text-muted small text-truncate" title="' + origen.replace(/"/g, '&quot;') + '">' +
                        origen + '</div>';
                }
                facHtml += '<tr class="' + (esActual ? 'table-primary font-weight-bold' : '') + '">' +
                    '<td class="align-middle">' + doc + '</td><td class="align-middle">' + (f.fecha || '—') +
                    '</td><td class="text-right align-middle">' + cpFmtMonto(f.total) + '</td></tr>';
            });
            cpFilasOVacias($('#cp-legajo-facturas-body'), facHtml);

            var cpHtml = '';
            (p.comprobantes || []).forEach(function (c) {
                var esActual = coincideDoc(c);
                var doc = c.etiqueta || ('#' + c.id);
                if (c.url) {
                    doc = '<a href="' + c.url + '" target="_blank" rel="noopener">' + doc + '</a>';
                }
                if (esActual) {
                    doc += badgeEnCarga();
                }
                cpHtml += '<tr class="' + (esActual ? 'table-primary font-weight-bold' : '') + '">' +
                    '<td class="align-middle">' + doc + '</td><td class="align-middle">' + (c.estado || '—') +
                    '</td><td class="text-right align-middle">' + cpFmtMonto(c.total) + '</td></tr>';
            });
            cpFilasOVacias($('#cp-legajo-comprobantes-body'), cpHtml);

            var comAsignadaA = {};
            Object.keys(p.asignadas || {}).forEach(function (preId) {
                var fac = (p.facturas || []).find(function (f) { return String(f.id) === String(preId); });
                var cp = (p.comprobantes || []).find(function (c) { return ('cp-' + c.id) === String(preId); });
                var label = (fac && fac.etiqueta) || (cp && cp.etiqueta) || ('#' + preId);
                (p.asignadas[preId] || []).forEach(function (id) {
                    if (id > 0) {
                        comAsignadaA[String(id)] = label;
                    }
                });
            });
            var comHtml = '';
            (p.coms || []).forEach(function (c) {
                var doc = c.documento || ('#' + c.id);
                if (c.url_pdf) {
                    doc = '<a href="' + c.url_pdf + '" target="_blank" rel="noopener">' + doc + '</a>';
                } else if (c.url_editar) {
                    doc = '<a href="' + c.url_editar + '" target="_blank" rel="noopener">' + doc + '</a>';
                }
                comHtml += '<tr><td class="align-middle">' + doc + '</td><td class="align-middle">' + (c.fecha || '—') +
                    '</td><td class="align-middle">' + (c.estado || '—') +
                    '</td><td class="align-middle">' + (comAsignadaA[String(c.id)] || '—') + '</td></tr>';
            });
            cpFilasOVacias($('#cp-legajo-coms-body'), comHtml);

            var devHtml = '';
            (p.devoluciones || []).forEach(function (d) {
                var doc = d.documento || ('#' + d.id);
                if (d.url_editar) {
                    doc = '<a href="' + d.url_editar + '" target="_blank" rel="noopener">' + doc + '</a>';
                }
                devHtml += '<tr><td class="align-middle">' + doc + '</td><td class="align-middle">' + (d.fecha || '—') +
                    '</td><td class="align-middle">' + (d.estado || '—') + '</td></tr>';
            });
            cpFilasOVacias($('#cp-legajo-devoluciones-body'), devHtml);
        }).fail(function () {
            cpFilasOVacias($('#cp-legajo-facturas-body'), '<tr><td colspan="3" class="text-danger text-center">No se pudo cargar el legajo</td></tr>');
            cpFilasOVacias($('#cp-legajo-comprobantes-body'), '');
            cpFilasOVacias($('#cp-legajo-coms-body'), '');
            cpFilasOVacias($('#cp-legajo-devoluciones-body'), '');
        });
    });

    if (!contabilizado) {
        // Sembrar mapa con cuentas ya cargadas (edición / old) para que el preview no las limpie.
        $('#tbody-concepto-table tr.item-concepto').each(function () {
            var $row = $(this);
            var conceptoId = parseInt($row.find('.concepto_ivacompra_id').val() || '0', 10) || 0;
            var cuentaId = parseInt($row.find('.cp-celda-cuenta-debe .cuentacontable_id').val() || '0', 10) || 0;
            if (conceptoId <= 0 || cuentaId <= 0) {
                return;
            }
            recordarCuentaAsientoManual(conceptoId, {
                id: cuentaId,
                codigo: String($row.find('.cp-celda-cuenta-debe .codigocuentacontable').val() || ''),
                nombre: String($row.find('.cp-celda-cuenta-debe .nombrecuentacontable').val() || '')
            });
        });
        marcarAvisosConceptosLocales();
        // Alta vacía: no preview ni badge hasta que haya proveedor o montos (evita banner y robo de foco).
        aplicarAvisosProveedor([{ tipo: 'proveedor_sin_seleccionar' }]);
        renderBannerAvisos([], null);
        if (String($form.attr('data-pide-cuenta-gasto') || '0') === '1') {
            mostrarSolapa('#cp-solapa-asiento-contable');
            marcarTabActivo('cp-boton-asiento-contable');
            pendienteFocoCuentaAsientoVacia = true;
        }
        if (!formularioSinDatosParaAsiento()) {
            programarPreviewAsiento();
        } else {
            actualizarBadgeAsiento(false);
        }
    }

    (function initConstatarWscdcAsync() {
        // También en contabilizado: Actualizar regenera asiento y exige token WSCDC.
        var url = String($form.attr('data-constatar-wscdc-url') || '').trim();
        if (!url) {
            return;
        }

        var timer = null;
        var seq = 0;
        var ultimaKey = '';
        var pendienteSubmit = false;
        var pendienteSubmitter = null;
        var $slot = $('#cp-wscdc-async-slot');
        var $token = $('#wscdc_async_token');
        var $fp = $('#wscdc_async_fingerprint');

        function csrf() {
            return String($form.find('input[name="_token"]').val() || $('meta[name="csrf-token"]').attr('content') || '');
        }

        function payloadWscdc() {
            var tipoAut = String($('#tipo_autorizacion').val() || $('input[name="tipo_autorizacion"]').val() || '').trim();
            return {
                empresa_id: parseInt($('#empresa_id').val() || '0', 10) || 0,
                proveedor_id: parseInt($('#proveedor_id').val() || '0', 10) || 0,
                tipotransaccion_compra_id: parseInt($('#tipotransaccion_compra_id').val() || '0', 10) || 0,
                letra: String($('#letra').val() || '').toUpperCase().trim().charAt(0) || '',
                sucursal: parseInt($('#sucursal').val() || '0', 10) || 0,
                numerocomprobante: parseInt($('#numerocomprobante').val() || '0', 10) || 0,
                fechacomprobante: String($('#fechacomprobante').val() || '').trim(),
                total: parseMonto($('#total').val() || '0'),
                numerocae: String($('#numerocae').val() || '').replace(/\D/g, ''),
                tipo_autorizacion: tipoAut
            };
        }

        function setCompleto(p) {
            return p.empresa_id > 0
                && p.proveedor_id > 0
                && p.tipotransaccion_compra_id > 0
                && !!p.letra
                && p.sucursal > 0
                && p.numerocomprobante > 0
                && !!p.fechacomprobante
                && p.total > 0
                && p.numerocae.length === 14
                && String(p.tipo_autorizacion || '').toUpperCase() !== 'CAEA';
        }

        function clave(p) {
            return [
                p.empresa_id, p.proveedor_id, p.tipotransaccion_compra_id, p.letra,
                p.sucursal, p.numerocomprobante, p.fechacomprobante,
                p.total.toFixed(2), p.numerocae, p.tipo_autorizacion
            ].join('|');
        }

        function limpiarToken() {
            $token.val('');
            $fp.val('');
        }

        function pintar(estado, mensaje) {
            if (!mensaje) {
                $slot.addClass('d-none').removeClass('alert alert-info alert-success alert-danger alert-warning').empty();
                return;
            }
            var cls = 'alert-info';
            var icon = 'fa-spinner fa-spin';
            if (estado === 'ok') {
                cls = 'alert-success';
                icon = 'fa-check';
            } else if (estado === 'error') {
                cls = 'alert-danger';
                icon = 'fa-exclamation-triangle';
            } else if (estado === 'aviso') {
                cls = 'alert-warning';
                icon = 'fa-exclamation-circle';
            }
            $slot
                .removeClass('d-none alert-info alert-success alert-danger alert-warning')
                .attr('class', 'alert ' + cls + ' py-2')
                .html('<i class="fa ' + icon + '"></i> <strong>ARCA WSCDC:</strong> ' + $('<div>').text(mensaje).html());
        }

        function intentarSubmitPendiente() {
            if (!pendienteSubmit) {
                return;
            }
            pendienteSubmit = false;
            var submitter = pendienteSubmitter;
            pendienteSubmitter = null;
            // Con token ya cargado, el gate deja pasar y corren el resto de validaciones.
            if (typeof $form[0].requestSubmit === 'function') {
                if (submitter) {
                    try {
                        $form[0].requestSubmit(submitter);
                        return;
                    } catch (err) {
                        // El botón ya no pertenece al form: reenviar sin submitter.
                    }
                }
                $form[0].requestSubmit();
            } else {
                $form.trigger('submit');
            }
        }

        function disparar() {
            var p = payloadWscdc();
            var key = clave(p);
            if (!setCompleto(p)) {
                if (String(p.tipo_autorizacion || '').toUpperCase() === 'CAEA' && p.numerocae.length > 0) {
                    pintar('aviso', 'CAEA: no se constata por WSCDC.');
                } else {
                    pintar('', '');
                }
                if (key !== ultimaKey) {
                    limpiarToken();
                    ultimaKey = '';
                }
                return;
            }
            if (key === ultimaKey && $token.val()) {
                intentarSubmitPendiente();
                return;
            }
            ultimaKey = key;
            // No limpiar token acá: si el usuario graba mientras revalida, el token previo
            // (misma firma en cache Redis) sigue sirviendo; el nuevo lo reemplaza al volver.
            var mySeq = ++seq;
            pintar('loading', 'Constando comprobante en ARCA…');
            $.ajax({
                url: url,
                method: 'POST',
                dataType: 'json',
                data: $.extend({}, p, { _token: csrf() })
            }).done(function (res) {
                if (mySeq !== seq) {
                    return;
                }
                if (!res || !res.aplica) {
                    pendienteSubmit = false;
                    pintar('', '');
                    return;
                }
                if (!res.listo) {
                    pendienteSubmit = false;
                    pintar('aviso', res.mensaje || 'Faltan datos para constatar.');
                    return;
                }
                if (res.token) {
                    $token.val(String(res.token));
                    $fp.val(String(res.fingerprint || ''));
                }
                if (res.ok) {
                    var msgOk = res.mensaje || 'Comprobante validado en ARCA.';
                    if (res.total_arca != null) {
                        msgOk += ' Total ARCA: ' + Number(res.total_arca).toLocaleString('es-AR', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    }
                    pintar('ok', msgOk);
                    intentarSubmitPendiente();
                    return;
                }
                pendienteSubmit = false;
                pintar(res.bloquear ? 'error' : 'aviso', res.mensaje || (res.errores || []).join(' ') || 'Constatación rechazada.');
            }).fail(function (xhr) {
                if (mySeq !== seq) {
                    return;
                }
                // Conservar token previo si había: el backend puede resolver por fingerprint.
                var msg = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : 'No se pudo constatar en ARCA (revisá luego).';
                pendienteSubmit = false;
                pintar('aviso', msg);
            });
        }

        function programar() {
            clearTimeout(timer);
            timer = setTimeout(disparar, 450);
        }

        $(document).on(
            'change.cpWscdc blur.cpWscdc',
            '#empresa_id, #proveedor_id, #tipotransaccion_compra_id, #letra, #sucursal, #numerocomprobante, #fechacomprobante, #total, #numerocae, #tipo_autorizacion, input[name="tipo_autorizacion"]',
            programar
        );

        // Si hay CAE completo y aún no hay token, esperar la constatación antes de grabar.
        $form.on('submit.cpWscdcGate', function (e) {
            var p = payloadWscdc();
            if (!setCompleto(p)) {
                return;
            }
            if ($token.val()) {
                return;
            }
            e.preventDefault();
            e.stopImmediatePropagation();
            pendienteSubmit = true;
            pendienteSubmitter = (e.originalEvent && e.originalEvent.submitter) || pendienteSubmitter;
            pintar('loading', 'Constando comprobante en ARCA antes de grabar…');
            clearTimeout(timer);
            disparar();
        });

        // Primera pasada si el form ya viene completo (precarga / edición / contabilizado).
        setTimeout(programar, 300);
    })();

    // Aviso de salida: reparto de gasto cargado en el asiento y todavía sin guardar.
    // Va después de todos los handlers de submit: si alguno canceló el envío, no es navegación.
    $form.on('submit', function (e) {
        if (!e.isDefaultPrevented()) {
            cpFormularioNavegando = true;
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (!repartoGastoSinGuardar || cpFormularioNavegando || contabilizado) {
            return;
        }
        e.preventDefault();
        e.returnValue = '';
        return '';
    });
});
