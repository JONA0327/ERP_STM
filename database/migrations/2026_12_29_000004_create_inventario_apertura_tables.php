<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Apertura de inventario. Las partidas y movimientos son los mismos que usarán las compras. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_aperturas', function (Blueprint $table) {
            $table->id();
            $table->string('estado', 20)->default('borrador');
            // Solo se llena al aplicar: el índice único impide dos aperturas vigentes.
            $table->string('alcance_aplicado', 20)->nullable()->unique();
            $table->date('fecha_conteo');
            $table->date('fecha_corte');
            $table->string('observaciones', 500)->nullable();
            $table->string('archivo_nombre', 150);
            $table->string('archivo_ruta');
            $table->char('archivo_sha256', 64);
            $table->char('huella_aprobada', 64)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('cargada_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('aplicada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('aprobada_at')->nullable();
            $table->timestamp('aplicada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventario_apertura_filas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apertura_id')->constrained('inventario_aperturas')->restrictOnDelete();
            $table->unsignedInteger('fila');
            $table->json('datos');
            // Asignación manual y exclusión: para renglones sin No. Parte (fase 3).
            $table->foreignId('producto_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('excluida_motivo')->nullable();
            $table->foreignId('excluida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['apertura_id', 'fila']);
        });

        Schema::create('inventario_partidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained()->restrictOnDelete();
            $table->foreignId('apertura_fila_id')->nullable()->unique()->constrained('inventario_apertura_filas')->restrictOnDelete();
            $table->string('origen', 20);
            $table->string('lote', 100)->nullable();
            $table->string('pedimento', 100)->nullable();
            $table->date('fecha_aduana')->nullable();
            $table->unsignedSmallInteger('anio_aduana')->nullable();
            $table->string('factura_folio', 100)->nullable();
            $table->date('fecha_factura')->nullable();
            $table->decimal('cantidad_original', 14, 4);
            $table->decimal('cantidad_disponible', 14, 4);
            $table->bigInteger('importe_original_centavos')->nullable();
            $table->bigInteger('importe_disponible_centavos')->nullable();
            $table->decimal('costo_unitario_mxn', 18, 6)->nullable();
            $table->string('costo_origen', 20)->nullable();
            $table->boolean('reservada')->default(false);
            $table->timestamps();
            $table->index(['producto_id', 'fecha_aduana']);
        });

        Schema::create('inventario_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partida_id')->constrained('inventario_partidas')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->decimal('cantidad', 14, 4);
            $table->bigInteger('importe_centavos')->nullable();
            $table->date('fecha_efectiva');
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('clave_idempotencia', 100)->unique();
            $table->foreignId('revierte_id')->nullable()->unique()->constrained('inventario_movimientos')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // Laravel no declara CHECK y SQLite no permite añadirlos después.
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE inventario_partidas ADD CONSTRAINT partidas_cantidades CHECK (cantidad_original > 0 AND cantidad_disponible >= 0 AND cantidad_disponible <= cantidad_original)');
            DB::statement('ALTER TABLE inventario_movimientos ADD CONSTRAINT movimientos_cantidad CHECK (cantidad <> 0)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inventario_partidas') && DB::table('inventario_partidas')->exists()) {
            throw new RuntimeException('Hay existencias registradas: no se borran las tablas de inventario.');
        }

        Schema::dropIfExists('inventario_movimientos');
        Schema::dropIfExists('inventario_partidas');
        Schema::dropIfExists('inventario_apertura_filas');
        Schema::dropIfExists('inventario_aperturas');
    }
};
