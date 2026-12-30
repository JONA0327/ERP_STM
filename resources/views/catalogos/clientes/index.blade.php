<x-layouts.dashboard seccion="clientes">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0" id="titulo-clientes">Clientes</h2>
                @can('catalogos.clientes.crear')
                    <a class="btn btn-primary" href="{{ route('catalogos.clientes.crear') }}">Nuevo cliente</a>
                @endcan
            </div>
            <div class="card-body">
                @if ($clientes === null)
                    <p>No tienes permiso para consultar la lista de clientes.</p>
                @else
                    <form method="GET" class="form-row align-items-end mb-3">
                        <div class="col-md-4 form-group">
                            <label for="q">Nombre, alias o RFC</label>
                            <input type="search" class="form-control" id="q" name="q" value="{{ $q }}" autocomplete="off">
                        </div>
                        @if ($agentes->isNotEmpty())
                            <div class="col-md-3 form-group">
                                <label for="agente">Agente</label>
                                <select class="form-control" id="agente" name="agente">
                                    <option value="">Todos</option>
                                    @foreach ($agentes as $id => $nombre)
                                        <option value="{{ $id }}" @selected($agente === (string) $id)>{{ $nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-2 form-group">
                            <label for="moneda">Moneda</label>
                            <select class="form-control" id="moneda" name="moneda">
                                <option value="">Todas</option>
                                @foreach (\App\Models\Producto::MONEDAS as $opcion)
                                    <option @selected($moneda === $opcion)>{{ $opcion }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 form-group"><button type="submit" class="btn btn-secondary">Buscar</button></div>
                    </form>
                    <div class="table-responsive" role="region" aria-labelledby="titulo-clientes" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">ID</th><th scope="col">Alias</th><th scope="col">Nombre</th><th scope="col">RFC</th><th scope="col">Agente</th><th scope="col">Moneda</th><th scope="col" class="text-right">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($clientes as $cliente)
                                    <tr>
                                        <td>{{ $cliente->id }}</td>
                                        <th scope="row">{{ $cliente->alias }}</th>
                                        <td style="min-width: 14rem">{{ $cliente->nombre }}</td>
                                        <td class="text-nowrap">{{ $cliente->rfc }}</td>
                                        <td>{{ $cliente->agente?->name }}
                                            @unless ($disponibles->has($cliente->agente_id)) <small class="text-muted">(no disponible)</small> @endunless</td>
                                        <td>{{ $cliente->moneda_base }}</td>
                                        <td class="text-right text-nowrap">
                                            <a class="btn btn-sm btn-light border" href="{{ route('catalogos.clientes.mostrar', $cliente->id) }}" aria-label="Ver {{ $cliente->alias }}">Ver</a>
                                            @can('catalogos.clientes.editar')
                                                <a class="btn btn-sm btn-primary" href="{{ route('catalogos.clientes.editar', $cliente->id) }}" aria-label="Editar {{ $cliente->alias }}">Editar</a>
                                            @endcan
                                            @can('catalogos.clientes.eliminar')
                                                <x-dialogo :id="'borrar-'.$cliente->id" metodo="DELETE" boton="Eliminar" confirmar="Eliminar" clase="btn btn-sm btn-secondary"
                                                    :etiqueta="'Eliminar '.$cliente->alias" :titulo="'¿Eliminar '.$cliente->alias.'?'" texto="Deja de aparecer en el catálogo. El historial se conserva."
                                                    :accion="route('catalogos.clientes.eliminar', $cliente->id)" />
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7">No hay clientes.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $clientes->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
