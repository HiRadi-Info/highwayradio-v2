<?php
declare(strict_types=1);

namespace App\Support;

/**
 * 入力値の正規化（V1 src/function.php の inputStr / sanitize 相当）。
 */
final class Input
{
	/**
	 * JSON・フォーム入力から文字列を取り出す（配列・オブジェクト・数値は空文字に正規化）。
	 * strict_types 下で配列が string 関数に渡ると TypeError になるため必ず通す。
	 */
	public static function str(mixed $value, int $maxLen = 0): string
	{
		$string = is_string($value) ? trim($value) : '';
		if ($maxLen > 0 && mb_strlen($string) > $maxLen) {
			$string = mb_substr($string, 0, $maxLen);
		}
		return $string;
	}

	/**
	 * htmlspecialchars して長さを制限する（V1 sanitize 相当）。
	 */
	public static function sanitize(string $value, int $maxLen, int $flags = ENT_QUOTES): string
	{
		$value = trim($value);
		$value = htmlspecialchars($value, $flags, 'UTF-8');
		return mb_substr($value, 0, $maxLen);
	}

	/**
	 * php://input の JSON を行全体でデコードする。
	 */
	public static function jsonBody(): mixed
	{
		$raw = file_get_contents('php://input');
		if (!is_string($raw) || $raw === '') {
			return null;
		}
		return json_decode($raw, true);
	}

	/**
	 * php://input の JSON を連想配列で返す（不正・非配列は空配列）。
	 *
	 * @return array<string,mixed>
	 */
	public static function jsonArray(): array
	{
		$decoded = self::jsonBody();
		return is_array($decoded) ? $decoded : [];
	}
}
