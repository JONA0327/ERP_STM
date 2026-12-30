<?php

namespace App\Actions\Inventario;

use App\Actions\Acceso\BloqueaAcceso;
use App\Http\Requests\Inventario\ProductoRequest;
use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\User;
use DateInterval;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Carga de la plantilla. El número de parte decide: si no existe se crea, si existe se actualiza.
 * Una celda vacía nunca borra lo que ya estaba.
 */
class ImportarProductos
{
    use BloqueaAcceso, LeeExcel;

    // ponytail: todo en una petición; si las plantillas pasan de unos miles de filas, mover a una cola.
    public const MAX_FILAS = 2000;

    /** @return array<int, array<string, mixed>> Número de fila => valores crudos por columna de Producto::CAMPOS. */
    public function leer(string $ruta): array
    {
        $filas = [];
        $columnas = null;

        foreach ($this->hoja($ruta) as $numero => $valores) {
            if ($columnas === null) {
                $columnas = $this->columnas($valores);

                continue;
            }

            $datos = [];

            foreach ($columnas as $indice => $campo) {
                $datos[$campo] = $valores[$indice] ?? null;
            }

            if (array_filter($datos, fn ($valor) => $valor !== null) === []) {
                continue;
            }

            if (count($filas) === self::MAX_FILAS) {
                $this->fallar('El archivo pasa de '.self::MAX_FILAS.' productos. Divídelo en varios.');
            }

            $filas[$numero] = $datos;
        }

        if ($filas === []) {
            $this->fallar('El archivo no tiene productos debajo de los encabezados.');
        }

        return $filas;
    }

    /**
     * Qué pasaría con cada fila, con los permisos de quien importa. No escribe nada.
     *
     * @return array<int, array{no_parte: string, accion: string, errores: list<string>, producto: ?Producto}>
     */
    public function analizar(User $actor, array $filas): array
    {
        $puede = Gate::forUser($actor);
        [$crea, $edita, $costos] = [$puede->allows('inventario.productos.crear'), $puede->allows('inventario.productos.editar'), $puede->allows('inventario.costos.editar')];

        $numeros = array_map(fn (array $fila) => $fila['no_parte'] === self::ILEGIBLE ? null : $this->texto($fila['no_parte']), $filas);
        $existentes = Producto::whereIn('no_parte', array_filter($numeros))->lockForUpdate()->get()
            ->keyBy(fn (Producto $p) => mb_strtoupper($p->no_parte));
        $fijos = Producto::conTrazabilidadFija($existentes->pluck('id')->all());
        $reglas = ProductoRequest::reglas($costos);
        // La unicidad se resuelve aquí: un número existente significa actualizar.
        $reglas['no_parte'] = ['required', 'string', 'max:100'];

        $vistos = [];
        $resultado = [];

        foreach ($filas as $numero => $fila) {
            [$datos, $errores] = $this->convertir($fila);
            $clave = mb_strtoupper($numeros[$numero] ?? '');
            $producto = $existentes->get($clave);

            if ($clave !== '' && isset($vistos[$clave])) {
                $errores[] = "Ya existe un producto con ese número de parte en la fila {$vistos[$clave]} del archivo.";
            }

            $vistos[$clave] ??= $numero;
            $actuales = $producto ? $producto->only(array_keys(Producto::CAMPOS)) : ['usa_lote' => false, 'usa_pedimento' => false];

            // Otra moneda con el importe anterior cambiaría su valor sin que nadie lo escriba.
            foreach (['moneda_costo' => 'costo_compra', 'moneda_precio' => 'precio_lista'] as $moneda => $importe) {
                $enPesos = $moneda === 'moneda_costo' && mb_strtoupper((string) $datos[$moneda]) === 'MXN' ? ($datos['costo_compra_mxn'] ?? null) : null;

                if (($costos || $moneda === 'moneda_precio') && $datos[$moneda] !== null && $datos[$importe] === null && $enPesos === null
                    && ($actuales[$importe] ?? null) !== null && mb_strtoupper($datos[$moneda]) !== $actuales[$moneda]) {
                    $errores[] = Producto::ETIQUETAS[$importe].': falta, porque el archivo cambia su moneda.';
                }
            }

            if ($costos && mb_strtoupper((string) ($datos['moneda_costo'] ?? $actuales['moneda_costo'] ?? '')) === 'MXN' && ($datos['costo_compra_mxn'] ?? null) !== null) {
                if ($datos['costo_compra'] === null) {
                    $datos['costo_compra'] = $datos['costo_compra_mxn'];
                } elseif ((float) $datos['costo_compra'] !== (float) $datos['costo_compra_mxn']) {
                    $errores[] = 'En MXN, Costo Compra y Costo Compra MXN deben ser iguales.';
                }
            }

            $datos = ProductoRequest::normalizar([...$actuales, ...array_filter($datos, fn ($valor) => $valor !== null)]);

            $validador = Validator::make($datos, $reglas, ProductoRequest::mensajes(), Producto::ETIQUETAS);
            $errores = [...$errores, ...$validador->errors()->all()];

            if ($errores === []) {
                $destino = $producto ? clone $producto : new Producto;
                $destino->fill($validador->validated());
                $accion = ! $producto ? 'crear' : ($destino->isDirty() ? 'actualizar' : 'igual');

                if ($producto && isset($fijos[$producto->id]) && $destino->isDirty(['usa_lote', 'usa_pedimento'])) {
                    $errores[] = 'UsaLote y UsaPedimento: '.lcfirst(Producto::AVISO_TRAZABILIDAD);
                }

                if (($accion === 'crear' && ! $crea) || ($accion === 'actualizar' && ! $edita)) {
                    $errores[] = 'No tienes permiso para '.($accion === 'crear' ? 'crear' : 'editar').' productos.';
                }
            }

            $resultado[$numero] = [
                'no_parte' => (string) ($numeros[$numero] ?? ''),
                'accion' => $errores ? 'error' : $accion,
                'errores' => $errores,
                'producto' => $errores ? null : $destino,
            ];
        }

        return $resultado;
    }

    /** Identifica lo que se mostró en la revisión: el archivo, qué pasará y sobre qué versión de cada producto. */
    public function huella(string $archivo, array $resultado): string
    {
        return hash('sha256', $archivo.json_encode(array_map(
            fn (array $fila) => [$fila['accion'], $fila['errores'], $fila['producto']?->id, $fila['producto']?->getOriginal('version')],
            $resultado,
        )));
    }

    /** Guarda las filas válidas en una sola transacción. @return array<string, int> Cuántas hubo de cada acción. */
    public function aplicar(User $actor, array $filas, string $archivo, string $revisada): array
    {
        try {
            return $this->guardar($actor, $filas, $archivo, $revisada);
        } catch (UniqueConstraintViolationException) {
            // La base puede considerar iguales dos números que aquí no (acentos).
            $this->fallar('Dos números de parte se consideran iguales (revisa acentos). No se guardó nada.');
        }
    }

    private function guardar(User $actor, array $filas, string $archivo, string $revisada): array
    {
        return $this->conAcceso($actor, function (User $actor) use ($filas, $archivo, $revisada) {
            Gate::forUser($actor)->authorize('inventario.productos.importar');
            $resultado = $this->analizar($actor, $filas);

            if (! hash_equals($this->huella($archivo, $resultado), $revisada)) {
                $this->fallar('El archivo o los productos cambiaron desde la revisión. Revisa otra vez y vuelve a guardar.');
            }

            foreach ($resultado as ['accion' => $accion, 'producto' => $producto]) {
                if ($accion === 'crear') {
                    $producto->save();
                    Auditoria::registrar('producto.creado', $producto, despues: $producto->only(array_keys(Producto::CAMPOS)), motivo: 'Importación');
                } elseif ($accion === 'actualizar') {
                    $cambiados = array_keys($producto->getDirty());
                    $antes = array_intersect_key($producto->getOriginal(), array_flip($cambiados));
                    $producto->forceFill(['version' => $producto->version + 1])->save();
                    Auditoria::registrar('producto.editado', $producto, $antes, $producto->only($cambiados), 'Importación');
                }
            }

            return array_count_values(array_column($resultado, 'accion'));
        });
    }

    /** Los 26 encabezados, en cualquier orden. @return array<int, string> Posición => columna. */
    private function columnas(array $encabezados): array
    {
        $encabezados = array_filter($encabezados, fn ($valor) => $valor !== null);
        $columnas = array_map(fn ($texto) => array_search($texto, Producto::CAMPOS, true), $encabezados);
        $faltan = array_diff_key(Producto::CAMPOS, array_flip(array_filter($columnas)));

        if ($faltan || count($columnas) !== count(Producto::CAMPOS)) {
            $this->fallar('Los encabezados no son los de la plantilla.'.($faltan ? ' Faltan: '.implode(', ', $faltan).'.' : ' Sobran columnas.'));
        }

        return $columnas;
    }

    /** De celda de Excel a lo que esperan las reglas. @return array{array<string, mixed>, list<string>} */
    private function convertir(array $fila): array
    {
        $errores = [];

        foreach ($fila as $campo => $valor) {
            $etiqueta = Producto::ETIQUETAS[$campo];

            if ($valor === self::ILEGIBLE) {
                $errores[] = "$etiqueta: la celda tiene un error o una fórmula sin calcular.";
                $fila[$campo] = null;
            } elseif ($valor instanceof DateTimeInterface || $valor instanceof DateInterval) {
                $errores[] = "$etiqueta: la celda tiene formato de fecha u hora. Cámbiala a texto.";
                $fila[$campo] = null;
            } elseif (in_array($campo, ['usa_lote', 'usa_pedimento'], true) && $valor !== null && ! is_bool($valor)) {
                $fila[$campo] = match (mb_strtolower((string) $valor)) {
                    'sí', 'si', '1' => true,
                    'no', '0' => false,
                    default => null,
                };

                if ($fila[$campo] === null) {
                    $errores[] = "$etiqueta: escribe Sí o No.";
                }
            } elseif ($valor !== null && ! is_bool($valor)) {
                $fila[$campo] = $this->texto($valor);
            }
        }

        if ($fila['categoria'] !== null) {
            foreach (Producto::CATEGORIAS as $categoria) {
                if (mb_strtolower($categoria) === mb_strtolower($fila['categoria'])) {
                    $fila['categoria'] = $categoria;
                }
            }
        }

        // Excel quita el cero inicial a las claves SAT escritas como número.
        if (preg_match('/^\d{7}$/', (string) $fila['clave_prod_sat'])) {
            $fila['clave_prod_sat'] = str_pad((string) $fila['clave_prod_sat'], 8, '0', STR_PAD_LEFT);
        }

        return [$fila, $errores];
    }
}
