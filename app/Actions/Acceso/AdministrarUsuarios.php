<?php

namespace App\Actions\Acceso;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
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
     * @param  list<int>  $ids  Todos los roles que debe tener la cuenta.
     * @param  list<int>  $vistos  Los que tenía cuando se abrió el formulario.
     */
    public function asignarRoles(User $actor, User $objetivo, array $ids, array $vistos): void
    {
        $this->sobre($actor, $objetivo, 'asignarRoles', function (User $objetivo, User $actor) use ($ids, $vistos) {
            $actuales = $objetivo->roles()->pluck('roles.id')->all();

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
            $objetivo->roles()->sync($ids);
            $objetivo->olvidarPermisos();
            Auditoria::registrar('usuario.roles_cambiados', $objetivo, ['roles' => $antes], ['roles' => $nombres()]);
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

    /** Cierra las demás sesiones (con SESSION_DRIVER=database) y anula «Recordarme». */
    private function cerrarSesiones(User $user): void
    {
        DB::table(config('session.table'))->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
