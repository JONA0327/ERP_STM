# 19. Catálogos de proveedores, clientes y agentes

Especificación: [catálogos](../especificaciones/catalogos.md).

## 19.1 Qué había
Los tres apartados existían solo en el menú. Las pruebas de `CatalogosTest` estaban escritas, sin implementación.

## 19.2 Qué se hizo
- Tablas `proveedores` y `clientes`, con eliminación lógica y auditoría de alta, cambio, reasignación y baja.
- Rol **Vendedor** creado por la migración. No se renombra ni se elimina porque el nombre identifica a los agentes.
- Cartera por vendedor: un cliente ajeno responde como inexistente.
- Sin permiso de reasignar solo se dan de alta clientes propios.
- El menú de Catálogos muestra a cada quien sus apartados.

- Un formulario abierto antes de otro cambio no lo pisa (versión del cliente). Reenviar un alta no la duplica.
- Los clientes de un vendedor no disponible se marcan y se pueden filtrar para reasignarlos.
- Sin permiso de ver todos, no se muestra cuántos clientes tiene otro agente.

## 19.3 Archivos
Migración `2026_12_29_000007_create_catalogos_tables`, modelos `Cliente` y `Proveedor`, `Actions/Catalogos`, `Controllers/Catalogos`, vistas `catalogos/`, `config/permisos.php`, `Role`, `User`, `RolePolicy`, `AdministrarRoles`, `Auditoria`, `routes/web.php`, menú.

## 19.4 Pruebas
`tests/Feature/CatalogosTest.php` y la suite completa (166 pruebas) en SQLite y en una MariaDB temporal, con datos inventados. Lista y formulario de cliente revisados en captura de navegador. Revisiones independientes de seguridad y calidad: sin bloqueantes pendientes. No probado con teclado real ni lector de pantalla.

## 19.5 Pendientes
- El RFC se valida por forma, no contra el SAT. No se impiden RFC repetidos (existen RFC genéricos).
- El código postal es de 5 dígitos: un domicilio extranjero con otro formato no se admite.
- La auditoría guarda los datos fiscales de todos los clientes: conceder «consultar auditoría» equivale a dar acceso a ellos.

## 19.6 Reversión
Revertir el código. La reversa de la migración se niega si hay registros y conserva el rol Vendedor.
