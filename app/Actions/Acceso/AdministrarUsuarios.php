<?php

namespace App\Actions\Acceso;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Toda escritura de cuentas: bloquea, vuelve a autorizar, cambia y audita en una sola transacción. */
class AdministrarUsuarios
{
    use BloqueaAcceso;

    /** @return array{User, string} La cuenta y su contraseña temporal, que no se guarda en claro. */
    public function crear(User $actor, array $datos): array
    {
        $temporal = $this->temporal();

        $user = $this->sinCorreoRepetido(fn () => $this->conAcceso($actor, function (User $actor) use ($datos, $temporal) {
            Gate::forUser($actor)->authorize('acceso.usuarios.crear');

            $user = (new User($datos))->forceFill(['password' => $temporal, 'debe_cambiar_desde' => now()]);
            $user->save();
            Auditoria::registrar('usuario.creado', $user, despues: $user->only('name', 'email'));

            return $user;
        }));

        return [$user, $temporal];
    }

    public function actualizar(User $actor, User $objetivo, array $datos): void
    {
        $this->sinCorreoRepetido(fn () => $this->sobre($actor, $objetivo, 'update', function (User $objetivo) use ($datos) {
            $antes = $objetivo->only('name', 'email');

            if ($objetivo->fill($datos)->isDirty()) {
                $cambiaCorreo = $objetivo->isDirty('email');
                $objetivo->save();

                if ($cambiaCorreo) {
                    $this->cerrarSesiones($objetivo);
                }

                Auditoria::registrar('usuario.editado', $objetivo, $antes, $objetivo->only('name', 'email'));
            }
        }));
    }

    public function restablecer(User $actor, User $objetivo): string
    {
        $temporal = $this->temporal();

        $this->sobre($actor, $objetivo, 'restablecer', function (User $objetivo) use ($temporal) {
            $objetivo->forceFill(['password' => $temporal, 'debe_cambiar_desde' => now()])->save();
            $this->cerrarSesiones($objetivo);
            Auditoria::registrar('usuario.contrasena_restablecida', $objetivo);
        });

        return $temporal;
    }

    /**
     * @param  list<int>  $ids  El rol que debe tener la cuenta, o ninguno.
     * @param  list<int>  $vistos  El que tenía cuando se abrió el formulario.
     */
    public function asignarRoles(User $actor, User $objetivo, array $ids, array $vistos): void
    {
        $this->sobre($actor, $objetivo, 'asignarRoles', function (User $objetivo, User $actor) use ($ids, $vistos) {
            $actuales = $objetivo->roles()->pluck('roles.id')->all();

            if (count($ids) > 1) {
                throw ValidationException::withMessages(['roles' => 'Cada usuario tiene un solo rol.']);
            }

            // Un formulario antiguo no devuelve un rol que otra persona acaba de retirar.
            if (array_diff($actuales, $vistos) || array_diff($vistos, $actuales)) {
                throw ValidationException::withMessages(['roles' => 'Los roles de esta cuenta cambiaron mientras la editabas. Revísalos y vuelve a guardar.']);
            }

            $cambian = [...array_diff($ids, $actuales), ...array_diff($actuales, $ids)];

            if (! $cambian) {
                return;
            }

            $roles = Role::findMany($cambian);

            if ($roles->count() !== count($cambian)) {
                throw ValidationException::withMessages(['roles' => 'Uno de los roles ya no existe. Vuelve a intentarlo.']);
            }

            foreach ($roles as $rol) {
                Gate::forUser($actor)->authorize('assign', $rol);
            }

            $nombres = fn () => $objetivo->roles()->orderBy('roles.id')->pluck('nombre')->all();
            $antes = $nombres();
            $retirados = [];
            $objetivo->roles()->sync($ids);

            // El Superadministrador ya tiene todo: sus adicionales no deben reaparecer si deja de serlo.
            if ($roles->contains(fn (Role $rol) => $rol->clave === Role::SUPERADMIN && in_array($rol->id, $ids, true))) {
                $retirados = ['permisos' => $objetivo->permisosAdicionales()];
                DB::table('user_permissions')->where('user_id', $objetivo->id)->delete();
            }

            $objetivo->olvidarPermisos();
            Auditoria::registrar('usuario.roles_cambiados', $objetivo, ['roles' => $antes, ...$retirados], ['roles' => $nombres()]);
        });
    }

    /**
     * Permisos propios que se suman a los del rol. No quitan nada de lo que da el rol.
     *
     * @param  list<string>  $marcados  Las casillas editables que quedaron marcadas.
     */
    public function asignarPermisos(User $actor, User $objetivo, array $marcados, string $huella): void
    {
        $this->sobre($actor, $objetivo, 'asignarPermisos', function (User $objetivo, User $actor) use ($marcados, $huella) {
            $actuales = $objetivo->permisosAdicionales();

            if (! hash_equals(self::huella($actuales), $huella)) {
                throw ValidationException::withMessages(['huella' => 'Los permisos de esta cuenta cambiaron mientras la editabas. Revísalos y vuelve a guardar.']);
            }

            // Solo lo marcado aquí y lo que necesita. Lo que ya da el rol no se guarda como propio:
            // si se guardara, seguiría vivo después de quitárselo al rol.
            $finales = AdministrarRoles::conDependencias($marcados);
            $cambian = [...array_diff($finales, $actuales), ...array_diff($actuales, $finales)];

            if (! $cambian) {
                return;
            }

            foreach ($cambian as $permiso) {
                if (! $actor->tienePermiso($permiso)) {
                    throw new AuthorizationException('No puedes conceder ni retirar un permiso que no tienes.');
                }
            }

            DB::table('user_permissions')->where('user_id', $objetivo->id)->whereIn('permiso', array_diff($actuales, $finales))->delete();
            DB::table('user_permissions')->insert(array_values(array_map(
                fn (string $permiso) => ['user_id' => $objetivo->id, 'permiso' => $permiso],
                array_diff($finales, $actuales),
            )));
            $objetivo->olvidarPermisos();
            Auditoria::registrar('usuario.permisos_cambiados', $objetivo, ['permisos' => $actuales], ['permisos' => $finales]);
        });
    }

    /** @param  list<string>  $permisos */
    public static function huella(array $permisos): string
    {
        return hash('sha256', implode(' ', $permisos));
    }

    public function deshabilitar(User $actor, User $objetivo, string $motivo): void
    {
        $this->sobre($actor, $objetivo, 'deshabilitar', function (User $objetivo) use ($motivo) {
            if ($objetivo->deshabilitado_at) {
                return;
            }

            $objetivo->forceFill(['deshabilitado_at' => now()])->save();
            $this->cerrarSesiones($objetivo);
            Auditoria::registrar('usuario.deshabilitado', $objetivo, ['deshabilitado_at' => null], $objetivo->only('deshabilitado_at'), $motivo);
        });
    }

    /** @return string|null Contraseña temporal nueva; null si la cuenta ya estaba activa. */
    public function reactivar(User $actor, User $objetivo): ?string
    {
        $temporal = $this->temporal();

        return $this->sobre($actor, $objetivo, 'reactivar', function (User $objetivo) use ($temporal) {
            if (! $objetivo->deshabilitado_at) {
                return null;
            }

            $antes = $objetivo->only('deshabilitado_at');
            $objetivo->forceFill(['deshabilitado_at' => null, 'password' => $temporal, 'debe_cambiar_desde' => now()])->save();
            Auditoria::registrar('usuario.reactivado', $objetivo, $antes, ['deshabilitado_at' => null]);

            return $temporal;
        });
    }

    /** Borrado lógico: la fila, su id y su historial se conservan; el correo no se reutiliza. */
    public function eliminar(User $actor, User $objetivo, string $motivo): void
    {
        $this->sobre($actor, $objetivo, 'eliminar', function (User $objetivo) use ($motivo) {
            $antes = [...$objetivo->only('name', 'email'), 'roles' => $objetivo->roles()->orderBy('roles.id')->pluck('nombre')->all(), 'permisos' => $objetivo->permisosAdicionales()];
            $objetivo->roles()->detach();
            DB::table('user_permissions')->where('user_id', $objetivo->id)->delete();
            $this->cerrarSesiones($objetivo);
            $objetivo->delete();
            Auditoria::registrar('usuario.eliminado', $objetivo, $antes, $objetivo->only('deleted_at'), $motivo);
        });
    }

    /** La cuenta vuelve deshabilitada y sin roles: recuperar el acceso es otra decisión (reactivar). */
    public function restaurar(User $actor, User $objetivo, string $motivo): bool
    {
        return $this->conAcceso($actor, function (User $actor) use ($objetivo, $motivo) {
            $objetivo = User::withTrashed()->lockForUpdate()->findOrFail($objetivo->id);
            Gate::forUser($actor)->authorize('restaurar', $objetivo);

            if (! $objetivo->trashed()) {
                return false;
            }

            $antes = $objetivo->only('deleted_at');
            $objetivo->roles()->detach();
            DB::table('user_permissions')->where('user_id', $objetivo->id)->delete();
            $objetivo->forceFill(['deshabilitado_at' => $objetivo->deshabilitado_at ?? now()])->restore();
            Auditoria::registrar('usuario.restaurado', $objetivo, $antes, $objetivo->only('deleted_at', 'deshabilitado_at'), $motivo);

            return true;
        });
    }

    /** Cambio de la propia contraseña; también salda una temporal. */
    public function cambiarContrasena(User $user, string $actual, string $nueva): void
    {
        $this->conAcceso($user, function (User $user) use ($actual, $nueva) {
            // Se comprueba ya bloqueado, para no pisar un restablecimiento simultáneo.
            if (! $user->activo() || ! Hash::check($actual, $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
            }

            $user->forceFill(['password' => $nueva, 'debe_cambiar_desde' => null])->save();
            $this->cerrarSesiones($user);
            Auditoria::registrar('usuario.contrasena_cambiada', $user);
            Auth::setUser($user);
        });
    }

    private function sobre(User $actor, User $objetivo, string $habilidad, \Closure $cambio): mixed
    {
        return $this->conAcceso($actor, function (User $actor) use ($objetivo, $habilidad, $cambio) {
            $objetivo = User::lockForUpdate()->findOrFail($objetivo->id);
            Gate::forUser($actor)->authorize($habilidad, $objetivo);

            return $cambio($objetivo, $actor);
        });
    }

    private function sinCorreoRepetido(\Closure $cambio): mixed
    {
        try {
            return $cambio();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ya existe una cuenta con ese correo.']);
        }
    }

    private function temporal(): string
    {
        return Str::password(14, symbols: false);
    }

    /** Cierra las demás sesiones (con SESSION_DRIVER=database), anula «Recordarme» y los tokens de recuperación. */
    private function cerrarSesiones(User $user): void
    {
        DB::table(config('session.table'))->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
