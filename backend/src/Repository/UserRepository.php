<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

/**
 * act.users の読み取り専用リポジトリ（表示名の解決のみ）。
 */
final class UserRepository
{
	/**
	 * @param list<string> $ids
	 * @return array<string,array{id:string,user_id:string,name:string}>
	 */
	public static function findByIds(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::act()->prepare('SELECT id, user_id, name FROM users WHERE id IN (' . $placeholders . ')');
		$stmt->execute($ids);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['id']] = [
				'id' => (string) $row['id'],
				'user_id' => (string) $row['user_id'],
				'name' => (string) $row['name'],
			];
		}
		return $result;
	}
}
