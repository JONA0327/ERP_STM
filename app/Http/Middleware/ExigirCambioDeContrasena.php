<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Con una contraseña temporal solo se puede cambiarla o salir; vencida, se cierra la sesión. */
class ExigirCambioDeContrasena
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->debe_cambiar_desde) {
            if ($user->temporalVencida()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['email' => 'La contraseña temporal venció. Pide una nueva.']);
            }

            if (! $request->routeIs('password.cambiar', 'password.actualizar', 'logout')) {
                return redirect()->route('password.cambiar');
            }
        }

        return $next($request);
    }
}
