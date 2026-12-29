<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermisosTest extends TestCase
{
    use RefreshDatabase;

    private function rol(array $permisos = []): Role
    {
        $rol = Role::create(['nombre' => 'rol '.uniqid()]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));

        return $rol;
    }

    private function ruta(Role $rol): string
    {
        return "/administracion/roles/$rol->id/permisos";
    }

    private function permisos(Role $rol): array
    {
        return $rol->concesiones()->orderBy('permiso')->pluck('permiso')->all();
    }

    private function entrar(?User $user = null): User
    {
        $user ??= User::factory()->superadmin()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    private function guardar(Role $rol, array $permisos, ?int $version = null)
    {
        return $this->put($this->ruta($rol), ['version' => $version ?? $rol->fresh()->version, 'permisos' => $permisos, 'completo' => 1]);
    }

    public function test_la_matriz_muestra_el_catalogo_por_modulo(): void
    {
        $this->entrar();
        $rol = $this->rol(['acceso.roles.ver']);

        $this->get($this->ruta($rol))->assertOk()
            ->assertSee('Acceso')->assertSee('Usuarios')->assertSee('Consultar')
            ->assertSee('value="acceso.usuarios.crear"', false)
            // La ventana de confirmación no hereda variables de la tabla ni envía a otra parte.
            ->assertSee('id="confirmar-quitar"', false)->assertDontSee('id="confirmar-quitar-form"', false)
            ->assertSee('value="acceso.roles.ver" checked', false)
            ->assertSee('data-depende="acceso.usuarios.consultar"', false);
    }

    public function test_exige_permiso_contrasena_y_un_rol_gestionable(): void
    {
        $rol = $this->rol();
        $super = User::factory()->superadmin()->create();

        $this->actingAs($super)->get($this->ruta($rol))->assertRedirect('/confirmar-contrasena');
        $this->put($this->ruta($rol), [])->assertRedirect('/confirmar-contrasena');

        $this->entrar($super);
        $protegido = Role::where('clave', Role::SUPERADMIN)->sole();
        $this->get($this->ruta($protegido))->assertForbidden();
        $this->guardar($protegido, [])->assertForbidden();

        $comun = User::factory()->create();
        $comun->roles()->attach($this->rol(['acceso.roles.ver', 'acceso.roles.consultar']));
        $this->entrar($comun);
        $this->get($this->ruta($rol))->assertForbidden();
        $this->guardar($rol, [])->assertForbidden();
    }

    public function test_guardar_arrastra_dependencias_audita_y_sube_la_version(): void
    {
        $admin = $this->entrar();
        $rol = $this->rol();

        $this->guardar($rol, ['acceso.roles.crear'])->assertRedirect("/administracion/roles/$rol->id");

        $this->assertSame(['acceso.roles.consultar', 'acceso.roles.crear', 'acceso.roles.ver'], $this->permisos($rol));
        $this->assertSame(2, $rol->fresh()->version);
        $evento = Auditoria::sole();
        $this->assertSame('rol.permisos_cambiados', $evento->accion);
        $this->assertSame($admin->id, $evento->actor_id);
        $this->assertSame([], $evento->antes['permisos']);
        $this->assertCount(3, $evento->despues['permisos']);

        // Guardar lo mismo no genera evento ni cambia la versión.
        $this->guardar($rol, $this->permisos($rol))->assertRedirect();
        $this->assertDatabaseCount('auditorias', 1);
        $this->assertSame(2, $rol->fresh()->version);
    }

    public function test_quitar_todo_revoca_en_la_siguiente_peticion(): void
    {
        $rol = $this->rol(['acceso.roles.ver']);
        $user = User::factory()->create();
        $user->roles()->attach($rol);
        $this->actingAs($user)->get('/administracion/roles')->assertOk();

        $this->entrar();
        // Sin casillas marcadas el navegador no envía 'permisos'.
        $this->put($this->ruta($rol), ['version' => 1, 'completo' => 1])->assertRedirect();

        $this->assertSame([], $this->permisos($rol));
        $this->actingAs($user)->get('/administracion/roles')->assertForbidden();
    }

    public function test_una_version_antigua_no_pisa_los_cambios(): void
    {
        $this->entrar();
        $rol = $this->rol();

        $this->guardar($rol, ['acceso.roles.ver'], 1)->assertSessionHasNoErrors();
        $this->guardar($rol, ['acceso.usuarios.ver'], 1)->assertSessionHasErrors('version');

        $this->assertSame(['acceso.roles.ver'], $this->permisos($rol));
        $this->assertDatabaseCount('auditorias', 1);
    }

    public function test_un_envio_truncado_no_revoca(): void
    {
        $this->entrar();
        $rol = $this->rol(['acceso.roles.ver']);

        $this->put($this->ruta($rol), ['version' => 1])->assertSessionHasErrors('completo');

        $this->assertSame(['acceso.roles.ver'], $this->permisos($rol));
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_nadie_cambia_su_propio_rol_ni_uno_con_mas_permisos(): void
    {
        $propio = $this->rol(['acceso.roles.ver', 'acceso.roles.consultar', 'acceso.roles.editar']);
        $mayor = $this->rol(['acceso.usuarios.ver']);
        $gestor = User::factory()->create();
        $gestor->roles()->attach($propio);
        $this->entrar($gestor);

        foreach ([$propio, $mayor] as $rol) {
            $antes = $this->permisos($rol);
            $this->get($this->ruta($rol))->assertForbidden();
            $this->guardar($rol, [])->assertForbidden();
            $this->assertSame($antes, $this->permisos($rol));
            $this->assertSame(1, $rol->fresh()->version);
        }

        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_solo_se_aceptan_claves_del_catalogo(): void
    {
        $this->entrar();
        $rol = $this->rol();

        $this->guardar($rol, ['acceso.inventado.ver'])->assertSessionHasErrors('permisos.0');
        $this->put($this->ruta($rol), ['version' => 1, 'permisos' => 'acceso.roles.ver', 'completo' => 1])->assertSessionHasErrors('permisos');
        $this->followingRedirects()->from($this->ruta($rol))->put($this->ruta($rol), ['version' => ['x'], 'permisos' => [['x']]])->assertOk();

        $this->assertSame([], $this->permisos($rol));
    }

    public function test_quien_delega_no_concede_lo_que_no_tiene(): void
    {
        $gestor = User::factory()->create();
        $gestor->roles()->attach($this->rol(['acceso.roles.ver', 'acceso.roles.consultar', 'acceso.roles.editar', 'acceso.usuarios.ver', 'acceso.usuarios.consultar']));
        $rol = $this->rol();
        $this->entrar($gestor);

        $html = $this->get($this->ruta($rol))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="acceso\.usuarios\.eliminar"\s+disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="acceso\.usuarios\.ver"\s+disabled/', $html);
        $this->guardar($rol, ['acceso.usuarios.consultar'])->assertRedirect();
        $this->assertSame(['acceso.usuarios.consultar', 'acceso.usuarios.ver'], $this->permisos($rol));

        // Petición manipulada: pide algo que no tiene.
        $this->guardar($rol, ['acceso.usuarios.eliminar'])->assertForbidden();
        $this->assertSame(['acceso.usuarios.consultar', 'acceso.usuarios.ver'], $this->permisos($rol));
    }

    public function test_las_claves_retiradas_del_catalogo_no_se_tocan_ni_estorban(): void
    {
        $this->entrar();
        $rol = $this->rol(['viejo.modulo.ver']);

        $this->guardar($rol, ['acceso.roles.ver'])->assertRedirect();

        $this->assertSame(['acceso.roles.ver', 'viejo.modulo.ver'], $this->permisos($rol));
        $this->assertSame([], Auditoria::sole()->antes['permisos']);
    }

    public function test_la_matriz_admite_muchos_modulos(): void
    {
        $extra = [];
        foreach (range(1, 30) as $n) {
            $extra["modulo$n.cosas.ver"] = ['modulo' => "Módulo $n", 'submodulo' => 'Cosas', 'etiqueta' => "Ver cosas $n", 'depende' => []];
        }
        config(['permisos' => config('permisos') + $extra]);
        $this->entrar();

        $this->get($this->ruta($this->rol()))->assertOk()->assertSee('Módulo 30')->assertSee('value="modulo30.cosas.ver"', false);
    }
}
