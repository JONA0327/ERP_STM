$ErrorActionPreference = 'Stop'
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    $env:APP_ENV = 'testing'
    $env:DB_CONNECTION = 'sqlite'
    $env:DB_DATABASE = ':memory:'
    $env:DB_URL = ''
    if (Test-Path bootstrap/cache/config.php) { throw 'Configuración en caché. Verifica el aislamiento antes de probar.' }
    composer validate --strict --no-plugins
    if ($LASTEXITCODE) { throw 'Revisa composer.json y composer.lock' }
    php vendor/bin/pint --test
    if ($LASTEXITCODE) { throw 'Falló Pint' }
    php vendor/bin/phpunit --fail-on-risky --fail-on-warning --fail-on-empty-test-suite
    if ($LASTEXITCODE) { throw 'Falló PHPUnit' }
    composer audit --locked --no-plugins
    if ($LASTEXITCODE) { throw 'Auditoría pendiente o con hallazgos' }
} finally {
    Pop-Location
}
