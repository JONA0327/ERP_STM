<?php

namespace App\Actions\Inventario;

use App\Actions\Acceso\BloqueaAcceso;
use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Toda escritura de productos: bloquea, vuelve a autorizar, cambia y audita en una sola transacción. */
class AdministrarProductos
{
    use BloqueaAcceso;

    public function crear(User $actor, array $datos): Producto
    {
        return $this->sinNumeroRepetido(fn () => $this->conAcceso($actor, function (User $actor) use ($datos) {
            Gate::forUser($actor)->authorize('inventario.productos.crear');

            $producto = Producto::create($this->permitidos($actor, $datos));
            Auditoria::registrar('producto.creado', $producto, despues: $producto->only(array_keys(Producto::CAMPOS)));

            return $producto;
        }));
    }

    /** @param  int  $version  La que tenía cuando se abrió el formulario. */
    public function actualizar(User $actor, Producto $producto, array $datos, int $version): void
    {
        $this->sinNumeroRepetido(fn () => $this->conAcceso($actor, function (User $actor) use ($producto, $datos, $version) {
            Gate::forUser($actor)->authorize('inventario.productos.editar');
            $producto = Producto::lockForUpdate()->findOrFail($producto->id);

            if ($producto->version !== $version) {
                throw ValidationException::withMessages(['version' => 'Otra persona modificó este producto. Vuelve a abrirlo antes de guardar.']);
            }

            $antes = $producto->only(array_keys(Producto::CAMPOS));
            $producto->fill($this->permitidos($actor, $datos));
            $banderas = array_intersect_key($producto->getDirty(), ['usa_lote' => 0, 'usa_pedimento' => 0]);

            if ($banderas && $producto->trazabilidadFija()) {
                throw ValidationException::withMessages(array_fill_keys(array_keys($banderas), Producto::AVISO_TRAZABILIDAD));
            }

            if ($producto->isDirty()) {
                $cambiados = array_keys($producto->getDirty());
                $producto->forceFill(['version' => $version + 1])->save();
                Auditoria::registrar('producto.editado', $producto, array_intersect_key($antes, array_flip($cambiados)), $producto->only($cambiados));
            }
        }));
    }

    public function cambiarActivo(User $actor, Producto $producto, bool $activo): void
    {
        $this->conAcceso($actor, function (User $actor) use ($producto, $activo) {
            Gate::forUser($actor)->authorize('inventario.productos.desactivar');
            $producto = Producto::lockForUpdate()->findOrFail($producto->id);

            if ($producto->activo !== $activo) {
                $producto->forceFill(['activo' => $activo, 'version' => $producto->version + 1])->save();
                Auditoria::registrar($activo ? 'producto.reactivado' : 'producto.desactivado', $producto, ['activo' => ! $activo], ['activo' => $activo]);
            }
        });
    }

    /** El permiso de costos se vuelve a comprobar dentro de la transacción. */
    private function permitidos(User $actor, array $datos): array
    {
        return Gate::forUser($actor)->allows('inventario.costos.editar')
            ? $datos
            : array_diff_key($datos, array_flip(Producto::CAMPOS_COSTO));
    }

    private function sinNumeroRepetido(\Closure $cambio): mixed
    {
        try {
            return $cambio();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['no_parte' => 'Ya existe un producto con ese número de parte.']);
        }
    }
}
