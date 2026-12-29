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
                <p class="text-break">{{ $usuario->email }}</p>
                <p>@include('acceso.usuarios.estado')</p>

                <div class="d-flex flex-wrap">
                    @can('update', $usuario)
                        <a class="btn btn-primary mr-2 mb-2" href="{{ route('administracion.usuarios.editar', $usuario) }}">Editar datos</a>
                    @endcan
                    @can('restablecer', $usuario)
                        <button type="button" class="btn btn-secondary mb-2" id="abrir-restablecer">Restablecer contraseña</button>
                        <dialog id="restablecer" aria-labelledby="restablecer-titulo">
                            <h2 class="h5" id="restablecer-titulo">¿Restablecer la contraseña de {{ $usuario->name }}?</h2>
                            <p>La actual deja de funcionar y se cierran sus sesiones.</p>
                            <div class="d-flex justify-content-end">
                                <form method="dialog" class="mr-2"><button class="btn btn-secondary" autofocus>Cancelar</button></form>
                                <form method="POST" action="{{ route('administracion.usuarios.contrasena', $usuario) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">Restablecer</button>
                                </form>
                            </div>
                        </dialog>
                        <script>
                            document.getElementById('abrir-restablecer').addEventListener('click', function () {
                                document.getElementById('restablecer').showModal();
                            });
                        </script>
                    @endcan
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">Roles</h2></div>
            <div class="card-body">
                @if ($asignables === null)
                    <p class="mb-0">{{ $usuario->roles->pluck('nombre')->implode(', ') ?: 'Sin roles.' }}</p>
                @else
                    <form method="POST" action="{{ route('administracion.usuarios.roles', $usuario) }}" onsubmit="return confirm('¿Guardar los roles de esta cuenta? Cambian sus permisos.')">
                        @csrf
                        @method('PUT')
                        @foreach ($usuario->roles as $rol)
                            <input type="hidden" name="anteriores[]" value="{{ $rol->id }}">
                        @endforeach
                        <fieldset>
                            <legend class="h6">Los permisos de cada rol se suman</legend>
                            @foreach ($asignables as $rol)
                                @php($tiene = $usuario->roles->contains($rol))
                                @php($puede = auth()->user()->can('assign', $rol))
                                {{-- Una casilla bloqueada no se envía: sin esto, guardar retiraría el rol. --}}
                                @if ($tiene && ! $puede)
                                    <input type="hidden" name="roles[]" value="{{ $rol->id }}">
                                @endif
                                <label class="d-flex align-items-center" style="min-height: 44px; gap: .5rem;">
                                    <input type="checkbox" name="roles[]" value="{{ $rol->id }}" @checked($tiene) @disabled(! $puede)>
                                    {{ $rol->nombre }}{{ $rol->activo ? '' : ' (inactivo, no concede nada)' }}{{ $puede ? '' : ' (no puedes asignarlo ni retirarlo)' }}
                                </label>
                            @endforeach
                        </fieldset>
                        <button type="submit" class="btn btn-primary">Guardar roles</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
