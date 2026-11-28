<?php
declare(strict_types=1);

namespace App\Support;

/**
 * V1 data/account/{id}/profile_visibility を読んで表示範囲を決める（読み取りのみ）。
 *
 * 14ビット（1|2|4|8）が立っているユーザーは匿名表示にする（V1 と同じ扱い）。
 *
 * 追補（2026-11-28 第2次）§A の公開設定ビット:
 *   1=ポイント / 2=役職 / 4=現地調査 / 8=プロフィール全体（V1互換） /
 *   16=予備調査 / 32=フォロー・フォロワー
 * 「プロフィール全体」は従来どおり (visibility & 14) === 14 で判定する（V1 互換）。
 * 全体非公開を保存するときの flags は 63（VIS_ALL_FLAGS）。
 */
final class UserPrivacy
{
	/** ポイントを非公開にするビット */
	public const VIS_POINT = 1;

	/** 役職（ロール）を非公開にするビット */
	public const VIS_ROLE = 2;

	/** 現地調査の記録を非公開にするビット */
	public const VIS_SURVEY = 4;

	/** プロフィール全体を非公開にするマーカー（V1 互換） */
	public const VIS_ALL = 8;

	/** 予備調査の記録を非公開にするビット */
	public const VIS_CHECK = 16;

	/** フォロー・フォロワーを非公開にするビット */
	public const VIS_FOLLOW = 32;

	/** 「プロフィール全体」を保存するときの全ビット（1|2|4|8|16|32） */
	public const VIS_ALL_FLAGS = 63;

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

	/**
	 * プロフィール全体が非公開か（V1 互換: & 14 === 14）。
	 */
	public static function isHidden(string $userId): bool
	{
		return (self::visibility($userId) & 14) === 14;
	}

	/**
	 * 指定の公開設定ビットが立っているか。
	 * 例: isHiddenBy($id, self::VIS_FOLLOW) でフォロー・フォロワー非公開。
	 */
	public static function isHiddenBy(string $userId, int $flag): bool
	{
		return $flag > 0 && (self::visibility($userId) & $flag) === $flag;
	}

	/**
	 * 取得済みの visibility 値から指定ビットが立っているか。
	 */
	public static function hasFlag(int $visibility, int $flag): bool
	{
		return $flag > 0 && ($visibility & $flag) === $flag;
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
