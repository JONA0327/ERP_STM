<x-layouts.dashboard seccion="roles">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0" id="titulo-roles">Roles</h2>
                @can('acceso.roles.crear')
                    <a class="btn btn-primary" href="{{ route('administracion.roles.crear') }}">Nuevo rol</a>
                @endcan
            </div>
            <div class="card-body">
                @if ($roles === null)
                    <p>No tienes permiso para consultar la lista de roles.</p>
                @else
                    <div class="table-responsive" role="region" aria-labelledby="titulo-roles" tabindex="0">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Rol</th><th scope="col">Descripción</th><th scope="col">Estado</th><th scope="col">Usuarios</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($roles as $rol)
                                    <tr>
                                        <th scope="row"><a href="{{ route('administracion.roles.mostrar', $rol) }}">{{ $rol->nombre }}</a></th>
                                        <td>{{ $rol->descripcion }}</td>
                                        <td><span class="badge badge-{{ $rol->activo ? 'success' : 'secondary' }}">{{ $rol->activo ? 'Activo' : 'Inactivo' }}</span></td>
                                        <td>{{ $rol->users_count }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $roles->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
