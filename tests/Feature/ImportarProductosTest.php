<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class ImportarProductosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/inventario/productos/importar';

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

    /** @param  list<array<string, mixed>>  $filas  Claves: columnas de Producto::CAMPOS. */
    private function excel(array $filas, ?array $encabezados = null): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($ruta);
        $writer->addRow(Row::fromValues($encabezados ?? array_values(Producto::CAMPOS)));

        foreach ($filas as $fila) {
            $valores = array_map(fn ($campo) => $fila[$campo] ?? null, array_keys(Producto::CAMPOS));
            // Excel marca las fechas con un formato de celda; sin él solo son números.
            $estilos = array_map(fn ($valor) => $valor instanceof DateTimeImmutable ? new Style(format: 'yyyy-mm-dd hh:mm') : new Style, $valores);
            $writer->addRow(Row::fromValuesWithStyles($valores, $estilos));
        }

        $writer->close();

        return new UploadedFile($ruta, 'productos.xlsx', null, null, true);
    }

    private function fila(array $cambios = []): array
    {
        return [...['categoria' => 'Componente', 'no_parte' => 'A-1', 'descripcion' => 'Reductor'], ...$cambios];
    }

    private function completa(): array
    {
        return $this->fila([
            'categoria' => 'equipo', 'no_parte' => 9900000001, 'tipo_equipo' => 'Sinfín', 'familia' => 'UI', 'tamano_reductor' => 40,
            'relacion' => '1:30', 'kw_motor' => 0.75, 'armazon_motor' => 56, 'polos_motor' => 4, 'brida' => '56B5',
            'diametro_salida' => '0.75"', 'potencia_mecanica' => 'PM', 'potencia_termica' => 'PT', 'info_adicional_1' => 'i1',
            'info_adicional_2' => 'i2', 'info_adicional_3' => 'i3', 'clave_prod_sat' => 1010101, 'clave_unidad_sat' => 'h87',
            'usa_lote' => 'Sí', 'usa_pedimento' => 'No', 'moneda_costo' => 'usd', 'costo_compra' => 12.3456,
            'costo_compra_mxn' => 250, 'moneda_precio' => 'MXN', 'precio_lista' => 1234.5,
        ]);
    }

    /** El identificador que viaja oculto en el botón de guardar. */
    private function revision(): string
    {
        preg_match('/name="revision" value="([^"]+)"/', $this->get(self::URL)->getContent(), $encontrado);

        return $encontrado[1] ?? '';
    }

    private function confirmar(?string $revision = null)
    {
        return $this->post(self::URL.'/confirmar', ['revision' => $revision ?? $this->revision()]);
    }

    private function importar(array $filas): void
    {
        $this->post(self::URL, ['archivo' => $this->excel($filas)])->assertSessionHasNoErrors()->assertRedirect(self::URL);
        $this->confirmar();
    }

    public function test_exige_permiso(): void
    {
        $this->actingAs($this->con('productos.ver', 'productos.consultar', 'productos.crear'));

        $this->get(self::URL)->assertForbidden();
        $this->post(self::URL, ['archivo' => $this->excel([$this->fila()])])->assertForbidden();
        $this->post(self::URL.'/confirmar')->assertForbidden();
        $this->assertSame(0, Producto::count());
    }

    public function test_vista_previa_no_guarda_y_confirmar_conserva_los_26_campos(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());

        $this->post(self::URL, ['archivo' => $this->excel([$this->completa()])])->assertRedirect(self::URL);
        $this->get(self::URL)->assertOk()->assertSee('9900000001');
        $this->assertSame(0, Producto::count());

        $this->confirmar()->assertRedirect('/inventario/productos');

        $producto = Producto::sole();
        $this->assertSame([
            'Equipo', '9900000001', 'Reductor', 'Sinfín', 'UI', '40', '1:30', '0.75', '56', '4', '56B5', '0.75"', 'PM', 'PT',
            'i1', 'i2', 'i3', '01010101', 'H87', true, false, 'USD', '12.3456', '250.0000', 'MXN', '1234.5000',
        ], array_map(fn ($campo) => $producto->$campo, array_keys(Producto::CAMPOS)));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(1, Auditoria::where('accion', 'producto.creado')->count());
    }

    public function test_repetir_no_duplica_actualiza_lo_cambiado_y_las_celdas_vacias_no_borran(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->importar([$this->completa()]);
        $this->importar([$this->completa()]);
        $this->assertSame([1, 1], [Producto::count(), Auditoria::count()]);

        $this->importar([$this->fila(['no_parte' => '9900000001', 'categoria' => 'Equipo', 'descripcion' => 'Otra'])]);

        $producto = Producto::sole();
        $this->assertSame(['Otra', 'UI', true, '12.3456', 2], [$producto->descripcion, $producto->familia, $producto->usa_lote, $producto->costo_compra, $producto->version]);
        // Sin archivo pendiente, confirmar otra vez no hace nada.
        $this->confirmar('nada')->assertSessionHasErrors('archivo');
        $this->assertSame(2, Auditoria::count());
    }

    public function test_las_filas_con_error_se_explican_y_las_validas_se_guardan(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $filas = [
            $this->fila(),
            $this->fila(['descripcion' => 'Repetida']),
            $this->fila(['no_parte' => 'B', 'categoria' => 'Otra']),
            $this->fila(['no_parte' => 'C', 'usa_lote' => 'quizá']),
            $this->fila(['no_parte' => 'D', 'precio_lista' => 1.23456, 'moneda_precio' => 'MXN']),
            $this->fila(['no_parte' => 'E', 'relacion' => new DateTimeImmutable('2026-01-01 01:30')]),
            $this->fila(['no_parte' => 'F', 'descripcion' => null]),
        ];

        $this->post(self::URL, ['archivo' => $this->excel($filas)]);
        $this->get(self::URL)->assertSee('1 nuevos')->assertSee('6 con error')->assertSee('fila 2')
            ->assertSee('Ya existe un producto', false)->assertSee('Categoria: ese valor')->assertSee('Falta Descripcion')->assertSee('Usa Lote')->assertSee('Precio Lista')->assertSee('fecha');
        $this->confirmar();

        $this->assertSame(['A-1'], Producto::pluck('no_parte')->all());
    }

    public function test_en_pesos_un_costo_solo_en_la_columna_mxn_no_se_pierde(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        Producto::create($this->fila(['no_parte' => 'U', 'moneda_costo' => 'USD', 'costo_compra' => '10', 'costo_compra_mxn' => '200']));

        $this->importar([
            $this->fila(['moneda_costo' => 'MXN', 'costo_compra_mxn' => 250]),
            $this->fila(['no_parte' => 'U', 'moneda_costo' => 'MXN', 'costo_compra_mxn' => 300]),
            $this->fila(['no_parte' => 'X', 'moneda_costo' => 'MXN', 'costo_compra' => 1, 'costo_compra_mxn' => 2]),
        ]);

        $costos = fn (string $n) => array_values(Producto::where('no_parte', $n)->sole()->only('costo_compra', 'costo_compra_mxn'));
        $this->assertSame(['250.0000', '250.0000'], $costos('A-1'));
        $this->assertSame(['300.0000', '300.0000'], $costos('U'));
        $this->assertSame(0, Producto::where('no_parte', 'X')->count());
    }

    public function test_una_celda_que_no_se_puede_leer_no_se_descarta_en_silencio(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());

        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['precio_lista' => '=1+1', 'moneda_precio' => 'MXN'])])]);

        $this->get(self::URL)->assertSee('1 con error')->assertSee('Precio Lista: la celda tiene un error');
    }

    public function test_no_se_guarda_algo_distinto_de_lo_revisado(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $producto = Producto::create($this->fila());

        // Se sube otro archivo después de revisar el primero.
        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['no_parte' => 'B'])])]);
        $primera = $this->revision();
        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['no_parte' => 'C'])])]);
        $this->confirmar($primera)->assertSessionHasErrors('archivo');

        // Alguien edita el producto entre la revisión y el guardado.
        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['descripcion' => 'Del archivo'])])]);
        $revisada = $this->revision();
        $producto->forceFill(['descripcion' => 'Editada a mano', 'version' => 2])->save();
        $this->confirmar($revisada)->assertSessionHasErrors('archivo');

        $this->assertSame([1, 'Editada a mano'], [Producto::count(), $producto->fresh()->descripcion]);
        // El archivo sigue pendiente: se revisa de nuevo y entonces sí.
        $this->confirmar()->assertSessionHasNoErrors();
        $this->assertSame('Del archivo', $producto->fresh()->descripcion);
    }

    public function test_mayusculas_o_espacios_invisibles_no_crean_un_duplicado(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        Producto::create($this->fila(['no_parte' => 'A-001']));

        $this->importar([$this->fila(['no_parte' => "a-001\u{A0}"])]);
        $this->post('/inventario/productos', $this->fila(['no_parte' => 'a-001']))->assertSessionHasErrors('no_parte');

        $this->assertSame(1, Producto::count());
    }

    public function test_cambiar_la_moneda_sin_importe_no_reinterpreta_el_anterior(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        Producto::create($this->fila(['moneda_costo' => 'MXN', 'costo_compra' => '200', 'moneda_precio' => 'MXN', 'precio_lista' => '300']));

        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['moneda_costo' => 'USD', 'moneda_precio' => 'USD'])])]);
        $this->get(self::URL)->assertSee('1 con error')->assertSee('Costo Compra: falta')->assertSee('Precio Lista: falta');
        $this->confirmar();

        // El importe en pesos no sirve de importe en otra moneda.
        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['moneda_costo' => 'USD', 'costo_compra_mxn' => 3600])])]);
        $this->get(self::URL)->assertSee('1 con error')->assertSee('Costo Compra: falta');

        $this->assertSame(['MXN', 'MXN'], [Producto::sole()->moneda_costo, Producto::sole()->moneda_precio]);
    }

    public function test_un_archivo_que_se_infla_demasiado_se_rechaza(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $archivo = $this->excel([$this->fila()]);
        $zip = new ZipArchive;
        $zip->open($archivo->getRealPath());
        $zip->addFromString('relleno.bin', str_repeat('0', 21 * 1024 * 1024));
        $zip->close();

        $this->post(self::URL, ['archivo' => $archivo])->assertSessionHasErrors('archivo');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_sin_permiso_de_costos_importar_no_toca_ni_muestra_el_costo(): void
    {
        Producto::create($this->fila(['moneda_costo' => 'USD', 'costo_compra' => '1234.5678']));
        $this->actingAs($this->con('productos.ver', 'productos.consultar', 'productos.editar', 'productos.importar'));

        $this->post(self::URL, ['archivo' => $this->excel([$this->fila(['descripcion' => 'Nueva', 'moneda_costo' => 'MXN', 'costo_compra' => 1])])]);
        $this->get(self::URL)->assertDontSee('1234.5678')->assertDontSee('Costo Compra');
        $this->confirmar();

        $this->assertSame(['Nueva', 'USD', '1234.5678'], array_values(Producto::sole()->only('descripcion', 'moneda_costo', 'costo_compra')));
        $this->assertStringNotContainsString('costo', Auditoria::sole()->getRawOriginal('despues'));
    }

    public function test_respeta_los_permisos_de_crear_editar_y_costos(): void
    {
        Producto::create($this->fila(['moneda_costo' => 'USD', 'costo_compra' => '10']));
        $this->actingAs($this->con('productos.ver', 'productos.consultar', 'productos.crear', 'productos.importar'));

        $this->importar([
            $this->fila(['descripcion' => 'Cambio sin permiso']),
            $this->fila(['no_parte' => 'B', 'moneda_costo' => 'USD', 'costo_compra' => 99]),
        ]);

        $this->assertSame('Reductor', Producto::where('no_parte', 'A-1')->sole()->descripcion);
        $this->assertNull(Producto::where('no_parte', 'B')->sole()->costo_compra);
    }

    public function test_rechaza_archivos_ajenos_a_la_plantilla(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $sinColumna = array_slice(array_values(Producto::CAMPOS), 0, 25);

        $this->post(self::URL, ['archivo' => $this->excel([], $sinColumna)])->assertSessionHasErrors('archivo');
        $this->post(self::URL, ['archivo' => UploadedFile::fake()->createWithContent('x.xlsx', 'no es un excel')])->assertSessionHasErrors('archivo');
        $this->post(self::URL, ['archivo' => UploadedFile::fake()->create('x.csv', 1)])->assertSessionHasErrors('archivo');
        $this->post(self::URL, ['archivo' => $this->excel([])])->assertSessionHasErrors('archivo');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
