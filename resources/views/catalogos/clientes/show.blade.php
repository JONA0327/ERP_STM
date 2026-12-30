<x-layouts.dashboard seccion="clientes">
    @include('inventario.productos.estilos')
    <div class="container-fluid">
        <div class="ficha">
            @if (session('estado'))
                <div class="alert alert-success" role="status">{{ session('estado') }}</div>
            @endif
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: .75rem">
                <h2 class="h4 mb-0">{{ $cliente->alias }}</h2>
                <div class="d-flex flex-wrap" style="gap: .5rem">
                    <a class="btn btn-light border" href="{{ route('catalogos.clientes') }}">Volver a la lista</a>
                    @can('catalogos.clientes.editar')
                        <a class="btn btn-primary" href="{{ route('catalogos.clientes.editar', $cliente->id) }}">Editar</a>
                    @endcan
                </div>
            </div>
            @foreach (\App\Models\Cliente::SECCIONES as $titulo => $campos)
                <div class="card">
                    <div class="card-body">
                        <h3 class="h6 mb-3">{{ $titulo }}</h3>
                        <dl class="fila fila-4">
                            @foreach ($campos as $campo => $etiqueta)
                                <div class="form-group {{ $campo === 'nombre' ? 'campo-descripcion' : '' }}">
                                    <dt>{{ str_replace(' (opcional)', '', $etiqueta) }}</dt>
                                    <dd>{{ match ($campo) {
                                        'agente_id' => $cliente->agente?->name.($cliente->agenteDisponible() ? '' : ' (no disponible)'),
                                        'regimen_fiscal' => $cliente->regimen_fiscal.' · '.(\App\Models\Cliente::REGIMENES[$cliente->regimen_fiscal] ?? ''),
                                        'uso_cfdi' => $cliente->uso_cfdi.' · '.(\App\Models\Cliente::USOS_CFDI[$cliente->uso_cfdi] ?? ''),
                                        default => $cliente->$campo ?: '—',
                                    } }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>
