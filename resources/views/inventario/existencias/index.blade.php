@php
    $costos = auth()->user()->can('inventario.costos.consultar');
    $estados = ['error' => ['Error', 'danger'], 'espera' => ['Advertencia: en espera', 'warning'], 'pendiente' => ['Con datos pendientes', 'info'], 'lista' => ['Listo', 'success']];
    $pesos = fn (int $centavos) => number_format(intdiv($centavos, 100)).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
@endphp
<x-layouts.dashboard seccion="existencias">
    <style>
        .existencias .cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 1rem; margin: 1.25rem 0 1.5rem; }
        .existencias .card-body p { margin-bottom: 1.25rem; }
        .existencias .cifras div { border: 1px solid #e9ecef; border-radius: .75rem; padding: .75rem 1rem; }
        .existencias .cifras dt { font-weight: 400; color: #6c757d; }
        .existencias .cifras dd { margin: 0; font-size: 1.35rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .existencias .campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 0 1.25rem; }
        .existencias .form-control { border-radius: .75rem; }
    </style>
    <div class="container-fluid existencias">
        <x-auth.errors />
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        @can('inventario.apertura.cargar')
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0">Inventario inicial</h2></div>
                <div class="card-body">
                    <p id="ayuda-archivo">Descarga la plantilla con tus productos, escribe lo contado (un renglón por lote) y súbela en .xlsx de hasta 2 MB. Se guarda como borrador: no suma existencias. Volver a subir reemplaza el borrador.</p>
                    @can('inventario.productos.consultar')
                        <p><a class="btn btn-secondary" href="{{ route('inventario.existencias.plantilla') }}">Descargar plantilla</a></p>
                    @endcan
                    <form method="POST" action="{{ route('inventario.existencias.cargar') }}" enctype="multipart/form-data" onsubmit="if (this.enviado) return false; this.enviado = true;">
                        @csrf
                        <div class="campos">
                            <div class="form-group">
                                <label for="archivo">Archivo de Excel</label>
                                <input type="file" class="form-control-file" id="archivo" name="archivo" accept=".xlsx" required aria-describedby="ayuda-archivo">
                            </div>
                            <div class="form-group">
                                <label for="fecha_conteo">Fecha del conteo</label>
                                <input type="date" class="form-control" id="fecha_conteo" name="fecha_conteo" max="{{ now(config('app.zona_negocio'))->toDateString() }}" value="{{ old('fecha_conteo', $apertura?->fecha_conteo->toDateString()) }}" required>
                            </div>
                            <div class="form-group">
                                <label for="fecha_corte">Fecha de corte</label>
                                <input type="date" class="form-control" id="fecha_corte" name="fecha_corte" max="{{ now(config('app.zona_negocio'))->toDateString() }}" value="{{ old('fecha_corte', $apertura?->fecha_corte->toDateString()) }}" required aria-describedby="ayuda-corte">
                                <small class="form-text text-muted" id="ayuda-corte">El saldo incluye todo hasta el cierre de ese día.</small>
                            </div>
                            <div class="form-group">
                                <label for="observaciones">Observaciones (opcional)</label>
                                <input type="text" class="form-control" id="observaciones" name="observaciones" maxlength="500" value="{{ old('observaciones', $apertura?->observaciones) }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">{{ $apertura ? 'Reemplazar borrador' : 'Cargar y simular' }}</button>
                    </form>
                </div>
            </div>
        @endcan

        @if ($apertura)
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0" id="titulo-simulacion">Simulación del borrador</h2></div>
                <div class="card-body">
                    <p>{{ $apertura->archivo_nombre }} · conteo {{ $apertura->fecha_conteo->format('d/m/Y') }} · corte {{ $apertura->fecha_corte->format('d/m/Y') }} · cargó {{ $apertura->cargadaPor?->name }}. <strong>Nada de esto está sumado a las existencias.</strong></p>
                    <dl class="cifras">
                        <div><dt>Listos</dt><dd>{{ $totales['listos'] }}</dd></div>
                        <div><dt>Con datos pendientes</dt><dd>{{ $totales['pendientes'] }}</dd></div>
                        <div><dt>En espera de alta</dt><dd>{{ $totales['en_espera'] }}</dd></div>
                        <div><dt>Con error</dt><dd>{{ $totales['con_error'] }}</dd></div>
                        <div><dt>Piezas que entrarían</dt><dd>{{ $totales['piezas'] }}</dd></div>
                        <div><dt>Piezas en espera</dt><dd>{{ $totales['piezas_en_espera'] }}</dd></div>
                        @if ($costos)
                            <div><dt>Valor que entraría (MXN)</dt><dd>{{ $pesos($totales['importe_centavos']) }}</dd></div>
                        @endif
                    </dl>

                    <p>
                        Mostrar:
                        @foreach (['' => ['Todos', null]] + $estados as $clave => [$nombre])
                            <a class="btn btn-sm {{ (string) $ver === $clave ? 'btn-primary' : 'btn-light border' }} mb-1" href="{{ route('inventario.existencias', array_filter(['ver' => $clave])) }}" @if ((string) $ver === $clave) aria-current="page" @endif>{{ $nombre }}</a>
                        @endforeach
                        <a class="btn btn-sm btn-link" href="{{ route('inventario.existencias.observaciones') }}">Descargar observaciones</a>
                    </p>

                    <div class="table-responsive" role="region" aria-labelledby="titulo-simulacion" tabindex="0">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th scope="col">Fila</th><th scope="col">No. Parte</th><th scope="col">Cantidad</th><th scope="col">Lote</th><th scope="col">Pedimento</th><th scope="col">Fecha de aduana</th>
                                    @if ($costos)<th scope="col" class="text-right">Importe MXN</th>@endif
                                    <th scope="col">Situación</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    <tr>
                                        <th scope="row">{{ $fila['fila'] }}</th>
                                        <td>{{ $fila['datos']['no_parte'] }}</td>
                                        <td>{{ $fila['cantidad'] }}</td>
                                        <td>{{ $fila['datos']['lote'] }}</td>
                                        <td>{{ $fila['datos']['pedimento'] }}</td>
                                        <td>{{ $fila['fecha_aduana'] ? \Illuminate\Support\Carbon::parse($fila['fecha_aduana'])->format('d/m/Y') : $fila['anio_aduana'] }}</td>
                                        @if ($costos)<td class="text-right">{{ $fila['importe'] === null || $fila['estado'] === 'espera' ? '—' : $pesos($fila['importe']) }}</td>@endif
                                        <td>
                                            <span class="badge badge-{{ $estados[$fila['estado']][1] }}">{{ $estados[$fila['estado']][0] }}</span>
                                            @if (! $costos && array_intersect_key($fila['errores'], array_flip(\App\Actions\Inventario\ImportarApertura::COSTOS)))
                                                <div class="small">Hay un problema en los costos: revísalo con quien tenga ese permiso.</div>
                                            @endif
                                            @foreach ([...$fila['errores'], ...$fila['avisos']] as $campo => $mensaje)
                                                @if ($costos || ! in_array($campo, \App\Actions\Inventario\ImportarApertura::COSTOS, true))
                                                    <div class="small">{{ $mensaje }}</div>
                                                @endif
                                            @endforeach
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8">No hay renglones en esta situación.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $filas->links() }}
                </div>
            </div>
        @elseif (auth()->user()->cannot('inventario.apertura.cargar'))
            <div class="card"><div class="card-body"><p class="mb-0">Todavía no hay existencias registradas.</p></div></div>
        @endif
    </div>
</x-layouts.dashboard>
