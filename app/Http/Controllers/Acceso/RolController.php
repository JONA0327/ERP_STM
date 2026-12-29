<?php

namespace App\Http\Controllers\Acceso;

use App\Actions\Acceso\AdministrarRoles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\RolRequest;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RolController extends Controller
{
    public function index(Request $request): View
    {
        return view('acceso.roles.index', [
            'roles' => $request->user()->can('acceso.roles.consultar')
                ? Role::withCount('users')->orderBy('nombre')->paginate(20)
                : null,
        ]);
    }

    public function create(): View
    {
        return view('acceso.roles.form', ['rol' => new Role]);
    }

    public function store(RolRequest $request, AdministrarRoles $roles): RedirectResponse
    {
        $rol = $roles->crear($request->user(), $request->validated());

        return to_route('administracion.roles.mostrar', $rol)->with('estado', 'Rol creado.');
    }

    public function show(Request $request, Role $rol): View
    {
        return view('acceso.roles.show', [
            'rol' => $rol->loadCount('users'),
            // No salen en la lista, pero impiden eliminar el rol.
            'eliminadas' => $rol->users()->onlyTrashed()->count(),
            'permisos' => $rol->concesiones()->pluck('permiso')->map(fn ($clave) => config('permisos')[$clave]['etiqueta'] ?? null)->filter()->sort(),
            // Nombres y correos solo para quien puede consultar usuarios.
            'usuarios' => $request->user()->can('acceso.usuarios.consultar') ? $rol->users()->orderBy('name')->paginate(20) : null,
        ]);
    }

    public function edit(Role $rol): View
    {
        Gate::authorize('update', $rol);

        return view('acceso.roles.form', ['rol' => $rol]);
    }

    public function update(RolRequest $request, Role $rol, AdministrarRoles $roles): RedirectResponse
    {
        $roles->actualizar($request->user(), $rol, $request->validated());

        return to_route('administracion.roles.mostrar', $rol)->with('estado', 'Rol actualizado.');
    }

    public function estado(Request $request, Role $rol, AdministrarRoles $roles): RedirectResponse
    {
        $activo = (bool) $request->validate(['activo' => 'required|boolean'])['activo'];
        $roles->cambiarEstado($request->user(), $rol, $activo);

        return to_route('administracion.roles.mostrar', $rol)->with('estado', $activo ? 'Rol activado.' : 'Rol desactivado.');
    }

    public function destroy(Request $request, Role $rol, AdministrarRoles $roles): RedirectResponse
    {
        $roles->eliminar($request->user(), $rol);

        return to_route('administracion.roles')->with('estado', 'Rol eliminado.');
    }
}
