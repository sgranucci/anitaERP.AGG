/**
 * Espejo de valor panel/toolbar para filtros remito interno.
 * Día: si solo se carga Desde, se replica en Hasta al aplicar.
 */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var form = document.getElementById('form-filtros-ri');
        if (!form) return;

        var desde = document.getElementById('filtro_fecha_desde');
        var hasta = document.getElementById('filtro_fecha_hasta');

        function completarHastaSiFalta() {
            if (desde && hasta && desde.value && !hasta.value) {
                hasta.value = desde.value;
            }
        }

        if (desde) {
            desde.addEventListener('change', function () {
                if (hasta && !hasta.value) {
                    hasta.value = desde.value;
                }
            });
        }

        form.addEventListener('submit', function () {
            completarHastaSiFalta();
            var panel = document.getElementById('filtro_valor_panel');
            var top = document.getElementById('filtro_valor');
            if (panel && top && panel.offsetParent !== null) {
                top.value = panel.value;
            }
        });
    });
})();
