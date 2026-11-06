<?php
declare(strict_types=1);

/**
 * ルートキャッシュ生成コマンド。
 *
 *   php backend/bin/route-cache.php            # 生成
 *   php backend/bin/route-cache.php --check    # 最新か確認（古ければ exit 1）
 *   php backend/bin/route-cache.php --list     # ルート一覧表示
 *   php backend/bin/route-cache.php --quiet    # 出力抑制
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Config;
use App\Routing\RouteCompiler;
use App\Routing\RouteCache;

$options = array_slice($argv ?? [], 1);
$check = in_array('--check', $options, true);
$list = in_array('--list', $options, true);
$quiet = in_array('--quiet', $options, true);

$cacheFile = (string) Config::get('paths.route_cache');
$prefixToDir = ['App\\Controller\\' => HWR_BACKEND . '/src/Controller'];

if ($check) {
	if (!is_file($cacheFile)) {
		fwrite(STDERR, 'ルートキャッシュがありません: ' . $cacheFile . PHP_EOL);
		exit(1);
	}
	$routes = RouteCache::read($cacheFile);
	if ($routes === null) {
		fwrite(STDERR, 'ルートキャッシュが破損しています: ' . $cacheFile . PHP_EOL);
		exit(1);
	}
	if (RouteCache::isStale($routes, $prefixToDir)) {
		fwrite(STDERR, 'ルートキャッシュが古いです。再生成してください。' . PHP_EOL);
		exit(1);
	}
	if (!$quiet) {
		echo 'ルートキャッシュは最新です: ' . $cacheFile . PHP_EOL;
	}
	exit(0);
}

$start = hrtime(true);
try {
	$routes = RouteCompiler::compile($prefixToDir);
	RouteCache::write($cacheFile, $routes);
} catch (Throwable $e) {
	fwrite(STDERR, 'ルートコンパイル失敗: ' . $e->getMessage() . PHP_EOL);
	exit(1);
}
$elapsedMs = (hrtime(true) - $start) / 1e6;

/**
 * @param array<string,mixed> $node
 */
function hwrCountTrieHandlers(array $node): int
{
	$count = isset($node['h']) && is_array($node['h']) ? count($node['h']) : 0;
	foreach ((array) ($node['s'] ?? []) as $child) {
		$count += hwrCountTrieHandlers((array) $child);
	}
	if (isset($node['p']['n'])) {
		$count += hwrCountTrieHandlers((array) $node['p']['n']);
	}
	return $count;
}

$staticCount = count($routes['static']);
$dynamicCount = hwrCountTrieHandlers($routes['trie']);
$namedCount = count($routes['named']);
$sourceCount = count($routes['sources']);
$cacheSize = is_file($cacheFile) ? (int) filesize($cacheFile) : 0;

if (!$quiet) {
	echo 'ルートキャッシュ生成: ' . $cacheFile . PHP_EOL;
	echo '  静的ルート: ' . $staticCount . PHP_EOL;
	echo '  動的ルート末端: ' . $dynamicCount . PHP_EOL;
	echo '  名前付きルート: ' . $namedCount . PHP_EOL;
	echo '  ソースファイル: ' . $sourceCount . PHP_EOL;
	printf('  所要時間: %.1f ms / キャッシュ: %.1f KB%s', $elapsedMs, $cacheSize / 1024, PHP_EOL);
}

if ($list) {
	echo PHP_EOL . '--- ルート一覧 ---' . PHP_EOL;
	foreach ((array) ($routes['paths'] ?? []) as $pathInfo) {
		$methods = implode(',', (array) ($pathInfo['methods'] ?? []));
		$name = (string) ($pathInfo['name'] ?? '');
		printf('%-6s %-28s %s%s', $methods, (string) ($pathInfo['path'] ?? ''), $name, PHP_EOL);
	}
}

exit(0);
