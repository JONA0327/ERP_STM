<x-layouts.dashboard seccion="roles">
    <div class="container-fluid">
        <x-auth.errors />

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">{{ $rol->exists ? 'Editar rol' : 'Nuevo rol' }}</h2></div>
            <div class="card-body">
                <form method="POST" action="{{ $rol->exists ? route('administracion.roles.actualizar', $rol) : route('administracion.roles.guardar') }}">
                    @csrf
                    @if ($rol->exists)
                        @method('PUT')
                    @endif

                    <div class="form-group">
                        <label for="nombre">Nombre (obligatorio)</label>
                        <input class="form-control" id="nombre" name="nombre" maxlength="100" required value="{{ is_string($valor = old('nombre', $rol->nombre)) ? $valor : '' }}">
                    </div>
                    <div class="form-group">
                        <label for="descripcion">Descripción</label>
                        <input class="form-control" id="descripcion" name="descripcion" maxlength="255" value="{{ is_string($valor = old('descripcion', $rol->descripcion)) ? $valor : '' }}">
                    </div>

                    <button type="submit" class="btn btn-primary">Guardar</button>
                    <a class="btn btn-link" href="{{ $rol->exists ? route('administracion.roles.mostrar', $rol) : route('administracion.roles') }}">Cancelar</a>
                </form>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
