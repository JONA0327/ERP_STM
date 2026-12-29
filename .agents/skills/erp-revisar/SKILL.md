---
name: erp-revisar
description: Revisa cambios del ERP y comprueba calidad, seguridad y regresiones antes de entregar.
---
Lee AGENTS.md. Inspecciona git status --short, git diff y git diff --cached. Incluye archivos nuevos relevantes sin abrir secretos. Sin commit inicial distingue estado actual de cambios atribuibles. No edites durante una auditoría.

Ejecuta powershell.exe -NoProfile -File .\tools\verificar.ps1 desde la raíz tras revisar el script y confirmar aislamiento. Comprueba la interfaz si cambió. Consulta erp-calidad y erp-seguridad por separado, y erp-datos si cambió persistencia. Si no hay delegación indica autorrevisión.

Informa por criterio el resultado y la evidencia. Ordena hallazgos por gravedad con archivo, línea, impacto y prueba sugerida. Distingue fallos de controles omitidos. Marca pendiente cualquier validación necesaria que no se completó.
