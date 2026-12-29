<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Carga inicial de existencias. Se asigna solo desde las acciones, nunca desde la petición. */
class Apertura extends Model
{
    protected $table = 'inventario_aperturas';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha_conteo' => 'date', 'fecha_corte' => 'date', 'version' => 'integer'];
    }

    public function filas(): HasMany
    {
        return $this->hasMany(AperturaFila::class)->orderBy('fila');
    }

    public function cargadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cargada_por')->withTrashed();
    }
}
