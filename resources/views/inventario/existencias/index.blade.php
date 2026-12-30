@php
    $costos = auth()->user()->can('inventario.costos.consultar');
    $pesos = fn ($centavos) => $centavos === null ? '—' : number_format(intdiv((int) $centavos, 100)).'.'.str_pad((string) ((int) $centavos % 100), 2, '0', STR_PAD_LEFT);
    // SQLite suma en coma flotante: se redondea a los 4 decimales de la columna.
    $cantidad = fn ($valor) => (string) round((float) $valor, 4);
    $fecha = fn (?string $valor) => $valor ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y') : null;
@endphp
<x-layouts.dashboard seccion="existencias">
    <style>
        .existencias .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 0 1.25rem; align-items: end; }
        .existencias .form-control { border-radius: .75rem; }
        .existencias .card-body p { margin-bottom: 1.25rem; }
        .existencias .renglones tbody th a { white-space: nowrap; }
        .existencias .renglones td, .existencias .renglones th { vertical-align: middle; }
        .existencias .renglones .numero { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .existencias .renglones .lote { min-width: 11rem; max-width: 14rem; overflow-wrap: anywhere; }
        .existencias .renglones form input { width: 10.5rem; }
        .existencias .renglones form .btn { padding: .35rem .9rem; align-self: center; }
    </style>
    <div class="container-fluid existencias">
        <x-auth.errors />
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        @can('inventario.apertura.consultar')
            <div class="d-flex flex-wrap justify-content-end align-items-center mb-3" style="gap: 1rem;">
                @if (in_array($ultima?->estado, ['borrador', 'aprobado'], true))
                    <span>Hay un archivo cargado que todavía no se ha sumado.</span>
                    <a class="btn btn-primary" href="{{ route('inventario.existencias.carga') }}">Revisar y aplicar</a>
                @elseif ($ultima?->estado === 'aplicado')
                    <a class="btn btn-light border" href="{{ route('inventario.existencias.carga') }}">Inventario inicial</a>
                @elsecan('inventario.apertura.cargar')
                    <a class="btn btn-primary" href="{{ route('inventario.existencias.carga') }}">Cargar Excel</a>
                @else
                    <a class="btn btn-light border" href="{{ route('inventario.existencias.carga') }}">Inventario inicial</a>
                @endif
            </div>
        @endcan

        @if ($filas === null)
            <div class="card"><div class="card-body">No tienes permiso para consultar las existencias.</div></div>
        @else
        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0" id="titulo-consulta">{{ $producto ? "Partidas de $producto->no_parte" : 'Existencias por producto' }}</h2></div>
            <div class="card-body">
                @if ($producto)
                    <p>{{ $producto->descripcion }} · <a href="{{ route('inventario.existencias', array_filter($filtros, 'strlen')) }}">Volver a todos los productos</a></p>
                @endif
                @if ($sinSumar)
                    <div class="alert alert-warning">{{ $sinSumar === 1 ? '1 renglón del inventario inicial todavía no está sumado' : "$sinSumar renglones del inventario inicial todavía no están sumados" }} aquí. <a class="alert-link" href="{{ route('inventario.existencias.carga') }}">Ver el inventario inicial</a></div>
                @endif

                <form method="GET" action="{{ route('inventario.existencias') }}" class="filtros">
                    @if ($producto)<input type="hidden" name="producto" value="{{ $producto->id }}">@endif
                    <div class="form-group">
                        <label for="q">No. Parte o descripción</label>
                        <input type="search" class="form-control" id="q" name="q" value="{{ $filtros['q'] }}">
                    </div>
                    <div class="form-group">
                        <label for="origen">Origen</label>
                        <select class="form-control" id="origen" name="origen">
                            <option value="">Todos</option>
                            @foreach ($origenes as $clave => $nombre)
                                <option value="{{ $clave }}" @selected($filtros['origen'] === $clave)>{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="pendientes">Datos</label>
                        <select class="form-control" id="pendientes" name="pendientes">
                            <option value="">Todos</option>
                            <option value="1" @selected($filtros['pendientes'])>Con datos pendientes</option>
                        </select>
                    </div>
                    <div class="form-group"><button type="submit" class="btn btn-primary">Filtrar</button></div>
                </form>

                <p>
                    <strong>{{ $cantidad($total->piezas) }}</strong> piezas
                    @if ($costos) · <strong>{{ $pesos($total->centavos) }}</strong> MXN @if ((int) $total->provisional) (de ellos {{ $pesos($total->provisional) }} provisionales) @endif @if ((float) $total->sin_costo) ({{ $cantidad($total->sin_costo) }} piezas sin costo, no sumadas) @endif @endif
                </p>

                <div class="table-responsive" role="region" aria-labelledby="titulo-consulta" tabindex="0">
                    <table class="table table-sm renglones">
                        @if ($producto)
                            <thead>
                                <tr>
                                    <th scope="col">Lote</th><th scope="col">Origen</th><th scope="col">Pedimento</th><th scope="col">Fecha de embarque</th><th scope="col">Fecha de aduana</th><th scope="col">Factura</th>@if ($verApertura)<th scope="col">Carga</th>@endif<th scope="col" class="numero">Cantidad</th>
                                    @if ($costos)<th scope="col" class="numero">Unitario MXN</th><th scope="col" class="numero">Importe MXN</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    @php
                                        // La misma condición del filtro «con datos pendientes».
                                        $faltan = array_keys(array_filter([
                                            'fecha de embarque' => ! $fila->fecha_embarque,
                                            'fecha de aduana' => $producto->usa_pedimento && ! $fila->fecha_aduana,
                                            'pedimento' => $producto->usa_pedimento && ! $fila->pedimento,
                                            'lote' => $producto->usa_lote && preg_match('/^INI-\d{8}-\d{5}/', (string) $fila->lote),
                                            'costo' => $costos && ! (float) $fila->costo_unitario_mxn,
                                        ]));
                                    @endphp
                                    <tr>
                                        <th scope="row" class="lote">{{ $fila->lote }} @if ($fila->reservada)<span class="badge badge-warning">Reservada</span>@endif
                                            @if ($faltan)<div class="small text-muted font-weight-normal">Falta: {{ implode(', ', $faltan) }}</div>@endif
                                        </th>
                                        <td>{{ $origenes[$fila->origen] ?? $fila->origen }}</td>
                                        <td>{{ $fila->pedimento ?? '—' }}</td>
                                        <td>
                                            @if ($fila->fecha_embarque)
                                                {{ $fecha($fila->fecha_embarque) }}
                                            @elsecan('inventario.existencias.completar_fecha')
                                                <form method="POST" action="{{ route('inventario.existencias.embarque', $fila->id) }}" class="d-flex" style="gap: .5rem;">
                                                    @csrf
                                                    <input type="date" class="form-control form-control-sm" name="fecha_embarque" required max="{{ now(config('app.zona_negocio'))->toDateString() }}" aria-label="Fecha de embarque del lote {{ $fila->lote }}">
                                                    <button type="submit" class="btn btn-sm btn-light border">Guardar</button>
                                                </form>
                                            @else
                                                —
                                            @endcan
                                        </td>
                                        <td>{{ $fecha($fila->fecha_aduana) ?? $fila->anio_aduana ?? '—' }}</td>
                                        <td>{{ $fila->factura_folio ?? '—' }} @if ($fila->fecha_factura)<div class="text-muted small">{{ $fecha($fila->fecha_factura) }}</div>@endif</td>
                                        @if ($verApertura)
                                            <td>@if ($fila->fecha_corte)Corte {{ $fecha($fila->fecha_corte) }}<div class="text-muted small">{{ $fila->archivo_nombre }}, fila {{ $fila->fila }}</div>@else — @endif</td>
                                        @endif
                                        <td class="numero">{{ $cantidad($fila->cantidad_disponible) }}</td>
                                        @if ($costos)
                                            <td class="numero">{{ $fila->costo_unitario_mxn === null ? '—' : number_format((float) $fila->costo_unitario_mxn, 2) }}</td>
                                            <td class="numero">{{ $pesos($fila->importe_disponible_centavos) }} @if ($fila->costo_origen === 'provisional')<div class="small text-muted">Provisional</div>@endif</td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="10">No hay existencias con estos filtros.</td></tr>
                                @endforelse
                            </tbody>
                        @else
                            <thead>
                                <tr>
                                    <th scope="col">No. Parte</th><th scope="col">Descripción</th><th scope="col">Categoría</th><th scope="col" class="numero">Partidas</th><th scope="col" class="numero">Cantidad</th><th scope="col" class="numero">Reservada</th>
                                    @if ($costos)<th scope="col" class="numero">Importe MXN</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    <tr>
                                        <th scope="row"><a href="{{ route('inventario.existencias', ['producto' => $fila->id] + array_filter($filtros, 'strlen')) }}">{{ $fila->no_parte }}</a></th>
                                        <td>{{ $fila->descripcion }}</td>
                                        <td>{{ $fila->categoria }}</td>
                                        <td class="numero">{{ $fila->partidas }}</td>
                                        <td class="numero">{{ $cantidad($fila->piezas) }}</td>
                                        <td class="numero">{{ $cantidad($fila->reservadas) }}</td>
                                        @if ($costos)<td class="numero">{{ $pesos($fila->centavos) }}</td>@endif
                                    </tr>
                                @empty
                                    <tr><td colspan="7">No hay existencias con estos filtros.</td></tr>
                                @endforelse
                            </tbody>
                        @endif
                    </table>
                </div>
                {{ $filas->links() }}
            </div>
        </div>
        @endif
    </div>
</x-layouts.dashboard>
