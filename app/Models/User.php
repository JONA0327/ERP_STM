<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        // El historial apunta a la fila: se elimina de forma lógica, nunca física.
        static::forceDeleting(fn () => throw new LogicException('Las cuentas no se borran físicamente.'));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function activo(): bool
    {
        return $this->deshabilitado_at === null && ! $this->trashed();
    }

    public function esSuperadministrador(): bool
    {
        return $this->activo() && $this->concesiones()->contains('clave', Role::SUPERADMIN);
    }

    public function tienePermiso(string $permiso): bool
    {
        // Con la contraseña sin cambiar no se ejerce ningún permiso.
        return $this->activo() && $this->debe_cambiar_desde === null
            && ($this->esSuperadministrador() || $this->concesiones()->contains('permiso', $permiso));
    }

    /** Una contraseña temporal dura 72 horas. */
    public function temporalVencida(): bool
    {
        return $this->debe_cambiar_desde?->lt(now()->subHours(72)) ?? false;
    }

    public function olvidarPermisos(): void
    {
        request()->attributes->remove("concesiones.{$this->id}");
    }

    /**
     * Roles activos y sus permisos. Se guarda solo durante la petición: revocar surte efecto en la siguiente.
     * Quien cambie roles o permisos y vuelva a comprobarlos en la misma petición debe olvidar el atributo.
     */
    private function concesiones(): Collection
    {
        $clave = "concesiones.{$this->id}";

        if (! request()->attributes->has($clave)) {
            request()->attributes->set($clave, DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->leftJoin('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
                ->where('role_user.user_id', $this->id)
                ->where('roles.activo', true)
                ->get(['roles.clave', 'role_permissions.permiso']));
        }

        return request()->attributes->get($clave);
    }

    /** El correo se guarda siempre en minúsculas. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $email) => Str::lower($email));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'ultima_conexion' => 'datetime',
            'deshabilitado_at' => 'datetime',
            'debe_cambiar_desde' => 'datetime',
        ];
    }
}
