$projectRoot = Split-Path -Parent $PSScriptRoot
$root = Join-Path $projectRoot "public_html" 

$jsDevDir = Join-Path $root "js/dev"
$jsMinDir = Join-Path $root "js/minify"
$resultFile = Join-Path $root "js/build-result.txt"

$startTime = (Get-Date).ToString("o")

$jsFiles = Get-ChildItem -Path $jsDevDir -Filter "*.js" -File -Recurse
$processedFiles = @()

if ($jsFiles.Count -eq 0) {
	Write-Warning "圧縮対象の .js ファイルが見つかりません: $jsDevDir"
} else {
	foreach ($file in $jsFiles) {
		$relativePath = $file.FullName.Substring($jsDevDir.Length).TrimStart('\', '/')
		$normalizedRelative = $relativePath -replace '\\', '/'

		# sw.js は public_html 直下に出力(Service Worker のスコープをルートにするため)
		if ($normalizedRelative -eq "sw.js") {
			$outputFile = Join-Path $root "sw.js"
			$mapUrl     = "sw.js.map"
		} else {
			$outputFile = Join-Path $jsMinDir $relativePath
			$mapUrl     = $normalizedRelative + '.map'
		}

		$outputDir = Split-Path -Parent $outputFile
		if (-not (Test-Path $outputDir)) {
			New-Item -ItemType Directory -Path $outputDir -Force | Out-Null
		}

		try {
			& terser $file.FullName --compress --mangle `
				--source-map "url='$mapUrl'" `
				--output $outputFile

			if ($LASTEXITCODE -ne 0) {
				throw "Terser が終了コード $LASTEXITCODE で失敗しました。"
			}

			Write-Host "圧縮完了: $relativePath -> $($outputFile.Substring($projectRoot.Length).TrimStart('\', '/'))"

			$rel = $outputFile.Substring($projectRoot.Length).TrimStart('\', '/')
			$processedFiles += ($rel -replace '\\', '/')
		}
		catch {
			Write-Error "Terser の実行中にエラーが発生しました ($relativePath): $_"
		}
	}
}

$endTime = (Get-Date).ToString("o")

$lines = @()
$lines += "**StartTime**: $startTime"
$lines += "**EndTime**: $endTime"
$lines += ""
$lines += "# Files"
if ($processedFiles.Count -eq 0) {
	$lines += "- (なし)"
} else {
	foreach ($f in $processedFiles) {
		$lines += "- $f"
	}
}

$lines -join "`n" | Out-File -FilePath $resultFile -Encoding utf8

Write-Host "すべての圧縮処理が完了しました: $jsMinDir"
Write-Host "ビルド結果を出力しました: $resultFile"