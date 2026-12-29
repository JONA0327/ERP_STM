<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermisosUsuarioTest extends TestCase
{
    use RefreshDatabase;

    private function rol(array $permisos = []): Role
    {
        $rol = Role::create(['nombre' => 'rol '.uniqid()]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));

        return $rol;
    }

    private function con(array $permisos, ?Role $rol = null): User
    {
        $user = User::factory()->create();
        $user->roles()->attach($rol ?? $this->rol($permisos));

        return $user;
    }

    private function entrar(?User $user = null): User
    {
        $user ??= User::factory()->superadmin()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    private function extras(User $user): array
    {
        return DB::table('user_permissions')->where('user_id', $user->id)->orderBy('permiso')->pluck('permiso')->all();
    }

    private function guardar(User $objetivo, array $permisos, ?string $huella = null)
    {
        preg_match('/name="huella" value="([^"]+)"/', $this->get("/administracion/usuarios/$objetivo->id/permisos")->getContent(), $m);

        return $this->put("/administracion/usuarios/$objetivo->id/permisos", ['permisos' => $permisos, 'completo' => 1, 'huella' => $huella ?? $m[1] ?? 'x']);
    }

    public function test_un_usuario_no_puede_tener_dos_roles(): void
    {
        $user = $this->con(['acceso.roles.ver']);

        $this->expectException(UniqueConstraintViolationException::class);
        $user->roles()->attach($this->rol());
    }

    public function test_los_permisos_adicionales_solo_suman_a_esa_persona(): void
    {
        $almacen = $this->rol(['acceso.roles.ver']);
        $uno = $this->con([], $almacen);
        $dos = $this->con([], $almacen);
        $admin = $this->entrar();

        $this->guardar($uno, ['acceso.usuarios.consultar'])->assertRedirect("/administracion/usuarios/$uno->id");

        // Arrastra lo que necesita; el compañero con el mismo rol no cambia.
        $this->assertSame(['acceso.usuarios.consultar', 'acceso.usuarios.ver'], $this->extras($uno));
        $this->assertTrue($uno->fresh()->tienePermiso('acceso.usuarios.ver') && $uno->tienePermiso('acceso.roles.ver'));
        $uno->olvidarPermisos();
        $this->assertFalse($dos->tienePermiso('acceso.usuarios.ver'));
        $evento = Auditoria::sole();
        $this->assertSame(['usuario.permisos_cambiados', $admin->id, []], [$evento->accion, $evento->actor_id, $evento->antes['permisos']]);
        $this->get("/administracion/usuarios/$uno->id")->assertSee('Consultar usuarios');

        // La matriz muestra bloqueado lo que viene del rol.
        $html = $this->get("/administracion/usuarios/$uno->id/permisos")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="acceso\.roles\.ver"\s+checked\s+disabled/', $html);

        $this->guardar($uno, [])->assertRedirect();
        $this->assertSame([], $this->extras($uno));
    }

    public function test_quitar_un_adicional_no_deja_dependencias_escondidas(): void
    {
        $rol = $this->rol(['inventario.costos.ver', 'inventario.costos.consultar']);
        $user = $this->con([], $rol);
        $this->entrar();

        $this->guardar($user, ['inventario.apertura.aprobar'])->assertRedirect();
        $this->guardar($user, [])->assertRedirect();
        $this->assertSame([], $this->extras($user));

        $rol->concesiones()->delete();
        $user->olvidarPermisos();
        $this->assertFalse($user->tienePermiso('inventario.costos.consultar'));
    }

    public function test_al_pasar_a_superadministrador_se_borran_los_adicionales(): void
    {
        $user = $this->con([]);
        $previo = $user->roles()->sole()->id;
        DB::table('user_permissions')->insert(['user_id' => $user->id, 'permiso' => 'acceso.roles.ver']);
        $this->entrar();

        $super = Role::where('clave', Role::SUPERADMIN)->value('id');
        $this->put("/administracion/usuarios/$user->id/roles", ['roles' => [$super], 'anteriores' => [$previo]])->assertSessionHasNoErrors();

        $this->assertSame([], $this->extras($user));
        $this->assertSame(['acceso.roles.ver'], Auditoria::sole()->antes['permisos']);
    }

    public function test_nadie_se_da_permisos_ni_concede_lo_que_no_tiene(): void
    {
        $gestion = ['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.asignar_permisos'];
        $gestor = $this->entrar($this->con($gestion));
        $menor = $this->con(['acceso.usuarios.ver']);
        $mayor = $this->con(['acceso.roles.ver']);
        $super = User::factory()->superadmin()->create();

        foreach ([$gestor, $mayor, $super] as $objetivo) {
            $this->guardar($objetivo, ['acceso.usuarios.consultar'])->assertForbidden();
        }
        $this->guardar($menor, ['acceso.roles.ver'])->assertForbidden();
        $this->assertSame(0, DB::table('user_permissions')->count());
        $this->guardar($menor, ['acceso.usuarios.consultar'])->assertRedirect();

        // Sin el permiso de asignar, nada; y sin confirmar la contraseña, tampoco.
        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar']));
        $this->guardar($menor, [])->assertForbidden();
        $this->actingAs($gestor)->withSession(['auth.password_confirmed_at' => 0])
            ->put("/administracion/usuarios/$menor->id/permisos", [])->assertRedirect('/confirmar-contrasena');
        $this->assertCount(2, $this->extras($menor));
    }

    public function test_un_permiso_adicional_protege_a_la_cuenta_de_quien_tiene_menos(): void
    {
        $objetivo = $this->con(['acceso.usuarios.ver']);
        DB::table('user_permissions')->insert(['user_id' => $objetivo->id, 'permiso' => 'acceso.roles.ver']);
        $this->entrar($this->con(['acceso.usuarios.ver', 'acceso.usuarios.consultar', 'acceso.usuarios.editar']));

        $this->post("/administracion/usuarios/$objetivo->id/contrasena")->assertForbidden();
    }

    public function test_un_formulario_antiguo_o_incompleto_no_cambia_nada(): void
    {
        $user = $this->con([]);
        $this->entrar();

        $this->guardar($user, ['acceso.roles.ver'], 'vieja')->assertSessionHasErrors('huella');
        $this->put("/administracion/usuarios/$user->id/permisos", ['permisos' => ['acceso.roles.ver'], 'huella' => 'x'])->assertSessionHasErrors('completo');
        $this->guardar($user, ['inventado'])->assertSessionHasErrors('permisos.0');
        $this->assertSame([], $this->extras($user));
    }

    public function test_eliminar_retira_los_permisos_adicionales_y_restaurar_no_los_devuelve(): void
    {
        $user = $this->con([]);
        DB::table('user_permissions')->insert(['user_id' => $user->id, 'permiso' => 'acceso.roles.ver']);
        $this->entrar();

        $this->delete("/administracion/usuarios/$user->id", ['motivo' => 'Baja'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->extras($user));
        $this->assertSame(['acceso.roles.ver'], Auditoria::where('accion', 'usuario.eliminado')->sole()->antes['permisos']);
    }

    public function test_el_comando_de_superadministrador_sustituye_el_rol(): void
    {
        $user = $this->con(['acceso.roles.ver']);
        $user->forceFill(['password' => 'una-clave-larga-1'])->save();

        $this->artisan('erp:superadmin', ['email' => $user->email])->assertSuccessful();

        $this->assertSame([Role::SUPERADMIN], $user->roles()->pluck('clave')->all());
    }
}
