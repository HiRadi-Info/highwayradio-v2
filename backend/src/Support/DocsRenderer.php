<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use Parsedown;

/**
 * 資料（/docs）の描画・画像解決・カード用抜粋。
 * V1 src/docs.php の docsRender() 系を移植する。
 *
 * 保存形式は markdown（従来）と html（TinyMCE WYSIWYG）の併用で、
 * html が空なら従来どおり markdown を描画して既存資料との互換を保つ。
 */
final class DocsRenderer
{
	public static function imageUrl(string $docId, string $name): string
	{
		return img_cdn_url($docId, $name);
	}

	/**
	 * 公開ページ用の本文 HTML を返す。
	 * html が非空なら {base}/{radio_year} を置換してサニタイズした HTML、
	 * 空なら従来どおり markdown を HTML 化してサニタイズしたもの。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function renderDoc(array $doc): string
	{
		$html = (string) ($doc['html'] ?? '');
		if (trim($html) !== '') {
			return DocsSanitizer::sanitize(
				self::replacePlaceholders($html),
				(string) ($doc['id'] ?? ''),
			);
		}
		return self::render((string) ($doc['markdown'] ?? ''), $doc);
	}

	/**
	 * エディタ初期値（TinyMCE に渡す HTML）を返す。
	 * html が非空ならサニタイズした html、空なら markdown を HTML 化したもの。
	 * どちらも {base}/{radio_year} は置換せず残す（保存後に renderDoc で置換する）。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function editorHtml(array $doc): string
	{
		$docId = (string) ($doc['id'] ?? '');
		$html = (string) ($doc['html'] ?? '');
		if (trim($html) !== '') {
			return DocsSanitizer::sanitize($html, $docId);
		}
		return self::markdownToHtml((string) ($doc['markdown'] ?? ''), $docId);
	}

	/**
	 * Markdown を HTML 化してサニタイズする（{base}/{radio_year} は置換しない）。
	 */
	public static function markdownToHtml(string $markdown, string $docId): string
	{
		$parsedown = new Parsedown();
		$parsedown->setBreaksEnabled(true);

		return DocsSanitizer::sanitize($parsedown->text($markdown), $docId);
	}

	/**
	 * Markdown を HTML 化してサニタイズする（従来 API。{base}/{radio_year} を置換する）。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function render(string $markdown, array $doc): string
	{
		return self::markdownToHtml(self::replacePlaceholders($markdown), (string) ($doc['id'] ?? ''));
	}

	/**
	 * 本文中のプレースホルダを実値へ置換する。
	 */
	private static function replacePlaceholders(string $text): string
	{
		return str_replace(
			['{base}', '{radio_year}'],
			[App::basePath(), Dates::since('1983-12-01', '%y年%mヶ月%d日')],
			$text,
		);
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
	 * html が非空なら最初の <img src> を使い、空なら従来の Markdown 画像を使う。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function firstImage(array $doc): ?string
	{
		$docId = (string) ($doc['id'] ?? '');
		$html = (string) ($doc['html'] ?? '');
		if (trim($html) !== '') {
			if (preg_match_all('~<img\\b[^>]*\\bsrc\\s*=\\s*("|\')(.*?)\\1~isu', $html, $matches) > 0) {
				foreach ($matches[2] as $src) {
					$decoded = html_entity_decode((string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
					$resolved = self::resolveImageSrc($decoded, $docId);
					if ($resolved !== null) {
						return $resolved;
					}
				}
			}
			return null;
		}

		if (preg_match_all('~!\[[^\]]*\]\(([^)\s]+)\)~u', (string) ($doc['markdown'] ?? ''), $matches)) {
			foreach ($matches[1] as $src) {
				$resolved = self::resolveImageSrc(trim($src), $docId);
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
	 * カード用の抜粋。
	 * html が非空ならタグを除去・実体参照をデコード・空白を正規化し、
	 * 空なら従来どおり Markdown 記法をざっくり落とす。
	 *
	 * @param array<string,mixed> $doc
	 */
	public static function excerpt(array $doc, int $length = 140): string
	{
		$html = (string) ($doc['html'] ?? '');
		if (trim($html) !== '') {
			$text = strip_tags($html);
			$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$text = preg_replace('~[\s\x{3000}]+~u', ' ', $text) ?? $text;
			$text = trim($text);
			return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '…' : $text;
		}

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
