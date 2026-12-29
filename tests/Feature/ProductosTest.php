<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductosTest extends TestCase
{
    use RefreshDatabase;

    private const LISTA = '/inventario/productos';

    /** Cuenta con exactamente estos permisos de inventario. */
    private function con(string ...$permisos): User
    {
        $rol = Role::create(['nombre' => 'Rol '.uniqid()]);

        foreach ($permisos as $permiso) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "inventario.$permiso"]);
        }

        $user = User::factory()->create();
        $user->roles()->attach($rol);

        return $user;
    }

    private function editor(string ...$extra): User
    {
        return $this->con('productos.ver', 'productos.consultar', 'productos.crear', 'productos.editar', 'productos.desactivar', ...$extra);
    }

    private function datos(array $cambios = []): array
    {
        return [...['categoria' => 'Componente', 'no_parte' => 'A-001', 'descripcion' => 'Reductor UI 40'], ...$cambios];
    }

    public function test_sin_permiso_no_se_entra_ni_se_escribe(): void
    {
        $producto = Producto::create($this->datos());
        $this->actingAs($this->con());

        foreach ([self::LISTA, self::LISTA.'/crear', self::LISTA."/{$producto->id}", self::LISTA."/{$producto->id}/editar"] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(self::LISTA, $this->datos(['no_parte' => 'B']))->assertForbidden();
        $this->put(self::LISTA."/{$producto->id}", $this->datos(['version' => 1]))->assertForbidden();
        $this->patch(self::LISTA."/{$producto->id}/estado", ['activo' => 0])->assertForbidden();
        $this->assertSame(1, Producto::count());
        $this->assertTrue($producto->fresh()->activo);
    }

    public function test_alta_guarda_normaliza_y_audita(): void
    {
        $this->actingAs($this->editor('costos.ver', 'costos.consultar', 'costos.editar'));

        $this->post(self::LISTA, $this->datos([
            'relacion' => '1:30', 'clave_unidad_sat' => 'h87', 'usa_lote' => '1',
            'moneda_costo' => 'MXN', 'costo_compra' => '150.50', 'moneda_precio' => 'USD', 'precio_lista' => '20',
        ]))->assertRedirect();

        $producto = Producto::sole();
        $this->assertSame(['1:30', 'H87', true, false, '150.5000', '150.5000', '20.0000'], [
            $producto->relacion, $producto->clave_unidad_sat, $producto->usa_lote, $producto->usa_pedimento,
            $producto->costo_compra, $producto->costo_compra_mxn, $producto->precio_lista,
        ]);
        $this->assertSame('150.5000', Auditoria::where('accion', 'producto.creado')->sole()->despues['costo_compra']);
    }

    public function test_en_pesos_el_formulario_completa_el_importe_que_falte(): void
    {
        $this->actingAs($this->editor('costos.ver', 'costos.consultar', 'costos.editar'));

        $this->post(self::LISTA, $this->datos(['moneda_costo' => 'MXN', 'costo_compra' => '', 'costo_compra_mxn' => '200']));

        $this->assertSame(['200.0000', '200.0000'], [Producto::sole()->costo_compra, Producto::sole()->costo_compra_mxn]);
    }

    public function test_el_formulario_muestra_los_26_campos_y_sin_permiso_de_costos_solo_faltan_los_tres_de_costo(): void
    {
        $campos = array_keys(Producto::CAMPOS);

        $this->actingAs(User::factory()->superadmin()->create());
        $html = $this->get(self::LISTA.'/crear')->assertOk()->getContent();
        $this->assertSame([], array_values(array_filter($campos, fn ($c) => ! str_contains($html, "name=\"$c\""))));

        $this->actingAs($this->editor());
        $html = $this->get(self::LISTA.'/crear')->getContent();
        $this->assertSame(Producto::CAMPOS_COSTO, array_values(array_filter($campos, fn ($c) => ! str_contains($html, "name=\"$c\""))));
    }

    public function test_el_detalle_muestra_los_26_campos_y_las_tarjetas_no_omiten_ninguno(): void
    {
        $agrupados = collect(Producto::SECCIONES)->flatMap(fn (array $s) => $s[1])->flatMap(fn (array $fila) => $fila[1])->all();
        $this->assertEqualsCanonicalizing(array_keys(Producto::CAMPOS), $agrupados);

        $producto = Producto::create($this->datos());
        $respuesta = $this->actingAs(User::factory()->superadmin()->create())->get(self::LISTA."/{$producto->id}");

        foreach (Producto::ETIQUETAS as $etiqueta) {
            $respuesta->assertSee('<dt>'.e($etiqueta).'</dt>', false);
        }
    }

    public function test_alta_rechaza_datos_invalidos(): void
    {
        Producto::create($this->datos());
        $this->actingAs($this->editor());

        $this->post(self::LISTA, $this->datos())->assertSessionHasErrors('no_parte');
        $this->post(self::LISTA, [])->assertSessionHasErrors(['categoria', 'no_parte', 'descripcion']);
        $this->post(self::LISTA, $this->datos([
            'no_parte' => 'B', 'categoria' => 'Otra', 'clave_prod_sat' => '123', 'precio_lista' => '1,5',
        ]))->assertSessionHasErrors(['categoria', 'clave_prod_sat', 'precio_lista']);
        $this->post(self::LISTA, $this->datos(['no_parte' => 'C', 'precio_lista' => '10']))->assertSessionHasErrors('moneda_precio');
        $this->assertSame(1, Producto::count());
    }

    public function test_los_costos_no_se_ven_ni_se_tocan_sin_permiso(): void
    {
        $producto = Producto::create($this->datos(['moneda_costo' => 'USD', 'costo_compra' => '1234.5678', 'moneda_precio' => 'USD', 'precio_lista' => '999.0000']));
        $this->actingAs($this->editor());

        foreach ([self::LISTA."/{$producto->id}", self::LISTA."/{$producto->id}/editar", self::LISTA.'/crear'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('1234.5678')->assertDontSee('Costo Compra');
        }

        $this->get(self::LISTA."/{$producto->id}")->assertSee('999.0000');
        $this->put(self::LISTA."/{$producto->id}", $this->datos(['version' => 1, 'costo_compra' => '1', 'descripcion' => 'Nueva']));

        $this->assertSame(['Nueva', '1234.5678'], [$producto->fresh()->descripcion, $producto->fresh()->costo_compra]);
        // Lo que la petición no envía se conserva; lo que envía vacío se vacía.
        $this->assertSame('999.0000', $producto->fresh()->precio_lista);
        $this->put(self::LISTA."/{$producto->id}", $this->datos(['version' => 2, 'precio_lista' => '', 'moneda_precio' => '']));
        $this->assertNull($producto->fresh()->precio_lista);
        $producto->forceFill(['moneda_precio' => 'USD', 'precio_lista' => '999.0000'])->save();

        $this->actingAs($this->editor('costos.ver', 'costos.consultar'))
            ->get(self::LISTA."/{$producto->id}")->assertSee('1234.5678')->assertSee('Costo Compra');
    }

    public function test_una_edicion_sobre_datos_viejos_se_rechaza(): void
    {
        $producto = Producto::create($this->datos());
        $this->actingAs($this->editor());
        $url = self::LISTA."/{$producto->id}";

        $this->put($url, $this->datos(['version' => 1, 'descripcion' => 'Primera']))->assertSessionHasNoErrors();
        $this->put($url, $this->datos(['version' => 1, 'descripcion' => 'Segunda']))->assertSessionHasErrors('version');

        $this->assertSame(['Primera', 2], [$producto->fresh()->descripcion, $producto->fresh()->version]);
        $this->assertSame(1, Auditoria::where('accion', 'producto.editado')->count());
    }

    public function test_se_desactiva_y_reactiva_sin_borrar(): void
    {
        $producto = Producto::create($this->datos());
        $this->actingAs($this->editor());
        $url = self::LISTA."/{$producto->id}/estado";

        $this->patch($url, ['activo' => 0])->assertRedirect();
        $this->patch($url, ['activo' => 0]);
        $this->assertFalse($producto->fresh()->activo);
        $this->assertSame(1, Auditoria::where('accion', 'producto.desactivado')->count());

        $this->get(self::LISTA.'?estado=inactivo')->assertSee('A-001');
        $this->get(self::LISTA.'?estado=activo')->assertDontSee('A-001');
        $this->actingAs($this->con('productos.ver', 'productos.consultar', 'productos.editar'))->patch($url, ['activo' => 1])->assertForbidden();

        $this->actingAs($this->editor())->patch($url, ['activo' => 1]);
        $this->assertTrue($producto->fresh()->activo);
        $this->delete(self::LISTA."/{$producto->id}")->assertMethodNotAllowed();
    }

    public function test_la_lista_ofrece_solo_las_acciones_permitidas(): void
    {
        $producto = Producto::create($this->datos());
        $ver = 'href="'.url(self::LISTA."/{$producto->id}").'"';
        $editar = 'href="'.url(self::LISTA."/{$producto->id}/editar").'"';

        $this->actingAs($this->editor())->get(self::LISTA)
            ->assertSee('Acciones')->assertSee($ver, false)->assertSee($editar, false)->assertSee('Desactivar A-001')->assertDontSee('Eliminar');

        $this->actingAs($this->con('productos.ver', 'productos.consultar'))->get(self::LISTA)
            ->assertSee($ver, false)->assertDontSee($editar, false)->assertDontSee('Desactivar A-001');

        // Desde la lista se vuelve a la lista.
        $this->actingAs($this->editor())->from(self::LISTA.'?q=A')
            ->patch(self::LISTA."/{$producto->id}/estado", ['activo' => 0])->assertRedirect(self::LISTA.'?q=A');
    }

    public function test_la_lista_busca_filtra_pagina_y_no_crece_en_consultas(): void
    {
        $crear = fn (int $n, array $extra = []) => Producto::create($this->datos([...['no_parte' => sprintf('P-%03d', $n)], ...$extra]));
        $crear(1, ['familia' => 'RMI']);
        $crear(2, ['categoria' => 'Equipo', 'descripcion' => 'Motor trifásico']);
        // Con todos los botones por fila, las consultas tampoco deben crecer.
        $this->actingAs($this->editor());

        $this->get(self::LISTA.'?q=trif')->assertSee('P-002')->assertDontSee('P-001');
        $this->get(self::LISTA.'?q=P-001')->assertSee('P-001')->assertDontSee('P-002');
        $this->get(self::LISTA.'?categoria=Equipo')->assertSee('P-002')->assertDontSee('P-001');
        $this->get(self::LISTA.'?familia=RMI')->assertSee('P-001')->assertDontSee('P-002');
        $this->get(self::LISTA.'?q[]=x&categoria[]=y')->assertOk();

        $contar = function () {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(self::LISTA)->assertOk();

            return count(DB::getQueryLog());
        };
        $antes = $contar();

        foreach (range(3, 25) as $n) {
            $crear($n);
        }

        $this->assertSame($antes, $contar());
        $this->get(self::LISTA)->assertSee('P-020')->assertDontSee('P-021');
    }

    public function test_el_menu_muestra_productos_solo_a_quien_puede_verlos(): void
    {
        $this->actingAs($this->con('productos.ver'))->get('/dashboard')->assertSee('href="'.url(self::LISTA).'"', false);
        $this->actingAs($this->con())->get('/dashboard')->assertDontSee(self::LISTA);
    }
}
