# 3. Gestión de roles y auditoría

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 2 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 2](2-nucleo-de-acceso.md).

No cambia la base de datos.

## 3.1 Pantallas de roles

En **Administración → Roles y Permisos**: listar, crear, ver, editar, activar, desactivar y eliminar roles.

- El nombre es único sin distinguir mayúsculas. Los roles nuevos nacen activos y **sin permisos**.
- Los permisos se muestran, pero todavía no se asignan: llega con la matriz (fase 3).
- El detalle lista los usuarios del rol solo a quien puede consultar usuarios.
- **Archivos:** `app/Http/Controllers/Acceso/RolController.php`, `app/Http/Requests/Acceso/RolRequest.php`, `resources/views/acceso/roles/`.

## 3.2 Reglas aprobadas

- Quien no es Superadministrador no gestiona sus propios roles ni roles (incluso inactivos) con algún permiso que no tenga.
- El rol Superadministrador no se edita, desactiva ni elimina, tampoco por un Superadministrador.
- Un rol solo se elimina si no está asignado a ninguna cuenta, incluidas las eliminadas.
- La auditoría la ve solo el Superadministrador mientras no se conceda el permiso.
- **Archivo:** `app/Policies/RolePolicy.php`.

## 3.3 Escrituras seguras

`app/Actions/Acceso/AdministrarRoles.php`: cada cambio bloquea, relee la cuenta y sus permisos, vuelve a autorizar, cambia y audita en una sola transacción.

## 3.4 Confirmación de contraseña

Activar, desactivar y eliminar piden la contraseña (`/confirmar-contrasena`, 6 intentos por minuto). Después de confirmar hay que repetir la operación; la pantalla lo indica. Eliminar muestra además un diálogo con «Cancelar» preseleccionado.

## 3.5 Visor de auditoría

En **Administración → Auditoría**: fecha (UTC), responsable, acción, registro y valores antes y después, 25 por página. Sin filtros por ahora.
Eventos nuevos: `rol.creado`, `rol.editado`, `rol.activado`, `rol.desactivado`, `rol.eliminado`.

## 3.6 Verificación

- `tools/verificar.ps1` (SQLite) y la batería en MariaDB 10.4 temporal: correctas.
- Capturas de lista, detalle a 390 px, diálogo de eliminación y auditoría.
- Revisiones independientes de seguridad y calidad, sin bloqueos. Corregido: error 500 con un nombre enviado como lista, pruebas que faltaban para «ver sin consultar», descripción borrada que reaparecía, contador que no mencionaba cuentas eliminadas, campo de contraseña sin etiqueta accesible y aviso tras confirmar. Estas correcciones no pasaron por segunda revisión.
- No se probó con teclado en un navegador real ni con dos administradores a la vez en MariaDB.

## 3.7 Pendientes

| Pendiente | Cuándo |
|---|---|
| Matriz de permisos, control de guardados simultáneos y aviso de cambios sin guardar | Fase 3 |
| Prueba de concurrencia con dos conexiones | Fase 5 |
| Contraste del blanco sobre naranja (2,7:1, bajo lo recomendado) | Requiere decidir si se oscurece el naranja |
| Un doble envío al eliminar o crear no duplica nada, pero muestra «no encontrado» o «ya existe» | Mejora menor |

## 3.8 Cómo revertir

Restaurar los archivos de esta fase. No hay migraciones nuevas; los roles creados permanecen en la base.
