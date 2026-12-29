<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * En cada petición: una cuenta deshabilitada o con la temporal vencida pierde la sesión;
 * con una contraseña temporal solo puede cambiarla o salir.
 */
class ComprobarCuenta
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (! $user->activo() || $user->temporalVencida())) {
            $motivo = $user->activo() ? 'La contraseña temporal venció. Pide una nueva.' : 'Tu cuenta no está activa.';
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $motivo]);
        }

        if ($user?->debe_cambiar_desde) {
            if (! $request->routeIs('password.cambiar', 'password.actualizar', 'logout')) {
                return redirect()->route('password.cambiar');
            }
        }

        return $next($request);
    }
}
