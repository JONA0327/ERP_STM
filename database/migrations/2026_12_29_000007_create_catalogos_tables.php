<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Catálogos de proveedores y clientes, y el rol que identifica a los agentes de ventas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            // Identifica el envío del formulario: repetirlo no duplica el alta.
            $table->uuid('envio')->nullable()->unique();
            $table->string('nombre', 200);
            $table->char('moneda_base', 3);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->uuid('envio')->nullable()->unique();
            // Evita que un formulario viejo pise cambios posteriores.
            $table->unsignedInteger('version')->default(1);
            $table->string('alias', 100);
            $table->string('nombre', 254);
            $table->string('rfc', 13)->index();
            $table->char('regimen_fiscal', 3);
            $table->string('uso_cfdi', 4);
            $table->char('codigo_postal', 5);
            $table->string('calle', 150);
            $table->string('numero_exterior', 30);
            $table->string('numero_interior', 30)->nullable();
            $table->string('colonia', 150);
            $table->string('localidad', 150)->nullable();
            $table->string('municipio', 150);
            $table->string('estado', 100);
            $table->string('pais', 100);
            $table->char('moneda_base', 3);
            $table->foreignId('agente_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // Un rol ya creado como «vendedor» se normaliza: el código compara el nombre exacto.
        if (DB::table('roles')->whereRaw('LOWER(nombre) = ?', ['vendedor'])->exists()) {
            DB::table('roles')->whereRaw('LOWER(nombre) = ?', ['vendedor'])->update(['nombre' => 'Vendedor']);
        } else {
            DB::table('roles')->insert(['nombre' => 'Vendedor', 'descripcion' => 'Agentes de ventas.', 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['clientes', 'proveedores'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('Hay registros en los catálogos: no se borran las tablas.');
            }
        }

        // El rol Vendedor se conserva: puede tener usuarios y permisos.
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('proveedores');
    }
};
