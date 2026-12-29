<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class AutorizacionTest extends TestCase
{
    use RefreshDatabase;

    private function rol(array $permisos, bool $activo = true): Role
    {
        $rol = Role::create(['nombre' => 'rol '.uniqid(), 'activo' => $activo]);
        $rol->concesiones()->insert(array_map(fn ($permiso) => ['role_id' => $rol->id, 'permiso' => $permiso], $permisos));

        return $rol;
    }

    public function test_sin_permiso_se_deniega_y_con_el_permiso_se_permite(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/administracion/roles')->assertForbidden();
        $this->get('/administracion/usuarios')->assertForbidden();
        $this->get('/seccion/almacenes')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('Roles y Permisos')->assertDontSee('Existencias');

        $user->roles()->attach($this->rol(['acceso.roles.ver']));

        $this->get('/administracion/roles')->assertOk()->assertSee('Roles y Permisos');
        $this->get('/administracion/usuarios')->assertForbidden();
    }

    public function test_revocar_surte_efecto_y_un_rol_inactivo_no_concede(): void
    {
        $user = User::factory()->create();
        $roles = $this->rol(['acceso.roles.ver']);
        $user->roles()->attach($roles);
        $otro = User::factory()->create();
        $otro->roles()->attach($this->rol(['acceso.usuarios.ver'], activo: false));
        $this->actingAs($otro)->get('/administracion/usuarios')->assertForbidden();

        $this->actingAs($user)->get('/administracion/roles')->assertOk();
        $this->get('/administracion/usuarios')->assertForbidden();

        // Revocar surte efecto en la siguiente petición.
        $roles->concesiones()->delete();
        $this->get('/administracion/roles')->assertForbidden();
    }

    public function test_superadministrador_accede_a_todo_el_catalogo_y_a_modulos_nuevos(): void
    {
        $super = User::factory()->superadmin()->create();
        $comun = User::factory()->create();
        $comun->roles()->attach($this->rol(['acceso.roles.ver']));

        $this->actingAs($super)->get('/administracion/usuarios')->assertOk();
        $this->get('/seccion/almacenes')->assertOk();

        config(['permisos' => config('permisos') + ['compras.ordenes.ver' => ['etiqueta' => 'Ver órdenes', 'depende' => []]]]);

        $this->assertTrue(Gate::forUser($super)->allows('compras.ordenes.ver'));
        $this->assertFalse(Gate::forUser($comun)->allows('compras.ordenes.ver'));
        // Una clave que no está en el catálogo no se concede a nadie.
        $this->assertFalse(Gate::forUser($super)->allows('compras.ordenes.borrar'));
    }

    public function test_una_cuenta_no_activa_no_tiene_permisos(): void
    {
        $super = User::factory()->superadmin()->create();
        $super->forceFill(['deshabilitado_at' => now()])->save();

        $this->assertFalse(Gate::forUser($super)->allows('acceso.roles.ver'));

        $eliminado = User::factory()->superadmin()->create();
        $eliminado->delete();
        $this->assertFalse(Gate::forUser($eliminado)->allows('acceso.roles.ver'));
    }

    public function test_el_catalogo_declara_dependencias_validas_y_sin_ciclos(): void
    {
        $declarados = [];

        foreach (config('permisos') as $clave => $permiso) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+\.[a-z_]+$/', $clave);
            // Cada dependencia se declara antes: así no puede haber ciclos.
            $this->assertEmpty(array_diff($permiso['depende'], $declarados), $clave);
            $declarados[] = $clave;
            // La matriz agrupa y nombra con estas claves.
            foreach (['modulo', 'submodulo', 'etiqueta'] as $campo) {
                $this->assertNotEmpty($permiso[$campo] ?? null, "$clave sin $campo");
            }
        }
    }

    public function test_toda_ruta_protegida_declara_su_permiso(): void
    {
        // Toda ruta nueva exige sesión y permiso, salvo que se añada aquí a propósito.
        $sinPermiso = ['/', 'up', 'login', 'dashboard', 'logout', 'confirmar-contrasena', 'cambiar-contrasena', 'storage/{path}'];

        foreach (Route::getRoutes() as $ruta) {
            if (in_array($ruta->uri(), $sinPermiso, true)) {
                continue;
            }

            $middleware = $ruta->gatherMiddleware();
            $this->assertContains('auth', $middleware, $ruta->uri());
            $this->assertNotEmpty(preg_grep('/^can:/', $middleware), $ruta->uri());
        }
    }

    public function test_el_rol_superadministrador_no_se_modifica_ni_elimina(): void
    {
        $rol = Role::where('clave', Role::SUPERADMIN)->sole();

        foreach ([fn () => $rol->update(['activo' => false]), fn () => $rol->delete()] as $intento) {
            try {
                $intento();
                $this->fail('El rol protegido aceptó un cambio.');
            } catch (LogicException) {
                $this->assertTrue($rol->fresh()->activo);
            }
        }
    }

    public function test_el_comando_crea_el_primer_superadministrador_y_lo_audita_una_vez(): void
    {
        $this->artisan('erp:superadmin', ['email' => 'Jefa@Example.com'])
            ->expectsQuestion('Nombre', 'La Jefa')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'muy-secreta-1')
            ->expectsQuestion('Repite la contraseña', 'muy-secreta-1')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('jefa@example.com', $user->email);
        $this->assertTrue($user->esSuperadministrador());
        $this->assertTrue(Hash::check('muy-secreta-1', $user->password));

        $this->artisan('erp:superadmin', ['email' => 'jefa@example.com'])->assertSuccessful();

        $this->assertSame(['usuario.creado', 'superadministrador.asignado'], Auditoria::orderBy('id')->pluck('accion')->all());
        $this->assertNull(Auditoria::first()->actor_id);
        $this->assertStringNotContainsString('secreta', Auditoria::all()->toJson());
        $this->assertStringNotContainsString('password', Auditoria::all()->toJson());
    }

    public function test_el_comando_rechaza_cuentas_inseguras_y_contrasenas_que_no_coinciden(): void
    {
        $debil = User::factory()->create(); // contraseña 'password'
        $inactiva = User::factory()->create(['password' => 'otra-muy-secreta']);
        $inactiva->forceFill(['deshabilitado_at' => now()])->save();

        $this->artisan('erp:superadmin', ['email' => $debil->email])->assertFailed();
        $this->artisan('erp:superadmin', ['email' => $inactiva->email])->assertFailed();
        $this->artisan('erp:superadmin', ['email' => 'nueva@example.com'])
            ->expectsQuestion('Nombre', 'Nueva')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'muy-secreta-1')
            ->expectsQuestion('Repite la contraseña', 'muy-secreta-2')
            ->assertFailed();

        $this->assertDatabaseCount('role_user', 0);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_si_falla_la_auditoria_no_se_aplica_el_cambio(): void
    {
        $user = User::factory()->create(['password' => 'otra-muy-secreta']);
        Auditoria::creating(fn () => throw new RuntimeException('sin auditoría'));

        try {
            $this->artisan('erp:superadmin', ['email' => $user->email])->run();
            $this->fail('El comando debía fallar.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('role_user', 0);
        }
    }

    public function test_la_auditoria_filtra_campos_y_no_se_puede_alterar(): void
    {
        $user = User::factory()->create();
        Auditoria::registrar('usuario.editado', $user, ['name' => 'A', 'password' => 'x'], ['name' => 'B', 'remember_token' => 'y']);

        $evento = Auditoria::sole();
        $this->assertSame(['name' => 'A'], $evento->antes);
        $this->assertSame(['name' => 'B'], $evento->despues);
        $this->assertSame('usuario', $evento->sujeto_tipo);

        foreach ([fn () => $evento->forceFill(['accion' => 'otra'])->save(), fn () => $evento->delete()] as $intento) {
            try {
                $intento();
                $this->fail('La auditoría aceptó un cambio.');
            } catch (LogicException) {
                $this->assertSame('usuario.editado', Auditoria::sole()->accion);
            }
        }
    }
}
