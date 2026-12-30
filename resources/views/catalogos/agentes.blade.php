<x-layouts.dashboard seccion="agentes">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0" id="titulo-agentes">Agentes de ventas</h2></div>
            <div class="card-body">
                <p>Son los usuarios activos con el rol Vendedor. Se dan de alta en Administración → Usuarios.</p>
                @if ($agentes === null)
                    <p>No tienes permiso para consultar la lista de agentes.</p>
                @else
                    <div class="table-responsive" role="region" aria-labelledby="titulo-agentes" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">ID</th><th scope="col">Nombre</th><th scope="col">Clientes asignados</th><th scope="col" class="text-right">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($agentes as $agente)
                                    <tr>
                                        <td>{{ $agente->id }}</td>
                                        <th scope="row">{{ $agente->name }}</th>
                                        <td>{{ auth()->user()->can('catalogos.clientes.ver_todos') || auth()->id() === $agente->id ? $agente->clientes_count : '—' }}</td>
                                        <td class="text-right">
                                            @if (auth()->user()->can('catalogos.clientes.consultar') && (auth()->user()->can('catalogos.clientes.ver_todos') || auth()->id() === $agente->id))
                                                <a class="btn btn-sm btn-light border" href="{{ route('catalogos.clientes', ['agente' => $agente->id]) }}" aria-label="Ver cartera de {{ $agente->name }}">Ver cartera</a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4">No hay vendedores activos.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $agentes->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
