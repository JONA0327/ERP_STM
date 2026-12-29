<?php

namespace App\Actions\Acceso;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Toda escritura de roles: bloquea, vuelve a autorizar, cambia y audita en una sola transacción. */
class AdministrarRoles
{
    public function crear(User $actor, array $datos): Role
    {
        return $this->enTransaccion($actor, null, 'acceso.roles.crear', function () use ($datos) {
            $rol = Role::create([...$datos, 'activo' => true]);
            Auditoria::registrar('rol.creado', $rol, despues: $rol->only('nombre', 'descripcion', 'activo'));

            return $rol;
        });
    }

    public function actualizar(User $actor, Role $rol, array $datos): void
    {
        $this->enTransaccion($actor, $rol, 'update', function (Role $rol) use ($datos) {
            $antes = $rol->only('nombre', 'descripcion');

            if ($rol->fill($datos)->isDirty()) {
                $rol->save();
                Auditoria::registrar('rol.editado', $rol, $antes, $rol->only('nombre', 'descripcion'));
            }
        });
    }

    public function cambiarEstado(User $actor, Role $rol, bool $activo): void
    {
        $this->enTransaccion($actor, $rol, 'update', function (Role $rol) use ($activo) {
            if ($rol->activo !== $activo) {
                $rol->update(['activo' => $activo]);
                Auditoria::registrar($activo ? 'rol.activado' : 'rol.desactivado', $rol, ['nombre' => $rol->nombre, 'activo' => ! $activo], ['activo' => $activo]);
            }
        });
    }

    public function eliminar(User $actor, Role $rol): void
    {
        $this->enTransaccion($actor, $rol, 'delete', function (Role $rol) {
            // Cuentan también las cuentas eliminadas: su asignación sigue en la base.
            if (DB::table('role_user')->where('role_id', $rol->id)->exists()) {
                throw ValidationException::withMessages(['rol' => 'El rol tiene usuarios asignados. Retíralo de esas cuentas antes de eliminarlo.']);
            }

            $antes = [...$rol->only('nombre', 'descripcion', 'activo'), 'permisos' => $rol->concesiones()->orderBy('permiso')->pluck('permiso')->all()];
            $rol->concesiones()->delete();
            $rol->delete();
            Auditoria::registrar('rol.eliminado', $rol, $antes);
        });
    }

    /** Guarda la matriz: completa dependencias, impide delegar lo ajeno y no pisa cambios de otra persona. */
    public function guardarPermisos(User $actor, Role $rol, array $marcados, int $version): void
    {
        $this->enTransaccion($actor, $rol, 'update', function (Role $rol, User $actor) use ($marcados, $version) {
            if ($rol->version !== $version) {
                throw ValidationException::withMessages(['version' => 'Otra persona cambió este rol mientras lo editabas. Revisa los permisos actuales y vuelve a guardar.']);
            }

            $catalogo = array_keys(config('permisos'));
            // Las claves que ya no están en el catálogo no se tocan.
            $actuales = $rol->concesiones()->whereIn('permiso', $catalogo)->orderBy('permiso')->pluck('permiso')->all();
            $finales = $this->conDependencias($marcados);

            // La política ya garantiza que todo lo actual es delegable: solo hay que mirar lo que queda.
            foreach ($finales as $permiso) {
                if (! $actor->tienePermiso($permiso)) {
                    throw new AuthorizationException('No puedes conceder un permiso que no tienes.');
                }
            }

            if ($finales === $actuales) {
                return;
            }

            $rol->concesiones()->whereIn('permiso', array_diff($actuales, $finales))->delete();
            DB::table('role_permissions')->insert(array_values(array_map(
                fn (string $permiso) => ['role_id' => $rol->id, 'permiso' => $permiso],
                array_diff($finales, $actuales),
            )));
            $rol->increment('version');
            Auditoria::registrar('rol.permisos_cambiados', $rol, ['nombre' => $rol->nombre, 'permisos' => $actuales], ['permisos' => $finales]);
        });
    }

    /** @return list<string> Las claves más todas las que necesitan, ordenadas. */
    private function conDependencias(array $claves): array
    {
        $todas = [];

        while ($claves) {
            $clave = array_pop($claves);

            if (! isset($todas[$clave])) {
                $todas[$clave] = true;
                array_push($claves, ...config('permisos')[$clave]['depende']);
            }
        }

        ksort($todas);

        return array_keys($todas);
    }

    private function enTransaccion(User $actor, ?Role $rol, string $habilidad, Closure $cambio): mixed
    {
        try {
            return DB::transaction(function () use ($actor, $rol, $habilidad, $cambio) {
                // Primer bloqueo de toda escritura de Acceso: serializa la administración.
                Role::where('clave', Role::SUPERADMIN)->lockForUpdate()->sole();

                // Actor y permisos se releen: pudieron revocarse después de entrar la petición.
                $actor = User::withTrashed()->findOrFail($actor->id);
                $actor->olvidarPermisos();
                $rol = $rol ? Role::lockForUpdate()->findOrFail($rol->id) : null;
                Gate::forUser($actor)->authorize($habilidad, $rol ?? []);

                return $cambio($rol, $actor);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un rol con ese nombre.']);
        }
    }
}
