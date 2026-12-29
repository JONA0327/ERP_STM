<x-layouts.dashboard seccion="roles">
    <style>
        .matriz-marco { max-height: 60vh; overflow: auto; }
        .matriz thead th { position: sticky; top: 0; z-index: 1; background: #fff; }
        .matriz tbody th { position: sticky; left: 0; background: #fff; }
        .matriz label, .matriz-modulo label { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; margin: 0; }
        .matriz input, .matriz-modulo input { width: 1.15rem; height: 1.15rem; }
        .matriz-modulo label { justify-content: flex-start; gap: .5rem; }
    </style>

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

                    @foreach ($modulos as $modulo => $submodulos)
                        @php($columnas = $submodulos->flatMap(fn ($permisos) => $permisos->keys())->unique())
                        <details class="matriz-grupo mb-3" data-modulo="{{ $modulo }}" @if (count($modulos) <= 3) open @endif>
                            <summary class="h6">{{ $modulo }}</summary>
                            <div class="matriz-modulo">
                                <label><input type="checkbox" data-todo-el-modulo> Todo el módulo {{ $modulo }}</label>
                            </div>
                            <div class="matriz-marco" role="region" aria-label="Permisos de {{ $modulo }}" tabindex="0">
                                <table class="table matriz mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">Submódulo</th>
                                            @foreach ($columnas as $accion)
                                                <th scope="col" class="text-center">{{ ucfirst(str_replace('_', ' ', $accion)) }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($submodulos as $submodulo => $permisos)
                                            <tr data-texto="{{ $modulo }} {{ $submodulo }} {{ $permisos->pluck('etiqueta')->implode(' ') }}">
                                                <th scope="row">{{ $submodulo }}</th>
                                                @foreach ($columnas as $accion)
                                                    <td class="text-center">
                                                        @if ($permiso = $permisos->get($accion))
                                                            <label>
                                                                <input type="checkbox" name="permisos[]" value="{{ $permiso['clave'] }}" @checked($concedidos->contains($permiso['clave'])) @disabled(! $delegables->contains($permiso['clave']))
                                                                    data-depende="{{ implode(' ', $permiso['depende']) }}" aria-label="{{ $permiso['etiqueta'] }}">
                                                            </label>
                                                        @else
                                                            <span aria-hidden="true">—</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endforeach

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
