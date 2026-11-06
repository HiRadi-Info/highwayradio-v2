<?php
declare(strict_types=1);

namespace App\Routing;

use App\Http\Request;
use App\Http\Response;

/**
 * コンパイル済みルート表を使うディスパッチャ。
 *
 * - 静的ルート: 連想配列の完全一致（O(1)）
 * - 動的ルート: セグメントTrie（O(セグメント数)）
 * - 実行時の class_exists 総当たり・ファイル走査・URL→クラス名変換は行わない。
 */
final class Router
{
	/** @var array<string,mixed> */
	private readonly array $routes;

	private readonly string $basePath;

	/** @var list<string> */
	private array $allowedMethods = [];

	/**
	 * @param array<string,mixed> $routes RouteCompiler::compile() の戻り値
	 */
	public function __construct(array $routes, string $basePath = '')
	{
		$this->routes = $routes + ['static' => [], 'trie' => ['h' => null, 's' => [], 'p' => null], 'named' => []];
		$this->basePath = rtrim($basePath, '/');
	}

	public function basePath(): string
	{
		return $this->basePath;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function routes(): array
	{
		return $this->routes;
	}

	/**
	 * ルートにマッチしてコントローラを実行する。
	 *
	 * @throws RouteNotFoundException
	 * @throws MethodNotAllowedException
	 */
	public function handle(Request $request): Response
	{
		$match = $this->match($request->path(), $request->method());
		if ($match === null) {
			throw new RouteNotFoundException($request->path());
		}

		/** @var array{class:string,method:string,name:?string,methods:list<string>,requirements:array<string,string>} $handler */
		$handler = $match['handler'];
		$class = $handler['class'];

		if (!class_exists($class)) {
			throw new \RuntimeException('コントローラが見つかりません: ' . $class);
		}

		$controller = new $class();
		$methodName = $handler['method'];

		if (!method_exists($controller, $methodName)) {
			throw new \RuntimeException('コントローラメソッドが見つかりません: ' . $class . '::' . $methodName);
		}

		$args = [$request];
		foreach ($match['params'] as $value) {
			$args[] = $value;
		}

		$response = $controller->{$methodName}(...$args);
		if (!$response instanceof Response) {
			throw new \RuntimeException(
				'コントローラは Response を返してください: ' . $class . '::' . $methodName
			);
		}

		return $response;
	}

	/**
	 * @return array{handler:array<string,mixed>,params:array<string,string>}|null
	 * @throws MethodNotAllowedException
	 */
	public function match(string $path, string $method): ?array
	{
		$method = strtoupper($method);
		if ($method === 'HEAD') {
			$method = 'GET';
		}

		if ($path !== '/') {
			$path = rtrim($path, '/');
			if ($path === '') {
				$path = '/';
			}
		}

		$this->allowedMethods = [];

		$staticRoutes = $this->routes['static'];
		if (isset($staticRoutes[$path]) && is_array($staticRoutes[$path])) {
			$result = $this->matchEntries($staticRoutes[$path], [], [], $method);
			if ($result !== null) {
				return $result;
			}
		}

		if ($path !== '/') {
			$segments = explode('/', ltrim($path, '/'));
			$result = $this->matchTrie($segments, $method);
			if ($result !== null) {
				return $result;
			}
		}

		if ($this->allowedMethods !== []) {
			throw new MethodNotAllowedException($this->allowedMethods);
		}

		return null;
	}

	/**
	 * ルート名から URL を生成する。パスに無いパラメータはクエリ文字列に回す。
	 *
	 * @param array<string,scalar|null> $params
	 */
	public function url(string $name, array $params = []): string
	{
		$named = $this->routes['named'];
		$route = $named[$name] ?? null;
		if (!is_array($route) || !isset($route['path'])) {
			throw new \InvalidArgumentException('未登録のルート名です: ' . $name);
		}

		$used = [];
		$path = (string) $route['path'];
		$path = preg_replace_callback(
			'/\{([A-Za-z_][A-Za-z0-9_]*)\}/',
			static function (array $match) use ($params, &$used): string {
				$key = $match[1];
				if (!array_key_exists($key, $params)) {
					throw new \InvalidArgumentException('ルートパラメータが不足しています: ' . $key);
				}
				$used[$key] = true;
				$value = $params[$key];
				return rawurlencode($value === null ? '' : (string) $value);
			},
			$path,
		) ?? $path;

		$query = array_diff_key($params, $used);
		$url = $this->basePath . $path;
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}
		return $url;
	}

	/**
	 * @param list<array<string,mixed>> $entries
	 * @param list<string>              $names
	 * @param list<string>              $values
	 * @return array{handler:array<string,mixed>,params:array<string,string>}|null
	 */
	private function matchEntries(array $entries, array $names, array $values, string $method): ?array
	{
		foreach ($entries as $entry) {
			/** @var list<string> $methods */
			$methods = $entry['methods'];
			if (!in_array($method, $methods, true)) {
				foreach ($methods as $allowed) {
					$this->allowedMethods[] = $allowed;
				}
				continue;
			}

			/** @var array<string,string> $requirements */
			$requirements = $entry['requirements'];
			$params = [];
			foreach ($names as $index => $name) {
				$value = $values[$index];
				$pattern = $requirements[$name] ?? null;
				if (is_string($pattern) && $pattern !== '' && preg_match('#\A(?:' . $pattern . ')\z#u', $value) !== 1) {
					continue 2;
				}
				$params[$name] = $value;
			}

			return ['handler' => $entry, 'params' => $params];
		}
		return null;
	}

	/**
	 * @param list<string> $segments
	 * @return array{handler:array<string,mixed>,params:array<string,string>}|null
	 */
	private function matchTrie(array $segments, string $method): ?array
	{
		$node = $this->routes['trie'];
		$names = [];
		$values = [];

		foreach ($segments as $segment) {
			if (isset($node['s'][$segment])) {
				$node = $node['s'][$segment];
				continue;
			}
			if (is_array($node['p'])) {
				$names[] = (string) $node['p']['name'];
				$values[] = rawurldecode($segment);
				$node = $node['p']['n'];
				continue;
			}
			return null;
		}

		$entries = $node['h'] ?? null;
		if (!is_array($entries) || $entries === []) {
			return null;
		}

		return $this->matchEntries($entries, $names, $values, $method);
	}

	/**
	 * パスを正規化する（テスト・CLI 用）。basePath は含めない。
	 */
	public static function normalizePath(string $path): string
	{
		$path = preg_replace('#/{2,}#', '/', $path) ?? '/';
		if ($path === '' || $path[0] !== '/') {
			$path = '/' . $path;
		}
		if (strlen($path) > 1) {
			$path = rtrim($path, '/');
			if ($path === '') {
				$path = '/';
			}
		}
		return $path;
	}
}
