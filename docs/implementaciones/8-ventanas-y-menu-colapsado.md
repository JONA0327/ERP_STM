# 8. Ventanas de confirmación y menú colapsado

**Estado:** implementado y verificado en el equipo de desarrollo. Sin commit ni despliegue.
**Fecha:** 29 de diciembre de 2026. Corrección pedida tras probar las pantallas; no es una fase del plan.

No cambia la base de datos.

## 8.1 Qué había

Había dos diseños de ventana distintos y dos avisos nativos del navegador. Con el menú colapsado, la opción activa se veía como un círculo sin icono, el logo salía cortado y los grupos tenían un cuadro que las demás opciones no tenían.

## 8.2 Un solo diseño de ventana

`resources/views/components/dialogo.blade.php` (`<x-dialogo>`): título, texto, «Cancelar» preseleccionado y botón de acción, rojo si es destructiva. Lo usan restablecer, deshabilitar, reactivar, eliminar, restaurar, eliminar rol, guardar roles de una cuenta y quitar permisos. Sus estilos están en `resources/views/components/layouts/dashboard.blade.php`.

Toda ventana nueva debe usar este componente. El aviso al salir con cambios sin guardar sigue siendo el del navegador, que no permite cambiar su diseño.

## 8.3 Menú colapsado

Todas las opciones son el mismo círculo, la activa muestra su icono y el logo queda centrado. Se quitó el recuadro celeste: era la barra de desplazamiento del tema, que aparecía porque el menú se desbordaba a lo ancho.

En pantallas angostas los grupos con submenú habían perdido su texto; ya se ve.

En la ficha de usuario, el estado queda junto al correo y los botones debajo, separados.

## 8.4 Archivos y verificación

- Además de los anteriores: `public/js/matriz-permisos.js`, las vistas de usuarios y roles que usan la ventana y `tests/Feature/PermisosTest.php`.
- `tools/verificar.ps1`: 70 pruebas correctas.
- En Edge sin ventana: guardar roles y quitar permisos solo envían tras confirmar, y sin quitar permisos no se pregunta. Capturas de la ventana, del menú colapsado y abierto (1300 y 1100 px, con ventana baja y barras visibles) y de la ficha.
- Revisión propia, sin los agentes independientes. No se probó con teclado real.

## 8.5 Cómo revertir

Restaurar los archivos de esta entrega.
