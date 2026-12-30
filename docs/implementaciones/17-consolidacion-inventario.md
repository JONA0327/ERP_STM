# 17. Consolidación de Productos, apertura y Existencias

Pedida con [la plantilla de corrección](../prompts/corregir-inventario.md). Reglas en la [guía STM](../guia-stm.md).

## 17.1 Diagnóstico inicial
| Requisito | Antes | Riesgo |
|---|---|---|
| Bloquear UsaLote y UsaPedimento desde el primer movimiento | No existía | Trazabilidad inconsistente |
| Revalidar el borrador si cambian esas banderas | Parcial: la aprobación seguía valiendo si la situación del renglón no cambiaba | Aplicar algo no revisado |
| Fecha de embarque | No existía | PEPS imposible |
| Excel histórico (`INVENTARIO 2026`) | Solo plantilla propia, primera hoja | Captura manual y pérdida de origen |
| Identificador interno estable | El lote `INI` cambiaba al volver a cargar | Referencias rotas |
| 26 campos, No. Parte único, un almacén, apertura única, permisos, totales | Correcto | — |

## 17.2 Qué se corrigió
- **Banderas:** fijas desde la primera partida, aunque el saldo sea cero o la apertura se revierta. Se valida al editar y al importar; en el formulario quedan deshabilitadas con aviso. Las banderas forman parte de la aprobación.
- **Excel histórico:** si existe la hoja `INVENTARIO 2026` se lee solo esa; `RESERVA - OLD` no se abre. Se validan los encabezados de la fila 2 (K a Q, W y X). K es el saldo, cada fila es una partida, R a V se guardan en el borrador para conciliar.
- **Costos históricos:** W es el unitario y X el importe, marcados **provisionales** en la carga y en la consulta. Si X no cuadra con K × W se avisa; no se recalcula.
- **Fecha de embarque:** columna opcional de la plantilla (los archivos anteriores siguen cargando), aviso si falta, visible en carga y consulta. La consulta ordena las partidas por embarque y deja al final las que no la tienen. Se completa después con `inventario.existencias.completar_fecha`, contraseña y auditoría, sin tocar cantidades.
- **Lote interno:** `INI-corte-fila del Excel`.

## 17.3 Decisiones técnicas
- W y X se guardan como provisionales en vez de dejar la partida sin costo: conserva el valor para conciliar sin darlo por aprobado.
- Una fecha de embarque ya capturada no se puede cambiar: corregirla es una decisión pendiente.
- La regla de facturas se añadirá en `Producto::conTrazabilidadFija` cuando exista Facturación.

## 17.4 Base de datos
Migración `2026_12_29_000006_fecha_embarque_en_partidas`: columna `inventario_partidas.fecha_embarque`, opcional. Su reversa se niega si hay fechas capturadas. **Hay que ejecutarla antes de usar Existencias con este código.**

Una apertura aprobada con el código anterior debe volver a subirse y aprobarse.

## 17.5 Archivos
- Acciones de inventario: `LeeExcel`, `ImportarApertura`, `AplicarApertura`, `AdministrarProductos`, `ImportarProductos`.
- `Producto`, `Partida` (nuevo), `Auditoria`, `AppServiceProvider`, `ExistenciasController`, `routes/web.php`, `config/permisos.php`.
- Vistas de existencias y formulario de producto.
- Pruebas nuevas: `TrazabilidadTest`, `ExcelHistoricoTest`, `FechaEmbarqueTest`.

## 17.6 Pruebas
`tools/verificar.ps1`: 151 pruebas, pint y composer audit en verde. Las 151 también en MariaDB 10.4 temporal, con la migración aplicada, revertida y vuelta a aplicar. Datos inventados. Revisiones independientes de calidad y seguridad.

Sin verificar: el archivo histórico real (no se abrió), edición simultánea contra la aplicación en dos conexiones, teclado real y lector de pantalla.

## 17.7 Matriz final
| Requisito | Estado |
|---|---|
| 26 campos, No. Parte único | Cumplido y verificado |
| Bloqueo de banderas y revalidación | Corregido y verificado |
| Apertura sin compras, única, auditada y reversible | Cumplido y verificado |
| Excel histórico | Corregido y verificado con archivos sintéticos; falta probar el real |
| Fecha de embarque | Corregido y verificado |
| Totales consolidados, detalle, filtros y permisos | Cumplido y verificado |
| Aprobación contable de W y X | Pendiente de decisión de negocio |
| Fecha alternativa sin embarque, desempates, partidas bloqueadas | Pendiente de decisión de negocio |
| PEPS, salidas, facturación, prorrateo, IGI/DTA, varios pedimentos | Pendiente de módulo futuro |

## 17.8 Pendientes
- Un renglón sin No. Parte no puede entrar después de aplicar. En el histórico, un renglón de totales sin clave aparecería en espera: revisarlo en la vista previa.
- El archivo real puede pasar de 2 MB o de 100 columnas; se mide antes de subir los límites.
- Confirmar las variantes de números de parte P y FL antes de cargar.
- No hay historial de cargas anteriores en pantalla (EX12) ni conciliación de movimientos entre conteo y corte (EX6).
- Quien no puede consultar el inventario inicial no ve el aviso de renglones sin sumar.

## 17.9 Reversión
Revertir el código y conservar la columna. Las partidas aplicadas se deshacen con «Revertir».
