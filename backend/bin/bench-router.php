<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/bench_fixtures.php';

spl_autoload_register(static function (string $class): void {
	if (!str_starts_with($class, 'BenchFixtures\\')) {
		return;
	}
	$relative = substr($class, strlen('BenchFixtures\\'));
	$file = __DIR__ . '/bench_fixtures/' . str_replace('\\', '/', $relative) . '.php';
	if (is_file($file)) {
		require $file;
	}
});

use App\Config;
use App\Routing\RouteCache;
use App\Routing\RouteCompiler;
use App\Routing\Router;

$cacheFile = (string) Config::get('paths.route_cache');
$routes = is_file($cacheFile) ? RouteCache::read($cacheFile) : null;
if ($routes === null) {
	fwrite(STDERR, 'ルートキャッシュがありません。先に php backend/bin/route-cache.php を実行してください。' . PHP_EOL);
	exit(1);
}

$router = new Router($routes, '');

$samples = [
	'/',
	'/map',
	'/search',
	'/docs/index',
	'/docs/%E8%B3%87%E6%96%99',
	'/detail/C2-%E6%9D%B1%E4%BA%AC',
	'/api/map/stations',
	'/nonexistent-page',
];

/**
 * @return list<array{0:string,1:list<string>}>
 */
function benchLegacyCandidates(string $uri): array
{
	$uri = rtrim($uri, '/');
	if ($uri === '') {
		$uri = '/';
	}
	if ($uri === '/') {
		return [['BenchFixtures\\Home', []]];
	}

	$segments = explode('/', ltrim($uri, '/'));
	$parts = [];
	foreach ($segments as $segment) {
		$pieces = explode('-', strtolower($segment));
		$parts[] = implode('', array_map(static fn (string $piece): string => ucfirst($piece), $pieces));
	}

	$candidates = [['BenchFixtures\\' . implode('\\', $parts), []]];
	for ($i = count($parts) - 1; $i >= 1; $i--) {
		$classParts = array_slice($parts, 0, $i);
		$paramParts = array_slice($segments, $i);
		$candidates[] = ['BenchFixtures\\' . implode('\\', $classParts), [implode('/', $paramParts)]];
	}

	return $candidates;
}

function benchLegacyMatch(string $uri): void
{
	foreach (benchLegacyCandidates($uri) as $candidate) {
		$class = $candidate[0];
		if (!class_exists($class)) {
			continue;
		}
		if (!method_exists($class, 'handle')) {
			continue;
		}
		return;
	}
}

$iterations = 50000;

// ウォームアップ
for ($i = 0; $i < 2000; $i++) {
	$sample = $samples[$i % count($samples)];
	$router->match($sample, 'GET');
	benchLegacyMatch($sample);
}

/**
 * @param list<string> $paths
 * @return array{ns:int,ops:float,perOp:float}
 */
function benchNew(Router $router, array $paths, int $iterations): array
{
	$start = hrtime(true);
	for ($i = 0; $i < $iterations; $i++) {
		$router->match($paths[$i % count($paths)], 'GET');
	}
	$ns = hrtime(true) - $start;
	return ['ns' => $ns, 'ops' => $iterations / ($ns / 1e9), 'perOp' => $ns / $iterations];
}

/**
 * @param list<string> $paths
 * @return array{ns:int,ops:float,perOp:float}
 */
function benchLegacy(array $paths, int $iterations): array
{
	$start = hrtime(true);
	for ($i = 0; $i < $iterations; $i++) {
		benchLegacyMatch($paths[$i % count($paths)]);
	}
	$ns = hrtime(true) - $start;
	return ['ns' => $ns, 'ops' => $iterations / ($ns / 1e9), 'perOp' => $ns / $iterations];
}

$newResult = benchNew($router, $samples, $iterations);
$legacyResult = benchLegacy($samples, $iterations);

// 種別ごとの内訳（静的 / 動的 / 未マッチ）
$newStatic = benchNew($router, ['/', '/map', '/search', '/docs'], $iterations);
$legacyStatic = benchLegacy(['/', '/map', '/search', '/docs'], $iterations);
$newDynamic = benchNew($router, ['/docs/%E8%B3%87%E6%96%99', '/detail/C2-%E6%9D%B1%E4%BA%AC'], $iterations);
$legacyDynamic = benchLegacy(['/docs/%E8%B3%87%E6%96%99', '/detail/C2-%E6%9D%B1%E4%BA%AC'], $iterations);
$newMiss = benchNew($router, ['/nonexistent-page', '/no/such/deep/path'], $iterations);
$legacyMiss = benchLegacy(['/nonexistent-page', '/no/such/deep/path'], $iterations);

$speedup = $legacyResult['perOp'] > 0 ? $legacyResult['perOp'] / $newResult['perOp'] : 0;

echo '=== ルーティング ベンチマーク ===' . PHP_EOL;
echo 'サンプル: ' . count($samples) . ' / 反復: ' . number_format($iterations) . PHP_EOL;
printf('旧方式シミュレーション (候補列挙+class_exists+autoloadミス): %s ops/s (%.0f ns/op)%s', number_format($legacyResult['ops']), $legacyResult['perOp'], PHP_EOL);
printf('新方式 (コンパイル索引+prefix/regex):                   %s ops/s (%.0f ns/op)%s', number_format($newResult['ops']), $newResult['perOp'], PHP_EOL);
printf('高速化: %.2fx%s', $speedup, PHP_EOL);
echo PHP_EOL . '--- 内訳（高速化）---' . PHP_EOL;
printf('静的ルート:   %.2fx  (旧 %.0f ns/op → 新 %.0f ns/op)%s', $legacyStatic['perOp'] / $newStatic['perOp'], $legacyStatic['perOp'], $newStatic['perOp'], PHP_EOL);
printf('動的ルート:   %.2fx  (旧 %.0f ns/op → 新 %.0f ns/op)%s', $legacyDynamic['perOp'] / $newDynamic['perOp'], $legacyDynamic['perOp'], $newDynamic['perOp'], PHP_EOL);
printf('未マッチURL:  %.2fx  (旧 %.0f ns/op → 新 %.0f ns/op)%s', $legacyMiss['perOp'] / $newMiss['perOp'], $legacyMiss['perOp'], $newMiss['perOp'], PHP_EOL);
echo PHP_EOL;

$urlSamples = [
	['map', []],
	['search', []],
	['docs.show', ['title' => '資料']],
	['detail', ['id' => 'C2-東京']],
];
$urlStart = hrtime(true);
for ($i = 0; $i < $iterations; $i++) {
	$sample = $urlSamples[$i % count($urlSamples)];
	$router->url($sample[0], $sample[1]);
}
$urlNs = hrtime(true) - $urlStart;
printf('URL生成 (静的2 + 動的2の平均): %s ops/s (%.0f ns/op)%s', number_format($iterations / ($urlNs / 1e9)), $urlNs / $iterations, PHP_EOL);
echo PHP_EOL;

// コールドコンパイル時間（コントローラが存在する場合）
$prefixToDir = ['App\\Controller\\' => HWR_BACKEND . '/src/Controller'];
if (is_dir(HWR_BACKEND . '/src/Controller')) {
	$compileStart = hrtime(true);
	try {
		$compiled = RouteCompiler::compile($prefixToDir);
		$compileMs = (hrtime(true) - $compileStart) / 1e6;
		$pathCount = count((array) ($compiled['paths'] ?? []));
		printf('コールドコンパイル: %.1f ms (%d ルート)%s', $compileMs, $pathCount, PHP_EOL);
	} catch (Throwable $e) {
		echo 'コールドコンパイル: 失敗 (' . $e->getMessage() . ')' . PHP_EOL;
	}
}

$cacheSize = is_file($cacheFile) ? filesize($cacheFile) : 0;
printf('キャッシュファイル: %s (%.1f KB)%s', $cacheFile, $cacheSize / 1024, PHP_EOL);

exit(0);
