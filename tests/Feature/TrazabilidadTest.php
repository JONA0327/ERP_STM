<?php

namespace Tests\Feature;

use App\Actions\Inventario\ImportarProductos;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** UsaLote y UsaPedimento quedan fijos desde el primer movimiento de inventario. */
class TrazabilidadTest extends TestCase
{
    use RefreshDatabase;

    private function producto(bool $conMovimiento, float $disponible = 0): Producto
    {
        $producto = Producto::create(['categoria' => 'Componente', 'no_parte' => 'A-'.uniqid(), 'descripcion' => 'Pieza']);

        if ($conMovimiento) {
            DB::table('inventario_partidas')->insert(['producto_id' => $producto->id, 'origen' => 'INVENTARIO_INICIAL', 'cantidad_original' => 3, 'cantidad_disponible' => $disponible]);
        }

        return $producto->refresh();
    }

    private function datos(Producto $producto, array $cambios): array
    {
        return ['categoria' => 'Componente', 'no_parte' => $producto->no_parte, 'descripcion' => 'Pieza', 'version' => $producto->version, ...$cambios];
    }

    public function test_con_movimientos_no_cambian_las_banderas_aunque_el_saldo_sea_cero(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $producto = $this->producto(true, 0);
        $url = "/inventario/productos/$producto->id";

        foreach (['usa_lote', 'usa_pedimento'] as $campo) {
            $this->put($url, $this->datos($producto, [$campo => 1]))->assertSessionHasErrors($campo);
            $this->assertFalse($producto->refresh()->$campo);
        }

        // Los demás campos sí se editan, con las banderas enviadas igual o sin enviar.
        $this->put($url, $this->datos($producto, ['descripcion' => 'Nueva', 'usa_lote' => 0]))->assertSessionHasNoErrors();
        $this->put($url, $this->datos($producto->refresh(), ['descripcion' => 'Otra']))->assertSessionHasNoErrors();
        $this->assertSame('Otra', $producto->refresh()->descripcion);

        $this->get("$url/editar")->assertOk()
            ->assertSee('No se pueden cambiar: el producto ya tiene movimientos de inventario.')
            ->assertDontSee('name="usa_lote"', false);
    }

    public function test_sin_movimientos_si_cambian(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $producto = $this->producto(false);

        $this->put("/inventario/productos/$producto->id", $this->datos($producto, ['usa_lote' => 1, 'usa_pedimento' => 1]))->assertSessionHasNoErrors();
        $this->assertTrue($producto->refresh()->usa_lote && $producto->usa_pedimento);
        $this->get("/inventario/productos/$producto->id/editar")->assertSee('name="usa_lote"', false);
    }

    public function test_la_importacion_respeta_el_bloqueo(): void
    {
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin);
        $con = $this->producto(true);
        $sin = $this->producto(false);
        $fila = fn (Producto $p, mixed $lote) => [...array_fill_keys(array_keys(Producto::CAMPOS), null), 'categoria' => 'Componente', 'no_parte' => $p->no_parte, 'descripcion' => 'Cambiada', 'usa_lote' => $lote];

        $resultado = DB::transaction(fn () => app(ImportarProductos::class)->analizar($admin, [2 => $fila($con, 'Si'), 3 => $fila($sin, 'Si'), 4 => $fila($this->producto(true), 'No')]));

        $this->assertSame(['error', 'actualizar', 'actualizar'], array_column($resultado, 'accion'));
        $this->assertStringContainsString('ya tiene movimientos', implode(' ', $resultado[2]['errores']));
    }
}
