<?php

namespace App\Http\Controllers\Inventario;

use App\Actions\Inventario\AplicarApertura;
use App\Actions\Inventario\ImportarApertura;
use App\Http\Controllers\Controller;
use App\Models\Apertura;
use App\Models\Auditoria;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExistenciasController extends Controller
{
    private const POR_PAGINA = 100;

    private const ORIGENES = ['INVENTARIO_INICIAL' => 'Inventario inicial', 'RECEPCION_OC' => 'Recepción de orden de compra', 'COMPRA_DIRECTA' => 'Compra directa'];

    public function carga(Request $request, ImportarApertura $importar, AplicarApertura $aplicar): View
    {
        $apertura = $request->user()->can('inventario.apertura.consultar') ? Apertura::with('cargadaPor')->latest('id')->first() : null;
        $resultado = $apertura ? $importar->analizar($apertura) : [];
        $ver = $request->query('ver');
        $ver = in_array($ver, ['error', 'cero', 'espera', 'pendiente', 'lista', 'aplicado', 'revertido'], true) ? $ver : null;
        // «Pendiente» incluye lo ya aplicado a lo que aún le faltan datos.
        $filtradas = $ver ? array_values(array_filter($resultado, fn ($fila) => $fila['estado'] === $ver
            || ($ver === 'pendiente' && $fila['estado'] === 'aplicado' && $fila['avisos'] !== []))) : $resultado;
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return view('inventario.existencias.carga', [
            'historial' => $apertura ? Auditoria::with('actor:id,name')
                ->where('sujeto_tipo', $apertura->getMorphClass())
                ->where('accion', 'like', 'apertura.%')
                ->latest('id')->paginate(12, ['*'], 'eventos')->withQueryString()->fragment('historial') : null,
            'apertura' => $apertura,
            'historico' => ($resultado[0]['datos']['formato'] ?? null) === 'historico',
            'revision' => $apertura ? $aplicar->huella($apertura, $resultado) : null,
            'marca' => $apertura ? AplicarApertura::marca($apertura) : null,
            'enInventario' => $apertura?->estado === 'aplicado' ? DB::table('inventario_partidas')
                ->join('inventario_apertura_filas', 'inventario_apertura_filas.id', '=', 'apertura_fila_id')
                ->where('apertura_id', $apertura->id)
                ->selectRaw('coalesce(sum(cantidad_disponible), 0) as piezas, coalesce(sum(importe_disponible_centavos), 0) as centavos')->first() : null,
            'ver' => $ver,
            'totales' => $apertura ? $importar->totales($resultado) : null,
            'filas' => new LengthAwarePaginator(array_slice($filtradas, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA), count($filtradas), self::POR_PAGINA, $pagina, [
                'path' => $request->url(), 'query' => array_filter(['ver' => $ver]),
            ]),
        ]);
    }

    /** Lo que hay hoy, sumando partidas: por producto, o las partidas de uno. Solo lectura. */
    public function index(Request $request, ImportarApertura $importar): View
    {
        $verApertura = $request->user()->can('inventario.apertura.consultar');
        $ultima = $verApertura ? Apertura::latest('id')->first() : null;

        if ($request->user()->cannot('inventario.existencias.consultar')) {
            return view('inventario.existencias.index', ['filas' => null, 'ultima' => $ultima]);
        }

        $texto = fn (string $campo) => is_string($request->query($campo)) ? trim($request->query($campo)) : '';
        $filtros = ['q' => $texto('q'), 'origen' => array_key_exists($texto('origen'), self::ORIGENES) ? $texto('origen') : '', 'pendientes' => $texto('pendientes') === '1' ? '1' : ''];
        $costos = $request->user()->can('inventario.costos.consultar');
        // Solo productos con existencias: por id no se recorre el catálogo.
        $producto = ctype_digit($texto('producto')) ? Producto::whereKey($texto('producto'))
            ->whereIn('id', DB::table('inventario_partidas')->where('cantidad_disponible', '>', 0)->select('producto_id'))->first() : null;

        $partidas = DB::table('inventario_partidas as partida')
            ->join('productos', 'productos.id', '=', 'partida.producto_id')
            ->where('partida.cantidad_disponible', '>', 0)
            ->when($producto, fn ($q) => $q->where('productos.id', $producto->id))
            ->when($filtros['q'] !== '', fn ($q) => $q->where(fn ($q) => $q->where('productos.no_parte', 'like', "%{$filtros['q']}%")->orWhere('productos.descripcion', 'like', "%{$filtros['q']}%")))
            ->when($filtros['origen'] !== '', fn ($q) => $q->where('partida.origen', $filtros['origen']))
            ->when($filtros['pendientes'] !== '', fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->where('productos.usa_pedimento', true)->whereNull('partida.fecha_aduana'))
                ->orWhereNull('partida.fecha_embarque')
                ->orWhere(fn ($q) => $q->where('productos.usa_pedimento', true)->whereNull('partida.pedimento'))
                // Sin lote en el Excel se le genera uno INI-.
                ->orWhere(fn ($q) => $q->where('productos.usa_lote', true)->where('partida.lote', 'like', 'INI-________-_____%'))
                // Sin permiso de costos, el filtro no debe delatar cuáles no tienen.
                ->when($costos, fn ($q) => $q->orWhereNull('partida.costo_unitario_mxn')->orWhere('partida.costo_unitario_mxn', 0))));

        $total = (clone $partidas)->selectRaw('coalesce(sum(cantidad_disponible), 0) as piezas, coalesce(sum(importe_disponible_centavos), 0) as centavos, coalesce(sum(case when importe_disponible_centavos is null then cantidad_disponible else 0 end), 0) as sin_costo, coalesce(sum(case when costo_origen = \'provisional\' then importe_disponible_centavos else 0 end), 0) as provisional')->first();

        $filas = $producto
            ? $partidas
                // Antigüedad PEPS: fecha de embarque; sin ella, al final para revisión.
                ->orderByRaw('partida.fecha_embarque is null')->orderBy('partida.fecha_embarque')->orderBy('partida.id')
                ->select('partida.*')
                // De qué carga salió es información del inventario inicial.
                ->when($verApertura, fn ($q) => $q
                    ->leftJoin('inventario_apertura_filas as fila', 'fila.id', '=', 'partida.apertura_fila_id')
                    ->leftJoin('inventario_aperturas as apertura', 'apertura.id', '=', 'fila.apertura_id')
                    ->addSelect('fila.fila', 'apertura.fecha_corte', 'apertura.archivo_nombre'))
            : $partidas
                ->groupBy('productos.id', 'productos.no_parte', 'productos.descripcion', 'productos.categoria')
                ->orderBy('productos.no_parte')
                ->select('productos.id', 'productos.no_parte', 'productos.descripcion', 'productos.categoria')
                ->selectRaw('count(*) as partidas, sum(cantidad_disponible) as piezas, sum(case when reservada then cantidad_disponible else 0 end) as reservadas, sum(importe_disponible_centavos) as centavos');

        // Lo que aún no entra (en espera o ya dado de alta sin aplicar) se avisa para que el total no engañe.
        $apertura = $ultima?->estado === 'aplicado' ? $ultima : null;
        $sumas = $apertura ? $importar->totales($importar->analizar($apertura)) : null;

        return view('inventario.existencias.index', [
            'ultima' => $ultima,
            'filtros' => $filtros,
            'origenes' => self::ORIGENES,
            'producto' => $producto,
            'total' => $total,
            'filas' => $filas->paginate(50)->withQueryString(),
            'verApertura' => $verApertura,
            'sinSumar' => $sumas ? $sumas['en_espera'] + $sumas['listos'] + $sumas['pendientes'] : 0,
        ]);
    }

    /** La plantilla con los productos activos; las columnas del conteo van vacías. */
    public function plantilla(): BinaryFileResponse
    {
        return $this->excel('Plantilla_Existencias.xlsx', array_values(ImportarApertura::COLUMNAS), function (Writer $writer) {
            foreach (Producto::where('activo', true)->orderBy('no_parte')->lazy() as $producto) {
                $writer->addRow($this->renglon([$producto->no_parte, $producto->descripcion, $producto->categoria]));
            }
        });
    }

    public function cargar(Request $request, ImportarApertura $importar): RedirectResponse
    {
        // La aplicación guarda en UTC; "hoy" es el del negocio.
        $hoy = now(config('app.zona_negocio'))->toDateString();
        $datos = $request->validate([
            'archivo' => ['bail', 'required', 'file', 'extensions:xlsx', 'max:2048'],
            'fecha_conteo' => ['required', 'date_format:Y-m-d', "before_or_equal:$hoy"],
            'fecha_corte' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_conteo', "before_or_equal:$hoy"],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ], [
            'archivo.required' => 'Elige un archivo.',
            'archivo.extensions' => 'El archivo debe ser .xlsx.',
            'archivo.max' => 'El archivo pasa de 2 MB.',
            '*.required' => 'Indica la :attribute.',
            '*.before_or_equal' => 'La :attribute no puede ser futura.',
            '*.date_format' => 'La :attribute no es válida.',
        ], ['fecha_conteo' => 'fecha del conteo', 'fecha_corte' => 'fecha de corte']);

        $archivo = $datos['archivo'];
        // Cada versión cargada se conserva; si algo falla, no queda nada en disco.
        $ruta = $archivo->store('aperturas', 'local');

        if ($ruta === false) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo. Inténtalo otra vez.']);
        }

        try {
            $importar->cargar($request->user(), $ruta, [
                ...$datos,
                'observaciones' => $datos['observaciones'] ?? null,
                'nombre' => $archivo->getClientOriginalName(),
                'ruta_temporal' => $archivo->getRealPath(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($ruta);

            throw $e;
        }

        return to_route('inventario.existencias.carga')->with('estado', 'Archivo cargado como borrador. Todavía no se ha sumado nada a las existencias.');
    }

    /** Lo que hay que corregir o esperar, para trabajarlo fuera del sistema. */
    public function observaciones(Request $request, ImportarApertura $importar): BinaryFileResponse
    {
        $apertura = Apertura::latest('id')->firstOrFail();
        $columnas = ImportarApertura::COLUMNAS;
        Auditoria::registrar('apertura.descargada', $apertura, despues: $apertura->only('archivo_nombre', 'archivo_sha256', 'version'));

        if ($request->user()->cannot('inventario.costos.consultar')) {
            $columnas = array_diff_key($columnas, array_flip(ImportarApertura::COSTOS));
        }

        return $this->excel('Existencias_observaciones.xlsx', ['Fila', 'Situación', 'Detalle', ...array_values($columnas)], function (Writer $writer) use ($importar, $apertura, $columnas, $request) {
            $verCostos = $request->user()->can('inventario.costos.consultar');

            foreach ($importar->analizar($apertura) as $fila) {
                if ($fila['estado'] === 'lista' || (in_array($fila['estado'], ['aplicado', 'revertido'], true) && $fila['avisos'] === [])) {
                    continue;
                }

                $detalle = [...$fila['errores'], ...$fila['avisos']];

                if (! $verCostos) {
                    $detalle = array_diff_key($detalle, array_flip(ImportarApertura::COSTOS));
                }

                $writer->addRow($this->renglon([
                    (string) $fila['fila'], $fila['estado'], implode(' ', $detalle),
                    ...array_map(fn ($campo) => str_replace("\0", '', (string) ($fila['datos'][$campo] ?? '')), array_keys($columnas)),
                ]));
            }
        });
    }

    public function aprobar(Request $request, AplicarApertura $aplicar): RedirectResponse
    {
        $aplicar->aprobar($request->user(), $this->revision($request));

        return to_route('inventario.existencias.carga')->with('estado', 'Apertura aprobada. Todavía no se ha sumado nada: falta aplicarla.');
    }

    public function aplicar(Request $request, AplicarApertura $aplicar): RedirectResponse
    {
        $aplicar->aplicar($request->user(), $this->revision($request));

        return to_route('inventario.existencias')->with('estado', 'Inventario inicial aplicado.');
    }

    public function aplicarEnEspera(Request $request, AplicarApertura $aplicar): RedirectResponse
    {
        $creadas = $aplicar->aplicarEnEspera($request->user(), $this->revision($request));

        return to_route('inventario.existencias')->with('estado', "Se sumaron $creadas renglones que estaban en espera.");
    }

    public function revertir(Request $request, AplicarApertura $aplicar): RedirectResponse
    {
        $motivo = $request->validate(['motivo' => ['bail', 'required', 'string', 'max:255']], ['motivo.required' => 'Escribe el motivo.'])['motivo'];
        $aplicar->revertir($request->user(), $motivo, $this->revision($request));

        return to_route('inventario.existencias.carga')->with('estado', 'Apertura revertida: sus existencias quedaron en cero. El historial se conserva.');
    }

    public function embarque(Request $request, int $partida, AplicarApertura $aplicar): RedirectResponse
    {
        $hoy = now(config('app.zona_negocio'))->toDateString();
        $fecha = $request->validate(['fecha_embarque' => ['required', 'date_format:Y-m-d', 'after_or_equal:1990-01-01', "before_or_equal:$hoy"]], [
            'fecha_embarque.*' => 'Escribe una fecha de embarque válida, que no sea futura.',
        ])['fecha_embarque'];
        $aplicar->completarEmbarque($request->user(), $partida, $fecha);

        return back(fallback: route('inventario.existencias'))->with('estado', 'Fecha de embarque guardada.');
    }

    private function revision(Request $request): string
    {
        return $request->validate(['revision' => ['required', 'string']], ['revision.required' => 'Abre la pantalla y vuelve a intentarlo.'])['revision'];
    }

    /** Todo como texto: un valor que empieza con "=" no debe convertirse en fórmula. */
    private function renglon(array $valores, ?Style $estilo = null): Row
    {
        return new Row(array_map(fn ($valor) => new StringCell((string) $valor, $estilo), $valores));
    }

    private function excel(string $nombre, array $titulos, callable $llenar): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($ruta);

        foreach (array_keys($titulos) as $i) {
            $writer->getCurrentSheet()->setColumnWidth(22, $i + 1);
        }

        $writer->addRow($this->renglon($titulos, (new Style)->withFontBold(true)));
        $llenar($writer);
        $writer->close();

        return response()->download($ruta, $nombre)->deleteFileAfterSend();
    }
}
