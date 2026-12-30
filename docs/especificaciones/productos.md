# Especificación funcional: Productos

**Trazabilidad vigente.** Conservar los 26 campos. Revisar `UsaLote` y `UsaPedimento` antes de aplicar la apertura. Un borrador permite cambios con revalidación. Desde el primer movimiento, incluida la apertura aplicada, o una factura vinculada, bloquear cambios a ambas banderas en el servidor y la interfaz aunque se agote el saldo. Permitir la edición autorizada de los demás campos. Ver [guía STM](../guia-stm.md).

Instrucciones del responsable del negocio (29 de diciembre de 2026). El diseño está en [el plan](../planes/productos.md). Las reglas generales están en `AGENTS.md`.

## Reglas dictadas (RP)

- **RP1** Conservar los 26 campos de la plantilla, sin excepción.
- **RP2** Trabajar por fases; avanzar solo cuando la anterior cumpla sus criterios y verificaciones.
- **RP3** Detenerse ante: decisión de negocio, operación destructiva, conflicto con lo aprobado, dependencia que cambie la arquitectura o bloqueo técnico.
- **RP4** Ponytail; Modern Web Guidance para la interfaz.
- **RP5** Aplicar seguridad, permisos, pruebas, auditoría y rendimiento.
- **RP6** No implementar todavía Existencias, Lotes ni Pedimentos.
- **RP7** Resumen breve al final de cada fase.
- **RP8** Al terminar: revisión integral y matriz de cumplimiento (requerimiento, estado, evidencia, prueba, resultado, pendientes). No declarar terminado sin comprobar el funcionamiento y los 26 campos.

## Los 26 campos

Tomados de `Plantilla_Productos.xlsx`, hoja `Productos`, en su orden. La plantilla no trae filas de datos.

| Col. | Campo | Validación en la plantilla |
|---|---|---|
| A | Categoria | Componente, Equipo, Accesorio, Grupo |
| B | No. Parte | |
| C | Descripcion | |
| D | Tipo de Equipo | |
| E | Familia | |
| F | Tamaño Reductor | |
| G | Relación | |
| H | KW-Motor | |
| I | Armazon-Motor | |
| J | Polos-Motor | |
| K | Brida | |
| L | Diametro de Salida | |
| M | Potencia Mecanica | |
| N | Potencia Termica | |
| O | Informacion adicional 1 | |
| P | Informacion adicional 2 | |
| Q | Informacion adicional 3 | |
| R | ClaveProdSAT | |
| S | ClaveUnidadSAT | |
| T | UsaLote | Sí, No |
| U | UsaPedimento | Sí, No |
| V | MonedaCostoCompra | |
| W | CostoCompra | |
| X | CostoCompraMXN | |
| Y | MonedaPrecioLista | |
| Z | PrecioLista | |

`UsaLote` y `UsaPedimento` se guardan como dato del producto; no crean lotes ni pedimentos (RP6).

## Decisiones confirmadas (29 de diciembre de 2026)

- **RP9** Categorías: las del sistema (Componente, Equipo, Accesorio, Grupo).
- **RP10** Los costos solo los ve quien tenga el permiso de costos; el precio de lista lo ve quien consulta productos.
- **RP11** Los productos se desactivan; no se borran.
- **RP12** Se incorpora la librería para cargar la plantilla nueva (`openspout/openspout`).

## Análisis de la plantilla anterior

Hoja `Inventario`, 819 productos. El archivo no se copia al proyecto porque contiene datos reales.

| Hallazgo | Consecuencia |
|---|---|
| Categorías: Componente 448, Equipo 158, Accesorio 146, Grupo 67 | Coinciden con la plantilla nueva |
| `Nombre del Grupo`: solo en los 67 grupos e idéntico a `Descripcion` | Quitarlo no pierde información |
| 3 `No. Parte` repetidos, cada uno en 2 productos distintos (variantes «P» y «FL») | Con número único, la segunda fila de cada uno se rechaza al importar. **Confirmar** |
| `Familia: …` escrito dentro de `Informacion adicional 1` (752 filas) | En la plantilla nueva va en la columna `Familia` |
| Existencias, en fabricación, en tránsito y total | Pertenecen al futuro módulo de Existencias (RP6) |

