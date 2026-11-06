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
}
