# STM | Guía de requisitos y decisiones

Esta guía reúne las aclaraciones posteriores a la reunión del 28 de diciembre de 2026. Para los puntos aquí resueltos prevalecen las decisiones confirmadas sobre propuestas anteriores. Una especificación describe el comportamiento esperado. Para verificar qué funciona, revisar código, migraciones y pruebas actuales.

## Orden de lectura

1. [Flujo de negocio y costos](especificaciones/flujo-stm-2026-12-28.md). Incluye compras, transformación de documentos, prorrateo y casos de aceptación.
2. [Productos](especificaciones/productos.md) y [Existencias y apertura](especificaciones/existencias-apertura.md). Reglas de catálogo, auditoría, saldos y transición.
3. [Plan de Productos](planes/productos.md) y [plan de Existencias](planes/existencias.md). Contrastar propuestas antiguas con las decisiones confirmadas.
4. [Implementaciones](implementaciones/). Revisar 9 a 12 para Productos, 13 para el borrador y 15 a 16 para aplicación y consulta. La fase 14 documenta permisos. Verificar los permisos contra [Usuarios y roles](especificaciones/usuarios-roles-permisos.md).

## Reglas vigentes para la apertura

- Un solo almacén. Primero cargar el catálogo y revisar sus banderas. Después incorporar el conteo auditado al corte seleccionado. Aplicar una sola vez. Los datos de noviembre son una referencia y no fijan el corte ni las cantidades finales.
- En el formato histórico, A y B identifican artículo y descripción. K aporta existencia final. L y M corresponden a aduana y pedimento, N y O a factura, P y Q a costo e importe EUR, W y X a costo e importe MXN propuestos. Preservar R a V para conciliación. No volver a sumar entradas ni restar ventas. No sustituir importes históricos por cálculos sobre saldos actuales.
- Excluir `RESERVA - OLD`. Mantener la plantilla propia compatible. Una misma clave puede ocupar varias filas. Identificar cada fila de origen y evitar duplicación al reintentar, sin fusionar partidas legítimas. Las claves sin producto quedan en espera y fuera del saldo hasta su resolución.
- Separar fecha de embarque, lote, aduana, factura, recepción, corte y carga. Para PEPS usar **fecha de embarque ascendente** en todo el inventario. Si falta, señalar el pendiente y conservar la partida. No inferir antigüedad del código INI. Prever captura autorizada y auditable para completar datos sin alterar cantidades.
- Para lotes requeridos sin referencia, conservar identificador interno estable y advertencia. La referencia humana puede admitir prefijo, fecha conocida, número de parte, segmento del pedimento, consecutivo y sufijo. No inventar fechas ni confundirla con el lote del fabricante. Conservar referencias existentes.
- Una recepción histórica no crea deuda ni exige reconstruir OC, SO o compras. Conciliar lo contado con los movimientos hasta el corte. Las órdenes abiertas solo incorporan lo recibido posteriormente que no figure ya en la apertura.

## Compras y costos posteriores

Una SO puede aparecer en varios packing lists y un packing list puede incluir varias SO. Un embarque puede reunir varias facturas. Registrar origen por partida, moneda y tipo de cambio por documento. Mantener separados embarque, lote, pedimento y partida. Prever varios pedimentos por embarque, con cantidades trazables. No se ha confirmado que ocurra habitualmente.

La recepción suma mercancía una sola vez. La compra vinculada a una consignación reconoce la obligación sin repetir la entrada. Distinguir saldo físico, disponible, reservado y facturable. Cuando se requiera pedimento, la partida incompleta sigue siendo física y queda bloqueada para facturación. Un producto exento no requiere ese documento.

El prorrateo de gastos generales sigue el valor MXN de cada partida según la hoja TOTALES. Ver fórmulas J a N en el [flujo de negocio](especificaciones/flujo-stm-2026-12-28.md). Separar costos de apertura, provisionales, integrados y ajustados. Los reportes de salida deben vincular cantidades vendidas y costo de cada partida. Conservar las versiones de integración para conciliar ajustes tardíos y cierres.

## Preguntas para Ángel y Contabilidad

1. ¿Qué partidas participan en IGI/DTA y qué denominador se utiliza? El ejemplo incluye China y Taiwán. No codificar una lista de países a partir del ejemplo.
2. ¿Se puede facturar con pedimento completo y costo integrado pendiente? ¿Cómo se ajustaría el costo si ya hubo ventas?
3. ¿W y X están aprobados como costo y valor definitivo de apertura? Mientras tanto son referencias de conciliación.
4. ¿Cómo recuperar la fecha de embarque histórica faltante? ¿Qué desempate se autoriza entre fechas iguales y qué hacer si la partida más antigua está bloqueada?

También quedan por precisar la fuente y calendario de cambios, la cancelación de órdenes con documentos posteriores y el tratamiento de cierres ya aprobados. No asumir respuestas ni bloquear trabajos independientes.

## Estado de la implementación

La [fase 17](implementaciones/17-consolidacion-inventario.md) registra qué reglas de esta guía ya están construidas y verificadas y cuáles esperan decisión o un módulo futuro.

## Uso por agentes

Consultar también [fase 18, controles de apertura e historial](implementaciones/18-correcciones-consolidacion.md) para las correcciones posteriores a la consolidación y el límite actual de EX6.

La [plantilla de corrección](prompts/corregir-inventario.md) se usa solo cuando el usuario solicita implementar. No incluir en el repositorio facturas, grabaciones, documentos comerciales, datos reales ni credenciales. Usar ejemplos sintéticos en pruebas.
