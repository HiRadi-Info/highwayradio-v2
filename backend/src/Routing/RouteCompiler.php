<?php
declare(strict_types=1);

namespace App\Routing;

/**
 * コントローラの #[Route] 属性を走査し、実行時ディスパッチ用の配列へコンパイルする。
 *
 * 生成物:
 *   static: [ path => [ handler, ... ] ]          完全一致の静的ルート
 *   index:  ['static' => [path => [method => handler index]],
 *            'dynamic' => ['by_first' => [segment => candidate[]], 'wildcard' => candidate[]]]
 *   trie:   ['h' => handler[]|null, 'm' => [method => handler index]|null,
 *            's' => [...], 'p' => ['name'=>string,'n'=>node]|null]
 *   named:  [ name => ['path' => string] ]          URL 生成用
 *   sources:[ absolutePath => mtime ]              開発時の再コンパイル判定用
 *
 * handler:
 *   ['class' => FQCN, 'method' => methodName, 'name' => ?string,
 *    'methods' => list<string>, 'requirements' => array<string,string>]
 */
final class RouteCompiler
{
	/**
	 * コンパイル形式のバージョン。構造を変えたら上げる（キャッシュは自動で作り直される）。
	 */
	public const VERSION = 2;

	/**
	 * @param array<string,string> $prefixToDir 名前空間プレフィックス => ディレクトリ
	 * @return array<string,mixed>
	 */
	public static function compile(array $prefixToDir): array
	{
		$entries = [];
		$named = [];
		$sources = [];
		$paths = [];

		foreach ($prefixToDir as $prefix => $dir) {
			$dir = rtrim(str_replace('\\', '/', $dir), '/');
			if (!is_dir($dir)) {
				continue;
			}

			$classPrefix = trim($prefix, '\\');

			foreach (self::phpFiles($dir) as $file) {
				// 走査した全ファイルを記録する（trait / 抽象クラス / クラス名不一致も含める）。
				// RouteCache::collectSources() と件数を一致させ、開発時の isStale 判定を正しくする。
				$sources[$file] = (int) filemtime($file);

				$relative = str_replace('\\', '/', substr($file, strlen($dir) + 1));
				$class = ($classPrefix !== '' ? $classPrefix . '\\' : '') . str_replace('/', '\\', substr($relative, 0, -4));

				if (!class_exists($class)) {
					// autoload できないファイル（クラス名とファイル名の不一致など）は対象外
					continue;
				}

				$reflection = new \ReflectionClass($class);
				if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
					continue;
				}

				foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
					if ($method->isStatic() || $method->isAbstract()) {
						continue;
					}
					foreach ($method->getAttributes(Route::class) as $attribute) {
						/** @var Route $route */
						$route = $attribute->newInstance();
						$entries[] = self::buildEntry($class, $method->getName(), $route);
					}
				}
			}
		}

		$static = [];
		$staticIndex = [];
		$trie = self::newNode();

		foreach ($entries as $item) {
			/** @var array<string,mixed> $entry */
			$entry = $item['entry'];
			/** @var string $path */
			$path = $item['path'];

			$paths[] = [
				'path' => $path,
				'name' => $entry['name'],
				'methods' => $entry['methods'],
			];

			if (str_contains($path, '{')) {
				self::insertIntoTrie($trie, self::segments($path), $entry, $path);
			} else {
				$entryIndex = isset($static[$path]) ? count($static[$path]) : 0;
				foreach ($entry['methods'] as $method) {
					$staticIndex[$path][$method] = $entryIndex;
				}
				$static[$path][] = $entry;
			}

			$name = $entry['name'];
			if (is_string($name) && $name !== '') {
				if (isset($named[$name])) {
					throw new \LogicException('ルート名が重複しています: ' . $name . ' (' . $path . ')');
				}
				$named[$name] = ['path' => $path];
			}
		}

		// 静的ルートのメソッド重複チェック
		foreach ($static as $path => $list) {
			self::assertNoMethodConflict($list, (string) $path);
		}

		return [
			'version' => self::VERSION,
			'compiled_at' => time(),
			'sources' => $sources,
			'paths' => $paths,
			'static' => $static,
			'index' => [
				'static' => $staticIndex,
				'dynamic' => self::buildDynamicIndex($trie),
			],
			'trie' => $trie,
			'named' => $named,
		];
	}

	/**
	 * @param array<string,mixed> $trie
	 * @return array{by_first:array<string,list<array<string,mixed>>>,wildcard:list<array<string,mixed>>}
	 */
	private static function buildDynamicIndex(array $trie): array
	{
		$byFirst = [];
		$wildcard = [];
		self::walkDynamicTrie($trie, [], [], '', null, null, $byFirst, $wildcard);
		return ['by_first' => $byFirst, 'wildcard' => $wildcard];
	}

	/**
	 * @param array<string,mixed>       $node
	 * @param list<string>              $parts
	 * @param list<string>              $names
	 * @param list<array<string,mixed>> $byFirst
	 * @param list<array<string,mixed>> $wildcard
	 */
	private static function walkDynamicTrie(
		array $node,
		array $parts,
		array $names,
		?string $literalPrefix,
		?string $firstSegment,
		?string $simplePrefix,
		array &$byFirst,
		array &$wildcard,
	): void {
		if (($node['h'] ?? null) !== null) {
			$candidate = $simplePrefix !== null
				? ['type' => 'prefix', 'value' => $simplePrefix, 'names' => $names]
				: ['type' => 'regex', 'value' => '#\A/' . implode('/', $parts) . '\z#', 'names' => $names];
			$candidate['handlers'] = $node['h'];
			$candidate['methods'] = $node['m'];
			if ($firstSegment === null) {
				$wildcard[] = $candidate;
			} else {
				$byFirst[$firstSegment][] = $candidate;
			}
		}

		foreach (($node['s'] ?? []) as $segment => $child) {
			$part = preg_quote((string) $segment, '#');
			self::walkDynamicTrie(
				$child,
				[...$parts, $part],
				$names,
				$literalPrefix === null ? null : $literalPrefix . '/' . $segment,
				$firstSegment ?? (string) $segment,
				null,
				$byFirst,
				$wildcard,
			);
		}

		$param = $node['p'] ?? null;
		if (is_array($param)) {
			$name = (string) $param['name'];
			self::walkDynamicTrie(
				$param['n'],
				[...$parts, '([^/]+)'],
				[...$names, $name],
				null,
				$firstSegment,
				$literalPrefix === null ? null : $literalPrefix . '/',
				$byFirst,
				$wildcard,
			);
		}
	}

	/**
	 * @return list<string>
	 */
	private static function phpFiles(string $dir): array
	{
		$files = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
		);
		foreach ($iterator as $file) {
			if (!$file instanceof \SplFileInfo || !$file->isFile()) {
				continue;
			}
			if (strtolower($file->getExtension()) !== 'php') {
				continue;
			}
			$files[] = str_replace('\\', '/', $file->getPathname());
		}
		sort($files);
		return $files;
	}

	/**
	 * @return array{h: array<int,array<string,mixed>>|null, s: array<string,array<string,mixed>>, p: array{name:string,n:array<string,mixed>}|null}
	 */
	private static function newNode(): array
	{
		return ['h' => null, 's' => [], 'p' => null];
	}

	/**
	 * @return list<string>
	 */
	private static function segments(string $path): array
	{
		return $path === '/' ? [] : explode('/', ltrim($path, '/'));
	}

	/**
	 * @return array{path:string,entry:array<string,mixed>}
	 */
	private static function buildEntry(string $class, string $methodName, Route $route): array
	{
		$path = self::normalizeRoutePath($route->path);

		$methods = [];
		foreach ($route->methods as $method) {
			$method = strtoupper(trim((string) $method));
			if ($method === '') {
				continue;
			}
			if (!preg_match('/^[A-Z]+$/', $method)) {
				throw new \LogicException('不正な HTTP メソッドです: ' . $method . ' (' . $class . '::' . $methodName . ')');
			}
			$methods[] = $method;
		}
		if ($methods === []) {
			$methods = ['GET'];
		}

		$requirements = [];
		foreach ($route->requirements as $name => $pattern) {
			if (!is_string($pattern) || $pattern === '') {
				continue;
			}
			if (str_contains($pattern, '#')) {
				throw new \LogicException('requirements の正規表現に # は使えません: ' . (string) $name);
			}
			$requirements[(string) $name] = $pattern;
		}

		return [
			'path' => $path,
			'entry' => [
				'class' => $class,
				'method' => $methodName,
				'name' => ($route->name !== null && $route->name !== '') ? $route->name : null,
				'methods' => array_values(array_unique($methods)),
				'requirements' => $requirements,
			],
		];
	}

	private static function normalizeRoutePath(string $path): string
	{
		if ($path === '' || $path[0] !== '/') {
			throw new \LogicException('ルートパスは / で始まる必要があります: ' . $path);
		}

		$path = preg_replace('#/{2,}#', '/', $path) ?? $path;
		if (strlen($path) > 1) {
			$path = rtrim($path, '/');
			if ($path === '') {
				$path = '/';
			}
		}

		$seen = [];
		foreach (self::segments($path) as $segment) {
			if (!str_contains($segment, '{') && !str_contains($segment, '}')) {
				continue;
			}
			if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $match) !== 1) {
				throw new \LogicException('パラメータは1セグメント全体に書いてください: ' . $path . ' (segment: ' . $segment . ')');
			}
			$name = $match[1];
			if (isset($seen[$name])) {
				throw new \LogicException('同一ルート内でパラメータ名が重複しています: ' . $path . ' (' . $name . ')');
			}
			$seen[$name] = true;
		}

		return $path;
	}

	/**
	 * @param array<string,mixed> $trie
	 * @param list<string>        $segments
	 * @param array<string,mixed> $entry
	 */
	private static function insertIntoTrie(array &$trie, array $segments, array $entry, string $path): void
	{
		$node = &$trie;

		foreach ($segments as $segment) {
			if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $match) === 1) {
				$name = $match[1];
				if ($node['p'] === null) {
					$node['p'] = ['name' => $name, 'n' => self::newNode()];
				} elseif ($node['p']['name'] !== $name) {
					throw new \LogicException(
						'ルート競合: ' . $path . ' のパラメータ名 ' . $name
						. ' が既存ルートの ' . $node['p']['name'] . ' と衝突しています'
					);
				}
				$node = &$node['p']['n'];
			} else {
				if (!isset($node['s'][$segment])) {
					$node['s'][$segment] = self::newNode();
				}
				$node = &$node['s'][$segment];
			}
		}

		if ($node['h'] === null) {
			$node['h'] = [];
			$node['m'] = [];
		}
		foreach ($node['h'] as $existing) {
			$conflict = array_intersect($existing['methods'], $entry['methods']);
			if ($conflict !== []) {
				throw new \LogicException(
					'ルートが重複しています: ' . $path . ' (methods: ' . implode(',', $conflict) . ')'
				);
			}
		}
		$entryIndex = count($node['h']);
		foreach ($entry['methods'] as $method) {
			$node['m'][$method] = $entryIndex;
		}
		$node['h'][] = $entry;
		unset($node);
	}

	/**
	 * @param list<array<string,mixed>> $entries
	 */
	private static function assertNoMethodConflict(array $entries, string $path): void
	{
		$seen = [];
		foreach ($entries as $entry) {
			foreach ($entry['methods'] as $method) {
				if (isset($seen[$method])) {
					throw new \LogicException('ルートが重複しています: ' . $path . ' (method: ' . $method . ')');
				}
				$seen[$method] = true;
			}
		}
	}
}
