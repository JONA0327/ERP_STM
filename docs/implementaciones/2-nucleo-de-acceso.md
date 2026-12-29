# 2. Núcleo de acceso: roles, permisos y auditoría

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue. No se ha migrado ninguna base real.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 1 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 1](1-base-segura.md).

Todavía no hay pantallas para administrar usuarios o roles: esta fase es la base que las protegerá.

## 2.1 Tablas nuevas

- Migración `2026_12_29_000000_create_roles_permisos_auditoria.php`: `roles`, `role_user`, `role_permissions`, `auditorias`, y en `users` las columnas `deshabilitado_at` y `deleted_at`.
- Inserta el único rol del sistema, **Superadministrador**.
- Sin borrados en cascada. La columna antigua `users.rol` se conserva pero ya no se usa.

## 2.2 Catálogo de permisos

- `config/permisos.php`: claves `modulo.submodulo.accion` con sus dependencias (`ver` ← `consultar` ← `crear`, `editar`, `eliminar`).
- Para un módulo nuevo se añaden sus claves ahí y se protege su ruta con `can:clave`. Nadie, salvo el Superadministrador, lo ve hasta que se le conceda.
- Las acciones de deshabilitar, asignar roles y restaurar se añadirán cuando se construyan (decisión 8 pendiente).

## 2.3 Autorización

- Un solo punto (`AppServiceProvider`): las claves del catálogo las resuelven los roles activos del usuario; lo desconocido se deniega.
- Varios roles suman permisos. Las cuentas deshabilitadas o eliminadas no tienen ninguno.
- Sin caché entre peticiones: revocar surte efecto en la siguiente.
- El rol Superadministrador no se puede editar ni borrar desde el modelo.

## 2.4 Cambios visibles

- **Un usuario sin roles solo ve «Inicio».** Antes veía todo el menú.
- Las secciones sin construir solo las ve el Superadministrador.
- **Las cuentas con el antiguo `rol = admin` ya no son administradoras** hasta designarlas (2.5).

## 2.5 Primer Superadministrador

```bash
php artisan migrate
php artisan erp:superadmin correo@empresa.com
```

Si la cuenta no existe, pide nombre y contraseña. Rechaza cuentas inactivas o con la contraseña `password`. Repetirlo no duplica nada. Hacer respaldo antes de migrar una base con datos.

En desarrollo, los datos de prueba siguen creando `test@example.com` como Superadministrador (solo `local` y `testing`).

## 2.6 Auditoría

- Tabla única y un solo punto de registro, `Auditoria::registrar(...)`, dentro de la transacción del cambio: si falla, el cambio no se aplica.
- Solo guarda campos de una lista permitida; nunca contraseñas ni tokens.
- La aplicación no permite editar ni borrar eventos.
- Hoy se registran dos: cuenta creada por consola y Superadministrador asignado.

## 2.7 Correo en minúsculas

El correo se guarda siempre en minúsculas. Las cuentas ya guardadas con mayúsculas no se modifican.

## 2.8 Verificación

- `tools/verificar.ps1` (SQLite): Composer, Pint, PHPUnit y `composer audit` correctos.
- MariaDB 10.4 en una instancia temporal aparte: la batería pasa, la migración se revierte y vuelve a aplicar, y dos comandos simultáneos dejan una sola cuenta, asignación y eventos.
- Menú revisado en capturas con un Superadministrador y un usuario sin roles.
- Revisiones independientes de seguridad, datos y calidad. Corregido: nombre de una clave foránea, fecha de auditoría que MariaDB podía reescribir, lectura de la cuenta antes del bloqueo y dos huecos de pruebas. Las correcciones no pasaron por una segunda revisión.

## 2.9 Pendientes

| Pendiente | Cuándo |
|---|---|
| Regla antiescalada (estaba en esta fase; se mueve porque aún nada la usa) | Fase 2, antes de la primera pantalla que escriba; requiere la decisión 9 |
| Las escrituras nuevas deben releer la fila protegida y olvidar los permisos memorizados en la petición | Fase 2 |
| Rechazar el acceso y cerrar sesiones de cuentas deshabilitadas | Fase 5 |
| Quitar `users.rol` | Fase 6 |
| En producción, el usuario de BD sin permiso de modificar ni borrar `auditorias` (el modelo no frena consultas directas) | Despliegue |

## 2.10 Cómo revertir

Ejecutar `php artisan migrate:rollback --step=1` **antes** de deshacer el código (pierde roles, asignaciones y auditoría). Con cuentas deshabilitadas o eliminadas, invalidar antes sus contraseñas. Después, restaurar los archivos de esta fase.
