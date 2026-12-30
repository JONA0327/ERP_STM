<?php

namespace Tests\Feature;

use App\Models\Apertura;
use App\Models\AperturaFila;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** Formato histórico: hoja «INVENTARIO 2026», encabezados en la fila 2. Datos inventados. */
class ExcelHistoricoTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/inventario/existencias';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->superadmin()->create());
        Producto::create(['categoria' => 'Componente', 'no_parte' => 'A-1', 'descripcion' => 'Pieza A-1']);
    }

    /** Renglón A..X: solo se llenan las columnas indicadas. */
    private function renglon(array $celdas): array
    {
        $fila = array_fill(0, 24, null);

        foreach ($celdas as $letra => $valor) {
            $fila[ord($letra) - ord('A')] = $valor;
        }

        return $fila;
    }

    private const ENCABEZADOS = ['A' => 'CLAVE', 'B' => 'DESCRIPCION', 'K' => 'EXISTENCIA FINAL', 'L' => 'Fecha de aduana', 'M' => 'Pedimento SAT',
        'N' => 'Folio de Factura', 'O' => 'Fecha de Factura', 'P' => 'CTO UNIT EUR FACT', 'Q' => 'IMPORTE EURO', 'W' => 'Costo Unitario MXN', 'X' => 'Importe MXN'];

    private function cargar(array $filas, array $encabezados = [])
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($ruta);
        // La hoja de reserva va primero y trae basura: no debe leerse.
        $writer->getCurrentSheet()->setName('RESERVA - OLD');
        $writer->addRow(Row::fromValues(['reserva']));
        $writer->addRow(Row::fromValues($this->renglon(['A' => 'A-1', 'K' => 999])));
        $writer->addNewSheetAndMakeItCurrent()->setName('INVENTARIO 2026');
        $writer->addRow(Row::fromValues(['TITULO']));
        $writer->addRow(Row::fromValues($this->renglon([...self::ENCABEZADOS, ...$encabezados])));

        foreach ($filas as $fila) {
            $writer->addRow(Row::fromValues($this->renglon($fila)));
        }

        $writer->close();

        return $this->post(self::URL.'/cargar', [
            'archivo' => new UploadedFile($ruta, 'historico.xlsx', null, null, true), 'fecha_conteo' => '2026-01-31', 'fecha_corte' => '2026-01-31',
        ]);
    }

    private function paso(string $cual)
    {
        preg_match('/name="revision" value="([^"]+)"/', $this->get(self::URL.'/carga')->getContent(), $encontrado);

        return $this->withSession(['auth.password_confirmed_at' => time()])->post(self::URL."/$cual", ['revision' => $encontrado[1] ?? '']);
    }

    public function test_solo_lee_inventario_2026_y_conserva_cada_partida(): void
    {
        $this->cargar([
            ['A' => 'A-1', 'K' => 2, 'L' => '15/03/2024', 'M' => 'PED-1', 'N' => 'F-1', 'P' => 4, 'Q' => 8, 'R' => 'nota', 'W' => 100, 'X' => 200],
            ['A' => 'A-1', 'K' => 3, 'W' => 10, 'X' => 30.5],
            ['A' => 'A-1', 'K' => 0, 'W' => 10, 'X' => 0],
            ['A' => 'NO-ALTA', 'K' => 1],
        ])->assertSessionHasNoErrors();

        $filas = AperturaFila::orderBy('fila')->get();
        $this->assertSame([3, 4, 5, 6], $filas->pluck('fila')->all());
        $this->get(self::URL.'/carga')->assertViewHas('totales', fn ($t) => $t['sin_existencia'] === 1);
        $this->assertSame(['8', 'nota'], [$filas[0]->datos['importe_eur'], $filas[0]->datos['historico']['R']]);
        $this->get(self::URL.'/carga')->assertSee('Formato histórico')->assertSee('no coincide con cantidad por costo');

        $this->paso('aprobar')->assertSessionHasNoErrors();
        $this->paso('aplicar')->assertSessionHasNoErrors();

        $partidas = DB::table('inventario_partidas')->orderBy('id')->get();
        $this->assertSame([2.0, 3.0], $partidas->map(fn ($p) => (float) $p->cantidad_disponible)->all());
        // El importe es el del archivo (X), no cantidad por costo; el costo queda como provisional.
        $this->assertSame([20000, 3050], $partidas->map(fn ($p) => (int) $p->importe_disponible_centavos)->all());
        $this->assertSame(['provisional', 'provisional'], $partidas->pluck('costo_origen')->all());
    }

    public function test_sin_costo_unitario_el_importe_sigue_marcado_como_provisional(): void
    {
        $this->cargar([['A' => 'A-1', 'K' => 2, 'X' => 200]])->assertSessionHasNoErrors();
        $this->paso('aprobar');
        $this->paso('aplicar')->assertSessionHasNoErrors();

        $this->assertSame('provisional', DB::table('inventario_partidas')->value('costo_origen'));
        $this->get(self::URL)->assertSee('200.00 provisionales');
    }

    public function test_cero_piezas_con_importe_positivo_requiere_conciliar(): void
    {
        $this->cargar([['A' => 'A-1', 'K' => 0, 'X' => 40]], ['A' => 'Clave de artículo ', 'B' => 'Descripción']);
        $this->get(self::URL.'/carga')->assertSee('Importe MXN positivo sin existencias');
    }

    public function test_control_columnas_de_identificacion(): void
    {
        foreach (['A', 'B'] as $columna) {
            $this->cargar([['A' => 'A-1', 'K' => 2]], [$columna => 'Otro'])->assertSessionHasErrors('archivo');
        }
    }

    public function test_control_cantidad_vacia_e_importe_euro(): void
    {
        $this->cargar([['A' => 'A-1', 'B' => 'Pieza'], ['A' => 'A-1', 'K' => 2, 'Q' => 'abc'], ['A' => 'A-1', 'K' => 1, 'Q' => '2.12345678901234']]);
        $this->get(self::URL.'/carga')->assertViewHas('totales', fn ($t) => $t['con_error'] === 2 && $t['piezas'] === '1');
        $revision = $this->get(self::URL.'/carga')->viewData('revision');
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->post(self::URL.'/aprobar', compact('revision'))->assertSessionHasErrors('apertura');
    }

    public function test_con_una_columna_fuera_de_sitio_no_se_carga_nada(): void
    {
        // Como si se hubiera insertado una columna después de K.
        $this->cargar([['A' => 'A-1', 'K' => 2]], ['K' => 'EXISTENCIA FINAL', 'L' => 'Nueva', 'M' => 'Fecha de aduana'])->assertSessionHasErrors('archivo');

        $this->assertSame(0, Apertura::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
