<x-layouts.dashboard seccion="usuarios">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0" id="titulo-usuarios">Usuarios</h2>
                @can('acceso.usuarios.crear')
                    <a class="btn btn-primary" href="{{ route('administracion.usuarios.crear') }}">Nuevo usuario</a>
                @endcan
            </div>
            <div class="card-body">
                @if ($usuarios === null)
                    <p>No tienes permiso para consultar la lista de usuarios.</p>
                @else
                    <form method="GET" class="form-row align-items-end mb-3" role="search">
                        <div class="col-md-4 form-group">
                            <label for="q">Nombre o correo</label>
                            <input type="search" class="form-control" id="q" name="q" value="{{ $buscar }}">
                        </div>
                        <div class="col-md-3 form-group">
                            <label for="rol">Rol</label>
                            <select class="form-control" id="rol" name="rol">
                                <option value="">Todos</option>
                                @foreach ($roles as $opcion)
                                    <option value="{{ $opcion->id }}" @selected($rol === $opcion->id)>{{ $opcion->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 form-group">
                            <label for="estado">Estado</label>
                            <select class="form-control" id="estado" name="estado">
                                <option value="">Todos</option>
                                <option value="activo" @selected($estado === 'activo')>Activos</option>
                                <option value="deshabilitado" @selected($estado === 'deshabilitado')>Deshabilitados</option>
                            </select>
                        </div>
                        <div class="col-md-2 form-group"><button class="btn btn-secondary">Buscar</button></div>
                    </form>

                    <div class="table-responsive" role="region" aria-labelledby="titulo-usuarios" tabindex="0">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Nombre</th><th scope="col">Correo</th><th scope="col">Roles</th><th scope="col">Estado</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($usuarios as $usuario)
                                    <tr>
                                        <th scope="row"><a href="{{ route('administracion.usuarios.mostrar', $usuario) }}">{{ $usuario->name }}</a></th>
                                        <td>{{ $usuario->email }}</td>
                                        <td>{{ $usuario->roles->pluck('nombre')->implode(', ') ?: 'Sin roles' }}</td>
                                        <td>@include('acceso.usuarios.estado')</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4">No hay usuarios que coincidan.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $usuarios->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
