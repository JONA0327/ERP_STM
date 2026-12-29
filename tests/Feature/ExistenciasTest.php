<?php

namespace Tests\Feature;

use App\Actions\Inventario\ImportarApertura;
use App\Models\Apertura;
use App\Models\AperturaFila;
use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ExistenciasTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/inventario/existencias';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function con(string ...$permisos): User
    {
        $rol = Role::create(['nombre' => 'Rol '.uniqid()]);

        foreach ($permisos as $permiso) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "inventario.$permiso"]);
        }

        $user = User::factory()->create();
        $user->roles()->attach($rol);

        return $user;
    }

    private function producto(string $noParte, array $cambios = []): Producto
    {
        return Producto::create(['categoria' => 'Componente', 'no_parte' => $noParte, 'descripcion' => "Pieza $noParte", ...$cambios]);
    }

    /** @param  list<array<int, mixed>|array<string, mixed>>  $filas  Claves: columnas de ImportarApertura::COLUMNAS. */
    private function excel(array $filas, ?array $encabezados = null): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($ruta);
        $writer->addRow(Row::fromValues($encabezados ?? array_values(ImportarApertura::COLUMNAS)));

        foreach ($filas as $fila) {
            $valores = array_map(fn ($campo) => $fila[$campo] ?? null, array_keys(ImportarApertura::COLUMNAS));
            $estilos = array_map(fn ($valor) => $valor instanceof DateTimeImmutable ? new Style(format: 'yyyy-mm-dd') : new Style, $valores);
            $writer->addRow(Row::fromValuesWithStyles($valores, $estilos));
        }

        $writer->close();

        return new UploadedFile($ruta, 'existencias.xlsx', null, null, true);
    }

    private function fila(array $cambios = []): array
    {
        return [...['no_parte' => 'A-1', 'cantidad' => 2, 'fecha_aduana' => '15/03/2024', 'costo_mxn' => 100.5], ...$cambios];
    }

    private function cargar(array $filas, array $datos = [])
    {
        return $this->post(self::URL.'/cargar', [
            'archivo' => $this->excel($filas), 'fecha_conteo' => '2026-01-31', 'fecha_corte' => '2026-01-31', ...$datos,
        ]);
    }

    private function resultado(): array
    {
        return app(ImportarApertura::class)->analizar(Apertura::sole());
    }

    public function test_exige_permisos(): void
    {
        $this->actingAs($this->con('productos.ver'));
        $this->get(self::URL)->assertForbidden();
        $this->get(self::URL.'/plantilla')->assertForbidden();

        // Ver la pantalla no permite cargar; cargar sin costos tampoco.
        $this->actingAs($this->con('existencias.ver'));
        $this->get(self::URL)->assertOk();
        $this->get(self::URL.'/plantilla')->assertForbidden();
        $this->cargar([$this->fila()])->assertForbidden();
        $this->actingAs($this->con('existencias.ver', 'apertura.ver', 'apertura.consultar', 'apertura.cargar'));
        $this->cargar([$this->fila()])->assertForbidden();
        $this->get(self::URL.'/observaciones')->assertNotFound();
        // La plantilla trae el catálogo: exige además consultar productos.
        $this->get(self::URL.'/plantilla')->assertForbidden();

        $this->assertSame(0, Apertura::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_la_plantilla_trae_los_productos_activos_como_texto_y_se_puede_volver_a_cargar(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('0012', ['descripcion' => '=1+1']);
        $this->producto('B-2');
        $this->producto('OFF')->forceFill(['activo' => false])->save();

        $respuesta = $this->get(self::URL.'/plantilla')->assertOk();
        $reader = new Reader;
        $reader->open($respuesta->baseResponse->getFile()->getPathname());
        $filas = [];
        foreach ($reader->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = array_slice($fila->toArray(), 0, 3);
            }
            break;
        }
        $reader->close();

        $this->assertSame([['No. Parte', 'Descripcion', 'Categoria'], ['0012', '=1+1', 'Componente'], ['B-2', 'Pieza B-2', 'Componente']], $filas);
    }

    public function test_cargar_simula_sin_crear_existencias(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');

        // Los productos sin nada capturado se ignoran; el costo se redondea a centavos por renglón.
        $this->cargar([
            $this->fila(['cantidad' => 3, 'costo_mxn' => 10.333333, 'descripcion' => 'x']),
            ['no_parte' => 'A-1', 'descripcion' => 'Sin contar', 'categoria' => 'Componente'],
            $this->fila(['cantidad' => 0]),
        ])->assertRedirect(self::URL)->assertSessionHasNoErrors();

        $resultado = $this->resultado();
        $this->assertSame(['lista'], array_column($resultado, 'estado'));
        $this->assertSame([2 => 3100], array_column($resultado, 'importe', 'fila'));
        $this->assertSame('2024-03-15', $resultado[0]['fecha_aduana']);
        $this->assertSame([0, 0], [DB::table('inventario_partidas')->count(), DB::table('inventario_movimientos')->count()]);
        $this->get(self::URL)->assertOk()->assertSee('31.00')->assertSee('A-1')->assertSee('<details  open', false);

        $evento = Auditoria::where('accion', 'apertura.cargada')->sole();
        $this->assertSame(3100, $evento->despues['importe_centavos']);
        $this->assertSame(64, strlen($evento->despues['archivo_sha256']));
    }

    public function test_un_producto_sin_alta_queda_en_espera_y_pasa_a_listo_al_darlo_de_alta(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(), $this->fila(['no_parte' => 'NUEVO', 'cantidad' => 5]), $this->fila(['no_parte' => null])]);

        $this->assertSame(['lista', 'espera', 'espera'], array_column($this->resultado(), 'estado'));
        $this->get(self::URL)->assertSee('Advertencia')->assertSee('NUEVO')->assertSee('no está dado de alta')->assertSee('201.00');

        $this->producto('nuevo');
        $this->assertSame(['lista', 'lista', 'espera'], array_column($this->resultado(), 'estado'));
    }

    public function test_los_datos_faltantes_se_marcan_y_no_se_inventan(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->producto('P', ['usa_pedimento' => true, 'usa_lote' => true]);
        $this->cargar([
            $this->fila(['costo_mxn' => null, 'fecha_aduana' => '2018']),
            $this->fila(['no_parte' => 'P', 'pedimento' => 'N/A', 'fecha_aduana' => new DateTimeImmutable('2025-06-01')]),
        ]);

        [$primera, $segunda] = $this->resultado();
        $this->assertSame(['pendiente', 'pendiente'], [$primera['estado'], $segunda['estado']]);
        $this->assertNull($primera['importe']);
        $this->assertNull($primera['fecha_aduana']);
        $this->assertSame(2018, $primera['anio_aduana']);
        $this->assertStringContainsString('costo', implode(' ', $primera['avisos']));
        $this->assertStringContainsString('pedimento', implode(' ', $segunda['avisos']));
        $this->assertStringContainsString('lote', implode(' ', $segunda['avisos']));
        $this->assertSame('2025-06-01', $segunda['fecha_aduana']);
    }

    public function test_los_valores_invalidos_son_errores_con_su_fila(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([
            $this->fila(['cantidad' => -1]),
            $this->fila(['cantidad' => 'dos']),
            $this->fila(['cantidad' => null]),
            $this->fila(['cantidad' => 1.00001]),
            $this->fila(['costo_mxn' => -5]),
            $this->fila(['fecha_aduana' => '31/02/2025']),
            $this->fila(['fecha_aduana' => '01/01/2030']),
            $this->fila(['fecha_aduana' => 45000]),
            $this->fila(['reservado' => 'quizá']),
            $this->fila(['cantidad' => '=1+1']),
        ])->assertSessionHasNoErrors();

        $resultado = $this->resultado();
        $this->assertSame(array_fill(0, 10, 'error'), array_column($resultado, 'estado'));
        $this->assertSame(range(2, 11), array_column($resultado, 'fila'));
        $this->get(self::URL.'?ver=error')->assertSee('Cantidad contada');
    }

    public function test_reemplazar_no_duplica_y_conserva_los_archivos(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(), $this->fila(['pedimento' => 'P1'])]);
        $this->cargar([$this->fila(['cantidad' => 7])], ['fecha_corte' => '2026-02-15']);

        $apertura = Apertura::sole();
        $this->assertSame([2, '2026-02-15', 1], [$apertura->version, $apertura->fecha_corte->toDateString(), AperturaFila::count()]);
        $this->assertCount(2, Storage::disk('local')->allFiles('aperturas'));
        $this->assertSame(1, Auditoria::where('accion', 'apertura.reemplazada')->count());
    }

    public function test_una_apertura_aplicada_no_se_reemplaza(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila()]);
        Apertura::sole()->forceFill(['estado' => 'aplicado', 'alcance_aplicado' => 'GENERAL'])->save();

        $this->cargar([$this->fila()])->assertSessionHasErrors('archivo');
        $this->assertSame(1, Apertura::count());
    }

    public function test_rechaza_datos_y_archivos_que_no_sirven(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());

        $this->cargar([$this->fila()], ['fecha_corte' => null])->assertSessionHasErrors('fecha_corte');
        $this->cargar([$this->fila()], ['fecha_conteo' => '2999-01-01'])->assertSessionHasErrors('fecha_conteo');
        $this->cargar([['no_parte' => 'A-1']])->assertSessionHasErrors('archivo');
        $this->cargar([], ['archivo' => $this->excel([], ['No. Parte', 'Cantidad contada'])])->assertSessionHasErrors('archivo');
        $this->cargar([], ['archivo' => UploadedFile::fake()->createWithContent('x.xlsx', 'nada')])->assertSessionHasErrors('archivo');

        $this->assertSame(0, Apertura::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_sin_permiso_de_costos_no_se_ven_importes(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(['costo_mxn' => 4321.5]), $this->fila(['no_parte' => 'Z', 'costo_eur' => 'abc'])]);

        $this->actingAs($this->con('existencias.ver', 'apertura.ver', 'apertura.consultar'));
        $this->get(self::URL)->assertOk()->assertSee('A-1')->assertDontSee('8,643.00')->assertDontSee('4321.5')->assertDontSee('MXN')->assertSee('Hay un problema en los costos');
        $descarga = $this->get(self::URL.'/observaciones')->assertOk();
        $reader = new Reader;
        $reader->open($descarga->baseResponse->getFile()->getPathname());
        $texto = '';
        foreach ($reader->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $texto .= implode('|', $fila->toArray())."\n";
            }
        }
        $reader->close();

        $this->assertStringContainsString('Z', $texto);
        $this->assertStringNotContainsString('abc', $texto);
        $this->assertStringNotContainsString('Costo', $texto);
    }

    public function test_los_costos_largos_se_redondean_y_un_costo_cero_se_marca(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(['cantidad' => 3, 'costo_mxn' => 10 / 3]), $this->fila(['costo_mxn' => 0])]);

        [$largo, $cero] = $this->resultado();
        $this->assertSame(['lista', 1000], [$largo['estado'], $largo['importe']]);
        $this->assertSame(['pendiente', 0], [$cero['estado'], $cero['importe']]);
    }

    public function test_claves_que_parecen_el_mismo_numero_no_se_confunden(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        foreach (['0012', '12', '1.1', '1.10', '0'] as $clave) {
            $this->producto($clave);
        }
        $this->cargar(array_map(fn ($clave) => $this->fila(['no_parte' => $clave]), ['0012', '12', '1.1', '1.10', '0']));

        $this->assertSame(array_fill(0, 5, 'lista'), array_column($this->resultado(), 'estado'));
    }

    public function test_cifras_y_textos_desmedidos_no_rompen_la_pantalla(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');

        $this->cargar([$this->fila(['observaciones' => str_repeat('a', 501)])])->assertSessionHasErrors('archivo');
        $anchos = array_merge(array_values(ImportarApertura::COLUMNAS), array_fill(0, 100, 'x'));
        $this->cargar([], ['archivo' => $this->excel([], $anchos)])->assertSessionHasErrors('archivo');
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->cargar([$this->fila(['cantidad' => 999999999, 'costo_mxn' => 999999999]), $this->fila(['fecha_aduana' => '1905'])])
            ->assertSessionHasNoErrors();
        $this->assertSame(['error', 'error'], array_column($this->resultado(), 'estado'));
        $this->get(self::URL)->assertOk();
    }

    public function test_el_archivo_de_observaciones_no_reemplaza_el_borrador(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(), $this->fila(['no_parte' => 'Z'])]);
        $descarga = $this->get(self::URL.'/observaciones')->assertOk()->baseResponse->getFile()->getPathname();

        $this->post(self::URL.'/cargar', [
            'archivo' => new UploadedFile($descarga, 'o.xlsx', null, null, true), 'fecha_conteo' => '2026-01-31', 'fecha_corte' => '2026-01-31',
        ])->assertSessionHasErrors('archivo');
        $this->assertSame(2, AperturaFila::count());
    }

    public function test_la_auditoria_registra_descargas_y_versiones_sin_mostrar_importes(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila(['costo_mxn' => 4321.5])], ['observaciones' => 'Primer conteo']);
        $this->get(self::URL.'/observaciones')->assertOk();

        $carga = Auditoria::where('accion', 'apertura.cargada')->sole();
        $this->assertSame([1, 'Primer conteo'], [$carga->despues['version'], $carga->despues['observaciones']]);
        Storage::disk('local')->assertExists('aperturas/'.$carga->despues['archivo_guardado']);
        $this->assertSame(1, Auditoria::where('accion', 'apertura.descargada')->count());

        $rol = Role::create(['nombre' => 'Auditor']);
        foreach (['ver', 'consultar'] as $accion) {
            $rol->concesiones()->insert(['role_id' => $rol->id, 'permiso' => "acceso.auditoria.$accion"]);
        }
        $auditor = User::factory()->create();
        $auditor->roles()->attach($rol);
        $this->actingAs($auditor)->get('/administracion/auditoria')->assertOk()->assertSee('apertura.cargada')->assertDontSee('importe_centavos');
    }

    public function test_hoy_es_el_dia_del_negocio_y_no_el_de_utc(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        // 1 de febrero a las 03:00 en UTC todavía es 31 de enero en México.
        $this->travelTo('2026-02-01 03:00:00');

        $this->cargar([$this->fila()], ['fecha_corte' => '2026-02-01'])->assertSessionHasErrors('fecha_corte');
        $this->cargar([$this->fila()])->assertSessionHasNoErrors();
    }

    public function test_la_base_no_repite_un_renglon(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->cargar([$this->fila()]);

        $this->expectException(QueryException::class);
        DB::table('inventario_apertura_filas')->insert((array) DB::table('inventario_apertura_filas')->select('apertura_id', 'fila', 'datos')->first());
    }

    public function test_la_base_impide_cantidades_imposibles_y_dos_aperturas(): void
    {
        $usuario = User::factory()->create();
        $producto = $this->producto('A-1');
        $apertura = fn () => DB::table('inventario_aperturas')->insert([
            'estado' => 'aplicado', 'alcance_aplicado' => 'GENERAL', 'fecha_conteo' => '2026-01-01', 'fecha_corte' => '2026-01-01',
            'archivo_nombre' => 'a.xlsx', 'archivo_ruta' => 'a', 'archivo_sha256' => str_repeat('0', 64), 'cargada_por' => $usuario->id,
        ]);
        $partida = fn (int $disponible) => DB::table('inventario_partidas')->insert([
            'producto_id' => $producto->id, 'origen' => 'COMPRA_DIRECTA', 'cantidad_original' => 5, 'cantidad_disponible' => $disponible,
        ]);
        $rechaza = function (callable $accion) {
            try {
                $accion();
                $this->fail('La base aceptó un dato imposible.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };

        $apertura();
        $rechaza($apertura);
        $partida(5);

        if (DB::getDriverName() !== 'sqlite') {
            $rechaza(fn () => $partida(6));
            $rechaza(fn () => $partida(-1));
        }
    }
}
