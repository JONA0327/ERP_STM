<?php

namespace App\Http\Controllers\Acceso;

use App\Actions\Acceso\AdministrarUsuarios;
use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\UsuarioRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UsuarioController extends Controller
{
    public function index(Request $request): View
    {
        $buscar = is_string($request->query('q')) ? $request->query('q') : '';
        $rol = (int) (is_string($request->query('rol')) ? $request->query('rol') : 0);
        $consulta = $request->user()->can('acceso.usuarios.consultar');

        return view('acceso.usuarios.index', [
            'buscar' => $buscar,
            'rol' => $rol,
            'roles' => $consulta ? Role::orderBy('nombre')->get(['id', 'nombre']) : collect(),
            'usuarios' => $consulta ? User::with('roles:id,nombre')
                ->when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$buscar%")->orWhere('email', 'like', "%$buscar%")))
                ->when($rol, fn ($q) => $q->whereRelation('roles', 'roles.id', $rol))
                ->orderBy('name')->paginate(20)->withQueryString() : null,
        ]);
    }

    public function create(): View
    {
        return view('acceso.usuarios.form', ['usuario' => new User]);
    }

    public function store(UsuarioRequest $request, AdministrarUsuarios $usuarios): RedirectResponse
    {
        [$usuario, $temporal] = $usuarios->crear($request->user(), $request->validated());

        return $this->volver($usuario, 'Cuenta creada.')->with('temporal', encrypt($temporal));
    }

    public function show(Request $request, User $usuario): Response
    {
        $asigna = $request->user()->can('asignarRoles', $usuario);

        // Puede mostrar una contraseña temporal: que no quede en caché.
        return response()->view('acceso.usuarios.show', [
            'usuario' => $usuario->load('roles:id,nombre,activo'),
            'asignables' => $asigna ? Role::orderBy('nombre')->get() : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function edit(User $usuario): View
    {
        Gate::authorize('update', $usuario);

        return view('acceso.usuarios.form', ['usuario' => $usuario]);
    }

    public function update(UsuarioRequest $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $usuarios->actualizar($request->user(), $usuario, $request->validated());

        return $this->volver($usuario, 'Cuenta actualizada.');
    }

    public function restablecer(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $temporal = $usuarios->restablecer($request->user(), $usuario);

        return $this->volver($usuario, 'Contraseña restablecida.')->with('temporal', encrypt($temporal));
    }

    public function roles(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $datos = $request->validate([
            'roles' => ['array'], 'roles.*' => ['bail', 'integer', 'distinct'],
            'anteriores' => ['array'], 'anteriores.*' => ['integer'],
        ]);
        $ids = fn (string $campo) => array_map('intval', array_values($datos[$campo] ?? []));
        $usuarios->asignarRoles($request->user(), $usuario, $ids('roles'), $ids('anteriores'));

        return $this->volver($usuario, 'Roles guardados.');
    }

    private function volver(User $usuario, string $estado): RedirectResponse
    {
        return to_route('administracion.usuarios.mostrar', $usuario)->with('estado', $estado);
    }
}
