<?php

namespace Tests\Feature;

use App\Actions\Inventario\AplicarApertura;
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
use RuntimeException;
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
        return [...['no_parte' => 'A-1', 'cantidad' => 2, 'fecha_embarque' => '01/03/2024', 'fecha_aduana' => '15/03/2024', 'costo_mxn' => 100.5], ...$cambios];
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
        ])->assertRedirect(self::URL.'/carga')->assertSessionHasNoErrors();

        $resultado = $this->resultado();
        $this->assertSame(['lista'], array_column($resultado, 'estado'));
        $this->assertSame([2 => 3100], array_column($resultado, 'importe', 'fila'));
        $this->assertSame('2024-03-15', $resultado[0]['fecha_aduana']);
        $this->assertSame([0, 0], [DB::table('inventario_partidas')->count(), DB::table('inventario_movimientos')->count()]);
        $this->get(self::URL.'/carga')->assertOk()->assertSee('31.00')->assertSee('A-1')->assertSee('<details  open', false);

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
        $this->get(self::URL.'/carga')->assertSee('Advertencia')->assertSee('NUEVO')->assertSee('no está dado de alta')->assertSee('201.00');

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
        $this->get(self::URL.'/carga?ver=error')->assertSee('Cantidad contada');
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
        $this->get(self::URL.'/carga')->assertOk()->assertSee('A-1')->assertDontSee('8,643.00')->assertDontSee('4321.5')->assertDontSee('MXN')->assertSee('Hay un problema en los costos');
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
        $this->get(self::URL.'/carga')->assertOk();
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

    /** El identificador que viaja oculto en el botón de la pantalla. */
    private function revision(): string
    {
        preg_match('/name="revision" value="([^"]+)"/', $this->get(self::URL.'/carga')->getContent(), $encontrado);

        return $encontrado[1] ?? 'ninguna';
    }

    private function paso(string $cual, array $datos = [])
    {
        return $this->withSession(['auth.password_confirmed_at' => time()])
            ->post(self::URL."/$cual", ['revision' => $this->revision(), ...$datos]);
    }

    private function aplicada(array $filas): User
    {
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin);
        $this->cargar($filas)->assertSessionHasNoErrors();
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->paso('aplicar')->assertSessionHasNoErrors();

        return $admin;
    }

    private function partidas(): array
    {
        return DB::table('inventario_partidas')->orderBy('id')->get()->all();
    }

    public function test_aprobar_y_aplicar_crea_partidas_y_movimientos_una_sola_vez(): void
    {
        $producto = $this->producto('A-1');
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin);
        $this->cargar([
            $this->fila(['cantidad' => 3, 'costo_mxn' => 10 / 3, 'lote' => 'L1', 'pedimento' => 'P1', 'reservado' => 'Si']),
            $this->fila(['costo_mxn' => null, 'fecha_aduana' => '2018', 'pedimento' => 'N/A']),
            $this->fila(['no_parte' => 'NUEVO']),
        ]);

        // Sin aprobar no se aplica.
        $this->paso('aplicar')->assertSessionHasErrors('apertura');
        $this->assertSame([], $this->partidas());
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->assertSame('aprobado', Apertura::sole()->estado);
        $this->assertSame([], $this->partidas());
        $this->paso('aplicar')->assertSessionHasNoErrors();
        $this->paso('aplicar')->assertSessionHasErrors('apertura');

        $apertura = Apertura::sole();
        $this->assertSame(['aplicado', 'GENERAL', $admin->id, $admin->id], [$apertura->estado, $apertura->alcance_aplicado, (int) $apertura->aprobada_por, (int) $apertura->aplicada_por]);
        [$primera, $segunda] = $this->partidas();
        $this->assertCount(2, $this->partidas());
        $this->assertSame([$producto->id, 'INVENTARIO_INICIAL', 'L1', 'P1', 1000, 1000], [
            (int) $primera->producto_id, $primera->origen, $primera->lote, $primera->pedimento,
            (int) $primera->importe_original_centavos, (int) $primera->importe_disponible_centavos,
        ]);
        $this->assertEquals([3, 3, 3.333333, 1], [$primera->cantidad_original, $primera->cantidad_disponible, $primera->costo_unitario_mxn, $primera->reservada]);
        $this->assertStringStartsWith('2024-03-15', $primera->fecha_aduana);
        // Lo que falta no se inventa; sin referencia se genera un identificador de lote.
        $this->assertSame([null, null, null, 2018, null], [$segunda->costo_unitario_mxn, $segunda->importe_original_centavos, $segunda->fecha_aduana, (int) $segunda->anio_aduana, $segunda->pedimento]);
        $this->assertStringStartsWith('INI-20260131-', $segunda->lote);
        $this->assertSame(2, DB::table('inventario_movimientos')->where('tipo', 'entrada')->count());
        $this->assertSame('2026-01-31', substr(DB::table('inventario_movimientos')->value('fecha_efectiva'), 0, 10));
        $this->assertSame(1, Auditoria::where('accion', 'apertura.aplicada')->count());

        $this->get(self::URL.'/carga')->assertOk()->assertSee('Aplicado')->assertSee('En inventario');
        $this->cargar([$this->fila()])->assertSessionHasErrors('archivo');
    }

    public function test_no_se_aprueba_con_errores_ni_algo_distinto_de_lo_visto(): void
    {
        $this->producto('A-1');
        $this->actingAs(User::factory()->superadmin()->create());

        $this->cargar([$this->fila(), $this->fila(['cantidad' => -1])]);
        $this->paso('aprobar')->assertSessionHasErrors('apertura');

        $this->cargar([$this->fila(), $this->fila(['no_parte' => 'NUEVO'])]);
        $vista = $this->revision();
        // Alguien da de alta el producto: ahora entraría un renglón que no se vio.
        $this->producto('NUEVO');
        $this->paso('aprobar', ['revision' => $vista])->assertSessionHasErrors('apertura');
        $this->assertSame('borrador', Apertura::sole()->estado);

        // Cambiar el archivo después de aprobar obliga a aprobar otra vez.
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->cargar([$this->fila(['cantidad' => 9])]);
        $this->assertSame(['borrador', null], [Apertura::sole()->estado, Apertura::sole()->huella_aprobada]);
        $this->paso('aplicar')->assertSessionHasErrors('apertura');
        $this->assertSame([], $this->partidas());
    }

    public function test_control_reversion_desactualizada(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila(), $this->fila(['no_parte' => 'NUEVO'])]);
        $marca = AplicarApertura::marca(Apertura::sole());
        $this->producto('NUEVO');
        $this->paso('aplicar-en-espera')->assertSessionHasNoErrors();
        $this->paso('revertir', ['motivo' => 'Prueba', 'revision' => $marca])->assertSessionHasErrors('apertura');
        $this->assertSame('aplicado', Apertura::sole()->estado);
    }

    public function test_control_exento_e_historial(): void
    {
        $id = $this->producto('A-1')->id;
        $this->aplicada([$this->fila(['fecha_aduana' => null])]);
        $this->get(self::URL."?producto=$id")->assertDontSee('Falta: fecha de aduana');
        $this->get(self::URL.'?pendientes=1')->assertDontSee('Pieza A-1');
        $this->paso('revertir', ['motivo' => 'Corrección'])->assertSessionHasNoErrors();
        $this->cargar([$this->fila()]);
        $this->get(self::URL.'/carga')->assertSee('Historial de cargas')->assertSee('Reversión registrada');
    }

    public function test_control_corte_distinto_requiere_conciliacion(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->cargar([$this->fila()], ['fecha_corte' => '2026-02-01'])->assertSessionHasNoErrors();
        $this->paso('aprobar')->assertSessionHasErrors('apertura');
        $this->cargar([$this->fila()], ['fecha_corte' => '2026-01-30'])->assertSessionHasErrors('fecha_corte');
    }

    public function test_lo_que_estaba_en_espera_se_aplica_despues_una_sola_vez(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila(), $this->fila(['no_parte' => 'NUEVO', 'cantidad' => 5])]);
        $this->assertCount(1, $this->partidas());
        $this->paso('aplicar-en-espera')->assertSessionHasErrors('apertura');

        $this->producto('NUEVO');
        $this->get(self::URL.'/carga')->assertSee('Aplicar renglones listos');
        $this->paso('aplicar-en-espera')->assertSessionHasNoErrors();
        $this->paso('aplicar-en-espera')->assertSessionHasErrors('apertura');

        $this->assertCount(2, $this->partidas());
        $this->assertEquals(5, $this->partidas()[1]->cantidad_disponible);
        $this->assertSame(1, Auditoria::where('accion', 'apertura.pendientes_aplicados')->count());
    }

    public function test_revertir_deja_el_saldo_en_cero_sin_borrar_y_permite_volver_a_cargar(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila(), $this->fila(['cantidad' => 4])]);

        $this->paso('revertir')->assertSessionHasErrors('motivo');
        $this->paso('revertir', ['motivo' => 'Prueba'])->assertSessionHasNoErrors();
        $this->paso('revertir', ['motivo' => 'Otra'])->assertSessionHasErrors('apertura');

        $this->assertSame(['revertido', null], [Apertura::sole()->estado, Apertura::sole()->alcance_aplicado]);
        $this->assertSame(['revertido', 'revertido'], array_column($this->resultado(), 'estado'));
        $this->assertCount(2, $this->partidas());
        $this->assertEquals([0, 0, 0, 0], [...array_column($this->partidas(), 'cantidad_disponible'), ...array_column($this->partidas(), 'importe_disponible_centavos')]);
        $this->assertEquals(0, DB::table('inventario_movimientos')->sum('cantidad'));
        $this->assertSame(2, DB::table('inventario_movimientos')->whereNotNull('revierte_id')->count());
        $this->assertSame('Prueba', Auditoria::where('accion', 'apertura.revertida')->sole()->motivo);

        $this->cargar([$this->fila()])->assertSessionHasNoErrors();
        $this->assertSame(2, Apertura::count());
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->paso('aplicar')->assertSessionHasNoErrors();
        $this->assertCount(3, $this->partidas());
    }

    public function test_cada_paso_exige_su_permiso_y_contrasena(): void
    {
        $this->producto('A-1');
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin);
        $this->cargar([$this->fila()]);

        $this->post(self::URL.'/aprobar', ['revision' => $this->revision()])->assertRedirect('/confirmar-contrasena');

        $soloCarga = ['existencias.ver', 'apertura.ver', 'apertura.consultar', 'apertura.cargar', 'costos.consultar', 'productos.consultar'];
        $this->actingAs($this->con(...$soloCarga));
        foreach (['aprobar', 'aplicar', 'aplicar-en-espera', 'revertir'] as $cual) {
            $this->paso($cual, ['motivo' => 'x'])->assertForbidden();
        }
        $this->assertSame('borrador', Apertura::sole()->estado);

        // Un permiso adicional basta, aunque sea quien carga.
        $persona = $this->con(...$soloCarga);
        DB::table('user_permissions')->insert(array_map(
            fn (string $accion) => ['user_id' => $persona->id, 'permiso' => "inventario.apertura.$accion"], ['aprobar', 'aplicar'],
        ));
        $this->actingAs($persona);
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->paso('aplicar')->assertSessionHasNoErrors();
        $this->assertCount(1, $this->partidas());
    }

    public function test_una_pantalla_vieja_no_aplica_ni_revierte_otra_cosa(): void
    {
        $this->producto('A-1');
        $this->actingAs(User::factory()->superadmin()->create());
        $this->cargar([$this->fila()]);
        $this->paso('aprobar');
        $vieja = $this->revision();

        // Otra persona cambia el archivo y lo aprueba.
        $this->cargar([$this->fila(['cantidad' => 9])]);
        $this->paso('aprobar');
        $this->paso('aplicar', ['revision' => $vieja])->assertSessionHasErrors('apertura');
        $this->assertSame([], $this->partidas());

        $this->paso('aplicar')->assertSessionHasNoErrors();
        // Pantalla abierta sobre esta apertura; otra persona la revierte y aplica una nueva.
        $marca = AplicarApertura::marca(Apertura::sole());
        $this->paso('revertir', ['motivo' => 'x', 'revision' => $marca])->assertSessionHasNoErrors();
        $this->cargar([$this->fila()]);
        $this->paso('aprobar');
        $this->paso('aplicar')->assertSessionHasNoErrors();

        $this->paso('revertir', ['motivo' => 'x', 'revision' => $marca])->assertSessionHasErrors('apertura');
        $this->assertSame('aplicado', Apertura::latest('id')->first()->estado);
    }

    public function test_un_fallo_a_la_mitad_no_deja_nada(): void
    {
        $this->producto('A-1');
        $this->actingAs(User::factory()->superadmin()->create());
        $this->cargar([$this->fila(), $this->fila(['cantidad' => 4])]);
        $this->paso('aprobar');
        $movimientos = 0;
        DB::listen(function ($consulta) use (&$movimientos) {
            if (str_starts_with($consulta->sql, 'insert') && str_contains($consulta->sql, 'inventario_movimientos') && ++$movimientos === 2) {
                throw new RuntimeException('fallo provocado');
            }
        });

        $this->paso('aplicar')->assertServerError();

        $this->assertSame(['aprobado', null], [Apertura::sole()->estado, Apertura::sole()->alcance_aplicado]);
        $this->assertSame([0, 0], [count($this->partidas()), DB::table('inventario_movimientos')->count()]);
    }

    public function test_con_movimientos_posteriores_no_se_revierte_y_lo_pendiente_sigue_visible(): void
    {
        $this->producto('A-1');
        $admin = $this->aplicada([$this->fila(['costo_mxn' => null])]);
        $this->get(self::URL.'/carga?ver=pendiente')->assertSee('Aplicados con datos pendientes')->assertSee('Falta el costo de apertura');

        DB::table('inventario_movimientos')->insert([
            'partida_id' => $this->partidas()[0]->id, 'tipo' => 'salida', 'cantidad' => -1,
            'fecha_efectiva' => '2026-02-01', 'usuario_id' => $admin->id, 'clave_idempotencia' => 'salida:1',
        ]);
        $this->paso('revertir', ['motivo' => 'x'])->assertSessionHasErrors('apertura');
        $this->assertSame('aplicado', Apertura::sole()->estado);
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

    public function test_la_consulta_suma_por_producto_y_muestra_cada_partida(): void
    {
        $this->producto('A-1');
        $this->producto('B-2', ['usa_pedimento' => true]);
        $this->aplicada([
            $this->fila(['lote' => 'EMB-1', 'cantidad' => 2, 'costo_mxn' => 100]),
            $this->fila(['lote' => 'EMB-2', 'cantidad' => 3, 'costo_mxn' => 50, 'reservado' => 'Si']),
            $this->fila(['no_parte' => 'B-2', 'cantidad' => 7, 'lote' => 'EMB-3']),
            $this->fila(['no_parte' => 'SIN-ALTA', 'cantidad' => 9]),
        ]);

        $this->get(self::URL)->assertOk()
            ->assertSeeInOrder(['A-1', 'Pieza A-1', '350.00', 'B-2'])
            ->assertSee('703.50')
            ->assertSee('1,053.50')
            ->assertSee('1 renglón del inventario inicial todavía no está sumado')
            ->assertDontSee('SIN-ALTA');

        $id = Producto::where('no_parte', 'A-1')->value('id');
        $this->get(self::URL."?producto=$id")->assertOk()
            ->assertSee(['EMB-1', 'EMB-2', 'Inventario inicial', '15/03/2024', '31/01/2026', 'Reservada'])
            ->assertDontSee('EMB-3');

        $this->get(self::URL.'?q=b-2')->assertSee('Pieza B-2')->assertDontSee('Pieza A-1');
        // B-2 usa pedimento y no lo trae.
        $this->get(self::URL.'?pendientes=1')->assertSee('Pieza B-2')->assertDontSee('Pieza A-1');
        // Con el alta hecha, el renglón sigue sin sumar y el aviso se mantiene.
        $this->producto('SIN-ALTA');
        $this->get(self::URL)->assertSee('1 renglón del inventario inicial todavía no está sumado');
        $this->get(self::URL.'?origen=RECEPCION_OC')->assertSee('No hay existencias');
        $this->get(self::URL.'?origen[]=x&q[]=y&producto=abc')->assertOk();
    }

    public function test_la_consulta_exige_permiso_y_oculta_los_costos(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila(['cantidad' => 2, 'costo_mxn' => 0]), $this->fila(['cantidad' => 1, 'costo_mxn' => 4321])]);
        $id = Producto::value('id');

        $this->actingAs($this->con('existencias.ver'));
        $this->get(self::URL)->assertOk()->assertSee('No tienes permiso para consultar')->assertDontSee('A-1');

        $this->actingAs($this->con('existencias.ver', 'existencias.consultar'));
        // La tabla es la entrada; la carga es otra pantalla, con su permiso.
        $this->get(self::URL.'/carga')->assertForbidden();
        $this->get(self::URL)->assertDontSee('Cargar Excel')->assertDontSee('/existencias/carga');

        foreach (['', "?producto=$id"] as $query) {
            $this->get(self::URL.$query)->assertOk()
                ->assertSee('A-1')
                ->assertDontSee('MXN')->assertDontSee('4,321')->assertDontSee('costo');
        }

        // Sin permiso sobre el inventario inicial no se ve de qué carga salió.
        $this->get(self::URL."?producto=$id")->assertDontSee('existencias.xlsx')->assertDontSee('Carga')->assertDontSee('Corte ');
        // Pedir por id un producto sin existencias no muestra el catálogo.
        $otro = $this->producto('OCULTO-9')->id;
        $this->get(self::URL."?producto=$otro")->assertDontSee('OCULTO-9');

        // El filtro de pendientes no delata cuáles tienen costo en cero.
        $this->get(self::URL.'?pendientes=1')->assertSee('No hay existencias');
    }

    public function test_lo_revertido_no_aparece_en_la_consulta(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila()]);
        $this->paso('revertir', ['motivo' => 'prueba', 'revision' => AplicarApertura::marca(Apertura::sole())]);

        $this->get(self::URL)->assertSee('No hay existencias')->assertDontSee('Pieza A-1');
    }

    public function test_la_consulta_suma_origenes_y_dice_que_le_falta_a_cada_partida(): void
    {
        $id = $this->producto('A-1', ['usa_lote' => true])->id;
        // Un lote capturado que empieza con INI- no es el generado.
        $this->aplicada([$this->fila(['lote' => 'INI-2025-A', 'cantidad' => 2, 'costo_mxn' => 100])]);
        DB::table('inventario_partidas')->insert([
            'producto_id' => $id, 'origen' => 'COMPRA_DIRECTA', 'lote' => 'INI-20260131-00099',
            'cantidad_original' => 5, 'cantidad_disponible' => 5,
        ]);

        $this->get(self::URL)->assertSeeInOrder(['7', 'piezas', '200.00', '5 piezas sin costo']);
        $this->get(self::URL."?producto=$id")->assertSee('Falta: fecha de embarque, lote, costo');
        $this->get(self::URL."?producto=$id&origen=COMPRA_DIRECTA")->assertSee('INI-20260131-00099')->assertDontSee('INI-2025-A');
        $this->get(self::URL."?producto=$id&origen=INVENTARIO_INICIAL")->assertSee('INI-2025-A')->assertDontSee('Falta:');

        $this->actingAs($this->con('existencias.ver', 'existencias.consultar'));
        $this->get(self::URL."?producto=$id")->assertSee('Falta: fecha de embarque, lote')->assertDontSee('costo');
    }

    public function test_la_entrada_es_la_tabla_y_la_carga_va_en_otra_pantalla(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $this->get(self::URL)->assertSee('Cargar Excel')->assertDontSee('name="archivo"', false);

        $this->cargar([$this->fila()])->assertRedirect(self::URL.'/carga');
        $this->get(self::URL)->assertSee('todavía no se ha sumado')->assertSee('Revisar y aplicar');
        $this->paso('aprobar')->assertRedirect(self::URL.'/carga');
        // Ya sumado, se vuelve a la tabla.
        $this->paso('aplicar')->assertRedirect(self::URL);
        $this->get(self::URL)->assertSee('Pieza A-1')->assertSee('Inventario inicial')->assertDontSee('Cargar Excel');
    }

    public function test_cambiar_las_banderas_de_un_producto_obliga_a_aprobar_de_nuevo(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $producto = $this->producto('A-1');
        // Con lote y pedimento capturados la situación del renglón no cambia: aun así se revalida.
        $this->cargar([$this->fila(['lote' => 'L-1', 'pedimento' => 'P-1'])]);
        $this->paso('aprobar')->assertSessionHasNoErrors();
        $producto->update(['usa_pedimento' => true]);

        $this->paso('aplicar')->assertSessionHasErrors('apertura');
        $this->assertSame(0, DB::table('inventario_partidas')->count());
    }

    public function test_la_plantilla_anterior_sin_fecha_de_embarque_sigue_cargando_y_avisa(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->producto('A-1');
        $anteriores = array_values(array_diff_key(ImportarApertura::COLUMNAS, ['fecha_embarque' => 0]));
        $archivo = $this->excel([], $anteriores);
        $writer = new Writer;
        $writer->openToFile($archivo->getRealPath());
        $writer->addRow(Row::fromValues($anteriores));
        $writer->addRow(Row::fromValues(['A-1', 'Pieza', 'Componente', 2]));
        $writer->close();

        $this->cargar([], ['archivo' => $archivo])->assertSessionHasNoErrors();

        $this->assertSame('pendiente', $this->resultado()[0]['estado']);
        $this->assertArrayHasKey('fecha_embarque', $this->resultado()[0]['avisos']);
    }

    public function test_completar_la_fecha_quita_el_pendiente_en_la_carga(): void
    {
        $this->producto('A-1');
        $this->aplicada([$this->fila(['fecha_embarque' => null])]);
        $this->assertSame(['fecha_embarque'], array_keys($this->resultado()[0]['avisos']));

        app(AplicarApertura::class)->completarEmbarque(auth()->user(), (int) DB::table('inventario_partidas')->value('id'), '2024-03-01');

        $this->assertSame([], $this->resultado()[0]['avisos']);
        $this->get(self::URL.'/carga')->assertSee('01/03/2024');
    }
}
