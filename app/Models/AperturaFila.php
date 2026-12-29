<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Renglón del archivo tal como se capturó; de aquí saldrá su partida. */
class AperturaFila extends Model
{
    public $timestamps = false;

    protected $table = 'inventario_apertura_filas';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['datos' => 'array', 'fila' => 'integer'];
    }
}
