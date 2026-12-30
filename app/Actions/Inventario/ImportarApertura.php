<?php

namespace App\Actions\Inventario;

use App\Actions\Acceso\BloqueaAcceso;
use App\Models\Apertura;
use App\Models\AperturaFila;
use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Borrador de la apertura: se carga, se reemplaza y se simula. No crea existencias. */
class ImportarApertura
{
    use BloqueaAcceso, LeeExcel;

    // ponytail: todo en una petición; si pasa de unos miles de renglones, mover a una cola.
    public const MAX_FILAS = 5000;

    /** Columna interna => encabezado de la plantilla. Las tres primeras vienen llenas. */
    public const COLUMNAS = [
        'no_parte' => 'No. Parte',
        'descripcion' => 'Descripcion',
        'categoria' => 'Categoria',
        'cantidad' => 'Cantidad contada',
        'lote' => 'Lote o embarque',
        'fecha_embarque' => 'Fecha de embarque',
        'pedimento' => 'Pedimento',
        'fecha_aduana' => 'Fecha de aduana',
        'factura_folio' => 'Folio de factura',
        'fecha_factura' => 'Fecha de factura',
        'costo_eur' => 'Costo unitario EUR',
        'costo_original' => 'Costo unitario MXN original',
        'costo_mxn' => 'Costo unitario MXN de apertura',
        'reservado' => 'Reservado (Si/No)',
        'observaciones' => 'Observaciones',
    ];

    /** Tope por renglón (100 mil millones de pesos): así la suma de miles cabe en un entero. */
    private const MAX_CENTAVOS = 10_000_000_000_000;

    /** Solo visibles con 'inventario.costos.consultar'. */
    public const COSTOS = ['costo_eur', 'costo_original', 'costo_mxn', 'importe_mxn', 'importe_eur'];

    private const REFERENCIA = ['no_parte', 'descripcion', 'categoria'];

    /** Columnas que las plantillas anteriores no traían. */
    private const OPCIONALES = ['fecha_embarque'];

    /** Excel histórico: solo esa hoja, encabezados en la fila 2 y columnas por posición (A = 0). */
    public const HOJA_HISTORICA = 'INVENTARIO 2026';

    private const POSICIONES = ['no_parte' => 0, 'descripcion' => 1, 'cantidad' => 10, 'fecha_aduana' => 11, 'pedimento' => 12,
        'factura_folio' => 13, 'fecha_factura' => 14, 'costo_eur' => 15, 'importe_eur' => 16, 'costo_mxn' => 22, 'importe_mxn' => 23];

    /** Fila 2: todos deben estar en su sitio; una columna insertada cambiaría costos por otra cosa. */
    private const ENCABEZADOS = ['cantidad' => 'EXISTENCIA FINAL', 'fecha_aduana' => 'Fecha de aduana', 'pedimento' => 'Pedimento SAT',
        'factura_folio' => 'Folio de Factura', 'fecha_factura' => 'Fecha de Factura', 'costo_eur' => 'CTO UNIT EUR FACT',
        'importe_eur' => 'IMPORTE EURO', 'costo_mxn' => 'Costo Unitario MXN', 'importe_mxn' => 'Importe MXN'];

    /** R a V no se usan: se guardan para conciliar. */
    private const SIN_USO = ['R' => 17, 'S' => 18, 'T' => 19, 'U' => 20, 'V' => 21];

    /** @return array<int, array<string, ?string>> Número de fila => valores como texto. */
    public function leer(string $ruta): array
    {
        $filas = [];
        $columnas = null;

        $hoja = null;

        foreach ($this->hoja($ruta, self::HOJA_HISTORICA, $hoja) as $numero => $valores) {
            $historico = $hoja === self::HOJA_HISTORICA;

            if ($historico && $numero < 3) {
                if ($numero === 2) {
                    $this->comprobarHistorico($valores);
                }

                continue;
            }

            if ($historico) {
                $columnas = self::POSICIONES;
            }

            if ($columnas === null) {
                // El reporte de observaciones trae solo parte de los renglones: cargarlo perdería los demás.
                if (in_array('Situación', $valores, true)) {
                    $this->fallar('Ese es el archivo de observaciones. Corrige y sube la plantilla completa.');
                }

                $columnas = $this->columnas($valores);

                continue;
            }

            $datos = [];

            foreach ($historico ? array_keys([...self::COLUMNAS, ...self::POSICIONES]) : array_keys(self::COLUMNAS) as $campo) {
                $datos[$campo] = isset($columnas[$campo]) ? $this->celda($valores[$columnas[$campo]] ?? null) : null;

                if (mb_strlen((string) $datos[$campo]) > 500) {
                    $this->fallar("Fila $numero, ".(self::COLUMNAS[$campo] ?? $campo).': pasa de 500 caracteres.');
                }
            }

            // En el histórico también conciliamos filas identificadas sin cantidad y saldos cero.
            $capturado = array_filter(array_diff_key($datos, array_flip(self::REFERENCIA)), fn ($valor) => $valor !== null);
            if ($capturado === [] && (! $historico || ($datos['no_parte'] === null && $datos['descripcion'] === null))) {
                continue;
            }
            if (! $historico && preg_match('/^0+(\.0+)?$/', (string) $datos['cantidad'])) {
                continue;
            }

            if (count($filas) === self::MAX_FILAS) {
                $this->fallar('El archivo pasa de '.self::MAX_FILAS.' renglones con datos.');
            }

            if ($historico) {
                $datos['formato'] = 'historico';
                $datos['historico'] = array_map(fn (int $i) => mb_substr((string) $this->celda($valores[$i] ?? null), 0, 500), self::SIN_USO);
            }

            $filas[$numero] = $datos;
        }

        if ($filas === []) {
            $this->fallar('El archivo no tiene existencias capturadas.');
        }

        return $filas;
    }

    /**
     * Situación de cada renglón con el catálogo de este momento. No escribe nada.
     *
     * error: no se puede usar. espera: su producto no está dado de alta. pendiente: entraría con datos por resolver. lista.
     *
     * @return list<array<string, mixed>>
     */
    public function analizar(Apertura $apertura): array
    {
        $filas = $apertura->filas()->get();
        $numeros = $filas->map(fn (AperturaFila $f) => $f->datos['no_parte'])->filter(fn ($numero) => $numero !== null)->uniqueStrict()->values();
        $productos = $numeros->chunk(500)
            ->flatMap(fn ($grupo) => Producto::whereIn('no_parte', $grupo->all())->get())
            ->keyBy(fn (Producto $p) => mb_strtoupper($p->no_parte));
        $corte = $apertura->fecha_corte->toDateString();
        $aplicadas = DB::table('inventario_partidas')->whereIn('apertura_fila_id', $filas->modelKeys())
            ->get(['apertura_fila_id', 'fecha_embarque'])->keyBy('apertura_fila_id');

        $revertida = $apertura->estado === 'revertido';

        return $filas->map(function (AperturaFila $fila) use ($productos, $corte, $aplicadas, $revertida) {
            // Borradores y archivos anteriores no traen las columnas nuevas.
            $datos = $fila->datos + array_fill_keys(self::OPCIONALES, null);
            $errores = $avisos = [];

            $historico = ($datos['formato'] ?? null) === 'historico';

            if ($historico && ($datos['importe_eur'] ?? null) !== null && ! preg_match('/^\d+(\.\d+)?$/D', $datos['importe_eur'])) {
                $errores['importe_eur'] = 'Importe EUR (Q): revisa el número o el resultado de la fórmula.';
            }

            foreach (array_intersect_key($datos, self::COLUMNAS) as $campo => $valor) {
                if ($valor === self::ILEGIBLE) {
                    $errores[$campo] = self::COLUMNAS[$campo].': la celda tiene un error o una fórmula sin calcular.';
                    $datos[$campo] = null;
                }
            }

            $cantidad = $this->numero($datos, 'cantidad', 4, $errores);

            if ($cantidad === null) {
                $errores['cantidad'] ??= 'Falta Cantidad contada.';
            }

            foreach (array_intersect(self::COSTOS, array_keys(self::COLUMNAS)) as $campo) {
                // Un costo calculado trae muchos decimales: se redondea, no se rechaza.
                if (preg_match('/^\d+\.\d{13,}$/', (string) $datos[$campo])) {
                    $datos[$campo] = (string) BigDecimal::of($datos[$campo])->toScale(12, RoundingMode::HalfUp);
                }

                $datos[$campo] = $this->numero($datos, $campo, 12, $errores);
            }

            $anio = preg_match('/^(19|20)\d\d$/', (string) $datos['fecha_aduana']) ? (int) $datos['fecha_aduana'] : null;
            $fechaAduana = $anio ? null : $this->fecha($datos, 'fecha_aduana', $corte, $errores);
            $fechaFactura = $this->fecha($datos, 'fecha_factura', $corte, $errores);
            $fechaEmbarque = $this->fecha($datos, 'fecha_embarque', $corte, $errores);
            // Ya aplicada, pudo completarse después.
            $completada = $aplicadas->get($fila->id)?->fecha_embarque;
            $fechaEmbarque = $completada ? substr($completada, 0, 10) : $fechaEmbarque;

            // No se deduce de aduana, factura ni corte.
            if ($fechaEmbarque === null && ! isset($errores['fecha_embarque'])) {
                $avisos['fecha_embarque'] = 'Falta la fecha de embarque.';
            }

            if ($anio !== null && ($anio < 1990 || $anio > (int) substr($corte, 0, 4))) {
                $errores['fecha_aduana'] = 'Fecha de aduana: el año debe estar entre 1990 y el de la fecha de corte.';
            }

            foreach (['lote' => 100, 'pedimento' => 100, 'factura_folio' => 100, 'observaciones' => 500] as $campo => $largo) {
                if (mb_strlen((string) $datos[$campo]) > $largo) {
                    $errores[$campo] = self::COLUMNAS[$campo].": pasa de $largo caracteres.";
                }
            }

            $reservado = mb_strtolower((string) $datos['reservado']);

            if (! in_array($reservado, ['', 'si', 'sí', 'no'], true)) {
                $errores['reservado'] = 'Reservado: escribe Sí o No.';
            }

            $noParte = (string) $datos['no_parte'];
            $producto = $productos->get(mb_strtoupper($noParte));

            if ($producto === null) {
                $avisos['producto'] = $noParte === ''
                    ? 'Sin No. Parte: no puede entrar. Complétalo en el Excel y vuelve a subirlo antes de aplicar.'
                    : 'El producto no está dado de alta: queda en espera y no se suma.';
            } else {
                if (! $producto->activo) {
                    $avisos['producto'] = 'El producto está desactivado.';
                }

                foreach (['usa_pedimento' => 'pedimento', 'usa_lote' => 'lote'] as $bandera => $campo) {
                    if ($producto->$bandera && in_array(mb_strtoupper((string) $datos[$campo]), ['', 'N/A'], true)) {
                        $avisos[$campo] = "Falta $campo, y el producto lo usa.";
                    }
                }
            }

            if ($datos['costo_mxn'] === null && ! isset($errores['costo_mxn'])) {
                $avisos['costo_mxn'] = 'Falta el costo de apertura.';
            } elseif ($datos['costo_mxn'] !== null && BigDecimal::of($datos['costo_mxn'])->isZero()) {
                $avisos['costo_mxn'] = 'El costo de apertura es 0: confírmalo.';
            }

            if ($producto?->usa_pedimento && $fechaAduana === null && ! isset($errores['fecha_aduana'])) {
                $avisos['fecha_aduana'] = $anio ? 'La fecha de aduana solo tiene el año.' : 'Falta la fecha de aduana.';
            }

            $importe = null;

            if ($cantidad !== null && $datos['costo_mxn'] !== null) {
                $centavos = BigDecimal::of($cantidad)->multipliedBy($datos['costo_mxn'])->toScale(2, RoundingMode::HalfUp)->getUnscaledValue();

                if ($centavos->isGreaterThan(self::MAX_CENTAVOS)) {
                    $errores['costo_mxn'] = 'Cantidad por costo da un importe imposible: revisa ambos.';
                } else {
                    $importe = $centavos->toInt();
                }
            }

            // En el histórico manda el importe del archivo (X); la diferencia se avisa para conciliarla.
            if ($historico && ($datos['importe_mxn'] ?? null) !== null) {
                $x = $datos['importe_mxn'];

                if (! preg_match('/^\d{1,11}(\.\d+)?$/', $x) || BigDecimal::of($x)->isGreaterThan(self::MAX_CENTAVOS / 100)) {
                    $errores['costo_mxn'] = 'Importe MXN (columna X): escribe un número positivo.';
                } else {
                    $delArchivo = BigDecimal::of($x)->toScale(2, RoundingMode::HalfUp)->getUnscaledValue()->toInt();

                    if ($importe !== null && abs($delArchivo - $importe) > 1) {
                        $avisos['importe_mxn'] = 'El importe del archivo no coincide con cantidad por costo: concílialo.';
                    }

                    $importe = $delArchivo;
                }
            }

            $sinExistencia = $historico && $cantidad !== null && BigDecimal::of($cantidad)->isZero();
            if ($sinExistencia && $importe > 0) {
                $errores['importe_mxn'] = 'Importe MXN positivo sin existencias. Concilia las columnas K y X.';
            }

            return [
                'fila' => $fila->fila,
                'fila_id' => $fila->id,
                'datos' => $fila->datos + array_fill_keys(self::OPCIONALES, null),
                'producto_id' => $producto?->id,
                'banderas' => $producto ? [$producto->usa_lote, $producto->usa_pedimento] : null,
                'estado' => match (true) {
                    // En una revertida ningún renglón puede entrar ya.
                    $revertida => 'revertido',
                    $aplicadas->has($fila->id) => 'aplicado',
                    $errores !== [] => 'error',
                    $sinExistencia => 'cero',
                    $producto === null => 'espera',
                    $avisos !== [] => 'pendiente',
                    default => 'lista',
                },
                'cantidad' => $cantidad,
                'importe' => $errores ? null : $importe,
                'fecha_aduana' => $fechaAduana,
                'anio_aduana' => $anio,
                'fecha_factura' => $fechaFactura,
                'fecha_embarque' => $fechaEmbarque,
                'costo_unitario' => $datos['costo_mxn'],
                // W y X no tienen aprobación contable.
                'costo_origen' => $historico ? 'provisional' : 'apertura',
                'errores' => $errores,
                'avisos' => $sinExistencia ? [] : $avisos,
            ];
        })->all();
    }

    /**
     * Cifras de la simulación. Solo suma lo que entraría: ni errores ni renglones en espera.
     *
     * @return array<string, int|string>
     */
    public function totales(array $resultado): array
    {
        $cuenta = array_count_values(array_column($resultado, 'estado'));
        $piezas = $enEspera = BigDecimal::zero();
        $productos = [];
        $importe = 0;

        foreach ($resultado as $fila) {
            if (in_array($fila['estado'], ['lista', 'pendiente'], true)) {
                $piezas = $piezas->plus($fila['cantidad']);
                $productos[$fila['producto_id']] = true;
                $importe += $fila['importe'] ?? 0;
            } elseif ($fila['estado'] === 'espera') {
                $enEspera = $enEspera->plus($fila['cantidad']);
            }
        }

        return [
            'renglones' => count($resultado),
            'productos' => count($productos),
            'sin_existencia' => $cuenta['cero'] ?? 0,
            'listos' => $cuenta['lista'] ?? 0,
            'pendientes' => $cuenta['pendiente'] ?? 0,
            'en_espera' => $cuenta['espera'] ?? 0,
            'con_error' => $cuenta['error'] ?? 0,
            'aplicados' => $cuenta['aplicado'] ?? 0,
            'aplicados_pendientes' => count(array_filter($resultado, fn (array $f) => $f['estado'] === 'aplicado' && $f['avisos'] !== [])),
            'piezas' => $this->sinCeros((string) $piezas),
            'piezas_en_espera' => $this->sinCeros((string) $enEspera),
            'importe_centavos' => $importe,
        ];
    }

    /** Guarda el archivo como borrador, o reemplaza el que había. @param array<string, ?string> $datos */
    public function cargar(User $actor, string $ruta, array $datos): Apertura
    {
        // Se lee antes de bloquear: el archivo no depende de la base.
        $filas = $this->leer($datos['ruta_temporal']);

        return $this->conAcceso($actor, function (User $actor) use ($filas, $ruta, $datos) {
            Gate::forUser($actor)->authorize('inventario.apertura.cargar');
            Gate::forUser($actor)->authorize('inventario.costos.consultar');

            if (Apertura::whereNotNull('alcance_aplicado')->exists()) {
                $this->fallar('El inventario inicial ya está aplicado: no admite otra carga.');
            }

            // Cambiar el archivo de una apertura aprobada la devuelve a borrador. Una revertida queda como historial.
            $apertura = Apertura::whereIn('estado', ['borrador', 'aprobado'])->lockForUpdate()->first();
            $reemplazo = $apertura !== null;
            $apertura ??= new Apertura;
            $apertura->forceFill([
                'estado' => 'borrador',
                'fecha_conteo' => $datos['fecha_conteo'],
                'fecha_corte' => $datos['fecha_corte'],
                'observaciones' => $datos['observaciones'],
                'archivo_nombre' => mb_substr($datos['nombre'], 0, 150),
                'archivo_ruta' => $ruta,
                'archivo_sha256' => hash_file('sha256', $datos['ruta_temporal']),
                'huella_aprobada' => null,
                'aprobada_por' => null,
                'aprobada_at' => null,
                'version' => $reemplazo ? $apertura->version + 1 : 1,
                'cargada_por' => $actor->id,
            ])->save();

            DB::table('inventario_apertura_filas')->where('apertura_id', $apertura->id)->delete();

            foreach (array_chunk($filas, 500, true) as $grupo) {
                DB::table('inventario_apertura_filas')->insert(array_map(
                    fn (int $numero, array $fila) => ['apertura_id' => $apertura->id, 'fila' => $numero, 'datos' => json_encode($fila, JSON_UNESCAPED_UNICODE)],
                    array_keys($grupo),
                    $grupo,
                ));
            }

            Auditoria::registrar($reemplazo ? 'apertura.reemplazada' : 'apertura.cargada', $apertura, despues: [
                ...$apertura->only('archivo_nombre', 'archivo_sha256', 'version', 'observaciones'),
                'archivo_guardado' => basename($ruta),
                'fecha_conteo' => $datos['fecha_conteo'],
                'fecha_corte' => $datos['fecha_corte'],
                ...$this->totales($this->analizar($apertura)),
            ]);

            return $apertura;
        });
    }

    /** Los encabezados de la plantilla, en cualquier orden. @return array<string, int> Columna => posición. */
    private function columnas(array $encabezados): array
    {
        $posiciones = [];
        $faltan = [];

        foreach (self::COLUMNAS as $campo => $titulo) {
            $posicion = array_search($titulo, $encabezados, true);
            if ($posicion !== false) {
                $posiciones[$campo] = $posicion;
            } elseif (! in_array($campo, self::OPCIONALES, true)) {
                $faltan[] = $titulo;
            }
        }

        if ($faltan) {
            $this->fallar('Los encabezados no son los de la plantilla. Faltan: '.implode(', ', $faltan).'.');
        }

        return $posiciones;
    }

    private function comprobarHistorico(array $encabezados): void
    {
        $normal = fn (mixed $texto) => Str::ascii(mb_strtoupper(Str::squish((string) $texto)));
        if (! in_array($normal($encabezados[0] ?? ''), ['CLAVE DE ARTICULO', 'CLAVE DEL ARTICULO', 'CLAVE'], true)
            || $normal($encabezados[1] ?? '') !== 'DESCRIPCION') {
            $this->fallar('En INVENTARIO 2026 se espera Clave de artículo en A2 y Descripción en B2.');
        }

        foreach (self::ENCABEZADOS as $campo => $titulo) {
            $posicion = self::POSICIONES[$campo];

            if ($normal($this->celda($encabezados[$posicion] ?? null)) !== $normal($titulo)) {
                $this->fallar('En la hoja '.self::HOJA_HISTORICA.', la celda '.chr(ord('A') + $posicion)."2 debe decir «{$titulo}».");
            }
        }
    }

    /** La celda como texto, para guardarla tal cual se leyó. */
    private function celda(mixed $valor): ?string
    {
        return match (true) {
            $valor === self::ILEGIBLE => self::ILEGIBLE,
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            is_bool($valor) => $valor ? 'Si' : 'No',
            $valor === null => null,
            default => $this->texto($valor) ?? self::ILEGIBLE,
        };
    }

    /** Número no negativo como texto, o null. Más decimales de los permitidos se redondean solo en los costos. */
    private function numero(array $datos, string $campo, int $decimales, array &$errores): ?string
    {
        $valor = $datos[$campo];

        if ($valor === null) {
            return null;
        }

        if (! preg_match('/^\d{1,9}(\.\d{1,'.$decimales.'})?$/', $valor)) {
            $errores[$campo] = self::COLUMNAS[$campo].": escribe un número positivo, sin símbolos ni comas y con hasta $decimales decimales.";

            return null;
        }

        return $valor;
    }

    /** Acepta dd/mm/aaaa o aaaa-mm-dd, entre 1990 y la fecha de corte. */
    private function fecha(array $datos, string $campo, string $corte, array &$errores): ?string
    {
        $valor = $datos[$campo];

        if ($valor === null) {
            return null;
        }

        $formato = str_contains($valor, '/') ? 'd/m/Y' : 'Y-m-d';
        $fecha = DateTimeImmutable::createFromFormat("!$formato", $valor);
        $iso = $fecha && $fecha->format($formato) === $valor ? $fecha->format('Y-m-d') : null;

        if ($iso === null || $iso < '1990-01-01' || $iso > $corte) {
            $errores[$campo] = self::COLUMNAS[$campo].': escribe una fecha dd/mm/aaaa que no pase de la fecha de corte.';

            return null;
        }

        return $iso;
    }

    private function sinCeros(string $numero): string
    {
        return str_contains($numero, '.') ? rtrim(rtrim($numero, '0'), '.') : $numero;
    }
}
