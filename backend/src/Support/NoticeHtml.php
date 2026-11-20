<?php
declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * お知らせ本文の HTML サニタイザ（DOMDocument の許可リスト方式）。
 *
 * お知らせ管理（/account/notice/admin/add|edit）で TinyMCE から入力された HTML を
 * 安全な HTML に変換して DB へ保存し、表示側では旧プレーンテキストとの互換を保って
 * 表示用 HTML（信頼済み）を返す。
 *
 * 許可タグは NoticeHtml::ALLOWED_TAGS のみ。属性は a の href/title/target/rel 以外を
 * すべて除去する。script/style/iframe 等は中身ごと除去する。
 */
final class NoticeHtml
{
	/** @var array<string,bool> 許可するタグ（それ以外は中身だけ残す） */
	private const ALLOWED_TAGS = [
		'p' => true,
		'br' => true,
		'strong' => true,
		'b' => true,
		'em' => true,
		'i' => true,
		'u' => true,
		's' => true,
		'del' => true,
		'ins' => true,
		'ul' => true,
		'ol' => true,
		'li' => true,
		'a' => true,
		'blockquote' => true,
		'code' => true,
		'pre' => true,
		'hr' => true,
		'h2' => true,
		'h3' => true,
		'h4' => true,
		'table' => true,
		'thead' => true,
		'tbody' => true,
		'tr' => true,
		'th' => true,
		'td' => true,
		'span' => true,
	];

	/**
	 * 中身ごと除去するタグ（危険な要素・生テキスト要素・外部リソース要素）。
	 *
	 * @var list<string>
	 */
	private const DROP_TAGS = [
		'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'param',
		'form', 'input', 'button', 'select', 'option', 'textarea', 'link', 'meta', 'base',
		'svg', 'math', 'template', 'noscript', 'title', 'head', 'html', 'body',
		'video', 'audio', 'source', 'track', 'canvas', 'img', 'picture', 'map', 'area',
	];

	/**
	 * 許可リスト方式で HTML をサニタイズする。
	 */
	public static function sanitize(string $html): string
	{
		if (trim($html) === '') {
			return '';
		}

		$prev = libxml_use_internal_errors(true);
		$document = new DOMDocument();
		$document->loadHTML(
			'<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
			. '<body><div id="__notice_root">' . $html . '</div></body></html>',
			LIBXML_NONET,
		);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);

		$root = null;
		foreach ($document->getElementsByTagName('div') as $div) {
			if ($div->getAttribute('id') === '__notice_root') {
				$root = $div;
				break;
			}
		}
		if ($root === null) {
			return '';
		}

		self::sanitizeNode($root);

		$out = '';
		foreach ($root->childNodes as $child) {
			$out .= $document->saveHTML($child);
		}
		return trim($out);
	}

	/**
	 * 表示用 HTML を返す。
	 *
	 * タグらしきもの（<英字 / <! / <?）を含まない旧プレーンテキストは nl2br(e()) で互換表示する。
	 * タグを含む場合はサニタイズした HTML を返す。
	 */
	public static function toHtml(string $content): string
	{
		if (trim($content) === '') {
			return '';
		}

		// タグを形成しうる '<' が無ければ旧プレーンテキストとして扱う
		if (preg_match('/<\/?[a-zA-Z!?]/', $content) !== 1) {
			// 保存時に sanitize() が付けた HTML エンティティを含む場合は、
			// 二重エスケープを避けるためそのまま表示する（エンティティはタグとして再解釈されない）。
			if (preg_match('/&(?:[a-zA-Z][a-zA-Z0-9]*|#[0-9]+|#x[0-9a-fA-F]+);/', $content) === 1) {
				return nl2br($content, false);
			}
			return nl2br(e($content), false);
		}

		return self::sanitize($content);
	}

	/**
	 * 許可リストに従ってノードを破壊的に整理する。
	 */
	private static function sanitizeNode(DOMNode $node): void
	{
		$children = [];
		foreach ($node->childNodes as $child) {
			$children[] = $child;
		}

		foreach ($children as $child) {
			if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
				// コメント・処理命令は除去
				$node->removeChild($child);
				continue;
			}
			if ($child->nodeType !== XML_ELEMENT_NODE) {
				// テキストは DOMDocument が保存時にエスケープする
				continue;
			}

			$tag = strtolower((string) $child->nodeName);
			if (in_array($tag, self::DROP_TAGS, true)) {
				// 危険な要素は中身ごと除去
				$node->removeChild($child);
				continue;
			}
			if (!isset(self::ALLOWED_TAGS[$tag])) {
				// 未許可だが危険でない要素はタグを外して中身だけ残す（div 等）
				self::sanitizeNode($child);
				while ($child->firstChild !== null) {
					$node->insertBefore($child->firstChild, $child);
				}
				$node->removeChild($child);
				continue;
			}

			self::sanitizeAttributes($child, $tag);
			self::sanitizeNode($child);
		}
	}

	/**
	 * 許可した属性だけを残す（a: href/title/rel/target。他タグは属性なし）。
	 */
	private static function sanitizeAttributes(DOMElement $element, string $tag): void
	{
		$original = [];
		foreach ($element->attributes as $attribute) {
			$original[strtolower((string) $attribute->name)] = (string) $attribute->value;
		}
		foreach (array_keys($original) as $name) {
			$element->removeAttribute($name);
		}

		if ($tag !== 'a') {
			return;
		}

		$href = self::safeHref($original['href'] ?? '');
		if ($href === null) {
			// 危険な href（javascript: 等）や空 href はリンクとして成立させない
			return;
		}

		$element->setAttribute('href', $href);
		$element->setAttribute('rel', 'noopener noreferrer');
		if (self::isExternalHref($href)) {
			$element->setAttribute('target', '_blank');
		}

		$title = trim($original['title'] ?? '');
		if ($title !== '') {
			$element->setAttribute('title', $title);
		}
	}

	/**
	 * href が http(s) / mailto / 相対 URL のときだけ返す（javascript: 等は null）。
	 */
	private static function safeHref(string $href): ?string
	{
		$href = trim($href);
		if ($href === '' || preg_match('/[\x00-\x1f\x7f]/', $href) === 1) {
			return null;
		}

		// 制御文字・空白を挟んだスキーム偽装（java\tscript: 等）を検出するため正規化して判定
		$probe = (string) preg_replace('/[\x00-\x20\x7f]+/', '', $href);
		if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $probe) === 1) {
			return preg_match('/^(?:https?:|mailto:)/i', $probe) === 1 ? $href : null;
		}

		// スキームなし = 相対 URL（//example.com は外部リンクとして扱う）
		return $href;
	}

	private static function isExternalHref(string $href): bool
	{
		return preg_match('~^(?:https?:)?(?:/{2}|\\\\{2})~i', $href) === 1;
	}
}
