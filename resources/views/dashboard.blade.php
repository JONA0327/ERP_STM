<x-layouts.dashboard>
    <div class="container-fluid">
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
