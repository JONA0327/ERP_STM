<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EstadosTest extends TestCase
{
    use RefreshDatabase;

    private const GESTION = ['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.editar', 'acceso.usuarios.deshabilitar', 'acceso.usuarios.eliminar'];

    private function ruta(User $user, string $accion = ''): string
    {
        return "/administracion/usuarios/$user->id".($accion ? "/$accion" : '');
    }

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

    private function sesion(User $user): void
    {
        DB::table('sessions')->insert(['id' => uniqid(), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x']);
    }

    public function test_deshabilitar_exige_motivo_cierra_sesiones_y_conserva_roles(): void
    {
        $admin = $this->entrar();
        $user = $this->con(['acceso.usuarios.ver']);
        $token = $user->remember_token;
        $this->sesion($user);
        $this->sesion($ajeno = User::factory()->create());

        $this->post($this->ruta($user, 'deshabilitar'))->assertSessionHasErrors('motivo');
        $this->post($this->ruta($user, 'deshabilitar'), ['motivo' => ['x']])->assertSessionHasErrors('motivo');
        $this->assertTrue($user->fresh()->activo());

        $this->post($this->ruta($user, 'deshabilitar'), ['motivo' => 'Baja temporal'])->assertRedirect($this->ruta($user));
        $this->post($this->ruta($user, 'deshabilitar'), ['motivo' => 'Doble clic'])->assertRedirect();

        $user->refresh();
        $this->assertFalse($user->activo());
        $this->assertSame(1, $user->roles()->count());
        $this->assertNotSame($token, $user->remember_token);
        $this->assertSame([$ajeno->id], DB::table('sessions')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$ajeno->email], DB::table('password_reset_tokens')->pluck('email')->all());
        $evento = Auditoria::sole();
        $this->assertSame(['usuario.deshabilitado', 'Baja temporal', $admin->id], [$evento->accion, $evento->motivo, $evento->actor_id]);
        $this->get('/administracion/auditoria')->assertSee('Baja temporal');
        $this->get('/administracion/usuarios?estado=deshabilitado')->assertSee($user->email);
        $this->get('/administracion/usuarios?estado=activo')->assertDontSee($user->email)->assertSee($admin->email);
    }

    public function test_una_cuenta_deshabilitada_o_eliminada_no_entra(): void
    {
        $deshabilitada = User::factory()->create();
        $deshabilitada->forceFill(['deshabilitado_at' => now()])->save();
        $eliminada = User::factory()->create();
        $eliminada->delete();

        foreach ([$deshabilitada, $eliminada] as $user) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        // Una sesión que siguiera abierta cae en la siguiente petición.
        $this->actingAs($deshabilitada)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_recordarme_deja_de_valer_tambien_despues_de_reactivar(): void
    {
        $admin = User::factory()->superadmin()->create();
        $user = User::factory()->create();
        $cookie = "$user->id|$user->remember_token|$user->password";
        $volver = function () use ($cookie) {
            Auth::forgetGuards();
            $this->flushSession();

            return $this->withCookie(Auth::guard()->getRecallerName(), $cookie)->get('/dashboard');
        };
        $volver()->assertOk();

        $this->defaultCookies = [];
        $this->entrar($admin);
        $this->post($this->ruta($user, 'deshabilitar'), ['motivo' => 'x']);
        $volver()->assertRedirect('/login');

        $this->defaultCookies = [];
        $this->entrar($admin);
        $this->post($this->ruta($user, 'reactivar'));
        $volver()->assertRedirect('/login');
    }

    public function test_sin_permiso_de_editar_no_se_reactiva_ni_se_restablece_una_deshabilitada(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['deshabilitado_at' => now()])->save();

        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.deshabilitar']));
        $this->post($this->ruta($user, 'reactivar'))->assertForbidden();
        $this->entrar();
        $this->post($this->ruta($user, 'contrasena'))->assertForbidden();

        $this->assertSame($user->password, $user->fresh()->password);
    }

    public function test_reactivar_conserva_roles_y_exige_contrasena_nueva(): void
    {
        $this->entrar();
        $user = $this->con(['acceso.usuarios.ver']);
        $this->post($this->ruta($user, 'deshabilitar'), ['motivo' => 'x']);

        $this->post($this->ruta($user, 'reactivar'))->assertRedirect($this->ruta($user));
        $temporal = decrypt(session('temporal'));

        $user->refresh();
        $this->assertTrue($user->activo());
        $this->assertNotNull($user->debe_cambiar_desde);
        $this->assertTrue(Hash::check($temporal, $user->password));
        $this->assertSame(1, $user->roles()->count());

        // Reactivar una cuenta activa no le cambia la contraseña.
        $this->post($this->ruta($user, 'reactivar'))->assertRedirect()->assertSessionMissing('temporal');
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertSame(['usuario.deshabilitado', 'usuario.reactivado'], Auditoria::orderBy('id')->pluck('accion')->all());

        // La anterior ya no entra; la temporal sí.
        Auth::logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => $temporal])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_eliminar_retira_roles_conserva_la_cuenta_y_el_correo(): void
    {
        $this->entrar();
        $rol = $this->rol();
        $user = User::factory()->create();
        $user->roles()->attach($rol);
        $this->sesion($user);

        $this->delete($this->ruta($user))->assertSessionHasErrors('motivo');
        $this->delete($this->ruta($user), ['motivo' => 'Ya no trabaja aquí'])->assertRedirect('/administracion/usuarios');

        $this->assertSoftDeleted($user);
        $this->assertDatabaseCount('role_user', 1); // solo el del Superadministrador que actúa
        $this->assertDatabaseCount('sessions', 0);
        $evento = Auditoria::sole();
        $this->assertSame(['usuario.eliminado', 'Ya no trabaja aquí'], [$evento->accion, $evento->motivo]);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertSame([$rol->nombre], $evento->antes['roles']);
        $this->assertSame($user->email, $evento->antes['email']);
        $this->get($this->ruta($user))->assertNotFound();
        $this->post('/administracion/usuarios', ['name' => 'Otra', 'email' => $user->email])->assertSessionHasErrors('email');
    }

    public function test_cada_accion_exige_permiso_contrasena_y_una_cuenta_gestionable(): void
    {
        $objetivo = User::factory()->create();
        $acciones = fn (User $u) => [['post', $this->ruta($u, 'deshabilitar')], ['post', $this->ruta($u, 'reactivar')], ['delete', $this->ruta($u)]];
        $prohibido = function (User $u) use ($acciones) {
            foreach ($acciones($u) as [$metodo, $url]) {
                $this->$metodo($url, ['motivo' => 'x'])->assertForbidden();
            }
        };

        $this->actingAs(User::factory()->superadmin()->create());
        foreach ($acciones($objetivo) as [$metodo, $url]) {
            $this->$metodo($url)->assertRedirect('/confirmar-contrasena');
        }

        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.editar']));
        $prohibido($objetivo);

        $gestor = $this->entrar($this->con(self::GESTION));
        $prohibido($gestor);
        $prohibido(User::factory()->superadmin()->create());
        $prohibido($this->con(['acceso.roles.ver']));
        $this->assertDatabaseCount('auditorias', 0);

        $this->post($this->ruta($objetivo, 'deshabilitar'), ['motivo' => 'x'])->assertRedirect();
        $this->assertFalse($objetivo->fresh()->activo());
    }

    public function test_un_superadministrador_nunca_se_deshabilita_ni_elimina_a_si_mismo(): void
    {
        $unico = $this->entrar();

        $this->post($this->ruta($unico, 'deshabilitar'), ['motivo' => 'x'])->assertForbidden();
        $this->delete($this->ruta($unico), ['motivo' => 'x'])->assertForbidden();

        $this->assertTrue($unico->fresh()->activo());
    }
}
