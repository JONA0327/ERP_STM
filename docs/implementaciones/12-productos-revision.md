# 12. Productos: revisión integral

## 12.1 Revisión independiente
Dos revisores (seguridad y calidad), en solo lectura. Encontraron estos problemas, todos corregidos y con prueba salvo donde se indica:

- En MXN se podía perder `CostoCompraMXN`.
- Una celda con error o fórmula sin calcular se descartaba sin avisar.
- Se podían duplicar números de parte por mayúsculas (SQLite) o espacios invisibles.
- Se podía guardar un archivo distinto del revisado, o pisar una edición hecha después de revisar.
- Cambiar la moneda sin importe reinterpretaba el importe anterior.
- Un `.xlsx` muy comprimido podía agotar la memoria.
- Un PUT incompleto vaciaba campos.
- Números que la base considera iguales (acentos) daban error 500 (sin prueba propia).

Su segunda pasada cerró sin bloqueantes. Los dos últimos ajustes (moneda con `CostoCompraMXN` y costo en MXN desde el formulario) se hicieron después y se comprobaron solo con pruebas.

## 12.2 Matriz de cumplimiento

| Requerimiento | Estado | Evidencia | Prueba realizada | Resultado | Pendientes |
|---|---|---|---|---|---|
| RP1 Conservar los 26 campos | Cumplido | `Producto::CAMPOS`, migración | Encabezados y orden; alta y lectura; importación de los 26; lectura de la plantilla real | Pasa | Cargar datos reales |
| RP2 Fases con verificación | Cumplido | Folios 9 a 12 | `tools/verificar.ps1` por fase | Pasa | — |
| RP3 Detenerse ante decisiones | Cumplido | Especificación | No hubo operaciones destructivas. La dependencia se aprobó | — | Confirmar 12.3 |
| RP4 Ponytail y Modern Web Guidance | Cumplido | Se reutilizan permisos, auditoría y ventana | Tabla en región desplazable, `<search>`, validación nativa | Pasa | — |
| RP5 Seguridad y permisos | Cumplido | `config/permisos.php`, rutas, acciones | 403 en pantallas y escrituras; permisos revisados dentro de la transacción | Pasa | — |
| RP5 Auditoría | Cumplido | `Auditoria`, acciones | Alta, edición, desactivación e importación; costos ocultos | Pasa | — |
| RP5 Rendimiento | Cumplido | Lista paginada, índices | Consultas constantes con 2 y 25 productos; 2000 filas en MariaDB | Unos 4 s y 64 MB | Sin medición con usuarios simultáneos |
| RP6 Sin Existencias, Lotes ni Pedimentos | Cumplido | Solo `UsaLote` y `UsaPedimento` como datos | Revisión del esquema | — | — |
| RP7 Resumen por fase | Cumplido | Conversación y folios | — | — | — |
| RP8 Matriz | Cumplido | Este documento | — | — | — |
| RP9 Categorías del sistema | Cumplido | `Producto::CATEGORIAS` | Valor ajeno rechazado | Pasa | — |
| RP10 Costos con permiso | Cumplido | `inventario.costos.*` | Lista, detalle, formulario, importación y auditoría | Pasa | — |
| RP11 Solo desactivar | Cumplido | Sin ruta de borrado | Desactivar, reactivar, DELETE rechazado | Pasa | — |
| RP12 Carga de la plantilla nueva | Cumplido | `ImportarProductos` | Revisión, errores por fila, repetir sin duplicar, flujo en navegador | Pasa | Cargar datos reales |
| Pantallas a 360 px | Cumplido | Vistas | Capturas de lista, alta e importación | Sin desbordamiento; la lista se desplaza en su región | Teclado real y lector de pantalla |
| Funciona en MariaDB | Cumplido | Instancia temporal 10.4 | Suite completa; migración sube y baja | 96 pruebas pasan | Versión de producción sin confirmar |

## 12.3 Decisiones por confirmar
- `No. Parte` único: en la plantilla anterior hay 3 números usados por 2 productos cada uno.
- Una celda vacía al importar no borra el dato guardado.
- Monedas MXN, USD y EUR; en MXN, `CostoCompra` y `CostoCompraMXN` son el mismo importe.

## 12.4 Riesgos conocidos
- El límite de tamaño descomprimido usa lo que declara el propio archivo; solo sube archivos quien tiene permiso de importar.
- En SQLite las mayúsculas se ignoran solo en letras sin acento ni ñ. MariaDB no tiene esa limitación.
- `%` y `_` funcionan como comodines en la búsqueda, igual que en Usuarios.
- En MXN, para quitar un costo hay que vaciar los dos campos.

## 12.5 Para ponerlo en uso
1. `composer install`
2. `php artisan migrate` (crea la tabla `productos`; no toca las demás). Si ya se había ejecutado una versión previa de esa migración, deshacerla antes con `php artisan migrate:rollback --step=1`.
3. Conceder los permisos de Inventario a los roles.
