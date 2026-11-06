param([int]$Port = 8080)

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

Write-Host "HighwayRadio V2 dev server: http://127.0.0.1:$Port"
php -S 127.0.0.1:$Port -t "$root\public" "$root\scripts\dev-router.php"
