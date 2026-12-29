<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_registro_publico_esta_cerrado(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
        $this->get('/login')->assertOk()->assertDontSee('/register');
    }

    public function test_el_seeder_no_crea_cuentas_en_produccion(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_el_seeder_crea_el_admin_en_desarrollo(): void
    {
        $this->app['env'] = 'local';
        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertTrue(User::where('email', 'test@example.com')->sole()->esSuperadministrador());
    }

    public function test_contrasena_o_correo_mal_formados_dan_error_de_validacion(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => ['x']])->assertSessionHasErrors('password');
        $this->post('/login', ['email' => ['x'], 'password' => 'password'])->assertSessionHasErrors('email');
        // El formulario debe volver a pintarse: old('email') no puede romper la vista.
        $this->followingRedirects()->from('/login')->post('/login', ['email' => ['x'], 'password' => 'password'])->assertOk();
        $this->assertGuest();
    }

    public function test_el_correo_entra_aunque_se_escriba_con_mayusculas(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/login', ['email' => 'Ana@Example.COM', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_cinco_intentos_por_correo_e_ip(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->post('/login', ['email' => 'ana@example.com', 'password' => 'mala'])->assertSessionHasErrors('email');
        }

        // Las mayúsculas no sirven para saltarse el límite.
        $this->post('/login', ['email' => 'ANA@example.com', 'password' => 'mala'])->assertTooManyRequests();

        // Otra persona de la misma oficina, y la misma cuenta desde otra IP, siguen pudiendo entrar.
        $this->post('/login', ['email' => 'luis@example.com', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post('/login', ['email' => 'ana@example.com', 'password' => 'mala'])->assertSessionHasErrors('email');
    }

    public function test_veinte_intentos_por_ip(): void
    {
        foreach (range(1, 20) as $intento) {
            $this->post('/login', ['email' => "u$intento@example.com", 'password' => 'mala'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'u21@example.com', 'password' => 'mala'])->assertTooManyRequests();
    }
}
