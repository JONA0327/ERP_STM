<x-layouts.dashboard seccion="proveedores">
    @include('inventario.productos.estilos')
    <div class="container-fluid">
        <div class="ficha">
            <x-auth.errors />
            <h2 class="h4 mb-3">{{ $proveedor->exists ? "Editar $proveedor->nombre" : 'Nuevo proveedor' }}</h2>
            <form method="POST" action="{{ $proveedor->exists ? route('catalogos.proveedores.actualizar', $proveedor->id) : route('catalogos.proveedores.guardar') }}"
                onsubmit="if (this.enviado) return false; this.enviado = true;">
                @csrf
                @if ($proveedor->exists)
                    @method('PUT')
                @else
                    <input type="hidden" name="envio" value="{{ old('envio', \Illuminate\Support\Str::uuid()) }}">
                @endif
                <div class="card">
                    <div class="card-body">
                        <div class="fila fila-3">
                            <div class="form-group campo-descripcion">
                                <label for="nombre">Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                                <input class="form-control" id="nombre" name="nombre" value="{{ old('nombre', $proveedor->nombre) }}" maxlength="200" required autocomplete="off">
                            </div>
                            <div class="form-group">
                                <label for="moneda_base">Moneda base <span class="text-danger" aria-hidden="true">*</span></label>
                                <select class="form-control" id="moneda_base" name="moneda_base" required>
                                    <option value="">Elige una</option>
                                    @foreach (\App\Models\Producto::MONEDAS as $opcion)
                                        <option @selected(old('moneda_base', $proveedor->moneda_base) === $opcion)>{{ $opcion }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="acciones">
                    <a class="btn btn-light border" href="{{ route('catalogos.proveedores') }}">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.dashboard>
