<x-layouts.dashboard seccion="roles">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <x-auth.errors />

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0">{{ $rol->nombre }}
                    <span class="badge badge-{{ $rol->activo ? 'success' : 'secondary' }}">{{ $rol->activo ? 'Activo' : 'Inactivo' }}</span>
                </h2>
                <a href="{{ route('administracion.roles') }}">Volver a roles</a>
            </div>
            <div class="card-body">
                <p>{{ $rol->descripcion }}</p>

                <div class="d-flex flex-wrap">
                    @can('update', $rol)
                        <a class="btn btn-primary mr-2 mb-2" href="{{ route('administracion.roles.editar', $rol) }}">Editar</a>
                        <a class="btn btn-outline-primary mr-2 mb-2" href="{{ route('administracion.roles.permisos', $rol) }}">Editar permisos</a>
                        <form method="POST" action="{{ route('administracion.roles.estado', $rol) }}" class="mr-2 mb-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="activo" value="{{ $rol->activo ? 0 : 1 }}">
                            <button type="submit" class="btn btn-outline-secondary">{{ $rol->activo ? 'Desactivar' : 'Activar' }}</button>
                        </form>
                    @endcan
                    @can('delete', $rol)
                        <button type="button" class="btn btn-outline-danger mb-2" id="abrir-eliminar">Eliminar rol</button>
                        <dialog id="eliminar-rol" aria-labelledby="eliminar-titulo">
                            <h2 class="h5" id="eliminar-titulo">¿Eliminar el rol «{{ $rol->nombre }}»?</h2>
                            <p>Sus permisos se borran. El cambio queda en la auditoría.</p>
                            <div class="d-flex justify-content-end">
                                <form method="dialog" class="mr-2"><button class="btn btn-secondary" autofocus>Cancelar</button></form>
                                <form method="POST" action="{{ route('administracion.roles.eliminar', $rol) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger">Eliminar</button>
                                </form>
                            </div>
                        </dialog>
                        <script>
                            document.getElementById('abrir-eliminar').addEventListener('click', function () {
                                document.getElementById('eliminar-rol').showModal();
                            });
                        </script>
                    @endcan
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="h6 mb-0">Permisos</h3></div>
            <div class="card-body">
                @if ($rol->clave === \App\Models\Role::SUPERADMIN)
                    <p class="mb-0">Acceso total, incluidos los módulos futuros.</p>
                @else
                    <ul class="mb-0">
                        @forelse ($permisos as $permiso)
                            <li>{{ $permiso }}</li>
                        @empty
                            <li>Sin permisos.</li>
                        @endforelse
                    </ul>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="h6 mb-0" id="titulo-usuarios">Usuarios con este rol: {{ $rol->users_count }}@if ($eliminadas) (además, {{ $eliminadas }} {{ $eliminadas === 1 ? 'eliminada' : 'eliminadas' }})@endif</h3></div>
            <div class="card-body">
                @if ($usuarios === null)
                    <p class="mb-0">No tienes permiso para consultar usuarios.</p>
                @else
                    <div class="table-responsive" role="region" aria-labelledby="titulo-usuarios" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">Nombre</th><th scope="col">Correo</th></tr></thead>
                            <tbody>
                                @foreach ($usuarios as $usuario)
                                    <tr><td>{{ $usuario->name }}</td><td>{{ $usuario->email }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $usuarios->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
