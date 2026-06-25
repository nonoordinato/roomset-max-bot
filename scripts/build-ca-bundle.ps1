# Сборка certs/ca-bundle.pem — обёртка для PowerShell.
# Предпочтительно: php scripts/build-ca-bundle.php

$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$phpScript = Join-Path $root 'scripts\build-ca-bundle.php'
if (-not (Test-Path $phpScript)) {
    Write-Error "Не найден $phpScript"
    exit 1
}
& php $phpScript
exit $LASTEXITCODE
