# Plan: usuarios, roles y permisos

**Estado: fases 0 a 6 implementadas; las demás pendientes de autorización.**
Requisitos: [especificación](../especificaciones/usuarios-roles-permisos.md). Base revisada: Laravel 13.49, PHP 8.4. Revisado por los agentes de negocio, arquitectura, datos, seguridad y calidad (lectura estática, sin ejecutar pruebas); sus correcciones están incorporadas.

## 1. Diagnóstico

| Existe | Falta |
|---|---|
| Login, registro público, logout (closures en `routes/web.php`) | Estados de usuario y su gestión |
| Columna `users.rol` (`usuario`/`admin`) | Roles dinámicos y permisos |
| Regla `admin` repetida en ruta y menú | Autorización por operación |
| `users.ultima_conexion`, sesiones en BD (`.env.example`) | Auditoría |
| Menú con secciones vacías abiertas a cualquier usuario | Cambiar, restablecer y confirmar contraseña |

Riesgos actuales: el seeder crea un admin con contraseña `password`; registro abierto; login y registro comparten límite de intentos; contraseña sin validar como texto; correo sin normalizar en login.

La interfaz usa una plantilla comercial cuyos `style.css`, `auth.css`, `custom.js` y `loader.gif` **no están en Git**. Un clon se ve sin diseño.

## 2. Requisitos funcionales
RF-R, RF-P, RF-U, RF-A y RF-I de la especificación. Trazabilidad en la sección 14.

## 3. Requisitos no funcionales

- **Seguridad:** denegar por defecto, mínimo privilegio, revocación efectiva en la siguiente petición, CSRF, límites de intentos, sin secretos en auditoría ni errores.
- **Integridad:** llaves foráneas sin cascada sobre historial, transacciones, unicidad en la base.
- **Rendimiento:** listados paginados, sin N+1.
- **Mantenibilidad:** convenciones de Laravel, sin dependencias nuevas.
- **Usabilidad:** teclado, contraste AA, funcional a 360 px de ancho, textos en español.

## 4. Ambigüedades e inconsistencias

1. «Ver el módulo» y «consultar registros» se solapan. Propuesta: *ver* = entrar y verlo en el menú; *consultar* = listar y abrir registros.
2. Las cinco acciones iniciales no cubren deshabilitar, asignar roles ni restaurar. Propuesta: acciones propias, justificadas por RF-U.
3. «Acceso total» no puede incluir saltarse la integridad. El Superadministrador tiene todos los permisos, pero no puede borrar al último, editar la auditoría ni eliminarse a sí mismo.
4. Conservar la autoría choca con borrar datos personales (sección 8).
5. No está definido cómo recibe su contraseña una cuenta nueva ni cómo se recupera.
6. «Configuración sensible»: hoy no existe ninguna editable; la auditoría queda preparada.
7. No está definido bajo qué condiciones se elimina un rol.

## 5. Arquitectura recomendada

Monolito Laravel. Dominio **Acceso** (controladores, Form Requests, acciones); modelos en `app/Models`.

- **Catálogo de permisos en código** (`config/permisos.php`): cada entrada declara clave `modulo.submodulo.accion`, etiqueta y `depende`. Declarar no concede nada. **Roles y concesiones son dinámicos y viven en la base.** Se prueba: claves únicas, dependencias existentes y sin ciclos. Renombrar o retirar una clave exige migrar o borrar sus concesiones, para que no revivan.
- **Autorización nativa:** un `Gate::define` por entrada, rutas con `can:`, `@can` en vistas, Policies cuando haya reglas por registro.
- **Superadministrador:** `Gate::before` devuelve `true` solo si el usuario está activo, tiene el rol y la habilidad está en el catálogo; en otro caso `null`. Las invariantes viven en las acciones.
- **Sin caché compartida:** permisos cargados una vez por petición y descartados tras cualquier cambio.
- **Una sola regla antiescalada**, probada aparte y usada por todas las operaciones.
- **Acciones** (`app/Actions/Acceso`) para toda escritura de usuarios, roles y concesiones.

### Laravel nativo frente a Spatie Permission (8.6.7, compatible)

| | Gates + 3 tablas (recomendado) | `spatie/laravel-permission` |
|---|---|---|
| Ventaja | Ajustado a lo pedido; sin caché; claves obsoletas se ignoran | Muy probado y conocido |
| A programar | Relaciones y comprobación (poco) | Roles inactivos, rol protegido, dependencias, antiescalada |
| Costo | Lo mantenemos nosotros | Dependencia, permisos sincronizados en BD y caché que vigilar |

Antiescalada, último Superadministrador, estados y auditoría se programan igual con ambos. Reconsiderar Spatie si hicieran falta permisos por usuario, por empresa o varios guards.

### Uno o varios roles por usuario

| | Varios (recomendado) | Uno |
|---|---|---|
| Ventaja | Compras + Almacén se combinan sin duplicar roles | Más simple de explicar y auditar |
| Desventaja | El permiso efectivo es la suma; hay que mostrarlo | Multiplica roles combinados |

Se suman, sin reglas de denegación.

### Dependencias entre permisos

`crear`, `editar`, `eliminar` → `consultar` → `ver`. Cada acción adicional declara la suya. Marcar arrastra lo necesario; desmarcar quita lo que dependía. El servidor lo aplica antes de validar la antiescalada.

### Reglas antiescalada (quien no es Superadministrador)

Se comparan los permisos **almacenados**, incluidos los de roles inactivos y cuentas deshabilitadas, antes y después de la operación.

1. Solo agrega o quita permisos que posee.
2. Solo asigna, retira, activa, desactiva, edita o elimina roles cuyos permisos sean un subconjunto de los suyos.
3. Solo edita, restablece, deshabilita, reactiva, elimina o restaura usuarios cuyos permisos sean un subconjunto de los suyos.
4. No actúa sobre sus propios roles ni sobre los roles que tiene asignados.
5. Solo un Superadministrador gestiona a otro Superadministrador o asigna ese rol.

El rol Superadministrador no se renombra, edita, desactiva ni elimina por nadie. Nadie se deshabilita ni se elimina a sí mismo.

### Concurrencia

- Toda escritura de Acceso, incluida la consola, **bloquea primero la fila del rol Superadministrador**; después relee actor y permisos y cuenta los superadministradores activos con lectura bloqueante. Serializa la administración, que es poco frecuente.
- Matriz: `UPDATE roles SET version = version + 1 WHERE id = ? AND version = ?`; si no cambia una fila, se informa conflicto.
- La matriz aplica **diferencias**: las casillas deshabilitadas no se envían, y sincronizar borraría permisos ajenos.
- Repetir una operación (doble clic) no falla ni duplica eventos.

## 6. Modelo entidad-relación

```mermaid
erDiagram
    USERS ||--o{ ROLE_USER : tiene
    ROLES ||--o{ ROLE_USER : asignado
    ROLES ||--o{ ROLE_PERMISSIONS : concede
    USERS |o--o{ AUDITORIAS : realiza

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        timestamp debe_cambiar_desde
        timestamp deshabilitado_at
        timestamp deleted_at
        timestamp ultima_conexion
    }
    ROLES {
        bigint id PK
        string nombre UK
        string clave UK "nullable, superadmin"
        string descripcion
        boolean activo
        int version
    }
    ROLE_USER {
        bigint user_id PK, FK
        bigint role_id PK, FK
    }
    ROLE_PERMISSIONS {
        bigint role_id PK, FK
        string permiso PK
    }
    AUDITORIAS {
        bigint id PK
        bigint actor_id FK "nullable"
        string accion
        string sujeto_tipo
        bigint sujeto_id "nullable"
        json antes
        json despues
        string motivo "nullable"
        timestamp created_at
    }
```

- Correo y nombre de rol se guardan normalizados; la unicidad incluye a los eliminados.
- `clave` única garantiza un solo rol protegido; se inserta en la migración.
- Llaves foráneas restrictivas, sin cascada. `actor_id` nulo en consola.
- `sujeto_tipo` usa un mapa fijo de nombres (morph map), para que renombrar clases no rompa el historial.

**Migración de `users.rol`:** la columna se conserva sin uso y se retira en una migración posterior. **Ningún admin se promueve automáticamente** (el de prueba tiene contraseña `password`): el primer Superadministrador se designa por consola. Si hubiera datos reales, se revisa cada cuenta antes. Se actualizan `routes/web.php`, el layout del panel, `DatabaseSeeder` y las pruebas.

## 7. Matriz de permisos de ejemplo

Ilustrativa; los roles reales los creas tú. El Superadministrador no usa matriz.

| Submódulo / acción | Administrador (ej.) | Compras (ej.) |
|---|---|---|
| Usuarios: ver, consultar | ✔ | — |
| Usuarios: crear, editar, deshabilitar, asignar roles | ✔ | — |
| Usuarios: eliminar | — | — |
| Roles: ver, consultar | ✔ | — |
| Roles: crear, editar, eliminar | — | — |
| Eliminados: ver, consultar, restaurar | — | — |
| Auditoría: ver, consultar | — | — |
| Proveedores (futuro) | — | ✔ al concederlo |

Las secciones vacías del menú no registran permisos hasta construirse; mientras tanto tienen un Gate propio que solo pasa el Superadministrador.

## 8. Estados y usuarios eliminados

| Estado | Entra | En listado | Admite roles | Vuelve con |
|---|---|---|---|---|
| Activo | Sí | Sí | Sí | — |
| Deshabilitado | No | Sí | Sí, no conceden nada | Reactivar |
| Eliminado | No | No | No | Restaurar |
| Anonimizado | No | No | No | No vuelve |

«Superadministrador activo» = ni deshabilitado ni eliminado.

| Alternativa | Integridad | Privacidad | Mantenimiento |
|---|---|---|---|
| Soft Delete | Referencias intactas | Datos permanecen | Mínimo, nativo |
| Tabla de eliminados | Mover filas rompe referencias | Igual | Duplica esquema |
| Identidades históricas | Sólida | Separa datos | Cada módulo referencia dos tablas |
| Anonimización | Referencias intactas | Borra datos personales | Irreversible |
| Borrado físico | Rompe el historial | Máxima | Solo sin referencias |

**Recomendación:** Soft Delete para eliminar la cuenta; **anonimización** como eliminación definitiva de datos personales, implementada solo cuando confirmes la política y la obligación legal. La fila y su `id` nunca se borran.

Políticas propuestas:

- **Deshabilitar y eliminar:** borran sesiones, rotan `remember_token` y borran tokens de recuperación. Cambiar contraseña o correo, igual.
- **Eliminar:** además retira roles (quedan en auditoría).
- **Reactivar:** conserva roles y exige contraseña nueva.
- **Restaurar:** vuelve deshabilitada, sin roles.
- **Correo:** no se reutiliza mientras la cuenta exista; un alta con correo de un eliminado se rechaza. Al anonimizar pasa a `anon-{id}@invalid` y se libera.
- **Eliminar un rol:** solo si no tiene usuarios (también deshabilitados); el nombre puede reutilizarse.
- **Anonimizar:** solo eliminados y solo Superadministrador; reemplaza nombre y correo, depura esos datos en `antes`, `despues` y `motivo`, y se vuelve a aplicar si se restaura un respaldo.
- **Documentos futuros:** cada módulo decide si copia el nombre del responsable por obligación legal.

## 9. Auditoría

- Una tabla y un solo punto de registro, llamado desde las acciones **en la misma transacción**: si no se registra, el cambio no ocurre. Explícito, porque los observadores no ven tablas pivote.
- Lista blanca de campos; nunca contraseñas ni tokens. No se guarda IP (no la pediste y es dato personal).
- Sin rutas de edición ni borrado; el modelo los rechaza. En producción el usuario de BD no puede borrar ni actualizar la tabla. Si se aprueba anonimizar, se permite actualizar solo `antes`, `despues` y `motivo`, y la depuración queda registrada.
- Eventos: los de RF-A1, restauración y primer Superadministrador.
- Motivo obligatorio al deshabilitar, eliminar, restaurar y anonimizar.

## 10. Interfaces

- **Usuarios:** tabla paginada, búsqueda y filtros por estado y rol en el servidor, estado con texto además de color. Alta y edición en página propia.
- **Roles:** lista con estado y número de usuarios; detalle con usuarios asociados.
- **Matriz:** un `<details>` por módulo, cerrado si hay muchos; tabla submódulo × acción con encabezados fijos; casilla de módulo con estado parcial; buscador que no pierde marcas; permisos no delegables deshabilitados con explicación.
- **Seguridad de uso:** `<dialog>` nativo con foco en «Cancelar» y motivo; aviso al salir con cambios sin guardar.
- **Técnica:** Blade, HTML nativo y un archivo JavaScript propio; sin Livewire, Alpine ni jQuery nuevo. Colores y Bootstrap 4.1 actuales. Guías de `modern-web-guidance`: `responsive-table`, `dialog`, `forms`, `checkbox`.

## 11. Seguridad

- Middleware que expulsa en cada petición a cuentas no activas.
- Login solo para cuentas activas, mismo mensaje en todos los fallos. Límite propuesto: 5 por minuto por correo e IP y 20 por IP; respuesta 429.
- Contraseña temporal: caduca a las 72 h; mientras esté pendiente solo se puede cambiarla o salir.
- `password.confirm` (requiere crear su ruta y vista) antes de asignar roles, guardar permisos, activar roles, reactivar, restaurar, eliminar, cambiar correo o restablecer contraseñas. Con límite de intentos.
- Primer Superadministrador por consola, pidiendo la contraseña.
- Prueba que recorre las rutas protegidas y falla si alguna no declara permiso.
- `clave`, estados y roles nunca por asignación masiva.

## 12. Rendimiento y escalabilidad

- Claves compuestas en pivotes e índice en `role_user.role_id`.
- Auditoría: índices `(sujeto_tipo, sujeto_id, created_at)`, `(actor_id, created_at)` y `created_at`.
- Listados con `with` y `withCount`.
- Caché, colas o archivado solo cuando una medición lo pida.

## 13. Dependencias

Ninguna nueva. Las pruebas de concurrencia necesitan el motor de producción con dos conexiones; SQLite no sirve para eso.

## 14. Fases

Cada fase termina con `tools/verificar.ps1`, revisión de calidad y seguridad, evidencias y tu autorización para la siguiente.

| Fase | Contenido | Cubre | Se acepta cuando |
|---|---|---|---|
| **0. Base segura** | Riesgos de la sección 1; cerrar el registro público | — | `/register` responde 404; seeder en `production` no crea admin; 429 con los límites definidos; contraseña mal formada da validación; correo con mayúsculas entra |
| **1. Núcleo** | Tablas y columnas de estado, catálogo, Gates, auditoría, comando de Superadministrador | R1, R2, P2, P4, P5, P7, P8, A2–A5 | Sin permiso 403; rol inactivo no concede; módulo nuevo denegado; auditoría sin secretos y su fallo revierte |
| **2. Roles** | Regla antiescalada, CRUD, activar, eliminar, usuarios del rol, visor de auditoría | R4, R5 | Rol protegido intocable; con usuarios no se elimina; cada cambio visible en auditoría |
| **3. Matriz** | Permisos por rol | P1, P3, P6, I | Dependencias en servidor; no delega lo ajeno; dos guardados: uno gana; 30 módulos sintéticos con búsqueda; teclado y 360 px |
| **4. Usuarios** | Alta, edición, contraseñas, asignar roles | U1, U2, R6 | Temporal obliga a cambiar y caduca; antiescalada en cada operación |
| **5. Estados** | Deshabilitar, reactivar, eliminar, sesiones | R3, U3–U5 | Sesión y «Recordarme» caen; último Superadministrador protegido con dos conexiones; no autoeliminarse |
| **6. Historial** | Eliminados y restaurar; retirar `users.rol` | U1, U4, U6 | Solo autorizados; restaurada sin roles; historial atribuible |
| **7. Anonimización** | Solo tras las decisiones 5 y 6 | U6 | Ni nombre ni correo en ningún campo; historial por `id` intacto |

El requisito A1 (qué se audita) se cumple y se prueba en la fase donde nace cada operación.

**Reversión:** ejecutar `down()` antes de `git revert`. Con cuentas ya deshabilitadas o eliminadas, invalidar primero sus contraseñas y sesiones para que el código anterior no las readmita. Con datos reales, respaldo previo: revertir pierde asignaciones e historial.

## 15. Pruebas

| Regla | Positivo | Negativo o límite |
|---|---|---|
| Permisos | Con permiso, 200 | Sin permiso o sin rol, 403, por URL y por POST |
| Varios roles | Suman | El inactivo no suma |
| Revocación | — | Siguiente petición 403; revocar mientras delega, rechazado |
| Rol protegido | Acceso total | POST directo para editarlo falla, incluso siendo Superadministrador |
| Último Superadministrador | Con dos, se retira uno | Con uno: no eliminar, deshabilitar ni quitar rol; retiros cruzados dejan uno |
| Antiescalada | Delega lo propio | Activar, reactivar o restaurar algo con permisos ajenos: 403 |
| Matriz | Guarda diferencias | Casillas no delegables se conservan; versión vieja da conflicto |
| Estados | Reactivado entra con clave nueva | Sesión, «Recordarme» y login anteriores fallan |
| Eliminados | Autorizado ve el historial | No sale en listado; correo no reutilizable; borrado físico bloqueado |
| Contraseñas | Cambio propio | Temporal vencida rechazada; sin `password.confirm` no hay escritura |
| Auditoría | Un evento por cambio, con motivo | Sin contraseñas; no editable; doble envío no duplica |
| Módulo nuevo | Superadministrador accede | Rol ordinario denegado hasta concederlo |

Además: CSRF, recorrido de rutas protegidas y número de consultas constante en listados.

## 16. Decisiones

**Aprobadas por el responsable del negocio**

1. Se cierra el registro público. Hasta la fase 4, las cuentas nuevas solo se crean por consola.
2. Varios roles por usuario.
3. Una sola empresa; sin permisos por sucursal o almacén en este alcance.
4. Hay una base de datos de un sistema anterior de inventario, sin uso real, que solo contiene productos. Existe un Excel para volver a cargarlos, así que no hay que migrar usuarios ni datos. No se borra esa base sin autorización expresa.

5. El motor es **MariaDB**. Las pruebas de concurrencia se ejecutan contra MariaDB.

**Avance:** fase 0 ([folio 1](../implementaciones/1-base-segura.md)) y fase 1 ([folio 2](../implementaciones/2-nucleo-de-acceso.md)). La regla antiescalada pasó de la fase 1 a la 2. Fase 2 en el [folio 3](../implementaciones/3-gestion-de-roles.md) fase 3 en el [folio 4](../implementaciones/4-matriz-de-permisos.md) fase 4 en el [folio 5](../implementaciones/5-usuarios-y-contrasenas.md) fase 5 en el [folio 6](../implementaciones/6-estados-de-cuenta.md) y fase 6 en el [folio 7](../implementaciones/7-historial-de-eliminados.md). Sin servidor de correo: contraseñas temporales entregadas en persona.

Aprobado además: las reglas antiescalada sobre roles, eliminar un rol solo sin usuarios y auditoría visible solo al Superadministrador mientras no se conceda.

La carga de productos desde el Excel queda para el módulo de productos, fuera de este plan.

**Antes de las fases 2 a 6**

| # | Pregunta | Recomendación |
|---|---|---|
| 5 | ¿Apruebas las políticas de la sección 8 (estados, correo, restauración, roles)? | Sí |
| 6 | ¿Qué ley de datos personales y plazo de conservación aplican? | Consultarlo; sin borrado automático mientras tanto |
| 7 | ¿Hay servidor de correo? Define cómo se entrega y recupera la contraseña | Sin correo: temporal y restablecimiento por administrador. Con correo: invitación y recuperación |
| 8 | ¿Acciones propias para deshabilitar, asignar roles y restaurar, y separar ver de consultar? | Sí |
| 9 | ¿Apruebas las reglas antiescalada y prohibir autoeliminarse? | Sí |
| 10 | ¿Auditar inicios de sesión, incluidos fallidos? (sin guardar en claro el correo fallido) | Aplazar; no lo pediste como mínimo |
| 11 | ¿Quién ve la auditoría? | Solo Superadministrador hasta que lo concedas |
| 12 | ¿Plantilla comercial se conserva? ¿Repositorio privado? | Privado; conservarla si la licencia lo cubre |

Supuestos: sin API ni app móvil.
