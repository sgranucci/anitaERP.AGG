(function ($) {
    'use strict';

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function syncPeriodoFromSelects() {
        var $periodo = $('#periodo');
        var mes = String($('#periodo_mes_num').val() || '');
        var anio = String($('#periodo_anio').val() || '');
        if (!$periodo.length || !/^\d{2}$/.test(mes) || !/^\d{4}$/.test(anio)) {
            return;
        }
        $periodo.val(anio + mes);
    }

    function ultimoDiaMes(anio, mes) {
        return new Date(anio, mes, 0).getDate();
    }

    // Pago a cuenta Salta: fechas libres. El hasta copia al desde hasta que el usuario lo cambia.
    var modoFechas = false;
    var hastaManual = false;
    var liquidacionPrevia = '1';

    function esPagoCuentaSalta(tipo) {
        return tipo === 'acta_salta';
    }

    function acompanarHasta() {
        if (!modoFechas) {
            return;
        }
        var desde = String($('#fecha_desde').val() || '');
        if (!desde) {
            return;
        }
        if (!hastaManual || String($('#fecha_hasta').val() || '') < desde) {
            $('#fecha_hasta').val(desde);
            hastaManual = false;
        }
        $('#fecha_hasta').attr('min', desde);
    }

    function marcarHastaManual() {
        if (modoFechas) {
            hastaManual = String($('#fecha_hasta').val() || '') !== String($('#fecha_desde').val() || '');
        }
    }

    function aplicarModoFechas(activo) {
        if (activo && !modoFechas) {
            var $liquidacion = $('#liquidacion');
            var yaVienePorFechas = !$('#fecha_desde').prop('readonly');
            if (!yaVienePorFechas) {
                liquidacionPrevia = String($liquidacion.val() || '1');
                var hoy = String($('#fecha_desde').data('hoy') || '');
                $('#fecha_desde, #fecha_hasta').val(hoy);
            }
            modoFechas = true;
            marcarHastaManual();
            acompanarHasta();
        } else if (!activo && modoFechas) {
            modoFechas = false;
            hastaManual = false;
            $('#fecha_hasta').removeAttr('min');
        }
        $('#fecha_desde, #fecha_hasta').prop('readonly', !activo);
        $('.js-iibb-periodo').toggleClass('d-none', activo);
    }

    function actualizarFechasDesdeLiquidacion() {
        syncPeriodoFromSelects();
        if (esPagoCuentaSalta(String($('#tipo').val() || ''))) {
            return;
        }
        var periodo = String($('#periodo').val() || '');
        var liquidacion = parseInt($('#liquidacion').val(), 10) || 0;
        if (!/^\d{6}$/.test(periodo)) {
            return;
        }
        var anio = parseInt(periodo.substring(0, 4), 10);
        var mes = parseInt(periodo.substring(4, 6), 10);
        if (!Number.isFinite(anio) || !Number.isFinite(mes) || mes < 1 || mes > 12) {
            return;
        }
        var ultimo = ultimoDiaMes(anio, mes);
        var desdeDia = 1;
        var hastaDia = ultimo;
        if (liquidacion === 1) {
            hastaDia = 15;
        } else if (liquidacion === 2) {
            desdeDia = 16;
        }
        $('#fecha_desde').val(anio + '-' + pad2(mes) + '-' + pad2(desdeDia));
        $('#fecha_hasta').val(anio + '-' + pad2(mes) + '-' + pad2(hastaDia));
    }

    function esCaba(tipo) {
        return tipo === 'caba_agip'
            || tipo === 'retenciones_caba'
            || tipo === 'percepciones_caba';
    }

    function esRioNegro(tipo) {
        return tipo === 'retenciones_rio_negro';
    }

    function esSalta(tipo) {
        return tipo === 'percepciones_salta'
            || tipo === 'retenciones_salta'
            || tipo === 'acta_salta';
    }

    function aplicarFisco() {
        var tipo = String($('#tipo').val() || '');
        var caba = esCaba(tipo);
        var rioNegro = esRioNegro(tipo);
        var salta = esSalta(tipo);
        var porFechas = esPagoCuentaSalta(tipo);
        var mensual = !porFechas && (caba || rioNegro || salta);
        aplicarModoFechas(porFechas);
        $('#liquidacion option').each(function () {
            var valor = parseInt(this.value, 10);
            this.disabled = porFechas
                ? valor !== 0
                : (valor === 0 || (mensual && (valor === 1 || valor === 2)));
        });
        if (porFechas) {
            $('#liquidacion').val('0');
        } else if (String($('#liquidacion').val() || '0') === '0') {
            $('#liquidacion').val(liquidacionPrevia === '0' ? '1' : liquidacionPrevia);
        }
        if (mensual && parseInt($('#liquidacion').val(), 10) !== 3) {
            $('#liquidacion').val('3');
        }

        var fiscos = window.iibbProvinciasFisco || {};
        var fisco = caba ? fiscos.caba : (rioNegro ? fiscos.rio_negro : (salta ? fiscos.salta : fiscos.arba));
        if (fisco && fisco.id) {
            $('#provincia_id').val(fisco.id);
            $('#codigoprovincia').val(fisco.codigo || '');
            $('#nombreprovincia').val(fisco.nombre || '');
        }
        actualizarFechasDesdeLiquidacion();
    }

    function refrescarTipos() {
        var empresaId = String($('#empresa_id').val() || '');
        var mapa = (window.iibbTiposPorEmpresa || {})[empresaId] || {};
        var actual = String($('#tipo').val() || '');
        var $tipo = $('#tipo');
        if (!$tipo.length) {
            return;
        }
        $tipo.empty();
        var claves = Object.keys(mapa);
        if (!claves.length) {
            $tipo.append($('<option>', { value: '', text: 'Sin agente IIBB configurado' }));
            return;
        }
        claves.forEach(function (clave) {
            $tipo.append($('<option>', {
                value: clave,
                text: mapa[clave],
                selected: clave === actual
            }));
        });
        if (actual && mapa[actual]) {
            $tipo.val(actual);
        }
        aplicarFisco();
    }

    function syncExportControlPeriodo(activo) {
        document.querySelectorAll('a[href*="listar_ingresos_brutos"], a[href*="exportar_ingresos_brutos"]').forEach(function (link) {
            try {
                var url = new URL(link.href, window.location.origin);
                if (activo) {
                    url.searchParams.set('control_periodo', '1');
                } else {
                    url.searchParams.delete('control_periodo');
                }
                link.href = url.pathname + url.search + url.hash;
            } catch (e) {
                // ignore malformed href
            }
        });
    }

    function setControlPeriodoVisible(activo) {
        document.querySelectorAll('.iibb-fila-control-periodo').forEach(function (tr) {
            tr.classList.toggle('d-none', !activo);
        });
        document.querySelectorAll('.iibb-ayuda-control-periodo').forEach(function (el) {
            el.classList.toggle('d-none', !activo);
        });

        var btn = document.getElementById('iibb-btn-control-periodo');
        if (btn) {
            btn.classList.toggle('btn-warning', activo);
            btn.classList.toggle('btn-outline-warning', !activo);
            btn.setAttribute('aria-pressed', activo ? 'true' : 'false');
        }

        var chk = document.getElementById('control_periodo');
        if (chk) {
            chk.checked = !!activo;
        }

        syncExportControlPeriodo(activo);
    }

    $(function () {
        actualizarFechasDesdeLiquidacion();
        aplicarFisco();
        $('#periodo_mes_num, #periodo_anio, #liquidacion').on('change', actualizarFechasDesdeLiquidacion);
        $('#fecha_desde').on('change', acompanarHasta);
        $('#fecha_hasta').on('change', marcarHastaManual);
        $('#tipo').on('change', aplicarFisco);
        $('#empresa_id').on('change', refrescarTipos);

        function syncCheckboxControlPeriodoConConciliar() {
            var conciliar = document.getElementById('conciliar_contable');
            var control = document.getElementById('control_periodo');
            if (!conciliar || !control) {
                return;
            }
            control.disabled = !conciliar.checked;
            if (!conciliar.checked) {
                control.checked = false;
            }
        }

        syncCheckboxControlPeriodoConConciliar();
        $('#conciliar_contable').on('change', syncCheckboxControlPeriodoConConciliar);

        $(document).on('click', '#iibb-btn-control-periodo', function (e) {
            e.preventDefault();
            var pressed = this.getAttribute('aria-pressed') === 'true';
            setControlPeriodoVisible(!pressed);
        });

        $('#control_periodo').on('change', function () {
            if (document.querySelector('.iibb-fila-control-periodo')) {
                setControlPeriodoVisible(this.checked);
            }
        });

        var overlay = document.getElementById('ingresos-brutos-procesando-overlay');

        function ocultarOverlay() {
            if (!overlay) {
                return;
            }
            overlay.classList.add('d-none');
            overlay.style.display = '';
            overlay.setAttribute('aria-hidden', 'true');
        }

        function mostrarOverlay() {
            if (!overlay) {
                return;
            }
            overlay.classList.remove('d-none');
            overlay.style.display = 'flex';
            overlay.setAttribute('aria-hidden', 'false');
        }

        function agregarRenglonAdjuntoArba(e) {
            if (e) {
                e.preventDefault();
            }
            var renglon = $('#arba-template-renglon-archivo').html();
            if (!renglon) {
                return;
            }
            $('#arba-tbody-tabla-archivo').append(renglon);
        }

        function eliminarRenglonAdjuntoArba(e) {
            if (e) {
                e.preventDefault();
            }
            var $tbody = $('#arba-tbody-tabla-archivo');
            var $fila = $(this).closest('tr.arba-item-archivo');
            if ($tbody.find('tr.arba-item-archivo').length <= 1) {
                $fila.find('input[type=file]').val('');
                return;
            }
            $fila.remove();
        }

        $('#arba-agrega-renglon-archivo').on('click', agregarRenglonAdjuntoArba);
        $(document).on('click', '.arba-eliminararchivo', eliminarRenglonAdjuntoArba);

        // ZIP ARBA: el POST responde un archivo. Si viaja en la ventana principal,
        // el banner "Grabando…" no se cierra y tapa "Generar solicitud de pago".
        var overlayZip = document.getElementById('arba-liquidacion-overlay');
        var marcoZip = document.getElementById('arba-liq-dl-frame');

        function ocultarOverlayZip() {
            if (!overlayZip) {
                return;
            }
            overlayZip.classList.add('d-none');
            overlayZip.style.display = '';
            overlayZip.setAttribute('aria-hidden', 'true');
        }

        function mostrarOverlayZip() {
            if (!overlayZip) {
                return;
            }
            overlayZip.classList.remove('d-none');
            overlayZip.style.display = 'flex';
            overlayZip.setAttribute('aria-hidden', 'false');
        }

        function cookieArba(token) {
            var partes = document.cookie ? document.cookie.split(';') : [];
            var i;
            for (i = 0; i < partes.length; i++) {
                var item = partes[i].replace(/^\s+/, '');
                if (item.indexOf('arba_liq_descarga=') === 0) {
                    return decodeURIComponent(item.substring('arba_liq_descarga='.length)) === token;
                }
            }
            return false;
        }

        function mostrarErrorZip(mensaje) {
            ocultarOverlayZip();
            var panel = document.getElementById('iibb-arba-panel');
            var previo = document.getElementById('arba-zip-error');
            if (previo) {
                previo.parentNode.removeChild(previo);
            }
            if (!panel) {
                window.alert(mensaje);
                return;
            }
            var aviso = document.createElement('div');
            aviso.id = 'arba-zip-error';
            aviso.className = 'alert alert-danger';
            aviso.textContent = mensaje;
            var cuerpo = panel.querySelector('.card-body');
            if (cuerpo) {
                cuerpo.insertBefore(aviso, cuerpo.firstChild);
            } else {
                panel.insertBefore(aviso, panel.firstChild);
            }
        }

        var arbaZipPorClick = false;
        $(document).on('click', '.js-arba-zip', function () {
            arbaZipPorClick = true;
        });

        $('#form-arba').on('submit', function (e) {
            var boton = e.originalEvent && e.originalEvent.submitter;
            var esZip = boton
                ? !!(boton.classList && boton.classList.contains('js-arba-zip'))
                : arbaZipPorClick;
            arbaZipPorClick = false;
            if (!esZip) {
                return;
            }
            if (!marcoZip) {
                return;
            }

            var token = String(Date.now());
            var campo = this.querySelector('input[name="descarga_token"]');
            if (!campo) {
                campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = 'descarga_token';
                this.appendChild(campo);
            }
            campo.value = token;

            var listo = false;
            var poll = null;
            var tope = null;

            function cortarEspera() {
                if (poll) {
                    window.clearInterval(poll);
                    poll = null;
                }
                if (tope) {
                    window.clearTimeout(tope);
                    tope = null;
                }
            }

            function finalizarOk() {
                if (listo) {
                    return;
                }
                listo = true;
                cortarEspera();
                document.cookie = 'arba_liq_descarga=; Max-Age=0; path=/';
                // El archivo ya está armado cuando llega la cookie. Un instante para que
                // el navegador tome el ZIP antes de recargar y habilitar la solicitud.
                window.setTimeout(function () {
                    window.location.reload();
                }, 2000);
            }

            function finalizarError(mensaje) {
                if (listo) {
                    return;
                }
                listo = true;
                cortarEspera();
                mostrarErrorZip(mensaje);
            }

            mostrarOverlayZip();

            $(marcoZip).off('load.arbaZip').on('load.arbaZip', function () {
                if (cookieArba(token)) {
                    finalizarOk();
                    return;
                }
                var doc;
                try {
                    doc = this.contentDocument;
                } catch (err) {
                    return;
                }
                if (!doc || !doc.body) {
                    return;
                }
                var href = '';
                try {
                    href = this.contentWindow.location.href || '';
                } catch (errHref) {
                    href = '';
                }
                if (!href || href === 'about:blank') {
                    return;
                }
                if (doc.body.getAttribute('data-arba-error') === '1') {
                    finalizarError((doc.body.textContent || '').trim() || 'No se pudo generar la liquidación ARBA.');
                    return;
                }
                if ((doc.body.innerText || '').trim().length > 40) {
                    finalizarError('No se pudo generar la liquidación ARBA.');
                }
            });

            poll = window.setInterval(function () {
                if (cookieArba(token)) {
                    finalizarOk();
                }
            }, 400);

            tope = window.setTimeout(function () {
                finalizarError('La liquidación está tardando demasiado. Si el ZIP no se descargó, recargue la pantalla antes de volver a generarla.');
            }, 180000);
        });

        $('#form-ingresos-brutos').on('submit', function () {
            var form = this;
            syncPeriodoFromSelects();
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return true;
            }
            mostrarOverlay();
            return true;
        });

        window.addEventListener('pageshow', function () {
            ocultarOverlay();
            ocultarOverlayZip();
        });

        if (typeof activa_eventos_consultaprovincia === 'function') {
            activa_eventos_consultaprovincia();
        }
    });
})(jQuery);
