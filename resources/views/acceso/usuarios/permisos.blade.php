<x-layouts.dashboard seccion="usuarios">
    <div class="container-fluid">
        <x-auth.errors />

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0">Permisos adicionales de {{ $usuario->name }}</h2>
                <a href="{{ route('administracion.usuarios.mostrar', $usuario) }}">Volver a la cuenta</a>
            </div>
            <div class="card-body">
                <p>Rol: <strong>{{ $rol?->nombre ?? 'Sin rol' }}</strong>. Lo marcado como «rol» ya lo tiene por su rol y no se quita aquí. Lo que marques se suma solo a esta persona.</p>

                <div class="form-group" role="search">
                    <label for="buscar-permiso">Buscar módulo o permiso</label>
                    <input type="search" class="form-control" id="buscar-permiso" autocomplete="off">
                </div>

                <form method="POST" action="{{ route('administracion.usuarios.permisos.guardar', $usuario) }}" id="matriz" data-sujeto="a esta persona">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="huella" value="{{ $huella }}">

                    <x-matriz :modulos="$modulos" :marcados="$marcados" :bloqueados="$bloqueados" :del-rol="$delRol" />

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
        titulo="¿Quitar permisos a {{ $usuario->name }}?"
        texto="" />
    <script src="{{ asset('js/matriz-permisos.js') }}"></script>
</x-layouts.dashboard>
