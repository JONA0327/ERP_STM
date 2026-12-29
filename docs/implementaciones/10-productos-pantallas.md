# 10. Productos: pantallas

## 10.1 Qué había
La tabla, los permisos y la auditoría (folio 9), sin pantallas.

## 10.2 Qué se hizo
- Lista paginada (20) con búsqueda por número de parte o descripción y filtros por categoría, familia y estado.
- Detalle, alta y edición con los 26 campos. Familia y Tipo de Equipo sugieren valores ya usados.
- Detalle, alta y edición en las mismas tarjetas (definidas en `Producto::SECCIONES`).
- Alta y edición en tarjetas por tema (identificación, características, costo, precio de lista, datos fiscales, notas), con Guardar y Cancelar al final.
- En pantalla los nombres van separados (por ejemplo, «Moneda Precio Lista»); los encabezados de la plantilla no cambian.
- Desactivar y reactivar con la ventana común. No existe ruta de borrado.
- Columna de acciones en la lista: Ver, Editar y Desactivar o Reactivar, según los permisos.
- Si otra persona guardó antes, la edición se rechaza.
- Costos visibles y editables solo con su permiso.
- «Productos» aparece en el menú de quien tiene el permiso.
- Corregido: con la barra lateral colapsada, los submenús mostraban su texto cortado.

## 10.3 Archivos
`app/Actions/Inventario/AdministrarProductos.php`, `app/Http/Controllers/Inventario/ProductoController.php`, `app/Http/Requests/Inventario/ProductoRequest.php`, `resources/views/inventario/productos/`, `routes/web.php`, `resources/views/partials/enlace-menu.blade.php`, `resources/views/components/layouts/dashboard.blade.php`.

## 10.4 Pruebas
`tests/Feature/ProductosTest.php`. Dos pruebas que usaban la sección vacía `/seccion/productos` usan ahora `/seccion/existencias`. Revisado en navegador a 1366 y 360 px.

## 10.5 Pendientes
No se probó con teclado real ni lector de pantalla.

## 10.6 Reversión
Revertir los archivos; los datos de la tabla no se tocan.
