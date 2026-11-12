<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;

/**
 * highwayradio_comment.comment の読み取り・投稿リポジトリ。
 * 投稿は V1 src/router/Api/Comment.php の POST 相当。
 */
final class CommentRepository
{
	/**
	 * 指定局のコメント（新しい順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function forMap(string $mapId): array
	{
		$sql = 'SELECT id, user, name, content, updated_at FROM `comment` WHERE map_id = ? ORDER BY updated_at DESC';
		$stmt = Database::comment()->prepare($sql);
		$stmt->execute([$mapId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 最新コメント（サイドバー「コメント更新」用）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function latest(int $limit = 5): array
	{
		$limit = max(1, min(50, $limit));
		$sql = 'SELECT id, map_id, name, content, updated_at FROM `comment` ORDER BY updated_at DESC LIMIT ' . $limit;
		$rows = Database::comment()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * コメントを追加する（V1 Api/Comment.php の POST 相当）。
	 *
	 * @return string 新しいコメントID（UUID v7）
	 */
	public static function create(string $mapId, string $userId, string $name, string $content, ?string $parentId = null): string
	{
		$id = Uuid::v7();
		$stmt = Database::comment()->prepare(
			'INSERT INTO `comment` (id, user, parent_id, map_id, name, content, updated_at)'
			. ' VALUES (?, ?, ?, ?, ?, ?, NOW())'
		);
		$stmt->execute([$id, $userId, $parentId, $mapId, $name, $content]);
		return $id;
	}

	/**
	 * 返信先コメントの投稿者（同一局のコメントのみ）。存在しなければ null。
	 */
	public static function parentAuthor(string $parentId, string $mapId): ?string
	{
		$stmt = Database::comment()->prepare('SELECT user FROM `comment` WHERE id = ? AND map_id = ?');
		$stmt->execute([$parentId, $mapId]);
		$value = $stmt->fetchColumn();
		return $value !== false && $value !== null ? (string) $value : null;
	}
}
