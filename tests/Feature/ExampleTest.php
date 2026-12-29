<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_y_panel(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('ERP STM');

        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertNotNull($user->fresh()->ultima_conexion);
        $this->get('/dashboard')->assertOk()->assertSee($user->name);
        $this->get('/seccion/productos')->assertForbidden();

        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->get('/seccion/productos')->assertOk()->assertSee('en construcción');
        foreach (['existencias', 'proveedores', 'catalogo-productos', 'clientes', 'agentes', 'recetas', 'consultar-ensambles'] as $seccion) {
            $this->get("/seccion/$seccion")->assertOk()->assertSee('<details  open', false);
        }
        $this->get('/administracion/roles')->assertOk()->assertSee('Roles y Permisos');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
