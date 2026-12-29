---
name: erp-implementar
description: Ejecuta una fase de Laravel que el usuario autorizó expresamente. Excluye peticiones de solo análisis.
---
Lee AGENTS.md y el plan. Si falta autorización o la fase es ambigua, presenta el alcance y espera la decisión. Comprueba git status y registra el estado inicial de archivos nuevos o sin seguimiento. Conserva un único escritor.

Vincula cada criterio a una prueba. Reproduce el fallo con datos sintéticos, aplica el cambio mínimo y verifica éxito y rechazo. Para movimientos de inventario prueba reintentos y saldo insuficiente. Para permisos comprueba acceso cruzado. Evita migraciones sobre datos reales. Sigue la guía erp-revisar antes de cerrar.
