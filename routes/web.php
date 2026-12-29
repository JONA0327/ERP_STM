<?php

use App\Http\Controllers\Acceso\AuditoriaController;
use App\Http\Controllers\Acceso\RolController;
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

        if (! Auth::attempt($credenciales, $request->boolean('remember'))) {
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

    Route::view('/administracion/usuarios', 'dashboard')
        ->defaults('seccion', 'usuarios')
        ->middleware('can:acceso.usuarios.ver')
        ->name('administracion.usuarios');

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
