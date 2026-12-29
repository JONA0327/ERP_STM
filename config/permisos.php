<?php

/*
 * Catálogo de permisos: 'modulo.submodulo.accion'. Declarar no concede nada; las concesiones viven en la base.
 * Cada dependencia se declara antes que quien la usa. Al renombrar o quitar una clave, migrar o borrar sus concesiones.
 */
$submodulo = fn (string $base, string $nombre, array $acciones) => collect($acciones)->mapWithKeys(fn (string $accion) => [
    "$base.$accion" => [
        'etiqueta' => ucfirst($accion)." $nombre",
        'depende' => match ($accion) {
            'ver' => [],
            'consultar' => ["$base.ver"],
            default => ["$base.consultar"],
        },
    ],
])->all();

return [
    ...$submodulo('acceso.usuarios', 'usuarios', ['ver', 'consultar', 'crear', 'editar', 'eliminar']),
    ...$submodulo('acceso.roles', 'roles', ['ver', 'consultar', 'crear', 'editar', 'eliminar']),
    ...$submodulo('acceso.auditoria', 'auditoría', ['ver', 'consultar']),
];
