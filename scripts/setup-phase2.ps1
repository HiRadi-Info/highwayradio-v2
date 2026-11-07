# V2 フェーズ2 セットアップ: V1 を変更せず、V2 用の書き込み可能DB・dataを複製する
# 使い方: pwsh -File scripts/setup-phase2.ps1 [-Force]
param([switch]$Force)
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$v1Data = "C:\Users\user\Documents\highwayradio\data"
$mysql = "C:\xampp\mysql\bin\mysql.exe"

if (-not (Test-Path $mysql)) { throw "mysql.exe が見つかりません: $mysql" }

$dbs = @("map","detail","notice","act","comment")

foreach ($db in $dbs) {
  $src = "highwayradio_" + $db
  $dst = "highwayradio_" + $db + "_v2"
  Write-Host "cloning $src -> $dst"
  & $mysql -u root -e "CREATE DATABASE IF NOT EXISTS $dst CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  $tables = & $mysql -u root -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$src';"
  foreach ($table in $tables) {
    & $mysql -u root -e "CREATE TABLE IF NOT EXISTS $dst.$table LIKE $src.$table;"
    if ($Force) { & $mysql -u root -e "TRUNCATE TABLE $dst.$table;" }
    & $mysql -u root -e "INSERT IGNORE INTO $dst.$table SELECT * FROM $src.$table;"
  }
}

# 外部キーが V1 DB（highwayradio_act 等）を参照したままになっている場合は V2 側へ貼り替える
& php (Join-Path $PSScriptRoot "fix-v2-foreign-keys.php")
if ($LASTEXITCODE -ne 0) { throw "fix-v2-foreign-keys.php が失敗しました" }

$dstData = Join-Path $root "data"
if (-not (Test-Path $dstData)) {
  Copy-Item -Recurse -Force $v1Data $dstData
  Write-Host "copied data -> $dstData"
} elseif ($Force) {
  Copy-Item -Recurse -Force (Join-Path $v1Data "*") $dstData
  Write-Host "refreshed data -> $dstData"
} else {
  Write-Host "data already exists (use -Force to refresh)"
}
Write-Host "done. .env の DB_* と DATA_DIR が V2 側を指していることを確認してください。"