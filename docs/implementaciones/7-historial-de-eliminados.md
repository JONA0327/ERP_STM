# 7. Historial de cuentas eliminadas

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 6 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 6](6-estados-de-cuenta.md).

**Cambia la base de datos:** quita la columna `users.rol`. Hay que ejecutar `php artisan migrate`.

## 7.1 Qué había

Las cuentas eliminadas desaparecían de la pantalla y no se podían recuperar. Quedaba sin uso la columna `users.rol` del sistema anterior.

## 7.2 Pantalla de eliminados

En **Administración → Eliminados**: nombre, correo, fecha de baja, quién la eliminó, motivo y roles que tenía, 20 por página. Quien puede consultar esta pantalla ve esos datos aunque no tenga acceso a la auditoría.

## 7.3 Restaurar

- Pide motivo y contraseña confirmada.
- La cuenta vuelve **deshabilitada y sin roles**. Para que entre hay que reactivarla y darle roles.
- A quien fue Superadministrador solo lo restaura un Superadministrador.
- Permisos nuevos: `acceso.eliminados.ver`, `consultar` y `restaurar`.

## 7.4 Protección del historial

Una cuenta no se puede borrar físicamente desde la aplicación (`forceDelete` del modelo está bloqueado). Un borrado directo por consulta no pasa por ese bloqueo; no hay código que lo haga.

## 7.5 Archivos

- `app/Actions/Acceso/AdministrarUsuarios.php`, `app/Policies/UserPolicy.php`, `app/Http/Controllers/Acceso/UsuarioController.php`, `app/Models/User.php`, `routes/web.php`, `config/permisos.php`.
- `resources/views/acceso/usuarios/` (`eliminados.blade.php`, `dialogo.blade.php`, `show.blade.php`), `resources/views/components/layouts/dashboard.blade.php`.
- Migración `database/migrations/2026_12_29_000002_drop_rol_from_users_table.php`.
- Pruebas: `tests/Feature/EliminadosTest.php`.

## 7.6 Verificación

- `tools/verificar.ps1` (SQLite) y la batería en MariaDB 10.4 temporal: 70 pruebas, 713 comprobaciones, correctas.
- En MariaDB la migración se aplica, se revierte y se vuelve a aplicar.
- Capturas a 1280 y 360 px; en Edge sin ventana el diálogo abre con «Cancelar» enfocado y la página no desborda.
- Revisiones independientes de seguridad y calidad. Corregido: consultas de más por fila, una prueba de autoría que pasaba sin comprobar nada, restaurar a un ex Superadministrador, un mensaje falso al repetir y botones sin nombre distinguible.
- No se probó con teclado ni lector de pantalla reales, ni dos restauraciones simultáneas.

## 7.7 Pendientes

| Pendiente | Cuándo |
|---|---|
| Anonimizar datos personales | Fase 7: faltan la ley aplicable y el plazo de conservación |
| Textos de validación en español | Mejora menor |

## 7.8 Cómo revertir

`php artisan migrate:rollback --step=1` devuelve la columna `rol` con `usuario` para todos: **los valores anteriores no se recuperan**. Con datos reales, respaldar antes. Después, restaurar los archivos de esta fase.
