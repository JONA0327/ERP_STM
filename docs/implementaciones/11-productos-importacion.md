# 11. Productos: importación de la plantilla

## 11.1 Qué había
Solo alta manual.

## 11.2 Qué se hizo
- Subir `.xlsx` (hasta 2 MB y 2000 productos), revisar y confirmar. La revisión no guarda nada.
- El número de parte decide: nuevo se crea, existente se actualiza. Repetir el archivo no duplica.
- Una celda vacía no borra lo que ya estaba.
- Las filas con error se explican y no se guardan; las válidas sí.
- Crear y editar exigen además su permiso; sin permiso de costos, esas columnas se ignoran.
- El archivo pendiente queda en disco privado y se borra al confirmar.

## 11.3 Archivos
`app/Actions/Inventario/ImportarProductos.php`, `app/Http/Controllers/Inventario/ImportacionController.php`, `resources/views/inventario/productos/importar.blade.php`, `routes/web.php`.

## 11.4 Pruebas
`tests/Feature/ImportarProductosTest.php`. La plantilla real `Plantilla_Productos.xlsx` se lee y acepta sus 26 encabezados; no trae filas.

## 11.5 Pendientes
Falta una carga con datos reales, que hace el responsable. Un número de parte que empiece con cero se pierde si Excel guardó la celda como número.

## 11.6 Reversión
Revertir los archivos. Lo importado queda registrado en la auditoría con el motivo «Importación».
