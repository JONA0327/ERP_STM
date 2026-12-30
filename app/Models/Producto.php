<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Producto extends Model
{
    public const AVISO_TRAZABILIDAD = 'No se pueden cambiar: el producto ya tiene movimientos de inventario.';

    public const CATEGORIAS = ['Componente', 'Equipo', 'Accesorio', 'Grupo'];

    public const MONEDAS = ['MXN', 'USD', 'EUR'];

    /** Los 26 campos de la plantilla, en su orden: columna => encabezado. */
    public const CAMPOS = [
        'categoria' => 'Categoria',
        'no_parte' => 'No. Parte',
        'descripcion' => 'Descripcion',
        'tipo_equipo' => 'Tipo de Equipo',
        'familia' => 'Familia',
        'tamano_reductor' => 'Tamaño Reductor',
        'relacion' => 'Relación',
        'kw_motor' => 'KW-Motor',
        'armazon_motor' => 'Armazon-Motor',
        'polos_motor' => 'Polos-Motor',
        'brida' => 'Brida',
        'diametro_salida' => 'Diametro de Salida',
        'potencia_mecanica' => 'Potencia Mecanica',
        'potencia_termica' => 'Potencia Termica',
        'info_adicional_1' => 'Informacion adicional 1',
        'info_adicional_2' => 'Informacion adicional 2',
        'info_adicional_3' => 'Informacion adicional 3',
        'clave_prod_sat' => 'ClaveProdSAT',
        'clave_unidad_sat' => 'ClaveUnidadSAT',
        'usa_lote' => 'UsaLote',
        'usa_pedimento' => 'UsaPedimento',
        'moneda_costo' => 'MonedaCostoCompra',
        'costo_compra' => 'CostoCompra',
        'costo_compra_mxn' => 'CostoCompraMXN',
        'moneda_precio' => 'MonedaPrecioLista',
        'precio_lista' => 'PrecioLista',
    ];

    /** Como se leen en pantalla. Los encabezados de la plantilla (CAMPOS) no cambian. */
    public const ETIQUETAS = [
        'clave_prod_sat' => 'Clave Prod SAT',
        'clave_unidad_sat' => 'Clave Unidad SAT',
        'usa_lote' => 'Usa Lote',
        'usa_pedimento' => 'Usa Pedimento',
        'moneda_costo' => 'Moneda Costo Compra',
        'costo_compra' => 'Costo Compra',
        'costo_compra_mxn' => 'Costo Compra MXN',
        'moneda_precio' => 'Moneda Precio Lista',
        'precio_lista' => 'Precio Lista',
    ] + self::CAMPOS;

    /**
     * Cómo se agrupan en el alta, la edición y el detalle: tarjeta => [ayuda para capturar, filas].
     * Cada fila junta campos relacionados e indica cuántas columnas ocupa.
     */
    public const SECCIONES = [
        'Identificación' => ['Lo mínimo para dar de alta el producto.', [
            [4, ['categoria', 'no_parte', 'descripcion']],
        ]],
        'Características' => ['Reductor, motor, salida y potencia.', [
            [4, ['tipo_equipo', 'familia', 'tamano_reductor', 'relacion']],
            [3, ['kw_motor', 'armazon_motor', 'polos_motor']],
            [4, ['brida', 'diametro_salida', 'potencia_mecanica', 'potencia_termica']],
        ]],
        'Costo de compra' => ['En MXN, Costo Compra y Costo Compra MXN son el mismo importe.', [
            [3, self::CAMPOS_COSTO],
        ]],
        'Precio de lista' => ['Si capturas un precio, elige su moneda.', [
            [3, ['moneda_precio', 'precio_lista']],
        ]],
        'Datos fiscales y control' => ['Claves del SAT y cómo se controla.', [
            [4, ['clave_prod_sat', 'clave_unidad_sat', 'usa_lote', 'usa_pedimento']],
        ]],
        'Información adicional' => ['Notas libres.', [
            [1, ['info_adicional_1', 'info_adicional_2', 'info_adicional_3']],
        ]],
    ];

    /** Solo visibles con 'inventario.costos.consultar'. */
    public const CAMPOS_COSTO = ['moneda_costo', 'costo_compra', 'costo_compra_mxn'];

    /**
     * Desde su primer movimiento, UsaLote y UsaPedimento quedan fijos aunque el saldo vuelva a cero.
     * Cada partida nace con un movimiento y nunca se borra. Al existir facturación, sumar aquí sus renglones.
     *
     * @param  list<int>  $ids
     * @return array<int, int> Id => posición, solo de los que ya quedaron fijos.
     */
    public static function conTrazabilidadFija(array $ids): array
    {
        return array_flip(DB::table('inventario_partidas')->whereIn('producto_id', $ids)->distinct()->pluck('producto_id')->all());
    }

    public function trazabilidadFija(): bool
    {
        return $this->exists && isset(self::conTrazabilidadFija([$this->id])[$this->id]);
    }

    public function getFillable(): array
    {
        return array_keys(self::CAMPOS);
    }

    protected function casts(): array
    {
        return [
            'usa_lote' => 'boolean',
            'usa_pedimento' => 'boolean',
            'costo_compra' => 'decimal:4',
            'costo_compra_mxn' => 'decimal:4',
            'precio_lista' => 'decimal:4',
            'activo' => 'boolean',
            'version' => 'integer',
        ];
    }
}
