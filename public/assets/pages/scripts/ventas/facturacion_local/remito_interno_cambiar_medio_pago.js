/**
 * Cambio de medio de pago en REX confirmados (misma UX que facturas de locales).
 */
(function () {
    'use strict';

    var TOLERANCIA = 0.02;
    var remitoIdActual = null;
    var datosCarga = null;
    var empresaId = 0;
    var totalFacturaArs = 0;
    var cuentacajaxcodigo = null;
    var monedaAbrevPorId = { 1: 'ARS' };
    var cuentasPorId = {};
    var CMP_PFX = (window.RI_CMP && window.RI_CMP.prefix) ? String(window.RI_CMP.prefix) : '';
    var CMP_NS = CMP_PFX ? 'RiCierre' : '';
    var MODAL_ID = CMP_PFX + 'modal-fd-cambiar-medio-pago';

    function cmpId(base) {
        return CMP_PFX + base;
    }

    function cmpEl(base) {
        return document.getElementById(cmpId(base));
    }

    function apiBase() {
        return (typeof carpetaBase !== 'undefined' ? carpetaBase : '') + '/ventas/facturacion-local/remitos-internos';
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function toast(msg, tipo) {
        if (typeof window.toastr !== 'undefined') {
            window.toastr[tipo === 'warning' ? 'warning' : tipo === 'success' ? 'success' : 'error'](msg);
            return;
        }
        alert(msg);
    }

    function mostrarError(msg) {
        var el = cmpEl('fd-cmp-error');
        if (!el) {
            return;
        }
        el.textContent = msg || 'Error';
        el.classList.remove('d-none');
    }

    function limpiarError() {
        var el = cmpEl('fd-cmp-error');
        if (el) {
            el.classList.add('d-none');
            el.textContent = '';
        }
    }

    function htmlIconoMedio(cuenta) {
        if (!cuenta) {
            return '<i class="fa fa-cash-register text-secondary"></i>';
        }
        if (cuenta.icono === 'gastro-icon-mercadopago') {
            return '<span class="gastro-icon-mercadopago" aria-hidden="true"></span>';
        }
        var color = cuenta.icono_color || 'text-secondary';
        var icono = cuenta.icono || 'fa fa-cash-register';
        return '<i class="' + icono + ' ' + color + '"></i>';
    }

    function etiquetaCorta(cuenta) {
        return cuenta.etiqueta_boton || cuenta.codigo || cuenta.nombre || 'Medio';
    }

    function renderMediosRapidos(cuentas) {
        var wrap = cmpEl('fd-cmp-medios-rapidos');
        if (!wrap) {
            return;
        }
        wrap.innerHTML = '';
        cuentasPorId = {};
        (cuentas || []).forEach(function (c) {
            if (c && c.id) {
                cuentasPorId[String(c.id)] = c;
            }
        });
        if (!cuentas || !cuentas.length) {
            wrap.classList.add('d-none');
            return;
        }
        wrap.classList.remove('d-none');
        cuentas.forEach(function (cuenta) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-secondary fd-cmp-medio-rapido';
            btn.title = (cuenta.codigo ? cuenta.codigo + ' — ' : '') + (cuenta.nombre || '');
            btn.dataset.cuentacajaId = String(cuenta.id);
            btn.innerHTML = htmlIconoMedio(cuenta) + '<span>' + etiquetaCorta(cuenta) + '</span>';
            btn.addEventListener('click', function () {
                seleccionarMedioRapido(cuenta);
            });
            wrap.appendChild(btn);
        });
    }

    function filaDesdeTemplate() {
        var tpl = cmpEl('fd-cmp-template-renglon-cuenta');
        if (!tpl || !tpl.content) {
            return null;
        }
        return tpl.content.firstElementChild.cloneNode(true);
    }

    function asignarCuentaEnFila(tr, cuenta) {
        if (!tr || !cuenta || !cuenta.id) {
            return;
        }
        var idInp = tr.querySelector('.cuentacaja_id');
        var codInp = tr.querySelector('.codigo');
        var nomInp = tr.querySelector('.nombre');
        var monIdInp = tr.querySelector('.moneda_id');
        var monLbl = tr.querySelector('.moneda-label');
        if (idInp) {
            idInp.value = cuenta.id;
        }
        if (codInp) {
            codInp.value = cuenta.codigo || '';
        }
        if (nomInp) {
            nomInp.value = cuenta.nombre || '';
        }
        var monId = cuenta.moneda_id || '';
        if (monIdInp) {
            monIdInp.value = monId;
        }
        if (monLbl) {
            monLbl.textContent = cuenta.moneda_abreviatura || monedaAbrevPorId[monId] || (monId ? String(monId) : '—');
        }
        actualizarIconoConsulta(tr, cuenta);
    }

    function actualizarIconoConsulta(tr, cuenta) {
        var btn = tr.querySelector('.fd-cmp-consulta');
        if (!btn) {
            return;
        }
        btn.innerHTML = htmlIconoMedio(cuenta);
    }

    function limpiarCuentaEnFila(tr) {
        asignarCuentaEnFila(tr, { id: '', codigo: '', nombre: '', moneda_id: '', moneda_abreviatura: '' });
    }

    async function leerCuentaPorCodigo(codigo) {
        if (!remitoIdActual) {
            return { id: 0 };
        }
        var enc = encodeURIComponent(String(codigo || '').trim());
        if (!enc) {
            return { id: 0 };
        }
        try {
            var r = await fetch(apiBase() + '/' + remitoIdActual + '/cuentacaja-por-codigo/' + enc, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            var body = await r.json();
            if (!r.ok) {
                return { id: 0, error: body.error || 'Cuenta no encontrada.' };
            }
            return body;
        } catch (e) {
            return { id: 0, error: 'No se pudo validar la cuenta de caja.' };
        }
    }

    function abrirConsultaCuentacaja(tr) {
        if (!empresaId) {
            toast('No se pudo determinar la empresa del REX.', 'warning');
            return;
        }
        var emp = document.getElementById('empresa_id');
        var empFd = cmpEl('fd-cmp-empresa-id');
        if (emp) {
            emp.value = empresaId;
        }
        if (empFd) {
            empFd.value = empresaId;
        }
        if (typeof window.FACTURACION_LOCAL === 'undefined') {
            window.FACTURACION_LOCAL = {};
        }
        window.FACTURACION_LOCAL.empresaId = empresaId;
        window.FACTURACION_LOCAL.usocuentacajaLocalId = datosCarga
            ? parseInt(datosCarga.usocuentacaja_rex_id || datosCarga.usocuentacaja_local_id, 10) || 0
            : 0;

        cuentacajaxcodigo = tr.querySelector('.cuentacaja_id');
        if (typeof $ === 'undefined') {
            return;
        }
        $('#consultacuentacajaModal').one('shown.bs.modal.fdCmp' + CMP_NS, function () {
            if (typeof buscar_datos_cuentacaja === 'function') {
                buscar_datos_cuentacaja('');
            }
            $(this).find('#consultacuentacaja').trigger('focus');
        });
        $('#consultacuentacajaModal').modal('show');
    }

    function wireFila(tr) {
        var btnConsulta = tr.querySelector('.fd-cmp-consulta');
        if (btnConsulta) {
            btnConsulta.addEventListener('click', function () {
                abrirConsultaCuentacaja(tr);
            });
        }

        var codInp = tr.querySelector('.codigo');
        if (codInp) {
            var buscarPorCodigo = async function () {
                var codigo = codInp.value.trim();
                if (!codigo) {
                    limpiarCuentaEnFila(tr);
                    sumarMontos();
                    return;
                }
                var data = await leerCuentaPorCodigo(codigo);
                if (data && data.id > 0) {
                    asignarCuentaEnFila(tr, data);
                    sumarMontos();
                } else {
                    toast(data.error || 'No existe cuenta de caja con ese código.', 'warning');
                    limpiarCuentaEnFila(tr);
                    codInp.focus();
                    codInp.select();
                    sumarMontos();
                }
            };
            codInp.addEventListener('change', function () {
                void buscarPorCodigo();
            });
            codInp.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    void buscarPorCodigo();
                }
            });
        }
    }

    function seleccionarMedioRapido(cuenta) {
        if (!cuenta || !cuenta.id) {
            return;
        }
        var tbody = cmpEl('fd-cmp-tbody-cuenta-table');
        if (!tbody) {
            return;
        }
        var filas = Array.from(tbody.querySelectorAll('tr'));
        var vacia = filas.find(function (tr) {
            return !(tr.querySelector('.cuentacaja_id')?.value || '').trim();
        });
        var tr = vacia || filas[0];
        if (!tr) {
            return;
        }
        asignarCuentaEnFila(tr, cuenta);
        sumarMontos();
        tr.querySelector('.codigo')?.focus();
    }

    function sumarMontos() {
        var totalCobranza = 0;
        var tbody = cmpEl('fd-cmp-tbody-cuenta-table');
        if (tbody) {
            tbody.querySelectorAll('tr').forEach(function (tr) {
                var monto = parseFloat(tr.getAttribute('data-monto-original') || tr.querySelector('.monto')?.value || '0');
                if (!Number.isNaN(monto)) {
                    totalCobranza += monto;
                }
            });
        }
        var wrap = cmpEl('fd-cmp-totales-cobranza');
        if (!wrap) {
            return;
        }
        var html = '<div><strong>Total cobro:</strong> ' + totalCobranza.toFixed(2) + '</div>';
        if (totalFacturaArs > 0) {
            var diff = Math.abs(totalCobranza - totalFacturaArs);
            var ok = diff < TOLERANCIA;
            html += '<div class="mt-1"><strong>Total REX:</strong> ' + totalFacturaArs.toFixed(2);
            if (ok) {
                html += ' <span class="text-success">✓</span>';
            } else {
                html += ' <span class="fd-cmp-total-diff">(diferencia ' + diff.toFixed(2) + ')</span>';
            }
            html += '</div>';
        }
        wrap.innerHTML = html;
    }

    function renderGrilla(data) {
        var tbody = cmpEl('fd-cmp-tbody-cuenta-table');
        if (!tbody) {
            return;
        }
        tbody.innerHTML = '';
        var cobranzaEtiquetada = {};

        (data.cobranzas || []).forEach(function (cob) {
            (cob.lineas || []).forEach(function (ln) {
                var tr = filaDesdeTemplate();
                if (!tr) {
                    return;
                }
                tr.setAttribute('data-linea-id', String(ln.id));
                tr.setAttribute('data-monto-original', String(ln.monto));

                var lbl = tr.querySelector('.fd-cmp-row-cobranza-label');
                if (lbl && !cobranzaEtiquetada[cob.cobranza_id]) {
                    lbl.textContent = 'Mov. caja #' + cob.cobranza_id;
                    lbl.classList.remove('d-none');
                    cobranzaEtiquetada[cob.cobranza_id] = true;
                }

                var montoInp = tr.querySelector('.monto');
                if (montoInp) {
                    montoInp.value = Number(ln.monto).toFixed(2);
                }

                asignarCuentaEnFila(tr, {
                    id: ln.cuentacaja_id,
                    codigo: ln.codigo,
                    nombre: ln.nombre,
                    moneda_id: ln.moneda_id,
                    moneda_abreviatura: ln.moneda,
                    icono: ln.icono,
                    icono_color: ln.icono_color,
                    etiqueta_boton: ln.etiqueta_boton,
                });

                wireFila(tr);
                tbody.appendChild(tr);
            });
        });

        renderMediosRapidos(data.cuentas_caja || []);
        sumarMontos();
        var guardar = cmpEl('fd-cmp-guardar');
        if (guardar) {
            guardar.disabled = false;
        }
    }

    function cargarDatos(remitoId) {
        remitoIdActual = remitoId;
        datosCarga = null;
        limpiarError();
        var formWrap = cmpEl('fd-cmp-form-wrap');
        var tbody = cmpEl('fd-cmp-tbody-cuenta-table');
        var rapidos = cmpEl('fd-cmp-medios-rapidos');
        var guardar = cmpEl('fd-cmp-guardar');
        var loading = cmpEl('fd-cmp-loading');
        var totalEl = cmpEl('fd-cmp-venta-total');
        var codigoEl = cmpEl('fd-cmp-venta-codigo');
        if (formWrap) {
            formWrap.classList.add('d-none');
        }
        if (tbody) {
            tbody.innerHTML = '';
        }
        if (rapidos) {
            rapidos.innerHTML = '';
        }
        if (guardar) {
            guardar.disabled = true;
        }
        if (loading) {
            loading.classList.remove('d-none');
        }
        if (totalEl) {
            totalEl.textContent = '—';
        }
        if (codigoEl) {
            codigoEl.textContent = '—';
        }

        fetch(apiBase() + '/' + remitoId + '/medios-pago', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(function (r) {
                return r.json().then(function (j) {
                    return { ok: r.ok, body: j };
                });
            })
            .then(function (res) {
                if (loading) {
                    loading.classList.add('d-none');
                }
                if (!res.ok || !res.body.ok) {
                    mostrarError((res.body && res.body.error) || 'No se pudieron cargar los medios de pago.');
                    return;
                }
                datosCarga = res.body;
                empresaId = parseInt(res.body.empresa_id, 10) || 0;
                totalFacturaArs = parseFloat(res.body.venta_total || res.body.remito_total) || 0;
                var empFd = cmpEl('fd-cmp-empresa-id');
                var emp = document.getElementById('empresa_id');
                if (empFd) {
                    empFd.value = empresaId;
                }
                if (emp) {
                    emp.value = empresaId;
                }
                if (totalEl) {
                    totalEl.textContent = totalFacturaArs.toFixed(2).replace('.', ',');
                }
                if (codigoEl) {
                    codigoEl.textContent = res.body.venta_codigo || res.body.remito_codigo || ('REX #' + remitoId);
                }
                if (formWrap) {
                    formWrap.classList.remove('d-none');
                }
                renderGrilla(res.body);
            })
            .catch(function () {
                if (loading) {
                    loading.classList.add('d-none');
                }
                mostrarError('Error de comunicación al cargar los datos.');
            });
    }

    function recolectarCambios() {
        var cambios = [];
        var tbody = cmpEl('fd-cmp-tbody-cuenta-table');
        if (!tbody) {
            return cambios;
        }
        tbody.querySelectorAll('tr').forEach(function (tr) {
            var lineaId = parseInt(tr.getAttribute('data-linea-id'), 10);
            var monto = parseFloat(tr.getAttribute('data-monto-original'));
            var cuentaId = parseInt(tr.querySelector('.cuentacaja_id')?.value || '0', 10);
            if (!lineaId || !cuentaId) {
                return;
            }
            cambios.push({
                caja_movimiento_cuentacaja_id: lineaId,
                cuentacaja_id: cuentaId,
                monto: monto,
            });
        });
        return cambios;
    }

    function initConsultaModal() {
        if (typeof $ === 'undefined') {
            return;
        }
        var ev = 'click.fdCmpCuentaElige' + CMP_NS;
        $(document).off(ev, '.eligeconsultacuentacaja');
        $(document).on(ev, '.eligeconsultacuentacaja', function () {
            if (!cuentacajaxcodigo || !$('#' + MODAL_ID).hasClass('show')) {
                return;
            }
            var trModal = $(this).parents('tr');
            var id = trModal.find('.cuentacaja_id').html();
            var nombre = trModal.find('.nombre').html();
            var codigo = trModal.find('.codigo').html();
            var moneda_id = trModal.find('.moneda_id').html();
            var tr = cuentacajaxcodigo.closest('tr');
            var cuentaId = parseInt(id, 10);
            var cuentaDesdeLista = cuentasPorId[String(cuentaId)] || null;
            asignarCuentaEnFila(tr, cuentaDesdeLista || {
                id: cuentaId,
                nombre: nombre,
                codigo: codigo,
                moneda_id: parseInt(moneda_id, 10),
                moneda_abreviatura: monedaAbrevPorId[moneda_id] || '',
            });
            sumarMontos();
            $('#consultacuentacajaModal').modal('hide');
            cuentacajaxcodigo = null;
        });
    }

    function abrirCambio(remitoId) {
        if (typeof $ !== 'undefined') {
            $('#' + MODAL_ID).modal('show');
        }
        cargarDatos(remitoId);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest ? e.target.closest('.js-ri-cambiar-medio-pago') : null;
        if (!btn) {
            return;
        }
        e.preventDefault();
        var remitoId = parseInt(btn.getAttribute('data-remito-id'), 10);
        if (!remitoId) {
            return;
        }
        var lista = document.getElementById('modal-fl-rex-medio');
        if (lista && lista.classList.contains('show') && typeof $ !== 'undefined') {
            $('#modal-fl-rex-medio').one('hidden.bs.modal', function () {
                abrirCambio(remitoId);
            });
            $('#modal-fl-rex-medio').modal('hide');
            return;
        }
        abrirCambio(remitoId);
    });

    var btnGuardar = cmpEl('fd-cmp-guardar');
    if (btnGuardar) {
        btnGuardar.addEventListener('click', function () {
            if (!remitoIdActual || !datosCarga) {
                return;
            }
            limpiarError();
            var cambios = recolectarCambios();
            if (!cambios.length) {
                mostrarError('No hay líneas de cobro para actualizar.');
                return;
            }
            for (var i = 0; i < cambios.length; i++) {
                if (!cambios[i].cuentacaja_id) {
                    mostrarError('Seleccione una cuenta de caja en todas las líneas (código o búsqueda).');
                    return;
                }
            }
            var totalCob = 0;
            cambios.forEach(function (c) {
                totalCob += parseFloat(c.monto) || 0;
            });
            if (Math.abs(totalCob - totalFacturaArs) >= TOLERANCIA) {
                mostrarError(
                    'La suma de cobro (' +
                        totalCob.toFixed(2) +
                        ') no coincide con el total del REX (' +
                        totalFacturaArs.toFixed(2) +
                        '). No se puede guardar.',
                );
                return;
            }

            btnGuardar.disabled = true;
            fetch(apiBase() + '/' + remitoIdActual + '/medios-pago', {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ cambios: cambios }),
            })
                .then(function (r) {
                    return r.json().then(function (j) {
                        return { ok: r.ok, body: j };
                    });
                })
                .then(function (res) {
                    btnGuardar.disabled = false;
                    if (!res.ok || !res.body.ok) {
                        mostrarError((res.body && res.body.error) || 'No se pudo guardar.');
                        return;
                    }
                    if (typeof $ !== 'undefined') {
                        $('#' + MODAL_ID).modal('hide');
                    }
                    window.location.reload();
                })
                .catch(function () {
                    btnGuardar.disabled = false;
                    mostrarError('Error de comunicación al guardar.');
                });
        });
    }

    initConsultaModal();
})();
