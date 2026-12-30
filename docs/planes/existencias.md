# Plan: Existencias (apertura de inventario)

Requisitos: [especificación](../especificaciones/existencias-apertura.md) (EX1–EX17). Estado: **fases 1 a 4 implementadas** (folios [13](../implementaciones/13-existencias-borrador.md) , [15](../implementaciones/15-existencias-aplicar.md) y [16](../implementaciones/16-existencias-consulta.md)); falta el ensayo de carga real. No hay inventario real cargado.

Base: informes de negocio, arquitectura, datos y seguridad (solo lectura) y análisis del archivo de referencia. Sin datos reales: el repositorio es público.

Consultar los [acuerdos de STM](../especificaciones/flujo-stm-2026-12-28.md). STM opera con un almacén. Antes de activar PEPS, incorporar la fecha de embarque a las partidas históricas o vincularlas a un embarque fechado. La plantilla actual no aporta esa fecha de forma explícita.

## 1. Objetivo y límites

Cargar **una sola vez** el inventario auditado, con su antigüedad y costo, sobre una estructura que después reciban las compras.

No se crea todavía: órdenes de compra, SO, embarques, packing list, recepciones, facturas, cuentas por pagar, proveedores, almacenes, tablas de lotes o pedimentos, salidas, PEPS, ajustes, cierres mensuales, columna de existencia en `productos`, colas ni caché. Tampoco se dan de alta productos automáticamente ni se editan celdas en pantalla: se corrige el Excel y se vuelve a subir.

## 2. Arquitectura

Cuatro tablas nuevas; `productos` no cambia. Llaves foráneas con `restrictOnDelete`.

| Tabla | Contenido | Protecciones en la base |
|---|---|---|
| `inventario_aperturas` | Estado, alcance, fecha de conteo y de corte, archivo y su SHA-256, hash del contenido aprobado, versión, responsables y horas, observaciones | `alcance_aplicado` único (solo se llena al aplicar: no puede haber dos aperturas vigentes) |
| `inventario_apertura_filas` | Borrador y trazabilidad: celdas originales (incluidos EUR, depreciación, X y documentos opcionales), producto asignado, exclusión con motivo | Única (apertura, hoja, fila) |
| `inventario_partidas` | Producto, origen, lote, pedimento, fecha de aduana (o solo año), factura y su fecha, cantidad e importe originales y disponibles, origen del costo | Una fila no crea dos partidas; cantidad disponible entre 0 y la original |
| `inventario_movimientos` | Solo se inserta: tipo, cantidad e importe con signo, fecha efectiva, usuario, movimiento que revierte | Clave de idempotencia única |

Reglas:
- Dinero: el importe X se guarda en **centavos (entero)** para conciliar el archivo y el unitario W con más decimales. La aprobación contable de ambos como valores definitivos de apertura sigue pendiente. No se suman decimales flotantes.
- El consolidado se calcula sumando partidas; no se guarda un total por producto.
- No se fusionan partidas parecidas: el archivo tiene grupos idénticos con costos distintos (EX9).
- Lectura segura del Excel: se extrae de `ImportarProductos` y se reutiliza. Aquí las filas sí se guardan, porque aprobar y aplicar ocurren después.
- Aplicar: cada aplicación (la inicial o la de renglones que estaban en espera) es una sola transacción, todo o nada, con el bloqueo `conAcceso` ya usado. Mientras dura, otras escrituras esperan.
- El archivo aplicado se conserva en disco privado y entra en el respaldo.
- Fechas: se trabaja con la zona horaria del negocio (la aplicación está en UTC); se rechazan fechas imposibles.
- Las restricciones de cantidad y alcance se prueban en **MariaDB**, con dos conexiones; SQLite no basta.
- Compras futuras: usan las mismas partidas y movimientos, añadiendo su referencia a la recepción.

### Pantalla y plantilla (EX2b)

La pantalla **Inventario → Existencias** tiene: descargar plantilla, cargar, simular, aprobar/aplicar y consultar.

La plantilla la genera el sistema con los productos vigentes. Columnas: No. Parte, Descripcion, Categoria (ya llenas), Cantidad contada, Lote o embarque, Pedimento, Fecha de aduana, Folio de factura, Fecha de factura, Costo unitario EUR, Costo unitario MXN original, Costo unitario MXN de apertura, Reservado (Si/No), Observaciones.

- Un renglón por lote; para varios lotes se copia el renglón del producto.
- Renglón sin cantidad: se ignora.
- El importe lo calcula el sistema (cantidad × costo de apertura); sustituye a la columna X del archivo anterior, así que su total puede diferir por redondeo.
- Sin permiso de costos no se muestran importes ni se puede cargar; la plantilla trae esas columnas vacías.
- Un producto que no está en el catálogo se da de alta antes en Productos.

### Productos sin alta: en espera (EX2c)

- El renglón se guarda con estado **en espera**, se muestra como advertencia y no crea partida ni suma existencia o valor. Los demás renglones sí se pueden aprobar y aplicar.
- Cuando el producto se da de alta (mismo No. Parte), el renglón aparece como **listo**. Quien puede aprobar lo aplica; entra a la misma apertura, con la misma fecha de corte, su antigüedad real y origen `INVENTARIO_INICIAL`. No es una segunda apertura y no puede entrar dos veces.
- Antes de aplicarlo se confirma que la cantidad contada sigue siendo correcta: mientras esperó, el sistema no registró sus movimientos.
- Renglón sin No. Parte: no puede entrar; se completa en el Excel antes de aplicar.
- La pantalla muestra cuántos renglones hay en espera, cuántas piezas y permite descargarlos.

## 3. Permisos y auditoría

- `inventario.existencias.{ver,consultar}` e `inventario.apertura.{ver,consultar,cargar,aprobar,aplicar,revertir}`, todos denegados por defecto.
- Importes visibles solo con `inventario.costos.consultar`, también en vista previa y descargas. Cargar y aprobar lo requieren.
- Confirmar contraseña para aprobar, aplicar y revertir.
- La aprobación vale para ese contenido exacto; si cambia, se vuelve a aprobar.
- Auditoría por carga, reemplazo, exclusión, aprobación, rechazo, aplicación, reversión y descarga, con totales, SHA-256 y motivo. La descarga de observaciones registra archivo, SHA-256 y versión; la de la plantilla vacía no se audita.

## 4. Fases

Cada fase empieza con una prueba, termina con `tools/verificar.ps1`, revisión de calidad y seguridad, y su documento en `docs/implementaciones/`. Datos sintéticos siempre.

| Fase | Entrega | Criterios de aceptación |
|---|---|---|
| 0. Decisiones | Sin código. Respuestas de la sección 5, plantilla de columnas fija | Decisiones por escrito |
| 1. Base | Tablas, permisos, auditoría | La base rechaza saldo negativo, saldo mayor al original, dos aperturas vigentes y fila repetida |
| 2. Borrador y simulación | Pantalla, descargar plantilla con los productos, cargar, reemplazar, simular, descargar errores | 1–4, 9, 10, 13, 14. No escribe partidas ni movimientos |
| 3. Aprobar, aplicar, revertir | Las tres juntas, antes de cargar datos reales | 5–8, 11, 12, 22, 25. Renglón sin producto no suma; tras el alta entra una sola vez. Fallo a mitad no deja nada; reversión con contramovimientos, solo sin movimientos posteriores (estado `revertido`, nuevo respecto a EX11) |
| 4. Consulta | Detalle por partida y consolidado, filtro por origen, pendientes | 16–18, 24. Renglones en espera visibles |
| Ensayo | Carga real en una copia y conciliación contra el archivo; después, respaldo y carga definitiva | Cantidad y valor cuadran con el archivo menos exclusiones y renglones en espera; cada paso con autorización |

Para fases futuras: resolver costos y fechas faltantes (15), PEPS y salidas (19), recepciones y tránsito (20, 21), facturación (23).

## 5. Decisiones y propuestas

| # | Pregunta | Propuesta |
|---|---|---|
| 1 | La columna W es costo ya depreciado, distinto del original en parte de las filas. ¿Cuál es el costo de apertura? | W, con aprobación escrita de contabilidad; conservar ambos |
| 2 | Hoja `RESERVA - OLD` | **Resuelto.** Excluirla de lectura de partidas, totales, incidencias y conciliación. Conservar el campo Reservado de la plantilla propia. |
| 3 | Unas 300 claves con saldo no están en el catálogo | **Resuelto (EX2c):** quedan en espera hasta su alta |
| 4 | Filas con saldo y sin clave | En espera hasta asignarles producto |
| 5 | Filas sin costo, fecha o pedimento | Entran con el dato vacío (nunca cero), marcadas y sin poder salir hasta resolverlas |
| 6 | Fecha que solo es un año; pedimento «N/A» | No inventar fecha; «N/A» es pendiente si el producto exige pedimento |
| 7 | ¿Un almacén o varios? | **Resuelto.** Un solo almacén y un único alcance de apertura. Cambiar el nombre no habilita otra apertura. |
| 8 | Banderas de lote y pedimento | Revisar antes de aplicar. No inferirlas. Revalidar el borrador si cambian. Bloquear su edición desde el primer movimiento o factura vinculada, incluso con saldo agotado. |
| 9 | ¿Quien carga puede aprobar? | **Resuelto:** lo decide el permiso. Quien tenga `apertura.aprobar` puede aprobar, aunque haya cargado; se pide contraseña y queda registrado quién hizo cada paso |
| 10 | Lote sin referencia | Un identificador `INI-…` por fila, salvo que el Excel identifique el embarque |
| 11 | Fecha de conteo, fecha de corte, archivo definitivo | Corte = cierre del día del conteo, sin mover mercancía |

La apertura conserva lote y pedimento por partida. Los embarques nuevos deberán poder relacionarse con varios pedimentos y sus cantidades, sin duplicar el saldo.

## 6. Riesgos

- **Existencia incompleta mientras haya renglones en espera:** el total del sistema será menor que el del archivo. Lo excluido a propósito no puede entrar después.
- **El catálogo incompleto** es probablemente la tarea más grande y el archivo de inventario no trae todos los campos del producto.
- **Doble conteo** si entra o sale mercancía sin respetar el corte.
- **Volumen:** el archivo se acerca al límite actual de 2000 filas; hay que subirlo para este flujo y medir tiempo, memoria y tamaño.
- **Repositorio público:** conviene ignorar `*.xlsx` salvo la plantilla vacía.

## 7. Reversión

Fase 1: la migración solo agrega tablas y su reversa se niega si hay partidas. Borradores: se pueden borrar. Apertura aplicada: reversión por contramovimientos, sin borrar historial. Antes de la carga real: respaldo de base y archivos.

Antes de implementar conviene confirmar en Git el módulo Productos, que sigue sin confirmar.
