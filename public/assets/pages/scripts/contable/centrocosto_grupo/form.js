(function () {
    function tbody() {
        return document.getElementById('tbody-centros-grupo');
    }

    function actualizarVacio() {
        var vacio = document.getElementById('centros-grupo-vacio');
        var body = tbody();
        if (!vacio || !body) {
            return;
        }
        vacio.classList.toggle('d-none', body.querySelectorAll('.fila-centro-grupo').length > 0);
    }

    function sincronizarKeep($fila) {
        $fila.find('.centrocosto_codigo_keep').val($fila.find('.codigocentrocosto').val() || '');
        $fila.find('.centrocosto_nombre_keep').val($fila.find('.descripcioncentrocosto').val() || '');
    }

    function agregarFila() {
        var tpl = document.getElementById('template-centro-grupo');
        var body = tbody();
        if (!tpl || !body) {
            return;
        }
        body.appendChild(tpl.content.cloneNode(true));
        actualizarVacio();
        var $ultima = $('#tbody-centros-grupo .fila-centro-grupo').last();
        $ultima.find('.codigocentrocosto').trigger('focus');
        if (typeof window.activa_eventos_consultacentrocosto === 'function') {
            window.activa_eventos_consultacentrocosto();
        }
    }

    $(function () {
        if (typeof window.activa_eventos_consultacentrocosto === 'function') {
            window.activa_eventos_consultacentrocosto();
        }

        $('#btn-agregar-centro-grupo').on('click', function () {
            agregarFila();
        });

        $(document).on('click', '.quitar-centro-grupo', function () {
            $(this).closest('.fila-centro-grupo').remove();
            actualizarVacio();
        });

        $(document).on('change', '#tbody-centros-grupo .centrocosto_id', function () {
            var $fila = $(this).closest('.fila-centro-grupo');
            var id = parseInt($(this).val(), 10) || 0;
            if (id > 0) {
                var repetido = 0;
                $('#tbody-centros-grupo .centrocosto_id').each(function () {
                    if ((parseInt($(this).val(), 10) || 0) === id) {
                        repetido++;
                    }
                });
                if (repetido > 1) {
                    $(this).val('');
                    $fila.find('.codigocentrocosto').val('');
                    $fila.find('.descripcioncentrocosto').val('');
                    $fila.find('.centrocosto_codigo_keep, .centrocosto_nombre_keep').val('');
                    alert('Ese centro de costo ya está en la lista.');
                    return;
                }
            }
            sincronizarKeep($fila);
        });

        $('#form-general').on('submit', function () {
            $('#tbody-centros-grupo .fila-centro-grupo').each(function () {
                var $fila = $(this);
                var id = parseInt($fila.find('.centrocosto_id').val(), 10) || 0;
                if (id <= 0) {
                    $fila.remove();
                } else {
                    sincronizarKeep($fila);
                }
            });
            actualizarVacio();
            return true;
        });
    });
})();
