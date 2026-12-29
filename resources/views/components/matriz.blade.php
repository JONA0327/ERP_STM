{{--
    Matriz de permisos, compartida por el rol y por los permisos adicionales de un usuario (public/js/matriz-permisos.js).
    marcados y bloqueados: colecciones de claves. delRol: las que ya da el rol, para señalarlas.
--}}
@props(['modulos', 'marcados', 'bloqueados', 'delRol' => null])
<style>
    .matriz-marco { max-height: 60vh; overflow: auto; }
    .matriz thead th { position: sticky; top: 0; z-index: 1; background: #fff; }
    .matriz tbody th { position: sticky; left: 0; background: #fff; }
    .matriz label, .matriz-modulo label { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; margin: 0; }
    .matriz input, .matriz-modulo input { width: 1.15rem; height: 1.15rem; }
    .matriz-modulo label { justify-content: flex-start; gap: .5rem; }
</style>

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
                                        @php($porRol = (bool) $delRol?->contains($permiso['clave']))
                                        <label>
                                            <input type="checkbox" name="permisos[]" value="{{ $permiso['clave'] }}" @checked($marcados->contains($permiso['clave'])) @disabled($bloqueados->contains($permiso['clave']))
                                                data-depende="{{ implode(' ', $permiso['depende']) }}" aria-label="{{ $permiso['etiqueta'] }}{{ $porRol ? ' (por su rol)' : '' }}">
                                        </label>
                                        @if ($porRol)<div class="small text-muted" aria-hidden="true">rol</div>@endif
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
