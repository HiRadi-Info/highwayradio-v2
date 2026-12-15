<?php
declare(strict_types=1);

namespace App\Routing;

use App\Http\Request;
use App\Http\Response;

/**
 * コンパイル済みルート表を使うディスパッチャ。
 *
 * - 静的ルート: パス→メソッドのコンパイル済み完全一致索引（O(1)）
 * - 動的ルート: 先頭セグメント別の prefix/regex 候補（互換用に Trie フォールバック）
 * - 実行時の class_exists 総当たり・ファイル走査・URL→クラス名変換は行わない。
 */
final class Router
{
	/** @var array<string,mixed> */
	private readonly array $routes;

	private readonly string $basePath;

	/** @var list<string> */
	private array $allowedMethods = [];

	/** @var array<string,array<string,int>>|null */
	private readonly ?array $staticIndex;

	/** @var array{by_first:array<string,list<array<string,mixed>>>,wildcard:list<array<string,mixed>>}|null */
	private readonly ?array $dynamicIndex;

	/** @var array<string,list<string>> */
	private array $urlTemplates = [];

	/**
	 * @param array<string,mixed> $routes RouteCompiler::compile() の戻り値
	 */
	public function __construct(array $routes, string $basePath = '')
	{
		$this->routes = $routes + ['static' => [], 'trie' => ['h' => null, 's' => [], 'p' => null], 'named' => []];
		$this->basePath = rtrim($basePath, '/');
		$index = $this->routes['index']['static'] ?? null;
		$this->staticIndex = is_array($index) ? $index : null;
		$dynamicIndex = $this->routes['index']['dynamic'] ?? null;
		$this->dynamicIndex = is_array($dynamicIndex) ? $dynamicIndex : null;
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

		if ($match['params'] === []) {
			$response = $controller->{$methodName}($request);
		} else {
			$response = $controller->{$methodName}($request, ...array_values($match['params']));
		}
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
		if ($method !== 'GET') {
			$method = strtoupper($method);
			if ($method === 'HEAD') {
				$method = 'GET';
			}
		}

		if ($path === '') {
			$path = '/';
		} elseif ($path !== '/' && str_ends_with($path, '/')) {
			$path = rtrim($path, '/');
			if ($path === '') {
				$path = '/';
			}
		}

		if ($this->staticIndex !== null) {
			$methodIndexes = $this->staticIndex[$path] ?? null;
			if ($methodIndexes !== null) {
				$entryIndex = $methodIndexes[$method] ?? null;
				if ($entryIndex !== null) {
					return ['handler' => $this->routes['static'][$path][$entryIndex], 'params' => []];
				}
				$this->allowedMethods = array_keys($methodIndexes);
			} else {
				$this->allowedMethods = [];
			}
		} else {
			$this->allowedMethods = [];
			$staticRoutes = $this->routes['static'];
			if (isset($staticRoutes[$path]) && is_array($staticRoutes[$path])) {
				$result = $this->matchEntries($staticRoutes[$path], [], [], $method);
				if ($result !== null) {
					return $result;
				}
			}
		}

		if ($path !== '/') {
			$slash = strpos($path, '/', 1);
			$first = $slash === false ? substr($path, 1) : substr($path, 1, $slash - 1);
			if ($this->dynamicIndex !== null) {
				$dynamicIndex = $this->dynamicIndex;
				$candidates = $dynamicIndex['by_first'][$first] ?? null;
				$stop = false;
				if ($candidates !== null) {
					$result = $this->matchDynamicCandidates($candidates, $path, $method);
					if (is_array($result)) {
						return $result;
					}
					$stop = $result === false;
				}
				if (!$stop && $dynamicIndex['wildcard'] !== []) {
					$result = $this->matchDynamicCandidates($dynamicIndex['wildcard'], $path, $method);
					if (is_array($result)) {
						return $result;
					}
				}
			} else {
				$trie = $this->routes['trie'];
				if (isset($trie['s'][$first]) || ($trie['p'] ?? null) !== null) {
					$segments = $slash === false ? [$first] : explode('/', substr($path, 1));
					$result = $this->matchTrie($segments, $method);
					if ($result !== null) {
						return $result;
					}
				}
			}
		}

		if ($this->allowedMethods !== []) {
			throw new MethodNotAllowedException($this->allowedMethods);
		}

		return null;
	}

	/**
	 * @param list<array<string,mixed>> $candidates
	 * @return array{handler:array<string,mixed>,params:array<string,string>}|false|null
	 */
	private function matchDynamicCandidates(array $candidates, string $path, string $method): array|false|null
	{
		foreach ($candidates as $candidate) {
			$params = null;
			if ($candidate['type'] === 'prefix') {
				$prefix = $candidate['value'];
				if (!str_starts_with($path, $prefix)) {
					continue;
				}
				$value = substr($path, strlen($prefix));
				if ($value === '' || str_contains($value, '/')) {
					continue;
				}
				$params = [$candidate['names'][0] => rawurldecode($value)];
			} elseif (preg_match($candidate['value'], $path, $matches) === 1) {
				$params = [];
				foreach ($candidate['names'] as $index => $name) {
					$params[$name] = rawurldecode($matches[$index + 1]);
				}
			}
			if ($params === null) {
				continue;
			}

			$methods = $candidate['methods'];
			$entryIndex = $methods[$method] ?? null;
			if ($entryIndex === null) {
				foreach ($methods as $allowed => $_) {
					$this->allowedMethods[] = (string) $allowed;
				}
				return false;
			}

			$entries = $candidate['handlers'];
			$entry = $entries[$entryIndex];
			$requirements = $entry['requirements'];
			if ($requirements !== []) {
				foreach ($params as $name => $value) {
					$pattern = $requirements[$name] ?? null;
					if (is_string($pattern) && $pattern !== '' && preg_match('#\A(?:' . $pattern . ')\z#u', $value) !== 1) {
						return $this->matchEntries($entries, array_keys($params), array_values($params), $method) ?? false;
					}
				}
			}

			return ['handler' => $entry, 'params' => $params];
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

		$path = (string) $route['path'];
		if (!str_contains($path, '{')) {
			$url = $this->basePath . $path;
			if ($params !== []) {
				$url .= '?' . http_build_query($params);
			}
			return $url;
		}

		$template = $this->urlTemplates[$name] ??= preg_split('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $path, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$path];
		$url = $this->basePath;
		$used = [];
		foreach ($template as $index => $piece) {
			if (($index & 1) === 0) {
				$url .= $piece;
				continue;
			}
			if (!array_key_exists($piece, $params)) {
				throw new \InvalidArgumentException('ルートパラメータが不足しています: ' . $piece);
			}
			$used[$piece] = true;
			$value = $params[$piece];
			$url .= rawurlencode($value === null ? '' : (string) $value);
		}
		$query = array_diff_key($params, $used);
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
		$params = [];

		foreach ($segments as $segment) {
			if (isset($node['s'][$segment])) {
				$node = $node['s'][$segment];
				continue;
			}
			$param = $node['p'] ?? null;
			if (is_array($param)) {
				$params[(string) $param['name']] = rawurldecode($segment);
				$node = $param['n'];
				continue;
			}
			return null;
		}

		$entries = $node['h'] ?? null;
		if (!is_array($entries) || $entries === []) {
			return null;
		}

		$methodIndexes = $node['m'] ?? null;
		if (!is_array($methodIndexes)) {
			return $this->matchEntries($entries, array_keys($params), array_values($params), $method);
		}
		$entryIndex = $methodIndexes[$method] ?? null;
		if ($entryIndex === null) {
			foreach ($methodIndexes as $allowed => $_) {
				$this->allowedMethods[] = (string) $allowed;
			}
			return null;
		}

		$entry = $entries[$entryIndex];
		$requirements = $entry['requirements'];
		if ($requirements !== []) {
			foreach ($params as $name => $value) {
				$pattern = $requirements[$name] ?? null;
				if (is_string($pattern) && $pattern !== '' && preg_match('#\A(?:' . $pattern . ')\z#u', $value) !== 1) {
					return $this->matchEntries($entries, array_keys($params), array_values($params), $method);
				}
			}
		}

		return ['handler' => $entry, 'params' => $params];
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
