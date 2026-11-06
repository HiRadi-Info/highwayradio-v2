<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use Parsedown;

/**
 * 資料（/docs）の Markdown 描画・画像解決・カード用抜粋。
 * V1 src/docs.php の docsRender() 系を移植する。
 */
final class DocsRenderer
{
	public static function imageUrl(string $docId, string $name): string
	{
		return img_cdn_url($docId, $name);
	}

	/**
	 * Markdown を HTML 化してサニタイズする。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function render(string $markdown, array $doc): string
	{
		$markdown = str_replace(
			['{base}', '{radio_year}'],
			[App::basePath(), Dates::since('1983-12-01', '%y年%mヶ月%d日')],
			$markdown,
		);

		$parsedown = new Parsedown();
		$parsedown->setBreaksEnabled(true);

		return DocsSanitizer::sanitize($parsedown->text($markdown), (string) ($doc['id'] ?? ''));
	}

	/**
	 * 画像 URL を解決する（サイト内静的画像・許可ホスト・資料の画像ディレクトリ）。
	 */
	public static function resolveImageSrc(string $src, string $docId): ?string
	{
		$src = trim($src);
		if ($src === '') {
			return null;
		}
		if (str_starts_with($src, '//')) {
			return null;
		}
		if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $src) === 1) {
			if (preg_match('~^https?://~i', $src) !== 1) {
				return null;
			}
			$host = strtolower((string) parse_url($src, PHP_URL_HOST));
			if (!in_array($host, ['img.highwayradio.f5.si', 'highwayradio.cloudfree.jp'], true)) {
				return null;
			}
			return $src;
		}
		if (str_starts_with($src, '/')) {
			return str_contains($src, '..') ? null : App::basePath() . $src;
		}
		if (preg_match('~^[A-Za-z0-9._-]+$~', $src) !== 1) {
			return null;
		}
		return self::imageUrl($docId, $src);
	}

	/**
	 * 本文中の最初の画像（サムネイル未設定時の代用）。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function firstImage(array $doc): ?string
	{
		if (preg_match_all('~!\[[^\]]*\]\(([^)\s]+)\)~u', (string) ($doc['markdown'] ?? ''), $matches)) {
			foreach ($matches[1] as $src) {
				$resolved = self::resolveImageSrc(trim($src), (string) ($doc['id'] ?? ''));
				if ($resolved !== null) {
					return $resolved;
				}
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $doc
	 */
	public static function thumbnailUrl(array $doc): ?string
	{
		$thumbnail = (string) ($doc['thumbnail'] ?? '');
		if ($thumbnail !== '') {
			return self::imageUrl((string) ($doc['id'] ?? ''), $thumbnail);
		}
		return self::firstImage($doc);
	}

	/**
	 * カード用の抜粋（Markdown 記法をざっくり落とす）。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function excerpt(array $doc, int $length = 140): string
	{
		$text = (string) ($doc['markdown'] ?? '');
		$text = preg_replace('~!\[[^\]]*\]\([^)]*\)~u', '', $text) ?? '';
		$text = preg_replace('~\[([^\]]*)\]\([^)]*\)~u', '$1', $text) ?? '';
		$text = preg_replace('~^#{1,6}[ ]*~mu', '', $text) ?? '';
		$text = preg_replace('~[\x60*_>#-]~u', '', $text) ?? '';
		$text = preg_replace('~[ \x{3000}]+~u', ' ', $text) ?? '';
		$text = trim($text);
		return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '…' : $text;
	}
}
