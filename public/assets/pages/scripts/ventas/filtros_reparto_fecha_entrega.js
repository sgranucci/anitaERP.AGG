/**
 * Filtro externo de repartos (lista/rango) + modal standard de consulta.
 * Usado por index de pedidos, remitos y factura (partial filtros_reparto_fecha_entrega / barra del listado).
 */
(function ($) {
    'use strict';

    var NS = '.frfe';
    var campoActivo = false;

    function $campo() {
        return $('#filtro_reparto');
    }

    function $nombre() {
        return $('#filtro_reparto_nombre');
    }

    function normalizarCodigo(valor) {
        return String(valor || '').trim();
    }

    function esF1(e) {
        return !!(e && (e.key === 'F1' || e.code === 'F1' || e.keyCode === 112 || e.which === 112));
    }

    function esEnter(e) {
        return !!(e && (e.key === 'Enter' || e.which === 13 || e.keyCode === 13));
    }

    function modalAbierto() {
        var m = document.getElementById('consultatransporteModal');
        return !!(m && (m.classList.contains('show') || m.classList.contains('in')));
    }

    function parseLista(valor) {
        return String(valor || '')
            .split(/[,;]/)
            .map(function (p) {
                return normalizarCodigo(p);
            })
            .filter(function (p) {
                return p !== '';
            });
    }

    function actualizarNombreDesdeValor() {
        var codigo = normalizarCodigo($campo().val());
        var $n = $nombre();
        if (!$n.length) {
            return;
        }

        if (codigo === '') {
            $n.val('');
            return;
        }

        if (codigo.indexOf(',') >= 0 || codigo.indexOf(';') >= 0) {
            var cant = parseLista(codigo).length;
            $n.val(cant > 0 ? ('Lista de repartos (' + cant + ')') : 'Lista de repartos');
            return;
        }

        if (codigo.indexOf('/') >= 0) {
            var partes = codigo.split('/');
            var desde = normalizarCodigo(partes[0]);
            var hasta = normalizarCodigo(partes[1] || '');
            if (desde !== '' && hasta !== '') {
                $n.val('Rango ' + desde + ' al ' + hasta);
                return;
            }
            if (desde !== '') {
                codigo = desde;
            } else {
                $n.val('');
                return;
            }
        }

        $.get(carpetaBase + '/ventas/leertransporte/' + encodeURIComponent(codigo), function (data) {
            if (data && data.id) {
                $campo().val(data.codigo || codigo);
                $n.val(data.nombre || '');
            } else {
                $n.val('');
            }
        }).fail(function () {
            $n.val('');
        });
    }

    function buscarTransportesModal(consulta) {
        $.ajax({
            url: carpetaBase + '/ventas/transporte/consultatransporte',
            type: 'POST',
            dataType: 'HTML',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            },
            data: { consulta: consulta },
        })
            .done(function (respuesta) {
                $('#datostransporte').html(String(respuesta || '').replace(/\\/g, ''));
            })
            .fail(function () {
                $('#datostransporte').html('<tr><td colspan="8">Error al consultar repartos</td></tr>');
            });
    }

    function abrirModal() {
        campoActivo = true;
        $('#consultatransporteModal').modal('show');
    }

    function aplicarDesdeModal(codigo, nombre) {
        codigo = normalizarCodigo(codigo);
        if (codigo === '') {
            return;
        }

        var actual = normalizarCodigo($campo().val());
        if (actual === '') {
            $campo().val(codigo);
            $nombre().val(nombre || '');
            return;
        }

        if (actual.indexOf('/') >= 0) {
            $campo().val(codigo);
            $nombre().val(nombre || '');
            return;
        }

        var lista = parseLista(actual);
        var yaEsta = lista.some(function (c) {
            return String(c) === String(codigo);
        });
        if (!yaEsta) {
            lista.push(codigo);
            $campo().val(lista.join(','));
        }

        if (lista.length === 1) {
            $nombre().val(nombre || '');
        } else {
            $nombre().val('Lista de repartos (' + lista.length + ')');
        }
    }

    function elegirPrimeraFilaModal() {
        var $btn = $('#datostransporte .eligeconsultatransporte').first();
        if (!$btn.length) {
            return false;
        }
        $btn.trigger('click');
        return true;
    }

    function onF1Capture(e) {
        if (!esF1(e)) {
            return;
        }
        var target = e.target;
        if (!target || target.id !== 'filtro_reparto') {
            return;
        }
        if (target.readOnly || target.disabled) {
            return;
        }
        if (modalAbierto()) {
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        abrirModal();
    }

    function activar() {
        if (!$campo().length) {
            return;
        }

        actualizarNombreDesdeValor();

        $(document)
            .off('click' + NS, '.listado-reparto-campo .consultareparto')
            .on('click' + NS, '.listado-reparto-campo .consultareparto', function (e) {
                e.preventDefault();
                abrirModal();
            });

        $(document)
            .off('change' + NS + ' blur' + NS, '#filtro_reparto')
            .on('change' + NS + ' blur' + NS, '#filtro_reparto', function () {
                if (modalAbierto()) {
                    return;
                }
                actualizarNombreDesdeValor();
            });

        // Enter aplica el filtro (submit del form del listado).
        $(document)
            .off('keydown' + NS, '#filtro_reparto')
            .on('keydown' + NS, '#filtro_reparto', function (e) {
                if (!esEnter(e) || modalAbierto()) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                actualizarNombreDesdeValor();
                var $form = $(this).closest('form');
                if ($form.length) {
                    $form.trigger('submit');
                }
                return false;
            });

        $('#consultatransporteModal')
            .off('shown.bs.modal' + NS)
            .on('shown.bs.modal' + NS, function () {
                if (!campoActivo) {
                    return;
                }
                var valor = normalizarCodigo($campo().val());
                // En lista/rango no prellenar el buscador del modal con toda la expresión.
                if (valor.indexOf(',') >= 0 || valor.indexOf(';') >= 0 || valor.indexOf('/') >= 0) {
                    valor = '';
                }
                $('#consultatransporte').val(valor);
                buscarTransportesModal(valor);
                var $buscar = $(this).find('#consultatransporte');
                setTimeout(function () {
                    $buscar.trigger('focus');
                    var el = $buscar.get(0);
                    if (el && typeof el.select === 'function') {
                        el.select();
                    }
                }, 0);
            });

        $('#consultatransporteModal')
            .off('hidden.bs.modal' + NS)
            .on('hidden.bs.modal' + NS, function () {
                campoActivo = false;
            });

        $('#consultatransporteModal')
            .off('submit' + NS, 'form')
            .on('submit' + NS, 'form', function (e) {
                if (!campoActivo) {
                    return;
                }
                e.preventDefault();
            });

        $(document)
            .off('keydown' + NS, '#consultatransporte')
            .on('keydown' + NS, '#consultatransporte', function (e) {
                if (!campoActivo || !esEnter(e)) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                if (!elegirPrimeraFilaModal()) {
                    buscarTransportesModal(normalizarCodigo($(this).val()));
                }
                return false;
            });

        $(document)
            .off('keyup' + NS, '#consultatransporte')
            .on('keyup' + NS, '#consultatransporte', function (e) {
                if (!campoActivo || esEnter(e)) {
                    return;
                }
                buscarTransportesModal(normalizarCodigo($(this).val()));
            });

        $(document)
            .off('click' + NS, '.eligeconsultatransporte')
            .on('click' + NS, '.eligeconsultatransporte', function (e) {
                if (!campoActivo) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                var $tr = $(this).closest('tr');
                var codigo = normalizarCodigo($tr.find('.codigo').first().text());
                var nombre = normalizarCodigo($tr.find('.nombre').first().text());
                aplicarDesdeModal(codigo, nombre);
                $('#consultatransporteModal').modal('hide');
            });

        document.removeEventListener('keydown', onF1Capture, true);
        document.addEventListener('keydown', onF1Capture, true);
    }

    $(activar);
})(jQuery);
