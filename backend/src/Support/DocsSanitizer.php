<?php
declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMNode;

/**
 * 資料本文（Markdown→HTML）の許可リスト方式サニタイザ。
 * V1 src/docs.php の docsSanitizeHtml() / docsSanitizeNode() を移植する。
 */
final class DocsSanitizer
{
	/** @var array<string,bool> */
	private const ALLOWED_TAGS = [
		'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true,
		'p' => true, 'div' => true, 'span' => true, 'strong' => true, 'em' => true,
		'b' => true, 'i' => true, 'u' => true, 's' => true, 'del' => true, 'ins' => true,
		'code' => true, 'pre' => true, 'blockquote' => true,
		'ul' => true, 'ol' => true, 'li' => true, 'dl' => true, 'dt' => true, 'dd' => true,
		'hr' => true, 'br' => true, 'small' => true,
		'table' => true, 'thead' => true, 'tbody' => true, 'tfoot' => true, 'tr' => true, 'th' => true, 'td' => true, 'caption' => true,
		'a' => true, 'img' => true, 'details' => true, 'summary' => true, 'figure' => true, 'figcaption' => true,
	];

	/** @var list<string> */
	private const DROP_TAGS = [
		'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form',
		'input', 'button', 'select', 'option', 'textarea', 'link', 'meta', 'base', 'svg', 'math',
		'template', 'noscript', 'video', 'audio', 'source', 'canvas',
	];

	/** @var list<string> */
	private const ALLOWED_CLASSES = [
		'table-container', 'color-icon', 'text-red', 'text-orange', 'text-green', 'text-cyan',
		'text-blue', 'text-gray', 'text-purple', 'text-bold', 'text-center', 'text-right', 'text-small',
	];

	/** @var array<string,list<string>> */
	private const ATTR_ALLOW = [
		'a' => ['href', 'target', 'rel', 'title'],
		'img' => ['src', 'alt', 'width', 'height', 'loading', 'data-img', 'data-desc'],
		'th' => ['colspan', 'rowspan', 'scope'],
		'td' => ['colspan', 'rowspan'],
		'span' => ['class', 'style'],
		'div' => ['class'],
	];

	public static function sanitize(string $html, string $docId): string
	{
		if (trim($html) === '') {
			return '';
		}

		$prev = libxml_use_internal_errors(true);
		$document = new DOMDocument();
		$document->loadHTML(
			'<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
			. '<body><div id="__docs_root">' . $html . '</div></body></html>',
			LIBXML_NONET,
		);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);

		$root = null;
		foreach ($document->getElementsByTagName('div') as $div) {
			if ($div->getAttribute('id') === '__docs_root') {
				$root = $div;
				break;
			}
		}
		if ($root === null) {
			return '';
		}

		self::sanitizeNode($root, $docId);

		$out = '';
		foreach ($root->childNodes as $child) {
			$out .= $document->saveHTML($child);
		}
		return trim($out);
	}

	private static function sanitizeNode(DOMNode $node, string $docId): void
	{
		$children = [];
		foreach ($node->childNodes as $child) {
			$children[] = $child;
		}

		foreach ($children as $child) {
			if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
				$node->removeChild($child);
				continue;
			}
			if ($child->nodeType !== XML_ELEMENT_NODE) {
				continue;
			}

			$tag = strtolower($child->nodeName);
			if (in_array($tag, self::DROP_TAGS, true)) {
				$node->removeChild($child);
				continue;
			}
			if (!isset(self::ALLOWED_TAGS[$tag])) {
				self::sanitizeNode($child, $docId);
				while ($child->firstChild !== null) {
					$node->insertBefore($child->firstChild, $child);
				}
				$node->removeChild($child);
				continue;
			}

			$names = [];
			foreach ($child->attributes as $attribute) {
				$names[] = $attribute->name;
			}
			foreach ($names as $name) {
				$lower = strtolower($name);
				$keep = in_array($lower, ['class', 'style', 'title', 'dir', 'lang'], true)
					|| in_array($lower, self::ATTR_ALLOW[$tag] ?? [], true);
				if (!$keep) {
					$child->removeAttribute($name);
					continue;
				}

				$value = (string) $child->getAttribute($name);
				if ($lower === 'class') {
					$value = self::filterClasses($value);
					if ($value === '') {
						$child->removeAttribute($name);
						continue;
					}
				} elseif ($lower === 'style') {
					$value = self::filterStyle($value);
					if ($value === '') {
						$child->removeAttribute($name);
						continue;
					}
				} elseif ($lower === 'href') {
					if (!self::isSafeHref($value)) {
						$child->removeAttribute($name);
						continue;
					}
				} elseif ($lower === 'src') {
					$resolved = DocsRenderer::resolveImageSrc($value, $docId);
					if ($resolved === null) {
						if ($child->parentNode !== null) {
							$child->parentNode->removeChild($child);
						}
						continue 2;
					}
					$value = $resolved;
				}
				$child->setAttribute($name, $value);
			}

			if ($tag === 'a') {
				$child->setAttribute('rel', 'noopener noreferrer');
				if (preg_match('~^https?://~i', (string) $child->getAttribute('href')) === 1) {
					$child->setAttribute('target', '_blank');
				}
			}
			if ($tag === 'img') {
				$child->setAttribute('loading', 'lazy');
				$child->setAttribute('decoding', 'async');
			}

			self::sanitizeNode($child, $docId);
		}
	}

	private static function filterClasses(string $value): string
	{
		$out = [];
		foreach (preg_split('~[ ]+~', trim($value)) ?: [] as $class) {
			if ($class !== '' && in_array($class, self::ALLOWED_CLASSES, true)) {
				$out[] = $class;
			}
		}
		return implode(' ', $out);
	}

	/**
	 * style 属性は CSS 変数（--bg-color / --color / --size）のみ許可する。
	 */
	private static function filterStyle(string $value): string
	{
		$out = [];
		foreach (explode(';', $value) as $declaration) {
			$declaration = trim($declaration);
			if ($declaration === '') {
				continue;
			}
			$parts = explode(':', $declaration, 2);
			if (count($parts) !== 2) {
				continue;
			}
			$name = trim($parts[0]);
			$propertyValue = trim($parts[1]);
			if (!in_array($name, ['--bg-color', '--color', '--size'], true)) {
				continue;
			}
			if ($name === '--size') {
				if (preg_match('~^[0-9]+(px|em|rem|%)?$~', $propertyValue) !== 1) {
					continue;
				}
			} elseif (preg_match('~^[a-zA-Z0-9#(),.%/ -]+$~', $propertyValue) !== 1) {
				continue;
			}
			$out[] = $name . ': ' . $propertyValue;
		}
		$result = implode('; ', $out);
		if ($result !== '' && str_ends_with(trim($value), ';')) {
			$result .= ';';
		}
		return $result;
	}

	public static function isSafeHref(string $href): bool
	{
		$href = trim($href);
		if ($href === '') {
			return false;
		}
		// 制御文字（改行・タブ等）を挟んだスキーム偽装（java\nscript: 等）を拒否する。
		// ブラウザは URL 中のタブ・改行を除去するため、判定前に取り除いた文字列でも確認する。
		if (preg_match('/[\x00-\x1f\x7f]/', $href) === 1) {
			return false;
		}
		$probe = (string) preg_replace('/[\x00-\x20\x7f]+/', '', $href);
		if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $probe) === 1) {
			return preg_match('~^(https?:|mailto:)~i', $probe) === 1;
		}
		return !str_starts_with($probe, '//') && !str_contains($probe, '..');
	}
}
