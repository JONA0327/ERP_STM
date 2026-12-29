<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/** Regla antiescalada sobre roles. Se aplica también al Superadministrador: su rol no lo toca nadie. */
class RolePolicy
{
    public function update(User $user, Role $rol): bool
    {
        return $user->tienePermiso('acceso.roles.editar') && $this->gestionable($user, $rol);
    }

    public function delete(User $user, Role $rol): bool
    {
        return $user->tienePermiso('acceso.roles.eliminar') && $this->gestionable($user, $rol);
    }

    private function gestionable(User $user, Role $rol): bool
    {
        if ($rol->clave === Role::SUPERADMIN) {
            return false;
        }

        if ($user->esSuperadministrador()) {
            return true;
        }

        // Ni roles propios, ni roles (aunque estén inactivos) con algún permiso que no se tiene.
        return ! $user->roles()->whereKey($rol->id)->exists()
            && $rol->concesiones()->whereIn('permiso', array_keys(config('permisos')))->pluck('permiso')
                ->every(fn (string $permiso) => $user->tienePermiso($permiso));
    }
}
