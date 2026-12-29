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
    public const COSTOS = ['costo_eur', 'costo_original', 'costo_mxn'];

    private const REFERENCIA = ['no_parte', 'descripcion', 'categoria'];

    /** @return array<int, array<string, ?string>> Número de fila => valores como texto. */
    public function leer(string $ruta): array
    {
        $filas = [];
        $columnas = null;

        foreach ($this->hoja($ruta) as $numero => $valores) {
            if ($columnas === null) {
                // El reporte de observaciones trae solo parte de los renglones: cargarlo perdería los demás.
                if (in_array('Situación', $valores, true)) {
                    $this->fallar('Ese es el archivo de observaciones. Corrige y sube la plantilla completa.');
                }

                $columnas = $this->columnas($valores);

                continue;
            }

            $datos = [];

            foreach (array_keys(self::COLUMNAS) as $campo) {
                $valor = $valores[$columnas[$campo]] ?? null;
                $datos[$campo] = match (true) {
                    $valor === self::ILEGIBLE => self::ILEGIBLE,
                    $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
                    is_bool($valor) => $valor ? 'Si' : 'No',
                    $valor === null => null,
                    default => $this->texto($valor) ?? self::ILEGIBLE,
                };

                if (mb_strlen((string) $datos[$campo]) > 500) {
                    $this->fallar("Fila $numero, ".self::COLUMNAS[$campo].': pasa de 500 caracteres.');
                }
            }

            // Producto de la plantilla sin nada capturado, o contado en cero: no hay existencia que cargar.
            $capturado = array_filter(array_diff_key($datos, array_flip(self::REFERENCIA)), fn ($valor) => $valor !== null);

            if ($capturado === [] || ($datos['cantidad'] !== null && preg_match('/^0+(\.0+)?$/', $datos['cantidad']))) {
                continue;
            }

            if (count($filas) === self::MAX_FILAS) {
                $this->fallar('El archivo pasa de '.self::MAX_FILAS.' renglones con datos.');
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
        $aplicadas = DB::table('inventario_partidas')->whereIn('apertura_fila_id', $filas->modelKeys())->pluck('id', 'apertura_fila_id');

        $revertida = $apertura->estado === 'revertido';

        return $filas->map(function (AperturaFila $fila) use ($productos, $corte, $aplicadas, $revertida) {
            $datos = $fila->datos;
            $errores = $avisos = [];

            foreach ($datos as $campo => $valor) {
                if ($valor === self::ILEGIBLE) {
                    $errores[$campo] = self::COLUMNAS[$campo].': la celda tiene un error o una fórmula sin calcular.';
                    $datos[$campo] = null;
                }
            }

            $cantidad = $this->numero($datos, 'cantidad', 4, $errores);

            if ($cantidad === null) {
                $errores['cantidad'] ??= 'Falta Cantidad contada.';
            }

            foreach (self::COSTOS as $campo) {
                // Un costo calculado trae muchos decimales: se redondea, no se rechaza.
                if (preg_match('/^\d+\.\d{13,}$/', (string) $datos[$campo])) {
                    $datos[$campo] = (string) BigDecimal::of($datos[$campo])->toScale(12, RoundingMode::HalfUp);
                }

                $datos[$campo] = $this->numero($datos, $campo, 12, $errores);
            }

            $anio = preg_match('/^(19|20)\d\d$/', (string) $datos['fecha_aduana']) ? (int) $datos['fecha_aduana'] : null;
            $fechaAduana = $anio ? null : $this->fecha($datos, 'fecha_aduana', $corte, $errores);
            $fechaFactura = $this->fecha($datos, 'fecha_factura', $corte, $errores);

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

            if ($fechaAduana === null && ! isset($errores['fecha_aduana'])) {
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

            return [
                'fila' => $fila->fila,
                'fila_id' => $fila->id,
                'datos' => $fila->datos,
                'producto_id' => $producto?->id,
                'estado' => match (true) {
                    // En una revertida ningún renglón puede entrar ya.
                    $revertida => 'revertido',
                    isset($aplicadas[$fila->id]) => 'aplicado',
                    $errores !== [] => 'error',
                    $producto === null => 'espera',
                    $avisos !== [] => 'pendiente',
                    default => 'lista',
                },
                'cantidad' => $cantidad,
                'importe' => $errores ? null : $importe,
                'fecha_aduana' => $fechaAduana,
                'anio_aduana' => $anio,
                'fecha_factura' => $fechaFactura,
                'costo_unitario' => $datos['costo_mxn'],
                'errores' => $errores,
                'avisos' => $avisos,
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
        $importe = 0;

        foreach ($resultado as $fila) {
            if (in_array($fila['estado'], ['lista', 'pendiente'], true)) {
                $piezas = $piezas->plus($fila['cantidad']);
                $importe += $fila['importe'] ?? 0;
            } elseif ($fila['estado'] === 'espera') {
                $enEspera = $enEspera->plus($fila['cantidad']);
            }
        }

        return [
            'renglones' => count($resultado),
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

    /** Los 14 encabezados, en cualquier orden. @return array<string, int> Columna => posición. */
    private function columnas(array $encabezados): array
    {
        $posiciones = [];
        $faltan = [];

        foreach (self::COLUMNAS as $campo => $titulo) {
            $posicion = array_search($titulo, $encabezados, true);
            $posicion === false ? $faltan[] = $titulo : $posiciones[$campo] = $posicion;
        }

        if ($faltan) {
            $this->fallar('Los encabezados no son los de la plantilla. Faltan: '.implode(', ', $faltan).'.');
        }

        return $posiciones;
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
