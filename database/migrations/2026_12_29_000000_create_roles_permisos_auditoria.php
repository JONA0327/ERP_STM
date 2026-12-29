<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Solo añade. users.rol se conserva sin uso hasta una migración posterior (ver docs/implementaciones).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deshabilitado_at')->nullable();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            // Solo los roles del sistema tienen clave; única: no puede haber dos superadministradores.
            $table->string('clave', 30)->nullable()->unique();
            $table->string('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // Sin cascadas: nada de lo asignado desaparece por borrar un usuario o un rol.
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->string('permiso', 100);
            $table->primary(['role_id', 'permiso']);
        });

        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('accion', 60);
            $table->string('sujeto_tipo', 40);
            $table->unsignedBigInteger('sujeto_id')->nullable();
            $table->json('antes')->nullable();
            $table->json('despues')->nullable();
            $table->string('motivo')->nullable();
            // useCurrent evita que MariaDB le ponga ON UPDATE y reescriba la fecha del evento.
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['sujeto_tipo', 'sujeto_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });

        DB::table('roles')->insert([
            'nombre' => 'Superadministrador',
            'clave' => 'superadmin',
            'descripcion' => 'Acceso total al sistema.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deshabilitado_at', 'deleted_at']);
        });
    }
};
