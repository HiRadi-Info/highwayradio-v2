<?php
declare(strict_types=1);

/**
 * ビューのサンプルレンダリング検証（views 担当）
 *
 * 使い方: php tests/views/render.php
 * - サンプルデータで pages / components / errors を View::render / View::partial する
 * - tests/views/out/*.html に出力する（Lead が目視確認する用）
 * - 期待文字列の有無と、レンダリング中の PHP warning/notice を検証する
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\App;
use App\Asset\AssetManager;
use App\Config;
use App\Http\Request;
use App\Routing\Router;
use App\View\View;

$outDir = __DIR__ . '/out';
if (!is_dir($outDir) && !mkdir($outDir, 0777, true) && !is_dir($outDir)) {
	fwrite(STDERR, "出力ディレクトリを作成できません: {$outDir}\n");
	exit(1);
}

/* ---------- コアの初期化（App::run() 相当を CLI 用に再現） ---------- */

$named = [];
foreach ([
	'home' => '/',
	'about-site' => '/about-site',
	'map' => '/map',
	'search' => '/search',
	'search.results' => '/search/results',
	'docs' => '/docs',
	'docs.show' => '/docs/{title}',
	'detail' => '/detail/{id}',
	'notice' => '/notice',
	'notice.show' => '/notice/{id}',
	'terms' => '/terms',
	'privacy' => '/privacy',
	'version' => '/version',
	'link' => '/link',
	'contact' => '/contact',
	'api-docs' => '/api-docs',
	'web-numbering' => '/web/numbering',
	'api.web.numbering' => '/api/web/numbering',
	'api.act.img' => '/api/act/img',
	'user' => '/user/{user_id}',
	'gps' => '/gps/{id}',
	'account' => '/account',
	'account.survey' => '/account/survey',
	'account.check' => '/account/check',
	'account.docs' => '/account/docs',
	'account.notice' => '/account/notice',
	'account.point' => '/account/point',
	'account.link' => '/account/link',
	'account.help' => '/account/help',
	'account.notice.admin' => '/account/notice/admin',
	'account.info' => '/account/info',
	'account.info.edit' => '/account/info/edit',
	'account.info.security' => '/account/info/security',
	'account.info.login-history' => '/account/info/login-history',
	'account.info.favorites' => '/account/info/favorites',
	'account.info.graph' => '/account/info/graph',
	'account.info.leave' => '/account/info/leave',
	'account.admin' => '/account/admin',
	'account.admin.users' => '/account/admin/users',
	'account.admin.users.edit' => '/account/admin/users/edit',
	'account.admin.check' => '/account/admin/check',
	'account.admin.survey' => '/account/admin/survey',
	'account.admin.comment' => '/account/admin/comment',
	'account.admin.mode' => '/account/admin/mode',
	'account.admin.info-panel' => '/account/admin/info-panel',
	'api.admin.info-panel' => '/api/admin/info-panel',
	'account.admin.contact' => '/account/admin/contact',
	'account.admin.contact.view' => '/account/admin/contact/view',
	'account.admin.point' => '/account/admin/point',
	'account.admin.report-user' => '/account/admin/report/user',
	'account.admin.report-user.view' => '/account/admin/report/user/view',
	'account.survey.add' => '/account/survey/add',
	'account.check.add' => '/account/check/add',
] as $routeName => $routePath) {
	$named[$routeName] = ['path' => $routePath];
}
$router = new Router(['static' => [], 'trie' => ['h' => null, 's' => [], 'p' => null], 'named' => $named], '');

$appRef = new ReflectionClass(App::class);
foreach (['router' => $router, 'request' => Request::create('GET', '/'), 'basePath' => ''] as $propertyName => $propertyValue) {
	$appRef->getProperty($propertyName)->setValue(null, $propertyValue);
}

View::init(HWR_BACKEND . '/resources/views');
View::share([
	'base' => '',
	'isDark' => false,
	'version' => '2.0.0-dev',
	'siteName' => 'ハイウェイラジオ 情報まとめ',
	'siteHost' => '127.0.0.1',
	'requestPath' => '/',
	'query' => [],
]);
AssetManager::init(
	(string) Config::get('paths.asset_manifest', ''),
	(array) Config::get('assets.aliases', []),
	'',
);

/* ---------- warning/notice の収集 ---------- */

$phpIssues = [];
set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$phpIssues): bool {
	$phpIssues[] = $message . ' @ ' . $file . ':' . $line;
	return true;
});

$failures = [];
$cases = 0;

/**
 * 1ページをレンダリングして検証する。
 *
 * @param array<string,mixed> $data
 * @param list<string> $mustContain
 * @param list<string> $mustNotContain
 */
function renderCase(string $label, string $template, string $path, array $data, array $mustContain, array $mustNotContain = []): void
{
	global $failures, $cases, $phpIssues, $outDir;

	$cases++;
	$phpIssues = [];

	(new ReflectionClass(App::class))->getProperty('request')->setValue(null, Request::create('GET', $path));
	View::share(['requestPath' => $path]);

	try {
		if (!View::exists($template)) {
			throw new RuntimeException('テンプレートがありません: ' . $template);
		}
		$html = View::render($template, $data)->body();
	} catch (Throwable $e) {
		$failures[] = "[{$label}] 例外: " . $e->getMessage();
		return;
	}

	file_put_contents($outDir . '/' . $label . '.html', $html);

	foreach ($mustContain as $needle) {
		if (!str_contains($html, $needle)) {
			$failures[] = "[{$label}] 期待する文字列がありません: " . $needle;
		}
	}
	foreach ($mustNotContain as $needle) {
		if ($needle !== '' && str_contains($html, $needle)) {
			$failures[] = "[{$label}] 出てはいけない文字列があります: " . $needle;
		}
	}
	foreach ($phpIssues as $issue) {
		$failures[] = "[{$label}] PHP warning/notice: " . $issue;
	}
}

/* ---------- サンプルデータ（CONTRACT §6） ---------- */

$stationTile = [
	'id' => '019e997a-1b49-799e-9c5d-938bd9f1b65c',
	'name' => '由仁',
	'url' => '/detail/E38-%E7%94%B1%E4%BB%81',
	'thumbnail_url' => '',
	'numbering_url' => '/data/img/numbering/E38.avif',
	'road_name' => '道東自動車道',
	'operator_html' => '<span class="auto-img"><img src="/data/img/E_NEXCO_2.avif" alt="管理会社" class="img-radius-0"></span> 北海道道路管制',
	'operator' => 'e-nexco-1',
	'status' => 0,
	'status_text' => '運用中',
	'survey_count' => 2,
	'img_count' => 5,
	'audio_count' => 1,
	'pref_name' => '北海道',
];

$noticeItem = [
	'id' => 'n-1',
	'title' => 'メンテナンスのお知らせ',
	'type_label' => 'メンテナンス',
	'date' => '2026/11/01',
	'url' => '/notice/n-1',
];

$prefTile = [
	'code' => 1,
	'name' => '北海道',
	'station_count' => 5,
	'surveyed_count' => 2,
	'survey_count' => 3,
	'img_count' => 7,
	'audio_count' => 1,
	'rate' => 40,
	'heat' => 2,
	'message' => '調査は進行中です',
	'message_type' => 'neutral',
	'url' => '/search?pref=1',
];

$docsCard = [
	'id' => 'doc-1',
	'title' => 'ハイウェイラジオとは',
	'url' => '/docs/%E3%83%8F%E3%82%A4%E3%82%A6%E3%82%A7%E3%82%A4%E3%83%A9%E3%82%B8%E3%82%AA%E3%81%A8%E3%81%AF',
	'excerpt' => 'ハイウェイラジオは、各NEXCOが管理する高速道路の一部区間において、交通情報を常時放送するシステムです。',
	'thumbnail_url' => '',
	'updated_at' => '2026-10-09',
	'tags' => ['基礎知識', '歴史'],
	'author_name' => '𛃤ー / yu-',
	'like_count' => 3,
];

$resultsShape = [
	'q' => '東名',
	'pref_name' => null,
	'total' => 25,
	'page' => 2,
	'per_page' => 20,
	'items' => [$stationTile],
	'pagination' => [
		'prev' => '/search/results?q=%E6%9D%B1%E5%90%8D&page=1',
		'next' => '/search/results?q=%E6%9D%B1%E5%90%8D&page=3',
		'page_count' => 2,
	],
];

$statusPanelHtml = <<<'HTML'
<h2>稼働状況</h2>
<small>推定値です。実際とずれている可能性があります。</small>
<div class="status-grid">
	<span>全局数</span>
	<strong class="status-all">70</strong>
</div>
HTML;

$docDetail = [
	'id' => 'doc-1',
	'title' => 'ハイウェイラジオとは',
	'html' => '<h2>概要</h2><p>ハイウェイラジオは、各NEXCOが管理する高速道路の一部区間において、交通情報を常時放送するシステムです。</p>',
	'toc_html' => '<details style="max-width: 500px"><summary>目次</summary><ul class="toc"><li><a href="#toc-1">概要</a></li></ul></details>',
	'tags' => ['基礎知識', '歴史'],
	'updated_at' => '2026-10-09',
	'author_name' => '𛃤ー / yu-',
	'like_count' => 3,
	'thumbnail_url' => '',
	'url' => '/docs/%E3%83%8F%E3%82%A4%E3%82%A6%E3%82%A7%E3%82%A4%E3%83%A9%E3%82%B8%E3%82%AA%E3%81%A8%E3%81%AF',
];

$surveys = [
	[
		'date' => '2026-08-06',
		'date_label' => '2026/08/06',
		'items' => [
			[
				'user' => [
					'name' => '𛃤ー / yu-',
					'avatar_url' => '/data/img/no-image.avif',
					'url' => '/user/yu-',
				],
				'images' => [
					'https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-1.avif',
					'sample-2.avif',
				],
				'audio' => ['https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-1.mp3'],
				'youtube_ids' => ['abcdefghijk'],
				'memo' => "1行目のメモです。\n2行目のメモです。",
			],
		],
	],
	[
		'date' => '2026-07-01',
		'date_label' => '2026/07/01',
		'items' => [
			[
				'user' => ['name' => 'テストユーザー', 'avatar_url' => '', 'url' => null],
				'images' => [],
				'audio' => [],
				'youtube_ids' => [],
				'memo' => '',
			],
		],
	],
];

$detailStation = [
	'id' => '019e997a-1b49-799e-9c5d-938bd9f1b65c',
	'name' => '由仁',
	'road_code' => 'E38',
	'road_name' => '道東自動車道',
	'numbering_url' => '/data/img/numbering/E38.avif',
	'operator_html' => '<span class="auto-img"><img src="/data/img/E_NEXCO_2.avif" alt="管理会社" class="img-radius-0"></span> 北海道道路管制',
	'status' => 0,
	'status_text' => '運用中',
	'data_status' => 0,
	'data_status_text' => '本データ',
	'description_html' => 'テスト用の説明です。<br>2行目',
	'kp1' => '26.8',
	'kp2' => '24.5',
	'ic1' => '追分町IC',
	'ic2' => '夕張メロン',
	'cable_text' => '不明',
	'pref_name' => '北海道',
	'updated_at' => '2026/08/06 19:08:45',
	'started_at' => '不明',
	'closed_at' => '—',
	'updated_name' => '更新',
	'updated_at_map' => '2023',
	'generation_rows' => [
		['label' => '【上り線】世代（標識 / 電光掲示板）', 'value' => '第4世代 / 第4世代'],
		['label' => '【下り線】世代（標識 / 電光掲示板）', 'value' => '第4世代 / 第4世代'],
	],
	'like_count' => 2,
	'move_to' => null,
];

/* ---------- ケース ---------- */

renderCase('home', 'pages/home', '/', [
	'title' => 'Top',
	'topic' => $stationTile,
	'notices' => [$noticeItem],
], [
	'<!DOCTYPE html>',
	'<h1>Top</h1>',
	'<meta name="site-base" content="">',
	'<meta name="site-version" content="2.0.0-dev">',
	'<meta name="view-transition" content="same-origin">',
	'<title>ハイウェイラジオ 情報まとめ | Top</title>',
	'<link rel="stylesheet" href="' . asset('docs.css') . '">',
	asset('style.css'),
	asset('app.js'),
	'class="active" aria-label="Top"',
	'今日のトピック！',
	'class="badge status-0"',
	'notice-item',
	'情報板',
	'id="back-to-top"',
	'id="modal-terms"',
], [
	'id="loading"',
	'class="page-fade"',
	asset('docs.css') . '" data-turbo-track',
]);

$memberRecentStation = [
	'id' => '019e8391-cc0e-73f8-a46a-976f180edf17',
	'name' => '市川',
	'road_code' => 'E14',
	'road_name' => '京葉道路',
	'status' => 0,
	'status_text' => '運用中',
	'url' => '/detail/E14-%E5%B8%82%E5%B7%9D',
	'numbering_url' => '/api/web/numbering?number=E14',
	'updated_at' => '2026/11/22',
	'favorite_count' => 2,
	'survey_count' => 1,
	'img_count' => 3,
	'audio_count' => 0,
];

renderCase('home-member', 'pages/home-member', '/', [
	'title' => 'Top',
	'topic' => $stationTile,
	'recent_surveys' => [[
		'id' => '019dfd72-89d7-7013-a6c3-63a72bf3da76',
		'station_name' => '市川',
		'road_code' => 'E14',
		'road_name' => '京葉道路',
		'status' => 0,
		'status_text' => '運用中',
		'url' => '/detail/E14-%E5%B8%82%E5%B7%9D',
		'numbering_url' => '/api/web/numbering?number=E14',
		'thumbnail_url' => 'https://img.highwayradio.f5.si/019dfd72-89d7-7013-a6c3-63a72bf3da76/sample-1.avif',
		'user' => [
			'user_id' => 'yu-',
			'name' => 'テストユーザー',
			'hidden' => false,
			'img_url' => '/api/act/img?id=yu-',
			'user_url' => '/user/yu-',
		],
		'date' => '2026/03/14',
		'memo' => 'テスト用の現地調査メモです。',
		'img_count' => 1,
		'audio_count' => 0,
	]],
	'recent_stations' => [$memberRecentStation],
	'popular_stations' => [['rank' => 1] + $memberRecentStation],
	'notices' => [$noticeItem],
], [
	'<h1>Top</h1>',
	'class="member-top"',
	'新規調査',
	'データを作成',
	'href="/account/survey/add"',
	'href="/account/check/add"',
	'class="member-top-nav-item is-active" data-section="updates-survey"',
	'data-section="updates-station"',
	'data-section="popular"',
	'data-section="topic"',
	'data-section="news"',
	'data-section="info-board"',
	'data-section="other-links"',
	'>今日のトピック</a>',
	'>情報板</a>',
	'>その他</a>',
	'placeholder="局名・路線名・ナンバリングで検索"',
	'action="/search"',
	'<h2>更新情報</h2>',
	'<h3>現地調査</h3>',
	'<h3>放送局</h3>',
	'市川局',
	'class="member-survey-card"',
	'class="member-survey-photo"',
	'京葉道路 ・ 2026/03/14',
	'class="member-survey-station"',
	'class="member-survey-user-name">テストユーザー</span>',
	'class="member-survey-counts"',
	'class="member-station-stats"',
	'2026/11/22',
	'<h2>人気局</h2>',
	'お気に入り数・現地調査数をもとにしたランキングです。',
	'class="member-popular-rank">1</span>',
	'<h2>ニュース</h2>',
	'notice-item',
	'メンテナンスのお知らせ',
	'すべて見る',
	'<h2>今日のトピック！</h2>',
	'class="badge status-0"',
	'<h2>情報板</h2>',
	'C2-info-1.svg',
	'<h2>その他</h2>',
	'Windows アプリの入手',
	'id="back-to-top"',
	'id="modal-terms"',
], [
	'マイメニュー',
	'あなたの活動',
	'アカウントになるとできること',
]);

renderCase('about-site', 'pages/about-site', '/about-site', [
	'title' => 'このサイトについて',
], [
	'<h1>このサイトについて</h1>',
	'できること',
	'非公式',
], []);

renderCase('map', 'pages/map', '/map', [
	'title' => '放送マップ',
	'status_panel_html' => $statusPanelHtml,
], [
	'<h1>放送マップ</h1>',
	'id="map"',
	'id="mapFilterStatus"',
	'id="mapFilterOperator"',
	'class="map-filter-count"',
	'data-btn="map-desc"',
	'class="status-grid"',
	'NEXCO東日本',
], []);

renderCase('search', 'pages/search', '/search', [
	'title' => '検索',
	'status_panel_html' => $statusPanelHtml,
	'prefs' => [$prefTile, array_merge($prefTile, [
		'code' => 2,
		'name' => '青森県',
		'station_count' => 0,
		'surveyed_count' => 0,
		'survey_count' => 0,
		'img_count' => 0,
		'audio_count' => 0,
		'rate' => 0,
		'heat' => 0,
		'message' => '放送局がありません',
		'message_type' => 'neutral',
		'url' => '/search?pref=2',
	])],
	'q' => '',
	'pref' => null,
	'mode' => 'pref',
	'results' => null,
	'searchType' => 'station',
	'filters' => ['status' => ['0', '3'], 'operator' => ['c-nexco-1'], 'logic' => 'and'],
], [
	'<h1>検索</h1>',
	'action="/search/results"',
	'data-turbo-frame="search-results"',
	'data-search-filters="{&quot;status&quot;:[&quot;0&quot;,&quot;3&quot;],&quot;operator&quot;:[&quot;c-nexco-1&quot;],&quot;logic&quot;:&quot;and&quot;}"',
	'name="type" id="searchTypeInput" value="station"',
	'name="status[]" value="0"',
	'name="status[]" value="3"',
	'name="operator[]" value="c-nexco-1"',
	'name="logic" value="and"',
	'<turbo-frame id="search-results">',
	'id="prefGrid"',
	'class="tile pref-heat"',
	'class="tile pref-heat is-disabled"',
	'aria-disabled="true"',
	'調査率 40%',
	'title="現地調査数">' . ti_icon('camera') . ' 3',
	'title="写真数">' . ti_icon('photo') . ' 7',
	'title="音声数">' . ti_icon('microphone') . ' 1',
	'検索キーワードを入力してください。',
	'id="searchPaneFree"',
	'id="prefTileTemplate"',
], [
	'href="/search?pref=2"',
]);

renderCase('search-results', 'pages/search', '/search', [
	'title' => '検索',
	'status_panel_html' => '',
	'prefs' => [$prefTile],
	'q' => '東名',
	'pref' => null,
	'mode' => 'free',
	'results' => $resultsShape,
], [
	'id="searchQuery">東名</span>',
	'25件見つかりました',
	'q=%E6%9D%B1%E5%90%8D&amp;page=1',
	'q=%E6%9D%B1%E5%90%8D&amp;page=3',
	'2 / 2 ページ（全 25件）',
	'id="searchStationList"',
	'data-turbo-frame="_top"',
], [
	'検索キーワードを入力してください。',
]);

// ユーザー検索結果（kind='user'）
$userResultsShape = [
	'kind' => 'user',
	'q' => 'yu',
	'pref_name' => null,
	'total' => 2,
	'page' => 1,
	'per_page' => 20,
	'items' => [
		[
			'name' => '𛃤ー / yu-',
			'user_id' => 'yu-',
			'description' => 'ハイウェイラジオ 情報まとめの管理人です。',
			'url' => '/user/yu-',
			'avatar_url' => '/api/act/img?id=yu-',
			'point' => 100,
			'role' => 4,
			'role_label' => '管理者',
			'role_icon' => 'crown',
			'hidden_point' => false,
			'hidden_role' => false,
		],
		[
			'name' => '非公開テスト',
			'user_id' => 'hidden-user',
			'description' => '',
			'url' => '/user/hidden-user',
			'avatar_url' => '/api/act/img?id=hidden-user',
			'point' => 5,
			'role' => 0,
			'role_label' => '利用者',
			'role_icon' => 'user',
			'hidden_point' => true,
			'hidden_role' => true,
		],
	],
	'pagination' => ['prev' => null, 'next' => null, 'page_count' => 1],
	'filters' => [],
];
renderCase('search-results-user', 'pages/search', '/search?type=user&q=yu', [
	'title' => '検索',
	'status_panel_html' => '',
	'prefs' => [$prefTile],
	'q' => 'yu',
	'pref' => null,
	'mode' => 'free',
	'results' => $userResultsShape,
	'searchType' => 'user',
	'filters' => [],
], [
	'class="tile flex user-search-tile"',
	'href="/user/yu-"',
	'data-turbo-frame="_top"',
	'@yu-',
	'ハイウェイラジオ 情報まとめの管理人です。',
	'class="thumbnail user-search-avatar"',
	'src="/api/act/img?id=yu-"',
	'100 pt',
	'管理者',
	'ti-crown',
	'ti-coins',
	'非公開テスト',
	'（説明なし）',
	'>非公開<',
	'ti-eye-off',
	'name="type" id="searchTypeInput" value="user"',
], [
	'該当する放送局が見つかりませんでした。',
]);

// ユーザー検索 0件
renderCase('search-results-user-empty', 'pages/search', '/search?type=user&q=nobody', [
	'title' => '検索',
	'status_panel_html' => '',
	'prefs' => [],
	'q' => 'nobody',
	'pref' => null,
	'mode' => 'free',
	'results' => array_merge($userResultsShape, ['total' => 0, 'items' => []]),
	'type' => 'user',
], [
	'該当するユーザーが見つかりませんでした。',
], [
	'該当する放送局が見つかりませんでした。',
]);

// pref モードの SSR 結果（pref ペイン内に frame 無しで表示される）
renderCase('search-pref-results', 'pages/search', '/search?pref=12&mode=pref', [
	'title' => '検索',
	'status_panel_html' => '',
	'prefs' => [$prefTile],
	'q' => '',
	'pref' => 12,
	'mode' => 'pref',
	'results' => array_merge($resultsShape, ['q' => '', 'pref_name' => '千葉県', 'total' => 1, 'page' => 1, 'pagination' => ['prev' => null, 'next' => null, 'page_count' => 1]]),
], [
	'id="searchPanePref"',
	'href="/search"',
	'data-back-btn="/search"',
	'都道府県: <strong>千葉県</strong>',
	'id="searchStationList"',
], [
	'id="prefGrid"',
]);

renderCase('docs-index', 'pages/docs/index', '/docs', [
	'title' => '資料',
	'docs' => [$docsCard],
	'tags' => ['基礎知識', '歴史'],
	'query' => ['q' => '', 'tag' => '', 'sort' => 'updated'],
], [
	'<h1>資料</h1>',
	asset('docs.css'),
	'class="docs-search"',
	'class="docs-card"',
	'#基礎知識',
	'ハイウェイラジオとは',
	'1件 の資料',
], []);

renderCase('docs-show', 'pages/docs/show', '/docs/%E3%83%8F%E3%82%A4%E3%82%A6%E3%82%A7%E3%82%A4%E3%83%A9%E3%82%B8%E3%82%AA%E3%81%A8%E3%81%AF', [
	'title' => 'ハイウェイラジオとは',
	'doc' => $docDetail,
	'related' => [$docsCard],
], [
	asset('docs.css'),
	'<h1>ハイウェイラジオとは</h1>',
	'<summary>目次</summary>',
	'class="docs-body"',
	'<h2>概要</h2>',
	'関連資料',
	'資料一覧',
], []);

renderCase('detail', 'pages/detail', '/detail/E38-%E7%94%B1%E4%BB%81', [
	'title' => '由仁局',
	'station' => $detailStation,
	'google_maps_url' => 'https://www.google.com/maps/dir/42.899299,141.846947/42.897778,141.873207/',
	'status_panel_html' => $statusPanelHtml,
	'map' => [
		'line_up' => [[141.846947, 42.899299], [141.873207, 42.897778]],
		'line_down' => [[141.846946, 42.899259], [141.873225, 42.897748]],
		'lat' => 42.895607,
		'lng' => 141.861831,
		'distance_text' => '<strong>上り線</strong>: 2.27 km / <strong>下り線</strong>: 2.27 km',
	],
	'history_url' => '/history/019e997a-1b49-799e-9c5d-938bd9f1b65c',
	'facilities' => [
		['code' => '101', 'name' => '追分町IC', 'description' => '種類: IC / キロポスト: 26.8 kp'],
	],
	'surveys' => $surveys,
	'comments' => [
		[
			'id' => 'c-root',
			'parent_id' => '',
			'name' => '名無し',
			'date' => '2026/08/07 12:00:00',
			'content_html' => 'テストコメントです。',
			'user_name' => 'テストユーザー',
			'user_url' => '/user/test',
			'avatar_url' => '/data/img/no-image.avif',
			'hidden' => false,
			'can_delete' => true,
		],
		[
			'id' => 'c-reply',
			'parent_id' => 'c-root',
			'name' => '名無し',
			'date' => '2026/08/07 12:01:00',
			'content_html' => 'テスト返信です。',
			'user_name' => 'テストユーザー',
			'user_url' => '/user/test',
			'avatar_url' => '/data/img/no-image.avif',
			'hidden' => false,
			'can_delete' => false,
		],
	],
	'is_logged_in' => true,
	'can_comment' => true,
	'is_favorite' => true,
	'favorite_count' => 4,
	'login_url' => '/account/login',
	'comment_endpoint' => '/api/comment',
], [
	'<h1>由仁局</h1>',
	'class="detail-toc"',
	'<summary>目次</summary>',
	'class="badge status-0"',
	'class="badge data-0"',
	'道東自動車道',
	'26.8kp ～ 24.5kp',
	'追分町IC',
	'class="survey-tab active"',
	'id="survey-2026-08-06"',
	'class="iframe-youtube"',
	'https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-1.avif',
	'class="survey-audio"',
	'src="https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-1.avif"',
	'https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-2.avif',
	'src="https://img.highwayradio.f5.si/019e997a-1b49-799e-9c5d-938bd9f1b65c/sample-1.mp3"',
	'<a href="/user/yu-"><img src="/data/img/no-image.avif" class="user-icon-small" alt="𛃤ー / yu-" loading="lazy"> 𛃤ー / yu-</a>',
	'<span class="auto-img"> テストユーザー</span>',
	'テストコメントです。',
	'テスト返信です。',
	'comment-reply-label',
	'data-comment-id="c-root"',
	'data-reply-to="c-root"',
	'data-btn="delete-comment"',
	'Google マップで開く',
	'data-back-btn="/map"',
	'main-side-container',
	'class="status-grid"',
	'href="/history/019e997a-1b49-799e-9c5d-938bd9f1b65c"',
	'地図</h2>',
	'<strong>上り線</strong>: 2.27 km',
	'id="detail-map"',
	'【上り線】世代（標識 / 電光掲示板）</th>',
	'第4世代 / 第4世代',
	'class="badge station-updated-badge"',
	ti_icon('clock') . ' 2026/08/06 19:08:45',
	'<th>施設更新年</th>',
	'<td>2023</td>',
	'data-detail-up="',
	'LineString',
	'data-lat="42.895607"',
	'data-lng="141.861831"',
	'class="favorite-btn is-fav"',
	'<span class="favorite-star" aria-hidden="true">★</span>',
	'<span class="favorite-count">4</span>',
	'class="comment-form"',
	'name="comment-content"',
], [
	'現地調査を追加',
	'<th>最終更新日</th>',
	'https%3A%2F%2F',
]);

// map が null のときは地図セクションを出さず、基本情報を全幅にする
renderCase('detail-no-map', 'pages/detail', '/detail/E38-%E7%94%B1%E4%BB%81', [
	'title' => '由仁局',
	'station' => $detailStation,
	'google_maps_url' => '',
	'facilities' => [],
	'surveys' => [],
	'comments' => [],
], [
	'<div class="detail-section full-width">',
	'基本情報</h2>',
	'コメントを投稿するには',
], [
	'id="detail-map"',
	'<h2>地図</h2>',
	'class="main-side-container"',
	'class="comment-form"',
]);

$historyEntries = [
	[
		'id' => 'h-1',
		'type' => 'edit',
		'type_label' => '編集',
		'time' => '2026/08/06 19:08',
		'user_name' => '𛃤ー / yu-',
		'user_url' => '/user/yu-',
		'user_avatar_url' => '/data/img/no-image.avif',
		'changes' => [
			[
				'label' => '説明',
				'lines' => [
					['type' => 'same', 'text' => '2023年3月～6月に第5に更新された場所です。'],
					['type' => 'add', 'text' => '新しい説明'],
					['type' => 'remove', 'text' => '古い説明'],
				],
				'line_note' => null,
			],
			[
				'label' => 'ライン（上り）',
				'lines' => [],
				'line_note' => 'ラインが変更されました（内容は省略）',
			],
		],
	],
	[
		'id' => 'h-2',
		'type' => 'create',
		'type_label' => '作成',
		'time' => '2026/08/01 10:00',
		'user_name' => '',
		'changes' => [],
	],
];

renderCase('history', 'pages/history', '/history/019e997a-1b49-799e-9c5d-938bd9f1b65c', [
	'title' => '由仁局 更新履歴',
	'detail_url' => '/detail/E38-%E7%94%B1%E4%BB%81',
	'entries' => $historyEntries,
], [
	'<h1>由仁局 更新履歴</h1>',
	'href="/detail/E38-%E7%94%B1%E4%BB%81"',
	'data-back-btn="/detail/E38-%E7%94%B1%E4%BB%81"',
	'詳細画面へ',
	'class="history-container"',
	'class="history-tabs"',
	'class="history-content active"',
	'id="history-h-1"',
	'class="badge status-0"',
	'class="badge data--1"',
	'<a href="/user/yu-"><img src="/data/img/no-image.avif" class="user-icon-small" alt=""> 𛃤ー / yu-</a>',
	'非公開ユーザー',
	'2026/08/06 19:08',
	'class="diff-field"',
	'<h4>説明</h4>',
	'class="diff-line add"',
	'class="diff-line remove"',
	'class="diff-line same"',
	'class="diff-line info"',
	'ラインが変更されました（内容は省略）',
	'変更内容はありません。',
], [
	'まだ更新履歴がありません。',
]);

renderCase('history-empty', 'pages/history', '/history/019e997a-1b49-799e-9c5d-938bd9f1b65c', [
	'title' => '由仁局 更新履歴',
	'detail_url' => '/detail/E38-%E7%94%B1%E4%BB%81',
	'entries' => [],
], [
	'まだ更新履歴がありません。',
], [
	'class="history-container"',
]);

renderCase('coming-soon', 'pages/coming-soon', '/analyze', [
	'title' => '分析',
	'feature' => '分析',
	'back_url' => '/',
], [
	'<h1>分析</h1>',
	'data-back-btn="/"',
	'class="alert2 info"',
	'分析 は V2 で準備中です。現在のV1版の機能は順次V2へ移行予定です。',
	'href="/"',
	'戻る',
], []);

// ---------- 動的ページ移行分（api-docs / web-numbering / gps / user） ----------

$apiDocsHtml = '<div class="api-docs-layout"><aside class="api-docs-sidebar"><nav class="api-docs-nav"><a href="#/" class="api-docs-link active" data-api="overview"><span class="api-method overview">概要</span></a></nav></aside><section class="api-docs-content"><article class="api-docs-section" data-api="overview"><h2>概要</h2><p>本サイトの公開APIの説明ページです。</p></article></section></div>';

renderCase('api-docs', 'pages/api-docs', '/api-docs', [
	'title' => 'APIドキュメント',
	'api_html' => $apiDocsHtml,
], [
	'<h1>APIドキュメント</h1>',
	'class="api-docs-layout"',
	'class="api-docs-sidebar"',
	'data-api="overview"',
	'本サイトの公開APIの説明ページです。',
], [
	'&lt;div class=&quot;api-docs-layout&quot;',
]);

renderCase('web-numbering', 'pages/web-numbering', '/web/numbering', [
	'title' => 'ナンバリングジェネレーター',
	'pref_options' => '<option value="1">北海道</option>' . "\n" . '<option value="13">東京都</option>',
], [
	'<h1>ナンバリングジェネレーター</h1>',
	'id="type"',
	'おにぎり（国道）',
	'ヘキサ（都道府県道）',
	'id="pref-group"',
	'id="pref"',
	'<option value="13">東京都</option>',
	'id="number"',
	'id="generate-numbering"',
	'id="preview"',
	img_url('no-image.avif'),
], []);

$gpsRecord = [
	'station_name' => '市川',
	'station_url' => '/detail/E14-%E5%B8%82%E5%B7%9D',
	'road_code' => 'E14',
	'road_name' => '京葉道路',
	'heard' => 1,
	'started_at' => '2026-08-30 12:00:00',
	'ended_at' => '2026-08-30 12:05:00',
	'point_count' => 42,
	'distance_text' => '2.85 km',
	'created_at' => '2026-08-30 12:10:00',
	'google_maps_url' => 'https://www.google.com/maps/dir/35.70,139.90/35.71,139.95/',
	'points_json' => '[[139.9,35.7],[139.95,35.71]]',
];

renderCase('gps', 'pages/gps', '/gps/019e997a-1b49-799e-9c5d-938bd9f1b65c', [
	'title' => 'GPS記録 - 市川局',
	'record' => $gpsRecord,
], [
	'<h1>GPS記録 - 市川局</h1>',
	'<a href="/detail/E14-%E5%B8%82%E5%B7%9D">市川局</a>',
	'E14 京葉道路',
	'<span class="badge status-0">放送していた</span>',
	'2026-08-30 12:00:00',
	'42件',
	'2.85 km',
	'id="gps-map"',
	'data-gps-points="[[139.9,35.7],[139.95,35.71]]"',
	'このGPS記録にはアカウント情報は含まれません',
], [
	'放送していなかった',
]);

$userSurveys = [
	[
		'date' => '2026/08/06',
		'station_name' => '由仁',
		'url' => '/detail/E38-%E7%94%B1%E4%BB%81',
		'road_code' => 'E38',
		'road_name' => '道東自動車道',
		'memo' => 'テストメモです。',
		'posted_date' => '2026-08-07',
	],
];

$userCheckItems = [
	[
		'map_id' => '019e997a-1b49-799e-9c5d-938bd9f1b65c',
		'name' => '由仁',
		'road_code' => 'E38',
		'road_name' => '道東自動車道',
		'url' => '/detail/E38-%E7%94%B1%E4%BB%81',
		'numbering_url' => '/api/web/numbering?number=E38',
		'edit_count' => 7,
		'last_edit' => '2026/08/07 12:34',
	],
];

$userData = [
	'name' => '𛃤ー / yu-',
	'user_id' => 'yu-',
	'avatar_url' => '/api/act/img?id=yu-',
	'description_html' => '管理人です。<br>よろしくお願いします。',
	'location' => '静岡県',
	'role_text' => '管理者',
	'role_icon' => 'crown',
	'point_text' => '84 pt',
	'status' => 0,
	'followers' => 12,
	'following' => 3,
	'is_self' => false,
	'is_following' => false,
	'can_follow' => true,
	'can_report' => true,
	'hidden_follow' => false,
	'hidden_check' => false,
	'follows_api_url' => '/api/user/follows',
	'links' => [
		['id' => 'pl-1', 'name' => 'X', 'url' => 'https://x.com/yu', 'host' => 'x.com', 'verified' => true],
		['id' => 'pl-2', 'name' => 'ブログ', 'url' => 'https://example.com/blog', 'host' => 'example.com', 'verified' => false],
	],
];
$contributionHtml = '<div class="contrib-graph"><span class="contrib-cell"></span></div>';
$contribSummary = ['total' => 6, 'survey' => 4, 'check' => 1, 'comment' => 1];

renderCase('user', 'pages/user', '/user/yu-', [
	'title' => '𛃤ー / yu-',
	'show_title' => false,
	'user' => $userData,
	'contribution_html' => $contributionHtml,
	'contrib_total' => 6,
	'contrib_summary' => $contribSummary,
	'surveys' => $userSurveys,
	'checks_hidden' => false,
	'sort' => 'date',
	'order' => 'DESC',
	'activity_api_url' => '/api/user/activity',
], [
	'class="user-page"',
	'class="user-profile-card"',
	'class="user-icon" src="/api/act/img?id=yu-"',
	'class="user-name"',
	ti_icon('coins') . ' 84 pt',
	ti_icon('map-pin') . ' 静岡県',
	ti_icon('crown') . ' 管理者',
	'user-follow-btn',
	'data-follow-user="yu-"',
	'data-followers-count>12</strong>',
	'data-following-count>3</strong>',
	'class="user-follow-stat-btn"',
	'data-follow-list="followers"',
	'data-follow-list="following"',
	'data-api-url="/api/user/follows"',
	'data-user-id="yu-"',
	'data-contribution-open',
	'data-report-user="yu-"',
	'class="user-links"',
	'class="user-link" href="https://x.com/yu"',
	'rel="me noopener noreferrer"',
	'class="user-link-verified"',
	'https://t2.gstatic.com/faviconV2',
	'管理人です。<br>よろしくお願いします。',
	'data-user-tab="survey"',
	'data-user-tab="check"',
	'data-user-sort',
	'value="date:DESC" selected',
	'value="updated:DESC" selected',
	'class="tile-container"',
	'<a href="/detail/E38-%E7%94%B1%E4%BB%81">2026/08/06 - 由仁</a>',
	'<img src="/api/web/numbering?number=E38" class="img-radius-0" alt="ナンバリング">',
	'投稿日: 2026-08-07',
	'テストメモです。',
	'id="user-contribution-source"',
	'過去1年の貢献 <strong>6</strong> 件',
	'contrib-survey',
], []);

renderCase('user-warning', 'pages/user', '/user/yu-', [
	'title' => '𛃤ー / yu-',
	'show_title' => false,
	'user' => array_merge($userData, ['status' => -1, 'warning' => true]),
	'contribution_html' => $contributionHtml,
	'contrib_total' => 6,
	'contrib_summary' => $contribSummary,
	'surveys' => [],
	'surveys_hidden' => false,
	'sort' => 'date',
	'order' => 'DESC',
], [
	'このユーザーは、警告としてマークされています！',
	'class="user-profile-card"',
	'まだ現地調査の投稿はありません。',
], []);

renderCase('user-not-found', 'pages/user', '/user/unknown', [
	'title' => 'プロフィール',
	'user' => null,
	'contribution_html' => '',
	'contrib_total' => 0,
	'surveys' => [],
	'sort' => 'date',
	'order' => 'DESC',
], [
	'指定されたユーザーは見つかりません。',
], [
	'class="user-page"',
]);

renderCase('user-hidden', 'pages/user', '/user/hidden', [
	'title' => 'プロフィール',
	'user' => null,
	'state' => 'hidden',
	'contribution_html' => '',
	'contrib_total' => 0,
	'surveys' => [],
	'sort' => 'date',
	'order' => 'DESC',
], [
	'指定されたユーザーは非公開です。',
], [
	'class="user-page"',
]);

renderCase('user-unavailable', 'pages/user', '/user/banned', [
	'title' => 'プロフィール',
	'user' => null,
	'state' => 'unavailable',
	'contribution_html' => '',
	'contrib_total' => 0,
	'surveys' => [],
	'sort' => 'date',
	'order' => 'DESC',
], [
	'指定されたユーザーは、現在利用不可になっています。',
], [
	'class="user-page"',
]);

renderCase('user-surveys-hidden', 'pages/user', '/user/yu-', [
	'title' => '𛃤ー / yu-',
	'show_title' => false,
	'user' => $userData,
	'contribution_html' => $contributionHtml,
	'contrib_total' => 6,
	'contrib_summary' => $contribSummary,
	'surveys' => [],
	'surveys_hidden' => true,
	'sort' => 'posted',
	'order' => 'ASC',
], [
	'このユーザーは現地調査の記録を非公開にしています。',
	'data-user-tab="check"',
], [
	'data-type="survey"',
]);

// 予備調査だけが非公開（checks_hidden / user.hidden_check）: 並び替え・lazy を出さない
renderCase('user-checks-hidden', 'pages/user', '/user/yu-', [
	'title' => '𛃤ー / yu-',
	'show_title' => false,
	'user' => array_merge($userData, ['hidden_check' => true]),
	'contribution_html' => $contributionHtml,
	'contrib_total' => 6,
	'contrib_summary' => $contribSummary,
	'surveys' => $userSurveys,
	'checks_hidden' => true,
	'sort' => 'date',
	'order' => 'DESC',
], [
	'このユーザーは予備調査の記録を非公開にしています。',
	'data-user-tab="check"',
	'data-type="survey"',
], [
	'data-type="check"',
	'data-lazy="1"',
]);

// フォロー・フォロワーが非公開（hidden_follow）: ボタンではなく「非公開」表示
renderCase('user-follow-hidden', 'pages/user', '/user/yu-', [
	'title' => '𛃤ー / yu-',
	'show_title' => false,
	'user' => array_merge($userData, ['hidden_follow' => true]),
	'contribution_html' => $contributionHtml,
	'contrib_total' => 6,
	'contrib_summary' => $contribSummary,
	'surveys' => $userSurveys,
	'checks_hidden' => false,
	'sort' => 'date',
	'order' => 'DESC',
], [
	'フォロワー 非公開',
	'フォロー 非公開',
	'data-user-tab="check"',
], [
	'data-follow-list="followers"',
	'data-follow-list="following"',
]);

// アクティビティ一覧コンポーネント（API / SSR 共用）
renderCase('user-activity-check', 'components/user-activity-list', '/user/yu-', [
	'type' => 'check',
	'items' => $userCheckItems,
	'hidden' => false,
], [
	'class="user-activity-list"',
	'class="user-check-list"',
	'class="user-check-item" href="/detail/E38-%E7%94%B1%E4%BB%81"',
	'<img class="user-check-numbering img-radius-0" src="/api/web/numbering?number=E38"',
	'由仁',
	'道東自動車道',
	'編集回数 7回',
	'最終更新 2026/08/07 12:34',
], []);

renderCase('user-activity-survey-empty', 'components/user-activity-list', '/user/yu-', [
	'type' => 'survey',
	'items' => [],
	'hidden' => false,
], [
	'まだ現地調査の投稿はありません。',
], []);

// 公開設定で履歴が非公開のときの文言（type 別）
renderCase('user-activity-survey-hidden', 'components/user-activity-list', '/user/yu-', [
	'type' => 'survey',
	'items' => [],
	'hidden' => true,
], [
	'このユーザーは現地調査の記録を非公開にしています。',
], []);

renderCase('user-activity-check-hidden', 'components/user-activity-list', '/user/yu-', [
	'type' => 'check',
	'items' => [],
	'hidden' => true,
], [
	'このユーザーは予備調査の記録を非公開にしています。',
], []);

// セキュリティ: プロフィール公開設定（5項目 + 全体）
renderCase('account-info-security', 'pages/account/auth/security', '/account/info/security', [], [
	'name="hidden_point" value="1"',
	'name="hidden_role" value="2"',
	'name="hidden_survey" value="4"',
	'name="hidden_check" value="16"',
	'name="hidden_follow" value="32"',
	'name="hidden_all" value="8"',
	'現地調査の記録',
	'予備調査の記録',
	'フォロー・フォロワー',
	'プロフィール全体',
], []);

// アカウント情報ホーム: 通知ページ廃止 + 通知設定（follow）
renderCase('account-info-home', 'pages/account/info/home', '/account/info', [
	'user' => [
		'user_id' => 'test-account',
		'name' => 'テスト ユーザー',
		'email' => 'test@example.com',
		'description' => 'プロフィール説明です。',
		'location' => '東京都',
		'point' => 12,
	],
	'role' => ['管理者', 'crown'],
	'last_login' => '2026/11/28 12:00',
	'updated_at' => '2026/11/28 12:00',
], [
	'class="notification-settings-form"',
	'id="notification-settings"',
	'name="type" value="follow"',
	'name="type" value="role_change"',
], [
	'/account/info/notifications',
]);

// プロフィール編集: リンク（最大5件）fieldset
renderCase('account-info-edit', 'pages/account/info/edit', '/account/info/edit', [
	'user' => [
		'name' => 'テスト ユーザー',
		'email' => 'test@example.com',
		'location' => '東京都',
		'description' => 'プロフィール説明です。',
	],
	'turnstile_sitekey' => 'test-sitekey',
	'profile_links' => [
		['id' => 'pl-1', 'name' => 'X', 'url' => 'https://x.com/yu'],
		['id' => 'pl-2', 'name' => 'ブログ', 'url' => 'https://example.com/blog'],
	],
], [
	'data-profile-links',
	'data-profile-link-rows',
	'data-link-name',
	'data-link-url',
	'value="X"',
	'value="https://x.com/yu"',
	'data-link-verified',
	'btn outline red icon-only',
	'data-link-add',
	'data-link-limit',
	'最大5件まで登録できます。',
	'rel="me"',
	'data-edit-submit',
], []);

renderCase('account-info-edit-links-full', 'pages/account/info/edit', '/account/info/edit', [
	'user' => [
		'name' => 'テスト ユーザー',
		'email' => 'test@example.com',
	],
	'turnstile_sitekey' => 'test-sitekey',
	'profile_links' => [
		['name' => 'L1', 'url' => 'https://example.com/1'],
		['name' => 'L2', 'url' => 'https://example.com/2'],
		['name' => 'L3', 'url' => 'https://example.com/3'],
		['name' => 'L4', 'url' => 'https://example.com/4'],
		['name' => 'L5', 'url' => 'https://example.com/5'],
	],
], [
	'data-link-add disabled',
], []);

// アカウント: 管理パネルに未閲覧の更新があるときの赤ドット
renderCase('account-dashboard-admin-badge', 'pages/account/dashboard', '/account', [
	'title' => 'アカウント',
	'show_title' => true,
	'user' => ['name' => 'テスト ユーザー', 'point' => 12],
	'role' => 4,
	'is_admin' => true,
	'is_notice_admin' => true,
	'unread_notice_count' => 0,
	'admin_badge' => true,
], [
	'class="tile admin"',
	'tile-badge is-dot',
	'管理パネル',
], []);

// 管理パネル: 対象セクションだけ赤ドットを出す
renderCase('admin-index-badges', 'pages/account/admin/index', '/account/admin', [
	'badges' => ['users' => true, 'contact' => true, 'report_user' => false],
], [
	'ユーザー管理',
	'問い合わせ一覧',
	'ユーザー報告',
	'tile-badge is-dot',
], []);

renderCase('admin-index-no-badges', 'pages/account/admin/index', '/account/admin', [
	'badges' => [],
], [
	'ユーザー管理',
], [
	'tile-badge is-dot',
]);


$infoPanelExample = [
	'1' => [[
		'desc1' => '[color=white]現地調査[/color]',
		'desc2' => '[color=yellow]荒らし発見[/color]',
		'icon' => 'wind',
		'foreground' => '2',
		'center1' => true,
		'center2' => true,
	]],
	'2' => [],
	'3' => [],
	'4' => [],
];

renderCase('admin-info-panel', 'pages/account/admin/info-panel', '/account/admin/info-panel', [
	'title' => '管理パネル - 情報板カスタマイズ',
	'panels' => [1 => $infoPanelExample['1'], 2 => [], 3 => [], 4 => []],
	'titles' => [1 => '更新情報（自動）', 2 => 'ニュース・障害情報', 3 => '注意事項', 4 => 'その他'],
	'icons' => ['clash', 'closed', 'wind'],
	'panel_data_json' => (string) json_encode($infoPanelExample, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
	'fingerprints_json' => (string) json_encode(['config' => '', 'panels' => [1 => '', 2 => '', 3 => '', 4 => '']]),
	'saved' => false,
	'page_url' => '/account/admin/info-panel',
	'save_url' => '/api/admin/info-panel',
	'top_url' => '/#info-board',
], [
	'data-info-panel-admin',
	'data-info-row-template',
	'data-info-panel-data',
	'管理パネル - 情報板カスタマイズ',
	'パネル1',
	'[color=white]現地調査[/color]',
	'data-info-save',
	'トップで確認',
	'href="/account/admin"',
], []);

renderCase('admin-info-panel-saved', 'pages/account/admin/info-panel', '/account/admin/info-panel?saved=1', [
	'title' => '管理パネル - 情報板カスタマイズ',
	'panels' => [1 => [], 2 => [], 3 => [], 4 => []],
	'titles' => [1 => '更新情報（自動）', 2 => 'ニュース・障害情報', 3 => '注意事項', 4 => 'その他'],
	'icons' => [],
	'panel_data_json' => '{}',
	'fingerprints_json' => '{}',
	'saved' => true,
	'page_url' => '/account/admin/info-panel',
	'save_url' => '/api/admin/info-panel',
	'top_url' => '/#info-board',
], [
	'情報板を保存しました',
], []);

renderCase('notice', 'pages/notice', '/notice', [
	'title' => 'お知らせ',
	'notices' => [$noticeItem],
], [
	'<h1>お知らせ</h1>',
	'class="notice-display notice-list"',
	'メンテナンスのお知らせ',
	'href="/notice/n-1"',
	'class="notice-item"',
], [
	'11/2 2:00-4:00',
]);

renderCase('notice-show', 'pages/notice-show', '/notice/n-1', [
	'title' => 'メンテナンスのお知らせ',
	'notice' => [
		'id' => 'n-1',
		'title' => 'メンテナンスのお知らせ',
		'type_label' => 'メンテナンス',
		'for_label' => '一般公開',
		'date' => '2026/11/01 12:00',
		'html' => '<p>11/2 2:00-4:00 にメンテナンスを行います。</p>',
	],
	'back_url' => '/notice',
	'back_label' => 'お知らせ一覧へ戻る',
], [
	'<h1>メンテナンスのお知らせ</h1>',
	'class="notice-detail"',
	'一般公開',
	'11/2 2:00-4:00',
	'href="/notice"',
	'お知らせ一覧へ戻る',
], []);

renderCase('notice-admin', 'pages/account/notice-admin/index', '/account/notice/admin', [
	'title' => 'お知らせ管理',
	'add_url' => '/account/notice/admin/add',
	'rows' => [
		[
			'id' => 'n-1',
			'type_label' => 'お知らせ',
			'for_html' => '<span class="badge status-0">一般公開</span>',
			'title' => '自分のお知らせ',
			'updated_at' => '2026/11/23 10:00',
			'edit_url' => '/account/notice/admin/edit?id=n-1',
			'can_delete' => true,
		],
		[
			'id' => 'n-2',
			'type_label' => 'お知らせ',
			'for_html' => '<span class="badge data--1">アカウント</span>',
			'title' => '他人のお知らせ',
			'updated_at' => '2026/11/22 10:00',
			'edit_url' => '/account/notice/admin/edit?id=n-2',
			'can_delete' => false,
		],
	],
], [
	'お知らせ管理',
	'data-btn="delete-notice"',
	'作成者のみ削除できます',
	'自分のお知らせ',
	'他人のお知らせ',
], []);

renderCase('legal', 'pages/static/legal', '/terms', [
	'title' => '利用規約',
	'html' => '<h2>利用規約</h2><p>本サイトを利用する際の規約です。</p>',
], [
	'<h1>利用規約</h1>',
	'<h2>利用規約</h2>',
	'本サイトを利用する際の規約です。',
], []);

renderCase('link', 'pages/static/link', '/link', [
	'title' => '相互リンク',
], [
	'<h1>相互リンク</h1>',
	'道路標識めぐりの旅',
	'交通信号',
	'当サイトのリンクについて',
	'/data/img/link/AMS-Signal.jpg',
], []);

renderCase('contact', 'pages/static/contact', '/contact', [
	'title' => 'お問い合わせ',
], [
	'<h1>お問い合わせ</h1>',
	'class="contact-form"',
	'id="content"',
], []);

renderCase('error404', 'errors/404', '/nonexistent', [
	'title' => '404 Not Found',
	'show_title' => false,
], [
	'data/img/info/break.svg',
	'ページをどこ探しても見つかりません。',
], [
	'<h1>404 Not Found</h1>',
]);

renderCase('error403', 'errors/403', '/forbidden', [
	'title' => '403 Forbidden',
	'show_title' => false,
], [
	'data/img/info/closed.svg',
	'通行止',
], []);

renderCase('error405', 'errors/405', '/map', [
	'title' => '405 Method Not Allowed',
	'show_title' => true,
], [
	'<h1>405 Method Not Allowed</h1>',
	'このページでは、そのリクエスト方法は使用できません。',
], []);

renderCase('error500', 'errors/500', '/', [
	'title' => '500 Internal Server Error',
	'show_title' => true,
], [
	'<h1>500 Internal Server Error</h1>',
	'重大なエラーが発生しました',
], []);

// ダークテーマ時は dark.css が data-turbo-track="reload" 付きで出る
renderCase('dark-theme', 'errors/500', '/', [
	'title' => '500 Internal Server Error',
	'isDark' => true,
], [
	asset('dark.css'),
	'data-turbo-track="reload"',
], []);

// with_frame=false なら frame を含めず中身だけ
$innerHtml = View::partial('components/search-results', ['results' => $resultsShape, 'with_frame' => false]);
$cases++;
file_put_contents($outDir . '/partial-search-results-inner.html', $innerHtml);
if (str_contains($innerHtml, '<turbo-frame')) {
	$failures[] = '[partial-search-results-inner] with_frame=false なのに turbo-frame が含まれています';
}
if (!str_contains($innerHtml, 'id="searchStationList"')) {
	$failures[] = '[partial-search-results-inner] 検索結果の中身がありません';
}

// 検索結果コンポーネント単体（Turbo Frame 応答）
$partialHtml = View::partial('components/search-results', ['results' => $resultsShape]);
$cases++;
file_put_contents($outDir . '/partial-search-results.html', $partialHtml);
foreach (['<turbo-frame id="search-results">', '</turbo-frame>', 'id="searchStationList"'] as $needle) {
	if (!str_contains($partialHtml, $needle)) {
		$failures[] = '[partial-search-results] 期待する文字列がありません: ' . $needle;
	}
}
if (str_contains($partialHtml, '<!DOCTYPE html>')) {
	$failures[] = '[partial-search-results] レイアウトが含まれています';
}
foreach ($phpIssues as $issue) {
	$failures[] = '[partial-search-results] PHP warning/notice: ' . $issue;
}

/* ---------- 結果 ---------- */

if ($phpIssues !== []) {
	foreach ($phpIssues as $issue) {
		$failures[] = '[after] PHP warning/notice: ' . $issue;
	}
}

echo "== ビューのレンダリング検証 ==\n";
echo 'ケース数: ' . $cases . "\n";
echo '出力先: ' . $outDir . "\n";
if ($failures === []) {
	echo "結果: OK（すべて成功）\n";
	exit(0);
}
echo "結果: NG（" . count($failures) . "件）\n";
foreach ($failures as $failure) {
	echo ' - ' . $failure . "\n";
}
exit(1);
