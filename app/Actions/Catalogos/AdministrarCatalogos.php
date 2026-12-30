<?php

namespace App\Actions\Catalogos;

use App\Actions\Acceso\BloqueaAcceso;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Toda escritura de clientes y proveedores: bloquea, vuelve a autorizar, cambia y audita. */
class AdministrarCatalogos
{
    use BloqueaAcceso;

    public function guardarProveedor(User $actor, ?int $id, array $datos, ?string $envio = null): Proveedor
    {
        return $this->conAcceso($actor, function (User $actor) use ($id, $datos, $envio) {
            Gate::forUser($actor)->authorize('catalogos.proveedores.'.($id ? 'editar' : 'crear'));
            if (! $id && $envio && $repetido = Proveedor::withTrashed()->where('envio', $envio)->first()) {
                return $repetido;
            }

            $proveedor = $id ? Proveedor::lockForUpdate()->findOrFail($id) : (new Proveedor)->forceFill(['envio' => $envio]);

            return $this->guardar($proveedor->fill($datos), 'proveedor');
        });
    }

    public function guardarCliente(User $actor, ?int $id, array $datos, ?string $envio = null, ?int $version = null): Cliente
    {
        return $this->conAcceso($actor, function (User $actor) use ($id, $datos, $envio, $version) {
            Gate::forUser($actor)->authorize('catalogos.clientes.'.($id ? 'editar' : 'crear'));
            if (! $id && $envio && $repetido = Cliente::withTrashed()->where('envio', $envio)->first()) {
                return $repetido;
            }

            $cliente = $id ? Cliente::visiblesPara($actor)->lockForUpdate()->findOrFail($id) : (new Cliente)->forceFill(['envio' => $envio]);

            if ($id && $version !== $cliente->version) {
                throw ValidationException::withMessages(['version' => 'Otra persona cambió este cliente mientras lo editabas. Vuelve a abrirlo y repite tu cambio.']);
            }
            $anterior = $cliente->agente_id;
            $agente = (int) $datos['agente_id'];
            $cambiaAgente = $anterior !== $agente;

            // Sin «reasignar», solo se dan de alta clientes propios y no se mueven los existentes.
            if ($cambiaAgente && ($id !== null || $agente !== $actor->id) && $actor->cannot('catalogos.clientes.reasignar')) {
                throw new AuthorizationException('No tienes permiso para asignar clientes a otro agente.');
            }

            if ($cambiaAgente && ! User::vendedores()->whereKey($agente)->exists()) {
                throw ValidationException::withMessages(['agente_id' => 'Elige un vendedor activo.']);
            }

            $cliente->fill([...$datos, 'agente_id' => $agente]);

            if ($id && $cliente->isDirty()) {
                $cliente->forceFill(['version' => $cliente->version + 1]);
            }

            $guardado = $this->guardar($cliente, 'cliente');

            if ($id !== null && $cambiaAgente) {
                Auditoria::registrar('cliente.reasignado', $guardado, ['agente_id' => $anterior], ['agente_id' => $agente]);
            }

            return $guardado;
        });
    }

    public function eliminar(User $actor, string $tipo, int $id): void
    {
        $this->conAcceso($actor, function (User $actor) use ($tipo, $id) {
            Gate::forUser($actor)->authorize("catalogos.{$tipo}.eliminar");
            $registro = $tipo === 'clientes'
                ? Cliente::visiblesPara($actor)->lockForUpdate()->findOrFail($id)
                : Proveedor::lockForUpdate()->findOrFail($id);
            $antes = $registro->only($registro->getFillable());
            $registro->delete();
            Auditoria::registrar(($tipo === 'clientes' ? 'cliente' : 'proveedor').'.eliminado', $registro, $antes);
        });
    }

    private function guardar(Cliente|Proveedor $registro, string $tipo): Cliente|Proveedor
    {
        $nuevo = ! $registro->exists;

        if ($registro->isDirty()) {
            $cambiados = array_values(array_intersect(array_keys($registro->getDirty()), $registro->getFillable()));
            $antes = $nuevo ? null : array_intersect_key($registro->getOriginal(), array_flip($cambiados));
            $registro->save();
            Auditoria::registrar($tipo.($nuevo ? '.creado' : '.editado'), $registro, $antes, $registro->only($cambiados));
        }

        return $registro;
    }
}
