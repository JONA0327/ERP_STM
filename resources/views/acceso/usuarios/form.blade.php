<x-layouts.dashboard seccion="usuarios">
    <div class="container-fluid">
        <x-auth.errors />

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">{{ $usuario->exists ? 'Editar usuario' : 'Nuevo usuario' }}</h2></div>
            <div class="card-body">
                @unless ($usuario->exists)
                    <p>Se generará una contraseña temporal para entregarla en persona. Dura 72 horas y habrá que cambiarla al entrar.</p>
                @endunless

                <form method="POST" action="{{ $usuario->exists ? route('administracion.usuarios.actualizar', $usuario) : route('administracion.usuarios.guardar') }}">
                    @csrf
                    @if ($usuario->exists)
                        @method('PUT')
                    @endif

                    <div class="form-group">
                        <label for="name">Nombre (obligatorio)</label>
                        <input class="form-control" id="name" name="name" maxlength="255" required autocomplete="off" value="{{ is_string($valor = old('name', $usuario->name)) ? $valor : '' }}">
                    </div>
                    <div class="form-group">
                        <label for="email">Correo (obligatorio)</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="255" required autocomplete="off" spellcheck="false" value="{{ is_string($valor = old('email', $usuario->email)) ? $valor : '' }}">
                    </div>

                    <button type="submit" class="btn btn-primary">{{ $usuario->exists ? 'Guardar' : 'Crear cuenta' }}</button>
                    <a class="btn btn-link" href="{{ $usuario->exists ? route('administracion.usuarios.mostrar', $usuario) : route('administracion.usuarios') }}">Cancelar</a>
                </form>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
