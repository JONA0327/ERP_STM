<x-layouts.dashboard seccion="proveedores">
    @include('inventario.productos.estilos')
    <div class="container-fluid">
        <div class="ficha">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: .75rem">
                <h2 class="h4 mb-0">{{ $proveedor->nombre }}</h2>
                <div class="d-flex flex-wrap" style="gap: .5rem">
                    <a class="btn btn-light border" href="{{ route('catalogos.proveedores') }}">Volver a la lista</a>
                    @can('catalogos.proveedores.editar')
                        <a class="btn btn-primary" href="{{ route('catalogos.proveedores.editar', $proveedor->id) }}">Editar</a>
                    @endcan
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <dl class="fila fila-3">
                        <div class="form-group"><dt>ID</dt><dd>{{ $proveedor->id }}</dd></div>
                        <div class="form-group"><dt>Nombre</dt><dd>{{ $proveedor->nombre }}</dd></div>
                        <div class="form-group"><dt>Moneda base</dt><dd>{{ $proveedor->moneda_base }}</dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
