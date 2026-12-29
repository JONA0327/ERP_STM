<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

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
        // El evento cubre login, registro y el regreso por "Recordarme".
        Event::listen(Login::class, function (Login $evento) {
            $evento->user->forceFill(['ultima_conexion' => now()])->saveQuietly();
        });
    }
}
