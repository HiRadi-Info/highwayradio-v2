# pages 担当: HTTP スモーク検証（8082 などの開発サーバー向け）
# 使い方: powershell -ExecutionPolicy Bypass -File tests/pages/verify-http.ps1 [-BaseUrl http://127.0.0.1:8082]
param(
	[string]$BaseUrl = 'http://127.0.0.1:8082'
)

$ErrorActionPreference = 'Stop'
$script:ok = 0
$script:ng = 0

function Get-Http([string]$path) {
	$url = $BaseUrl + $path
	try {
		$response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 15
		$contentType = ''
		if ($null -ne $response.Headers['Content-Type']) {
			$contentType = [string]($response.Headers['Content-Type'])
		}
		return @{ code = [int]$response.StatusCode; body = [string]$response.Content; contentType = $contentType }
	} catch {
		$response = $_.Exception.Response
		if ($null -ne $response) {
			return @{ code = [int]$response.StatusCode; body = ''; contentType = '' }
		}
		throw
	}
}

function Assert([string]$label, [bool]$condition, [string]$detail = '') {
	if ($condition) {
		$script:ok++
		$suffix = ''
		if ($detail -ne '') { $suffix = ' (' + $detail + ')' }
		Write-Output ('[OK] ' + $label + $suffix)
	} else {
		$script:ng++
		$suffix = ''
		if ($detail -ne '') { $suffix = ' (' + $detail + ')' }
		Write-Output ('[NG] ' + $label + $suffix)
	}
}

$encodedDocTitle = [uri]::EscapeDataString('ハイウェイラジオとは')
$encodedIchikawa = [uri]::EscapeDataString('E14-市川')
$encodedHasuda = [uri]::EscapeDataString('E4-蓮田')
$encodedQuery = [uri]::EscapeDataString('市川')

$routes = @(
	@{ path = '/'; code = 200 },
	@{ path = '/about-site'; code = 200 },
	@{ path = '/map'; code = 200 },
	@{ path = '/search'; code = 200 },
	@{ path = '/search/results'; code = 200 },
	@{ path = '/search/results?pref=12&mode=pref'; code = 200 },
	@{ path = ('/search/results?q=' + $encodedQuery); code = 200 },
	@{ path = '/docs'; code = 200 },
	@{ path = ('/docs/' + $encodedDocTitle); code = 200 },
	@{ path = ('/detail/' + $encodedIchikawa); code = 200 },
	@{ path = '/detail/019dfd72-89d7-7013-a6c3-63a72bf3da76'; code = 200 },
	@{ path = '/notice'; code = 200 },
	@{ path = '/terms'; code = 200 },
	@{ path = '/privacy'; code = 200 },
	@{ path = '/version'; code = 200 },
	@{ path = '/link'; code = 200 },
	@{ path = '/contact'; code = 200 },
	@{ path = '/api/map/stations'; code = 200 },
	@{ path = '/sitemap.xml'; code = 200 },
	@{ path = '/nonexistent'; code = 404 }
)

foreach ($route in $routes) {
	$response = Get-Http $route.path
	Assert ('status ' + $route.path) ($response.code -eq $route.code) ('got ' + $response.code + ' / want ' + $route.code)
}

# /about は 301（curl でリダイレクトを追わずに確認）
$redirectCode = (& curl.exe -s -o NUL -w '%{http_code}' --max-redirs 0 ($BaseUrl + '/about')).Trim()
Assert '/about 301 redirect' ($redirectCode -eq '301') ('got ' + $redirectCode)

# API の中身
$apiResponse = Get-Http '/api/map/stations'
$json = $apiResponse.body | ConvertFrom-Json
Assert 'api status=true' ($json.status -eq $true)
Assert 'api 70 stations' ($json.data.Count -eq 70) ('count=' + $json.data.Count)
$withLines = @($json.data | Where-Object { $_.line_up.Count -gt 0 -or $_.line_down.Count -gt 0 })
Assert 'api has line coordinates' ($withLines.Count -gt 0) ('with lines=' + $withLines.Count)
$firstPoint = $json.data[0].line_down[0]
Assert 'api line point is [lng,lat]' ($null -ne $firstPoint -and $firstPoint.Count -eq 2)
Assert 'api content-type json' ($apiResponse.contentType -match 'application/json')

# ページの中身（実データ）
$detail = Get-Http ('/detail/' + $encodedIchikawa)
foreach ($needle in @('市川', '京葉道路', '岩槻道路管制', '運用中', '本データ', '2026/03/14', '710ebf9d4c34.webp', '京葉市川IC', '通過施設')) {
	Assert ('detail contains ' + $needle) ($detail.body.Contains($needle))
}

$comments = Get-Http ('/detail/' + $encodedHasuda)
Assert 'detail comments (蓮田)' ($comments.body.Contains('あああああ') -and $comments.body.Contains('は？ww'))

$docs = Get-Http ('/docs/' + $encodedDocTitle)
Assert 'docs renders markdown' ($docs.body.Contains('<h2'))
Assert 'docs renders toc' ($docs.body.Contains('目次') -and $docs.body.Contains('class="toc"'))

$search = Get-Http '/search/results?pref=12&mode=pref'
Assert 'search results pref=12' ($search.body.Contains('市川') -and $search.body.Contains('千葉'))
Assert 'search results has station tiles' ($search.body.Contains('tile'))

# 都道府県タイルは SSR ページ /search?pref=CODE へ遷移する（Turbo Frame 直リンク禁止）
$searchPage = Get-Http '/search'
Assert 'pref tile links to /search?pref=12' ($searchPage.body.Contains('href="/search?pref=12"'))
Assert 'no direct /search/results?pref= link' (-not $searchPage.body.Contains('/search/results?pref='))
$prefPage = Get-Http '/search?pref=12'
Assert 'search?pref=12 renders results' ($prefPage.body.Contains('千葉県') -and $prefPage.body.Contains('市川') -and $prefPage.body.Contains('検索結果'))
# pref ペインのページ送りは SSR ページ /search?pref=...&page=... へ通常遷移する
# （/search/results は frame の中身だけを返すため、通常遷移だと turbo-frame しか表示されない）
Assert 'pref results pagination stays on SSR page' (-not $prefPage.body.Contains('/search/results?pref='))

# --- task-6: 更新履歴 / 準備中ページ / 詳細ページ拡張 ---
$historyPage = Get-Http ('/history/' + $encodedIchikawa)
Assert 'history E14-市川' ($historyPage.code -eq 200 -and $historyPage.body.Contains('市川局 更新履歴') -and $historyPage.body.Contains('diff-field') -and $historyPage.body.Contains('yu-'))
$historyUuid = Get-Http '/history/019dfd72-89d7-7013-a6c3-63a72bf3da76'
Assert 'history UUID' ($historyUuid.code -eq 200 -and $historyUuid.body.Contains('市川局 更新履歴'))
$historyEmpty = Get-Http '/history/019e8391-cc0e-73f8-a46a-976f180edf17'
Assert 'history empty entries' ($historyEmpty.code -eq 200 -and $historyEmpty.body.Contains('まだ更新履歴がありません'))
$history404 = Get-Http '/history/00000000-0000-0000-0000-000000000000'
Assert 'history unknown 404' ($history404.code -eq 404)

# task-18 で実ページ化されたため、準備中のまま残るのは /app/ai のみ
$comingSoon = @(
	@{ path = '/app/ai'; feature = 'AI' }
)
foreach ($coming in $comingSoon) {
	$response = Get-Http $coming.path
	Assert ('coming-soon ' + $coming.path) ($response.code -eq 200 -and $response.body.Contains('準備中') -and $response.body.Contains($coming.feature))
}

$detail6 = Get-Http ('/detail/' + $encodedIchikawa)
Assert 'detail status panel real values' ($detail6.body.Contains('<strong class="status-all">70</strong>') -and $detail6.body.Contains('<strong class="status-check">1</strong>') -and $detail6.body.Contains('<strong class="status-survey">2</strong>') -and $detail6.body.Contains('<strong class="status-img">3</strong>') -and $detail6.body.Contains('<strong class="status-audio">0</strong>'))
Assert 'detail status panel latest tiles' ($detail6.body.Contains('現地調査更新') -and $detail6.body.Contains('latest-tile'))
Assert 'detail map data attributes' ($detail6.body.Contains('id="detail-map"') -and $detail6.body.Contains('data-detail-up') -and $detail6.body.Contains('data-detail-down'))
Assert 'detail distance text' ($detail6.body.Contains('上り線') -and $detail6.body.Contains('km'))
Assert 'detail history link' ($detail6.body.Contains('/history/019dfd72-89d7-7013-a6c3-63a72bf3da76'))

$map6 = Get-Http '/map'
Assert 'map status panel real values' ($map6.body.Contains('<strong class="status-all">70</strong>') -and $map6.body.Contains('survey-latest') -and $map6.body.Contains('latest-tile'))

$search6 = Get-Http '/search'
Assert 'pref tile survey counts' ($search6.body.Contains('title="現地調査数"') -and $search6.body.Contains('title="写真数"') -and $search6.body.Contains('title="音声数"'))

# --- task-10: 詳細基本情報 / 検索フィルタ / ユーザー検索 ---
$detail10 = Get-Http ('/detail/' + $encodedIchikawa)
Assert 'detail generation rows' ($detail10.body.Contains('【上り線】世代') -and $detail10.body.Contains('【下り線】世代') -and $detail10.body.Contains('第5世代'))
Assert 'detail updated fields' ($detail10.body.Contains('施設更新年') -and ([regex]::IsMatch($detail10.body, '2026/\d{2}/\d{2} \d{2}:\d{2}:\d{2}')))

$filteredStatus = Get-Http '/search/results?status=0'
Assert 'search status filter' ($filteredStatus.body.Contains('69件見つかりました'))
$filteredCombo = Get-Http '/search/results?status=0&operator=e-nexco-4&logic=and'
Assert 'search status+operator filter' ($filteredCombo.body.Contains('39件見つかりました') -and $filteredCombo.body.Contains('絞り込み中'))
$filteredPage = Get-Http '/search/results?status=0&operator=e-nexco-4&logic=and&page=2'
Assert 'search filter pagination keeps params' ($filteredPage.body.Contains('status=0') -and $filteredPage.body.Contains('operator=e-nexco-4') -and $filteredPage.body.Contains('logic=and'))
$searchForm = Get-Http '/search?status=0&operator=e-nexco-4&logic=or&mode=free'
Assert 'search form filter state' ($searchForm.body.Contains('name="status[]"') -and $searchForm.body.Contains('name="operator[]"'))

$userResult = Get-Http '/search/results?type=user&q=yu'
Assert 'user search by q' ($userResult.body.Contains('user-search-tile') -and $userResult.body.Contains('yu-') -and $userResult.body.Contains('/user/yu-'))
Assert 'user search avatar/point/role' ($userResult.body.Contains('/api/act/img?id=yu-') -and $userResult.body.Contains('100 pt') -and $userResult.body.Contains('管理者') -and $userResult.body.Contains('ti-crown'))
$userAll = Get-Http '/search/results?type=user'
Assert 'user search all' ($userAll.body.Contains('Windows7_PC') -and $userAll.body.Contains('件見つかりました') -and $userAll.body.Contains('/user/Windows7_PC'))
Assert 'user search hides all-private profile' (-not $userAll.body.Contains('なくいー'))
$userIndex = Get-Http '/search?mode=free&type=user&q=yu'
Assert 'search page user results' ($userIndex.body.Contains('検索結果') -and $userIndex.body.Contains('yu-'))
$userPage = Get-Http '/user/yu-'
Assert 'user page /user/{id}' ($userPage.code -eq 200 -and $userPage.body.Contains('yu-'))

# --- task-14: アバター / 現地調査ユーザーリンク ---
$avatar = Get-Http '/api/act/img?id=yu-'
Assert 'avatar svg 200' ($avatar.code -eq 200 -and $avatar.contentType -match 'image/svg\+xml' -and $avatar.body.Contains('<svg') -and $avatar.body.Contains('<rect'))
$avatarHidden = Get-Http '/api/act/img?id=nakui'
Assert 'avatar hidden svg' ($avatarHidden.code -eq 200 -and $avatarHidden.body.Contains('?') -and $avatarHidden.body.Contains('#e5e7eb'))
$avatarMissing = Get-Http '/api/act/img?id=no-such-user'
Assert 'avatar missing svg' ($avatarMissing.code -eq 200 -and $avatarMissing.body.Contains('<svg') -and (-not $avatarMissing.body.Contains('<rect')))
$avatarNoId = Get-Http '/api/act/img'
Assert 'avatar no id 400' ($avatarNoId.code -eq 400)
$detail14 = Get-Http ('/detail/' + $encodedIchikawa)
Assert 'detail survey user link/avatar' ($detail14.body.Contains('/user/yu-') -and $detail14.body.Contains('/api/act/img?id=yu-'))
$history14 = Get-Http ('/history/' + $encodedIchikawa)
Assert 'history user link/avatar' ($history14.body.Contains('/user/yu-') -and $history14.body.Contains('/api/act/img?id=yu-'))

# --- task-18: 残りページ（静的 / ユーザー / GPS / ナンバリングAPI） ---
$staticPages = @(
	@{ path = '/analyze'; needle = '分析' },
	@{ path = '/analyze/deepseek-1'; needle = 'DeepSeekによる分析 [1]' },
	@{ path = '/analyze/deepseek-2'; needle = 'DeepSeekによる分析 [2]' },
	@{ path = '/my'; needle = '自己紹介' },
	@{ path = '/config-site'; needle = 'サイトの仕様' },
	@{ path = '/api-docs'; needle = 'api-docs-section' },
	@{ path = '/account/benefits'; needle = 'benefit-row' },
	@{ path = '/app/windows'; needle = '0.4.1' },
	@{ path = '/discord'; needle = 'discord.com/widget' },
	@{ path = '/logo'; needle = 'ロゴ' },
	@{ path = '/logo/highway'; needle = '高速道路' },
	@{ path = '/beta'; needle = 'β機能' },
	@{ path = '/web/numbering'; needle = '沖縄県' }
)
foreach ($staticPage in $staticPages) {
	$response = Get-Http $staticPage.path
	Assert ('static page ' + $staticPage.path) ($response.code -eq 200 -and $response.body.Contains($staticPage.needle))
}
$windowsPage = Get-Http '/app/windows'
Assert 'app/windows download url' ($windowsPage.body.Contains('github.com/sagashi0120/1620kHz_Windows_App/releases/download/0.4.1/1620kHz-Windows-App.exe'))

# 準備中のまま残るのは /app/ai のみ（/app/mobile は mobile 担当、/account* は account 担当の実ページへ移行済み）
$comingSoon18 = @('/app/ai')
foreach ($path18 in $comingSoon18) {
	$response = Get-Http $path18
	Assert ('coming-soon ' + $path18) ($response.code -eq 200 -and $response.body.Contains('準備中'))
}
# 注: /app/mobile と /account* は mobile/account 担当の実ページに移行済みのため、
# 本スイート（pages担当）では検証しない（各担当のテストで確認する）。

$userPage18 = Get-Http '/user/yu-'
Assert 'user profile' ($userPage18.code -eq 200 -and $userPage18.body.Contains('84 pt') -and $userPage18.body.Contains('管理者') -and $userPage18.body.Contains('contrib-graph') -and $userPage18.body.Contains('最近の現地調査') -and $userPage18.body.Contains('/api/act/img?id=yu-'))
$userHidden = Get-Http '/user/nakui'
Assert 'user hidden' ($userHidden.code -eq 200 -and $userHidden.body.Contains('指定されたユーザーは非公開です'))
$userMissing = Get-Http '/user/no-such-user'
Assert 'user not found' ($userMissing.code -eq 200 -and $userMissing.body.Contains('指定されたユーザーは見つかりません'))
$gpsBad = Get-Http '/gps/not-a-uuid'
Assert 'gps invalid 404' ($gpsBad.code -eq 404)
$gpsMissing = Get-Http '/gps/00000000-0000-0000-0000-000000000000'
Assert 'gps missing 404' ($gpsMissing.code -eq 404)
$numAvif = Get-Http '/api/web/numbering?number=E1'
Assert 'numbering avif' ($numAvif.code -eq 200 -and $numAvif.contentType -match 'image/avif')
$numPref = Get-Http '/api/web/numbering?number=R16-124'
Assert 'numbering pref svg' ($numPref.code -eq 200 -and $numPref.contentType -match 'image/svg\+xml' -and $numPref.body.Contains('<path'))
$numFallback = Get-Http '/api/web/numbering?number=R16'
Assert 'numbering fallback svg' ($numFallback.code -eq 200 -and $numFallback.body.Contains('<svg'))
$numNoParam = Get-Http '/api/web/numbering'
Assert 'numbering no param 404' ($numNoParam.code -eq 404)

# --- task-22: V1 Legacy API（/api/act 等）の存在確認（セッションなし） ---
$legacyInfo = Get-Http '/api/info'
Assert 'legacy /api/info' ($legacyInfo.code -eq 200 -and $legacyInfo.body.Contains('"title"') -and $legacyInfo.body.Contains('"version"'))
$legacyDetail = Get-Http '/api/detail?id=019dfd72-89d7-7013-a6c3-63a72bf3da76'
Assert 'legacy /api/detail' ($legacyDetail.code -eq 200 -and $legacyDetail.body.Contains('"status": true') -and $legacyDetail.body.Contains('"id"'))
$legacyActInfo = Get-Http '/api/act/info'
Assert 'legacy /api/act/info 401' ($legacyActInfo.code -eq 401)
$legacyActNotification = Get-Http '/api/act/notification'
Assert 'legacy /api/act/notification 401' ($legacyActNotification.code -eq 401)
$legacyCheck = Get-Http '/api/check/conflict'
Assert 'legacy /api/check/conflict 401' ($legacyCheck.code -eq 401)
$legacySurvey = Get-Http '/api/survey/map?lat=35.7&lng=139.9'
Assert 'legacy /api/survey/map 401' ($legacySurvey.code -eq 401)

$homePage = Get-Http '/'
Assert 'home topic' ($homePage.body.Contains('今日のトピック'))
Assert 'home notices' ($homePage.body.Contains('お知らせ'))

$infoPanel = Get-Http '/api/info-panel'
Assert 'api/info-panel json' ($infoPanel.code -eq 200 -and $infoPanel.contentType -match 'application/json' -and $infoPanel.body -match '"info-1":\[\{' -and $infoPanel.body -match '"info-4":\[\{')
Assert 'api/info-panel desc colors' ($infoPanel.body.Contains('[color=white]') -and $infoPanel.body.Contains('data/img/info/'))

$mapPage = Get-Http '/map'
Assert 'map filter markup' ($mapPage.body.Contains('id="map"') -and $mapPage.body.Contains('mapFilterStatus') -and $mapPage.body.Contains('mapFilterOperator'))

$sitemap = Get-Http '/sitemap.xml'
Assert 'sitemap xml' ($sitemap.body.Contains('<urlset') -and ([regex]::Matches($sitemap.body, '<url>')).Count -ge 70)
Assert 'sitemap content-type' ($sitemap.contentType -match 'application/xml')

Write-Output ''
Write-Output ('--- HTTP OK: ' + $script:ok + ' / NG: ' + $script:ng + ' ---')
if ($script:ng -gt 0) { exit 1 }
exit 0
