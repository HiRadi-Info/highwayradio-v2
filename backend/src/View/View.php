<?php
declare(strict_types=1);

namespace App\View;

use App\Http\Response;

/**
 * 素の PHP テンプレートエンジン。
 * View::render() は layout/app.php でラップした Response を返す。
 */
final class View
{
	private static string $dir = '';
	private static string $layout = 'layout/app';
	/** @var array<string,mixed> */
	private static array $shared = [];

	public static function init(string $dir, string $layout = 'layout/app'): void
	{
		self::$dir = rtrim(str_replace('\\', '/', $dir), '/');
		self::$layout = $layout;
	}

	public static function layout(string $layout): void
	{
		self::$layout = $layout;
	}

	/**
	 * @param array<string,mixed> $vars
	 */
	public static function share(array $vars): void
	{
		self::$shared = array_merge(self::$shared, $vars);
	}

	public static function exists(string $template): bool
	{
		return is_file(self::path($template));
	}

	public static function path(string $template): string
	{
		$template = trim(str_replace('\\', '/', $template), '/');
		return self::$dir . '/' . $template . '.php';
	}

	/**
	 * レイアウト付きで描画する。
	 *
	 * @param array<string,mixed> $data
	 */
	public static function render(string $template, array $data = [], ?string $layout = null): Response
	{
		$data = array_merge(self::$shared, $data);
		$content = self::capture($template, $data);
		$data['content'] = $content;
		$html = self::capture($layout ?? self::$layout, $data);
		return Response::html($html);
	}

	/**
	 * レイアウト無しの部分テンプレート文字列を返す。
	 *
	 * @param array<string,mixed> $data
	 */
	public static function partial(string $template, array $data = []): string
	{
		return self::capture($template, array_merge(self::$shared, $data));
	}

	/**
	 * Turbo Frame 用: レイアウト無しの Response を返す。
	 *
	 * @param array<string,mixed> $data
	 */
	public static function renderPartial(string $template, array $data = [], int $status = 200): Response
	{
		return Response::html(self::partial($template, $data), $status);
	}

	/**
	 * @param array<string,mixed> $data
	 */
	private static function capture(string $template, array $data): string
	{
		$file = self::path($template);
		if (!is_file($file)) {
			throw new \RuntimeException('ビューテンプレートが見つかりません: ' . $template . ' (' . $file . ')');
		}

		extract($data, EXTR_SKIP);

		ob_start();
		try {
			include $file;
		} catch (\Throwable $e) {
			ob_end_clean();
			throw $e;
		}
		return (string) ob_get_clean();
	}
}
