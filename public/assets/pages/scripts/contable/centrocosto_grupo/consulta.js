(function ($) {
    'use strict';

    var campoActivo = null;
    var modalAbierto = false;

    function csrfToken() {
        return $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val() || '';
    }

    function actualizarLink($ctx, grupoId) {
        var $link = $ctx.find('.btn-link-editar-grupocc');
        if (!$link.length) {
            return;
        }
        var id = parseInt(grupoId, 10) || 0;
        if (id > 0) {
            $link
                .attr('href', carpetaBase + '/contable/centrocosto-grupo/' + id + '/editar?origen=modal_consulta&vista=consulta')
                .removeClass('d-none');
        } else {
            $link.attr('href', '#').addClass('d-none');
        }
    }

    function aplicar($ctx, data) {
        if (!$ctx || !$ctx.length || !data) {
            return;
        }
        $ctx.find('.centrocosto_grupo_id').val(data.id || '');
        $ctx.find('.codigogrupocc').val(data.codigo || '').removeData('grupoValorInvalido');
        $ctx.find('.descripciongrupocc').val(data.nombre || '');
        actualizarLink($ctx, data.id || 0);
    }

    function limpiar($ctx) {
        $ctx.find('.centrocosto_grupo_id').val('');
        $ctx.find('.codigogrupocc').val('');
        $ctx.find('.descripciongrupocc').val('');
        actualizarLink($ctx, 0);
    }

    function buscar(consulta) {
        $.ajax({
            url: carpetaBase + '/contable/centrocosto/consultagrupocentrocosto',
            type: 'POST',
            dataType: 'HTML',
            headers: { 'X-CSRF-TOKEN': csrfToken() },
            data: { consulta: consulta || '' },
        })
            .done(function (respuesta) {
                var html = '';
                if (typeof respuesta === 'string') {
                    try {
                        html = JSON.parse(respuesta).data || '';
                    } catch (e) {
                        html = respuesta.replace(/\\/g, '');
                    }
                } else if (respuesta && typeof respuesta.data === 'string') {
                    html = respuesta.data;
                }
                $('#datosgrupocc').html(html);
            })
            .fail(function () {
                $('#datosgrupocc').html('<tr><td colspan="5">Error al consultar grupos</td></tr>');
            });
    }

    function resolver($ctx, avisar) {
        var codigo = String($ctx.find('.codigogrupocc').val() || '').trim();
        if (codigo === '') {
            limpiar($ctx);
            return;
        }
        $.getJSON(carpetaBase + '/contable/centrocosto/resolvergrupocentrocosto', { valor: codigo })
            .done(function (data) {
                if (data && data.ok) {
                    aplicar($ctx, data);
                    return;
                }
                $ctx.find('.centrocosto_grupo_id').val('');
                $ctx.find('.descripciongrupocc').val('');
                actualizarLink($ctx, 0);
                $ctx.find('.codigogrupocc').data('grupoValorInvalido', codigo);
                if (avisar) {
                    $('#consultagrupoccModal').modal('hide');
                    setTimeout(function () {
                        alert((data && data.mensaje) || 'Grupo de centro de costo no encontrado');
                        $ctx.find('.codigogrupocc').trigger('focus');
                    }, 0);
                }
            });
    }

    window.activa_eventos_consultagrupocentrocosto = function () {
        $(document).off('click.grupoCcForm', '.tm-grupocc-campo .consultagrupocc');
        $(document).on('click.grupoCcForm', '.tm-grupocc-campo .consultagrupocc', function (e) {
            e.preventDefault();
            campoActivo = $(this).closest('.tm-grupocc-campo');
            modalAbierto = true;
            $('#consultagrupocc').val(String(campoActivo.find('.codigogrupocc').val() || '').trim());
            buscar($('#consultagrupocc').val());
            $('#consultagrupoccModal').modal('show');
        });

        $(document).off('keydown.grupoCcForm', '.tm-grupocc-campo .codigogrupocc');
        $(document).on('keydown.grupoCcForm', '.tm-grupocc-campo .codigogrupocc', function (e) {
            if (e.key === 'F1' || e.keyCode === 112) {
                e.preventDefault();
                $(this).closest('.tm-grupocc-campo').find('.consultagrupocc').trigger('click');
            }
        });

        $(document).off('blur.grupoCcForm', '.tm-grupocc-campo .codigogrupocc');
        $(document).on('blur.grupoCcForm', '.tm-grupocc-campo .codigogrupocc', function () {
            if (modalAbierto) {
                return;
            }
            resolver($(this).closest('.tm-grupocc-campo'), false);
        });

        $(document).off('input.grupoCcForm', '.tm-grupocc-campo .codigogrupocc');
        $(document).on('input.grupoCcForm', '.tm-grupocc-campo .codigogrupocc', function () {
            $(this).removeData('grupoValorInvalido');
        });
    };

    $(function () {
        if (!$('.tm-grupocc-campo').length) {
            return;
        }
        window.activa_eventos_consultagrupocentrocosto();

        $('#consultagrupoccModal').on('shown.bs.modal', function () {
            modalAbierto = true;
            $('#consultagrupocc').trigger('focus').trigger('select');
        });
        $('#consultagrupoccModal').on('hidden.bs.modal', function () {
            modalAbierto = false;
        });

        $(document).on('keyup.grupoCcForm', '#consultagrupocc', function () {
            buscar($(this).val());
        });
        $(document).on('keydown.grupoCcForm', '#consultagrupocc', function (e) {
            if (e.key === 'Enter' || e.keyCode === 13) {
                e.preventDefault();
                $('#datosgrupocc .eligeconsultagrupocentrocosto').first().trigger('click');
            }
        });
        $(document).on('click.grupoCcForm', '#datosgrupocc .eligeconsultagrupocentrocosto', function (e) {
            e.preventDefault();
            if (!campoActivo || !campoActivo.length) {
                return;
            }
            var $tr = $(this).closest('tr');
            aplicar(campoActivo, {
                id: $tr.find('.id').text().trim() || $tr.attr('data-id'),
                codigo: $tr.find('.codigo').text().trim(),
                nombre: $tr.find('.nombre').text().trim(),
            });
            $('#consultagrupoccModal').modal('hide');
        });
        $(document).on('click.grupoCcForm', '#datosgrupocc tr', function (e) {
            if ($(e.target).closest('a').length) {
                return;
            }
            $(this).find('.eligeconsultagrupocentrocosto').trigger('click');
        });
    });
})(jQuery);
