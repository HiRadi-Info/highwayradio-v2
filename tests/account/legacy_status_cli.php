<?php
declare(strict_types=1);
/** Legacy NotFound/Forbidden/Unauthorized が LegacyBridge 経由で status を保持するか（CLI 確認）。 */
require __DIR__ . '/../../backend/src/bootstrap.php';

\App\View\View::init(HWR_BACKEND . '/resources/views');
\App\View\View::share([
	'base' => '',
	'isDark' => false,
	'version' => 'test',
	'siteName' => 'ハイウェイラジオ 情報まとめ',
	'siteHost' => 'localhost',
	'requestPath' => '/',
	'query' => [],
]);
\App\Asset\AssetManager::init(
	HWR_ROOT . '/public/assets/.vite/manifest.json',
	(array) \App\Config::get('assets.aliases', []),
	'',
);
\App\Legacy\LegacyBootstrap::init();

$cases = [
	'/not-found' => 404,
	'/forbidden' => 403,
	'/unauthorized' => 401,
];
$out = [];
$ok = 0;
$ng = 0;
foreach ($cases as $path => $want) {
	ob_start();
	$resp = \App\Legacy\LegacyBridge::handlePage($path);
	ob_end_clean();
	$status = $resp === null ? -1 : $resp->status();
	$body = $resp === null ? '' : $resp->body();
	$pass = $status === $want && str_contains($body, (string) $want);
	if ($pass) { $ok++; } else { $ng++; }
	$out[] = ($pass ? '[OK] ' : '[NG] ') . $path . ' status=' . $status . ' want=' . $want . ' bodyLen=' . strlen($body);
}
echo implode(PHP_EOL, $out) . PHP_EOL;
echo 'ok=' . $ok . ' ng=' . $ng . PHP_EOL;
