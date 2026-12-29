<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductosBaseTest extends TestCase
{
    use RefreshDatabase;

    /** Encabezados de Plantilla_Productos.xlsx, en su orden. */
    private const PLANTILLA = [
        'Categoria', 'No. Parte', 'Descripcion', 'Tipo de Equipo', 'Familia', 'Tamaño Reductor', 'Relación',
        'KW-Motor', 'Armazon-Motor', 'Polos-Motor', 'Brida', 'Diametro de Salida', 'Potencia Mecanica',
        'Potencia Termica', 'Informacion adicional 1', 'Informacion adicional 2', 'Informacion adicional 3',
        'ClaveProdSAT', 'ClaveUnidadSAT', 'UsaLote', 'UsaPedimento', 'MonedaCostoCompra', 'CostoCompra',
        'CostoCompraMXN', 'MonedaPrecioLista', 'PrecioLista',
    ];

    private function datos(): array
    {
        $datos = array_fill_keys(array_keys(Producto::CAMPOS), 'x');

        return [...$datos,
            'categoria' => 'Componente', 'no_parte' => '0012-A', 'descripcion' => 'Reductor', 'relacion' => '1:30',
            'clave_prod_sat' => '26111500', 'clave_unidad_sat' => 'H87', 'usa_lote' => true, 'usa_pedimento' => false,
            'moneda_costo' => 'EUR', 'costo_compra' => '1234.5678', 'costo_compra_mxn' => '9999999999.9999',
            'moneda_precio' => 'USD', 'precio_lista' => '0.1000',
        ];
    }

    public function test_se_conservan_los_26_campos_de_la_plantilla(): void
    {
        $this->assertSame(self::PLANTILLA, array_values(Producto::CAMPOS));
        $this->assertCount(26, Producto::CAMPOS);
        $this->assertTrue(Schema::hasColumns('productos', array_keys(Producto::CAMPOS)));

        $datos = $this->datos();
        $leido = Producto::findOrFail(Producto::create($datos)->id);

        foreach ($datos as $columna => $valor) {
            $this->assertSame($valor, $leido->$columna, $columna);
        }

        $this->assertTrue($leido->activo);
        $this->assertSame(1, $leido->version);
    }

    public function test_el_numero_de_parte_no_se_repite(): void
    {
        Producto::create($this->datos());

        $this->expectException(UniqueConstraintViolationException::class);
        Producto::create($this->datos());
    }

    public function test_los_permisos_de_productos_nacen_denegados(): void
    {
        $user = User::factory()->create();

        foreach (['inventario.productos.consultar', 'inventario.productos.importar', 'inventario.costos.consultar'] as $permiso) {
            $this->assertArrayHasKey($permiso, config('permisos'));
            $this->assertFalse($user->can($permiso), $permiso);
        }
    }

    public function test_la_auditoria_guarda_los_campos_y_oculta_costos_a_quien_no_puede_verlos(): void
    {
        $auditor = User::factory()->create();
        $rol = Role::create(['nombre' => 'Auditor']);
        $rol->concesiones()->insert([['role_id' => $rol->id, 'permiso' => 'acceso.auditoria.ver'], ['role_id' => $rol->id, 'permiso' => 'acceso.auditoria.consultar']]);
        $auditor->roles()->attach($rol);

        $producto = Producto::create($this->datos());
        Auditoria::registrar('producto.creado', $producto, despues: $producto->only([...array_keys(Producto::CAMPOS), 'activo']));

        $this->assertCount(27, Auditoria::sole()->despues);
        $this->assertSame('producto', Auditoria::sole()->sujeto_tipo);

        $this->actingAs($auditor)->get('/administracion/auditoria')->assertOk()
            ->assertSee('0012-A')->assertSee('precio_lista')->assertDontSee('1234.5678')->assertDontSee('costo_compra');

        $this->actingAs(User::factory()->superadmin()->create())->get('/administracion/auditoria')->assertSee('1234.5678');
    }
}
