<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class EliminadosTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/administracion/eliminados';

    private function con(array $permisos): User
    {
        $rol = Role::create(['nombre' => 'rol '.uniqid()]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));
        $user = User::factory()->create();
        $user->roles()->attach($rol);

        return $user;
    }

    private function entrar(?User $user = null): User
    {
        $user ??= User::factory()->superadmin()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    /** Elimina por la pantalla, para que quede el evento. */
    private function eliminada(string $nombre = 'Baja'): User
    {
        $rol = Role::create(['nombre' => 'Compras '.uniqid()]);
        $user = User::factory()->create(['name' => $nombre]);
        $user->roles()->attach($rol);
        $this->delete("/administracion/usuarios/$user->id", ['motivo' => "Salida de $nombre"]);

        return $user;
    }

    public function test_la_lista_muestra_quien_elimino_por_que_y_que_roles_tenia(): void
    {
        $jefa = $this->entrar(User::factory()->superadmin()->create(['name' => 'La Jefa']));
        $user = $this->eliminada('Pedro');
        User::factory()->create(['name' => 'Sigue Activo']);

        $this->get(self::RUTA)->assertOk()
            ->assertSee('Pedro')->assertSee($user->email)->assertSee('Salida de Pedro')->assertSee('Compras ')
            ->assertDontSee('Sigue Activo')
            ->assertViewHas('bajas', fn ($bajas) => $bajas[$user->id]->actor->is($jefa));

        // Quien eliminó sigue siendo atribuible aunque después se elimine su cuenta.
        $this->entrar();
        $this->delete("/administracion/usuarios/$jefa->id", ['motivo' => 'x']);
        $this->get(self::RUTA)->assertViewHas('bajas', fn ($bajas) => $bajas[$user->id]->actor?->name === 'La Jefa');
    }

    public function test_solo_los_autorizados_ven_y_restauran(): void
    {
        $this->entrar();
        $user = $this->eliminada('Pedro');
        $restaurar = self::RUTA."/$user->id/restaurar";

        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.eliminar']));
        $this->get(self::RUTA)->assertForbidden();
        $this->post($restaurar, ['motivo' => 'x'])->assertForbidden();
        $this->get('/dashboard')->assertDontSee('Eliminados');

        $this->entrar($this->con(['acceso.eliminados.ver']));
        $this->get(self::RUTA)->assertOk()->assertDontSee('Pedro');

        $this->entrar($this->con(['acceso.eliminados.ver', 'acceso.eliminados.consultar']));
        $this->get(self::RUTA)->assertSee('Pedro')->assertDontSee('Restaurar');
        $this->post($restaurar, ['motivo' => 'x'])->assertForbidden();

        $this->actingAs(User::factory()->superadmin()->create())->withSession(['auth.password_confirmed_at' => 0]);
        $this->post($restaurar, ['motivo' => 'x'])->assertRedirect('/confirmar-contrasena');
        $this->assertSoftDeleted($user);
    }

    public function test_restaurar_devuelve_la_cuenta_deshabilitada_y_sin_roles(): void
    {
        $admin = $this->entrar();
        $user = $this->eliminada('Pedro');
        $restaurar = self::RUTA."/$user->id/restaurar";

        $this->post($restaurar)->assertSessionHasErrors('motivo');
        $this->post($restaurar, ['motivo' => 'Volvió'])->assertRedirect(self::RUTA);
        $this->post($restaurar, ['motivo' => 'Doble envío'])->assertRedirect(self::RUTA);

        $user->refresh();
        $this->assertFalse($user->trashed());
        $this->assertNotNull($user->deshabilitado_at);
        $this->assertSame(0, $user->roles()->count());
        $evento = Auditoria::where('accion', 'usuario.restaurado')->sole();
        $this->assertSame(['Volvió', $admin->id], [$evento->motivo, $evento->actor_id]);

        $this->get('/administracion/usuarios')->assertSee($user->email);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_un_gestor_restaura_cuentas_comunes_pero_no_a_quien_fue_superadministrador(): void
    {
        $this->entrar();
        $comun = $this->eliminada('Pedro');
        $exJefe = User::factory()->superadmin()->create(['name' => 'Ex Jefe']);
        $this->delete("/administracion/usuarios/$exJefe->id", ['motivo' => 'x']);

        $this->entrar($this->con(['acceso.eliminados.ver', 'acceso.eliminados.consultar', 'acceso.eliminados.restaurar']));
        $this->get(self::RUTA)->assertSee('Restaurar')->assertSee('Solo un Superadministrador');
        $this->post(self::RUTA."/$exJefe->id/restaurar", ['motivo' => 'x'])->assertForbidden();
        $this->post(self::RUTA."/$comun->id/restaurar", ['motivo' => 'x'])->assertRedirect(self::RUTA);

        $this->assertSoftDeleted($exJefe);
        $this->assertFalse($comun->fresh()->trashed());
        $this->post(self::RUTA."/$comun->id/restaurar", ['motivo' => 'x'])->assertSessionHas('estado', 'Esa cuenta ya no estaba eliminada.');
    }

    public function test_la_lista_no_consulta_mas_por_cada_cuenta(): void
    {
        $this->entrar();
        $this->eliminada('Uno');
        $gestor = $this->con(['acceso.eliminados.ver', 'acceso.eliminados.consultar', 'acceso.eliminados.restaurar']);
        $consultas = function () use ($gestor) {
            $this->entrar($gestor);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(self::RUTA)->assertOk();

            return count(DB::getQueryLog());
        };
        $conUna = $consultas();

        $this->entrar();
        $this->eliminada('Dos');
        $this->eliminada('Tres');

        $this->assertSame($conUna, $consultas());
    }

    public function test_una_cuenta_no_se_borra_fisicamente(): void
    {
        $user = User::factory()->create();

        try {
            $user->forceDelete();
            $this->fail('La cuenta se borró físicamente.');
        } catch (LogicException) {
            $this->assertDatabaseHas('users', ['id' => $user->id, 'deleted_at' => null]);
        }
    }

    public function test_la_columna_de_rol_anterior_ya_no_existe(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'rol'));
    }
}
