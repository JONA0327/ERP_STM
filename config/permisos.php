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

// La apertura vive en la pantalla de Existencias y usa el catálogo; cargar y aprobar exigen además ver costos.
$apertura = $submodulo('inventario.apertura', 'Inventario', 'apertura', ['ver', 'consultar', 'cargar', 'aprobar', 'aplicar', 'revertir']);

$apertura['inventario.apertura.ver']['depende'] = ['inventario.existencias.ver'];
$apertura['inventario.apertura.consultar']['depende'][] = 'inventario.productos.consultar';

foreach (['cargar', 'aprobar'] as $accion) {
    $apertura["inventario.apertura.$accion"]['depende'][] = 'inventario.costos.consultar';
}

return [
    ...$submodulo('acceso.usuarios', 'Acceso', 'usuarios', ['ver', 'consultar', 'crear', 'editar', 'asignar_roles', 'asignar_permisos', 'deshabilitar', 'eliminar']),
    ...$submodulo('acceso.roles', 'Acceso', 'roles', ['ver', 'consultar', 'crear', 'editar', 'eliminar']),
    ...$submodulo('acceso.eliminados', 'Acceso', 'eliminados', ['ver', 'consultar', 'restaurar']),
    ...$submodulo('acceso.auditoria', 'Acceso', 'auditoría', ['ver', 'consultar']),
    ...$submodulo('inventario.productos', 'Inventario', 'productos', ['ver', 'consultar', 'crear', 'editar', 'desactivar', 'importar']),
    ...$submodulo('inventario.costos', 'Inventario', 'costos', ['ver', 'consultar', 'editar']),
    ...$submodulo('inventario.existencias', 'Inventario', 'existencias', ['ver', 'consultar', 'completar_fecha']),
    ...$apertura,
    ...$submodulo('catalogos.proveedores', 'Catálogos', 'proveedores', ['ver', 'consultar', 'crear', 'editar', 'eliminar']),
    ...$submodulo('catalogos.clientes', 'Catálogos', 'clientes', ['ver', 'consultar', 'ver_todos', 'crear', 'editar', 'eliminar', 'reasignar']),
    ...$submodulo('catalogos.agentes', 'Catálogos', 'agentes', ['ver', 'consultar']),
];
