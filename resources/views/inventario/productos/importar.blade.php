@php
    $totales = $filas ? array_count_values(array_column($filas, 'accion')) : [];
    $errores = array_filter($filas ?? [], fn ($fila) => $fila['accion'] === 'error');
    $cambios = array_filter($filas ?? [], fn ($fila) => in_array($fila['accion'], ['crear', 'actualizar'], true));
@endphp
<x-layouts.dashboard seccion="productos">
    <div class="container-fluid">
        <x-auth.errors />

        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">Importar productos</h2></div>
            <div class="card-body">
                <p id="ayuda-archivo">Usa la plantilla de 26 columnas, en formato .xlsx y de hasta 2 MB. El número de parte decide: si es nuevo se crea y si ya existe se actualiza. Las celdas vacías no borran datos. Si un número de parte empieza con cero, da formato de texto a su columna.</p>
                @cannot('inventario.costos.editar')
                    <p>No tienes permiso de costos: esas tres columnas se ignorarán.</p>
                @endcannot
                <form method="POST" action="{{ route('inventario.productos.importar.subir') }}" enctype="multipart/form-data" onsubmit="if (this.enviado) return false; this.enviado = true;">
                    @csrf
                    <div class="form-group">
                        <label for="archivo">Archivo de Excel</label>
                        <input type="file" class="form-control-file" id="archivo" name="archivo" accept=".xlsx" required aria-describedby="ayuda-archivo">
                    </div>
                    <button type="submit" class="btn btn-secondary">Revisar archivo</button>
                    <a class="btn btn-link" href="{{ route('inventario.productos') }}">Volver a la lista</a>
                </form>
            </div>
        </div>

        @if ($filas !== null)
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0" id="titulo-previa">Revisión del archivo</h2></div>
                <div class="card-body">
                    <p role="status">{{ $totales['crear'] ?? 0 }} nuevos, {{ $totales['actualizar'] ?? 0 }} por actualizar, {{ $totales['igual'] ?? 0 }} sin cambios, {{ $totales['error'] ?? 0 }} con error. Todavía no se ha guardado nada.</p>

                    @if ($cambios)
                        <form method="POST" action="{{ route('inventario.productos.importar.confirmar') }}" id="confirmar-importacion">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <button type="submit" class="btn btn-primary mb-3">Guardar {{ count($cambios) }} {{ count($cambios) === 1 ? 'producto' : 'productos' }}</button>
                        </form>
                        <x-dialogo id="dialogo-importar" form="confirmar-importacion" :peligro="false" titulo="¿Guardar la importación?" confirmar="Guardar"
                            :texto="($totales['crear'] ?? 0).' nuevos y '.($totales['actualizar'] ?? 0).' actualizados.'.($errores ? ' Las filas con error no se guardan.' : '')" />
                    @endif

                    @foreach (['Filas con error' => $errores, 'Cambios' => $cambios] as $titulo => $lista)
                        @if ($lista)
                            <h3 class="h6" id="previa-{{ $loop->index }}">{{ $titulo }}{{ count($lista) > 200 ? ' (primeras 200 de '.count($lista).')' : '' }}</h3>
                            <div class="table-responsive mb-3" role="region" aria-labelledby="previa-{{ $loop->index }}" tabindex="0">
                                <table class="table table-sm">
                                    <thead>
                                        <tr><th scope="col">Fila</th><th scope="col">No. Parte</th><th scope="col">Qué pasará</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach (array_slice($lista, 0, 200, true) as $numero => $fila)
                                            <tr>
                                                <th scope="row">{{ $numero }}</th>
                                                <td>{{ $fila['no_parte'] }}</td>
                                                <td class="text-break">
                                                    @if ($fila['accion'] === 'error')
                                                        {{ implode(' ', $fila['errores']) }}
                                                    @elseif ($fila['accion'] === 'crear')
                                                        Se creará
                                                    @else
                                                        Cambia: {{ implode(', ', array_map(fn ($campo) => \App\Models\Producto::ETIQUETAS[$campo], array_keys($fila['producto']->getDirty()))) }}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-layouts.dashboard>
