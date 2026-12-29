// Ayudas de la matriz de permisos. El servidor vuelve a validar dependencias y antiescalada.
(function () {
    var form = document.getElementById('matriz');
    var casillas = Array.from(form.querySelectorAll('input[name="permisos[]"]'));
    var porClave = new Map(casillas.map(function (casilla) { return [casilla.value, casilla]; }));
    var grupos = Array.from(form.querySelectorAll('.matriz-grupo'));
    var buscar = document.getElementById('buscar-permiso');
    var enviando = false;

    function depende(casilla) {
        return casilla.dataset.depende ? casilla.dataset.depende.split(' ') : [];
    }

    // Marcar arrastra lo que necesita; desmarcar quita lo que dependía.
    function marcar(casilla, valor) {
        if (casilla.disabled) return;
        casilla.checked = valor;
        if (valor) {
            depende(casilla).forEach(function (clave) {
                var necesaria = porClave.get(clave);
                if (necesaria && !necesaria.checked) marcar(necesaria, true);
            });
        } else {
            casillas.forEach(function (otra) {
                if (otra.checked && depende(otra).indexOf(casilla.value) !== -1) marcar(otra, false);
            });
        }
    }

    function actualizar() {
        grupos.forEach(function (grupo) {
            var propias = casillas.filter(function (c) { return grupo.contains(c) && !c.disabled; });
            var marcadas = propias.filter(function (c) { return c.checked; }).length;
            var todo = grupo.querySelector('[data-todo-el-modulo]');
            todo.disabled = propias.length === 0;
            todo.checked = marcadas > 0 && marcadas === propias.length;
            todo.indeterminate = marcadas > 0 && marcadas < propias.length;
        });

        var cambios = casillas.filter(function (c) { return c.checked !== c.defaultChecked; }).length;
        document.getElementById('cambios').textContent = cambios === 0 ? '' : cambios + (cambios === 1 ? ' cambio sin guardar.' : ' cambios sin guardar.');

        return cambios;
    }

    form.addEventListener('change', function (evento) {
        var objetivo = evento.target;
        if (objetivo.hasAttribute('data-todo-el-modulo')) {
            var grupo = objetivo.closest('.matriz-grupo');
            var valor = objetivo.checked;
            casillas.forEach(function (c) { if (grupo.contains(c)) marcar(c, valor); });
        } else {
            marcar(objetivo, objetivo.checked);
        }
        actualizar();
    });

    // Ignora acentos para que "auditoria" encuentre "Auditoría".
    function plano(texto) {
        return texto.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    }

    buscar.addEventListener('input', function () {
        var termino = plano(buscar.value.trim());
        var total = 0;
        grupos.forEach(function (grupo) {
            var visibles = 0;
            grupo.querySelectorAll('tr[data-texto]').forEach(function (fila) {
                fila.hidden = plano(fila.dataset.texto).indexOf(termino) === -1;
                if (!fila.hidden) visibles++;
            });
            grupo.hidden = visibles === 0;
            // Al borrar la búsqueda, cada módulo vuelve a como estaba.
            if (termino) {
                if (!grupo.dataset.antes) grupo.dataset.antes = grupo.open ? 'abierto' : 'cerrado';
                if (visibles) grupo.open = true;
            } else if (grupo.dataset.antes) {
                grupo.open = grupo.dataset.antes === 'abierto';
                delete grupo.dataset.antes;
            }
            total += visibles;
        });
        document.getElementById('sin-resultados').textContent = total === 0 ? 'Ningún permiso coincide con la búsqueda.' : '';
    });

    var ventana = document.getElementById('confirmar-quitar');
    var aceptado = false;

    ventana.querySelector('[data-confirmar]').addEventListener('click', function () {
        if (aceptado) return;
        aceptado = true;
        form.requestSubmit();
    });

    form.addEventListener('submit', function (evento) {
        var quitados = casillas.filter(function (c) { return c.defaultChecked && !c.checked; }).length;
        if (quitados && !aceptado) {
            evento.preventDefault();
            document.getElementById('confirmar-quitar-texto').textContent = 'Vas a quitar ' + quitados + (quitados === 1 ? ' permiso' : ' permisos') + ' ' + (form.dataset.sujeto || 'a este rol') + '.';
            ventana.showModal();
            return;
        }
        enviando = true;
    });
    window.addEventListener('beforeunload', function (evento) {
        if (!enviando && actualizar() > 0) {
            evento.preventDefault();
            evento.returnValue = '';
        }
    });

    actualizar();
})();
