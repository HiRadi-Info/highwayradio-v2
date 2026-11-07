<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use Throwable;

/**
 * アカウント画面向けの読み取り（V1 src/router/Account/*.php の DB アクセスを移植）。
 *
 * 書き込みは行わない（既読状態は App\Support\NoticeState、通知は NotificationRepository が担当）。
 */
final class AccountRepository
{
	/**
	 * ログイン中ユーザーの全カラムを取得する（V1 accountInfo(true) 相当）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findFullById(string $id): ?array
	{
		if ($id === '') {
			return null;
		}
		$stmt = Database::act()->prepare('SELECT * FROM users WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 現在のポイント残高。
	 */
	public static function currentPoint(string $id): int
	{
		$stmt = Database::act()->prepare('SELECT point FROM users WHERE id = ?');
		$stmt->execute([$id]);
		return (int) $stmt->fetchColumn();
	}

	/**
	 * 直近1ヶ月のポイント履歴（V1 Router\Account\Point.php と同じ並び）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function pointHistory(string $id): array
	{
		$stmt = Database::act()->prepare(
			'SELECT type, amount, point, created_at FROM point'
			. ' WHERE user = ? AND created_at > NOW() - INTERVAL 1 MONTH'
			. ' ORDER BY created_at DESC, point DESC'
		);
		$stmt->execute([$id]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * アカウント向けお知らせ（act / all）の ID 一覧（V1 getUnreadNoticeCount の SELECT 相当）。
	 *
	 * @return list<string>
	 */
	public static function accountNoticeIds(): array
	{
		try {
			$rows = Database::notice()->query("SELECT id FROM list WHERE `for` IN ('act','all')")->fetchAll();
			return array_values(array_map(static fn (array $row): string => (string) $row['id'], $rows));
		} catch (Throwable $e) {
			error_log('AccountRepository::accountNoticeIds error: ' . $e->getMessage());
			return [];
		}
	}
}
