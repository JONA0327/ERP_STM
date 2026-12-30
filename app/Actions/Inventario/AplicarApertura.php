<?php

namespace App\Actions\Inventario;

use App\Actions\Acceso\BloqueaAcceso;
use App\Models\Apertura;
use App\Models\Auditoria;
use App\Models\Partida;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Aprobar, aplicar y revertir la apertura. Cada paso es una transacción completa: o entra todo o nada.
 * Las existencias solo cambian mediante movimientos; nada se borra.
 */
class AplicarApertura
{
    use BloqueaAcceso;

    public function __construct(private ImportarApertura $importar) {}

    /** Identifica lo que se está viendo: si cambia el archivo o el catálogo, cambia. */
    public function huella(Apertura $apertura, array $resultado): string
    {
        $porEntrar = array_values(array_filter($resultado, fn (array $f) => $f['estado'] !== 'aplicado'));

        return hash('sha256', json_encode([
            $apertura->id, $apertura->version, $apertura->archivo_sha256, $apertura->fecha_corte->toDateString(),
            array_map(fn (array $f) => [$f['fila'], $f['estado'], $f['producto_id'], $f['cantidad'], $f['importe'], $f['fecha_aduana'], $f['fecha_embarque'], $f['banderas']], $porEntrar),
        ]));
    }

    /** Para la auditoría: qué archivo y qué versión se movió. */
    private function archivo(Apertura $apertura): array
    {
        return [...$apertura->only('archivo_nombre', 'archivo_sha256', 'version'), 'fecha_corte' => $apertura->fecha_corte->toDateString()];
    }

    /** Lo que identifica a una apertura aplicada en la pantalla desde donde se revierte. */
    public static function marca(Apertura $apertura): string
    {
        return "$apertura->id:$apertura->version";
    }

    public function aprobar(User $actor, string $revision): void
    {
        $this->sobre($actor, ['inventario.apertura.aprobar', 'inventario.costos.consultar'], function (Apertura $apertura, User $actor) use ($revision) {
            $this->exigir($apertura->estado === 'borrador', 'No hay un borrador por aprobar.');
            $this->exigirCorteConciliado($apertura);
            $resultado = $this->importar->analizar($apertura);
            $this->exigirLoVisto($apertura, $resultado, $revision);
            $totales = $this->importar->totales($resultado);
            // Lo que se quede fuera de la apertura ya no podría entrar.
            $this->exigir($totales['con_error'] === 0, 'Hay renglones con error. Corrígelos o quítalos del archivo y vuelve a subirlo.');
            $this->exigir($totales['listos'] + $totales['pendientes'] > 0, 'No hay ningún renglón que pueda entrar.');

            $apertura->forceFill(['estado' => 'aprobado', 'aprobada_por' => $actor->id, 'aprobada_at' => now(), 'huella_aprobada' => $revision])->save();
            Auditoria::registrar('apertura.aprobada', $apertura, despues: ['estado' => 'aprobado', ...$this->archivo($apertura), ...$totales]);
        });
    }

    public function aplicar(User $actor, string $revision): void
    {
        $this->sobre($actor, ['inventario.apertura.aplicar'], function (Apertura $apertura, User $actor) use ($revision) {
            $this->exigir($apertura->estado === 'aprobado', 'Solo se aplica una apertura aprobada.');
            $this->exigirCorteConciliado($apertura);
            $resultado = $this->importar->analizar($apertura);
            $this->exigirLoVisto($apertura, $resultado, $revision);
            $this->exigir(hash_equals((string) $apertura->huella_aprobada, $this->huella($apertura, $resultado)),
                'El catálogo cambió desde la aprobación. Vuelve a subir el archivo y apruébalo otra vez.');

            // El índice único de alcance impide dos aperturas vigentes.
            $apertura->forceFill(['estado' => 'aplicado', 'alcance_aplicado' => 'GENERAL', 'aplicada_por' => $actor->id, 'aplicada_at' => now()])->save();
            $creadas = $this->entrar($apertura, $actor, $resultado);
            Auditoria::registrar('apertura.aplicada', $apertura, despues: ['estado' => 'aplicado', 'partidas' => $creadas, ...$this->archivo($apertura), ...$this->importar->totales($resultado)]);
        });
    }

    /** Renglones que esperaban el alta de su producto: entran en la misma apertura, con su antigüedad. */
    public function aplicarEnEspera(User $actor, string $revision): int
    {
        return $this->sobre($actor, ['inventario.apertura.aprobar', 'inventario.apertura.aplicar', 'inventario.costos.consultar'], function (Apertura $apertura, User $actor) use ($revision) {
            $this->exigir($apertura->estado === 'aplicado', 'La apertura no está aplicada.');
            $resultado = $this->importar->analizar($apertura);
            $this->exigirLoVisto($apertura, $resultado, $revision);
            $creadas = $this->entrar($apertura, $actor, $resultado);
            $this->exigir($creadas > 0, 'No hay renglones nuevos que aplicar.');
            // Invalida confirmaciones de reversión abiertas antes de este ingreso.
            $apertura->increment('version');
            Auditoria::registrar('apertura.pendientes_aplicados', $apertura, despues: ['partidas' => $creadas, ...$this->archivo($apertura), ...$this->importar->totales($resultado)]);

            return $creadas;
        });
    }

    /**
     * Completa la antigüedad que faltaba, sin tocar cantidades ni importes.
     * Cambiar una fecha ya capturada queda fuera: es una decisión pendiente del negocio.
     */
    public function completarEmbarque(User $actor, int $partidaId, string $fecha): void
    {
        $this->conAcceso($actor, function (User $actor) use ($partidaId, $fecha) {
            Gate::forUser($actor)->authorize('inventario.existencias.completar_fecha');
            $partida = Partida::lockForUpdate()->findOrFail($partidaId);
            $this->exigir($partida->fecha_embarque === null, 'Esa partida ya tiene fecha de embarque.');
            $this->exigir($partida->cantidad_disponible > 0, 'Esa partida ya no tiene existencias.');
            $corte = DB::table('inventario_apertura_filas')
                ->join('inventario_aperturas', 'inventario_aperturas.id', '=', 'apertura_id')
                ->where('inventario_apertura_filas.id', $partida->apertura_fila_id)->value('fecha_corte');
            $this->exigir($corte === null || $fecha <= substr($corte, 0, 10), 'La fecha de embarque no puede pasar de la fecha de corte.');

            $partida->forceFill(['fecha_embarque' => $fecha])->save();
            Auditoria::registrar('partida.fecha_embarque', $partida, ['fecha_embarque' => null], ['fecha_embarque' => $fecha]);
        });
    }

    /** Contramovimientos: los saldos quedan en cero y el historial se conserva. */
    public function revertir(User $actor, string $motivo, string $marca): void
    {
        $this->sobre($actor, ['inventario.apertura.revertir'], function (Apertura $apertura, User $actor) use ($motivo, $marca) {
            $this->exigir($apertura->estado === 'aplicado', 'Solo se revierte una apertura aplicada.');
            $this->exigir(hash_equals(self::marca($apertura), $marca), 'La apertura cambió desde que abriste la pantalla. Revísala antes de revertir.');
            $movimientos = DB::table('inventario_movimientos')
                ->join('inventario_partidas', 'inventario_partidas.id', '=', 'partida_id')
                ->join('inventario_apertura_filas', 'inventario_apertura_filas.id', '=', 'apertura_fila_id')
                ->where('apertura_id', $apertura->id)
                ->get(['inventario_movimientos.*']);
            // Con salidas o ajustes encima, revertir dejaría saldos falsos.
            $this->exigir($movimientos->every(fn ($m) => $m->tipo === 'entrada'), 'Ya hay movimientos posteriores: corrige con ajustes.');

            foreach ($movimientos as $movimiento) {
                DB::table('inventario_movimientos')->insert([
                    'partida_id' => $movimiento->partida_id,
                    'tipo' => 'reverso',
                    'cantidad' => (string) BigDecimal::of((string) $movimiento->cantidad)->negated(),
                    'importe_centavos' => $movimiento->importe_centavos === null ? null : -$movimiento->importe_centavos,
                    'fecha_efectiva' => now(config('app.zona_negocio'))->toDateString(),
                    'usuario_id' => $actor->id,
                    'clave_idempotencia' => "reverso:$movimiento->id",
                    'revierte_id' => $movimiento->id,
                    'created_at' => now(),
                ]);
                DB::table('inventario_partidas')->where('id', $movimiento->partida_id)->update([
                    'cantidad_disponible' => 0,
                    'importe_disponible_centavos' => $movimiento->importe_centavos === null ? null : 0,
                    'updated_at' => now(),
                ]);
            }

            $apertura->forceFill(['estado' => 'revertido', 'alcance_aplicado' => null])->save();
            Auditoria::registrar('apertura.revertida', $apertura, despues: [
                'estado' => 'revertido',
                'partidas' => $movimientos->count(),
                ...$this->archivo($apertura),
                'piezas' => (string) $movimientos->reduce(fn (BigDecimal $total, $m) => $total->plus((string) $m->cantidad), BigDecimal::zero()),
                'importe_centavos' => (int) $movimientos->sum('importe_centavos'),
            ], motivo: $motivo);
        });
    }

    /** Crea la partida y su movimiento de cada renglón que puede entrar y aún no entró. */
    private function entrar(Apertura $apertura, User $actor, array $resultado): int
    {
        $corte = $apertura->fecha_corte->toDateString();
        $creadas = 0;

        foreach ($resultado as $fila) {
            if (! in_array($fila['estado'], ['lista', 'pendiente'], true)) {
                continue;
            }

            $datos = $fila['datos'];
            $texto = fn (string $campo) => in_array(mb_strtoupper((string) $datos[$campo]), ['', 'N/A'], true) ? null : $datos[$campo];
            $unitario = $fila['costo_unitario'] === null ? null : (string) BigDecimal::of($fila['costo_unitario'])->toScale(6, RoundingMode::HalfUp);

            $partida = DB::table('inventario_partidas')->insertGetId([
                'producto_id' => $fila['producto_id'],
                'apertura_fila_id' => $fila['fila_id'],
                'origen' => 'INVENTARIO_INICIAL',
                'lote' => $texto('lote') ?? sprintf('INI-%s-%05d', str_replace('-', '', $corte), $fila['fila']),
                'pedimento' => $texto('pedimento'),
                'fecha_embarque' => $fila['fecha_embarque'],
                'fecha_aduana' => $fila['fecha_aduana'],
                'anio_aduana' => $fila['anio_aduana'],
                'factura_folio' => $texto('factura_folio'),
                'fecha_factura' => $fila['fecha_factura'],
                'cantidad_original' => $fila['cantidad'],
                'cantidad_disponible' => $fila['cantidad'],
                'importe_original_centavos' => $fila['importe'],
                'importe_disponible_centavos' => $fila['importe'],
                'costo_unitario_mxn' => $unitario,
                'costo_origen' => $unitario === null && $fila['importe'] === null ? null : $fila['costo_origen'],
                'reservada' => in_array(mb_strtolower((string) $datos['reservado']), ['si', 'sí'], true),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('inventario_movimientos')->insert([
                'partida_id' => $partida,
                'tipo' => 'entrada',
                'cantidad' => $fila['cantidad'],
                'importe_centavos' => $fila['importe'],
                'fecha_efectiva' => $corte,
                'usuario_id' => $actor->id,
                'clave_idempotencia' => "apertura:$apertura->id:fila:{$fila['fila_id']}",
                'created_at' => now(),
            ]);
            $creadas++;
        }

        return $creadas;
    }

    /** La apertura más reciente, bloqueada, con los permisos releídos dentro de la transacción. */
    private function sobre(User $actor, array $permisos, Closure $cambio): mixed
    {
        return $this->conAcceso($actor, function (User $actor) use ($permisos, $cambio) {
            foreach ($permisos as $permiso) {
                Gate::forUser($actor)->authorize($permiso);
            }

            $apertura = Apertura::latest('id')->lockForUpdate()->first();
            $this->exigir($apertura !== null, 'Primero carga un archivo.');

            return $cambio($apertura, $actor);
        });
    }

    private function exigirLoVisto(Apertura $apertura, array $resultado, string $revision): void
    {
        $this->exigir(hash_equals($this->huella($apertura, $resultado), $revision), 'Lo que hay cambió desde que abriste la pantalla. Revísalo y vuelve a intentarlo.');
    }

    private function exigirCorteConciliado(Apertura $apertura): void
    {
        $this->exigir($apertura->fecha_conteo->equalTo($apertura->fecha_corte),
            'Conteo y corte distintos. Falta conciliar los movimientos intermedios. Solo se admite un conteo verificado al corte.');
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (! $condicion) {
            throw ValidationException::withMessages(['apertura' => $mensaje]);
        }
    }
}
