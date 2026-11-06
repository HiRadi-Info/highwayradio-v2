<?php
declare(strict_types=1);

/**
 * 動的ページ（views 単体）のプレビューHTML生成。
 * pages の Controller 実装前でもレイアウト込みの見た目を確認するため、
 * アセットURLを 8080 の実サーバー絶対URLに書き換えて tests/views/out/preview-*.html に出力する。
 *
 * 使い方: php tests/views/preview.php
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\App;
use App\Asset\AssetManager;
use App\Config;
use App\Http\Request;
use App\Routing\Router;
use App\View\View;

$named = [];
foreach ([
	'home' => '/', 'map' => '/map', 'detail' => '/detail/{id}',
	'api-docs' => '/api-docs', 'web-numbering' => '/web/numbering',
	'api.web.numbering' => '/api/web/numbering', 'api.act.img' => '/api/act/img',
	'user' => '/user/{user_id}', 'gps' => '/gps/{id}',
] as $routeName => $routePath) {
	$named[$routeName] = ['path' => $routePath];
}
$router = new Router(['static' => [], 'trie' => ['h' => null, 's' => [], 'p' => null], 'named' => $named], '');
$appRef = new ReflectionClass(App::class);
$appRef->getProperty('router')->setValue(null, $router);
$appRef->getProperty('basePath')->setValue(null, '');
$appRef->getProperty('request')->setValue(null, Request::create('GET', '/'));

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

$assetBase = 'http://127.0.0.1:8080';

$cases = [
	'user' => ['pages/user', '/user/yu-', [
		'title' => '𛃤ー / yu-',
		'show_title' => false,
		'user' => [
			'name' => '𛃤ー / yu-',
			'user_id' => 'yu-',
			'avatar_url' => '/api/act/img?id=yu-',
			'description_html' => 'ハイウェイラジオ 情報まとめの管理人です。<br>よろしくお願いします。',
			'location' => '静岡県',
			'role_text' => '管理者',
			'role_icon' => 'fa-crown',
			'point_text' => '84 pt',
			'status' => 0,
		],
		'contribution_html' => '<div class="contrib-graph">' . str_repeat('<span class="contrib-cell" style="display:inline-block;width:12px;height:12px;margin:1px;background:#d4edda;border-radius:2px;"></span>', 40) . '</div>',
		'contrib_total' => 6,
		'surveys' => [
			['date' => '2026/08/06', 'station_name' => '由仁', 'url' => '/detail/E38-%E7%94%B1%E4%BB%81', 'road_code' => 'E38', 'road_name' => '道東自動車道', 'memo' => '由仁PA付近にて受信しました。音質良好です。', 'posted_date' => '2026-08-07'],
			['date' => '2026/07/01', 'station_name' => '市川', 'url' => '/detail/E14-%E5%B8%82%E5%B7%9D', 'road_code' => 'E14', 'road_name' => '京葉道路', 'memo' => '夜間の撮影。標識はっきり確認できました。', 'posted_date' => '2026-07-02'],
		],
		'sort' => 'date',
		'order' => 'DESC',
	]],
	'gps' => ['pages/gps', '/gps/019e997a-1b49-799e-9c5d-938bd9f1b65c', [
		'title' => 'GPS記録 - 市川局',
		'record' => [
			'station_name' => '市川', 'station_url' => '/detail/E14-%E5%B8%82%E5%B7%9D',
			'road_code' => 'E14', 'road_name' => '京葉道路', 'heard' => 1,
			'started_at' => '2026-08-30 12:00:00', 'ended_at' => '2026-08-30 12:05:00',
			'point_count' => 42, 'distance_text' => '2.85 km', 'created_at' => '2026-08-30 12:10:00',
			'google_maps_url' => 'https://www.google.com/maps/dir/35.70,139.90/35.71,139.95/',
			'points_json' => '[[139.9,35.7],[139.95,35.71]]',
		],
	]],
	'api-docs' => ['pages/api-docs', '/api-docs', [
		'title' => 'APIドキュメント',
		'api_html' => '<div class="api-docs-layout"><aside class="api-docs-sidebar"><h2 class="api-docs-sidebar-title"><i class="fa-solid fa-code"></i> API一覧</h2><nav class="api-docs-nav"><a href="#/" class="api-docs-link active" data-api="overview"><span class="api-method overview">概要</span><span class="api-docs-path"><code>APIとは</code><small>全体の説明</small></span></a><a href="#/api-map" class="api-docs-link" data-api="api-map"><span class="api-method get">GET</span><span class="api-docs-path"><code>/api/map</code><small>放送マップ検索</small></span></a></nav></aside><section class="api-docs-content"><article class="api-docs-section" data-api="overview"><h2>概要</h2><p>本サイト「ハイウェイラジオ 情報まとめ」が提供する公開APIの説明ページです。</p></article><article class="api-docs-section" data-api="api-map"><div class="api-docs-head"><h2>放送マップ検索</h2><span class="api-method get">GET</span><code>/api/map</code></div><p class="api-docs-desc">指定座標を基準に、近い順に放送局を返します。</p></article></section></div>',
	]],
	'web-numbering' => ['pages/web-numbering', '/web/numbering', [
		'title' => 'ナンバリングジェネレーター',
		'pref_options' => '<option value="1">北海道</option><option value="13">東京都</option><option value="14">神奈川県</option>',
	]],
];

foreach ($cases as $name => [$template, $path, $data]) {
	$html = View::render($template, $data)->body();
	$html = preg_replace('#(href|src)="/#', '$1="' . $assetBase . '/', $html) ?? $html;
	file_put_contents(__DIR__ . '/out/preview-' . $name . '.html', $html);
	echo 'preview-' . $name . '.html' . PHP_EOL;
}
echo 'PREVIEW-DONE' . PHP_EOL;
