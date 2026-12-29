# 9. Productos: base

## 9.1 Qué había
Solo la entrada «Productos» del menú, sin contenido.

## 9.2 Qué se hizo
- Tabla `productos` con los 26 campos de la plantilla, más `activo`, `version` y fechas. Dinero en `decimal(14,4)`.
- `No. Parte` único.
- Permisos `inventario.productos.*` e `inventario.costos.*`, denegados por defecto.
- Auditoría: los campos del producto se registran; los de costo solo se muestran a quien puede consultar costos.
- Dependencia `openspout/openspout` para leer la plantilla (fase 3).

## 9.3 Archivos
`app/Models/Producto.php`, `database/migrations/2026_12_29_000003_create_productos_table.php`, `config/permisos.php`, `app/Models/Auditoria.php`, `app/Providers/AppServiceProvider.php`, `resources/views/acceso/auditoria.blade.php`, `composer.json`, `composer.lock`.

## 9.4 Pruebas
`tests/Feature/ProductosBaseTest.php`: los 26 campos en su orden se guardan y se leen; número único; permisos denegados; costos ocultos en la auditoría. Suite completa: 74 pruebas.

## 9.5 Pendientes
Pantallas (fase 2), importación (fase 3), revisión integral (fase 4).

## 9.6 Reversión
Revertir los archivos y deshacer la migración (`php artisan migrate:rollback --step=1`), que elimina la tabla `productos`.
