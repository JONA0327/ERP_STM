<x-layouts.dashboard seccion="productos">
    <style>
        .acciones-fila .btn { padding: .35rem .75rem; min-width: 0; font-size: .75rem; }
        .acciones-fila .btn-light { color: #212529; }
        @media (min-width: 992px) {
            .acciones-fila { position: sticky; right: 0; background: #fff; }
        }
    </style>
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h2 class="h5 mb-0" id="titulo-productos">Productos</h2>
                <div>
                    @can('inventario.productos.importar')
                        <a class="btn btn-secondary" href="{{ route('inventario.productos.importar') }}">Importar</a>
                    @endcan
                    @can('inventario.productos.crear')
                        <a class="btn btn-primary" href="{{ route('inventario.productos.crear') }}">Nuevo producto</a>
                    @endcan
                </div>
            </div>
            <div class="card-body">
                @if ($productos === null)
                    <p>No tienes permiso para consultar la lista de productos.</p>
                @else
                    <search>
                        <form method="GET" class="form-row align-items-end mb-3">
                            <div class="col-md-4 form-group">
                                <label for="q">No. Parte o descripción</label>
                                <input type="search" class="form-control" id="q" name="q" value="{{ $q }}" autocomplete="off" spellcheck="false">
                            </div>
                            @foreach ([
                                'categoria' => ['Categoria', array_combine(\App\Models\Producto::CATEGORIAS, \App\Models\Producto::CATEGORIAS)],
                                'familia' => ['Familia', array_combine($familias, $familias)],
                                'estado' => ['Estado', ['activo' => 'Activos', 'inactivo' => 'Desactivados']],
                            ] as $nombre => [$etiqueta, $opciones])
                                <div class="col-md-2 form-group">
                                    <label for="{{ $nombre }}">{{ $etiqueta }}</label>
                                    <select class="form-control" id="{{ $nombre }}" name="{{ $nombre }}">
                                        <option value="">Todos</option>
                                        @foreach ($opciones as $valor => $texto)
                                            <option value="{{ $valor }}" @selected($$nombre === (string) $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                            <div class="col-md-2 form-group"><button type="submit" class="btn btn-secondary">Buscar</button></div>
                        </form>
                    </search>

                    <p role="status">{{ $productos->total() }} {{ $productos->total() === 1 ? 'producto' : 'productos' }}</p>
                    <div class="table-responsive" role="region" aria-labelledby="titulo-productos" tabindex="0">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">No. Parte</th><th scope="col">Descripción</th><th scope="col">Categoría</th><th scope="col">Familia</th><th scope="col" class="text-right">Precio de lista</th><th scope="col">Estado</th><th scope="col" class="text-right acciones-fila">Acciones</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($productos as $producto)
                                    <tr>
                                        <th scope="row" class="text-nowrap"><a href="{{ route('inventario.productos.mostrar', $producto) }}">{{ $producto->no_parte }}</a></th>
                                        <td style="min-width: 14rem">{{ $producto->descripcion }}</td>
                                        <td>{{ $producto->categoria }}</td>
                                        <td>{{ $producto->familia }}</td>
                                        <td class="text-right text-nowrap">{{ $producto->precio_lista === null ? '—' : "$producto->precio_lista $producto->moneda_precio" }}</td>
                                        <td><span class="badge badge-{{ $producto->activo ? 'success' : 'secondary' }}">{{ $producto->activo ? 'Activo' : 'Desactivado' }}</span></td>
                                        <td class="text-right text-nowrap acciones-fila">
                                            <a class="btn btn-sm btn-light border" href="{{ route('inventario.productos.mostrar', $producto) }}" aria-label="Ver {{ $producto->no_parte }}">Ver</a>
                                            @can('inventario.productos.editar')
                                                <a class="btn btn-sm btn-primary" href="{{ route('inventario.productos.editar', $producto) }}" aria-label="Editar {{ $producto->no_parte }}">Editar</a>
                                            @endcan
                                            @can('inventario.productos.desactivar')
                                                <x-dialogo :id="'estado-'.$producto->id" metodo="PATCH" :accion="route('inventario.productos.estado', [$producto, 'activo' => $producto->activo ? 0 : 1])"
                                                    :boton="$producto->activo ? 'Desactivar' : 'Reactivar'" clase="btn btn-sm btn-secondary"
                                                    :etiqueta="($producto->activo ? 'Desactivar ' : 'Reactivar ').$producto->no_parte"
                                                    :titulo="($producto->activo ? '¿Desactivar ' : '¿Reactivar ').$producto->no_parte.'?'"
                                                    :confirmar="$producto->activo ? 'Desactivar' : 'Reactivar'" :peligro="$producto->activo"
                                                    :texto="$producto->activo ? 'Deja de estar disponible, pero no se borra y puede reactivarse.' : 'Volverá a estar disponible.'" />
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7">No hay productos que coincidan.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $productos->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
