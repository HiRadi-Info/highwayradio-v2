<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

/**
 * highwayradio_comment.comment の読み取り専用リポジトリ。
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
}
