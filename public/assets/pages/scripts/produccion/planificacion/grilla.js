(function () {
    function editables(form) {
        return Array.prototype.filter.call(form.querySelectorAll('input.pp-num'), function (campo) {
            return !campo.disabled && !campo.readOnly;
        });
    }

    document.querySelectorAll('form[data-pp-grilla]').forEach(function (form) {
        form.addEventListener('keydown', function (evento) {
            if (evento.key !== 'Enter') {
                return;
            }
            var actual = evento.target;
            if (!actual.classList || !actual.classList.contains('pp-num')) {
                return;
            }
            evento.preventDefault();
            evento.stopImmediatePropagation();
            var col = actual.getAttribute('data-col');
            var campos = editables(form).filter(function (campo) {
                return campo.getAttribute('data-col') === col;
            });
            var indice = campos.indexOf(actual);
            var siguiente = campos[indice + 1];
            if (!siguiente) {
                var todas = [];
                editables(form).forEach(function (campo) {
                    var c = campo.getAttribute('data-col');
                    if (todas.indexOf(c) === -1) {
                        todas.push(c);
                    }
                });
                var pos = todas.indexOf(col);
                var prox = todas[pos + 1];
                if (prox) {
                    siguiente = editables(form).filter(function (campo) {
                        return campo.getAttribute('data-col') === prox;
                    })[0];
                }
            }
            if (siguiente) {
                siguiente.focus();
                siguiente.select();
            }
        });
        function campoGrilla(el) {
            return el && el.classList && el.classList.contains('pp-num') && !el.disabled && !el.readOnly;
        }
        function irA(campo) {
            campo.focus();
            campo.select();
            var celda = campo.closest('td') || campo;
            if (celda.scrollIntoView) {
                celda.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        }
        function seleccionCompleta(campo) {
            return campo.selectionStart === 0 && campo.selectionEnd === campo.value.length;
        }
        function flechaSaleDelTexto(campo, tecla) {
            if (campo.value === '' || seleccionCompleta(campo)) {
                return true;
            }
            if (tecla === 'ArrowLeft') {
                return campo.selectionStart === 0 && campo.selectionEnd === 0;
            }
            if (tecla === 'ArrowRight') {
                return campo.selectionStart === campo.value.length && campo.selectionEnd === campo.value.length;
            }
            return true;
        }
        function camposDeCelda(td) {
            if (!td) {
                return [];
            }
            return Array.prototype.filter.call(td.querySelectorAll('input.pp-num'), campoGrilla);
        }
        // Celda compartida: el número está en la primera fila del grupo; las de abajo están vacías.
        function inicioUnido(celda) {
            if (!celda || !celda.matches('td.pp-unido-medio, td.pp-unido-fin')) {
                return celda;
            }
            var indice = Array.prototype.indexOf.call(celda.parentElement.children, celda);
            var fila = celda.parentElement.previousElementSibling;
            while (fila) {
                var arriba = fila.children[indice];
                if (arriba && arriba.classList.contains('pp-unido-inicio')) {
                    return arriba;
                }
                fila = fila.previousElementSibling;
            }
            return celda;
        }
        // Celda desde la que se entró al número compartido, para salir por esa misma fila.
        var celdaDeEntrada = null;
        form.addEventListener('focusout', function () {
            celdaDeEntrada = null;
        });
        function irDesdeCelda(campo, celda) {
            irA(campo);
            celdaDeEntrada = celda;
        }
        function vecinoHorizontal(campo, haciaDerecha) {
            var td = campo.closest('td');
            if (!td) {
                return null;
            }
            var mismos = camposDeCelda(td);
            var pos = mismos.indexOf(campo);
            if (haciaDerecha && pos > -1 && pos < mismos.length - 1) {
                return { campo: mismos[pos + 1], celda: td };
            }
            if (!haciaDerecha && pos > 0) {
                return { campo: mismos[pos - 1], celda: td };
            }
            td = celdaDeEntrada || td;
            var celda = haciaDerecha ? td.nextElementSibling : td.previousElementSibling;
            while (celda) {
                var lista = camposDeCelda(inicioUnido(celda));
                if (lista.length) {
                    return { campo: haciaDerecha ? lista[0] : lista[lista.length - 1], celda: celda };
                }
                celda = haciaDerecha ? celda.nextElementSibling : celda.previousElementSibling;
            }
            return null;
        }
        function vecinoVertical(campo, haciaAbajo) {
            var td = campo.closest('td');
            var tr = campo.closest('tr');
            var table = campo.closest('table');
            if (!td || !tr || !table) {
                return null;
            }
            var col = td.cellIndex;
            var fila = haciaAbajo ? tr.nextElementSibling : tr.previousElementSibling;
            while (fila) {
                if (fila.parentElement === tr.parentElement || table.contains(fila)) {
                    var destino = fila.children[col];
                    var lista = camposDeCelda(destino);
                    if (lista.length) {
                        var mismo = lista.filter(function (otro) {
                            return otro.getAttribute('data-col') === campo.getAttribute('data-col');
                        })[0];
                        return mismo || lista[0];
                    }
                }
                fila = haciaAbajo ? fila.nextElementSibling : fila.previousElementSibling;
            }
            return null;
        }
        form.addEventListener('keydown', function (evento) {
            var tecla = evento.key;
            if (tecla !== 'ArrowLeft' && tecla !== 'ArrowRight' && tecla !== 'ArrowUp' && tecla !== 'ArrowDown') {
                return;
            }
            var actual = evento.target;
            if (!campoGrilla(actual)) {
                return;
            }
            if ((tecla === 'ArrowLeft' || tecla === 'ArrowRight') && !flechaSaleDelTexto(actual, tecla)) {
                return;
            }
            evento.preventDefault();
            if (tecla === 'ArrowLeft' || tecla === 'ArrowRight') {
                var vecino = vecinoHorizontal(actual, tecla === 'ArrowRight');
                if (vecino) {
                    irDesdeCelda(vecino.campo, vecino.celda);
                }
                return;
            }
            var destino = vecinoVertical(actual, tecla === 'ArrowDown');
            if (destino) {
                irA(destino);
            }
        });
        function estirarUnidos() {
            form.querySelectorAll('td.pp-unido-inicio[data-alto]').forEach(function (celda) {
                var alto = parseInt(celda.getAttribute('data-alto') || '1', 10);
                var campo = celda.querySelector('input.pp-num, .pp-unido-texto');
                if (!campo || alto < 2) {
                    return;
                }
                var fila = celda.parentElement;
                var indice = Array.prototype.indexOf.call(fila.children, celda);
                var suma = 0;
                var actual = fila;
                for (var i = 0; i < alto && actual; i++) {
                    suma += actual.getBoundingClientRect().height;
                    actual = actual.nextElementSibling;
                }
                var altoPx = Math.max(suma - 1, celda.getBoundingClientRect().height);
                campo.style.height = altoPx + 'px';
                campo.style.lineHeight = altoPx + 'px';
            });
        }
        function fijarCabecera() {
            var table = form.querySelector('table.pp-org');
            if (!table) {
                return;
            }
            var filas = table.querySelectorAll('thead tr');
            if (filas.length < 3) {
                return;
            }
            var alto1 = filas[0].getBoundingClientRect().height;
            var alto3 = filas[2].getBoundingClientRect().height;
            var altoThead = table.querySelector('thead').getBoundingClientRect().height;
            table.style.setProperty('--pp-h1', alto1 + 'px');
            table.style.setProperty('--pp-h2', Math.max(alto1, altoThead - alto3) + 'px');
        }
        estirarUnidos();
        fijarCabecera();
        window.addEventListener('resize', function () {
            estirarUnidos();
            fijarCabecera();
        });
        window.addEventListener('load', fijarCabecera);
        form.addEventListener('click', function (evento) {
            var celda = evento.target.closest('td.pp-unido-medio, td.pp-unido-fin');
            if (!celda || !form.contains(celda)) {
                return;
            }
            var campo = camposDeCelda(inicioUnido(celda))[0];
            if (campo) {
                irDesdeCelda(campo, celda);
            }
        });
        form.addEventListener('dblclick', function (evento) {
            var campo = evento.target;
            var url = campo && campo.getAttribute ? campo.getAttribute('data-calculo') : null;
            if (url) {
                window.location.href = url;
            }
        });
    });
})();
