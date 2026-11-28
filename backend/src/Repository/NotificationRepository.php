<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;
use Throwable;

/**
 * 通知（notifications テーブル + data/account/{id}/notification_settings.json）。
 * V1 src/function.php の createNotification / getNotifications / getNotificationSettings 等を移植する。
 */
final class NotificationRepository
{
	/** @var list<string> */
	public const TYPES = ['role_change', 'comment_reply', 'favorite', 'point', 'docs_invite', 'follow'];

	/** このリクエスト内でテーブル確認が済んだか（毎回 CREATE TABLE を投げない） */
	private static bool $tableEnsured = false;

	/**
	 * 通知テーブルが無ければ作る（V1 ensureNotificationsTable 相当。DB は V1 と共通）。
	 */
	public static function ensureTable(): void
	{
		if (self::$tableEnsured) {
			return;
		}
		Database::act()->exec(
			"CREATE TABLE IF NOT EXISTS notifications (
				id CHAR(36) NOT NULL PRIMARY KEY,
				user CHAR(36) NOT NULL,
				type VARCHAR(30) NOT NULL,
				title VARCHAR(120) NOT NULL,
				body VARCHAR(600) NOT NULL DEFAULT '',
				link VARCHAR(255) NOT NULL DEFAULT '',
				read_at DATETIME NULL,
				created_at DATETIME NOT NULL,
				INDEX idx_notif_user (user, read_at, created_at)
			) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci"
		);
		self::$tableEnsured = true;
	}

	/**
	 * 通知設定（既定はすべて ON）。
	 *
	 * @return array<string,int>
	 */
	public static function settings(string $userId): array
	{
		$defaults = array_fill_keys(self::TYPES, 1);
		$file = content_path('account/' . $userId . '/notification_settings.json');
		if (is_file($file)) {
			$data = json_decode((string) @file_get_contents($file), true);
			if (is_array($data)) {
				foreach (array_keys($defaults) as $key) {
					if (isset($data[$key])) {
						$defaults[$key] = !empty($data[$key]) ? 1 : 0;
					}
				}
			}
		}
		return $defaults;
	}

	/**
	 * 通知設定を保存する。
	 */
	public static function setSetting(string $userId, string $type, bool $on): bool
	{
		if (!in_array($type, self::TYPES, true)) {
			return false;
		}
		$settings = self::settings($userId);
		$settings[$type] = $on ? 1 : 0;
		$dir = content_path('account/' . $userId);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		return @file_put_contents($dir . '/notification_settings.json', json_encode($settings, JSON_UNESCAPED_UNICODE)) !== false;
	}

	/**
	 * 通知を1件作成する（設定が OFF なら作らない）。
	 */
	public static function create(string $userId, string $type, string $title, string $body = '', string $link = ''): bool
	{
		if (!Uuid::isValid($userId)) {
			return false;
		}
		if (empty(self::settings($userId)[$type])) {
			return false;
		}
		try {
			self::ensureTable();
			$stmt = Database::act()->prepare(
				'INSERT INTO notifications (id, user, type, title, body, link, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())'
			);
			$stmt->execute([
				Uuid::v7(),
				$userId,
				$type,
				mb_substr($title, 0, 120),
				mb_substr($body, 0, 600),
				mb_substr($link, 0, 255),
			]);
			return true;
		} catch (Throwable $e) {
			error_log('NotificationRepository::create: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * 通知一覧（新しい順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function all(string $userId, int $limit = 50): array
	{
		try {
			self::ensureTable();
			$limit = max(1, min($limit, 100));
			$stmt = Database::act()->prepare(
				'SELECT id, type, title, body, link, read_at, created_at FROM notifications'
				. ' WHERE user = ? ORDER BY created_at DESC, id DESC LIMIT ' . $limit
			);
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();
			return is_array($rows) ? $rows : [];
		} catch (Throwable) {
			return [];
		}
	}

	public static function markRead(string $userId, string $id): bool
	{
		if (!Uuid::isValid($id)) {
			return false;
		}
		try {
			self::ensureTable();
			$stmt = Database::act()->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND user = ?');
			$stmt->execute([$id, $userId]);
			return true;
		} catch (Throwable) {
			return false;
		}
	}

	public static function markAllRead(string $userId): bool
	{
		try {
			self::ensureTable();
			$stmt = Database::act()->prepare('UPDATE notifications SET read_at = NOW() WHERE user = ? AND read_at IS NULL');
			$stmt->execute([$userId]);
			return true;
		} catch (Throwable) {
			return false;
		}
	}

	public static function unreadCount(string $userId): int
	{
		try {
			self::ensureTable();
			$stmt = Database::act()->prepare('SELECT COUNT(*) FROM notifications WHERE user = ? AND read_at IS NULL');
			$stmt->execute([$userId]);
			return (int) $stmt->fetchColumn();
		} catch (Throwable) {
			return 0;
		}
	}

	/**
	 * 7日ごとに1回、ポイントが増えていれば達成通知を作る（V1 maybeCreateWeeklyPointNotice 相当）。
	 */
	public static function maybeCreateWeeklyPointNotice(string $userId): void
	{
		$file = content_path('account/' . $userId . '/point_weekly_notice.json');
		$now = time();
		$data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
		$lastAt = is_array($data) ? (int) ($data['t'] ?? 0) : 0;
		$lastPt = is_array($data) ? (int) ($data['pt'] ?? 0) : 0;
		if ($now - $lastAt < 7 * 86400) {
			return;
		}

		$current = 0;
		try {
			$stmt = Database::act()->prepare('SELECT point FROM users WHERE id = ?');
			$stmt->execute([$userId]);
			$current = (int) $stmt->fetchColumn();
			// 初回（ベースライン未記録）は通知せず、基準ポイントを保存するだけにする
			if ($data === null) {
				@file_put_contents($file, json_encode(['t' => $now, 'pt' => $current]), LOCK_EX);
				return;
			}
			if ($current > $lastPt) {
				$gain = $current - $lastPt;
				self::create(
					$userId,
					'point',
					'ポイントを獲得しました！',
					'この期間の貢献で +' . $gain . 'pt 獲得しました（現在 ' . $current . 'pt）。',
					'/account/point',
				);
			}
		} catch (Throwable $e) {
			error_log('maybeCreateWeeklyPointNotice: ' . $e->getMessage());
		}
		@file_put_contents($file, json_encode(['t' => $now, 'pt' => $current]), LOCK_EX);
	}
}
