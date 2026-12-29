# 5. Usuarios y contraseñas

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 4 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 4](4-matriz-de-permisos.md).

**Cambia la base de datos:** añade `users.debe_cambiar_desde`. Antes de usarlo hay que ejecutar `php artisan migrate`.

## 5.1 Qué había

Las cuentas solo se creaban por consola. No se podían asignar roles ni cambiar contraseñas.

## 5.2 Pantallas de usuarios

En **Administración → Usuarios**: lista paginada con búsqueda y filtro por rol, alta, ficha, edición y asignación de varios roles.

**Archivos:** `app/Http/Controllers/Acceso/UsuarioController.php`, `app/Http/Requests/Acceso/UsuarioRequest.php`, `resources/views/acceso/usuarios/`.

## 5.3 Contraseñas

- Al crear o restablecer una cuenta se genera una contraseña temporal. Se muestra **una sola vez** y se entrega en persona.
- Dura 72 horas. Mientras no se cambie, solo se puede cambiarla o salir, y no se ejerce ningún permiso.
- Cada persona cambia la suya en **Cambiar contraseña** (abajo en el menú).
- Restablecer, cambiar el correo o cambiar la contraseña cierra las demás sesiones y anula «Recordarme».
- **Archivos:** `app/Http/Middleware/ExigirCambioDeContrasena.php`, `resources/views/auth/cambiar.blade.php`, `routes/web.php`.

## 5.4 Reglas

- Quien no es Superadministrador no edita, restablece ni cambia roles de cuentas con más permisos que los suyos, contando roles inactivos.
- Tampoco asigna ni retira un rol que él mismo tiene.
- Nadie cambia sus propios roles. Por eso siempre queda al menos el Superadministrador que está actuando.
- Permiso nuevo `acceso.usuarios.asignar_roles`, separado de editar.
- Todo cambio queda en la auditoría, sin contraseñas.
- **Archivos:** `app/Policies/UserPolicy.php`, `app/Policies/RolePolicy.php`, `app/Actions/Acceso/AdministrarUsuarios.php`, `app/Actions/Acceso/BloqueaAcceso.php`.

## 5.5 Verificación

- `tools/verificar.ps1` (SQLite) y la batería en MariaDB 10.4 temporal: 55 pruebas, 549 comprobaciones, correctas.
- En MariaDB: la migración se revierte y se vuelve a aplicar. Dos Superadministradores retirándose el rol a la vez: un cambio se aplica, el otro se rechaza y queda uno. Repetida tras las correcciones de revisión, con el mismo resultado.
- Pruebas en `tests/Feature/UsuariosTest.php` y `AutorizacionTest.php`. Migración: `database/migrations/2026_12_29_000001_add_debe_cambiar_desde_to_users_table.php`. El aviso de éxito del panel está en `resources/views/dashboard.blade.php`.
- Revisiones independientes de seguridad y calidad en dos pasadas. La primera encontró que la contraseña actual quedaba en la sesión si fallaba el formulario y que faltaba la regla de roles propios; corregido. La segunda no encontró bloqueos.
- Capturas de lista, ficha y cambio de contraseña a 1280 y 390 px.
- No se probó con teclado ni lector de pantalla reales.

## 5.6 Pendientes

| Pendiente | Cuándo |
|---|---|
| Deshabilitar, reactivar, eliminar y filtro por estado | Fase 5 |
| El cierre de sesiones exige `SESSION_DRIVER=database` | Revisar al desplegar |
| Algunos mensajes de validación salen en inglés | Falta instalar los textos en español |
| Sin aviso de cambios sin guardar en estos formularios | Mejora menor |
| Doble clic en «Restablecer» deja dos eventos; en «Crear cuenta» se pierde la temporal y hay que restablecer | Mejora menor |
| La ficha de un usuario hace dos consultas por rol a quien no es Superadministrador | Si hay muchos roles |
| Bcrypt ignora lo que pase de 72 bytes en contraseñas muy largas con acentos | Mejora menor |

## 5.7 Cómo revertir

Antes de revertir, invalidar las contraseñas temporales pendientes: sin la columna pasarían a ser permanentes. Después, `php artisan migrate:rollback --step=1` (comprobando que la última migración es la de esta fase) y restaurar los archivos.
