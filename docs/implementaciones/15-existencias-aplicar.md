# 15. Existencias: aprobar, aplicar y revertir (fase 3)

Fecha: 29 de diciembre de 2026. Plan: [existencias](../planes/existencias.md).

## 15.1 Qué se hizo
- **Aprobar** (`apertura.aprobar` y ver costos): no permite renglones con error. Cambiar el archivo o el catálogo obliga a aprobar de nuevo.
- **Aplicar** (`apertura.aplicar`): crea una partida y un movimiento de entrada por renglón, todo o nada, una sola vez.
- **Aplicar renglones listos** (aprobar y aplicar): los que esperaban el alta del producto entran a la misma apertura, con su fecha de corte y antigüedad.
- **Revertir** (`apertura.revertir`, con motivo): contramovimientos y saldos en cero, sin borrar. Se rechaza si hay movimientos posteriores. Después se puede cargar otro archivo.
- Cada paso pide contraseña, se audita con SHA-256 y versión, y falla si la pantalla está desactualizada. Quien tenga el permiso puede aprobar aunque haya cargado.
- La tabla de la pantalla separa **Situación** y **Detalle**.

## 15.2 Archivos
`app/Actions/Inventario/AplicarApertura.php` (nuevo), `ImportarApertura`, `ExistenciasController`, vista de existencias, `components/dialogo`, `routes/web.php`, `Auditoria`, `ExistenciasTest`.

## 15.3 Pruebas
- `tools/verificar.ps1`: 134 correctas. MariaDB 10.4 temporal: 134 correctas; las migraciones 4 y 5 bajan y suben.
- Dos aplicaciones simultáneas en MariaDB (prueba manual, no automatizada): entra una sola.
- 5 000 renglones: aplicar 2.1 s, 52 MB.
- Revisión independiente de calidad y seguridad.

## 15.4 Limitaciones
- Un renglón sin No. Parte no puede entrar después: hay que completarlo en el Excel antes de aplicar.
- Los renglones en espera que ya están listos se aplican todos juntos.
- Falta la consulta de existencias por producto y por partida (fase 4).
- No se probó con teclado ni lector de pantalla reales.

## 15.5 Revertir
Las existencias se revierten desde la pantalla. El código no agrega tablas respecto del folio 13.
