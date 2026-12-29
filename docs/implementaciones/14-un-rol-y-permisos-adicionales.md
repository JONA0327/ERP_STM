# 14. Un rol por usuario y permisos adicionales

Fecha: 29 de diciembre de 2026. Requisito: RF-R7 de [usuarios, roles y permisos](../especificaciones/usuarios-roles-permisos.md).

## 14.1 Qué había
Varios roles por usuario; sin permisos propios.

## 14.2 Qué se hizo
- La base impide un segundo rol (índice único). La ficha elige uno o ninguno.
- Tabla `user_permissions` y permiso `acceso.usuarios.asignar_permisos`.
- En la ficha, **Administrar permisos adicionales** (misma matriz que los roles; lo del rol aparece bloqueado). Pide contraseña y se audita.
- Los adicionales solo suman. Nadie se los da a sí mismo ni concede o retira lo que no tiene. Una cuenta con adicionales queda protegida de quien tenga menos.
- Se guarda lo marcado y lo que necesita; lo que ya da el rol no se duplica como propio.
- Se borran al eliminar o restaurar la cuenta y al pasar a Superadministrador. Al cambiar entre roles comunes se conservan.
- `erp:superadmin` sustituye el rol que tuviera la cuenta.

## 14.3 Pruebas
`PermisosUsuarioTest`. Se cambiaron pruebas de acceso que describían la regla anterior (dos roles). Ver el folio 15 para los totales.

## 14.4 Activar y revertir
`php artisan migrate` (se detiene si alguien tiene dos roles). Revertir: `migrate:rollback`; se niega si hay permisos adicionales concedidos.
