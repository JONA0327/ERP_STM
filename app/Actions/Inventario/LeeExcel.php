<?php

namespace App\Actions\Inventario;

use DateInterval;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/** Lectura segura de una sola hoja de un .xlsx, compartida por las cargas de inventario. */
trait LeeExcel
{
    /** Celda con error (#N/A, #REF!…) o fórmula sin resultado guardado: no es lo mismo que vacía. */
    private const ILEGIBLE = "\0ilegible";

    /**
     * Lee la hoja $preferida si existe y, si no, la primera. Las demás no se leen.
     *
     * @return Generator<int, array<int, mixed>> Número de fila => celdas.
     */
    private function hoja(string $ruta, ?string $preferida = null, ?string &$leida = null): Generator
    {
        $this->comprobarTamano($ruta);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($ruta);
            $nombres = [];

            foreach ($reader->getSheetIterator() as $hoja) {
                $nombres[] = $hoja->getName();
            }

            $leida = in_array($preferida, $nombres, true) ? $preferida : ($nombres[0] ?? null);

            foreach ($reader->getSheetIterator() as $hoja) {
                if ($hoja->getName() !== $leida) {
                    continue;
                }

                $numero = 0;

                foreach ($hoja->getRowIterator() as $fila) {
                    // Un archivo pequeño puede declarar millones de filas o miles de columnas vacías.
                    if ($numero >= 20000 || count($fila->cells) > 100) {
                        $this->fallar('El archivo tiene demasiadas filas o columnas. Copia tus datos a una plantilla limpia.');
                    }

                    yield ++$numero => array_map(function ($celda) {
                        $valor = $celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue();

                        if ($celda instanceof ErrorCell || ($celda instanceof FormulaCell && $valor === null)) {
                            return self::ILEGIBLE;
                        }

                        // Str::trim también quita el espacio duro que suele colarse al pegar.
                        return is_string($valor) ? (Str::trim($valor) === '' ? null : Str::trim($valor)) : $valor;
                    }, $fila->cells);
                }

                break;
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            $this->fallar('No se pudo leer el archivo. Guárdalo como Excel (.xlsx) a partir de la plantilla.');
        } finally {
            $reader->close();
        }
    }

    /** Un .xlsx es un zip: 2 MB pueden inflarse hasta agotar la memoria. */
    private function comprobarTamano(string $ruta): void
    {
        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
            return; // El lector lo rechazará con su propio mensaje.
        }

        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += $zip->statIndex($i)['size'];
        }

        $zip->close();

        if ($total > 20 * 1024 * 1024) {
            $this->fallar('El archivo es demasiado grande al descomprimirse. Cópialo en una plantilla limpia.');
        }
    }

    private function texto(mixed $valor): ?string
    {
        // Sin notación científica ni ruido binario; si de verdad hay más de 4 decimales, se conserva para rechazarlo.
        if (is_float($valor) && abs(round($valor, 4) - $valor) < 1e-9) {
            return rtrim(rtrim(number_format($valor, 4, '.', ''), '0'), '.');
        }

        return $valor instanceof DateTimeInterface || $valor instanceof DateInterval || ! is_scalar($valor) ? null : (string) $valor;
    }

    private function fallar(string $mensaje): never
    {
        throw ValidationException::withMessages(['archivo' => $mensaje]);
    }
}
