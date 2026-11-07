<?php
declare(strict_types=1);

namespace App\Support;

use App\Database\Database;
use Throwable;

/**
 * お知らせの既読状態（data/account/{id}/notice/ 配下のファイル）。
 * V1 src/function.php の noticeReadDir / markNoticeRead / markNoticesRead / getUnreadNoticeCount を移植する。
 */
final class NoticeState
{
	public static function dir(string $userId): string
	{
		return content_path('account/' . $userId . '/notice');
	}

	public static function markRead(string $userId, string $noticeId): void
	{
		if (preg_match('/^[0-9a-zA-Z_-]+$/', $noticeId) !== 1) {
			return;
		}
		$dir = self::dir($userId);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		$file = $dir . '/' . $noticeId;
		if (!file_exists($file)) {
			@touch($file);
		}
	}

	/**
	 * @param list<string> $noticeIds
	 */
	public static function markMany(string $userId, array $noticeIds): void
	{
		foreach ($noticeIds as $id) {
			self::markRead($userId, (string) $id);
		}
	}

	/**
	 * 未読のお知らせ件数（act / all 向け）。
	 */
	public static function unreadCount(string $userId): int
	{
		try {
			$ids = array_column(
				Database::notice()->query("SELECT id FROM list WHERE `for` IN ('act','all')")->fetchAll(),
				'id',
			);
			if ($ids === []) {
				return 0;
			}
			$dir = self::dir($userId);
			$read = [];
			if (is_dir($dir)) {
				$read = array_map('basename', glob($dir . '/*') ?: []);
			}
			return count(array_diff($ids, $read));
		} catch (Throwable $e) {
			error_log('NoticeState::unreadCount error: ' . $e->getMessage());
			return 0;
		}
	}
}
