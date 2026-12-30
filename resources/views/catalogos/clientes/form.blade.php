@php $listas = ['moneda_base' => array_combine(\App\Models\Producto::MONEDAS, \App\Models\Producto::MONEDAS), 'agente_id' => $agentes->all(),
    'regimen_fiscal' => \App\Models\Cliente::REGIMENES, 'uso_cfdi' => \App\Models\Cliente::USOS_CFDI];
    $largos = ['alias' => 100, 'nombre' => 254, 'rfc' => 15, 'codigo_postal' => 5, 'numero_exterior' => 30, 'numero_interior' => 30, 'estado' => 100, 'pais' => 100];
    $opcionales = ['numero_interior', 'localidad'];
@endphp
<x-layouts.dashboard seccion="clientes">
    @include('inventario.productos.estilos')
    <div class="container-fluid">
        <div class="ficha">
            <x-auth.errors />
            <h2 class="h4 mb-3">{{ $cliente->exists ? "Editar $cliente->alias" : 'Nuevo cliente' }}</h2>
            @if ($agentes->isEmpty())
                <div class="alert alert-warning">No puedes asignar ningún vendedor. Hace falta un usuario con el rol Vendedor o el permiso para reasignar.</div>
            @endif
            <form method="POST" action="{{ $cliente->exists ? route('catalogos.clientes.actualizar', $cliente->id) : route('catalogos.clientes.guardar') }}"
                onsubmit="if (this.enviado) return false; this.enviado = true;">
                @csrf
                @if ($cliente->exists)
                    @method('PUT')
                    {{-- Se conserva la versión leída: tras un choque hay que volver a abrir el cliente. --}}
                    <input type="hidden" name="version" value="{{ old('version', $cliente->version) }}">
                @else
                    <input type="hidden" name="envio" value="{{ old('envio', \Illuminate\Support\Str::uuid()) }}">
                @endif
                @foreach (\App\Models\Cliente::SECCIONES as $titulo => $campos)
                    <div class="card">
                        <div class="card-body">
                            <fieldset>
                                <legend>{{ $titulo }}</legend>
                                <div class="fila fila-4">
                                    @foreach ($campos as $campo => $etiqueta)
                                        @php $valor = old($campo, $cliente->$campo ?? ($campo === 'pais' ? 'México' : '')); $valor = is_scalar($valor) ? (string) $valor : ''; @endphp
                                        <div class="form-group {{ $campo === 'nombre' ? 'campo-descripcion' : '' }}">
                                            <label for="{{ $campo }}">{{ $etiqueta }} @unless (in_array($campo, $opcionales, true))<span class="text-danger" aria-hidden="true">*</span>@endunless</label>
                                            @if (isset($listas[$campo]))
                                                <select class="form-control" id="{{ $campo }}" name="{{ $campo }}" required>
                                                    <option value="">Elige una opción</option>
                                                    @foreach ($listas[$campo] as $clave => $texto)
                                                        <option value="{{ $clave }}" @selected($valor === (string) $clave)>{{ in_array($campo, ['regimen_fiscal', 'uso_cfdi'], true) ? "$clave · $texto" : $texto }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input class="form-control" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor }}" maxlength="{{ $largos[$campo] ?? 150 }}" autocomplete="off"
                                                    @required(! in_array($campo, $opcionales, true)) @if ($campo === 'codigo_postal') inputmode="numeric" pattern="\d{5}" title="5 dígitos" @endif>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        </div>
                    </div>
                @endforeach
                <div class="acciones">
                    <span class="d-none d-sm-inline mr-auto align-self-center text-muted small"><span class="text-danger" aria-hidden="true">*</span> Obligatorio</span>
                    <a class="btn btn-light border" href="{{ route('catalogos.clientes') }}">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.dashboard>
