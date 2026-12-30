<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** La fecha de embarque ordena la antigüedad; puede completarse después sin tocar cantidades. */
class FechaEmbarqueTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/inventario/existencias';

    private int $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->producto = Producto::create(['categoria' => 'Componente', 'no_parte' => 'A-1', 'descripcion' => 'Pieza'])->id;
    }

    private function partida(string $lote, ?string $embarque, ?string $aduana = null): int
    {
        return DB::table('inventario_partidas')->insertGetId([
            'producto_id' => $this->producto, 'origen' => 'INVENTARIO_INICIAL', 'lote' => $lote, 'fecha_embarque' => $embarque,
            'fecha_aduana' => $aduana, 'cantidad_original' => 4, 'cantidad_disponible' => 4,
        ]);
    }

    private function con(string ...$permisos): User
    {
        $rol = Role::create(['nombre' => 'Rol '.uniqid()]);

        foreach ($permisos as $permiso) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "inventario.existencias.$permiso"]);
        }

        $user = User::factory()->create();
        $user->roles()->attach($rol);

        return $user;
    }

    private function completar(int $partida, string $fecha)
    {
        return $this->withSession(['auth.password_confirmed_at' => time()])->post(self::URL."/partidas/$partida/embarque", ['fecha_embarque' => $fecha]);
    }

    public function test_ordena_por_embarque_y_no_por_aduana(): void
    {
        $this->partida('SIN-FECHA', null, '2020-01-01');
        $this->partida('EMBARCADA-DESPUES', '2025-05-01', '2025-05-10');
        $this->partida('EMBARCADA-ANTES', '2025-01-01', '2025-09-01');
        $this->actingAs(User::factory()->superadmin()->create());

        $this->get(self::URL."?producto=$this->producto")->assertSeeInOrder(['EMBARCADA-ANTES', 'EMBARCADA-DESPUES', 'SIN-FECHA']);
    }

    public function test_completar_la_fecha_pide_permiso_se_audita_y_no_toca_cantidades(): void
    {
        $id = $this->partida('L-1', null);

        $this->actingAs($this->con('ver', 'consultar'));
        $this->completar($id, '2025-01-01')->assertForbidden();
        $this->get(self::URL."?producto=$this->producto")->assertDontSee("partidas/$id/embarque");

        $this->actingAs($this->con('ver', 'consultar', 'completar_fecha'));
        $this->get(self::URL."?producto=$this->producto")->assertSee("partidas/$id/embarque");
        $this->completar($id, '2999-01-01')->assertSessionHasErrors('fecha_embarque');
        $this->completar($id, '2025-01-01')->assertSessionHasNoErrors();

        $partida = DB::table('inventario_partidas')->find($id);
        $this->assertSame(['2025-01-01', 4.0], [substr($partida->fecha_embarque, 0, 10), (float) $partida->cantidad_disponible]);
        $auditoria = Auditoria::sole();
        $this->assertSame('2025-01-01', $auditoria->despues['fecha_embarque']);

        // Una fecha ya capturada no se cambia.
        $this->completar($id, '2024-01-01')->assertSessionHasErrors('apertura');
        $this->assertSame(1, Auditoria::count());
    }

    public function test_no_pasa_de_la_fecha_de_corte(): void
    {
        $admin = User::factory()->superadmin()->create();
        $apertura = DB::table('inventario_aperturas')->insertGetId([
            'fecha_conteo' => '2025-06-30', 'fecha_corte' => '2025-06-30', 'archivo_nombre' => 'a.xlsx', 'archivo_ruta' => 'a', 'archivo_sha256' => str_repeat('a', 64), 'cargada_por' => $admin->id,
        ]);
        $fila = DB::table('inventario_apertura_filas')->insertGetId(['apertura_id' => $apertura, 'fila' => 2, 'datos' => '{}']);
        $id = $this->partida('L-1', null);
        DB::table('inventario_partidas')->where('id', $id)->update(['apertura_fila_id' => $fila]);
        $this->actingAs($admin);

        $this->completar($id, '2025-07-01')->assertSessionHasErrors('apertura');
        $this->completar($id, '2025-06-30')->assertSessionHasNoErrors();
        $this->completar(999999, '2025-01-01')->assertNotFound();
        $this->post(self::URL.'/partidas/99999999999999999999/embarque')->assertNotFound();
    }
}
