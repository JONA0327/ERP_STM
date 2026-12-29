<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Regla antiescalada sobre cuentas: no se gestiona a quien tiene (o podría tener) más que uno. */
class UserPolicy
{
    public function update(User $user, User $objetivo): bool
    {
        return $user->tienePermiso('acceso.usuarios.editar') && $this->gestionable($user, $objetivo);
    }

    /** La propia se cambia con la contraseña actual, no se restablece. */
    public function restablecer(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $this->update($user, $objetivo);
    }

    /** Nadie cambia sus propios roles: así siempre queda al menos el Superadministrador que actúa. */
    public function asignarRoles(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $user->tienePermiso('acceso.usuarios.asignar_roles') && $this->gestionable($user, $objetivo);
    }

    private function gestionable(User $user, User $objetivo): bool
    {
        if ($user->esSuperadministrador()) {
            return true;
        }

        // Lo almacenado, incluidos roles inactivos: podrían reactivarse.
        return ! $objetivo->roles()->where('clave', Role::SUPERADMIN)->exists()
            && DB::table('role_user')
                ->join('role_permissions', 'role_permissions.role_id', '=', 'role_user.role_id')
                ->where('role_user.user_id', $objetivo->id)
                ->whereIn('permiso', array_keys(config('permisos')))
                ->pluck('permiso')
                ->every(fn (string $permiso) => $user->tienePermiso($permiso));
    }
}
