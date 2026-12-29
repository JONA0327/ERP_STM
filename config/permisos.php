<?php

/*
 * Catálogo de permisos: 'modulo.submodulo.accion'. Declarar no concede nada; las concesiones viven en la base.
 * Cada dependencia se declara antes que quien la usa. Al renombrar o quitar una clave, migrar o borrar sus concesiones.
 * La matriz de permisos se construye sola a partir de estas entradas.
 */
$submodulo = fn (string $base, string $modulo, string $nombre, array $acciones) => collect($acciones)->mapWithKeys(fn (string $accion) => [
    "$base.$accion" => [
        'modulo' => $modulo,
        'submodulo' => ucfirst($nombre),
        'etiqueta' => ucfirst(str_replace('_', ' ', $accion))." $nombre",
        'depende' => match ($accion) {
            'ver' => [],
            'consultar' => ["$base.ver"],
            default => ["$base.consultar"],
        },
    ],
])->all();

return [
    ...$submodulo('acceso.usuarios', 'Acceso', 'usuarios', ['ver', 'consultar', 'crear', 'editar', 'asignar_roles', 'deshabilitar', 'eliminar']),
    ...$submodulo('acceso.roles', 'Acceso', 'roles', ['ver', 'consultar', 'crear', 'editar', 'eliminar']),
    ...$submodulo('acceso.eliminados', 'Acceso', 'eliminados', ['ver', 'consultar', 'restaurar']),
    ...$submodulo('acceso.auditoria', 'Acceso', 'auditoría', ['ver', 'consultar']),
];
