<?php
declare(strict_types=1);

/**
 * ルーティングのベンチマーク。
 *
 * 旧方式（V1 の URL→クラス名規約＋候補の class_exists 総当たり）を同じ環境で
 * シミュレーションし、コンパイル済みルート（完全一致ハッシュ＋Trie）と比較する。
 *
 *   php backend/bin/bench-router.php
 */

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/bench_fixtures.php';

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
 * 旧方式: URL セグメント→クラス名に変換し、候補を class_exists で順に試す。
 *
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

$iterations = 100000;

// ウォームアップ
for ($i = 0; $i < 2000; $i++) {
	$sample = $samples[$i % count($samples)];
	$router->match($sample, 'GET');
	benchLegacyMatch($sample);
}

$newStart = hrtime(true);
for ($i = 0; $i < $iterations; $i++) {
	$sample = $samples[$i % count($samples)];
	$router->match($sample, 'GET');
}
$newNs = hrtime(true) - $newStart;

$legacyStart = hrtime(true);
for ($i = 0; $i < $iterations; $i++) {
	$sample = $samples[$i % count($samples)];
	benchLegacyMatch($sample);
}
$legacyNs = hrtime(true) - $legacyStart;

$newPerOp = $newNs / $iterations;
$legacyPerOp = $legacyNs / $iterations;
$newOps = $iterations / ($newNs / 1e9);
$legacyOps = $iterations / ($legacyNs / 1e9);
$speedup = $legacyPerOp > 0 ? $legacyPerOp / $newPerOp : 0;

echo '=== ルーティング ベンチマーク ===' . PHP_EOL;
echo 'サンプル: ' . count($samples) . ' / 反復: ' . number_format($iterations) . PHP_EOL;
printf('旧方式シミュレーション (候補列挙+class_exists): %s ops/s (%.0f ns/op)%s', number_format($legacyOps), $legacyPerOp, PHP_EOL);
printf('新方式 (静的ハッシュ+Trie):                  %s ops/s (%.0f ns/op)%s', number_format($newOps), $newPerOp, PHP_EOL);
printf('高速化: %.2fx%s', $speedup, PHP_EOL);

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
