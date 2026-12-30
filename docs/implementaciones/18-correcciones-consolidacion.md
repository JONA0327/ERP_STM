# 18. Correcciones de apertura y consulta

Revisión posterior a 0158ece. Sin nuevas tablas ni dependencias.

| Incidencia | Cambio y evidencia |
|---|---|
| El histórico confiaba en A y B por posición | ImportarApertura valida ambos títulos, con variantes de acentos, espacios y el alias CLAVE. ExcelHistoricoTest sustituye cada uno por un título incorrecto. |
| Reversión desde una confirmación anterior | AplicarApertura incrementa la versión al ingresar filas en espera dentro de la transacción. ExistenciasTest intenta revertir con la marca anterior. |
| Filas descartadas | Una clave o descripción histórica sin cantidad genera error. El saldo cero queda en el filtro Sin existencia y no crea movimientos. X positivo con K cero exige conciliación. La plantilla de conteo propia conserva su tratamiento previo. |
| Aduana pendiente en productos exentos | Importador, filtro de Existencias y vista de detalle consultan UsaPedimento. La fecha de embarque sigue siendo independiente. |
| Importe EUR | Q puede estar vacía. Si hay valor debe ser decimal no negativo. Un error o fórmula sin resultado queda señalado. Se conserva el dato original, sin recalcularlo con el saldo. |
| EX12 | En la pantalla de carga, el historial paginado reutiliza Auditoria y muestra el responsable de cada paso. Solo con permiso de costos se muestran importe, observaciones y motivo. Los eventos antiguos pueden carecer de datos que ahora sí se registran. |
| EX6 | Corte anterior al conteo rechazado. Corte posterior permitido para simulación. Se impide aprobar y aplicar con fechas distintas hasta disponer de conciliación de movimientos intermedios. |

## Verificación y límites

Pruebas de regresión en tests/Feature/ExcelHistoricoTest.php y tests/Feature/ExistenciasTest.php. Se reprodujeron seis fallos antes de las correcciones y uno adicional de conciliación monetaria. Verificador completo con SQLite en memoria. Comprobación en Chrome del HTML servido por la prueba de historial con datos sintéticos, a 390 y 1366 px. La secuencia de reversión simula una confirmación obsoleta sin dos conexiones simultáneas.

Los archivos ya procesados no se vuelven a leer automáticamente. Para recuperar filas omitidas por el lector anterior, revisar y reemplazar únicamente borradores antes de aprobar. No repetir una apertura aplicada. No se implementó cálculo automático de movimientos entre conteo y corte. No cambiar fechas reales para evitar el control.

Para revertir la entrega, restaurar solo los cambios de esta fase en acciones, controlador, modelo de auditoría, vistas y pruebas. No borrar eventos ni revertir el inventario para deshacer un cambio de software. Revisar los borradores con saldo cero antes de regresar a un lector que desconozca ese estado.
