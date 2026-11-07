<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;

/**
 * お知らせ管理（/account/notice/admin/*）のデータアクセス。
 *
 * V1 src/router/Account/Notice/Admin.php と V1 src/router/Api/Notice/Admin.php の SQL を移植する。
 * 書き込みは V2 複製 DB（highwayradio_notice_v2）のみ。
 */
final class NoticeAdminRepository
{
	/**
	 * お知らせ一覧（V1 Admin.php default。最新50件）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function listAll(int $limit = 50): array
	{
		$limit = max(1, min($limit, 500));
		$rows = Database::notice()
			->query('SELECT id, title, type, updated_at, `for` FROM list ORDER BY updated_at DESC LIMIT ' . $limit)
			->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * お知らせ1件（V1 Admin.php add/edit）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find(string $id): ?array
	{
		if ($id === '') {
			return null;
		}
		$stmt = Database::notice()->prepare('SELECT * FROM list WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * お知らせを保存する（V1 Api/Notice/Admin.php mode=save）。
	 *
	 * @return string 保存した ID
	 */
	public static function save(string $id, string $title, string $type, string $content, string $userId, string $for): string
	{
		$pdo = Database::notice();
		if ($id !== '') {
			$stmt = $pdo->prepare(
				'UPDATE list SET title = ?, type = ?, content = ?, user = ?, `for` = ?, updated_at = NOW() WHERE id = ?'
			);
			$stmt->execute([$title, $type, $content, $userId, $for, $id]);
			return $id;
		}

		$newId = Uuid::v7();
		$stmt = $pdo->prepare(
			'INSERT INTO list (id, title, type, content, user, updated_at, `for`) VALUES (?, ?, ?, ?, ?, NOW(), ?)'
		);
		$stmt->execute([$newId, $title, $type, $content, $userId, $for]);
		return $newId;
	}

	/**
	 * お知らせを削除する（V1 Api/Notice/Admin.php mode=remove）。
	 */
	public static function remove(string $id): void
	{
		$stmt = Database::notice()->prepare('DELETE FROM list WHERE id = ?');
		$stmt->execute([$id]);
	}
}
