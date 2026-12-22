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
    });
})();
