<?php

namespace Tests\Feature;

use App\Actions\Acceso\AdministrarRoles;
use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/administracion/roles';

    private function rol(array $permisos = [], bool $activo = true, ?string $nombre = null): Role
    {
        $rol = Role::create(['nombre' => $nombre ?? 'rol '.uniqid(), 'activo' => $activo]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));

        return $rol;
    }

    /** Usuario no superadministrador con los permisos de roles indicados. */
    private function gestor(string ...$acciones): User
    {
        $user = User::factory()->create();
        $user->roles()->attach($this->rol(array_map(fn ($accion) => "acceso.roles.$accion", $acciones)));

        return $user;
    }

    private function superadmin(bool $confirmado = true): User
    {
        $user = User::factory()->superadmin()->create();
        $this->actingAs($user);

        if ($confirmado) {
            $this->withSession(['auth.password_confirmed_at' => time()]);
        }

        return $user;
    }

    public function test_cada_operacion_exige_su_permiso(): void
    {
        $rol = $this->rol();
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        foreach ([
            ['get', self::RUTA], ['get', self::RUTA.'/crear'], ['post', self::RUTA], ['get', self::RUTA."/$rol->id"],
            ['get', self::RUTA."/$rol->id/editar"], ['put', self::RUTA."/$rol->id"], ['patch', self::RUTA."/$rol->id/estado"],
            ['delete', self::RUTA."/$rol->id"], ['get', '/administracion/auditoria'],
        ] as [$metodo, $uri]) {
            $this->$metodo($uri, ['nombre' => 'X'])->assertForbidden();
        }

        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_ver_no_basta_para_consultar_el_listado(): void
    {
        $this->rol(nombre: 'Compras de prueba');

        $this->actingAs($this->gestor('ver'))->get(self::RUTA)->assertOk()->assertDontSee('Compras de prueba');
        $this->actingAs($this->gestor('ver', 'consultar'))->get(self::RUTA)->assertOk()->assertSee('Compras de prueba');
    }

    public function test_un_nombre_mal_formado_da_error_de_validacion(): void
    {
        $this->superadmin();

        $this->post(self::RUTA, ['nombre' => ['x']])->assertSessionHasErrors('nombre');
        $this->followingRedirects()->from(self::RUTA.'/crear')->post(self::RUTA, ['nombre' => ['x']])->assertOk();
    }

    public function test_ver_sin_consultar_no_muestra_detalle_ni_auditoria(): void
    {
        $rol = $this->rol(nombre: 'Clasificado');
        $gestor = $this->gestor('ver');
        $gestor->roles()->sole()->concesiones()->insert(['role_id' => $gestor->roles()->sole()->id, 'permiso' => 'acceso.auditoria.ver']);
        Auditoria::registrar('rol.creado', $rol, despues: ['nombre' => 'Clasificado']);

        $this->actingAs($gestor)->get(self::RUTA."/$rol->id")->assertForbidden();
        $this->get('/administracion/auditoria')->assertOk()->assertDontSee('rol.creado')->assertDontSee('Clasificado');
    }

    public function test_al_editar_una_descripcion_borrada_no_reaparece(): void
    {
        $this->superadmin();
        $this->rol(nombre: 'Ocupado');
        $rol = Role::create(['nombre' => 'Editable', 'descripcion' => 'Texto viejo']);

        $this->followingRedirects()->from(self::RUTA."/$rol->id/editar")
            ->put(self::RUTA."/$rol->id", ['nombre' => 'Ocupado', 'descripcion' => ''])
            ->assertSee('Ya existe un rol')->assertDontSee('Texto viejo');
    }

    public function test_crear_y_editar_un_rol_queda_auditado(): void
    {
        $admin = $this->superadmin();

        $this->get(self::RUTA.'/crear')->assertOk();
        // 'clave' y 'activo' no se aceptan desde el formulario.
        $this->post(self::RUTA, ['nombre' => '  Compras  ', 'descripcion' => 'Abasto', 'clave' => 'superadmin'])->assertRedirect();
        $rol = Role::where('nombre', 'Compras')->sole();
        $this->assertNull($rol->clave);
        $this->assertTrue($rol->activo);

        $this->post(self::RUTA, ['nombre' => 'compras'])->assertSessionHasErrors('nombre');
        $this->post(self::RUTA, ['nombre' => ''])->assertSessionHasErrors('nombre');

        $this->get(self::RUTA."/$rol->id/editar")->assertOk()->assertSee('Abasto');
        $this->put(self::RUTA."/$rol->id", ['nombre' => 'Compras', 'descripcion' => 'Abasto y proveedores'])->assertRedirect();
        // Guardar sin cambios no genera otro evento.
        $this->put(self::RUTA."/$rol->id", ['nombre' => 'Compras', 'descripcion' => 'Abasto y proveedores']);

        $this->assertSame(['rol.creado', 'rol.editado'], Auditoria::orderBy('id')->pluck('accion')->all());
        $edicion = Auditoria::latest('id')->first();
        $this->assertSame($admin->id, $edicion->actor_id);
        $this->assertSame('Abasto', $edicion->antes['descripcion']);
        $this->assertSame('Abasto y proveedores', $edicion->despues['descripcion']);
    }

    public function test_activar_desactivar_y_eliminar_piden_la_contrasena(): void
    {
        $this->superadmin(confirmado: false);
        $rol = $this->rol();

        $this->patch(self::RUTA."/$rol->id/estado", ['activo' => 0])->assertRedirect('/confirmar-contrasena');
        $this->delete(self::RUTA."/$rol->id")->assertRedirect('/confirmar-contrasena');
        $this->assertTrue($rol->fresh()->activo);

        $this->get('/confirmar-contrasena')->assertOk();
        $this->post('/confirmar-contrasena', ['password' => 'mala'])->assertSessionHasErrors('password');
        $this->post('/confirmar-contrasena', ['password' => 'password'])->assertRedirect()->assertSessionHas('estado');

        $this->patch(self::RUTA."/$rol->id/estado", ['activo' => 0])->assertRedirect();
        $this->assertFalse($rol->fresh()->activo);
        $this->assertSame('rol.desactivado', Auditoria::latest('id')->value('accion'));
    }

    public function test_solo_se_elimina_un_rol_sin_usuarios(): void
    {
        $this->superadmin();
        $rol = $this->rol(['acceso.roles.ver'], nombre: 'Temporal');
        $user = User::factory()->create();
        $user->roles()->attach($rol);
        $user->delete(); // También cuentan las cuentas eliminadas.

        $this->get(self::RUTA."/$rol->id")->assertSee('Usuarios con este rol: 0')->assertSee('1 eliminada');
        $this->delete(self::RUTA."/$rol->id")->assertSessionHasErrors('rol');
        $this->assertModelExists($rol);

        $user->roles()->detach($rol);
        $this->delete(self::RUTA."/$rol->id")->assertRedirect(self::RUTA);
        $this->assertModelMissing($rol);
        $this->assertSame(['acceso.roles.ver'], Auditoria::where('accion', 'rol.eliminado')->sole()->antes['permisos']);
    }

    public function test_el_rol_superadministrador_no_se_toca_ni_siquiera_siendolo(): void
    {
        $this->superadmin();
        $id = Role::where('clave', Role::SUPERADMIN)->value('id');

        $this->get(self::RUTA."/$id")->assertOk()->assertDontSee('Eliminar rol');
        $this->get(self::RUTA."/$id/editar")->assertForbidden();
        $this->put(self::RUTA."/$id", ['nombre' => 'Otro'])->assertForbidden();
        $this->patch(self::RUTA."/$id/estado", ['activo' => 0])->assertForbidden();
        $this->delete(self::RUTA."/$id")->assertForbidden();
    }

    public function test_nadie_gestiona_permisos_ajenos_ni_sus_propios_roles(): void
    {
        $gestor = $this->gestor('ver', 'consultar', 'editar', 'eliminar');
        $propio = $gestor->roles()->sole();
        $menor = $this->rol(['acceso.roles.ver']);
        // Inactivo y con un permiso que el gestor no tiene: tampoco.
        $mayor = $this->rol(['acceso.usuarios.eliminar'], activo: false);
        $this->actingAs($gestor)->withSession(['auth.password_confirmed_at' => time()]);

        foreach ([$propio, $mayor] as $rol) {
            $this->put(self::RUTA."/$rol->id", ['nombre' => 'Cambiado'])->assertForbidden();
            $this->patch(self::RUTA."/$rol->id/estado", ['activo' => 1])->assertForbidden();
            $this->delete(self::RUTA."/$rol->id")->assertForbidden();
        }

        $this->put(self::RUTA."/$menor->id", ['nombre' => 'Cambiado'])->assertRedirect();
        $this->delete(self::RUTA."/$menor->id")->assertRedirect();
    }

    public function test_la_accion_vuelve_a_autorizar_dentro_de_la_transaccion(): void
    {
        $gestor = $this->gestor('editar');
        $rol = $this->rol();
        $this->assertTrue($gestor->can('update', $rol));

        // Le revocan el permiso después de que la petición ya lo comprobó.
        $gestor->roles()->sole()->concesiones()->delete();

        $this->expectException(AuthorizationException::class);
        app(AdministrarRoles::class)->actualizar($gestor, $rol, ['nombre' => 'Tarde']);
    }

    public function test_los_usuarios_del_rol_solo_los_ve_quien_consulta_usuarios(): void
    {
        $rol = $this->rol();
        User::factory()->create(['name' => 'Persona Asignada'])->roles()->attach($rol);

        $this->actingAs($this->gestor('ver', 'consultar'))->get(self::RUTA."/$rol->id")->assertOk()->assertDontSee('Persona Asignada');

        $this->superadmin();
        $this->get(self::RUTA."/$rol->id")->assertOk()->assertSee('Persona Asignada');
    }

    public function test_el_visor_de_auditoria_muestra_responsable_y_cambios(): void
    {
        $this->superadmin();
        $this->post(self::RUTA, ['nombre' => 'Almacén']);

        $this->get('/administracion/auditoria')->assertOk()->assertSee('rol.creado')->assertSee(auth()->user()->name)->assertSee('Almacén');
    }
}
