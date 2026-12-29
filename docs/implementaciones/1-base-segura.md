# 1. Base segura de acceso

**Estado:** implementado y verificado en el equipo de desarrollo. En Git; sin despliegue.
**Fecha:** 29 de diciembre de 2026. **Plan:** fase 0 de [usuarios, roles y permisos](../planes/usuarios-roles-permisos.md).

Corrige los riesgos de acceso antes de construir roles y permisos. No cambia la base de datos.

## 1.1 Registro público cerrado

- **Antes:** cualquiera podía crear una cuenta y entrar.
- **Ahora:** `/register` responde 404 y el login ya no ofrece registrarse.
- **Archivos:** `routes/web.php`, `resources/views/auth/login.blade.php`, `components/layouts/auth.blade.php`. Eliminados `auth/register.blade.php` y `components/icons/person-icon.blade.php`.
- **Consecuencia:** hasta que exista el módulo de usuarios, las cuentas nuevas solo se crean por consola. Las existentes siguen funcionando.
- **Prueba:** `test_el_registro_publico_esta_cerrado`.

## 1.2 Administrador de prueba solo en desarrollo

- **Antes:** cargar los datos de prueba creaba un administrador con contraseña conocida en cualquier entorno.
- **Ahora:** solo en los entornos `local` y `testing`.
- **Archivo:** `database/seeders/DatabaseSeeder.php`.
- **Importante:** si ese administrador ya se creó en un servidor, sigue existiendo; hay que quitarlo o cambiarle la contraseña a mano.
- **Pruebas:** `test_el_seeder_no_crea_cuentas_en_produccion`, `test_el_seeder_crea_el_admin_en_desarrollo`.

## 1.3 Límite de intentos de acceso

- **Antes:** 5 por minuto por IP, compartidos con el registro; una oficina podía bloquearse sola.
- **Ahora:** 5 por minuto por correo e IP, y 20 por minuto por IP. Al superarlo, respuesta 429. Los accesos correctos también cuentan.
- **Archivos:** `app/Providers/AppServiceProvider.php` (limitador `login`), `routes/web.php`.
- **Límite conocido:** detrás de un proxy hay que configurar los proxies de confianza, o todos compartirán IP. Un ataque desde muchas IP contra una cuenta solo se frena por IP.
- **Pruebas:** `test_cinco_intentos_por_correo_e_ip`, `test_veinte_intentos_por_ip`.

## 1.4 Datos mal formados en el acceso

- **Antes:** una contraseña enviada como lista causaba error 500; un correo enviado como lista, también al volver a mostrar el formulario.
- **Ahora:** ambos dan un error de validación.
- **Archivos:** `routes/web.php`, `resources/views/components/auth/field.blade.php`.
- **Prueba:** `test_contrasena_o_correo_mal_formados_dan_error_de_validacion`.

## 1.5 Correo con mayúsculas

- **Ahora:** el correo se convierte a minúsculas antes de buscar la cuenta.
- **Archivo:** `routes/web.php`.
- **Pendiente (fase 1):** guardar siempre el correo en minúsculas. Una cuenta que se hubiera creado a mano con mayúsculas no podría entrar.
- **Prueba:** `test_el_correo_entra_aunque_se_escriba_con_mayusculas`.

## 1.6 Verificación y revisión

- `tools/verificar.ps1`: Composer válido, Pint correcto, PHPUnit 9 pruebas y 110 aserciones, `composer audit` sin avisos. Las pruebas usan SQLite en memoria, no MariaDB.
- Las pruebas nuevas fallaban antes del cambio.
- Servidor local con base temporal: `/login` 200, `/register` 404, `/dashboard` sin sesión redirige, acceso con mayúsculas entra al panel.
- Login revisado en capturas de escritorio y 390 px. No se probó teclado ni consola del navegador, ni el panel en pantalla.
- Revisión independiente de seguridad y de calidad: detectaron el error del correo en lista (1.4), ya corregido y cubierto. Esa corrección no tuvo segunda revisión.
- Se quitó la prueba del registro; su comprobación de «última conexión» pasó a la prueba del login.

## 1.7 Cómo revertir

Antes de un commit: `git restore routes app database resources tests` y borrar `tests/Feature/AccesoTest.php`. No hay cambios de base de datos. Revertir reabre el registro público.
