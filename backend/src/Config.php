<?php
declare(strict_types=1);

namespace App;

/**
 * ドット記法でアクセスできる設定ストア。
 */
final class Config
{
	/** @var array<string,mixed> */
	private static array $items = [];

	/** @var array<string,mixed> */
	private static array $overrides = [];

	/**
	 * @param array<string,mixed> $items
	 */
	public static function load(array $items): void
	{
		self::$items = $items;
		self::$overrides = [];
	}

	public static function set(string $key, mixed $value): void
	{
		self::$overrides[$key] = $value;
	}

	public static function get(string $key, mixed $default = null): mixed
	{
		if (array_key_exists($key, self::$overrides)) {
			return self::$overrides[$key];
		}

		$value = self::$items;
		foreach (explode('.', $key) as $segment) {
			if (!is_array($value) || !array_key_exists($segment, $value)) {
				$value = null;
				break;
			}
			$value = $value[$segment];
		}

		// 子キーの上書き（例: legacy.turnstile_sitekey）を親配列にも反映する。
		// これが無いと Config::get('legacy') が .env の上書きを無視してしまう。
		$prefix = $key . '.';
		$nested = [];
		foreach (self::$overrides as $overrideKey => $overrideValue) {
			if (is_string($overrideKey) && str_starts_with($overrideKey, $prefix)) {
				$nested[substr($overrideKey, strlen($prefix))] = $overrideValue;
			}
		}
		if ($nested !== [] && ($value === null || is_array($value))) {
			$value = is_array($value) ? $value : [];
			foreach ($nested as $path => $overrideValue) {
				$segments = explode('.', (string) $path);
				$ref = &$value;
				foreach ($segments as $index => $segment) {
					$isLast = $index === count($segments) - 1;
					if ($isLast) {
						$ref[$segment] = $overrideValue;
						continue;
					}
					if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
						$ref[$segment] = [];
					}
					$ref = &$ref[$segment];
				}
				unset($ref);
			}
		}

		return $value ?? $default;
	}

	public static function isDebug(): bool
	{
		return (bool) self::get('app.debug', false);
	}

	public static function env(): string
	{
		$env = (string) self::get('app.env', 'production');
		return $env === 'develop' || $env === 'development' ? 'develop' : 'production';
	}

	public static function isDevelop(): bool
	{
		return self::env() === 'develop';
	}
}
