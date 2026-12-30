<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fecha de embarque: criterio de antigüedad PEPS. Opcional; las partidas anteriores quedan sin ella. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_partidas', fn (Blueprint $table) => $table->date('fecha_embarque')->nullable()->after('pedimento'));
    }

    public function down(): void
    {
        if (DB::table('inventario_partidas')->whereNotNull('fecha_embarque')->exists()) {
            throw new RuntimeException('Hay fechas de embarque capturadas: no se borra la columna.');
        }

        Schema::table('inventario_partidas', fn (Blueprint $table) => $table->dropColumn('fecha_embarque'));
    }
};
