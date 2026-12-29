# Especificación funcional: usuarios, roles y permisos

Requisitos dictados por el responsable del negocio. El diseño propuesto está en [el plan](../planes/usuarios-roles-permisos.md). Las reglas generales de trabajo están en `AGENTS.md`.

## Roles (RF-R)

- **RF-R1** Control de acceso por roles y permisos (RBAC).
- **RF-R2** El único rol predeterminado y protegido es **Superadministrador**: acceso total, incluidos módulos futuros; no se puede eliminar ni modificar de forma que comprometa el sistema.
- **RF-R3** El sistema nunca se queda sin al menos un Superadministrador activo.
- **RF-R4** Los demás roles se crean desde la interfaz por usuarios autorizados; ninguno queda fijo en código (Compras, Ventas, Almacén, etc. son solo ejemplos).
- **RF-R5** Crear, editar, consultar, activar, desactivar y eliminar (bajo condiciones) roles; asignar permisos; ver usuarios de cada rol.
- **RF-R6** Evaluar varios roles por usuario antes de decidir.
- **RF-R7** (29 de diciembre de 2026, sustituye a RF-R6; implementado, [folio 14](../implementaciones/14-un-rol-y-permisos-adicionales.md)) Cada usuario tiene **un solo rol** y puede recibir **permisos individuales adicionales** a los de su rol.

## Permisos (RF-P)

- **RF-P1** Organizados por módulo, submódulo y acción, editados en una matriz de casillas.
- **RF-P2** Acciones iniciales: ver el módulo, consultar registros y detalles, crear, editar, eliminar.
- **RF-P3** Se podrán añadir acciones (autorizar, aprobar, cancelar, exportar, importar, imprimir, restaurar) solo cuando un requisito lo justifique.
- **RF-P4** Un módulo nuevo registra sus permisos con un mecanismo estándar, sin cambiar la lógica central; quedan desactivados para los roles ordinarios.
- **RF-P5** Definir dependencias, evitar contradicciones, mínimo privilegio y denegar por defecto.
- **RF-P6** Nadie delega privilegios que no puede conceder.
- **RF-P7** Los cambios se aplican de inmediato, sin permisos obsoletos en caché.
- **RF-P8** La autorización se aplica en servidor (rutas, controladores, operaciones y recursos); ocultar en la interfaz es solo experiencia de usuario.

## Usuarios (RF-U)

- **RF-U1** Crear, consultar, editar, asignar roles, deshabilitar, reactivar, eliminar y consultar el historial de eliminados.
- **RF-U2** *Activo:* accede según sus permisos.
- **RF-U3** *Deshabilitado:* no inicia sesión; sesiones y credenciales invalidadas; conserva historial; reactivable; visible con su estado.
- **RF-U4** *Eliminado:* sin acceso; fuera del listado ordinario; sin nuevas asignaciones; historial conservado y atribuible; consultable solo por autorizados.
- **RF-U5** Los registros de negocio conservan a su responsable. Sin borrado físico del historial ni cascadas que destruyan operaciones.
- **RF-U6** Distinguir eliminar la cuenta de eliminar definitivamente los datos personales. Definir reutilización de correo, restauración, conservación y protección de datos.

## Auditoría (RF-A)

- **RF-A1** Registrar al menos: alta y cambio de usuarios, cambios de roles, asignación y revocación de permisos, deshabilitar, reactivar, eliminar y cambios de configuración sensible.
- **RF-A2** Cada evento: responsable, acción, fecha y hora, registro afectado, valores anteriores y posteriores, motivo (cuando aplique).
- **RF-A3** Sin contraseñas, tokens, secretos ni datos sensibles innecesarios.
- **RF-A4** Protegida contra modificación o borrado no autorizado.
- **RF-A5** Un único mecanismo reutilizable por todos los módulos.

## Interfaz (RF-I)

Identidad visual consistente; permisos agrupados por módulo con submódulos desplegables; selección individual y por módulo con estado parcial; buscador; encabezados visibles; indicadores de estado; confirmación de operaciones sensibles; aviso de cambios sin guardar; teclado; diseño adaptable; sin saturación con muchos módulos.

## Pruebas mínimas exigidas

Acceso denegado sin permiso; deshabilitado pierde acceso; eliminado desaparece del listado; el historial conserva responsable; permiso revocado deja de valer; rol inactivo no concede; no se elimina al último Superadministrador activo; módulo nuevo restringido hasta autorizar; cambios administrativos auditados.
