<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');

    Route::post('/login', function (Request $request) {
        $credenciales = $request->validate(['email' => 'required|email', 'password' => 'required']);

        if (! Auth::attempt($credenciales, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'El email o la contraseña no son correctos.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    })->middleware('throttle:5,1');

    Route::view('/register', 'auth.register')->name('register');

    Route::post('/register', function (Request $request) {
        // El rol no se pide ni se acepta aquí: todo registro entra como 'usuario'.
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        Auth::login(User::create($datos));
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    })->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::view('/seccion/{seccion}', 'dashboard')
        ->whereIn('seccion', ['productos', 'existencias', 'almacenes', 'proveedores', 'catalogo-productos', 'clientes', 'agentes', 'compras', 'recetas', 'consultar-ensambles'])
        ->name('seccion');

    // Administración: ocultar el menú no basta, la ruta también exige el rol.
    Route::get('/administracion/{seccion}', function () {
        abort_unless(Auth::user()->rol === 'admin', 403);

        return view('dashboard');
    })->whereIn('seccion', ['roles', 'usuarios'])->name('administracion');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
