<?php

namespace App\Policies;

use App\Models\Auditoria;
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
        // En una cuenta deshabilitada la temporal no serviría: se reactiva.
        return ! $user->is($objetivo) && $objetivo->deshabilitado_at === null && $this->update($user, $objetivo);
    }

    /** Nadie cambia sus propios roles: así siempre queda al menos el Superadministrador que actúa. */
    public function asignarRoles(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $user->tienePermiso('acceso.usuarios.asignar_roles') && $this->gestionable($user, $objetivo);
    }

    /** Permisos adicionales: nunca los propios. Al Superadministrador no le falta ninguno. */
    public function asignarPermisos(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $user->tienePermiso('acceso.usuarios.asignar_permisos')
            && ! $objetivo->roles()->where('clave', Role::SUPERADMIN)->exists() && $this->gestionable($user, $objetivo);
    }

    /** Nadie actúa sobre sí mismo: siempre queda un Superadministrador activo. */
    public function deshabilitar(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $user->tienePermiso('acceso.usuarios.deshabilitar') && $this->gestionable($user, $objetivo);
    }

    /** Entrega una contraseña: pide además poder editar la cuenta. */
    public function reactivar(User $user, User $objetivo): bool
    {
        return $this->deshabilitar($user, $objetivo) && $this->update($user, $objetivo);
    }

    public function eliminar(User $user, User $objetivo): bool
    {
        return ! $user->is($objetivo) && $user->tienePermiso('acceso.usuarios.eliminar') && $this->gestionable($user, $objetivo);
    }

    public function restaurar(User $user, User $objetivo): bool
    {
        return $user->tienePermiso('acceso.eliminados.restaurar') && $this->gestionable($user, $objetivo)
            && ($user->esSuperadministrador() || ! $this->fueSuperadministrador($objetivo));
    }

    /** Al eliminar se retiran los roles: los que tenía quedan en el evento. El nombre de este rol no cambia. */
    private function fueSuperadministrador(User $objetivo): bool
    {
        $baja = Auditoria::where('sujeto_tipo', 'usuario')->where('sujeto_id', $objetivo->id)
            ->where('accion', 'usuario.eliminado')->latest('id')->first();

        return in_array(Role::where('clave', Role::SUPERADMIN)->value('nombre'), $baja?->antes['roles'] ?? [], true);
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
                ->concat($objetivo->permisosAdicionales())
                ->every(fn (string $permiso) => $user->tienePermiso($permiso));
    }
}
