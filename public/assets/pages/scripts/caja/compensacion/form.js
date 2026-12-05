(function ($) {
    'use strict';

    function fmt(n) {
        return (Number(n) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function csrfToken() {
        return $('meta[name="csrf-token"]').attr('content')
            || $('input[name="_token"]').val()
            || '';
    }

    function litigioUrl(tipo, id) {
        var tpl = window.compensacionUrls.litigio || '';
        return tpl.replace('__TIPO__', tipo).replace('__ID__', String(id));
    }

    function rowHtml(lado, item, enLitigioLista) {
        var id = item.id;
        var saldo = Number(item.saldo) || 0;
        var tipo = lado === 'cxc' ? 'cliente' : 'proveedor';
        var nameId = lado === 'cxc' ? 'cxc_id[]' : 'cxp_id[]';
        var nameImp = lado === 'cxc' ? 'cxc_importe[]' : 'cxp_importe[]';
        var cls = lado === 'cxc' ? 'js-cxc-importe' : 'js-cxp-importe';
        var puedeLitigio = !!window.compensacionUrls.puedeLitigio;

        if (enLitigioLista) {
            return (
                '<tr class="table-warning" data-saldo="' + saldo + '">' +
                '<td></td>' +
                '<td>' + (item.etiqueta || ('#' + id)) + ' <span class="badge badge-warning">Litigio</span></td>' +
                '<td>' + (item.vencimiento || '') + '</td>' +
                '<td class="text-right">' + fmt(saldo) + '</td>' +
                '<td>' + (puedeLitigio
                    ? '<button type="button" class="btn btn-outline-secondary btn-sm js-litigio" data-tipo="' + tipo + '" data-id="' + id + '" data-en="0">Quitar litigio</button>'
                    : '') +
                '</td></tr>'
            );
        }

        return (
            '<tr data-saldo="' + saldo + '">' +
            '<td><input type="checkbox" class="js-marcar" data-lado="' + lado + '"></td>' +
            '<td>' + (item.etiqueta || ('#' + id)) +
            '<input type="hidden" name="' + nameId + '" value="' + id + '" disabled class="js-id"></td>' +
            '<td>' + (item.vencimiento || '') + '</td>' +
            '<td class="text-right">' + fmt(saldo) + '</td>' +
            '<td class="text-nowrap">' +
            '<input type="number" step="0.01" min="0" max="' + saldo + '" ' +
            'name="' + nameImp + '" class="form-control form-control-sm text-right d-inline-block ' + cls + '" ' +
            'style="width:7rem;" value="" disabled> ' +
            (puedeLitigio
                ? '<button type="button" class="btn btn-outline-warning btn-sm js-litigio" data-tipo="' + tipo + '" data-id="' + id + '" data-en="1" title="Marcar litigio">Litigio</button>'
                : '') +
            '</td></tr>'
        );
    }

    function renderTbody($tb, lado, rows, litigioRows) {
        var html = '';
        if ((!rows || !rows.length) && (!litigioRows || !litigioRows.length)) {
            $tb.html('<tr class="text-muted"><td colspan="5">Sin deudas abiertas.</td></tr>');
            return;
        }
        (rows || []).forEach(function (r) { html += rowHtml(lado, r, false); });
        (litigioRows || []).forEach(function (r) { html += rowHtml(lado, r, true); });
        $tb.html(html);
    }

    function sumLado(cls) {
        var t = 0;
        $(cls + ':not(:disabled)').each(function () {
            t += parseFloat(this.value) || 0;
        });
        return Math.round(t * 10000) / 10000;
    }

    function refreshTotales() {
        var cxc = sumLado('.js-cxc-importe');
        var cxp = sumLado('.js-cxp-importe');
        $('#tot-cxc').text(fmt(cxc));
        $('#tot-cxp').text(fmt(cxp));
        var cmp = Math.min(cxc, cxp);
        $('#tot-cmp').text(fmt(cmp));
        var msg = '';
        if (cxc > 0 && cxp > 0 && Math.abs(cxc - cxp) > 0.01) {
            msg = 'Los totales no coinciden; al guardar deben ser iguales.';
            $('#preview-box').removeClass('alert-secondary alert-success').addClass('alert-warning');
        } else if (cxc > 0 && Math.abs(cxc - cxp) <= 0.01) {
            msg = 'Listo para guardar / postear.';
            $('#preview-box').removeClass('alert-secondary alert-warning').addClass('alert-success');
        } else {
            $('#preview-box').removeClass('alert-warning alert-success').addClass('alert-secondary');
        }
        $('#preview-msg').text(msg);
    }

    function cargarAbiertos() {
        var empresaId = $('#empresa_id').val();
        var vinculoId = $('#vinculo_id').val();
        var monedaId = $('#moneda_id').val();
        var fecha = $('#fecha').val();
        if (!empresaId || !vinculoId || !monedaId) {
            return;
        }
        $('#tbody-cxc, #tbody-cxp').html('<tr><td colspan="5">Cargando…</td></tr>');
        $.getJSON(window.compensacionUrls.abiertos, {
            empresa_id: empresaId,
            vinculo_id: vinculoId,
            moneda_id: monedaId,
            fecha: fecha
        }).done(function (resp) {
            window.compensacionUrls.puedeLitigio = !!resp.puede_litigio;
            renderTbody($('#tbody-cxc'), 'cxc', resp.cliente || [], resp.cliente_litigio || []);
            renderTbody($('#tbody-cxp'), 'cxp', resp.proveedor || [], resp.proveedor_litigio || []);
            refreshTotales();
            if (window.TablaAnchaReporte && typeof window.TablaAnchaReporte.refresh === 'function') {
                window.TablaAnchaReporte.refresh();
            }
        }).fail(function (xhr) {
            var err = (xhr.responseJSON && xhr.responseJSON.error) || 'No se pudieron cargar las deudas.';
            $('#tbody-cxc, #tbody-cxp').html('<tr class="text-danger"><td colspan="5">' + err + '</td></tr>');
        });
    }

    function onMarcar() {
        var $tr = $(this).closest('tr');
        var on = this.checked;
        var saldo = parseFloat($tr.data('saldo')) || 0;
        $tr.find('.js-id, input[type=number]').prop('disabled', !on);
        if (on) {
            $tr.find('input[type=number]').val(saldo.toFixed(2));
        } else {
            $tr.find('input[type=number]').val('');
        }
        refreshTotales();
    }

    function onLitigio() {
        var $btn = $(this);
        var tipo = $btn.data('tipo');
        var id = $btn.data('id');
        var en = String($btn.data('en')) === '1';
        var msg = en
            ? '¿Marcar este comprobante en litigio? Quedará bloqueado para compensar.'
            : '¿Quitar el flag de litigio?';
        if (!window.confirm(msg)) {
            return;
        }
        $btn.prop('disabled', true);
        $.ajax({
            url: litigioUrl(tipo, id),
            method: 'POST',
            data: {
                _token: csrfToken(),
                en_litigio: en ? 1 : 0
            }
        }).done(function () {
            cargarAbiertos();
        }).fail(function (xhr) {
            var err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message))
                || 'No se pudo actualizar el litigio.';
            window.alert(err);
            $btn.prop('disabled', false);
        });
    }

    $(function () {
        $('#empresa_id').on('change', function () {
            var id = $(this).val();
            if (!id) return;
            window.location = window.location.pathname + '?empresa_id=' + encodeURIComponent(id);
        });

        $('#vinculo_id').on('change', function () {
            var $opt = $(this).find('option:selected');
            var det = '';
            if ($opt.val()) {
                det = ($opt.data('cliente') || '') + ' ↔ ' + ($opt.data('proveedor') || '');
            }
            $('#vinculo-detalle').text(det);
            cargarAbiertos();
        });

        $('#moneda_id, #fecha').on('change', cargarAbiertos);

        $(document).on('change', '.js-marcar', onMarcar);
        $(document).on('input', '.js-cxc-importe, .js-cxp-importe', refreshTotales);
        $(document).on('click', '.js-litigio', onLitigio);

        $('#cmp-agrega-archivo').on('click', function () {
            var tpl = document.getElementById('cmp-template-renglon-archivo');
            if (!tpl) return;
            $('#cmp-archivos-table tbody').append(tpl.content.cloneNode(true));
        });
        $(document).on('click', '.js-quitar-archivo', function () {
            var $tb = $('#cmp-archivos-table tbody');
            if ($tb.find('tr').length <= 1) {
                $tb.find('input[type=file]').val('');
                return;
            }
            $(this).closest('tr').remove();
        });

        if ($('#vinculo_id').val()) {
            $('#vinculo_id').trigger('change');
        }
    });
})(jQuery);
