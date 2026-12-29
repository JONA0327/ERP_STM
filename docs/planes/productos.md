# Plan: Productos

**Estado: aprobado el 29 de diciembre de 2026; en implementación.**
Requisitos: [especificación](../especificaciones/productos.md).

## 1. Diseño propuesto

- Una tabla `productos` con los 26 campos, más activo, versión y fechas. Sin tablas de catálogo mientras no haga falta administrarlos.
- Se reutiliza lo existente: permisos en `config/permisos.php`, auditoría común, tabla paginada con búsqueda y filtros en el servidor, `<x-dialogo>`.
- Dinero en `decimal(14,4)`, nunca flotante.
- Permisos: `inventario.productos.{ver,consultar,crear,editar,desactivar,importar}` e `inventario.costos.{ver,consultar,editar}`.
- Los productos se desactivan; no se borran.
- Se usa la entrada «Productos» que ya está en el menú bajo Inventario.

## 2. Decisiones aplicadas

Confirmadas: RP9–RP12 de la especificación. El resto se aplica como se recomendó y se puede cambiar:

- Obligatorios: Categoria, No. Parte (único) y Descripcion.
- Campos técnicos como texto.
- «Grupo» es solo una categoría, sin composición.
- Monedas MXN, USD y EUR.
- `CostoCompraMXN` se captura; si la moneda es MXN se copia de `CostoCompra`.
- Claves SAT: solo se valida el formato.

## 3. Fases

| Fase | Contenido | Se acepta cuando |
|---|---|---|
| P1 | Tabla, modelo, permisos, auditoría | Los 26 campos se guardan y se leen; sin permiso, 403 |
| P2 | Lista, búsqueda, filtros, alta, edición, desactivar | Funciona a 360 px; consultas constantes; costos ocultos sin permiso |
| P3 | Importación de la plantilla | Vista previa y errores por fila; repetirla no duplica; los 26 campos se conservan |
| P4 | Revisión integral | Matriz de cumplimiento completa |

Fuera de alcance: Existencias, Lotes, Pedimentos, composición de grupos y tipo de cambio automático.
