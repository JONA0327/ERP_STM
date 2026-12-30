<x-layouts.dashboard seccion="proveedores">
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0" id="titulo-proveedores">Proveedores</h2>
                @can('catalogos.proveedores.crear')
                    <a class="btn btn-primary" href="{{ route('catalogos.proveedores.crear') }}">Nuevo proveedor</a>
                @endcan
            </div>
            <div class="card-body">
                @if ($proveedores === null)
                    <p>No tienes permiso para consultar la lista de proveedores.</p>
                @else
                    <form method="GET" class="form-row align-items-end mb-3">
                        <div class="col-md-5 form-group">
                            <label for="q">Nombre</label>
                            <input type="search" class="form-control" id="q" name="q" value="{{ $q }}" autocomplete="off">
                        </div>
                        <div class="col-md-3 form-group">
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
                    <div class="table-responsive" role="region" aria-labelledby="titulo-proveedores" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">ID</th><th scope="col">Nombre</th><th scope="col">Moneda base</th><th scope="col" class="text-right">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($proveedores as $proveedor)
                                    <tr>
                                        <td>{{ $proveedor->id }}</td>
                                        <th scope="row">{{ $proveedor->nombre }}</th>
                                        <td>{{ $proveedor->moneda_base }}</td>
                                        <td class="text-right text-nowrap">
                                            <a class="btn btn-sm btn-light border" href="{{ route('catalogos.proveedores.mostrar', $proveedor->id) }}" aria-label="Ver {{ $proveedor->nombre }}">Ver</a>
                                            @can('catalogos.proveedores.editar')
                                                <a class="btn btn-sm btn-primary" href="{{ route('catalogos.proveedores.editar', $proveedor->id) }}" aria-label="Editar {{ $proveedor->nombre }}">Editar</a>
                                            @endcan
                                            @can('catalogos.proveedores.eliminar')
                                                <x-dialogo :id="'borrar-'.$proveedor->id" metodo="DELETE" boton="Eliminar" confirmar="Eliminar" clase="btn btn-sm btn-secondary"
                                                    :etiqueta="'Eliminar '.$proveedor->nombre" :titulo="'¿Eliminar '.$proveedor->nombre.'?'" texto="Deja de aparecer en el catálogo. El historial se conserva."
                                                    :accion="route('catalogos.proveedores.eliminar', $proveedor->id)" />
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4">No hay proveedores.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $proveedores->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
