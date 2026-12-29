<x-layouts.dashboard seccion="roles">
    <div class="container-fluid">
        <x-auth.errors />

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0">Permisos de {{ $rol->nombre }}</h2>
                <a href="{{ route('administracion.roles.mostrar', $rol) }}">Volver al rol</a>
            </div>
            <div class="card-body">
                <p>Marcar una casilla marca también las que necesita. Las casillas bloqueadas son permisos que no puedes conceder.</p>

                <div class="form-group" role="search">
                    <label for="buscar-permiso">Buscar módulo o permiso</label>
                    <input type="search" class="form-control" id="buscar-permiso" autocomplete="off">
                </div>

                <form method="POST" action="{{ route('administracion.roles.permisos.guardar', $rol) }}" id="matriz">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="version" value="{{ $rol->version }}">

                    <x-matriz :modulos="$modulos" :marcados="$concedidos" :bloqueados="$bloqueados" />

                    <p id="sin-resultados" role="status"></p>
                    <p id="cambios" role="status"></p>
                    {{-- Último campo: si PHP trunca el envío (max_input_vars), falta y no se revoca nada. --}}
                    <input type="hidden" name="completo" value="1">
                    <button type="submit" class="btn btn-primary">Guardar permisos</button>
                </form>
            </div>
        </div>
    </div>

    <x-dialogo id="confirmar-quitar"
        confirmar="Guardar permisos"
        titulo="¿Quitar permisos a {{ $rol->nombre }}?"
        texto="" />
    <script src="{{ asset('js/matriz-permisos.js') }}"></script>
</x-layouts.dashboard>
