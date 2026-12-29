<x-layouts.dashboard seccion="usuarios">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <x-auth.errors />

        @if (session('temporal'))
            <div class="alert alert-warning">
                <p class="mb-1">Contraseña temporal. Cópiala ahora: no se volverá a mostrar. Vence en 72 horas.</p>
                <output class="h5 d-block user-select-all text-monospace mb-0">{{ decrypt(session('temporal')) }}</output>
            </div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0">{{ $usuario->name }}</h2>
                <a href="{{ route('administracion.usuarios') }}">Volver a usuarios</a>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center mb-3" style="gap: .75rem;">
                    <span class="text-break">{{ $usuario->email }}</span>
                    @include('acceso.usuarios.estado')
                </div>

                <div class="d-flex flex-wrap">
                    @can('update', $usuario)
                        <a class="btn btn-primary mr-2 mb-2" href="{{ route('administracion.usuarios.editar', $usuario) }}">Editar datos</a>
                    @endcan
                    @can('restablecer', $usuario)
                        <x-dialogo id="restablecer"
                            boton="Restablecer contraseña"
                            confirmar="Restablecer contraseña"
                            titulo="¿Restablecer la contraseña de {{ $usuario->name }}?"
                            texto="La actual deja de funcionar y se cierran sus sesiones."
                            :accion="route('administracion.usuarios.contrasena', $usuario)" />
                    @endcan
                    @if ($usuario->deshabilitado_at)
                        @can('reactivar', $usuario)
                            <x-dialogo id="reactivar"
                                boton="Reactivar"
                                confirmar="Reactivar"
                                :peligro="false"
                                titulo="¿Reactivar a {{ $usuario->name }}?"
                                texto="Recupera sus roles y recibe una contraseña temporal."
                                :accion="route('administracion.usuarios.reactivar', $usuario)" />
                        @endcan
                    @else
                        @can('deshabilitar', $usuario)
                            <x-dialogo id="deshabilitar"
                                boton="Deshabilitar"
                                confirmar="Deshabilitar"
                                :motivo="true"
                                titulo="¿Deshabilitar a {{ $usuario->name }}?"
                                texto="No podrá entrar y se cierran sus sesiones. Conserva sus roles y su historial."
                                :accion="route('administracion.usuarios.deshabilitar', $usuario)" />
                        @endcan
                    @endif
                    @can('eliminar', $usuario)
                        <x-dialogo id="eliminar"
                            boton="Eliminar cuenta"
                            confirmar="Eliminar cuenta"
                            :motivo="true"
                            metodo="DELETE"
                            titulo="¿Eliminar a {{ $usuario->name }}?"
                            texto="Sale de la lista, pierde sus roles y no podrá entrar. El historial se conserva y su correo no se puede reutilizar. Solo quien pueda restaurar podrá recuperarla."
                            :accion="route('administracion.usuarios.eliminar', $usuario)" />
                    @endcan
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">Rol</h2></div>
            <div class="card-body">
                @php($actual = $usuario->roles->first())
                @if ($asignables === null)
                    <p class="mb-0">{{ $actual?->nombre ?? 'Sin rol.' }}</p>
                @elseif ($actual && auth()->user()->cannot('assign', $actual))
                    <p class="mb-0">{{ $actual->nombre }} (no puedes cambiar este rol).</p>
                @else
                    <form method="POST" action="{{ route('administracion.usuarios.roles', $usuario) }}" id="form-roles">
                        @csrf
                        @method('PUT')
                        @if ($actual)
                            <input type="hidden" name="anteriores[]" value="{{ $actual->id }}">
                        @endif
                        <fieldset>
                            <legend class="h6">Cada usuario tiene un solo rol</legend>
                            <label class="d-flex align-items-center" style="min-height: 44px; gap: .5rem;">
                                <input type="radio" name="roles[]" value="" @checked(! $actual)> Sin rol
                            </label>
                            @foreach ($asignables as $rol)
                                @php($puede = auth()->user()->can('assign', $rol))
                                <label class="d-flex align-items-center" style="min-height: 44px; gap: .5rem;">
                                    <input type="radio" name="roles[]" value="{{ $rol->id }}" @checked($actual?->is($rol)) @disabled(! $puede)>
                                    {{ $rol->nombre }}{{ $rol->activo ? '' : ' (inactivo, no concede nada)' }}{{ $puede ? '' : ' (no puedes asignarlo)' }}
                                </label>
                            @endforeach
                        </fieldset>
                        <button type="submit" class="btn btn-primary">Guardar rol</button>
                    </form>
                    <x-dialogo id="confirmar-roles"
                        form="form-roles"
                        :peligro="false"
                        confirmar="Guardar rol"
                        titulo="¿Guardar el rol de {{ $usuario->name }}?"
                        texto="Cambian los permisos de esta cuenta." />
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">Permisos adicionales</h2></div>
            <div class="card-body">
                @if ($usuario->roles->contains('clave', \App\Models\Role::SUPERADMIN))
                    <p class="mb-0">El Superadministrador ya tiene todos los permisos.</p>
                @else
                    <p>{{ $adicionales->isEmpty() ? 'Ninguno: tiene solo los de su rol.' : 'Además de los de su rol:' }}</p>
                    @if ($adicionales->isNotEmpty())
                        <ul>
                            @foreach ($adicionales as $etiqueta)
                                <li>{{ $etiqueta }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @can('asignarPermisos', $usuario)
                        <a class="btn btn-secondary" href="{{ route('administracion.usuarios.permisos', $usuario) }}">Administrar permisos adicionales</a>
                    @endcan
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
