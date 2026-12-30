# Especificación: catálogos de proveedores, clientes y agentes

Decisiones confirmadas por el responsable del negocio (diciembre de 2026).

- **Agentes:** son los usuarios con el rol **Vendedor**. No tienen formulario propio. Disponibles solo los activos con el rol activo.
- **Clientes:** todos tienen un vendedor asignado. Cada vendedor ve solo su cartera, salvo permiso para ver todos. Reasignar es una operación autorizada y auditada.
- **Datos obligatorios:** alias, nombre o razón social, moneda base, agente, RFC, régimen fiscal, uso de CFDI habitual, código postal fiscal, calle, número exterior, colonia, municipio, estado y país. Opcionales: número interior y localidad. Un solo domicilio fiscal vigente.
- **Proveedores:** nombre y moneda base (MXN, USD, EUR). Lista con búsqueda y filtro por moneda; ver, editar y eliminar.
- **Permisos:** `catalogos.proveedores` (ver, consultar, crear, editar, eliminar), `catalogos.clientes` (ver, consultar, ver_todos, crear, editar, eliminar, reasignar), `catalogos.agentes` (ver, consultar). Denegados por defecto.

## Pendiente
- Confirmar: sin permiso de ver todos, la lista de agentes oculta cuántos clientes tienen los demás.
- Verificar las reglas vigentes del SAT al construir el timbrado (compatibilidad entre régimen y uso de CFDI, tratamiento de clientes extranjeros).
