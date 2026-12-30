@php
    $campos = \App\Models\Producto::ETIQUETAS;
    $secciones = \App\Models\Producto::SECCIONES;
    if (auth()->user()->cannot('inventario.costos.editar')) {
        unset($secciones['Costo de compra']);
    }
    $fijas = $producto->trazabilidadFija();
@endphp
<x-layouts.dashboard seccion="productos">
    @include('inventario.productos.estilos')
    <div class="container-fluid">
        <div class="ficha">
            <x-auth.errors />

            <h2 class="h4 mb-3">{{ $producto->exists ? "Editar $producto->no_parte" : 'Nuevo producto' }}</h2>

            <form method="POST" action="{{ $producto->exists ? route('inventario.productos.actualizar', $producto) : route('inventario.productos.guardar') }}"
                onsubmit="if (this.enviado) return false; this.enviado = true;">
                @csrf
                @if ($producto->exists)
                    @method('PUT')
                    <input type="hidden" name="version" value="{{ old('version', $producto->version) }}">
                @endif

                @foreach ($secciones as $titulo => [$ayuda, $filas])
                    <div class="card">
                        <div class="card-body">
                            <fieldset>
                                <legend>{{ $titulo }}</legend>
                                <p class="ayuda">{{ $ayuda }}</p>
                                @foreach ($filas as [$columnas, $lista])
                                    <div class="fila fila-{{ $columnas }}">
                                        @foreach ($lista as $campo)
                                            @php
                                                $valor = old($campo, $producto->$campo);
                                                $valor = is_scalar($valor) ? (string) $valor : '';
                                                $obligatorio = in_array($campo, ['categoria', 'no_parte', 'descripcion'], true);
                                                $casilla = in_array($campo, ['usa_lote', 'usa_pedimento'], true);
                                            @endphp
                                            <div class="form-group campo-{{ $campo }}{{ $casilla ? ' casilla' : '' }}">
                                                @if ($casilla && $fijas)
                                                    {{-- Deshabilitada y sin name: no se envía y se conserva lo guardado. --}}
                                                    <label for="{{ $campo }}">
                                                        <input type="checkbox" id="{{ $campo }}" @checked($producto->$campo) disabled aria-describedby="aviso-trazabilidad">
                                                        {{ $campos[$campo] }}
                                                    </label>
                                                @elseif ($casilla)
                                                    <input type="hidden" name="{{ $campo }}" value="0">
                                                    <label for="{{ $campo }}">
                                                        <input type="checkbox" id="{{ $campo }}" name="{{ $campo }}" value="1" @checked($valor === '1')>
                                                        {{ $campos[$campo] }}
                                                    </label>
                                                @else
                                                    <label for="{{ $campo }}">{{ $campos[$campo] }}@if ($obligatorio) <span class="text-danger" aria-hidden="true">*</span>@endif</label>
                                                    @if (in_array($campo, ['categoria', 'moneda_costo', 'moneda_precio'], true))
                                                        <select class="form-control" id="{{ $campo }}" name="{{ $campo }}" @required($obligatorio)>
                                                            <option value="">{{ $obligatorio ? 'Elige una' : 'Sin dato' }}</option>
                                                            @foreach ($campo === 'categoria' ? \App\Models\Producto::CATEGORIAS : \App\Models\Producto::MONEDAS as $opcion)
                                                                <option @selected($valor === $opcion)>{{ $opcion }}</option>
                                                            @endforeach
                                                        </select>
                                                    @else
                                                        <input class="form-control" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor }}" autocomplete="off" @required($obligatorio)
                                                            maxlength="{{ str_starts_with($campo, 'info_') ? 500 : ($campo === 'no_parte' ? 100 : ($campo === 'clave_prod_sat' ? 8 : ($campo === 'clave_unidad_sat' ? 3 : 255))) }}"
                                                            @if (in_array($campo, ['costo_compra', 'costo_compra_mxn', 'precio_lista'], true)) inputmode="decimal" pattern="\d{1,10}(\.\d{1,4})?" title="Número sin comas, hasta 4 decimales" @endif
                                                            @if (isset($sugerencias[$campo])) list="lista-{{ $campo }}" @endif>
                                                        @isset($sugerencias[$campo])
                                                            <datalist id="lista-{{ $campo }}">
                                                                @foreach ($sugerencias[$campo] as $opcion)
                                                                    <option value="{{ $opcion }}"></option>
                                                                @endforeach
                                                            </datalist>
                                                        @endisset
                                                    @endif
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                                @if ($fijas && $titulo === 'Datos fiscales y control')
                                    <p class="ayuda" id="aviso-trazabilidad">Usa Lote y Usa Pedimento. {{ \App\Models\Producto::AVISO_TRAZABILIDAD }}</p>
                                @endif
                            </fieldset>
                        </div>
                    </div>
                @endforeach

                <div class="acciones">
                    <span class="d-none d-sm-inline mr-auto align-self-center text-muted small"><span class="text-danger" aria-hidden="true">*</span> Obligatorio</span>
                    <a class="btn btn-light border" href="{{ $producto->exists ? route('inventario.productos.mostrar', $producto) : route('inventario.productos') }}">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.dashboard>
