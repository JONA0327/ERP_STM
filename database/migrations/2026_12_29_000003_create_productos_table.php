<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('categoria', 20)->index();
            $numero = $table->string('no_parte', 100)->unique();

            // MariaDB ya compara sin distinguir mayúsculas; SQLite necesita que se le pida.
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $numero->collation('nocase');
            }

            $table->string('descripcion');

            foreach (['tipo_equipo', 'familia', 'tamano_reductor', 'relacion', 'kw_motor', 'armazon_motor', 'polos_motor',
                'brida', 'diametro_salida', 'potencia_mecanica', 'potencia_termica'] as $columna) {
                $table->string($columna)->nullable();
            }

            $table->string('info_adicional_1', 500)->nullable();
            $table->string('info_adicional_2', 500)->nullable();
            $table->string('info_adicional_3', 500)->nullable();
            $table->string('clave_prod_sat', 8)->nullable();
            $table->string('clave_unidad_sat', 3)->nullable();
            $table->boolean('usa_lote')->default(false);
            $table->boolean('usa_pedimento')->default(false);
            $table->string('moneda_costo', 3)->nullable();
            $table->decimal('costo_compra', 14, 4)->nullable();
            $table->decimal('costo_compra_mxn', 14, 4)->nullable();
            $table->string('moneda_precio', 3)->nullable();
            $table->decimal('precio_lista', 14, 4)->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
