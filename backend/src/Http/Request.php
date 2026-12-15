<?php
declare(strict_types=1);

namespace App\Http;

/**
 * 1リクエスト分の入力。グローバル変数からの生成と、basePath 正規化を担う。
 */
final class Request
{
	private ?string $normalizedPath = null;

	/**
	 * @param array<string,mixed> $query
	 * @param array<string,string> $headers
	 * @param array<string,string> $cookies
	 * @param array<string,mixed> $server
	 */
	private function __construct(
		private readonly string $method,
		private readonly string $rawPath,
		private readonly array $query,
		private readonly array $headers,
		private readonly array $cookies,
		private readonly array $server,
		private readonly string $basePath = '',
	) {
	}

	public static function fromGlobals(): self
	{
		$headers = [];
		foreach ($_SERVER as $key => $value) {
			if (!is_string($key) || !str_starts_with($key, 'HTTP_')) {
				continue;
			}
			$name = strtolower(str_replace('_', '-', substr($key, 5)));
			$headers[$name] = (string) $value;
		}
		if (isset($_SERVER['CONTENT_TYPE'])) {
			$headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
		}
		if (isset($_SERVER['CONTENT_LENGTH'])) {
			$headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
		}

		$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
		$rawPath = parse_url($requestUri, PHP_URL_PATH);
		if (!is_string($rawPath) || $rawPath === '') {
			$rawPath = '/';
		}

		/** @var array<string,mixed> $query */
		$query = $_GET;
		/** @var array<string,string> $cookies */
		$cookies = $_COOKIE;

		return new self(
			strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
			$rawPath,
			$query,
			$headers,
			$cookies,
			$_SERVER,
		);
	}

	/**
	 * CLI / テスト用の最小リクエスト。
	 *
	 * @param array<string,mixed> $query
	 */
	public static function create(string $method, string $path, array $query = []): self
	{
		return new self(strtoupper($method), $path, $query, [], [], []);
	}

	public function withBasePath(string $basePath): self
	{
		$basePath = rtrim($basePath, '/');
		if ($basePath === '' || $basePath === '/') {
			$basePath = '';
		}
		return new self($this->method, $this->rawPath, $this->query, $this->headers, $this->cookies, $this->server, $basePath);
	}

	public function method(): string
	{
		return $this->method;
	}

	public function isGet(): bool
	{
		return $this->method === 'GET' || $this->method === 'HEAD';
	}

	public function isHead(): bool
	{
		return $this->method === 'HEAD';
	}

	public function rawPath(): string
	{
		return $this->rawPath;
	}

	/**
	 * basePath を除去し、末尾スラッシュを落とした正規化パス。
	 * 例: /sub/map/ -> /map 、/sub -> / 、/map -> /map
	 */
	public function path(): string
	{
		if ($this->normalizedPath !== null) {
			return $this->normalizedPath;
		}
		$path = $this->rawPath;
		if ($this->basePath !== '' && ($path === $this->basePath || str_starts_with($path, $this->basePath . '/'))) {
			$path = substr($path, strlen($this->basePath));
		}
		if ($path === '' || $path[0] !== '/') {
			$path = '/' . $path;
		}
		if (str_contains($path, '//')) {
			$path = preg_replace('#/{2,}#', '/', $path) ?? '/';
		}
		if (strlen($path) > 1) {
			$path = rtrim($path, '/');
			if ($path === '') {
				$path = '/';
			}
		}
		return $this->normalizedPath = $path;
	}

	public function basePath(): string
	{
		return $this->basePath;
	}

	public function query(string $key, mixed $default = null): mixed
	{
		return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function queryAll(): array
	{
		return $this->query;
	}

	public function queryString(string $key, string $default = ''): string
	{
		$value = $this->query($key, $default);
		return is_string($value) ? $value : (is_scalar($value) ? (string) $value : $default);
	}

	public function queryInt(string $key, int $default = 0): int
	{
		$value = $this->query($key, null);
		if ($value === null || $value === '') {
			return $default;
		}
		return (int) $value;
	}

	public function header(string $name): ?string
	{
		return $this->headers[strtolower($name)] ?? null;
	}

	public function cookie(string $key, ?string $default = null): ?string
	{
		return $this->cookies[$key] ?? $default;
	}

	public function isTurboFrame(): bool
	{
		return $this->header('turbo-frame') !== null;
	}

	public function server(string $key, mixed $default = null): mixed
	{
		return $this->server[$key] ?? $default;
	}

	public function ip(): string
	{
		return (string) ($this->server['REMOTE_ADDR'] ?? '');
	}
}
