<?php
declare(strict_types=1);

namespace App\Support;

use App\App;

/**
 * アカウントのデータファイル（data/account/{内部ID}/）のパス解決。
 * V1 src/function.php の accountDataDir / avatar* 相当。
 */
final class AccountFiles
{
	public static function dir(string $accountId): string
	{
		return content_path('account/' . $accountId);
	}

	public static function avatarFile(string $accountId): string
	{
		return self::dir($accountId) . '/avatar.avif';
	}

	/**
	 * アバターの取得元（upload / gravatar）。未設定は gravatar。
	 */
	public static function avatarSource(string $accountId): string
	{
		$file = self::dir($accountId) . '/avatar_source';
		if (!is_file($file)) {
			return 'gravatar';
		}
		return trim((string) @file_get_contents($file)) === 'upload' ? 'upload' : 'gravatar';
	}

	/**
	 * アバターのバージョン（avatar.avif / avatar_source の新しい方の mtime）。
	 */
	public static function avatarVersion(string $accountId): int
	{
		$times = [];
		foreach (['avatar.avif', 'avatar_source'] as $name) {
			$path = self::dir($accountId) . '/' . $name;
			if (is_file($path)) {
				$times[] = (int) filemtime($path);
			}
		}
		return $times === [] ? 0 : max($times);
	}

	/**
	 * アバター URL（V1 avatarUrl 相当）。
	 */
	public static function avatarUrl(string $accountId, string $userId, int $version = 0): string
	{
		$url = App::basePath() . '/api/act/img?id=' . rawurlencode($userId);
		return $version > 0 ? $url . '&v=' . $version : $url;
	}
}
