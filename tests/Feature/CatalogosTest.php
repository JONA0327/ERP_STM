<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogosTest extends TestCase
{
    use RefreshDatabase;

    private function vendedor(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('nombre', 'Vendedor')->sole());

        return $user;
    }

    private function datos(User $agente): array
    {
        return ['alias' => 'Ejemplo', 'nombre' => 'INDUSTRIAS DE PRUEBA', 'rfc' => 'ABC010101AB1',
            'regimen_fiscal' => '601', 'uso_cfdi' => 'G03', 'codigo_postal' => '01234', 'calle' => 'Uno',
            'numero_exterior' => '5', 'colonia' => 'Centro', 'municipio' => 'Prueba', 'estado' => 'Querétaro',
            'pais' => 'México', 'moneda_base' => 'USD', 'agente_id' => $agente->id];
    }

    /** MariaDB no reinicia los consecutivos entre pruebas: no se supone el 1. */
    private function id(string $tabla = 'clientes'): int
    {
        return (int) DB::table($tabla)->value('id');
    }

    /** Datos de una edición: incluyen la versión leída, como el formulario. */
    private function edicion(User $agente, array $otros = []): array
    {
        return [...$this->datos($agente), 'version' => DB::table('clientes')->value('version'), ...$otros];
    }

    public function test_cartera_y_permisos(): void
    {
        $uno = $this->vendedor();
        $dos = $this->vendedor();
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->post('/catalogos/clientes', $this->datos($uno))->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/seccion/agentes')->assertSee($uno->name)->assertSee($dos->name);
        $this->get("/catalogos/clientes/{$this->id()}")->assertSee('01234');
        $this->actingAs($uno)->get('/seccion/clientes')->assertForbidden();
        $role = $uno->roles()->sole();
        foreach (['ver', 'consultar', 'editar', 'crear', 'eliminar'] as $permiso) {
            $role->concesiones()->insert(['role_id' => $role->id, 'permiso' => "catalogos.clientes.$permiso"]);
        }
        $this->actingAs($uno->fresh())->get('/seccion/clientes')->assertSee('INDUSTRIAS DE PRUEBA');
        $this->put("/catalogos/clientes/{$this->id()}", $this->edicion($dos))->assertForbidden();
        $this->actingAs($dos)->get('/seccion/clientes')->assertDontSee('INDUSTRIAS DE PRUEBA');
        $this->get("/catalogos/clientes/{$this->id()}")->assertNotFound();
        $this->delete("/catalogos/clientes/{$this->id()}")->assertNotFound();
        $this->actingAs($admin)->put("/catalogos/clientes/{$this->id()}", $this->edicion($dos))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clientes', ['agente_id' => $dos->id]);
        $this->delete("/catalogos/clientes/{$this->id()}")->assertRedirect();
        $this->assertSoftDeleted('clientes', ['alias' => 'Ejemplo']);
    }

    public function test_campos_obligatorios_y_vendedor_activo(): void
    {
        $this->actingAs($admin = User::factory()->superadmin()->create());
        $this->get('/catalogos/clientes/nuevo')->assertOk()->assertSee('Régimen fiscal');
        $this->post('/catalogos/clientes', [])->assertSessionHasErrors(['agente_id', 'alias', 'nombre', 'codigo_postal', 'rfc', 'regimen_fiscal', 'uso_cfdi', 'moneda_base']);
        $this->post('/catalogos/clientes', $this->datos($admin))->assertSessionHasErrors('agente_id');
        $v = $this->vendedor();
        $v->forceFill(['deshabilitado_at' => now()])->save();
        $this->post('/catalogos/clientes', $this->datos($v))->assertSessionHasErrors('agente_id');
        $this->assertDatabaseCount('clientes', 0);
    }

    public function test_proveedores(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->post('/catalogos/proveedores', ['nombre' => 'Prueba', 'moneda_base' => 'XXX'])->assertSessionHasErrors('moneda_base');
        $this->post('/catalogos/proveedores', ['nombre' => 'Prueba', 'moneda_base' => 'EUR'])->assertRedirect();
        $this->get('/seccion/proveedores')->assertSee('Prueba');
        $this->get("/catalogos/proveedores/{$this->id('proveedores')}/editar")->assertOk();
        $this->put("/catalogos/proveedores/{$this->id('proveedores')}", ['nombre' => 'Nuevo', 'moneda_base' => 'MXN'])->assertRedirect();
        $this->assertDatabaseHas('proveedores', ['nombre' => 'Nuevo']);
        $this->delete("/catalogos/proveedores/{$this->id('proveedores')}")->assertRedirect();
        $this->assertNotNull(DB::table('proveedores')->value('deleted_at'));
    }

    public function test_el_rol_vendedor_no_se_renombra_ni_se_elimina(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $rol = Role::where('nombre', 'Vendedor')->sole();

        $this->put("/administracion/roles/$rol->id", ['nombre' => 'Ejecutivo'])->assertSessionHasErrors('nombre');
        $this->delete("/administracion/roles/$rol->id")->assertForbidden();
        $this->put("/administracion/roles/$rol->id", ['nombre' => 'Vendedor', 'descripcion' => 'Ventas'])->assertSessionHasNoErrors();
        $this->assertSame('Vendedor', $rol->refresh()->nombre);
    }

    public function test_reasignar_se_audita_y_el_vendedor_deshabilitado_conserva_su_cartera(): void
    {
        [$uno, $dos] = [$this->vendedor(), $this->vendedor()];
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->post('/catalogos/clientes', $this->datos($uno))->assertRedirect();
        $uno->forceFill(['deshabilitado_at' => now()])->save();

        // Editar sin cambiar de agente sigue permitido.
        $this->put("/catalogos/clientes/{$this->id()}", $this->edicion($uno, ['alias' => 'Otro']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clientes', ['alias' => 'Otro', 'agente_id' => $uno->id]);
        $this->put("/catalogos/clientes/{$this->id()}", $this->edicion($dos))->assertSessionHasNoErrors();

        $evento = Auditoria::where('accion', 'cliente.reasignado')->sole();
        $this->assertSame([$uno->id, $dos->id], [$evento->antes['agente_id'], $evento->despues['agente_id']]);
    }

    public function test_un_vendedor_solo_da_de_alta_clientes_propios_y_el_rfc_se_valida(): void
    {
        [$uno, $dos] = [$this->vendedor(), $this->vendedor()];

        foreach (['ver', 'consultar', 'crear'] as $permiso) {
            $uno->roles()->sole()->concesiones()->insert(['role_id' => $uno->roles()->sole()->id, 'permiso' => "catalogos.clientes.$permiso"]);
        }

        $this->actingAs($uno);
        $this->post('/catalogos/clientes', $this->datos($dos))->assertForbidden();
        $this->post('/catalogos/clientes', [...$this->datos($uno), 'rfc' => 'MAL'])->assertSessionHasErrors('rfc');
        $this->post('/catalogos/clientes', [...$this->datos($uno), 'rfc' => 'abc-010101-ab1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clientes', ['rfc' => 'ABC010101AB1', 'agente_id' => $uno->id]);
        // El menú muestra solo lo permitido.
        $this->get('/seccion/clientes')->assertSee('seccion/clientes')->assertDontSee('seccion/proveedores')->assertDontSee('seccion/agentes');
    }

    public function test_un_formulario_viejo_no_deshace_una_reasignacion_y_un_reenvio_no_duplica(): void
    {
        [$uno, $dos] = [$this->vendedor(), $this->vendedor()];
        $this->actingAs(User::factory()->superadmin()->create());
        $alta = [...$this->datos($uno), 'envio' => (string) Str::uuid()];
        $this->post('/catalogos/clientes', $alta)->assertRedirect();
        $this->post('/catalogos/clientes', $alta)->assertRedirect();
        $this->assertDatabaseCount('clientes', 1);

        $viejo = $this->edicion($uno, ['alias' => 'Cambio tardío']);
        $this->put("/catalogos/clientes/{$this->id()}", $this->edicion($dos))->assertSessionHasNoErrors();
        $this->put("/catalogos/clientes/{$this->id()}", $viejo)->assertSessionHasErrors('version');
        $this->assertDatabaseHas('clientes', ['agente_id' => $dos->id, 'alias' => 'Ejemplo']);
    }

    public function test_permisos_concretos_cartera_no_disponible_y_ficha_de_proveedor(): void
    {
        [$uno, $dos] = [$this->vendedor(), $this->vendedor()];
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->post('/catalogos/clientes', $this->datos($dos))->assertRedirect();
        $this->post('/catalogos/proveedores', ['nombre' => 'Prueba', 'moneda_base' => 'MXN'])->assertRedirect();
        $this->get("/catalogos/proveedores/{$this->id('proveedores')}")->assertOk()->assertSee('Prueba');

        $rol = $uno->roles()->sole();
        foreach (['clientes.ver', 'clientes.consultar', 'clientes.ver_todos', 'clientes.editar', 'agentes.ver', 'agentes.consultar'] as $permiso) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "catalogos.$permiso"]);
        }

        $this->actingAs($uno->fresh());
        $this->put("/catalogos/clientes/{$this->id()}", $this->edicion($uno))->assertForbidden();
        $this->delete("/catalogos/clientes/{$this->id()}")->assertForbidden();
        $this->post('/catalogos/proveedores', ['nombre' => 'X', 'moneda_base' => 'MXN'])->assertForbidden();
        $this->assertDatabaseHas('clientes', ['agente_id' => $dos->id, 'deleted_at' => null]);

        $dos->forceFill(['deshabilitado_at' => now()])->save();
        $this->get('/seccion/clientes')->assertSee($dos->name.' (no disponible)');

        // Sin ver_todos no se ve cuántos clientes tiene otro.
        $rol->concesiones()->where('permiso', 'catalogos.clientes.ver_todos')->delete();
        $dos->forceFill(['deshabilitado_at' => null])->save();
        $this->actingAs($uno->fresh())->get('/seccion/agentes')->assertSeeInOrder([e($dos->name), '<td>—</td>'], false);
    }

    public function test_reasignar_sin_ver_todos_regresa_a_la_lista_y_un_guion_no_busca_todo(): void
    {
        [$uno, $dos] = [$this->vendedor(), $this->vendedor()];
        $rol = $uno->roles()->sole();

        foreach (['ver', 'consultar', 'crear', 'reasignar'] as $permiso) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "catalogos.clientes.$permiso"]);
        }

        $this->actingAs($uno);
        $this->post('/catalogos/clientes', $this->datos($uno))->assertRedirect("/catalogos/clientes/{$this->id()}");
        $this->get('/seccion/clientes?q=-')->assertSee('No hay clientes.');
        $this->post('/catalogos/clientes', $this->datos($dos))->assertRedirect('/seccion/clientes');
    }
}
