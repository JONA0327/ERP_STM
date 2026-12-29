<?php

namespace App\Actions\Acceso;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

trait BloqueaAcceso
{
    /** Transacción que serializa la administración y relee al actor: sus permisos pudieron revocarse. */
    private function conAcceso(User $actor, Closure $cambio): mixed
    {
        return DB::transaction(function () use ($actor, $cambio) {
            // Primer bloqueo de toda escritura de Acceso.
            Role::where('clave', Role::SUPERADMIN)->lockForUpdate()->sole();

            $actor = User::withTrashed()->findOrFail($actor->id);
            $actor->olvidarPermisos();

            return $cambio($actor);
        });
    }
}
