<?php
declare(strict_types=1);

namespace App\Support;

/**
 * 見出し(h2/h3/h4)から目次を生成する。
 * V1 src/function.php の generateTOC() を移植する（本文にも id を付与する）。
 *
 * V2 ではコメントや周辺の局のように V1 では JS で後から描画していた見出しも
 * SSR されるため、data-toc-ignore が付いた見出しは目次から除外する。
 */
final class Toc
{
	public static function build(string &$body): string
	{
		$toc = '<ul class="toc">';
		$found = false;
		$currentLevel = 0;
		$levels = ['h2' => 0, 'h3' => 1, 'h4' => 2];

		$body = preg_replace_callback(
			'~<h([234])([^>]*)>(.*?)</h[234]>~s',
			static function (array $m) use (&$toc, &$found, &$currentLevel, $levels): string {
				$tag = 'h' . $m[1];
				$attrs = $m[2];
				if (str_contains($attrs, 'data-toc-ignore')) {
					return $m[0];
				}
				$text = strip_tags($m[3]);
				$id = preg_match('~id=["\']([^"\']+)["\']~', $attrs, $idMatch) === 1
					? $idMatch[1]
					: 'toc-' . substr(md5($text), 0, 6) . bin2hex(random_bytes(2));

				$newLevel = $levels[$tag];
				if ($newLevel > $currentLevel) {
					$indent = str_repeat("\t", $newLevel - 1);
					$toc .= str_repeat("\n{$indent}<ul>", $newLevel - $currentLevel);
				} elseif ($newLevel < $currentLevel) {
					for ($i = $currentLevel; $i > $newLevel; $i--) {
						$toc .= "\n" . str_repeat("\t", $i - 1) . "</li>\n" . str_repeat("\t", $i - 1) . '</ul>';
					}
					$toc .= "\n" . str_repeat("\t", $newLevel) . '</li>';
				} else {
					if ($found) {
						$toc .= '</li>';
					}
				}
				$currentLevel = $newLevel;
				$indent = str_repeat("\t", $newLevel);
				$toc .= "\n{$indent}<li><a href=\"#{$id}\" data-turbo=\"false\">{$text}</a>";
				$found = true;

				if (!str_contains($attrs, 'id=')) {
					$attrs .= ' id="' . $id . '"';
				}

				return '<' . $tag . $attrs . '>' . $m[3] . '</' . $tag . '>';
			},
			$body,
		) ?? $body;

		$toc .= str_repeat("\n</li>\n</ul>", $currentLevel + 1);
		if (!$found) {
			return '';
		}
		return '<details style="max-width: 500px">' . "\n\t" . '<summary>目次</summary>' . "\n\t" . $toc . "\n" . '</details>';
	}
}
