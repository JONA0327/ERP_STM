<x-layouts.dashboard seccion="auditoria">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0" id="titulo-auditoria">Cambios registrados</h2></div>
            <div class="card-body">
                @if ($eventos === null)
                    <p>No tienes permiso para consultar la auditoría.</p>
                @else
                    <div class="table-responsive" role="region" aria-labelledby="titulo-auditoria" tabindex="0">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Fecha (UTC)</th><th scope="col">Responsable</th><th scope="col">Acción</th><th scope="col">Registro</th><th scope="col">Cambios</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($eventos as $evento)
                                    <tr>
                                        <td class="text-nowrap">{{ $evento->created_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $evento->actor?->name ?? 'Consola' }}</td>
                                        <td>{{ $evento->accion }}</td>
                                        <td>{{ $evento->sujeto_tipo }} #{{ $evento->sujeto_id }}</td>
                                        <td>
                                            @if ($evento->motivo)
                                                <p class="mb-1">Motivo: {{ $evento->motivo }}</p>
                                            @endif
                                            <details>
                                                <summary>Ver</summary>
                                                @foreach (['Antes' => $evento->antes, 'Después' => $evento->despues] as $titulo => $valores)
                                                    @if ($valores !== null)
                                                        <strong>{{ $titulo }}</strong>
                                                        <ul>
                                                            @foreach (auth()->user()->can('inventario.costos.consultar') ? $valores : array_diff_key($valores, array_flip([...\App\Models\Producto::CAMPOS_COSTO, 'importe_centavos'])) as $campo => $valor)
                                                                <li>{{ $campo }}: {{ is_string($valor) ? $valor : json_encode($valor, JSON_UNESCAPED_UNICODE) }}</li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                @endforeach
                                            </details>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5">Todavía no hay cambios registrados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $eventos->links() }}
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
