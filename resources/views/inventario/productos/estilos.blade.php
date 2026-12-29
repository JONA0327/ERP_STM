{{-- Compartidos por el alta, la edición y el detalle del producto. --}}
    <style>
        .ficha { max-width: 72rem; margin-inline: auto; }
        .ficha .card-body { container-type: inline-size; }
        .ficha legend { float: none; margin: 0 0 .4rem; font-size: 1rem; font-weight: 600; }
        .ficha .ayuda { margin: 0 0 1.5rem; color: #6c757d; font-size: .875rem; }
        .ficha .fila { display: grid; gap: 0 1.25rem; grid-template-columns: minmax(0, 1fr); }
        .ficha .fila label { margin-bottom: .6rem; }
        .ficha .fila .form-group { margin-bottom: 1.75rem; }
        .ficha .card { margin-bottom: 2rem; }
        .ficha .form-control { border-radius: .75rem; }
        @container (min-width: 34rem) {
            .ficha .fila:not(.fila-1) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .ficha .campo-descripcion { grid-column: span 2; }
        }
        @container (min-width: 54rem) {
            .ficha .fila.fila-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .ficha .fila.fila-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        }
        {{-- La casilla ocupa el lugar de un campo, alineada con los de su fila. --}}
        .ficha .casilla { display: flex; flex-direction: column; justify-content: flex-end; }
        .ficha .fila .casilla label { display: flex; align-items: center; gap: .6rem; min-height: 3rem; margin: 0; padding: 0 1rem; border: 1px solid #e9ecef; border-radius: .75rem; cursor: pointer; }
        .ficha .casilla input[type="checkbox"] { position: static; opacity: 1; width: 1.1rem; height: 1.1rem; margin: 0; flex: none; }
        .ficha .acciones { display: flex; justify-content: flex-end; gap: .5rem; padding: 1.25rem 1.5rem; margin-bottom: 2rem; background: #fff; border-radius: .75rem; }
        .ficha .acciones .btn-light { color: #212529; }
        {{-- Detalle: el valor ocupa la misma caja que el campo al capturarlo. --}}
        .ficha dt { font-weight: 400; margin-bottom: .6rem; color: #6c757d; }
        .ficha dd { display: flex; align-items: center; min-height: 3rem; margin: 0; padding: .5rem 1rem; border: 1px solid #e9ecef; border-radius: .75rem; background: #fbfbfc; overflow-wrap: anywhere; }
    </style>
