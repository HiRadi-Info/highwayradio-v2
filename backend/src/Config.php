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
				return $default;
			}
			$value = $value[$segment];
		}

		return $value;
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
