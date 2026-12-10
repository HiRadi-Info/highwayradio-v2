param([string]$BaseUrl = "http://127.0.0.1:8080")

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$verifyDir = Join-Path $root "tools/verify"

if (-not (Test-Path (Join-Path $verifyDir "node_modules/playwright-core"))) {
	Write-Host "playwright-core がありません。先に tools/verify で npm install を実行してください。" -ForegroundColor Yellow
	exit 1
}

Push-Location $verifyDir
try {
	$env:HWR_BASE = $BaseUrl
	node check.mjs
	$code = $LASTEXITCODE
} finally {
	Pop-Location
	Remove-Item Env:HWR_BASE -ErrorAction SilentlyContinue
}
exit $code
