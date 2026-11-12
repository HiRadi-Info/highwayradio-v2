# V2 フェーズ2 セットアップ: V1 を変更せず、V2 用の非公開data・公開アセット(public/data)を複製する
# DB は V1 と共通（highwayradio_*）を使うため、DB の複製は行わない。
# 使い方: pwsh -File scripts/setup-phase2.ps1 [-Force]
param([switch]$Force)
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$v1Data = "C:\Users\user\Documents\highwayradio\data"

# 非公開データ: V1 data から img を除いて data/ へ複製する（img は公開アセットなので public/data/img へ）
$dstData = Join-Path $root "data"
if (-not (Test-Path $dstData)) {
  New-Item -ItemType Directory -Path $dstData | Out-Null
  Get-ChildItem -Force $v1Data | Where-Object { $_.Name -ne "img" } |
    ForEach-Object { Copy-Item -Recurse -Force $_.FullName $dstData }
  Write-Host "copied private data -> $dstData"
} elseif ($Force) {
  Get-ChildItem -Force $v1Data | Where-Object { $_.Name -ne "img" } |
    ForEach-Object { Copy-Item -Recurse -Force $_.FullName $dstData }
  Write-Host "refreshed private data -> $dstData"
} else {
  Write-Host "data already exists (use -Force to refresh)"
}

# 公開アセット: V1 data/img を public/data/img へ同期（既定は不足分のみ、-Force で上書き）
$v1Img = Join-Path $v1Data "img"
$pubImg = Join-Path $root "public/data/img"
if (Test-Path $v1Img) {
  New-Item -ItemType Directory -Force -Path $pubImg | Out-Null
  $v1ImgPath = (Resolve-Path $v1Img).Path
  $copied = 0
  Get-ChildItem -Recurse -File $v1Img | ForEach-Object {
    $rel = $_.FullName.Substring($v1ImgPath.Length + 1)
    $target = Join-Path $pubImg $rel
    if ($Force -or -not (Test-Path $target)) {
      $parent = Split-Path -Parent $target
      if (-not (Test-Path $parent)) { New-Item -ItemType Directory -Force -Path $parent | Out-Null }
      Copy-Item -LiteralPath $_.FullName -Destination $target -Force
      $copied++
    }
  }
  Write-Host "synced public assets -> $pubImg ($copied files)"
} else {
  Write-Host "V1 data/img not found (skipped public assets)"
}

# 旧レイアウト: data/img が残っていれば削除（公開画像は public/data/img に一本化）
$legacyImg = Join-Path $dstData "img"
if (Test-Path $legacyImg) {
  Remove-Item -LiteralPath $legacyImg -Recurse -Force
  Write-Host "removed legacy data/img -> $legacyImg"
}

Write-Host "done. .env の DB_* と DATA_DIR が V2 側を指していることを確認してください。"