<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Partida de inventario. Las cantidades solo cambian mediante movimientos. */
class Partida extends Model
{
    protected $table = 'inventario_partidas';

    protected $guarded = ['*'];
}
