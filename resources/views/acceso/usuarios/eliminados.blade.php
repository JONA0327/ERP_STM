<x-layouts.dashboard seccion="eliminados">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <x-auth.errors />

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0" id="titulo-eliminados">Cuentas eliminadas</h2></div>
            <div class="card-body">
                @if ($usuarios === null)
                    <p>No tienes permiso para consultar las cuentas eliminadas.</p>
                @else
                    <div class="table-responsive" role="region" aria-labelledby="titulo-eliminados" tabindex="0">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Nombre</th><th scope="col">Correo</th><th scope="col">Eliminada (UTC)</th><th scope="col">Por</th><th scope="col">Motivo</th><th scope="col">Roles que tenía</th><th scope="col">Acción</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($usuarios as $usuario)
                                    @php($baja = $bajas->get($usuario->id))
                                    <tr>
                                        <th scope="row">{{ $usuario->name }}</th>
                                        <td>{{ $usuario->email }}</td>
                                        <td class="text-nowrap">{{ $usuario->deleted_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $baja ? ($baja->actor?->name ?? 'Consola') : '—' }}</td>
                                        <td>{{ $baja?->motivo ?? '—' }}</td>
                                        <td>{{ implode(', ', $baja?->antes['roles'] ?? []) ?: '—' }}</td>
                                        <td>
                                            {{-- Sin consultas por fila; la Policy vuelve a comprobarlo al restaurar. --}}
                                            @if (in_array('Superadministrador', $baja?->antes['roles'] ?? [], true) && ! auth()->user()->esSuperadministrador())
                                                Solo un Superadministrador
                                            @elseif (auth()->user()->can('acceso.eliminados.restaurar'))
                                                <x-dialogo id="restaurar-{{ $usuario->id }}"
                                                    boton="Restaurar"
                                                    confirmar="Restaurar"
                                                    :peligro="false"
                                                    :motivo="true"
                                                    etiqueta="Restaurar a {{ $usuario->name }}"
                                                    titulo="¿Restaurar a {{ $usuario->name }}?"
                                                    texto="Vuelve deshabilitada y sin roles. Para que entre habrá que reactivarla y darle roles."
                                                    :accion="route('administracion.eliminados.restaurar', $usuario)" />
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7">No hay cuentas eliminadas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $usuarios->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
