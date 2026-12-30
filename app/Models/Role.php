<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

#[Fillable(['nombre', 'descripcion', 'activo'])]
class Role extends Model
{
    public const SUPERADMIN = 'superadmin';

    /** Identifica a los agentes de ventas por su nombre: por eso no se renombra ni se elimina. */
    public const VENDEDOR = 'Vendedor';

    protected static function booted(): void
    {
        $proteger = function (Role $rol) {
            if ($rol->getOriginal('clave') === self::SUPERADMIN) {
                throw new LogicException('El rol Superadministrador no se puede modificar ni eliminar.');
            }
        };

        static::updating($proteger);
        static::deleting($proteger);
    }

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Claves de permiso concedidas al rol (catálogo en config/permisos.php). */
    public function concesiones(): Builder
    {
        return DB::table('role_permissions')->where('role_id', $this->id);
    }
}
