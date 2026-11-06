<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

/**
 * highwayradio_notice.list の読み取り専用リポジトリ。
 */
final class NoticeRepository
{
	/**
	 * 一般公開（normal/all）のお知らせ最新 N 件。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function latestPublic(int $limit = 3): array
	{
		$limit = max(1, min(100, $limit));
		$sql = 'SELECT id, title, type, updated_at FROM list'
			. " WHERE `for` IN ('normal', 'all')"
			. ' ORDER BY updated_at DESC LIMIT ' . $limit;
		$rows = Database::notice()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 一般公開のお知らせ全件。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function allPublic(): array
	{
		$sql = 'SELECT id, title, type, content, updated_at FROM list'
			. " WHERE `for` IN ('normal', 'all')"
			. ' ORDER BY updated_at DESC';
		$rows = Database::notice()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findPublicById(string $id): ?array
	{
		$sql = 'SELECT id, title, type, content, updated_at FROM list'
			. " WHERE id = ? AND `for` IN ('normal', 'all') LIMIT 1";
		$stmt = Database::notice()->prepare($sql);
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}
}
