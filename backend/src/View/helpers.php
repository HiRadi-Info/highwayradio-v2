<?php
declare(strict_types=1);

/**
 * テンプレート・コントローラ共通のヘルパー関数。
 * bootstrap.php から require_once される（Composer の files autoload は使わない）。
 */

use App\App;
use App\Asset\AssetManager;
use App\Config;

if (!function_exists('e')) {
	/**
	 * HTML エスケープ。
	 */
	function e(mixed $value): string
	{
		return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if (!function_exists('config')) {
	function config(string $key, mixed $default = null): mixed
	{
		return Config::get($key, $default);
	}
}

if (!function_exists('asset')) {
	/**
	 * Vite の論理アセット名（app.js / style.css / dark.css / docs.css）を URL にする。
	 */
	function asset(string $entry): string
	{
		return AssetManager::url($entry);
	}
}

if (!function_exists('url')) {
	/**
	 * 名前付きルートから URL を生成する。
	 *
	 * @param array<string,scalar|null> $params
	 */
	function url(string $name, array $params = []): string
	{
		$router = App::routerOrNull();
		if ($router === null) {
			throw new \RuntimeException('Router が初期化されていません: url(' . $name . ')');
		}
		return $router->url($name, $params);
	}
}

if (!function_exists('static_url')) {
	/**
	 * public 配下の静的ファイル URL（BASE 込み）。
	 */
	function static_url(string $path): string
	{
		return App::basePath() . '/' . ltrim(str_replace('\\', '/', $path), '/');
	}
}

if (!function_exists('public_path')) {
	/**
	 * public（docroot）配下の実パス。公開アセットの読み取りに使う。
	 */
	function public_path(string $relative = ''): string
	{
		$base = rtrim(str_replace('\\', '/', (string) Config::get('paths.public', '')), '/');
		$relative = ltrim(str_replace('\\', '/', $relative), '/');
		return $relative === '' ? $base : $base . '/' . $relative;
	}
}

if (!function_exists('img_url')) {
	function img_url(string $name): string
	{
		return static_url('data/img/' . ltrim(str_replace('\\', '/', $name), '/'));
	}
}

if (!function_exists('content_path')) {
	/**
	 * 非公開データ（DATA_DIR）配下の実パス。
	 * 公開アセット（画像など）は public_path() を使う。
	 */
	function content_path(string $relative = ''): string
	{
		$base = rtrim(str_replace('\\', '/', (string) Config::get('paths.data_dir', '')), '/');
		$relative = ltrim(str_replace('\\', '/', $relative), '/');
		return $relative === '' ? $base : $base . '/' . $relative;
	}
}

if (!function_exists('img_cdn_url')) {
	function img_cdn_url(string $id, string $file): string
	{
		$base = rtrim((string) Config::get('img_cdn', ''), '/');
		return $base . '/' . rawurlencode($id) . '/' . rawurlencode($file);
	}
}

if (!function_exists('ti_icon')) {
	/**
	 * Tabler Icons（インライン SVG スプライト）の <svg> を返す。
	 *
	 * @param string $name Tabler のアイコン名（例: radio / brand-discord）
	 * @param string $class 追加クラス（例: spin）
	 */
	function ti_icon(string $name, string $class = ''): string
	{
		$name = (string) preg_replace('/[^a-z0-9-]/', '', strtolower(trim($name)));
		if ($name === '') {
			return '';
		}
		$classes = 'ti ti-' . $name;
		$extra = (string) preg_replace('/\s+/', ' ', trim($class));
		if ($extra !== '') {
			$classes .= ' ' . $extra;
		}
		return '<svg class="' . e($classes) . '" aria-hidden="true" focusable="false"><use href="#ti-' . $name . '"></use></svg>';
	}
}

if (!function_exists('partial')) {
	/**
	 * レイアウト無しの部分テンプレートを文字列で返す（テンプレート用）。
	 *
	 * @param array<string,mixed> $data
	 */
	function partial(string $template, array $data = []): string
	{
		return \App\View\View::partial($template, $data);
	}
}

if (!function_exists('current_path')) {
	function current_path(): string
	{
		return App::requestOrNull()?->path() ?? '/';
	}
}

if (!function_exists('nav_active')) {
	/**
	 * ナビゲーションの active クラス判定。
	 */
	function nav_active(string $path): string
	{
		$current = current_path();
		if ($path === '/') {
			return $current === '/' ? 'active' : '';
		}
		$prefix = rtrim($path, '/');
		return ($current === $prefix || str_starts_with($current, $prefix . '/')) ? 'active' : '';
	}
}

if (!function_exists('raw_html')) {
	/**
	 * 信頼済み HTML をそのまま出力する（コントローラ側でサニタイズ済みのものだけ）。
	 */
	function raw_html(string $html): string
	{
		return $html;
	}
}
