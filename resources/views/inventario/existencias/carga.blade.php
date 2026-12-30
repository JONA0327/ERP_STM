@php
    $costos = auth()->user()->can('inventario.costos.consultar');
    $estados = ['error' => ['Error', 'danger'], 'espera' => ['Advertencia', 'warning'], 'pendiente' => ['Pendiente', 'info'], 'lista' => ['Listo', 'success'], 'aplicado' => ['Aplicado', 'primary'], 'revertido' => ['Revertido', 'secondary']];
    $estados['cero'] = ['Sin existencia', 'secondary'];
    $aplicada = $apertura?->estado === 'aplicado';
    $porEntrar = $aplicada ? $totales['listos'] + $totales['pendientes'] : 0;
    $pesos = fn (int $centavos) => number_format(intdiv($centavos, 100)).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
@endphp
<x-layouts.dashboard seccion="existencias">
    <style>
        .existencias .cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 1rem; margin: 1.25rem 0 1.5rem; }
        .existencias .card-body p { margin-bottom: 1.25rem; }
        .existencias .cifras div { border: 1px solid #e9ecef; border-radius: .75rem; padding: .75rem 1rem; }
        .existencias .cifras dt { font-weight: 400; color: #6c757d; }
        .existencias .cifras dd { margin: 0; font-size: 1.35rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        {{-- Dos columnas anchas: con tres o más el selector de archivo se cortaba. --}}
        .existencias .campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: 0 2rem; max-width: 60rem; margin-top: 2rem; }
        .existencias .campos .form-group { margin-bottom: 1.75rem; }
        .existencias .campos label { margin-bottom: .6rem; }
        .existencias .campos input[type="file"] { width: 100%; min-height: 3rem; padding: .5rem .75rem; border: 1px dashed #ced4da; border-radius: .75rem; }
        .existencias .campos input[type="file"]::file-selector-button { margin-right: 1rem; padding: .4rem 1rem; border: 0; border-radius: .5rem; background: #e9ecef; cursor: pointer; }
        .existencias .form-control { border-radius: .75rem; }
        {{-- Etiquetas del mismo ancho y explicación en su columna: se leen de arriba abajo. --}}
        .existencias .renglones td, .existencias .renglones tbody th { vertical-align: middle; }
        .existencias .renglones .lote { max-width: 14rem; overflow-wrap: anywhere; }
        .existencias .renglones .situacion { padding-left: 2rem; white-space: nowrap; }
        .existencias .renglones .situacion .badge { display: inline-block; min-width: 7.5rem; padding-block: .4rem; text-align: center; }
        .existencias .renglones .detalle { min-width: 20rem; font-size: .85rem; line-height: 1.35; color: #495057; }
    </style>
    <div class="container-fluid existencias">
        <p><a class="btn btn-light border" href="{{ route('inventario.existencias') }}">← Volver a existencias</a></p>
        <x-auth.errors />
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif

        {{-- Aplicada, ya no se admite otra carga hasta revertirla. --}}
        @if (! $aplicada)
        @can('inventario.apertura.cargar')
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0">Inventario inicial</h2></div>
                <div class="card-body">
                    <p id="ayuda-archivo">Descarga la plantilla con tus productos, escribe lo contado (un renglón por lote) y súbela en .xlsx de hasta 2 MB. Se guarda como borrador: no suma existencias. Volver a subir reemplaza el borrador. También se admite tu Excel histórico: solo se lee la hoja «INVENTARIO 2026».</p>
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
                                <label for="observaciones">Observaciones (opcional)</label>
                                <input type="text" class="form-control" id="observaciones" name="observaciones" maxlength="500" value="{{ old('observaciones', $apertura?->observaciones) }}">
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
                        </div>
                        <button type="submit" class="btn btn-primary">{{ in_array($apertura?->estado, ['borrador', 'aprobado'], true) ? 'Reemplazar borrador' : 'Cargar y simular' }}</button>
                    </form>
                </div>
            </div>
        @endcan
        @endif

        @if ($apertura)
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0" id="titulo-simulacion">{{ ['borrador' => 'Simulación del borrador', 'aprobado' => 'Apertura aprobada, por aplicar', 'aplicado' => 'Inventario inicial aplicado', 'revertido' => 'Apertura revertida'][$apertura->estado] }}</h2></div>
                <div class="card-body">
                    <p>{{ $apertura->archivo_nombre }} · conteo {{ $apertura->fecha_conteo->format('d/m/Y') }} · corte {{ $apertura->fecha_corte->format('d/m/Y') }} · cargó {{ $apertura->cargadaPor?->name }}. <strong>{{ ['aplicado' => 'Los renglones «Aplicado» ya están en las existencias.', 'revertido' => 'Sus existencias se revirtieron y están en cero.'][$apertura->estado] ?? 'Nada de esto está sumado a las existencias.' }}</strong></p>

                    @if ($historico)
                        <div class="alert alert-warning">Formato histórico (hoja «INVENTARIO 2026»). Los costos e importes son referencias para conciliar: quedan como provisionales hasta que Contabilidad los apruebe.</div>
                    @endif

                    <div class="d-flex flex-wrap" style="gap: .5rem;">
                        @if (! $apertura->fecha_conteo->equalTo($apertura->fecha_corte) && in_array($apertura->estado, ['borrador', 'aprobado']))
                            <p class="alert alert-warning">Conteo y corte distintos. Falta conciliar los movimientos intermedios. Para confirmar la apertura, carga un conteo verificado al corte.</p>
                        @elseif ($apertura->estado === 'borrador')
                            @if (auth()->user()->can('inventario.apertura.aprobar') && $costos)
                                @if ($totales['con_error'])
                                    <p>Para aprobar, corrige o quita los renglones con error y vuelve a subir el archivo.</p>
                                @else
                                    <x-dialogo id="aprobar" boton="Aprobar" confirmar="Aprobar" :peligro="false" clase="btn btn-primary mb-3"
                                        titulo="¿Aprobar esta apertura?"
                                        :texto="'Entrarían '.$totales['piezas'].' piezas por $'.$pesos($totales['importe_centavos']).' MXN. En espera: '.$totales['en_espera'].' renglones. Los que no tienen No. Parte quedarán fuera. Aprobar no suma existencias todavía.'"
                                        :accion="route('inventario.existencias.aprobar')" :campos="['revision' => $revision]" />
                                @endif
                            @endif
                        @elseif ($apertura->estado === 'aprobado')
                            @can('inventario.apertura.aplicar')
                                <x-dialogo id="aplicar" boton="Aplicar al inventario" confirmar="Aplicar" :peligro="false" clase="btn btn-primary mb-3"
                                    titulo="¿Aplicar al inventario?"
                                    :texto="'Se suman '.$totales['piezas'].' piezas a las existencias. Después solo se deshace revirtiendo.'"
                                    :accion="route('inventario.existencias.aplicar')" :campos="['revision' => $revision]" />
                            @endcan
                        @elseif ($aplicada)
                            @if ($porEntrar && $costos && auth()->user()->can('inventario.apertura.aprobar') && auth()->user()->can('inventario.apertura.aplicar'))
                                <x-dialogo id="en-espera" boton="Aplicar renglones listos" confirmar="Aplicar" :peligro="false" clase="btn btn-primary mb-3"
                                    titulo="¿Sumar los renglones que esperaban?"
                                    :texto="'Son '.$porEntrar.' renglones. Confirma que lo contado sigue siendo correcto: mientras esperaban no se registraron sus movimientos.'"
                                    :accion="route('inventario.existencias.en-espera')" :campos="['revision' => $revision]" />
                            @endif
                            @can('inventario.apertura.revertir')
                                <x-dialogo id="revertir" boton="Revertir" confirmar="Revertir" :motivo="true" clase="btn btn-light border mb-3"
                                    titulo="¿Revertir el inventario inicial?"
                                    texto="Todas sus existencias quedan en cero. El historial se conserva y podrás cargar otro archivo."
                                    :accion="route('inventario.existencias.revertir')" :campos="['revision' => $marca]" />
                            @endcan
                        @endif
                    </div>
                    <dl class="cifras">
                        @if ($aplicada)
                            <div><dt>Aplicados con datos pendientes</dt><dd>{{ $totales['aplicados_pendientes'] }}</dd></div>
                        @endif
                        @if ($enInventario)
                            <div><dt>En inventario (piezas)</dt><dd>{{ (float) $enInventario->piezas }}</dd></div>
                            @if ($costos)
                                <div><dt>En inventario (MXN)</dt><dd>{{ $pesos((int) $enInventario->centavos) }}</dd></div>
                            @endif
                        @endif
                        <div><dt>Listos</dt><dd>{{ $totales['listos'] }}</dd></div>
                        <div><dt>Con datos pendientes</dt><dd>{{ $totales['pendientes'] }}</dd></div>
                        <div><dt>En espera de alta</dt><dd>{{ $totales['en_espera'] }}</dd></div>
                        <div><dt>Con error</dt><dd>{{ $totales['con_error'] }}</dd></div>
                        @if ($historico)
                            <div><dt>Sin existencia</dt><dd>{{ $totales['sin_existencia'] }}</dd></div>
                        @endif
                        <div><dt>Piezas que entrarían</dt><dd>{{ $totales['piezas'] }}</dd></div>
                        <div><dt>Piezas en espera</dt><dd>{{ $totales['piezas_en_espera'] }}</dd></div>
                        @if ($costos)
                            <div><dt>Valor que entraría (MXN)</dt><dd>{{ $pesos($totales['importe_centavos']) }}</dd></div>
                        @endif
                    </dl>

                    <p>
                        Mostrar:
                        @foreach (['' => ['Todos', null]] + $estados as $clave => [$nombre])
                            <a class="btn btn-sm {{ (string) $ver === $clave ? 'btn-primary' : 'btn-light border' }} mb-1" href="{{ route('inventario.existencias.carga', array_filter(['ver' => $clave])) }}" @if ((string) $ver === $clave) aria-current="page" @endif>{{ $nombre }}</a>
                        @endforeach
                        <a class="btn btn-sm btn-link" href="{{ route('inventario.existencias.observaciones') }}">Descargar observaciones</a>
                    </p>

                    <div class="table-responsive" role="region" aria-labelledby="titulo-simulacion" tabindex="0">
                        <table class="table table-sm renglones">
                            <thead>
                                <tr>
                                    <th scope="col">Fila</th><th scope="col">No. Parte</th><th scope="col">Cantidad</th><th scope="col">Lote</th><th scope="col">Pedimento</th><th scope="col">Fecha de embarque</th><th scope="col">Fecha de aduana</th>
                                    @if ($costos)<th scope="col" class="text-right">Importe MXN</th>@endif
                                    <th scope="col" class="situacion">Situación</th><th scope="col">Detalle</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    <tr>
                                        <th scope="row">{{ $fila['fila'] }}</th>
                                        <td>{{ $fila['datos']['no_parte'] }}</td>
                                        <td>{{ $fila['cantidad'] }}</td>
                                        <td class="lote">{{ $fila['datos']['lote'] }}</td>
                                        <td>{{ $fila['datos']['pedimento'] }}</td>
                                        <td>{{ $fila['fecha_embarque'] ? \Illuminate\Support\Carbon::parse($fila['fecha_embarque'])->format('d/m/Y') : '—' }}</td>
                                        <td>{{ $fila['fecha_aduana'] ? \Illuminate\Support\Carbon::parse($fila['fecha_aduana'])->format('d/m/Y') : $fila['anio_aduana'] }}</td>
                                        @if ($costos)<td class="text-right">{{ $fila['importe'] === null || $fila['estado'] === 'espera' ? '—' : $pesos($fila['importe']) }}</td>@endif
                                        <td class="situacion"><span class="badge badge-{{ $estados[$fila['estado']][1] }}">{{ $estados[$fila['estado']][0] }}</span></td>
                                        <td class="detalle">
                                            @if (! $costos && array_intersect_key($fila['errores'], array_flip(\App\Actions\Inventario\ImportarApertura::COSTOS)))
                                                <div>Hay un problema en los costos: revísalo con quien tenga ese permiso.</div>
                                            @endif
                                            @foreach ([...$fila['errores'], ...$fila['avisos']] as $campo => $mensaje)
                                                @if ($costos || ! in_array($campo, \App\Actions\Inventario\ImportarApertura::COSTOS, true))
                                                    <div>{{ $mensaje }}</div>
                                                @endif
                                            @endforeach
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10">No hay renglones en esta situación.</td></tr>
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
    @if ($historial?->isNotEmpty())
        <section class="card mt-3" id="historial" aria-labelledby="titulo-historial">
            <div class="card-header"><h2 class="h5 mb-0" id="titulo-historial">Historial de cargas</h2></div>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Eventos de apertura">
                <table class="table table-hover mb-0">
                    <caption class="px-3">Cifras de cada evento. Las piezas del borrador son una simulación.</caption>
                    <thead><tr>
                        @foreach (['Apertura', 'Fecha y hora', 'Evento', 'Responsable', 'Archivo y corte', 'Partidas', 'Piezas', 'Incidencias'] as $titulo)
                            <th scope="col">{{ $titulo }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                    @foreach ($historial as $evento)
                        @php
                            $info = $evento->despues;
                            $nombre = match ($evento->accion) {
                                'apertura.cargada' => 'Borrador cargado',
                                'apertura.reemplazada' => 'Archivo reemplazado',
                                'apertura.aprobada' => 'Aprobación',
                                'apertura.aplicada' => 'Aplicación',
                                'apertura.pendientes_aplicados' => 'Pendientes aplicados',
                                'apertura.revertida' => 'Reversión registrada',
                                default => $evento->accion,
                            };
                        @endphp
                        <tr>
                            <th scope="row">#{{ $evento->sujeto_id }} · v{{ $info['version'] ?? '—' }}</th>
                            <td>{{ $evento->created_at->timezone(config('app.zona_negocio'))->format('d/m/Y H:i') }}</td>
                            <td>{{ $nombre }}
                                <details>
                                    <summary>Detalle</summary>
                                    @if (isset($info['renglones']))
                                        <div>Filas del archivo: {{ $info['renglones'] }}</div>
                                        <div>Sin existencia: {{ $info['sin_existencia'] ?? '—' }}</div>
                                        <div>Productos del paso: {{ $info['productos'] ?? '—' }}</div>
                                    @endif
                                    @if ($costos && isset($info['importe_centavos']))
                                        <div>Importe registrado: {{ $pesos($info['importe_centavos']) }} MXN</div>
                                    @endif
                                    @if ($costos && ($evento->motivo || !empty($info['observaciones'])))
                                        <div>{{ $evento->motivo ?: $info['observaciones'] }}</div>
                                    @endif
                                </details>
                            </td>
                            <td>{{ $evento->actor?->name ?? '—' }}</td>
                            <td>{{ $info['archivo_nombre'] ?? '—' }}<br>{{ $info['fecha_corte'] ?? '—' }}</td>
                            <td>{{ $info['partidas'] ?? '—' }}</td>
                            <td>{{ $info['piezas'] ?? '—' }}</td>
                            <td>
                                @if (isset($info['con_error']))
                                    Errores {{ $info['con_error'] }} · En espera {{ $info['en_espera'] }} · Pendientes {{ $info['pendientes'] }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $historial->links() }}
        </section>
    @endif
</x-layouts.dashboard>
