@php
    $secciones = \App\Models\Producto::SECCIONES;
    if (auth()->user()->cannot('inventario.costos.consultar')) {
        unset($secciones['Costo de compra']);
    }
@endphp
<x-layouts.dashboard seccion="productos">
    @include('inventario.productos.estilos')
    <style>.ficha .btn-light { color: #212529; }</style>
    <div class="container-fluid">
        <div class="ficha">
            @if (session('estado'))
                <div class="alert alert-success" role="status">{{ session('estado') }}</div>
            @endif

            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: .75rem">
                <div class="d-flex align-items-center" style="gap: .75rem">
                    <h2 class="h4 mb-0">{{ $producto->no_parte }}</h2>
                    <span class="badge badge-{{ $producto->activo ? 'success' : 'secondary' }}">{{ $producto->activo ? 'Activo' : 'Desactivado' }}</span>
                </div>
                <div class="d-flex flex-wrap align-items-center" style="gap: .5rem">
                    <a class="btn btn-light border" href="{{ route('inventario.productos') }}">Volver a la lista</a>
                    @can('inventario.productos.desactivar')
                        <x-dialogo id="estado-producto" metodo="PATCH" clase="btn btn-secondary" :accion="route('inventario.productos.estado', [$producto, 'activo' => $producto->activo ? 0 : 1])"
                            :boton="$producto->activo ? 'Desactivar' : 'Reactivar'"
                            :titulo="($producto->activo ? '¿Desactivar ' : '¿Reactivar ').$producto->no_parte.'?'"
                            :confirmar="$producto->activo ? 'Desactivar' : 'Reactivar'" :peligro="$producto->activo"
                            :texto="$producto->activo ? 'Deja de estar disponible, pero no se borra y puede reactivarse.' : 'Volverá a estar disponible.'" />
                    @endcan
                    @can('inventario.productos.editar')
                        <a class="btn btn-primary" href="{{ route('inventario.productos.editar', $producto) }}">Editar</a>
                    @endcan
                </div>
            </div>

            @foreach ($secciones as $titulo => [, $filas])
                <div class="card">
                    <div class="card-body">
                        <h3 class="h6 font-weight-bold mb-4">{{ $titulo }}</h3>
                        @foreach ($filas as [$columnas, $lista])
                            <dl class="fila fila-{{ $columnas }} mb-0">
                                @foreach ($lista as $campo)
                                    <div class="form-group campo-{{ $campo }}">
                                        <dt>{{ \App\Models\Producto::ETIQUETAS[$campo] }}</dt>
                                        <dd>
                                            @if (is_bool($producto->$campo))
                                                {{ $producto->$campo ? 'Sí' : 'No' }}
                                            @else
                                                {{ $producto->$campo ?? '—' }}
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>
