<li>
    <a href="{{ match (true) {
        $clave === 'inicio' => route('dashboard'),
        $clave === 'productos' => route('inventario.productos'),
        $clave === 'existencias' => route('inventario.existencias'),
        $ruta === 'seccion' => route('seccion', $clave),
        default => route("administracion.$clave"),
    } }}" class="{{ $actual === $clave ? 'active' : '' }}">
        <span class="icon-menu feather-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $opcion[1] !!}</svg>
        </span>
        <span class="menu-text">{{ $opcion[0] }}</span>
    </a>
</li>
