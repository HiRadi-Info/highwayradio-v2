<?php
declare(strict_types=1);

namespace App\Support;

/**
 * V1 data/account/{id}/profile_visibility を読んで表示名を決める（読み取りのみ）。
 * 14ビットが立っているユーザーは匿名表示にする（V1 と同じ扱い）。
 */
final class UserPrivacy
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

	public static function visibility(string $userId): int
	{
		if (preg_match(self::UUID_PATTERN, $userId) !== 1) {
			return 0;
		}
		$file = content_path('account/' . $userId . '/profile_visibility');
		if (!is_file($file)) {
			return 0;
		}
		return (int) @file_get_contents($file);
	}

	public static function isHidden(string $userId): bool
	{
		return (self::visibility($userId) & 14) === 14;
	}

	public static function displayName(string $userId, string $name): string
	{
		return self::isHidden($userId) ? '非公開ユーザー' : $name;
	}

	/**
	 * 公開範囲ビットフラグを保存する（V1 updateProfileVisibility 相当。V2 data に書き込む）。
	 */
	public static function setVisibility(string $userId, int $flags): bool
	{
		$dir = content_path('account/' . $userId);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		return @file_put_contents($dir . '/profile_visibility', (string) $flags) !== false;
	}
}
