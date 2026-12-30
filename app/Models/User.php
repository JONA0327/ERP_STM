<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class, 'agente_id');
    }

    /** Agentes de ventas: cuentas vigentes con el rol Vendedor activo. */
    public function scopeVendedores(Builder $consulta): void
    {
        $consulta->whereNull('deshabilitado_at')
            ->whereHas('roles', fn (Builder $rol) => $rol->where('nombre', Role::VENDEDOR)->where('activo', true));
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

    /** @return list<string> Los permisos propios, aparte de los del rol. */
    public function permisosAdicionales(): array
    {
        return DB::table('user_permissions')->where('user_id', $this->id)->whereIn('permiso', array_keys(config('permisos')))->orderBy('permiso')->pluck('permiso')->all();
    }

    /** @return list<string> Lo que hoy le da su rol, si está activo. */
    public function permisosDeRol(): array
    {
        return $this->concesiones()->where('propio', false)->pluck('permiso')->filter()->values()->all();
    }

    /**
     * Rol activo y sus permisos, más los adicionales. Se guarda solo durante la petición: revocar surte efecto en la siguiente.
     * Quien cambie roles o permisos y vuelva a comprobarlos en la misma petición debe olvidar el atributo.
     */
    private function concesiones(): Collection
    {
        $clave = "concesiones.{$this->id}";

        if (! request()->attributes->has($clave)) {
            $delRol = DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->leftJoin('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
                ->where('role_user.user_id', $this->id)
                ->where('roles.activo', true)
                ->get(['roles.clave', 'role_permissions.permiso'])
                ->map(fn ($fila) => ['clave' => $fila->clave, 'permiso' => $fila->permiso, 'propio' => false]);
            $propios = DB::table('user_permissions')->where('user_id', $this->id)->pluck('permiso')
                ->map(fn ($permiso) => ['clave' => null, 'permiso' => $permiso, 'propio' => true]);

            request()->attributes->set($clave, $delRol->concat($propios));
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
