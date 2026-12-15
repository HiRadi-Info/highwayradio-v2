<?php
declare(strict_types=1);

/**
 * ルーター単体テスト（フレームワークなしで動く）
 *
 *   php tests/run.php
 */

require dirname(__DIR__) . '/backend/src/bootstrap.php';

use App\Http\Request;
use App\Routing\MethodNotAllowedException;
use App\Routing\RouteCache;
use App\Routing\RouteCompiler;
use App\Routing\RouteNotFoundException;
use App\Routing\Router;

spl_autoload_register(static function (string $class): void {
	$prefix = 'Tests\\';
	if (!str_starts_with($class, $prefix)) {
		return;
	}
	$file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
	if (is_file($file)) {
		require $file;
	}
});

$total = 0;
$failed = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
	global $total, $failed;
	$total++;
	if ($condition) {
		echo '  OK   ' . $label . PHP_EOL;
		return;
	}
	$failed++;
	echo '  FAIL ' . $label . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
}

function expectSame(string $label, mixed $expected, mixed $actual): void
{
	check(
		$label,
		$expected === $actual,
		'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true),
	);
}

function expectThrows(string $label, string $exceptionClass, callable $callback): ?Throwable
{
	global $total, $failed;
	$total++;
	try {
		$callback();
	} catch (Throwable $e) {
		if ($e instanceof $exceptionClass) {
			echo '  OK   ' . $label . PHP_EOL;
			return $e;
		}
		$failed++;
		echo '  FAIL ' . $label . ' — ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
		return $e;
	}
	$failed++;
	echo '  FAIL ' . $label . ' — 例外が投げられませんでした（' . $exceptionClass . ' 期待）' . PHP_EOL;
	return null;
}

echo '=== RouteCompiler / Router テスト ===' . PHP_EOL;

$routes = RouteCompiler::compile([
	'Tests\\Fixtures\\Controller\\' => __DIR__ . '/Fixtures/Controller',
]);

check('コンパイル結果に必要なキーがある', isset($routes['static'], $routes['trie'], $routes['named'], $routes['sources'], $routes['paths']));
expectSame('静的ルート数', 2, count($routes['static']));
expectSame('名前付きルート数', 6, count($routes['named']));
expectSame('paths 件数', 6, count($routes['paths']));

$router = new Router($routes);

$match = $router->match('/', 'GET');
check('GET / がマッチ', $match !== null);
expectSame('GET / のコントローラ', 'Tests\\Fixtures\\Controller\\DemoController', $match['handler']['class'] ?? null);
expectSame('GET / のパラメータ', [], $match['params'] ?? null);

$match = $router->match('/map', 'GET');
check('GET /map がマッチ', $match !== null);
expectSame('GET /map のメソッド', 'map', $match['handler']['method'] ?? null);

$match = $router->match('/map/', 'GET');
check('末尾スラッシュ GET /map/ がマッチ', $match !== null);

$match = $router->match('/detail/C2-%E6%9D%B1%E4%BA%AC', 'GET');
check('動的ルート /detail/{id} がマッチ', $match !== null);
expectSame('URLデコードされたパラメータ', 'C2-東京', $match['params']['id'] ?? null);

$match = $router->match('/docs/%E8%B3%87%E6%96%99', 'GET');
expectSame('docs パラメータ', '資料', $match['params']['title'] ?? null);

expectSame('未知パスは null', null, $router->match('/unknown/path', 'GET'));

$e = expectThrows('GET /post/1 は 405', MethodNotAllowedException::class, static fn () => $router->match('/post/1', 'GET'));
if ($e instanceof MethodNotAllowedException) {
	expectSame('405 の Allow メソッド', ['POST'], $e->allowedMethods());
	expectSame('405 の Allow ヘッダ値', 'POST', $e->allowHeader());
}

expectThrows('POST /map は 405', MethodNotAllowedException::class, static fn () => $router->match('/map', 'POST'));

$match = $router->match('/post/abc', 'POST');
check('POST /post/{id} がマッチ', $match !== null);

$match = $router->match('/user/12345', 'GET');
check('requirements を満たす /user/12345 がマッチ', $match !== null);
expectSame('requirements を満たさない /user/abc は null', null, $router->match('/user/abc', 'GET'));

expectSame('url(test.detail)', '/detail/C2-%E6%9D%B1%E4%BA%AC', $router->url('test.detail', ['id' => 'C2-東京']));
expectSame('url(test.map)', '/map', $router->url('test.map'));
expectSame('url 余分なパラメータはクエリへ', '/map?foo=bar', $router->url('test.map', ['foo' => 'bar']));
expectThrows('url パラメータ不足は例外', InvalidArgumentException::class, static fn () => $router->url('test.detail', []));
expectThrows('url 未登録名は例外', InvalidArgumentException::class, static fn () => $router->url('unknown.route'));

$baseRouter = new Router($routes, '/v2');
expectSame('basePath 付き url', '/v2/map', $baseRouter->url('test.map'));
$request = Request::create('GET', '/v2/map')->withBasePath('/v2');
expectSame('basePath 付き Request::path', '/map', $request->path());

expectSame('Request::path 末尾スラッシュ', '/map', Request::create('GET', '/map/')->path());
expectSame('Request::path ルート', '/', Request::create('GET', '/')->path());
expectSame('Router::normalizePath', '/a/b', Router::normalizePath('/a//b/'));

$response = $router->handle(Request::create('GET', '/map'));
expectSame('handle() が Response を返す', 'map', $response->body());
expectSame('Response ステータス', 200, $response->status());

$response = $router->handle(Request::create('HEAD', '/map'));
expectSame('HEAD は GET ハンドラにマッチ', 'map', $response->body());

expectThrows('handle() 未知パスは RouteNotFoundException', RouteNotFoundException::class, static fn () => $router->handle(Request::create('GET', '/no-such-page')));

// RouteCache の書き込み・読み込み
$tmpCache = dirname(__DIR__) . '/storage/cache/test-routes-' . getmypid() . '.php';
try {
	RouteCache::write($tmpCache, $routes);
	$loaded = RouteCache::read($tmpCache);
	check('RouteCache 読み書きラウンドトリップ', $loaded !== null && count($loaded['named']) === count($routes['named']));
	check('RouteCache isStale（同一ソース）', RouteCache::isStale($routes, ['Tests\\Fixtures\\Controller\\' => __DIR__ . '/Fixtures/Controller']) === false);
} finally {
	if (is_file($tmpCache)) {
		@unlink($tmpCache);
	}
}

// 重複ルートはコンパイル時に LogicException
expectThrows(
	'重複ルートはコンパイル失敗',
	LogicException::class,
	static fn () => RouteCompiler::compile(['Tests\\Fixtures\\Duplicate\\' => __DIR__ . '/Fixtures/Duplicate']),
);

echo PHP_EOL . '=== 動的ルート索引・フォールバックテスト ===' . PHP_EOL;

$advancedPrefix = ['Tests\\Fixtures\\Advanced\\' => __DIR__ . '/Fixtures/Advanced'];
$advancedRoutes = RouteCompiler::compile($advancedPrefix);
$advanced = new Router($advancedRoutes);

expectSame('collectSources がコンパイル対象と一致', $advancedRoutes['sources'], RouteCache::collectSources($advancedPrefix));

$match = $advanced->match('/articles/news/hello%20world', 'GET');
expectSame('複数パラメータのルートがマッチ', 'article:news:hello world', $advanced->handle(Request::create('GET', '/articles/news/hello%20world'))->body());
expectSame('複数パラメータをデコードする', ['category' => 'news', 'slug' => 'hello world'], $match['params'] ?? null);
expectSame('途中にパラメータがあるルートがマッチ', 'file:a b', $advanced->handle(Request::create('GET', '/files/a%20b/download'))->body());
expectSame('requirements を満たさない複数パラメータは null', null, $advanced->match('/articles/NEWS/hello', 'GET'));
expectSame('後続セグメントが余分なら null', null, $advanced->match('/files/a/download/extra', 'GET'));
expectSame('静的ルートがワイルドカードより優先', 'about', $advanced->handle(Request::create('GET', '/about'))->body());
expectSame('先頭セグメント一致の prefix 候補が優先', 'profile:alice', $advanced->handle(Request::create('GET', '/profiles/alice'))->body());
expectSame('先頭パラメータの wildcard 候補がマッチ', 'catch:hello', $advanced->handle(Request::create('GET', '/hello'))->body());
expectSame('GET と POST の両方で同じハンドラがマッチ', 'item:42', $advanced->handle(Request::create('POST', '/items/42'))->body());

$e = expectThrows('動的ルートのメソッド不一致は 405', MethodNotAllowedException::class, static fn () => $advanced->match('/profiles/alice', 'POST'));
if ($e instanceof MethodNotAllowedException) {
	expectSame('動的ルート 405 の Allow', ['GET'], $e->allowedMethods());
}
$e = expectThrows('複数メソッドの 405 は宣言順に Allow を返す', MethodNotAllowedException::class, static fn () => $advanced->match('/items/42', 'DELETE'));
if ($e instanceof MethodNotAllowedException) {
	expectSame('複数メソッド 405 の Allow の順序', ['GET', 'POST'], $e->allowedMethods());
}
expectSame('url は複数パラメータを順に埋める', '/articles/news/a%20b?page=2', $advanced->url('test.advanced.article', ['category' => 'news', 'slug' => 'a b', 'page' => 2]));
expectSame('url は wildcard ルートでも生成できる', '/hello%20world', $advanced->url('test.advanced.catch', ['slug' => 'hello world']));

$legacyRoutes = $advancedRoutes;
unset($legacyRoutes['index']);
$stripTrieMethodIndex = static function (array $node) use (&$stripTrieMethodIndex): array {
	unset($node['m']);
	foreach (($node['s'] ?? []) as $segment => $child) {
		$node['s'][$segment] = $stripTrieMethodIndex($child);
	}
	if (isset($node['p']['n'])) {
		$node['p']['n'] = $stripTrieMethodIndex($node['p']['n']);
	}
	return $node;
};
$legacyRoutes['trie'] = $stripTrieMethodIndex($legacyRoutes['trie']);
$legacyRouter = new Router($legacyRoutes);
expectSame('索引なしの旧形式キャッシュでも静的ルートが動く', 'about', $legacyRouter->handle(Request::create('GET', '/about'))->body());
expectSame('索引なしの旧形式キャッシュでも動的ルートが動く', 'article:news:hello world', $legacyRouter->handle(Request::create('GET', '/articles/news/hello%20world'))->body());
expectThrows('旧形式でも動的ルートの 405 が動く', MethodNotAllowedException::class, static fn () => $legacyRouter->match('/items/42', 'DELETE'));

$advancedTmpCache = dirname(__DIR__) . '/storage/cache/test-advanced-' . getmypid() . '.php';
try {
	RouteCache::write($advancedTmpCache, $advancedRoutes);
	$loadedAdvanced = RouteCache::read($advancedTmpCache);
	expectSame('RouteCache 読込後も動的ルートが動く', 'profile:alice', (new Router($loadedAdvanced))->handle(Request::create('GET', '/profiles/alice'))->body());
} finally {
	if (is_file($advancedTmpCache)) {
		@unlink($advancedTmpCache);
	}
}

$throttleCache = dirname(__DIR__) . '/storage/cache/test-throttle-' . getmypid() . '.php';
$throttleMarker = $throttleCache . '.checked';
try {
	$staleCache = $advancedRoutes;
	$staleCache['sources'] = ['/nonexistent.php' => 0];
	$staleCache['probe'] = 'stale-cache';
	RouteCache::write($throttleCache, $staleCache);
	file_put_contents($throttleMarker, (string) microtime(true));
	$fastLoad = RouteCache::load($throttleCache, $advancedPrefix, true, true);
	expectSame('開発時のソース検査を間隔内は省略する', 'stale-cache', $fastLoad['probe'] ?? null);
	@unlink($throttleMarker);
	$freshLoad = RouteCache::load($throttleCache, $advancedPrefix, true, true);
	check('検査間隔を過ぎたら古いキャッシュを再コンパイルする', !isset($freshLoad['probe']));
	expectSame('再コンパイル後の名前付きルート数', count($advancedRoutes['named']), count($freshLoad['named']));
} finally {
	if (is_file($throttleCache)) {
		@unlink($throttleCache);
	}
	if (is_file($throttleMarker)) {
		@unlink($throttleMarker);
	}
}

echo PHP_EOL . '=== 結果: ' . ($total - $failed) . ' / ' . $total . ' OK ===' . PHP_EOL;
if ($failed > 0) {
	fwrite(STDERR, 'テスト失敗: ' . $failed . ' 件' . PHP_EOL);
	exit(1);
}
exit(0);
