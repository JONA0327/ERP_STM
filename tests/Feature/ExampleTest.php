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
        $this->get('/dashboard')->assertOk()->assertSee($user->name);
        $this->get('/seccion/productos')->assertOk()->assertSee('en construcción');
        $this->get('/seccion/existencias')->assertOk()->assertSee('<details  open', false);
        foreach (['proveedores', 'catalogo-productos', 'clientes', 'agentes', 'recetas', 'consultar-ensambles'] as $seccion) {
            $this->get("/seccion/$seccion")->assertOk()->assertSee('<details  open', false);
        }
        $this->get('/dashboard')->assertDontSee('Roles y Permisos');
        $this->get('/administracion/roles')->assertForbidden();

        $user->forceFill(['rol' => 'admin'])->save();
        $this->actingAs($user)->get('/administracion/roles')->assertOk()->assertSee('Roles y Permisos');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_registro(): void
    {
        $datos = ['name' => 'Ana López', 'email' => 'ana@example.com', 'password' => 'secreta123', 'rol' => 'admin'];

        $this->get('/register')->assertOk()->assertSee('Confirmar contraseña');
        $this->post('/register', $datos + ['password_confirmation' => 'otra'])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);

        $this->post('/register', $datos + ['password_confirmation' => 'secreta123'])->assertRedirect('/dashboard');

        $user = User::sole();
        $this->assertSame('usuario', $user->rol);
        $this->assertNotNull($user->created_at);
        $this->assertNotNull($user->ultima_conexion);
    }
}
