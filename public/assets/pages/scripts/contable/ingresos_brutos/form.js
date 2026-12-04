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

    function actualizarFechasDesdeLiquidacion() {
        syncPeriodoFromSelects();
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

    function aplicarFisco() {
        var tipo = String($('#tipo').val() || '');
        var caba = esCaba(tipo);
        var rioNegro = esRioNegro(tipo);
        var mensual = caba || rioNegro;
        $('#liquidacion option').each(function () {
            var valor = parseInt(this.value, 10);
            this.disabled = mensual && (valor === 1 || valor === 2);
        });
        if (mensual && parseInt($('#liquidacion').val(), 10) !== 3) {
            $('#liquidacion').val('3');
        }

        var fiscos = window.iibbProvinciasFisco || {};
        var fisco = caba ? fiscos.caba : (rioNegro ? fiscos.rio_negro : fiscos.arba);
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

        $('#form-ingresos-brutos').on('submit', function () {
            var form = this;
            syncPeriodoFromSelects();
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return true;
            }
            mostrarOverlay();
            return true;
        });

        window.addEventListener('pageshow', ocultarOverlay);

        if (typeof activa_eventos_consultaprovincia === 'function') {
            activa_eventos_consultaprovincia();
        }
    });
})(jQuery);
