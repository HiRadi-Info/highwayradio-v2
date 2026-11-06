<?php
declare(strict_types=1);

namespace App\Support;

/**
 * アバター画像用の表示文字・色の生成。
 * V1 src/function.php の nameToColor() / getDisplayName() を移植する。
 */
final class UserAvatar
{
	/**
	 * ユーザー情報から決定的な背景色・文字色を作る（V1 nameToColor 相当）。
	 *
	 * @param array<string,mixed> $user
	 * @return array{background:string,color:string}
	 */
	public static function colors(array $user): array
	{
		$input = (string) ($user['name'] ?? '') . (string) ($user['user_id'] ?? '') . (string) ($user['email'] ?? '');
		$hash = md5($input);
		$background = substr($hash, 0, 6);

		$r = (int) hexdec(substr($background, 0, 2));
		$g = (int) hexdec(substr($background, 2, 2));
		$b = (int) hexdec(substr($background, 4, 2));
		$luminance = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;

		return [
			'background' => $background,
			'color' => $luminance >= 128 ? '000000' : 'ffffff',
		];
	}

	/**
	 * アバターに表示する頭文字（V1 getDisplayName 相当）。
	 */
	public static function displayName(string $name): string
	{
		$name = str_replace(['/', '-', '_', '.', ','], '', $name);
		$name = str_replace('　', ' ', trim($name));

		$hasJapanese = preg_match('/[\x{3000}-\x{9FFF}\x{F900}-\x{FAFF}]/u', $name) === 1;
		if ($hasJapanese) {
			$name = str_replace(' ', '', $name);
			$result = mb_substr($name, 0, 2, 'UTF-8');
		} elseif (str_contains($name, ' ')) {
			$parts = explode(' ', $name);
			$initials = '';
			foreach ($parts as $part) {
				if ($part !== '') {
					$initials .= mb_substr($part, 0, 1, 'UTF-8');
				}
			}
			$result = mb_substr($initials, 0, 2, 'UTF-8');
		} else {
			$result = mb_substr($name, 0, 2, 'UTF-8');
		}

		return mb_strtoupper($result, 'UTF-8');
	}
}
