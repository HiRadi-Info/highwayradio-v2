<?php
declare(strict_types=1);

namespace App\Asset;

/**
 * Vite の manifest から論理名（app.js / style.css 等）を実ファイル URL に解決する。
 * 未ビルド時は /assets/<name> にフォールバックして、レイアウトが壊れないようにする。
 */
final class AssetManager
{
	/** @var array<string,mixed>|null */
	private static ?array $manifest = null;

	private static string $manifestPath = '';
	/** @var array<string,string> */
	private static array $aliases = [];
	private static string $basePath = '';

	/**
	 * @param array<string,string> $aliases
	 */
	public static function init(string $manifestPath, array $aliases, string $basePath): void
	{
		self::$manifestPath = $manifestPath;
		self::$aliases = $aliases;
		self::$basePath = rtrim($basePath, '/');
		self::$manifest = null;
	}

	public static function url(string $entry): string
	{
		$key = self::$aliases[$entry] ?? $entry;
		$manifest = self::manifest();

		if (isset($manifest[$key]) && is_array($manifest[$key]) && isset($manifest[$key]['file'])) {
			return self::$basePath . '/assets/' . ltrim((string) $manifest[$key]['file'], '/');
		}

		// フォールバック（Vite 未ビルド時）。style.css 等はそのままの名前で探す。
		if (str_ends_with($entry, '.css')) {
			return self::$basePath . '/assets/' . basename($entry);
		}
		if (str_ends_with($entry, '.js')) {
			return self::$basePath . '/assets/' . basename($entry);
		}
		return self::$basePath . '/assets/' . ltrim($entry, '/');
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function manifest(): array
	{
		if (self::$manifest !== null) {
			return self::$manifest;
		}
		self::$manifest = [];
		if (self::$manifestPath !== '' && is_file(self::$manifestPath)) {
			$data = json_decode((string) file_get_contents(self::$manifestPath), true);
			if (is_array($data)) {
				self::$manifest = $data;
			}
		}
		return self::$manifest;
	}
}
