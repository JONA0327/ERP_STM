# 16. Existencias: consulta por producto y partida

Fase 4 del [plan](../planes/existencias.md) (criterios 16–18 y 24).

## 16.1 Qué había
La apertura podía aplicarse y revertirse, pero no había dónde consultar lo que quedó en inventario.

## 16.2 Qué se hizo
- Pantalla **Existencias por producto**: total por producto (partidas, cantidad, reservada, importe) y, al abrir un producto, cada partida (lote, origen, pedimento, fecha de aduana, factura, fecha de corte, archivo y fila, cantidad, costo).
- Búsqueda por No. Parte o descripción, filtro por origen y por datos pendientes. Paginado de 50.
- Cada partida dice qué le falta, y el total avisa cuántas piezas no tienen costo.
- Datos pendientes: sin fecha de aduana, sin pedimento o sin lote cuando el producto lo usa, y sin costo o en cero (esto último solo para quien ve costos).
- Aviso de renglones que aún no están sumados (en espera o dados de alta sin aplicar).
- La columna de carga y ese aviso exigen `inventario.apertura.consultar`. Por id solo se abren productos con existencias.
- El lote generado `INI-fecha-consecutivo` sí se ve y contiene la fecha de corte: es el identificador del lote.
- Solo lectura: no se editan saldos.
- Permiso `inventario.existencias.consultar`; importes solo con `inventario.costos.consultar`. La tabla es la entrada de Existencias. La carga del Excel está en `/inventario/existencias/carga` (permiso `inventario.apertura.consultar`) y se abre con un botón. Sin permiso de consulta, la entrada solo muestra un aviso.
- Sin migraciones ni dependencias.

## 16.3 Archivos
- `app/Http/Controllers/Inventario/ExistenciasController.php`
- `resources/views/inventario/existencias/index.blade.php` (tabla) y `carga.blade.php` (carga del Excel)
- `routes/web.php`, `tests/Feature/ExistenciasTest.php`

## 16.4 Pruebas
`tools/verificar.ps1`: 139 pruebas en verde. Revisión visual en escritorio y 360 px con datos inventados. No probado con teclado real ni lector de pantalla, ni medido con volumen.

## 16.5 Pendientes
- Descarga a Excel de la consulta (no pedida).
- Ensayo de carga real y conciliación contra el archivo.
- Salidas y PEPS.
- Filtros «operativo» y por tipo de documento (EX16): cuando existan compras.
- El aviso de renglones sin sumar solo lo ve quien puede consultar el inventario inicial.
- El aviso reanaliza la apertura en cada consulta: medirlo en el ensayo de carga.
- En la pantalla del inventario inicial (fase 3), quien no ve costos puede deducir que un renglón «Pendiente» sin detalle tiene un problema de costo.

## 16.6 Reversión
Revertir el commit. No toca datos.
