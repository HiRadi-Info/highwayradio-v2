param([string]$BaseUrl = "http://127.0.0.1:8080")

$ErrorActionPreference = "Stop"
$failures = New-Object System.Collections.Generic.List[string]
$checks = @(
	@{ Path = "/"; Status = 200; Marker = 'view-transition' },
	@{ Path = "/about-site"; Status = 200; Marker = 'このサイトについて' },
	@{ Path = "/map"; Status = 200; Marker = 'id="map"' },
	@{ Path = "/search"; Status = 200; Marker = 'search-results' },
	@{ Path = "/docs"; Status = 200; Marker = '資料' },
	@{ Path = "/docs/%E3%83%8F%E3%82%A4%E3%82%A6%E3%82%A7%E3%82%A4%E3%83%A9%E3%82%B8%E3%82%AA%E3%81%A8%E3%81%AF"; Status = 200; Marker = 'ハイウェイラジオとは' },
	@{ Path = "/detail/E14-%E5%B8%82%E5%B7%9D"; Status = 200; Marker = '市川' },
	@{ Path = "/detail/E14-%E5%B8%82%E5%B7%9D"; Status = 200; Marker = '周辺の局' },
	@{ Path = "/history/E14-%E5%B8%82%E5%B7%9D"; Status = 200; Marker = '更新履歴' },
	@{ Path = "/analyze"; Status = 200; Marker = 'DeepSeekによる分析' },
	@{ Path = "/analyze/deepseek-1"; Status = 200; Marker = '思考ログ' },
	@{ Path = "/my"; Status = 200; Marker = '基本情報' },
	@{ Path = "/config-site"; Status = 200; Marker = '構成図' },
	@{ Path = "/api-docs"; Status = 200; Marker = 'API一覧' },
	@{ Path = "/account/benefits"; Status = 200; Marker = 'アカウント' },
	@{ Path = "/app/windows"; Status = 200; Marker = 'Windows アプリ' },
	@{ Path = "/discord"; Status = 200; Marker = 'discord.com/widget' },
	@{ Path = "/logo"; Status = 200; Marker = 'NEXCO' },
	@{ Path = "/logo/highway"; Status = 200; Marker = '東日本高速道路' },
	@{ Path = "/beta"; Status = 200; Marker = 'β機能' },
	@{ Path = "/web/numbering"; Status = 200; Marker = 'ナンバリングジェネレーター' },
	@{ Path = "/user/yu-"; Status = 200; Marker = 'yu-' },
	@{ Path = "/api/map/stations"; Status = 200; Marker = '"status":true' },
	@{ Path = "/app/mobile/"; Status = 200; Marker = 'ハイウェイラジオ 受信マップ' },
	@{ Path = "/account/login"; Status = 200; Marker = 'ログイン' },
	@{ Path = "/api/mobile/list"; Status = 200; Marker = '"status": true' },
	@{ Path = "/nonexistent-page-xyz"; Status = 404; Marker = '404' }
)

foreach ($check in $checks) {
	$url = $BaseUrl + $check.Path
	try {
		$response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 30 -SkipHttpErrorCheck
		$code = [int] $response.StatusCode
		$content = [string] $response.Content
	} catch {
		$code = 0
		$content = ""
	}

	if ($code -ne $check.Status) {
		$failures.Add("$url : status $code (expected $($check.Status))")
		continue
	}
	if ($content -notmatch [regex]::Escape($check.Marker)) {
		$failures.Add("$url : marker '$($check.Marker)' not found")
	}
}

# トップページから参照される /assets/ の配信確認
try {
	$homeResponse = Invoke-WebRequest -Uri ($BaseUrl + "/") -UseBasicParsing -TimeoutSec 30
	$assetMatches = [regex]::Matches([string] $homeResponse.Content, '(?:src|href)="(/assets/[^"]+)"')
	$seen = @{}
	foreach ($match in $assetMatches) {
		$assetPath = $match.Groups[1].Value
		if ($seen.ContainsKey($assetPath)) { continue }
		$seen[$assetPath] = $true
		$assetResponse = Invoke-WebRequest -Uri ($BaseUrl + $assetPath) -UseBasicParsing -TimeoutSec 30 -SkipHttpErrorCheck
		if ([int] $assetResponse.StatusCode -ne 200) {
			$failures.Add("$assetPath : status $($assetResponse.StatusCode)")
		}
	}
	if ($seen.Count -eq 0) {
		$failures.Add("/ : /assets/ への参照が見つかりません（Vite ビルド未実行？）")
	}
} catch {
	$failures.Add("/ : assets 檢查で例外: $($_.Exception.Message)")
}

if ($failures.Count -gt 0) {
	Write-Host "SMOKE FAILED ($($failures.Count))" -ForegroundColor Red
	foreach ($failure in $failures) { Write-Host "  - $failure" -ForegroundColor Red }
	exit 1
}

Write-Host "SMOKE OK ($($checks.Count) pages + assets)" -ForegroundColor Green
exit 0
