<x-layouts.dashboard>
    <div class="container-fluid">
        @if (session('estado'))
            <div class="alert alert-success" role="status">{{ session('estado') }}</div>
        @endif
        <div class="card">
            <div class="card-header">Panel Principal</div>
            <div class="card-body">
                @if (request()->route('seccion'))
                    Esta sección todavía está en construcción.
                @else
                    Consulte las secciones disponibles en el menú de la izquierda.
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
