<#
account 担当: /account/* の HTTP プローブ（開発サーバー向け）。
使い方: pwsh -File tests/account/probe-http.ps1 [-BaseUrl http://127.0.0.1:8083]

前提: tests/account/setup-test-user.php で test-account を作成済みであること。
#>
param(
	[string]$BaseUrl = 'http://127.0.0.1:8083',
	[switch]$Admin
)

$ProgressPreference = 'SilentlyContinue'
$script:ok = 0
$script:ng = 0

function Check([string]$label, [bool]$cond, [string]$detail = '') {
	if ($cond) { $script:ok++; Write-Host ('[OK] ' + $label + $(if ($detail) { ' — ' + $detail } else { '' })) }
	else { $script:ng++; Write-Host ('[NG] ' + $label + $(if ($detail) { ' — ' + $detail } else { '' })) }
}

function Get-Page([string]$path, $session = $null) {
	$req = @{
		Uri = $BaseUrl + $path
		MaximumRedirection = 0
		SkipHttpErrorCheck = $true
		ErrorAction = 'SilentlyContinue'
		TimeoutSec = 30
	}
	if ($session) { $req['WebSession'] = $session }
	return Invoke-WebRequest @req
}

function New-Session {
	$s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
	$body = '{"user":"test-account","password":"testpass123","cf-turnstile-response":""}'
	$r = Invoke-WebRequest -Uri ($BaseUrl + '/api/act/login') -Method POST -ContentType 'application/json' -Body $body -WebSession $s -SkipHttpErrorCheck -TimeoutSec 30
	$j = $r.Content | ConvertFrom-Json
	if (-not $j.status) { Write-Host ('[NG] login failed — ' + $r.Content); $script:ng++; return $null }
	return $s
}

Write-Host '=== 未ログイン ==='
$r = Get-Page '/account'
Check '/account 302 → /account/login' ($r.StatusCode -eq 302 -and ([string]$r.Headers['Location']).StartsWith('/account/login')) ('status=' + $r.StatusCode)
foreach ($p in @('/account/login', '/account/signup', '/account/reset-password', '/account/help', '/account/benefits')) {
	$r = Get-Page $p
	Check ($p + ' 200') ($r.StatusCode -eq 200) ('status=' + $r.StatusCode)
}
# /account/recover は token 無しで V1 どおり 400（「リンクが不正です」）
$r = Get-Page '/account/recover'
Check '/account/recover(tokenなし) 400' ($r.StatusCode -eq 400) ('status=' + $r.StatusCode)
foreach ($p in @('/account/info', '/account/info/login-history', '/account/survey', '/account/check', '/account/point', '/account/link', '/account/notice', '/account/admin', '/account/notice/admin')) {
	$r = Get-Page $p
	Check ($p + ' 302 ログイン') ($r.StatusCode -eq 302 -and ([string]$r.Headers['Location']).StartsWith('/account/login')) ('status=' + $r.StatusCode)
}
$r = Get-Page '/account/verify'
Check '/account/verify 400' ($r.StatusCode -eq 400) ('status=' + $r.StatusCode)
$r = Get-Page '/account/basic-auth'
Check '/account/basic-auth 401 + WWW-Authenticate' ($r.StatusCode -eq 401 -and [string]$r.Headers['WWW-Authenticate'] -ne '') ('status=' + $r.StatusCode)

$r = Get-Page '/'
Check 'ヘッダー通知ベルは未ログインでは非表示' (-not ([string]$r.Content).Contains('data-btn="notificationMenu"'))

Write-Host '=== ログイン後 ==='
$s = New-Session
if ($s) {
	$authed = @(
		'/account', '/account/info', '/account/info/edit', '/account/info/security', '/account/info/graph',
		'/account/info/favorites', '/account/info/leave', '/account/info/login-history',
		'/account/point', '/account/notice', '/account/link', '/account/survey', '/account/survey/add',
		'/account/check', '/account/check/add', '/account/help'
	)
	foreach ($p in $authed) {
		$r = Get-Page $p $s
		$h1 = ''
		if ($r.Content -match '<h1>(.*?)</h1>') { $h1 = $Matches[1] }
		Check ($p + ' 200') ($r.StatusCode -eq 200) ('status=' + $r.StatusCode + ' h1=' + $h1)
	}
	$r = Get-Page '/account/info/notifications' $s
	Check '/account/info/notifications 404（通知ページ廃止）' ($r.StatusCode -eq 404) ('status=' + $r.StatusCode)
	$r = Get-Page '/' $s
	Check 'ヘッダー通知ベル（ログイン中 data-logged-in=1）' (([string]$r.Content).Contains('data-btn="notificationMenu"') -and ([string]$r.Content).Contains('data-logged-in="1"'))
	# リダイレクト（ログイン済み）
	$redir = @(
		@{ path = '/account/notifications'; loc = '/account' },
		@{ path = '/account/favorites'; loc = '/account/info/favorites' },
		@{ path = '/account/totp'; loc = '/account' }
	)
	foreach ($t in $redir) {
		$r = Get-Page $t.path $s
		$loc = [string]$r.Headers['Location']
		Check ($t.path + ' 302 ' + $t.loc) ($r.StatusCode -eq 302 -and $loc.StartsWith($t.loc)) ('status=' + $r.StatusCode + ' loc=' + $loc)
	}
	if ($Admin) {
		# role>=3: 管理ページが表示できる
		$adminPages = @(
			'/account/admin', '/account/admin/users', '/account/admin/check', '/account/admin/survey',
			'/account/admin/comment', '/account/admin/mode', '/account/admin/info-panel', '/account/admin/contact',
			'/account/admin/point', '/account/admin/report/user', '/account/notice/admin', '/account/notice/admin/add'
		)
		foreach ($p in $adminPages) {
			$r = Get-Page $p $s
			$h1 = ''
			if ($r.Content -match '<h1>(.*?)</h1>') { $h1 = $Matches[1] }
			Check ($p + ' 200（管理者表示）') ($r.StatusCode -eq 200) ('status=' + $r.StatusCode + ' h1=' + $h1)
		}
	} else {
		# role=0 では管理ページは /account へ
		$r = Get-Page '/account/admin' $s
		$loc = [string]$r.Headers['Location']
		Check '/account/admin(role0) 302 /account' ($r.StatusCode -eq 302 -and $loc -eq '/account') ('status=' + $r.StatusCode + ' loc=' + $loc)
		$r = Get-Page '/account/notice/admin' $s
		$loc = [string]$r.Headers['Location']
		Check '/account/notice/admin(role0) 302 /account' ($r.StatusCode -eq 302 -and $loc -eq '/account') ('status=' + $r.StatusCode + ' loc=' + $loc)
	}
	# 最後にログアウト（APIのみ。以降セッション無効になるため他の検証より後）
	$r = Invoke-WebRequest -Uri ($BaseUrl + '/api/act/logout') -Method POST -ContentType 'application/json' -Body '{}' -WebSession $s -SkipHttpErrorCheck -TimeoutSec 30
	Check '/api/act/logout 200' ($r.StatusCode -eq 200) ('status=' + $r.StatusCode)
	$r = Get-Page '/account/logout' $s
	Check '/account/logout 404（APIのみ）' ($r.StatusCode -eq 404) ('status=' + $r.StatusCode)
	$r = Get-Page '/account' $s
	Check 'ログアウト後 /account はログインへ' ($r.StatusCode -eq 302 -and ([string]$r.Headers['Location']).StartsWith('/account/login')) ('status=' + $r.StatusCode)
}

Write-Host '=== V2 既存ページ（回帰） ==='
foreach ($p in @('/', '/map', '/search', '/docs', '/notice')) {
	$r = Get-Page $p
	Check ($p + ' 200') ($r.StatusCode -eq 200) ('status=' + $r.StatusCode)
}
$r = Get-Page '/nonexistent-page'
Check '/nonexistent-page 404' ($r.StatusCode -eq 404) ('status=' + $r.StatusCode)

Write-Host ''
Write-Host ('RESULT: ' + $script:ok + ' ok / ' + $script:ng + ' ng')
if ($script:ng -gt 0) { exit 1 }
