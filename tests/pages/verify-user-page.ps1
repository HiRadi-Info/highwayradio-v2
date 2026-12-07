# Lead: /user/{user_id} 刷新の HTTP 検証（開発サーバー向け）
# 使い方: pwsh -File tests/pages/verify-user-page.ps1 [-BaseUrl http://127.0.0.1:8080]
param(
	[string]$BaseUrl = 'http://127.0.0.1:8080'
)

$ErrorActionPreference = 'Stop'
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

function Get-Json([string]$path, $session = $null) {
	$page = Get-Page $path $session
	$json = $null
	try { $json = $page.Content | ConvertFrom-Json } catch { $json = $null }
	return @{ code = [int]$page.StatusCode; json = $json; body = [string]$page.Content }
}

function Post-Json([string]$path, [string]$body, $session = $null) {
	$req = @{
		Uri = $BaseUrl + $path
		Method = 'POST'
		ContentType = 'application/json'
		Body = $body
		SkipHttpErrorCheck = $true
		ErrorAction = 'SilentlyContinue'
		TimeoutSec = 30
	}
	if ($session) { $req['WebSession'] = $session }
	$page = Invoke-WebRequest @req
	$json = $null
	try { $json = $page.Content | ConvertFrom-Json } catch { $json = $null }
	return @{ code = [int]$page.StatusCode; json = $json; body = [string]$page.Content }
}

function Put-Json([string]$path, [string]$body, $session = $null) {
	$req = @{
		Uri = $BaseUrl + $path
		Method = 'PUT'
		ContentType = 'application/json'
		Body = $body
		SkipHttpErrorCheck = $true
		ErrorAction = 'SilentlyContinue'
		TimeoutSec = 30
	}
	if ($session) { $req['WebSession'] = $session }
	$page = Invoke-WebRequest @req
	$json = $null
	try { $json = $page.Content | ConvertFrom-Json } catch { $json = $null }
	return @{ code = [int]$page.StatusCode; json = $json; body = [string]$page.Content }
}

function Get-FollowNotificationCount([string]$target, [string]$follower, [switch]$Clean) {
	$phpArgs = @('tests/pages/follow-notification-check.php', $target, $follower)
	if ($Clean) { $phpArgs += '--clean' }
	$out = & php @phpArgs 2>$null
	try { $json = ($out -join "`n") | ConvertFrom-Json } catch { return -1 }
	if ($json.status -ne $true) { return -1 }
	return [int]$json.count
}

Write-Host '=== 未ログイン: /user/yu- のレイアウト ==='
$page = Get-Page '/user/yu-'
$body = [string]$page.Content
Check '/user/yu- 200' ($page.StatusCode -eq 200) ('status=' + $page.StatusCode)
foreach ($needle in @(
	'user-page', 'user-profile-card', 'user-profile-head', 'user-name',
	'user-profile-meta', 'user-profile-id',
	'data-contribution-open', 'user-contribution-source', 'contrib-summary',
	'user-tabs', 'data-user-tab="survey"', 'data-user-tab="check"',
	'data-user-sort', 'data-user-activity',
	'data-api-url="/api/user/activity"', 'data-user-id="yu-"',
	'フォロワー', 'フォロー', '@yu-'
)) {
	Check ('page contains ' + $needle) ($body.Contains($needle))
}
Check '未ログインはフォローボタンなし' (-not $body.Contains('data-follow-user="yu-"'))
Check '未ログインは報告ボタンなし' (-not $body.Contains('data-report-user="yu-"'))
Check '現地調査タブが初期アクティブ' ($body.Contains('data-user-tab="survey"') -and $body.Contains('is-active'))
Check '現地調査一覧が SSR されている' ($body.Contains('tile-container') -or $body.Contains('まだ現地調査の投稿はありません'))
Check '予備調査パネルは lazy 読み込み' ($body.Contains('data-user-panel="check"') -and $body.Contains('data-lazy="1"'))
Check 'フォロワー/フォローがモーダルボタン' ($body.Contains('data-follow-list="followers"') -and $body.Contains('data-follow-list="following"'))
Check 'フォロー一覧 API URL が出力' ($body.Contains('/api/user/follows'))

Write-Host '=== 非公開・不存在 ==='
$hidden = Get-Page '/user/nakui'
Check '非公開ユーザーは 200 + 非公開メッセージ' ($hidden.StatusCode -eq 200 -and ([string]$hidden.Content).Contains('非公開です'))
$missing = Get-Page '/user/____no_such_user____'
Check '不存在ユーザーは 200 + 見つかりません' ($missing.StatusCode -eq 200 -and ([string]$missing.Content).Contains('見つかりません'))

Write-Host '=== API: /api/user/activity ==='
$surveyApi = Get-Json '/api/user/activity?user_id=yu-&type=survey&sort=date&order=DESC'
Check 'activity(survey) 200 status=true' ($surveyApi.code -eq 200 -and $surveyApi.json.status -eq $true) ('code=' + $surveyApi.code)
Check 'activity(survey) html あり' ($null -ne $surveyApi.json.data -and ([string]$surveyApi.json.data.html).Length -gt 0)
Check 'activity(survey) sort/order エコー' ($surveyApi.json.data.sort -eq 'date' -and $surveyApi.json.data.order -eq 'DESC')
$checkApi = Get-Json '/api/user/activity?user_id=yu-&type=check&sort=count&order=DESC'
Check 'activity(check) 200 status=true' ($checkApi.code -eq 200 -and $checkApi.json.status -eq $true) ('code=' + $checkApi.code)
Check 'activity(check) 行が返る' (([string]$checkApi.json.data.html).Contains('user-check-item') -or ([string]$checkApi.json.data.html).Contains('まだ予備調査の記録はありません'))
$checkUpdated = Get-Json '/api/user/activity?user_id=yu-&type=check&sort=updated&order=DESC'
Check 'activity(check, updated) 200' ($checkUpdated.code -eq 200 -and $checkUpdated.json.status -eq $true)
$badType = Get-Json '/api/user/activity?user_id=yu-&type=bad'
Check 'activity type 不正は 400 code 1' ($badType.code -eq 400 -and $badType.json.code -eq 1) ('code=' + $badType.code)
$noUser = Get-Json '/api/user/activity?type=survey'
Check 'activity user_id なしは 400 code 1' ($noUser.code -eq 400 -and $noUser.json.code -eq 1)
$notFound = Get-Json '/api/user/activity?user_id=____nope____&type=survey'
Check 'activity 不存在ユーザーは 404 code 2' ($notFound.code -eq 404 -and $notFound.json.code -eq 2) ('code=' + $notFound.code)
$hiddenApi = Get-Json '/api/user/activity?user_id=nakui&type=survey'
Check 'activity 非公開ユーザーは 403 code 3' ($hiddenApi.code -eq 403 -and $hiddenApi.json.code -eq 3) ('code=' + $hiddenApi.code)

Write-Host '=== API: /api/user/follows ==='
$followersApi = Get-Json '/api/user/follows?user_id=yu-&type=followers'
Check 'follows(followers) 200 status=true' ($followersApi.code -eq 200 -and $followersApi.json.status -eq $true) ('code=' + $followersApi.code)
Check 'follows(followers) users 配列' ($null -ne $followersApi.json.data -and $null -ne $followersApi.json.data.users)
$followingApi = Get-Json '/api/user/follows?user_id=yu-&type=following'
Check 'follows(following) 200 status=true' ($followingApi.code -eq 200 -and $followingApi.json.status -eq $true)
$badFollowType = Get-Json '/api/user/follows?user_id=yu-&type=bad'
Check 'follows type 不正は 400 code 1' ($badFollowType.code -eq 400 -and $badFollowType.json.code -eq 1) ('code=' + $badFollowType.code)
$followsMissing = Get-Json '/api/user/follows?user_id=____nope____&type=followers'
Check 'follows 不存在ユーザーは 404 code 2' ($followsMissing.code -eq 404 -and $followsMissing.json.code -eq 2)
$followsHidden = Get-Json '/api/user/follows?user_id=nakui&type=followers'
Check 'follows 非公開ユーザーは 403 code 3' ($followsHidden.code -eq 403 -and $followsHidden.json.code -eq 3) ('code=' + $followsHidden.code)

Write-Host '=== 未ログイン API ==='
$followUnauth = Post-Json '/api/user/follow' '{"target":"yu-","action":"follow"}'
Check '未ログイン follow は 401 code -1' ($followUnauth.code -eq 401 -and $followUnauth.json.code -eq -1) ('code=' + $followUnauth.code)
$reportUnauth = Post-Json '/api/report/user' '{"target":"yu-","reason":"spam","detail":"x"}'
Check '未ログイン report は 401' ($reportUnauth.code -eq 401)

Write-Host '=== ログイン（test-account） ==='
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$login = Post-Json '/api/act/login' '{"user":"test-account","password":"testpass123","cf-turnstile-response":""}' $session
Check 'login 成功' ($login.code -eq 200 -and $login.json.status -eq $true) ($login.body)

if ($login.json.status -eq $true) {
	$loggedIn = Get-Page '/user/yu-' $session
	$lb = [string]$loggedIn.Content
	Check 'ログイン中はフォローボタンあり' ($lb.Contains('data-follow-user="yu-"'))
	Check 'ログイン中は報告ボタンあり' ($lb.Contains('data-report-user="yu-"'))
	Check '報告ボタンはアイコンのみ（テキストなし）' ($lb.Contains('user-report-btn') -and $lb.Contains('aria-label="報告"'))

	# フォロワー数の初期値を取得（ヘッダの data-followers-count）
	$followersBefore = -1
	if ($lb -match 'data-followers-count>(\d+)') { $followersBefore = [int]$Matches[1] }
	Check 'フォロワー数が出力される' ($followersBefore -ge 0) ('followers=' + $followersBefore)

	# フォロー通知（DB）: フォロー前にテスト由来の通知をクリーン
	$null = Get-FollowNotificationCount 'yu-' 'test-account' -Clean
	$notifBefore = Get-FollowNotificationCount 'yu-' 'test-account'
	Check 'follow 通知の初期件数取得' ($notifBefore -ge 0) ('count=' + $notifBefore)

	$follow = Post-Json '/api/user/follow' '{"target":"yu-","action":"follow"}' $session
	Check 'follow 成功' ($follow.code -eq 200 -and $follow.json.status -eq $true -and $follow.json.following -eq $true) ($follow.body)
	Check 'follow でフォロワー +1' ($follow.json.followers -eq ($followersBefore + 1)) ('before=' + $followersBefore + ' after=' + $follow.json.followers)

	$after = Get-Page '/user/yu-' $session
	$ab = [string]$after.Content
	Check 'ページに data-following="1"' ($ab.Contains('data-following="1"'))
	Check 'ページのフォロワー数が +1' ($ab.Contains('data-followers-count>' + ($followersBefore + 1) + '<'))

	Check 'follow で通知が1件作成される' ((Get-FollowNotificationCount 'yu-' 'test-account') -eq ($notifBefore + 1)) ('before=' + $notifBefore)
	$followAgain = Post-Json '/api/user/follow' '{"target":"yu-","action":"follow"}' $session
	Check '再フォローは成功（二重フォロー許容）' ($followAgain.code -eq 200 -and $followAgain.json.status -eq $true)
	Check '再フォローでは通知が増えない' ((Get-FollowNotificationCount 'yu-' 'test-account') -eq ($notifBefore + 1))

	# フォロワー一覧 API（ログイン中）
	$followersAfter = Get-Json '/api/user/follows?user_id=yu-&type=followers' $session
	$hasTestAccount = @($followersAfter.json.data.users | Where-Object { $_.user_id -eq 'test-account' }).Count -eq 1
	Check 'フォロワー一覧に test-account が含まれる' ($followersAfter.code -eq 200 -and $hasTestAccount) ('total=' + $followersAfter.json.data.total)
	$testFollowing = Get-Json '/api/user/follows?user_id=test-account&type=following' $session
	$hasYu = @($testFollowing.json.data.users | Where-Object { $_.user_id -eq 'yu-' }).Count -eq 1
	Check 'フォロー一覧に yu- が含まれる' ($testFollowing.code -eq 200 -and $hasYu)

	# 通知設定・通知 API・ヘッダー通知ベル
	$notifSettings = Get-Json '/api/act/notification/settings' $session
	Check '通知設定に follow（既定ON）' ($notifSettings.code -eq 200 -and $notifSettings.json.settings.follow -eq 1) ($notifSettings.body)
	$infoHome = Get-Page '/account/info' $session
	Check '通知設定にフォロー checkbox' (([string]$infoHome.Content).Contains('name="type" value="follow"'))
	$notifApi = Get-Json '/api/act/notification' $session
	Check '通知 API 200' ($notifApi.code -eq 200 -and $notifApi.json.status -eq $true) ('code=' + $notifApi.code)
	$homeLoggedIn = Get-Page '/' $session
	Check 'ヘッダー通知ベル（常設・ログイン中）' (([string]$homeLoggedIn.Content).Contains('data-btn="notificationMenu"') -and ([string]$homeLoggedIn.Content).Contains('data-logged-in="1"'))
	$notifPageGone = Get-Page '/account/info/notifications' $session
	Check '通知ページ廃止（/account/info/notifications 404）' ($notifPageGone.StatusCode -eq 404) ('status=' + $notifPageGone.StatusCode)
	$legacyNotif = Get-Page '/account/notifications' $session
	Check '旧通知URLは /account へ302' ($legacyNotif.StatusCode -eq 302 -and ([string]$legacyNotif.Headers['Location']) -eq '/account') ('status=' + $legacyNotif.StatusCode + ' loc=' + [string]$legacyNotif.Headers['Location'])

	$unfollow = Post-Json '/api/user/follow' '{"target":"yu-","action":"unfollow"}' $session
	Check 'unfollow 成功' ($unfollow.code -eq 200 -and $unfollow.json.status -eq $true -and $unfollow.json.following -eq $false) ($unfollow.body)
	Check 'unfollow でフォロワー戻る' ($unfollow.json.followers -eq $followersBefore)
	$null = Get-FollowNotificationCount 'yu-' 'test-account' -Clean
	$self = Post-Json '/api/user/follow' '{"target":"test-account","action":"follow"}' $session
	Check '自分自身への follow は 400 code 3' ($self.code -eq 400 -and $self.json.code -eq 3) ('code=' + $self.code)

	# 報告 API（テスト用ファイルを後で削除）
	$reportDir = Join-Path (Get-Location) 'data/internal/report_user'
	$beforeFiles = @()
	if (Test-Path $reportDir) { $beforeFiles = @(Get-ChildItem $reportDir -Filter '*.txt' | ForEach-Object { $_.Name }) }
	$report = Post-Json '/api/report/user' '{"target":"yu-","reason":"spam","detail":"verify-user-page test report"}' $session
	Check 'report 成功' ($report.code -eq 200 -and $report.json.status -eq $true) ($report.body)
	$afterFiles = @()
	if (Test-Path $reportDir) { $afterFiles = @(Get-ChildItem $reportDir -Filter '*.txt' | ForEach-Object { $_.Name }) }
	$newFiles = @($afterFiles | Where-Object { $beforeFiles -notcontains $_ })
	Check 'report ファイルが保存される' ($newFiles.Count -eq 1) ('new=' + ($newFiles -join ','))
	if ($newFiles.Count -eq 1) {
		$content = Get-Content (Join-Path $reportDir $newFiles[0]) -Raw
		Check 'report ファイルに Target=yu- と Detail' ($content.Contains('Target: yu-') -and $content.Contains('verify-user-page test report'))
		Remove-Item (Join-Path $reportDir $newFiles[0]) -Force
	}
	$selfReport = Post-Json '/api/report/user' '{"target":"test-account","reason":"spam","detail":"self"}' $session
	Check '自分自身への report は 400 code 4' ($selfReport.code -eq 400 -and $selfReport.json.code -eq 4) ('code=' + $selfReport.code)

	# プロフィール編集: リンク最大5件
	$editPage = Get-Page '/account/info/edit' $session
	Check 'プロフィール編集にリンク fieldset' ([string]$editPage.Content).Contains('data-profile-links')
	# 前回の検証キャッシュが残っていると verified が引き継がれるため、先に消す
	$null = & php tests/pages/profile-link-verify-cache.php test-account --clear 2>$null
	$linkBody = '{"name":"テストアカウント","email":"test@example.com","desc":"","location":"","pass0":"","pass1":"","pass2":"","cf-turnstile-response":"","links":[{"name":"Example","url":"example.com"},{"name":"Site","url":"https://example.org"}]}'
	$edit = Post-Json '/api/act/edit' $linkBody $session
	Check 'links 2件の保存成功' ($edit.code -eq 200 -and $edit.json.status -eq $true) ($edit.body)
	$testProfile = Get-Page '/user/test-account'
	$tp = [string]$testProfile.Content
	Check 'プロフィールにリンク2件表示' ($tp.Contains('user-link-list') -and $tp.Contains('Example') -and $tp.Contains('https://example.org'))
	Check 'リンクに rel="me"' ($tp.Contains('rel="me noopener noreferrer"'))
	Check '保存 API が links の verified を返す' ($null -ne $edit.json.links -and @($edit.json.links).Count -eq 2 -and @($edit.json.links | Where-Object { $_.verified -eq $true }).Count -eq 0) ('links=' + ($edit.json.links | ConvertTo-Json -Compress))
	$editAfter = Get-Page '/account/info/edit' $session
	$ea = [string]$editAfter.Content
	Check '編集画面の削除ボタンが赤 outline' ($ea.Contains('data-link-remove') -and $ea.Contains('btn outline red icon-only'))
	Check '編集画面の送信ボタンに data-edit-submit（削除ボタン置換バグの回帰）' ($ea.Contains('data-edit-submit'))
	Check '編集画面に本人確認バッジの要素' ($ea.Contains('data-link-verified'))
	# 本人確認キャッシュを入れて、プロフィールの認証バッジ表示を確認する（表示のみ・取得判定は verifier テストで検証）
	$seed = (& php tests/pages/profile-link-verify-cache.php test-account 2>$null) -join "`n" | ConvertFrom-Json
	Check '検証用の本人確認キャッシュを投入' ($seed.status -eq $true -and $seed.count -eq 2) ('count=' + $seed.count)
	$verifiedProfile = Get-Page '/user/test-account'
	Check '本人確認済みバッジが表示される' (([string]$verifiedProfile.Content).Contains('user-link-verified'))
	$null = & php tests/pages/profile-link-verify-cache.php test-account --clear 2>$null
	$six = '{"name":"テストアカウント","email":"test@example.com","desc":"","location":"","pass0":"","pass1":"","pass2":"","cf-turnstile-response":"","links":[{"name":"1","url":"https://a.example"},{"name":"2","url":"https://b.example"},{"name":"3","url":"https://c.example"},{"name":"4","url":"https://d.example"},{"name":"5","url":"https://e.example"},{"name":"6","url":"https://f.example"}]}'
	$sixRes = Post-Json '/api/act/edit' $six $session
	Check 'links 6件は 400 code 10' ($sixRes.code -eq 400 -and $sixRes.json.code -eq 10) ('code=' + $sixRes.code + ' body=' + $sixRes.body)
	# 後片付け: リンクを空に戻す
	$clear = '{"name":"テストアカウント","email":"test@example.com","desc":"","location":"","pass0":"","pass1":"","pass2":"","cf-turnstile-response":"","links":[]}'
	$null = Post-Json '/api/act/edit' $clear $session
	$null = & php tests/pages/profile-link-verify-cache.php test-account --clear 2>$null

	Write-Host '=== プロフィール公開設定（visibility） ==='
	$vis = Put-Json '/api/act/visibility' '{"flags":32}' $session
	Check 'visibility flags=32 保存' ($vis.code -eq 200 -and $vis.json.status -eq $true) ($vis.body)
	$selfPage = Get-Page '/user/test-account' $session
	$selfBody = [string]$selfPage.Content
	Check 'フォロー数が非公開表示' ($selfBody.Contains('フォロワー 非公開'))
	Check 'フォロー数ボタンが消える' (-not $selfBody.Contains('data-follow-list="followers"'))
	$followHiddenApi = Get-Json '/api/user/follows?user_id=test-account&type=followers'
	Check 'follows は 403 code 4（非公開設定）' ($followHiddenApi.code -eq 403 -and $followHiddenApi.json.code -eq 4) ('code=' + $followHiddenApi.code)

	$null = Put-Json '/api/act/visibility' '{"flags":16}' $session
	$checkHidden = Get-Json '/api/user/activity?user_id=test-account&type=check'
	Check '予備調査の記録が非公開（API）' ($checkHidden.code -eq 200 -and ([string]$checkHidden.json.data.html).Contains('予備調査') -and ([string]$checkHidden.json.data.html).Contains('非公開'))
	$surveyNormal = Get-Json '/api/user/activity?user_id=test-account&type=survey'
	Check '予備調査のみ非公開なら現地調査は通常' ($surveyNormal.code -eq 200 -and ([string]$surveyNormal.json.data.html).Contains('まだ現地調査の投稿はありません'))

	$null = Put-Json '/api/act/visibility' '{"flags":4}' $session
	$surveyHidden = Get-Json '/api/user/activity?user_id=test-account&type=survey'
	Check '現地調査の記録が非公開（API）' ($surveyHidden.code -eq 200 -and ([string]$surveyHidden.json.data.html).Contains('現地調査') -and ([string]$surveyHidden.json.data.html).Contains('非公開'))
	$checkNormal = Get-Json '/api/user/activity?user_id=test-account&type=check'
	Check '現地調査のみ非公開なら予備調査は通常' ($checkNormal.code -eq 200 -and ([string]$checkNormal.json.data.html).Contains('まだ予備調査の記録はありません'))

	$null = Put-Json '/api/act/visibility' '{"flags":63}' $session
	$fullyHidden = Get-Page '/user/test-account' $session
	Check 'flags=63 は全体非公開（V1互換 &14==14）' (([string]$fullyHidden.Content).Contains('指定されたユーザーは非公開です'))
	$fullyHiddenApi = Get-Json '/api/user/activity?user_id=test-account&type=survey'
	Check '全体非公開は activity 403 code 3' ($fullyHiddenApi.code -eq 403 -and $fullyHiddenApi.json.code -eq 3)
	$fullyHiddenFollows = Get-Json '/api/user/follows?user_id=test-account&type=followers'
	Check '全体非公開は follows 403 code 3' ($fullyHiddenFollows.code -eq 403 -and $fullyHiddenFollows.json.code -eq 3)

	# 後片付け: 公開設定を初期値（0）へ
	$null = Put-Json '/api/act/visibility' '{"flags":0}' $session
	$restored = Get-Page '/user/test-account' $session
	Check '公開設定を0に戻すと再表示' (([string]$restored.Content).Contains('data-follow-list="followers"'))

	$null = Post-Json '/api/act/logout' '{}' $session
}

Write-Host ''
Write-Host ('RESULT: OK=' + $script:ok + ' NG=' + $script:ng)
if ($script:ng -gt 0) { exit 1 }
exit 0
