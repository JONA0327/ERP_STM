<?php

use App\Actions\Acceso\AdministrarUsuarios;
use App\Http\Controllers\Acceso\AuditoriaController;
use App\Http\Controllers\Acceso\RolController;
use App\Http\Controllers\Acceso\UsuarioController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');

    Route::post('/login', function (Request $request) {
        $credenciales = $request->validate(['email' => 'required|string|email', 'password' => 'required|string']);
        $credenciales['email'] = Str::lower($credenciales['email']);

        // Cuenta deshabilitada o temporal vencida fallan igual que una contraseña incorrecta.
        if (! Auth::attemptWhen($credenciales, fn (User $user) => $user->activo() && ! $user->temporalVencida(), $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'El email o la contraseña no son correctos.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    })->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::view('/seccion/{seccion}', 'dashboard')
        ->whereIn('seccion', ['productos', 'existencias', 'almacenes', 'proveedores', 'catalogo-productos', 'clientes', 'agentes', 'compras', 'recetas', 'consultar-ensambles'])
        ->middleware('can:superadmin')
        ->name('seccion');

    // Administración: ocultar el menú no basta, cada ruta exige su permiso.
    // Las operaciones sobre un rol concreto pasan además por RolePolicy (antiescalada).
    Route::prefix('administracion')->name('administracion.')->controller(RolController::class)->group(function () {
        Route::get('/roles', 'index')->middleware('can:acceso.roles.ver')->name('roles');
        Route::get('/roles/crear', 'create')->middleware('can:acceso.roles.crear')->name('roles.crear');
        Route::post('/roles', 'store')->middleware('can:acceso.roles.crear')->name('roles.guardar');
        Route::get('/roles/{rol}', 'show')->middleware('can:acceso.roles.consultar')->name('roles.mostrar');
        Route::get('/roles/{rol}/editar', 'edit')->middleware('can:acceso.roles.editar')->name('roles.editar');
        Route::put('/roles/{rol}', 'update')->middleware('can:acceso.roles.editar')->name('roles.actualizar');
        // La contraseña se pide al abrir la matriz, para no perder las casillas al guardar.
        Route::get('/roles/{rol}/permisos', 'permisos')->middleware(['can:acceso.roles.editar', 'password.confirm'])->name('roles.permisos');
        Route::put('/roles/{rol}/permisos', 'guardarPermisos')->middleware(['can:acceso.roles.editar', 'password.confirm'])->name('roles.permisos.guardar');
        Route::patch('/roles/{rol}/estado', 'estado')->middleware(['can:acceso.roles.editar', 'password.confirm'])->name('roles.estado');
        Route::delete('/roles/{rol}', 'destroy')->middleware(['can:acceso.roles.eliminar', 'password.confirm'])->name('roles.eliminar');
    });

    Route::get('/administracion/auditoria', [AuditoriaController::class, 'index'])
        ->middleware('can:acceso.auditoria.ver')
        ->name('administracion.auditoria');

    // Las operaciones sobre una cuenta concreta pasan además por UserPolicy (antiescalada).
    Route::prefix('administracion/usuarios')->controller(UsuarioController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:acceso.usuarios.ver')->name('administracion.usuarios');
        Route::get('/crear', 'create')->middleware(['can:acceso.usuarios.crear', 'password.confirm'])->name('administracion.usuarios.crear');
        Route::post('/', 'store')->middleware(['can:acceso.usuarios.crear', 'password.confirm'])->name('administracion.usuarios.guardar');
        Route::get('/{usuario}', 'show')->middleware('can:acceso.usuarios.consultar')->name('administracion.usuarios.mostrar');
        Route::get('/{usuario}/editar', 'edit')->middleware(['can:acceso.usuarios.editar', 'password.confirm'])->name('administracion.usuarios.editar');
        Route::put('/{usuario}', 'update')->middleware(['can:acceso.usuarios.editar', 'password.confirm'])->name('administracion.usuarios.actualizar');
        Route::post('/{usuario}/contrasena', 'restablecer')->middleware(['can:acceso.usuarios.editar', 'password.confirm'])->name('administracion.usuarios.contrasena');
        Route::put('/{usuario}/roles', 'roles')->middleware(['can:acceso.usuarios.asignar_roles', 'password.confirm'])->name('administracion.usuarios.roles');
        Route::post('/{usuario}/deshabilitar', 'deshabilitar')->middleware(['can:acceso.usuarios.deshabilitar', 'password.confirm'])->name('administracion.usuarios.deshabilitar');
        Route::post('/{usuario}/reactivar', 'reactivar')->middleware(['can:acceso.usuarios.deshabilitar', 'password.confirm'])->name('administracion.usuarios.reactivar');
        Route::delete('/{usuario}', 'destroy')->middleware(['can:acceso.usuarios.eliminar', 'password.confirm'])->name('administracion.usuarios.eliminar');
    });

    Route::prefix('administracion/eliminados')->controller(UsuarioController::class)->group(function () {
        Route::get('/', 'eliminados')->middleware('can:acceso.eliminados.ver')->name('administracion.eliminados');
        Route::post('/{usuario}/restaurar', 'restaurar')->withTrashed()->middleware(['can:acceso.eliminados.restaurar', 'password.confirm'])->name('administracion.eliminados.restaurar');
    });

    Route::view('/cambiar-contrasena', 'auth.cambiar')->name('password.cambiar');
    Route::put('/cambiar-contrasena', function (Request $request, AdministrarUsuarios $usuarios) {
        $datos = $request->validate([
            // Con este nombre Laravel ni la recorta ni la guarda en la sesión si algo falla.
            'current_password' => ['bail', 'required', 'string'],
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password', 'not_in:password'],
        ], [
            'password.different' => 'La contraseña nueva debe ser distinta de la actual.',
            'password.confirmed' => 'Las contraseñas nuevas no coinciden.',
            'password.not_in' => 'Elige una contraseña menos obvia.',
            'password.min' => 'La contraseña nueva necesita al menos 8 caracteres.',
        ]);
        $usuarios->cambiarContrasena($request->user(), $datos['current_password'], $datos['password']);
        $request->session()->regenerate(true);

        return redirect()->route('dashboard')->with('estado', 'Contraseña cambiada.');
    })->middleware('throttle:6,1')->name('password.actualizar');

    Route::view('/confirmar-contrasena', 'auth.confirmar')->name('password.confirm');
    Route::post('/confirmar-contrasena', function (Request $request) {
        $request->validate(
            ['password' => 'required|string|current_password'],
            ['password.current_password' => 'La contraseña no es correcta.'],
        );
        $request->session()->passwordConfirmed();

        return redirect()->intended(route('dashboard'))->with('estado', 'Contraseña confirmada. Repite la operación.');
    })->middleware('throttle:6,1')->name('password.confirm.guardar');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
