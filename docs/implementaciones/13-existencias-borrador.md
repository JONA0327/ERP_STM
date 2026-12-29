# 13. Existencias: base y borrador de la apertura (fases 1 y 2)

Fecha: 29 de diciembre de 2026. Requisitos: [especificación](../especificaciones/existencias-apertura.md). Plan: [existencias](../planes/existencias.md).

## 13.1 Qué había
La sección Existencias estaba vacía («en construcción») y solo la veía el superadministrador.

## 13.2 Qué se hizo
- Cuatro tablas: aperturas, renglones, partidas y movimientos. Partidas y movimientos quedan vacías hasta la fase 3.
- Permisos `inventario.existencias.{ver,consultar}` e `inventario.apertura.{ver,consultar,cargar,aprobar,aplicar,revertir}`. Aprobar, aplicar y revertir aún no tienen pantalla.
- Pantalla **Inventario → Existencias**: descargar plantilla con los productos activos, cargar o reemplazar el borrador, simular, filtrar por situación y descargar observaciones.
- **No suma existencias.**

## 13.3 Reglas
- Situaciones por renglón: **listo**; **con datos pendientes** (sin costo o costo 0, sin fecha de aduana o solo el año, sin lote o pedimento cuando el producto los usa, producto desactivado); **advertencia: en espera** (producto sin alta o sin No. Parte; no suma piezas ni valor); **error**.
- La situación se calcula al mirar: al dar de alta el producto, el renglón deja de estar en espera sin volver a cargar.
- Importe por renglón = cantidad × costo de apertura, redondeado a centavos y guardado como entero.
- Renglón sin nada capturado, o con cantidad 0, se ignora.
- Cargar exige ver costos. Sin ese permiso no se muestran importes.
- «Hoy» se calcula con `APP_ZONA_NEGOCIO` (por omisión `America/Mexico_City`).
- El archivo de observaciones es un reporte: el sistema rechaza volver a cargarlo.

## 13.4 Archivos
- Nuevos: `app/Actions/Inventario/{ImportarApertura,LeeExcel}.php`, `app/Http/Controllers/Inventario/ExistenciasController.php`, `app/Models/{Apertura,AperturaFila}.php`, la migración `2026_12_29_000004`, `resources/views/inventario/existencias/index.blade.php`, `tests/Feature/ExistenciasTest.php`.
- Cambiados: `ImportarProductos` (usa el lector compartido), `config/{permisos,app}.php`, `Auditoria`, `AppServiceProvider`, `routes/web.php`, menú, vista de auditoría, `composer.json` (declara `brick/math`, que ya venía con Laravel), `.gitignore` (ningún `.xlsx`), pruebas que usaban `/seccion/existencias`.

## 13.5 Pruebas
- `tools/verificar.ps1`: 117 pruebas correctas, formato y auditoría de dependencias sin hallazgos.
- MariaDB 10.4 temporal: 116 correctas, incluidas las restricciones de cantidad; la migración sube, baja y sube (antes de las correcciones de revisión, que no tocan el esquema).
- Volumen: 5 000 renglones, carga 1.2 s, simulación 0.3 s, 62 MB (antes de las correcciones).
- Capturas revisadas en escritorio y móvil con datos inventados. No se probó con teclado ni lector de pantalla reales.
- Revisión independiente de calidad y seguridad: hallazgos corregidos y revisados en segunda pasada.

## 13.6 Pendientes y limitaciones
- Fase 3: aprobar, aplicar y revertir. Al añadir el estado «aprobado», una carga nueva debe reemplazar esa apertura e invalidar la aprobación, no crear otra.
- Fase 3: aplicar después los renglones en espera y asignar producto a los que no tienen No. Parte.
- Solo se lee la primera hoja. Las fechas escritas como texto deben ser `dd/mm/aaaa` o `aaaa-mm-dd`.
- La descarga de la plantilla no se audita (no lleva datos de la apertura ni costos). La de observaciones se audita sin totales.
- Riesgo aceptado, gravedad baja: un Excel fabricado con filas vacías muy anchas puede ocupar el proceso hasta su límite de tiempo; requiere permiso de carga.
- Los límites de 20 000 filas y 100 columnas también aplican al importador de Productos.

## 13.7 Activar y revertir
- Activar en una base existente: `php artisan migrate` (solo agrega tablas). No se ejecutó sobre la base del negocio.
- Revertir: `php artisan migrate:rollback --step=1`; se niega si ya hay partidas.
