# Especificación funcional: Existencias (apertura e inventario operativo)

**Alcance confirmado.** Un almacén. El usuario elige el corte. En el formato histórico procesar solo `INVENTARIO 2026`, encabezados en fila 2. Excluir `RESERVA - OLD` incluso de los totales y las incidencias. La plantilla de conteo propia sigue siendo un formato distinto. Ver [guía STM](../guia-stm.md).

Actualización crítica de reglas dictada por el responsable del negocio el 29 de diciembre de 2026. El diseño está en [el plan](../planes/existencias.md).

**Contexto complementario.** El [borrador de acuerdos de STM](flujo-stm-2026-12-28.md) reúne las reglas de compras, lotes, pedimentos, facturación y PEPS de la reunión. Las decisiones pendientes requieren confirmación antes de implementarse.

No se copian aquí datos reales (el repositorio es público).

## 1. Orígenes
- **EX1** Un solo inventario y un solo módulo. Dos entradas: apertura (inventario histórico) y operación (compras nuevas). No se duplica el catálogo. La diferencia está en el origen, los documentos y los movimientos.

## 2. Apertura
- **EX2** Se carga desde un Excel autorizado tras una auditoría física y documental. El archivo de referencia (`INVENTARIO NOVIEMBRE 2026.xlsx`, fuera del proyecto) solo sirve para analizar; el definitivo puede ser otro. Se elige archivo y fecha de corte.
- **EX3** La apertura no exige orden de compra, SO, packing list, consignación, compra, gastos, integración de costos, cuentas por pagar ni PDF. Se registran opcionalmente si existen. No se inventan documentos, compras ni obligaciones. Las restricciones documentales futuras (en especial de facturación) se mantienen.

- **EX2b** (aclaración del 29 de diciembre de 2026) La plantilla de existencias parte de los productos ya cargados en Productos; se llena sobre ella lo contado. El módulo tiene su pantalla de Existencias.

- **EX2c** (regla del 29 de diciembre de 2026) Un renglón cuyo producto no está dado de alta se marca como advertencia, no se suma a las existencias y queda en espera hasta que el producto se dé de alta. No bloquea a los demás.

## 3. Operación posterior
- **EX4** Flujo: orden de compra, SO, lote o embarque, packing list, factura del proveedor, recepción física, consignación o compra directa, existencias, pedimento, costos, cuentas por pagar. Las etapas pueden ocurrir en fechas distintas; productos nacionales, otros proveedores y productos sin lote o pedimento son excepciones. «Cargar inventario inicial» no sirve para meter compras posteriores.

## 4. Corte y transición
- **EX5** Al cargar se indica fecha de corte, archivo, almacén o alcance, observaciones y responsable. Propuesta: el saldo incluye todo hasta el cierre de ese día; lo posterior es operación. No se asumen fechas. Son distintas las fechas de corte, carga, aprobación, aplicación, lote, aduana, factura y recepción. La apertura no cambia la antigüedad real.
- **EX6** Conciliación entre el conteo y el corte: físico auditado + entradas posteriores − salidas posteriores ± ajustes autorizados = saldo de apertura. Nada se cuenta dos veces ni desaparece.
- **EX7** La mercancía en tránsito no es existencia. Se distinguen los saldos físicos de los documentos abiertos, que pueden migrarse de forma controlada; no se reconstruyen documentos cerrados. Se valida qué ya se recibió y qué falta.

## 5. Modelo
- **EX8** Cada partida y movimiento tiene procedencia. Iniciales: `INVENTARIO_INICIAL`, `RECEPCION_OC`, `COMPRA_DIRECTA`. Futuros, sin implementar: devoluciones, transferencias, ajustes, producción, ensamble, desensamble. Origen de la partida, tipo de movimiento, documento origen, estado documental y estado económico son conceptos separados.
- **EX9** En la apertura se pueden crear lotes o embarques históricos sin orden de compra y con datos incompletos; sin referencia, se genera un identificador interno (`INI-fecha-…-consecutivo`). Partidas del mismo embarque pueden compartirlo; no se crea uno por fila sin analizar, ni se supone que mismo pedimento y factura sean la misma partida. Cada partida importada conserva identidad propia.
- **EX10** Costo de apertura propuesto: columna W (unitario MXN) y X (importe MXN), conservando el resto de la información económica, sujeto a aprobación contable. Orígenes de costo: apertura, provisional, integrado, ajustado. El costo de apertura aprobado es definitivo. Si falta un costo: incidencia, sin inventarlo ni ponerlo en cero, resolución autorizada y cantidades identificadas.

## 6. Proceso de apertura
- **EX11** Estados: sin inventario inicial, borrador, validando, con incidencias, validado, aprobado, aplicado. En borrador se carga, reemplaza, corrige, simula y descarga errores sin tocar existencias. Al validar se muestran cantidades, valores, pendientes y diferencias y se pide autorización. Al aplicar se crean partidas y movimientos, costos, se conserva el archivo, se audita y se bloquea repetir. Reemplazar el archivo tras aprobar obliga a validar y aprobar de nuevo.
- **EX12** Historial de cargas: identificador, archivo, fecha de corte, fecha y hora, quién cargó, aprobó y aplicó, registros, productos, partidas, cantidad, valor MXN, omitidos, con advertencias, rechazados, estado, observaciones. Cada partida remite a su fila original.
- **EX13** Aplicada la apertura de un alcance, no se admite otra. Quedan consultar, historial, reporte y conciliación. Errores: reversión controlada si no hay movimientos posteriores; si los hay, ajustes autorizados sin borrar.

## 7. Consulta, salidas y reportes
- **EX14** Vistas detallada por partida y consolidada por producto, sumando ambos orígenes.
- **EX15** PEPS por fecha de embarque ascendente, con una sola secuencia para apertura y compras nuevas en el almacén único de STM. Cada salida conserva cantidad y costo de la partida consumida. Si falta fecha de embarque, marcar para revisión antes de asignar prioridad. No sustituirla automáticamente por fecha de aduana, factura, recepción, corte ni carga.
- **EX16** Etiqueta de origen y filtros (todos, inicial, operativo, tipo de documento). Partida histórica: producto, cantidad, lote, pedimento, fecha de aduana, factura, costo, fecha de corte, carga, fila y pendientes. Partida operativa: orden, SO, embarque, packing list, consignación, compra, factura, pedimento, costos y estado. No se advierte por documentos que no aplican.
- **EX17** Saldo inicial del periodo + entradas − salidas ± ajustes = saldo final. La apertura del ERP ocurre una sola vez; los saldos iniciales de cada mes vienen del cierre anterior. Reportes de apertura, entradas, salidas, ajustes, final, valor de apertura, costos posteriores, costo de ventas y valor disponible.

## 8. Criterios de aceptación
1–4. Apertura sin orden de compra, SO, consignación ni integración de costos.
5–6. No genera cuentas por pagar ni compras ficticias.
7. Conserva la antigüedad. 8. Fecha de corte elegida a mano.
9. Reemplazar un borrador no duplica. 10. Simular no modifica.
11–12. No se aplica dos veces, ni con confirmaciones simultáneas.
13–14. Trazabilidad a la fila y registros pendientes identificados.
15. Costo de apertura distinto de costo integrado.
16–18. Suma ambos orígenes, muestra todas las partidas y filtra por origen.
19. PEPS entre históricas y operativas.
20–21. La recepción posterior no duplica; el tránsito no es existencia.
22. Sin obligaciones históricas con proveedores.
23. Restricciones de facturación según las banderas del producto.
24. Sin edición directa de saldos aplicados.
25. Conciliación de cantidades y valores.

Se prueban los del alcance actual; los demás se documentan para su fase.

## 9. Instrucción de trabajo
Presentar arquitectura y plan por fases. **No programar, no migrar, no cargar inventario real. Esperar aprobación.**
