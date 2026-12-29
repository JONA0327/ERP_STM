<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use LogicException;

/** Registro único de cambios sensibles. Solo se inserta, y siempre dentro de la transacción del cambio. */
class Auditoria extends Model
{
    public const UPDATED_AT = null;

    /** Lista blanca: lo que no está aquí (contraseñas, tokens…) nunca se guarda. */
    private const CAMPOS = ['name', 'email', 'nombre', 'descripcion', 'activo', 'roles', 'permisos', 'deshabilitado_at', 'deleted_at'];

    protected $table = 'auditorias';

    protected static function booted(): void
    {
        $inmutable = fn () => throw new LogicException('La auditoría no se modifica ni se borra.');

        static::updating($inmutable);
        static::deleting($inmutable);
    }

    protected function casts(): array
    {
        return ['antes' => 'array', 'despues' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public static function registrar(string $accion, Model $sujeto, ?array $antes = null, ?array $despues = null, ?string $motivo = null): void
    {
        static::forceCreate([
            'actor_id' => auth()->id(),
            'accion' => $accion,
            'sujeto_tipo' => $sujeto->getMorphClass(),
            'sujeto_id' => $sujeto->getKey(),
            'antes' => $antes === null ? null : Arr::only($antes, self::CAMPOS),
            'despues' => $despues === null ? null : Arr::only($despues, self::CAMPOS),
            'motivo' => $motivo,
        ]);
    }
}
