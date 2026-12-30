(function () {
    var root = document.getElementById('articulo-waitry-root');
    var boton = document.getElementById('btn-articulo-waitry');
    var wrap = document.getElementById('wrap-articulo-waitry');
    var sku = document.getElementById('sku');
    if (!root || !boton || !sku) {
        return;
    }

    var patron = new RegExp(root.getAttribute('data-patron') || '^$');

    function skuVisible() {
        var valor = String(sku.value || '').trim().toUpperCase();
        var visible = patron.test(valor);
        if (wrap) {
            wrap.style.display = visible ? '' : 'none';
        }
        boton.style.display = visible ? '' : 'none';
    }

    sku.addEventListener('input', skuVisible);
    skuVisible();

    function marca(idCheckbox, idHidden) {
        var checkbox = document.getElementById(idCheckbox);
        var hidden = document.getElementById(idHidden);
        if (!checkbox || !hidden) {
            return;
        }
        checkbox.checked = hidden.value === '1';
        hidden.value = checkbox.checked ? '1' : '0';
        checkbox.addEventListener('change', function () {
            hidden.value = checkbox.checked ? '1' : '0';
        });
    }

    marca('articulo-waitry-preparar', 'waitry_preparar');

    boton.addEventListener('click', function () {
        if (window.jQuery) {
            window.jQuery('#modal-articulo-waitry').modal('show');
        }
    });

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) {
            return meta.getAttribute('content');
        }
        var input = document.querySelector('#form-general input[name="_token"]');
        return input ? input.value : '';
    }

    function cuerpo() {
        return JSON.stringify({
            waitry_preparar: document.getElementById('articulo-waitry-preparar').checked ? 1 : 0
        });
    }

    function pintar(panel) {
        if (!panel || !panel.salas) {
            return;
        }
        var tbody = document.getElementById('articulo-waitry-salas');
        if (!tbody) {
            return;
        }
        panel.salas.forEach(function (sala) {
            var fila = tbody.querySelector('tr[data-empresa-id="' + sala.empresa_id + '"]');
            if (!fila) {
                return;
            }
            var celda = fila.querySelector('.articulo-waitry-estado');
            if (celda) {
                celda.textContent = sala.estado || '';
            }
        });
        var preparar = document.getElementById('articulo-waitry-preparar');
        var hidden = document.getElementById('waitry_preparar');
        if (panel.marcas && preparar && hidden) {
            preparar.checked = !!panel.marcas.preparar;
            hidden.value = preparar.checked ? '1' : '0';
        }
    }

    function aviso(texto, ok) {
        var box = document.getElementById('articulo-waitry-resultado');
        if (!box) {
            return;
        }
        box.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-warning', 'alert-info');
        box.classList.add(ok ? 'alert-success' : 'alert-danger');
        box.textContent = texto || '';
    }

    var enviando = false;

    function setEnviando(activo) {
        enviando = activo;
        ['btn-articulo-waitry-alta', 'btn-articulo-waitry-baja', 'btn-articulo-waitry-marcas'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn && root.getAttribute('data-puede-enviar') === '1') {
                btn.disabled = activo;
            }
        });
    }

    function post(url, confirmar) {
        if (!url) {
            aviso('No hay artículo guardado para enviar a Waitry.', false);
            return;
        }
        if (enviando) {
            return;
        }
        if (confirmar && !window.confirm('Suspende el producto en Waitry hasta 2040 en Avellaneda, Kandiko y Rebisco. No borra el artículo.')) {
            return;
        }
        setEnviando(true);
        aviso('Enviando a Waitry. Puede tardar unos segundos…', true);
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token()
            },
            body: cuerpo()
        }).then(function (response) {
            return response.text().then(function (texto) {
                var data = {};
                try {
                    data = texto ? JSON.parse(texto) : {};
                } catch (e) {
                    data = { ok: false, mensaje: 'El servidor no devolvió una respuesta válida.' };
                }
                return { okHttp: response.ok, data: data };
            });
        }).then(function (resultado) {
            var data = resultado.data || {};
            if (data.panel) {
                pintar(data.panel);
            }
            aviso(data.mensaje || (resultado.okHttp ? 'Listo.' : 'No se pudo completar.'), !!data.ok);
        }).catch(function () {
            aviso('No se pudo comunicar con el servidor.', false);
        }).finally(function () {
            setEnviando(false);
        });
    }

    var alta = document.getElementById('btn-articulo-waitry-alta');
    var baja = document.getElementById('btn-articulo-waitry-baja');
    var marcasBtn = document.getElementById('btn-articulo-waitry-marcas');
    if (alta) {
        alta.addEventListener('click', function () {
            post(root.getAttribute('data-url-alta'), false);
        });
    }
    if (baja) {
        baja.addEventListener('click', function () {
            post(root.getAttribute('data-url-baja'), true);
        });
    }
    if (marcasBtn) {
        marcasBtn.addEventListener('click', function () {
            post(root.getAttribute('data-url-marcas'), false);
        });
    }
})();
