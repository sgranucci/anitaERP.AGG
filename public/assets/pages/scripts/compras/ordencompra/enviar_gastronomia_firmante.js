(function ($) {
    'use strict';

    function nombreFirmante(f) {
        if (!f) {
            return '';
        }
        return f.nombre || f.usuario || ('Usuario ' + f.id);
    }

    function detalleFirmante(f) {
        var partes = [];
        if (f && f.usuario) {
            partes.push(f.usuario);
        }
        if (f && f.email) {
            partes.push(f.email);
        }
        return partes.join(' \u00b7 ');
    }

    function renderFirmantes(firmantes) {
        var html = '<div class="list-group">';
        (firmantes || []).forEach(function (f, idx) {
            var detalle = detalleFirmante(f);
            html += '<label class="list-group-item list-group-item-action mb-0">';
            html += '<input type="radio" name="oc_firmante_gastronomia_arbol" class="mr-2" value="' + f.id + '"' + (idx === 0 ? ' checked' : '') + '>';
            html += '<strong>' + $('<div>').text(nombreFirmante(f)).html() + '</strong>';
            if (detalle) {
                html += '<br><small class="text-muted">' + $('<div>').text(detalle).html() + '</small>';
            }
            html += '</label>';
        });
        html += '</div>';
        $('#ocFirmanteGastronomiaArbolLista').html(html);
    }

    function asegurarHidden($form) {
        var $hidden = $form.find('input[name="destinatario_usuario_id"]');
        if (!$hidden.length) {
            $hidden = $('<input type="hidden" name="destinatario_usuario_id" value="">');
            $form.append($hidden);
        }
        return $hidden;
    }

    function sectorGastronomiaSeleccionado($form) {
        var gastroId = String($form.attr('data-sector-gastronomia-id') || '');
        if (!gastroId) {
            $form.find('select[name="sector_legajocompra_id"] option').each(function () {
                if (String($(this).text() || '').trim().toUpperCase() === 'GASTRONOMIA') {
                    gastroId = String($(this).val());
                    return false;
                }
            });
        }
        var seleccionado = String($form.find('select[name="sector_legajocompra_id"]').val() || '');
        return gastroId !== '' && seleccionado === gastroId;
    }

    function enviarConFirmante($form, destinatarioId) {
        asegurarHidden($form).val(destinatarioId || '');
        $form.data('oc-gastro-skip-preview', true);
        $form.data('oc-gastro-confirmado', true);
        $form[0].submit();
    }

    function abrirModalFirmantes($form, data) {
        var firmantes = data.firmantes || [];
        var nivel = data.nivel || '';
        var texto = 'Hay más de un firmante';
        if (nivel) {
            texto += ' en el nivel ' + nivel + ' del árbol';
        }
        texto += ' que puede recibir la orden de compra. Elija a quién enviarla.';
        $('#ocFirmanteGastronomiaArbolTexto').text(texto);
        $('#ocFirmanteGastronomiaArbolError').addClass('d-none').text('');
        renderFirmantes(firmantes);
        $form.data('pending-gastro-form', true);
        $('#modalOcFirmanteGastronomiaArbol').data('source-form', $form).modal('show');
    }

    function consultarFirmantesYContinuar($form) {
        var previewUrl = $form.attr('data-firmantes-url') || '';
        var ocId = $form.attr('data-ordencompra-id') || $form.data('ordencompra-id') || '';
        if (!previewUrl && ocId) {
            var base = (typeof window.carpetaBase !== 'undefined' && window.carpetaBase) ? window.carpetaBase : '';
            previewUrl = base + '/compras/ordencompra/' + ocId + '/firmantes-gastronomia-arbol';
        }
        if (!previewUrl) {
            enviarConFirmante($form, '');
            return;
        }

        var $btn = $form.find('[type=submit]');
        $btn.prop('disabled', true);

        $.getJSON(previewUrl)
            .done(function (data) {
                $btn.prop('disabled', false);
                if (!data || data.mensaje !== 'ok') {
                    alert((data && data.errores) ? data.errores : 'No se pudieron consultar los firmantes del árbol.');
                    return;
                }
                if (!data.requiere_seleccion) {
                    enviarConFirmante($form, '');
                    return;
                }
                abrirModalFirmantes($form, data);
            })
            .fail(function (xhr) {
                $btn.prop('disabled', false);
                var msg = 'No se pudieron consultar los firmantes del árbol.';
                if (xhr.responseJSON && xhr.responseJSON.errores) {
                    msg = xhr.responseJSON.errores;
                }
                alert(msg);
            });
    }

    function pedirConfirmacionCircuito($form) {
        var $modal = $('#modalOcConfirmarSectorGastronomia');
        if (!$modal.length) {
            if (window.confirm(
                'Cambiar sector a Gastronomía no es el circuito habitual (Enviar a Gastronomía).\n\n'
                + 'Si continuás, se notificará al referente por el mismo circuito de autorización.\n\n¿Continuar?'
            )) {
                $form.data('oc-gastro-confirmado', true);
                consultarFirmantesYContinuar($form);
            }
            return;
        }
        $modal.data('source-form', $form).modal('show');
    }

    function initForm($form, opciones) {
        if (!$form || !$form.length) {
            return;
        }
        opciones = opciones || {};
        $form.data('oc-gastro-firmante-opciones', opciones);

        if ($form.data('oc-gastro-firmante-bound')) {
            return;
        }
        $form.data('oc-gastro-firmante-bound', true);

        $form.on('change', 'select[name="sector_legajocompra_id"]', function () {
            $form.data('oc-gastro-confirmado', false);
            $form.data('oc-gastro-skip-preview', false);
        });

        $form.on('submit', function (e) {
            if ($form.data('oc-gastro-skip-preview')) {
                return true;
            }

            var opts = $form.data('oc-gastro-firmante-opciones') || {};
            if (opts.soloSiSectorGastronomia && !sectorGastronomiaSeleccionado($form)) {
                return true;
            }

            e.preventDefault();

            if (opts.requiereConfirmacion && !$form.data('oc-gastro-confirmado')) {
                pedirConfirmacionCircuito($form);
                return;
            }

            consultarFirmantesYContinuar($form);
        });
    }

    $(function () {
        initForm($('#formOcEnviarGastronomia'));
        initForm($('#formBandejaEnviarGastro'));

        $('#ocFirmanteGastronomiaArbolConfirmar').on('click', function () {
            var $modal = $('#modalOcFirmanteGastronomiaArbol');
            var $form = $modal.data('source-form');
            var seleccionado = parseInt($('#ocFirmanteGastronomiaArbolLista').find('input[name="oc_firmante_gastronomia_arbol"]:checked').val(), 10) || 0;
            if (!$form || !$form.length) {
                $modal.modal('hide');
                return;
            }
            if (seleccionado <= 0) {
                $('#ocFirmanteGastronomiaArbolError').removeClass('d-none').text('Debe elegir un firmante.');
                return;
            }
            $modal.modal('hide');
            enviarConFirmante($form, seleccionado);
        });

        $(document).on('click', '#btnOcConfirmarSectorGastronomia', function () {
            var $modal = $('#modalOcConfirmarSectorGastronomia');
            var $form = $modal.data('source-form');
            $modal.modal('hide');
            if (!$form || !$form.length) {
                return;
            }
            $form.data('oc-gastro-confirmado', true);
            consultarFirmantesYContinuar($form);
        });

        $('#modalOcConfirmarSectorGastronomia').on('hidden.bs.modal', function () {
            var $form = $(this).data('source-form');
            if ($form && $form.length && !$form.data('oc-gastro-confirmado')) {
                $form.find('[type=submit]').prop('disabled', false);
            }
        });
    });

    window.OcEnviarGastronomiaFirmante = {
        initForm: initForm,
        setOrdencompraId: function ($form, id, previewUrl) {
            if (!$form || !$form.length) {
                return;
            }
            $form.attr('data-ordencompra-id', id || '');
            if (previewUrl) {
                $form.attr('data-firmantes-url', previewUrl);
            }
            initForm($form);
        }
    };
})(jQuery);
