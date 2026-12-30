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
    private const CAMPOS = [
        'name', 'email', 'nombre', 'descripcion', 'activo', 'roles', 'permisos', 'deshabilitado_at', 'deleted_at',
        // Producto (ver Producto::CAMPOS; 'descripcion' y 'activo' ya están arriba).
        'categoria', 'no_parte', 'tipo_equipo', 'familia', 'tamano_reductor', 'relacion', 'kw_motor', 'armazon_motor',
        'polos_motor', 'brida', 'diametro_salida', 'potencia_mecanica', 'potencia_termica', 'info_adicional_1',
        'info_adicional_2', 'info_adicional_3', 'clave_prod_sat', 'clave_unidad_sat', 'usa_lote', 'usa_pedimento',
        'moneda_costo', 'costo_compra', 'costo_compra_mxn', 'moneda_precio', 'precio_lista',
        // Apertura de inventario.
        'archivo_nombre', 'archivo_sha256', 'archivo_guardado', 'version', 'observaciones', 'fecha_conteo', 'fecha_corte', 'renglones', 'listos', 'pendientes', 'en_espera', 'con_error',
        'piezas', 'piezas_en_espera', 'importe_centavos', 'estado', 'aplicados', 'aplicados_pendientes', 'sin_existencia', 'partidas', 'productos', 'fecha_embarque',
        // Clientes y proveedores ('nombre' y 'estado' ya están).
        'alias', 'rfc', 'regimen_fiscal', 'uso_cfdi', 'codigo_postal', 'calle', 'numero_exterior', 'numero_interior',
        'colonia', 'localidad', 'municipio', 'pais', 'moneda_base', 'agente_id',
    ];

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
