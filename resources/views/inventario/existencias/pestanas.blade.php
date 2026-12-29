@php $enConsulta = request()->routeIs('inventario.existencias.consulta'); @endphp
<nav aria-label="Secciones de existencias" class="mb-3 d-flex flex-wrap" style="gap: .5rem;">
    @canany(['inventario.apertura.consultar', 'inventario.apertura.cargar'])
        <a class="btn {{ $enConsulta ? 'btn-light border' : 'btn-primary' }}" href="{{ route('inventario.existencias') }}" @if (! $enConsulta) aria-current="page" @endif>Inventario inicial</a>
    @endcanany
    @can('inventario.existencias.consultar')
        <a class="btn {{ $enConsulta ? 'btn-primary' : 'btn-light border' }}" href="{{ route('inventario.existencias.consulta') }}" @if ($enConsulta) aria-current="page" @endif>Existencias por producto</a>
    @endcan
</nav>
