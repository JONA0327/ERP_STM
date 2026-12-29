@php([$texto, $color] = match (true) {
    ! $usuario->activo() => ['Deshabilitado', 'secondary'],
    $usuario->temporalVencida() => ['Contraseña temporal vencida', 'danger'],
    $usuario->debe_cambiar_desde !== null => ['Contraseña temporal', 'warning'],
    default => ['Activo', 'success'],
})
<span class="badge badge-{{ $color }}">{{ $texto }}</span>
