# 4. Matriz de permisos

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 3 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 3](3-gestion-de-roles.md).

No cambia la base de datos.

## 4.1 Qué había

Los roles se creaban sin permisos y el detalle solo los mostraba. No había forma de asignarlos desde la pantalla.

## 4.2 Pantalla

En el detalle de un rol, **Editar permisos** (`/administracion/roles/{rol}/permisos`):

- Un bloque desplegable por módulo, con tabla submódulo × acción. Abiertos si hay tres módulos o menos.
- «Todo el módulo» con estado parcial, y buscador que ignora acentos y no pierde marcas.
- Marcar arrastra lo que se necesita; desmarcar quita lo que dependía.
- Contador de cambios sin guardar, aviso al salir y confirmación al quitar permisos.
- Las casillas de permisos que no puedes conceder salen bloqueadas.
- **Archivos:** `resources/views/acceso/roles/permisos.blade.php`, `public/js/matriz-permisos.js`, `resources/views/acceso/roles/show.blade.php`.

## 4.3 Catálogo

Cada permiso de `config/permisos.php` declara `modulo`, `submodulo`, `etiqueta` y `depende`. La matriz se construye sola: un módulo nuevo aparece sin tocar pantallas, sin conceder nada a nadie. Una prueba falla si a un permiso le falta un dato.

## 4.4 Guardado en el servidor

- Exige sesión, permiso de editar roles, contraseña confirmada y que el rol sea gestionable.
- Solo acepta claves del catálogo, completa las dependencias y rechaza permisos que quien guarda no tiene.
- Si otra persona guardó antes (versión antigua), no se pisa nada.
- Un envío incompleto (por ejemplo, truncado por el límite de campos de PHP) no revoca nada.
- Audita `rol.permisos_cambiados` con los permisos antes y después, en la misma transacción.
- **Archivos:** `app/Http/Requests/Acceso/PermisosRequest.php`, `app/Actions/Acceso/AdministrarRoles.php`, `app/Http/Controllers/Acceso/RolController.php`, `routes/web.php`.

## 4.5 Verificación

- `tools/verificar.ps1` (SQLite) y la batería en MariaDB 10.4 temporal: 44 pruebas, 393 comprobaciones, correctas. Pruebas en `tests/Feature/PermisosTest.php` y `AutorizacionTest.php`.
- El JavaScript se ejecutó en Edge sin ventana (dependencias, módulo completo, búsqueda, confirmación y aviso al salir). Esa comprobación no queda como prueba del repositorio.
- Capturas a 1280 y 390 px. La columna fija de submódulo se añadió después y no se volvió a capturar.
- Revisiones independientes de seguridad y calidad, sin bloqueos. Sus correcciones no pasaron por segunda revisión.
- No se probó con teclado ni lector de pantalla reales.

## 4.6 Pendientes

| Pendiente | Nota |
|---|---|
| Si la contraseña confirmada caduca (3 horas) con la matriz abierta, al guardar se pierden las marcas | Se confirma y se vuelve a marcar |
| Con más de tres módulos, el estado parcial de «Todo el módulo» no se ve con el bloque cerrado | Relevante cuando haya más módulos |
| Los submódulos son filas fijas; la especificación dice «desplegables» | Así se diseñó en el plan; se cambia si lo prefieres |

## 4.7 Cómo revertir

Restaurar los archivos de esta fase. No hay migraciones; los permisos ya guardados siguen en la base y se siguen aplicando.
