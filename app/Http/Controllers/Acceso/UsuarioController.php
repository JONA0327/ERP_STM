<?php

namespace App\Http\Controllers\Acceso;

use App\Actions\Acceso\AdministrarUsuarios;
use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\PermisosRequest;
use App\Http\Requests\Acceso\UsuarioRequest;
use App\Models\Auditoria;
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
        $estado = in_array($request->query('estado'), ['activo', 'deshabilitado'], true) ? $request->query('estado') : '';
        $consulta = $request->user()->can('acceso.usuarios.consultar');

        return view('acceso.usuarios.index', [
            'buscar' => $buscar,
            'rol' => $rol,
            'estado' => $estado,
            'roles' => $consulta ? Role::orderBy('nombre')->get(['id', 'nombre']) : collect(),
            'usuarios' => $consulta ? User::with('roles:id,nombre')
                ->when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$buscar%")->orWhere('email', 'like', "%$buscar%")))
                ->when($rol, fn ($q) => $q->whereRelation('roles', 'roles.id', $rol))
                ->when($estado === 'activo', fn ($q) => $q->whereNull('deshabilitado_at'))
                ->when($estado === 'deshabilitado', fn ($q) => $q->whereNotNull('deshabilitado_at'))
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
        $adicionales = array_diff($usuario->permisosAdicionales(), $usuario->permisosDeRol());

        return response()->view('acceso.usuarios.show', [
            'usuario' => $usuario->load('roles:id,clave,nombre,activo'),
            'adicionales' => collect($adicionales)->map(fn (string $clave) => config('permisos')[$clave]['etiqueta'])->sort(),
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
            // «Sin rol» llega como un valor vacío.
            'roles' => ['array', 'max:1'], 'roles.*' => ['bail', 'nullable', 'integer'],
            'anteriores' => ['array'], 'anteriores.*' => ['integer'],
        ]);
        $ids = fn (string $campo) => array_map('intval', array_values(array_filter($datos[$campo] ?? [])));
        $usuarios->asignarRoles($request->user(), $usuario, $ids('roles'), $ids('anteriores'));

        return $this->volver($usuario, 'Rol guardado.');
    }

    public function permisos(Request $request, User $usuario): View
    {
        Gate::authorize('asignarPermisos', $usuario);
        $delRol = collect($usuario->permisosDeRol());
        $adicionales = $usuario->permisosAdicionales();

        return view('acceso.usuarios.permisos', [
            'usuario' => $usuario,
            'rol' => $usuario->roles()->first(),
            'modulos' => RolController::modulos(),
            'delRol' => $delRol,
            'marcados' => $delRol->concat($adicionales),
            'bloqueados' => collect(config('permisos'))->keys()->filter(fn (string $clave) => $delRol->contains($clave) || $request->user()->cannot($clave))->values(),
            'huella' => AdministrarUsuarios::huella($adicionales),
        ]);
    }

    public function guardarPermisos(PermisosRequest $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $usuarios->asignarPermisos($request->user(), $usuario, $request->validated('permisos', []), $request->validated('huella'));

        return $this->volver($usuario, 'Permisos guardados.');
    }

    public function deshabilitar(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $usuarios->deshabilitar($request->user(), $usuario, $this->motivo($request));

        return $this->volver($usuario, 'Cuenta deshabilitada.');
    }

    public function reactivar(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $temporal = $usuarios->reactivar($request->user(), $usuario);
        $respuesta = $this->volver($usuario, 'Cuenta activa.');

        return $temporal ? $respuesta->with('temporal', encrypt($temporal)) : $respuesta;
    }

    public function destroy(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $usuarios->eliminar($request->user(), $usuario, $this->motivo($request));

        return to_route('administracion.usuarios')->with('estado', 'Cuenta eliminada.');
    }

    public function eliminados(Request $request): View
    {
        $usuarios = $request->user()->can('acceso.eliminados.consultar')
            ? User::onlyTrashed()->orderByDesc('deleted_at')->orderByDesc('id')->paginate(20)
            : null;

        return view('acceso.usuarios.eliminados', [
            'usuarios' => $usuarios,
            // Último evento de baja de cada cuenta de la página: quién, por qué y con qué roles.
            'bajas' => $usuarios ? Auditoria::with('actor')
                ->where('sujeto_tipo', 'usuario')->where('accion', 'usuario.eliminado')
                ->whereIn('sujeto_id', $usuarios->modelKeys())
                ->orderBy('id')->get()->keyBy('sujeto_id') : collect(),
        ]);
    }

    public function restaurar(Request $request, User $usuario, AdministrarUsuarios $usuarios): RedirectResponse
    {
        $restaurada = $usuarios->restaurar($request->user(), $usuario, $this->motivo($request));

        return to_route('administracion.eliminados')->with('estado', $restaurada
            ? 'Cuenta restaurada. Está deshabilitada y sin roles.'
            : 'Esa cuenta ya no estaba eliminada.');
    }

    private function motivo(Request $request): string
    {
        return $request->validate(
            ['motivo' => ['bail', 'required', 'string', 'max:255']],
            ['motivo.required' => 'Escribe el motivo.'],
        )['motivo'];
    }

    private function volver(User $usuario, string $estado): RedirectResponse
    {
        return to_route('administracion.usuarios.mostrar', $usuario)->with('estado', $estado);
    }
}
