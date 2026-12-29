<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/administracion/usuarios';

    private const GESTION = ['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.crear', 'acceso.usuarios.editar', 'acceso.usuarios.asignar_roles'];

    private function rol(array $permisos = []): Role
    {
        $rol = Role::create(['nombre' => 'rol '.uniqid()]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));

        return $rol;
    }

    private function con(array $permisos): User
    {
        $user = User::factory()->create();
        $user->roles()->attach($this->rol($permisos));

        return $user;
    }

    private function entrar(?User $user = null): User
    {
        $user ??= User::factory()->superadmin()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    private function temporal(User $user, int $horas = 0): User
    {
        $user->forceFill(['password' => 'temporal-123', 'debe_cambiar_desde' => now()->subHours($horas)])->save();

        return $user;
    }

    public function test_la_lista_busca_filtra_y_oculta_eliminados(): void
    {
        $this->entrar();
        $compras = $this->rol();
        User::factory()->create(['name' => 'Ana Compras'])->roles()->attach($compras);
        User::factory()->create(['name' => 'Beto Ventas']);
        User::factory()->create(['name' => 'Carla Baja'])->delete();

        $this->get(self::RUTA)->assertOk()->assertSee('Ana Compras')->assertSee('Beto Ventas')->assertDontSee('Carla Baja');
        $this->get(self::RUTA.'?q=Beto')->assertSee('Beto Ventas')->assertDontSee('Ana Compras');
        $this->get(self::RUTA."?rol=$compras->id")->assertSee('Ana Compras')->assertDontSee('Beto Ventas');
        $this->get(self::RUTA.'?q[]=x&rol[]=y')->assertOk();

        $this->entrar($this->con(['acceso.usuarios.ver']));
        $this->get(self::RUTA)->assertOk()->assertDontSee('Beto Ventas');
    }

    public function test_el_alta_entrega_una_contrasena_temporal_una_sola_vez(): void
    {
        $admin = $this->entrar();

        $respuesta = $this->post(self::RUTA, ['name' => 'Nueva', 'email' => 'Nueva@Example.com']);
        $user = User::where('email', 'nueva@example.com')->sole();
        $respuesta->assertRedirect(self::RUTA."/$user->id");
        $temporal = decrypt(session('temporal'));

        $this->assertTrue(Hash::check($temporal, $user->password));
        $this->assertNotNull($user->debe_cambiar_desde);
        $this->get(self::RUTA."/$user->id")->assertSee($temporal)->assertHeader('Cache-Control', 'no-store, private');
        $this->get(self::RUTA."/$user->id")->assertDontSee($temporal);

        $evento = Auditoria::sole();
        $this->assertSame(['usuario.creado', $admin->id], [$evento->accion, $evento->actor_id]);
        $this->assertStringNotContainsString($temporal, $evento->toJson());

        $this->post(self::RUTA, ['name' => 'Otra', 'email' => 'NUEVA@example.com'])->assertSessionHasErrors('email');
        $user->delete();
        $this->post(self::RUTA, ['name' => 'Otra', 'email' => 'nueva@example.com'])->assertSessionHasErrors('email');
        $this->post(self::RUTA, ['name' => ['x'], 'email' => ['y']])->assertSessionHasErrors(['name', 'email']);
    }

    public function test_cada_operacion_exige_su_permiso_y_contrasena_confirmada(): void
    {
        $objetivo = User::factory()->create();
        $ruta = self::RUTA."/$objetivo->id";
        $escrituras = [['post', self::RUTA], ['put', $ruta], ['post', "$ruta/contrasena"], ['put', "$ruta/roles"]];

        $this->actingAs(User::factory()->superadmin()->create());
        foreach ($escrituras as [$metodo, $url]) {
            $this->$metodo($url)->assertRedirect('/confirmar-contrasena');
        }

        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar']));
        $this->get($ruta)->assertOk();
        foreach ($escrituras as [$metodo, $url]) {
            $this->$metodo($url)->assertForbidden();
        }
    }

    public function test_quien_gestiona_no_toca_cuentas_ni_roles_con_mas_permisos(): void
    {
        $gestor = $this->entrar($this->con(self::GESTION));
        $super = User::factory()->superadmin()->create();
        $mayor = $this->con(['acceso.roles.ver']);
        $inactivo = User::factory()->create();
        $rolInactivo = $this->rol(['acceso.roles.ver']);
        $rolInactivo->update(['activo' => false]);
        $inactivo->roles()->attach($rolInactivo);

        foreach ([$super, $mayor, $inactivo] as $objetivo) {
            $ruta = self::RUTA."/$objetivo->id";
            $this->put($ruta, ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
            $this->post("$ruta/contrasena")->assertForbidden();
            $this->put("$ruta/roles", ['roles' => []])->assertForbidden();
            $this->assertSame($objetivo->email, $objetivo->fresh()->email);
        }

        $menor = User::factory()->create();
        $ruta = self::RUTA."/$menor->id/roles";
        $protegido = Role::where('clave', Role::SUPERADMIN)->value('id');
        $this->put($ruta, ['roles' => [$protegido]])->assertForbidden();
        $this->put($ruta, ['roles' => [$this->rol(['acceso.roles.ver'])->id]])->assertForbidden();
        $this->put(self::RUTA."/$gestor->id/roles", ['roles' => []])->assertForbidden();
        $this->post(self::RUTA."/$gestor->id/contrasena")->assertForbidden();
        $this->assertSame(0, $menor->roles()->count());
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_un_gestor_administra_cuentas_dentro_de_sus_permisos_pero_no_reparte_sus_propios_roles(): void
    {
        $gestor = $this->entrar($this->con(self::GESTION));
        $propio = $gestor->roles()->sole();
        $menor = $this->rol(['acceso.usuarios.ver']);

        $this->post(self::RUTA, ['name' => 'Alta', 'email' => 'alta@example.com'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'alta@example.com')->sole();
        $ruta = self::RUTA."/$user->id";
        $this->put($ruta, ['name' => 'Alta dos', 'email' => $user->email])->assertRedirect($ruta);
        $this->post("$ruta/contrasena")->assertRedirect($ruta);
        $this->put("$ruta/roles", ['roles' => [$menor->id]])->assertRedirect($ruta);
        $this->assertSame([$menor->id], $user->roles()->pluck('roles.id')->all());

        $this->put("$ruta/roles", ['roles' => [$propio->id], 'anteriores' => [$menor->id]])->assertForbidden();
        $this->put("$ruta/roles", ['roles' => [$menor->id, $propio->id], 'anteriores' => [$menor->id]])->assertSessionHasErrors('roles');

        // Un colega con el rol del gestor: no se le puede quitar ni cambiar.
        $colega = User::factory()->create();
        $colega->roles()->attach($propio);
        $html = $this->get(self::RUTA."/$colega->id")->assertOk()->getContent();
        $this->assertStringContainsString('no puedes cambiar este rol', $html);
        $this->put(self::RUTA."/$colega->id/roles", ['anteriores' => [$propio->id]])->assertForbidden();
        $this->put(self::RUTA."/$colega->id/roles", ['roles' => [$menor->id], 'anteriores' => [$propio->id]])->assertForbidden();
        $this->assertSame([$propio->id], $colega->roles()->pluck('roles.id')->all());
    }

    public function test_cambiar_de_rol_sustituye_se_audita_y_no_duplica(): void
    {
        $this->entrar();
        $user = User::factory()->create();
        $uno = $this->rol(['acceso.roles.ver']);
        $dos = $this->rol(['acceso.usuarios.ver']);
        $ruta = self::RUTA."/$user->id/roles";

        $this->put($ruta, ['roles' => [$uno->id]])->assertRedirect();
        $this->put($ruta, ['roles' => [$uno->id], 'anteriores' => [$uno->id]])->assertRedirect();
        $this->assertDatabaseCount('auditorias', 1);
        $this->put($ruta, ['roles' => [$dos->id], 'anteriores' => [$uno->id]])->assertRedirect();
        $user->olvidarPermisos();
        $this->assertTrue($user->can('acceso.usuarios.ver'));
        $this->assertFalse($user->can('acceso.roles.ver'));
        $this->assertSame([$dos->nombre], Auditoria::latest('id')->first()->despues['roles']);

        $this->put($ruta, ['roles' => [999999], 'anteriores' => [$dos->id]])->assertSessionHasErrors('roles');
        $this->put($ruta, ['roles' => [$uno->id, $dos->id], 'anteriores' => [$dos->id]])->assertSessionHasErrors('roles');
        // Un formulario abierto antes del cambio no lo deshace.
        $this->put($ruta, ['roles' => [$uno->id], 'anteriores' => []])->assertSessionHasErrors('roles');
        $this->assertSame(1, $user->roles()->count());
        $this->put($ruta, ['roles' => [''], 'anteriores' => [$dos->id]])->assertRedirect();
        $this->assertSame(0, $user->roles()->count());
    }

    public function test_un_superadministrador_retira_a_otro_pero_nunca_a_si_mismo(): void
    {
        $uno = $this->entrar();
        $dos = User::factory()->superadmin()->create();

        $protegido = Role::where('clave', Role::SUPERADMIN)->value('id');
        $this->put(self::RUTA."/$dos->id/roles", ['anteriores' => [$protegido]])->assertRedirect();
        $this->put(self::RUTA."/$uno->id/roles")->assertForbidden();

        $this->assertFalse($dos->fresh()->roles()->exists());
        $this->assertTrue($uno->roles()->where('clave', Role::SUPERADMIN)->exists());
    }

    public function test_restablecer_y_cambiar_correo_cierran_las_sesiones_de_la_cuenta(): void
    {
        $this->entrar();
        $user = User::factory()->create();
        $sesion = fn (string $id) => DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = $user->remember_token;

        $sesion('uno');
        $this->post(self::RUTA."/$user->id/contrasena")->assertRedirect();
        $this->assertDatabaseCount('sessions', 0);
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertTrue(Hash::check(decrypt(session('temporal')), $user->fresh()->password));

        $sesion('dos');
        $this->put(self::RUTA."/$user->id", ['name' => 'Solo nombre', 'email' => $user->email])->assertRedirect();
        $this->assertDatabaseCount('sessions', 1);
        $this->put(self::RUTA."/$user->id", ['name' => 'Solo nombre', 'email' => 'otro@example.com'])->assertRedirect();
        $this->assertDatabaseCount('sessions', 0);

        $this->assertSame(['usuario.contrasena_restablecida', 'usuario.editado', 'usuario.editado'], Auditoria::orderBy('id')->pluck('accion')->all());
    }

    public function test_con_contrasena_temporal_solo_se_puede_cambiarla_o_salir(): void
    {
        $user = $this->temporal(User::factory()->superadmin()->create());

        $this->post('/login', ['email' => $user->email, 'password' => 'temporal-123'])->assertRedirect();
        $this->get('/dashboard')->assertRedirect('/cambiar-contrasena');
        $this->get(self::RUTA)->assertRedirect('/cambiar-contrasena');
        $this->assertFalse($user->can('acceso.usuarios.ver'));
        $this->get('/cambiar-contrasena')->assertOk()->assertSee('autocomplete="new-password"', false);

        $cambio = fn (array $datos) => $this->put('/cambiar-contrasena', [...['current_password' => 'temporal-123', 'password' => 'definitiva-456', 'password_confirmation' => 'definitiva-456'], ...$datos]);
        $cambio(['current_password' => 'mal'])->assertSessionHasErrors('current_password');
        $this->assertNull(session()->getOldInput('current_password'));
        $cambio(['password' => 'temporal-123', 'password_confirmation' => 'temporal-123'])->assertSessionHasErrors('password');
        $cambio(['password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $cambio(['password_confirmation' => 'distinta-789'])->assertSessionHasErrors('password');
        $cambio(['password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasErrors('password');
        $cambio([])->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertNull($user->debe_cambiar_desde);
        $this->assertTrue(Hash::check('definitiva-456', $user->password));
        $this->get('/dashboard')->assertOk();
        $this->assertSame('usuario.contrasena_cambiada', Auditoria::sole()->accion);
        $this->assertStringNotContainsString('definitiva', Auditoria::sole()->toJson());
    }

    public function test_una_contrasena_con_espacios_en_los_extremos_se_puede_volver_a_cambiar(): void
    {
        $user = $this->entrar(User::factory()->create(['password' => ' con-espacios ']));

        $this->put('/cambiar-contrasena', ['current_password' => ' con-espacios ', 'password' => 'definitiva-456', 'password_confirmation' => 'definitiva-456'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('definitiva-456', $user->fresh()->password));
    }

    public function test_la_contrasena_temporal_caduca_a_las_72_horas(): void
    {
        $vigente = $this->temporal(User::factory()->create(), 71);
        $vencida = $this->temporal(User::factory()->create(), 73);

        $this->post('/login', ['email' => $vencida->email, 'password' => 'temporal-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Una sesión ya abierta también cae al vencer.
        $this->actingAs($vencida)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $vigente->email, 'password' => 'temporal-123'])->assertRedirect();
        $this->assertAuthenticatedAs($vigente);
    }
}
