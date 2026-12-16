(function () {
    'use strict';

    var cfg = window.recepcionRemitoCarne || {};
    if (!cfg.consultarUrl) {
        return;
    }

    function token() {
        var $t = $('#form-recepcion-proveedor input[name="_token"]');
        return $t.length ? $t.val() : '';
    }

    function aviso(texto, ok) {
        var $el = $('#rp-remito-carne-aviso');
        $el.removeClass('text-danger text-success text-muted');
        $el.addClass(ok ? 'text-success' : 'text-danger');
        $el.text(texto || '');
    }

    function pintarDetalle(data) {
        var lineas = data.lineas || [];
        var html = '<div class="small mb-1"><strong>'
            + esc(data.punto_emision) + '-' + esc(data.nro_remito || '')
            + '</strong> · cód. ARCA ' + esc(data.cod_remito || '')
            + ' · ' + esc(data.estado_etiqueta || data.estado || '')
            + '</div>';
        if (!lineas.length) {
            html += '<div class="small text-muted">ARCA no devolvió renglones de mercadería.</div>';
            $('#rp-remito-carne-detalle').html(html);
            return;
        }
        html += '<table class="table table-sm table-bordered mb-0"><thead style="background:#85C1E9;color:#17202A;">';
        html += '<tr><th>Orden</th><th>Artículo</th><th class="text-right">Kilos</th><th class="text-right">Piezas</th><th>Lote Nro.</th><th>Fecha vto</th><th>Artículo OC</th></tr></thead><tbody>';
        lineas.forEach(function (lin) {
            var art = lin.articulo_id
                ? (esc(lin.sku || '') + ' ' + esc(lin.descripcion || ''))
                : 'Sin artículo en la OC';
            var skuRemito = esc(lin.sku || lin.cod_tipo_prod || '');
            var tropa = parseInt(lin.tropa, 10) || 0;
            var lote = $.trim(lin.lote_proveedor || '');
            var tropaLote = lote !== '' ? lote : (tropa > 0 ? String(tropa) : '—');
            var fechaVto = $.trim(lin.fecha_vto || '');
            if (fechaVto && fechaVto.indexOf('-') === 4) {
                var p = fechaVto.split('-');
                fechaVto = p[2] + '-' + p[1] + '-' + p[0].slice(2);
            }
            html += '<tr><td>' + esc(lin.orden) + '</td><td>' + skuRemito + '</td>';
            html += '<td class="text-right">' + esc(lin.kilos) + '</td><td class="text-right">' + esc(lin.unidades) + '</td>';
            html += '<td>' + esc(tropaLote) + '</td>';
            html += '<td>' + esc(fechaVto || '—') + '</td>';
            html += '<td>' + art + '</td></tr>';
        });
        html += '</tbody></table>';
        $('#rp-remito-carne-detalle').html(html);
    }

    function esc(valor) {
        return $('<div>').text(valor == null ? '' : String(valor)).html();
    }

    function aplicarEnGrilla(data) {
        if (typeof window.recepcionProveedorAplicarRemitoCarne !== 'function') {
            return null;
        }
        return window.recepcionProveedorAplicarRemitoCarne(data.lineas || []);
    }

    $(document).on('click', '#rp-remito-carne-traer', function () {
        var $punto = $('#surmar_punto_remito');
        var $numeroCampo = $('#surmar_numero_remito');
        var numero;
        var punto = 0;
        if ($numeroCampo.length && !$numeroCampo.prop('disabled')) {
            numero = $.trim($numeroCampo.val() || '');
            punto = parseInt($punto.val(), 10) || 0;
        } else {
            numero = $.trim($('#numerofactura').val() || '');
        }
        var proveedorId = parseInt($('#proveedor_id').val(), 10) || 0;
        var ordencompraId = parseInt($('#ordencompra_id').val(), 10) || 0;
        aviso('Consultando remito Surmar…', true);
        $('#rp-remito-carne-entregado').prop('disabled', true);
        $.get(cfg.consultarUrl, {
            numero: numero,
            punto: punto,
            proveedor_id: proveedorId,
            ordencompra_id: ordencompraId
        }).done(function (data) {
            if ($numeroCampo.length && !$numeroCampo.prop('disabled')) {
                if (data.punto_emision) {
                    $punto.val(data.punto_emision);
                }
                if (data.nro_remito) {
                    $numeroCampo.val(String(data.nro_remito).replace(/\D/g, '').replace(/^0+/, ''));
                }
            }
            $('#rp-remito-carne-cod').val(data.cod_remito || '');
            $('#rp-remito-carne-categoria').val(data.categoria_receptor || '');
            pintarDetalle(data);
            var cruce = aplicarEnGrilla(data);
            var texto = 'Remito ' + (data.punto_emision || '') + '-' + (data.nro_remito || '')
                + ', ' + (data.estado_etiqueta || data.estado || 'sin estado') + '.';
            if (data.fuente_lineas === 'surmar_anita_arca') {
                texto += ' Lotes/kilos desde Surmar (stkmov); tropa ARCA si faltaba lote.';
            } else if (data.fuente_lineas === 'surmar_anita') {
                texto += ' Lotes/kilos/fecha vto desde Surmar (Anita stkmov).';
            } else if (data.fuente_lineas === 'arca') {
                texto += ' Cantidades y tropas desde ARCA.';
            }
            if (parseInt(data.tropas_aplicadas, 10) > 0) {
                texto += ' Lotes en ' + data.tropas_aplicadas + ' renglón(es).';
            }
            if (cruce && cruce.aplicadas > 0) {
                texto += ' Se cargaron ' + cruce.aplicadas + ' cantidades en la grilla (vista solo remito; usá «Ver toda la OC» si hace falta).';
            }
            if (cruce && cruce.lotes > 0) {
                texto += ' Lotes aplicados: ' + cruce.lotes + '.';
            }
            if (cruce && cruce.sin_articulo > 0) {
                texto += ' ' + cruce.sin_articulo + ' renglones sin artículo en la OC.';
            }
            if (data.aviso_arca) {
                texto += ' ARCA: ' + data.aviso_arca;
            }
            aviso(texto, true);
            var puede = data.cod_remito && !data.ya_entregado && data.estado !== 'ANU';
            $('#rp-remito-carne-entregado').prop('disabled', !puede);
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'No se pudo consultar el remito.';
            aviso(msg, false);
            $('#rp-remito-carne-detalle').empty();
        });
    });

    $(document).on('click', '#rp-remito-carne-entregado', function () {
        var cod = parseInt($('#rp-remito-carne-cod').val(), 10) || 0;
        if (!cod) {
            aviso('Primero traiga el remito desde ARCA.', false);
            return;
        }
        if (!window.confirm('¿Marcar este remito como entregado en ARCA? Es la aceptación total de la mercadería.')) {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true);
        aviso('Informando la recepción a ARCA…', true);
        $.ajax({
            url: cfg.entregarUrl,
            method: 'POST',
            data: {
                _token: token(),
                cod_remito: cod,
                categoria_receptor: parseInt($('#rp-remito-carne-categoria').val(), 10) || 0
            }
        }).done(function (data) {
            aviso(data.mensaje || 'ARCA registró el remito como entregado.', true);
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'ARCA no registró la recepción.';
            aviso(msg, false);
            $btn.prop('disabled', false);
        });
    });
})();
