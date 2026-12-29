{{--
    Único diseño de ventana de confirmación. Es un componente (<x-dialogo>) para que no herede variables de la página.
    boton: texto del disparador. accion: URL a enviar; campos: datos ocultos que la acompañan. form: id de un formulario que debe confirmarse al enviarse.
    peligro: false si no es destructiva.
--}}
@props(['id', 'titulo', 'confirmar', 'texto' => '', 'boton' => null, 'etiqueta' => null, 'accion' => null,
    'metodo' => 'POST', 'motivo' => false, 'form' => null, 'peligro' => true, 'campos' => [], 'clase' => 'btn btn-secondary mr-2 mb-2'])
@if ($boton)
    <button type="button" class="{{ $clase }}" onclick="document.getElementById('{{ $id }}').showModal()" @if ($etiqueta) aria-label="{{ $etiqueta }}" @endif>{{ $boton }}</button>
@endif
<dialog class="ventana" id="{{ $id }}" aria-labelledby="{{ $id }}-titulo" aria-describedby="{{ $id }}-texto">
    <h2 class="h5" id="{{ $id }}-titulo">{{ $titulo }}</h2>
    <p id="{{ $id }}-texto">{{ $texto }}</p>
    @if ($accion)
        <form method="POST" action="{{ $accion }}" id="{{ $id }}-form" onsubmit="if (this.enviado) return false; this.enviado = true;">
            @csrf
            @method($metodo)
            @foreach ($campos as $nombre => $valor)
                <input type="hidden" name="{{ $nombre }}" value="{{ $valor }}">
            @endforeach
            @if ($motivo)
                <div class="form-group mb-0">
                    <label for="{{ $id }}-motivo">Motivo (obligatorio)</label>
                    <input class="form-control" id="{{ $id }}-motivo" name="motivo" maxlength="255" required autocomplete="off">
                </div>
            @endif
        </form>
    @endif
    <div class="ventana-acciones">
        <form method="dialog"><button class="btn btn-light border" autofocus>Cancelar</button></form>
        <button class="btn btn-{{ $peligro ? 'danger' : 'primary' }}" data-confirmar
            @if ($accion) type="submit" form="{{ $id }}-form" @else type="button" @endif>{{ $confirmar }}</button>
    </div>
</dialog>
@if ($form)
    <script>
        (function () {
            var formulario = document.getElementById('{{ $form }}'), ventana = document.getElementById('{{ $id }}'), aceptado = false;
            formulario.addEventListener('submit', function (evento) {
                if (!aceptado) { evento.preventDefault(); ventana.showModal(); }
            });
            ventana.querySelector('[data-confirmar]').addEventListener('click', function () {
                if (aceptado) return;
                aceptado = true;
                formulario.requestSubmit();
            });
        })();
    </script>
@endif
