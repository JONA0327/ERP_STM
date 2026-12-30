<?php

namespace App\Providers;

use App\Models\Apertura;
use App\Models\Cliente;
use App\Models\Partida;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFour();

        // Nombres estables en la auditoría, aunque se renombren las clases.
        Relation::enforceMorphMap(['usuario' => User::class, 'rol' => Role::class, 'producto' => Producto::class, 'apertura' => Apertura::class, 'partida' => Partida::class, 'cliente' => Cliente::class, 'proveedor' => Proveedor::class]);

        // Las claves del catálogo las resuelven los roles; lo que no está en él ni tiene Gate se deniega.
        Gate::before(fn (User $user, string $habilidad) => array_key_exists($habilidad, config('permisos'))
            ? $user->tienePermiso($habilidad)
            : null);
        // Para las secciones aún sin construir.
        Gate::define('superadmin', fn (User $user) => $user->esSuperadministrador());

        // 5 intentos por minuto por correo e IP, y 20 por IP para frenar el barrido de cuentas.
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower($email) : '';

            return [
                Limit::perMinute(5)->by("cuenta|$email|{$request->ip()}"),
                Limit::perMinute(20)->by("ip|{$request->ip()}"),
            ];
        });

        // El evento cubre el login y el regreso por "Recordarme".
        Event::listen(Login::class, function (Login $evento) {
            $evento->user->forceFill(['ultima_conexion' => now()])->saveQuietly();
        });
    }
}
