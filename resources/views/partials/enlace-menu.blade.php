<li>
    <a href="{{ $clave === 'inicio' ? route('dashboard') : ($ruta === 'seccion' ? route('seccion', $clave) : route("administracion.$clave")) }}" class="{{ $actual === $clave ? 'active' : '' }}">
        <span class="icon-menu feather-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $opcion[1] !!}</svg>
        </span>
        <span class="menu-text">{{ $opcion[0] }}</span>
    </a>
</li>
