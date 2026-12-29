{{-- Botón con confirmación. Requiere: id, boton, titulo, texto, accion. Opcional: metodo, motivo, etiqueta. --}}
<button type="button" class="btn btn-secondary mr-2 mb-2" onclick="document.getElementById('{{ $id }}').showModal()" @isset($etiqueta) aria-label="{{ $etiqueta }}" @endisset>{{ $boton }}</button>
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-titulo" aria-describedby="{{ $id }}-texto" style="max-width: 32rem;">
    <h2 class="h5" id="{{ $id }}-titulo">{{ $titulo }}</h2>
    <p id="{{ $id }}-texto">{{ $texto }}</p>
    <form method="POST" action="{{ $accion }}" id="{{ $id }}-form" onsubmit="if (this.enviado) return false; this.enviado = true;">
        @csrf
        @method($metodo ?? 'POST')
        @if ($motivo ?? false)
            <div class="form-group">
                <label for="{{ $id }}-motivo">Motivo (obligatorio)</label>
                <input class="form-control" id="{{ $id }}-motivo" name="motivo" maxlength="255" required autocomplete="off">
            </div>
        @endif
    </form>
    <div class="d-flex justify-content-end">
        <form method="dialog" class="mr-2"><button class="btn btn-secondary" autofocus>Cancelar</button></form>
        <button type="submit" class="btn btn-danger" form="{{ $id }}-form">{{ $boton }}</button>
    </div>
</dialog>
