<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cada usuario tiene un solo rol y puede recibir permisos adicionales propios. */
return new class extends Migration
{
    public function up(): void
    {
        // No se elige por nadie qué rol conservar: hay que resolverlo antes.
        if (DB::table('role_user')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Hay usuarios con más de un rol. Déjales uno y vuelve a migrar.');
        }

        Schema::table('role_user', fn (Blueprint $table) => $table->unique('user_id'));

        Schema::create('user_permissions', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('permiso', 100);
            $table->primary(['user_id', 'permiso']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('user_permissions') && DB::table('user_permissions')->exists()) {
            throw new RuntimeException('Hay permisos adicionales concedidos: retíralos antes de revertir.');
        }

        Schema::dropIfExists('user_permissions');
        Schema::table('role_user', fn (Blueprint $table) => $table->dropUnique(['user_id']));
    }
};
