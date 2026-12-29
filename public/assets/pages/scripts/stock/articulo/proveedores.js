$(function () {
    if (!$('#tabla-articulo-proveedor').length) {
        return;
    }

    var articuloId = parseInt($('#articulo_id').val() || '0', 10);
    var puedeConsultarLista = $('#tabla-articulo-proveedor').data('puede-consultar-lista') === 1
        || $('#tabla-articulo-proveedor').data('puede-consultar-lista') === '1';
    var umArticuloId = parseInt($('#tabla-articulo-proveedor').data('unidadmedida-articulo-id') || '0', 10);
    var $filaProveedorModal = null;

    if (typeof activa_eventos_consultaproveedor === 'function') {
        activa_eventos_consultaproveedor();
    }

    /**
     * Misma UM compra = UM artículo → coef 1 y campo bloqueado (evita “X100” del nombre).
     */
    function sincronizarCoefMismaUm($row) {
        var $um = $row.find('.ap-um-compra, select[name="ap_unidadmedida_compra_ids[]"]');
        var $coef = $row.find('.ap-coef-conversion, input[name="ap_coeficientes_conversion[]"]');
        if (!$um.length || !$coef.length) {
            return;
        }
        var umCompra = parseInt($um.val() || '0', 10);
        var mismaUm = umArticuloId > 0 && umCompra > 0 && umCompra === umArticuloId;
        var editable = !$um.prop('disabled');
        if (mismaUm) {
            $coef.val('1');
            $coef.prop('readonly', true);
            $coef.attr('title', 'UM compra = UM artículo: coeficiente fijo en 1');
        } else {
            if (editable) {
                $coef.prop('readonly', false);
            }
            $coef.attr('title', 'Cantidad de unidades de stock por 1 unidad de compra (solo si UM distinta)');
        }
    }

    function sincronizarCoefMismaUmTodas() {
        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            sincronizarCoefMismaUm($(this));
        });
    }

    function formatearPrecio(valor) {
        if (valor === null || valor === undefined || valor === '') {
            return '—';
        }
        var n = parseFloat(valor);
        if (isNaN(n)) {
            return '—';
        }
        var s = n.toFixed(6).replace(/\.?0+$/, '');
        return s === '' ? '0' : s;
    }

    function urlListaConsulta(listaId) {
        return carpetaBase + '/compras/listaprecio_proveedor/' + encodeURIComponent(listaId)
            + '/editar?origen=modal_consulta&vista=consulta';
    }

    function claveCatalogoFila($row) {
        var provId = parseInt($row.find('.proveedor_id').val() || '0', 10);
        var codigo = ($row.find('input[name="ap_codigos_articulo_proveedor[]"]').val() || '').trim();
        if (!provId || codigo === '') {
            return null;
        }

        return provId + '|' + codigo;
    }

    function marcarDuplicadosEnGrilla() {
        var conteo = {};
        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            var clave = claveCatalogoFila($(this));
            if (clave) {
                conteo[clave] = (conteo[clave] || 0) + 1;
            }
        });

        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            var $row = $(this);
            var clave = claveCatalogoFila($row);
            var duplicado = clave && conteo[clave] > 1;
            $row.toggleClass('table-danger', duplicado);
            var enUso = $row.data('codigoEnUso');
            $row.find('input[name="ap_codigos_articulo_proveedor[]"]').toggleClass('is-invalid', !!duplicado || !!(enUso && !enUso.heredado));
            $row.find('.codigoproveedor').toggleClass('is-invalid', duplicado && !$row.find('input[name="ap_codigos_articulo_proveedor[]"]').hasClass('is-invalid'));
        });
    }

    function filaConClaveCatalogo(clave, $exceptRow) {
        if (!clave) {
            return null;
        }

        var encontrada = null;
        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            var $row = $(this);
            if ($exceptRow && $row.is($exceptRow)) {
                return;
            }
            if (claveCatalogoFila($row) === clave) {
                encontrada = $row;
                return false;
            }
        });

        return encontrada;
    }

    function limpiarProveedorFila($row) {
        $row.find('.proveedor_id, .ap_linea_id').val('');
        $row.find('.codigoproveedor').val('');
        $row.find('.nombreproveedor').val('');
        $row.find('.ap-preferido').val('').prop('checked', false);
        $row.find('.ap-moneda-vigente, .ap-precio-vigente, .ap-vigencia-lista').val('—');
        actualizarCeldaLista($row, 0, '');
        marcarDuplicadosEnGrilla();
    }

    function avisarCodigoDuplicado(codigo, nombreProveedor) {
        alert('El código de artículo proveedor "' + (codigo || '') + '" ya está cargado para el proveedor "' + (nombreProveedor || '') + '".');
    }

    function asignarProveedorFila($row, proveedor) {
        if (!proveedor || !proveedor.id) {
            limpiarProveedorFila($row);
            return false;
        }

        $row.find('.proveedor_id').val(proveedor.id);
        $row.find('.nombreproveedor').val(proveedor.nombre || '');
        if (proveedor.codigo) {
            $row.find('.codigoproveedor').val(proveedor.codigo);
        }
        $row.find('.ap-preferido').val(proveedor.id);
        marcarDuplicadosEnGrilla();
        actualizarPrecioVigenteFila($row);
        revisarCodigosEnUso();

        return true;
    }

    function validarCodigosUnicosEnGrilla() {
        var vistos = {};
        var duplicado = null;

        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            var $row = $(this);
            var clave = claveCatalogoFila($row);
            if (!clave) {
                return;
            }
            if (vistos[clave]) {
                duplicado = {
                    $row: $row,
                    codigo: ($row.find('input[name="ap_codigos_articulo_proveedor[]"]').val() || '').trim(),
                    nombre: $row.find('.nombreproveedor').val() || ''
                };
                return false;
            }
            vistos[clave] = true;
        });

        marcarDuplicadosEnGrilla();

        return duplicado;
    }

    /* ---- Código de proveedor usado en otro artículo ---- */
    var consultaCodigos = 0;
    var editable = $('#agrega_renglon_articulo_proveedor').length > 0;

    function pintarCodigosEnUso(filas) {
        var $rows = $('#tbody-articulo-proveedor tr.item-articulo-proveedor');
        $rows.removeData('codigoEnUso').find('.ap-codigo-en-uso').remove();
        $rows.find('input[name="ap_codigos_articulo_proveedor[]"]').removeClass('border-warning');
        marcarDuplicadosEnGrilla();

        $.each(filas || [], function (_, fila) {
            var $row = $rows.eq(fila.renglon);
            var $input = $row.find('input[name="ap_codigos_articulo_proveedor[]"]');
            var texto = 'Usado en ' + $.trim(fila.sku + ' ' + fila.descripcion);
            var $aviso = $('<div class="ap-codigo-en-uso small mt-1"></div>')
                .addClass(fila.heredado ? 'text-muted' : 'text-danger')
                .attr('title', fila.mensaje);

            $row.data('codigoEnUso', fila);
            $input.addClass(fila.heredado ? 'border-warning' : 'is-invalid');
            if (fila.url) {
                $('<a target="_blank" rel="noopener" class="text-primary"></a>')
                    .attr('href', fila.url)
                    .text(texto + ' ')
                    .append('<i class="fa fa-external-link-alt"></i>')
                    .appendTo($aviso);
            } else {
                $aviso.text(texto);
            }
            if (fila.heredado) {
                $aviso.append($('<div></div>').text('Viene de la lista: no se guarda'));
            }
            $input.after($aviso);
        });
    }

    /** enEspera = true: antes de guardar, hay que tener la respuesta en el momento. */
    function revisarCodigosEnUso(enEspera) {
        if (!editable) {
            return;
        }
        var numero = ++consultaCodigos;
        var campos = $('#tbody-articulo-proveedor').find(
            'input[name="ap_linea_ids[]"], input[name="ap_proveedor_ids[]"], input[name="ap_codigos_articulo_proveedor[]"]'
        ).serialize();

        $.ajax({
            url: carpetaBase + '/stock/articulo-proveedor/codigos-en-uso',
            data: 'articulo_id=' + articuloId + '&' + campos,
            dataType: 'json',
            async: !enEspera
        }).done(function (data) {
            if (numero === consultaCodigos) {
                pintarCodigosEnUso(data && data.en_uso);
            }
        });
    }

    function filaBloqueada() {
        var $encontrada = null;
        $('#tbody-articulo-proveedor tr.item-articulo-proveedor').each(function () {
            var fila = $(this).data('codigoEnUso');
            if (fila && !fila.heredado) {
                $encontrada = $(this);
                return false;
            }
        });

        return $encontrada;
    }

    /** Lo llama crear.js antes de enviar: el alta reenvía el formulario sin pasar por los demás controles. */
    window.articuloCodigoProveedorBloqueado = function () {
        revisarCodigosEnUso(true);
        var $row = filaBloqueada();
        if (!$row) {
            return false;
        }
        if (typeof mostrarSolapaArticulo === 'function') {
            mostrarSolapaArticulo(8);
        }
        mostrarCodigoEnUso($row);

        return true;
    };

    function mostrarCodigoEnUso($row) {
        var fila = $row.data('codigoEnUso');
        var $modal = $('#modal-codigo-proveedor-en-uso');
        if (!$modal.length) {
            $modal = $(
                '<div class="modal fade" id="modal-codigo-proveedor-en-uso" tabindex="-1" role="dialog">'
                + '<div class="modal-dialog" role="document"><div class="modal-content">'
                + '<div class="modal-header"><h5 class="modal-title">C&oacute;digo de proveedor en uso</h5>'
                + '<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button></div>'
                + '<div class="modal-body"><p class="mb-0"></p></div>'
                + '<div class="modal-footer">'
                + '<a class="btn btn-primary btn-sm" target="_blank" rel="noopener"></a>'
                + '<button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Corregir ac&aacute;</button>'
                + '</div></div></div></div>'
            ).appendTo('body');
        }
        $modal.find('.modal-body p').text(fila.mensaje);
        $modal.find('.modal-footer a')
            .toggle(!!fila.url)
            .attr('href', fila.url || '#')
            .text('Abrir ' + $.trim(fila.sku + ' ' + fila.descripcion));
        $modal.off('hidden.bs.modal').on('hidden.bs.modal', function () {
            $row.find('input[name="ap_codigos_articulo_proveedor[]"]').focus();
        });
        $modal.modal('show');
    }

    function actualizarCeldaLista($row, listaId, titulo) {
        var $celda = $row.find('.ap-celda-lista');
        if (!$celda.length) {
            return;
        }
        if (listaId) {
            if (puedeConsultarLista) {
                $celda.html(
                    '<a href="' + urlListaConsulta(listaId) + '" target="_blank" rel="noopener" class="btn-accion-tabla tooltipsC ap-link-lista" title="Abrir lista: ' + titulo + '">'
                    + '<span class="badge badge-success px-1 ap-badge-lista"><i class="fa fa-list"></i></span></a>'
                );
            } else {
                $celda.html(
                    '<span class="badge badge-success px-1 tooltipsC ap-badge-lista" title="' + titulo + '"><i class="fa fa-list"></i></span>'
                );
            }
        } else {
            $celda.html(
                '<span class="badge badge-secondary px-1 tooltipsC ap-badge-lista" title="Sin lista de precios activa con este art&iacute;culo"><i class="fa fa-minus"></i></span>'
            );
        }
    }

    function actualizarPrecioVigenteFila($row) {
        var proveedorId = parseInt($row.find('.proveedor_id').val() || '0', 10);
        if (!articuloId || !proveedorId) {
            $row.find('.ap-moneda-vigente').val('—');
            $row.find('.ap-precio-vigente').val('—').attr('title', 'Sin precio en lista activa');
            $row.find('.ap-vigencia-lista').val('—');
            actualizarCeldaLista($row, 0, '');
            return;
        }

        var url = carpetaBase + '/stock/articulo/' + articuloId + '/precio-proveedor/' + proveedorId;
        $.get(url, function (data) {
            if (!data || data.error) {
                $row.find('.ap-moneda-vigente').val('—');
                $row.find('.ap-precio-vigente').val('—').attr('title', 'Sin precio en lista activa');
                $row.find('.ap-vigencia-lista').val('—');
                actualizarCeldaLista($row, 0, '');
                return;
            }

            $row.find('.ap-moneda-vigente').val(data.moneda_abreviatura || '—');
            $row.find('.ap-precio-vigente').val(formatearPrecio(data.precio)).attr(
                'title',
                data.fechavigencia ? 'Precio neto vigente al ' + data.fechavigencia : 'Precio neto vigente'
            );
            $row.find('.ap-vigencia-lista').val(data.fechavigencia || '—');

            var titulo = (data.lista_nombre || 'Lista de precios proveedor')
                + (data.fechavigencia ? ' (vig. ' + data.fechavigencia + ')' : '');
            actualizarCeldaLista($row, data.listaprecio_proveedor_id || 0, titulo);

            var $radio = $row.find('.ap-preferido');
            if ($radio.length && !$radio.val()) {
                $radio.val(proveedorId);
            }
        });
    }

    function sincronizarActivo($row) {
        var checked = $row.find('.ap-activo-check').is(':checked');
        $row.find('.ap-activo-val').val(checked ? '1' : '0');
    }

    $('#agrega_renglon_articulo_proveedor').on('click', function (event) {
        event.preventDefault();
        var tpl = document.getElementById('template-renglon-articulo-proveedor');
        var tbody = document.getElementById('tbody-articulo-proveedor');
        if (!tpl || !tbody) {
            return;
        }
        if (tpl.content) {
            tbody.appendChild(document.importNode(tpl.content, true));
        } else {
            var html = $(tpl).html();
            if (html) {
                $('#tbody-articulo-proveedor').append(html);
            }
        }
        var $nueva = $('#tbody-articulo-proveedor tr.item-articulo-proveedor').last();
        sincronizarCoefMismaUm($nueva);
        marcarDuplicadosEnGrilla();
    });

    $(document).on('click', '.eliminar_articulo_proveedor', function (event) {
        event.preventDefault();
        var $tbody = $('#tbody-articulo-proveedor');
        var $rows = $tbody.find('tr.item-articulo-proveedor');
        if ($rows.length > 1) {
            var $row = $(this).closest('tr.item-articulo-proveedor');
            if ($row.find('.ap-preferido').is(':checked')) {
                $('input[name="ap_preferido_proveedor_id"]').prop('checked', false);
            }
            $row.remove();
            marcarDuplicadosEnGrilla();
        } else {
            var $row = $(this).closest('tr.item-articulo-proveedor');
            $row.find('input[type="text"], input[type="number"]').not('.nombreproveedor').val('');
            $row.find('.proveedor_id, .ap_linea_id').val('');
            $row.find('.ap-moneda-vigente, .ap-precio-vigente, .ap-vigencia-lista').val('—');
            $row.find('.nombreproveedor').val('');
            $row.find('select').val('');
            $row.find('input[name="ap_coeficientes_conversion[]"]').val('1');
            $row.find('.ap-activo-check').prop('checked', true);
            $row.find('.ap-activo-val').val('1');
            $row.find('.ap-preferido').prop('checked', false).val('');
            actualizarCeldaLista($row, 0, '');
            marcarDuplicadosEnGrilla();
        }
    });

    $(document).on('change', '.ap-activo-check', function () {
        sincronizarActivo($(this).closest('tr.item-articulo-proveedor'));
    });

    $(document).on('change', '#tbody-articulo-proveedor .codigoproveedor', function () {
        var $row = $(this).closest('tr.item-articulo-proveedor');
        var codigo = $(this).val();
        if (!codigo) {
            limpiarProveedorFila($row);
            return;
        }
        var url = carpetaBase + '/compras/leerproveedorporcodigo/' + encodeURIComponent(codigo);
        $.get(url, function (data) {
            if (data && data.id) {
                asignarProveedorFila($row, {
                    id: data.id,
                    nombre: data.nombre || '',
                    codigo: codigo
                });
            } else {
                limpiarProveedorFila($row);
            }
        });
    });

    $(document).on('click', '#tbody-articulo-proveedor .consultaproveedor', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        $filaProveedorModal = $(this).closest('tr.item-articulo-proveedor');
        if (typeof proveedorxcodigo !== 'undefined') {
            proveedorxcodigo = $filaProveedorModal.find('.proveedor_id');
        }
        if (typeof ptrproveedor_id !== 'undefined') {
            ptrproveedor_id = $filaProveedorModal.find('.proveedor_id');
        }
        if (typeof ptrnombreproveedor !== 'undefined') {
            ptrnombreproveedor = $filaProveedorModal.find('.nombreproveedor');
        }
        $('#consultaproveedorModal').modal('show');
    });

    $(document).on('change', '#tbody-articulo-proveedor .ap-um-compra, #tbody-articulo-proveedor select[name="ap_unidadmedida_compra_ids[]"]', function () {
        sincronizarCoefMismaUm($(this).closest('tr.item-articulo-proveedor'));
    });

    $(document).on('input change', '#tbody-articulo-proveedor input[name="ap_codigos_articulo_proveedor[]"]', function () {
        marcarDuplicadosEnGrilla();
    });

    $(document).on('change', '#tbody-articulo-proveedor input[name="ap_codigos_articulo_proveedor[]"]', function () {
        revisarCodigosEnUso();
    });

    $(document).on('hidden.bs.modal', '#consultaproveedorModal', function () {
        if (!$filaProveedorModal || !$filaProveedorModal.length) {
            return;
        }

        var $row = $filaProveedorModal;
        var provId = parseInt($row.find('.proveedor_id').val() || '0', 10);
        if (!provId) {
            $filaProveedorModal = null;
            return;
        }

        $row.find('.ap-preferido').val(provId);
        marcarDuplicadosEnGrilla();
        actualizarPrecioVigenteFila($row);
        revisarCodigosEnUso();

        $filaProveedorModal = null;
    });

    $('#form-general').on('submit', function (event) {
        var duplicado = validarCodigosUnicosEnGrilla();
        if (duplicado) {
            event.preventDefault();
            avisarCodigoDuplicado(duplicado.codigo, duplicado.nombre);
            if (typeof mostrarSolapaArticulo === 'function') {
                mostrarSolapaArticulo(8);
            }
            duplicado.$row.find('input[name="ap_codigos_articulo_proveedor[]"]').focus();
            return false;
        }
    });

    marcarDuplicadosEnGrilla();
    sincronizarCoefMismaUmTodas();
    revisarCodigosEnUso();

    // Enlace «Usado en…» desde otro artículo: abre directo en esta solapa.
    if (/[?&]solapa=proveedores(&|$)/.test(window.location.search) && typeof mostrarSolapaArticulo === 'function') {
        mostrarSolapaArticulo(8);
    }
});
