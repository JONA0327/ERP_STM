# 6. Deshabilitar, reactivar y eliminar cuentas

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 5 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md). Sigue al [folio 5](5-usuarios-y-contrasenas.md).

No cambia la base de datos.

## 6.1 Qué había

Los estados existían en la base, pero no había forma de usarlos desde la pantalla y una cuenta deshabilitada todavía podía iniciar sesión.

## 6.2 Acciones en la ficha del usuario

| Acción | Efecto | Pide |
|---|---|---|
| Deshabilitar | No entra; se cierran sus sesiones; conserva roles e historial | Motivo |
| Reactivar | Vuelve con sus roles y una contraseña temporal nueva | — |
| Eliminar | Borrado lógico: sale de la lista y pierde sus roles; su correo no se reutiliza | Motivo |

- Todas piden contraseña confirmada y muestran un diálogo con «Cancelar» preseleccionado.
- La lista se puede filtrar por estado y la auditoría muestra el motivo.
- Restaurar y consultar eliminados llega en la fase 6. **Hasta entonces, eliminar no se puede deshacer desde la pantalla.**

## 6.3 Reglas

- Nadie se deshabilita ni se elimina a sí mismo, así que siempre queda un Superadministrador activo.
- La antiescalada del folio 5 se aplica también a estas acciones.
- Permiso nuevo `acceso.usuarios.deshabilitar`; eliminar usa `acceso.usuarios.eliminar`.
- Reactivar pide además el permiso de editar, porque entrega una contraseña.
- No se restablece la contraseña de una cuenta deshabilitada: se reactiva.
- En cada petición se expulsa a las cuentas que ya no están activas.

## 6.4 Archivos

- `app/Actions/Acceso/AdministrarUsuarios.php`, `app/Policies/UserPolicy.php`, `app/Http/Controllers/Acceso/UsuarioController.php`, `routes/web.php`, `config/permisos.php`.
- `app/Http/Middleware/ComprobarCuenta.php` (antes `ExigirCambioDeContrasena.php`), `bootstrap/app.php`.
- `resources/views/acceso/usuarios/` (nuevo `dialogo.blade.php`), `resources/views/acceso/auditoria.blade.php`.
- Pruebas: `tests/Feature/EstadosTest.php`.

## 6.5 Verificación

- `tools/verificar.ps1` (SQLite) y la batería en MariaDB 10.4 temporal: 63 pruebas, 649 comprobaciones, correctas.
- En MariaDB, con dos conexiones: dos Superadministradores actuando uno contra otro (deshabilitar/deshabilitar, eliminar/eliminar y deshabilitar/eliminar). En los tres casos se aplicó un solo cambio y quedó un Superadministrador activo. Esta prueba no está en el repositorio.
- En Edge sin ventana: el diálogo abre con «Cancelar» enfocado, no envía sin motivo y un doble clic envía una vez. Captura a 390 px.
- Revisiones independientes de seguridad y calidad. Corregido: un doble clic al reactivar podía perder la contraseña temporal, reactivar no exigía editar, se ofrecía restablecer en cuentas deshabilitadas y faltaban pruebas.
- No se probó con teclado ni lector de pantalla reales.

## 6.6 Pendientes

| Pendiente | Cuándo |
|---|---|
| Consultar y restaurar eliminados; retirar `users.rol` | Fase 6 |
| El cierre de sesiones exige `SESSION_DRIVER=database` | Revisar al desplegar |
| Si hay que volver a confirmar la contraseña, el motivo escrito se pierde | Mejora menor |
| Repetir «Eliminar» desde otra pestaña muestra «no encontrado» | Mejora menor |
| El diálogo de roles no usa todavía el componente común | Mejora menor |

## 6.7 Cómo revertir

Si ya hay cuentas deshabilitadas, el código anterior las volvería a admitir: antes hay que cambiarles la contraseña y borrar sus sesiones. Las eliminadas siguen sin entrar. Después, restaurar los archivos de esta fase.
