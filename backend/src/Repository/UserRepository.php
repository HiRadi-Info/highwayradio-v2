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

	/**
	 * 外部 user_id（例 'yu-'）からユーザーを取得する（アバター用）。
	 *
	 * @return array{id:string,user_id:string,name:string,email:string}|null
	 */
	public static function findByUserId(string $userId): ?array
	{
		$userId = trim($userId);
		if ($userId === '') {
			return null;
		}
		$stmt = Database::act()->prepare('SELECT id, user_id, name, email FROM users WHERE user_id = ? LIMIT 1');
		$stmt->execute([$userId]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		return [
			'id' => (string) $row['id'],
			'user_id' => (string) $row['user_id'],
			'name' => (string) $row['name'],
			'email' => (string) ($row['email'] ?? ''),
		];
	}

	/**
	 * プロフィール表示用のユーザー情報（V1 src/router/User.php 相当）。
	 *
	 * @return array{id:string,user_id:string,name:string,description:string,location:string,point:int,role:int,status:int}|null
	 */
	public static function findProfileByUserId(string $userId): ?array
	{
		$userId = trim($userId);
		if ($userId === '') {
			return null;
		}
		$stmt = Database::act()->prepare(
			'SELECT id, user_id, name, description, location, point, role, status FROM users WHERE user_id = ? LIMIT 1'
		);
		$stmt->execute([$userId]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		return [
			'id' => (string) $row['id'],
			'user_id' => (string) $row['user_id'],
			'name' => (string) $row['name'],
			'description' => (string) ($row['description'] ?? ''),
			'location' => (string) ($row['location'] ?? ''),
			'point' => (int) $row['point'],
			'role' => (int) $row['role'],
			'status' => (int) $row['status'],
		];
	}

	/**
	 * ユーザー検索（V1 Api/Search/User.php 相当）。
	 * 退会・BAN 済み（status=-2）は除外する。
	 *
	 * @return array{rows:list<array<string,mixed>>,total:int,page:int,page_count:int}
	 */
	public static function search(string $q, int $page = 1, int $perPage = 20): array
	{
		$q = trim($q);
		$page = max(1, $page);
		$perPage = max(1, $perPage);

		$where = ['status != -2'];
		$bind = [];
		if ($q !== '') {
			// % _ をエスケープして LIKE 検索する（ESCAPE '!'）
			$escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
			$where[] = "(name LIKE ? ESCAPE '!' OR user_id LIKE ? ESCAPE '!')";
			$like = '%' . $escaped . '%';
			$bind = [$like, $like];
		}

		$whereSql = implode(' AND ', $where);
		$pdo = Database::act();

		$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE ' . $whereSql);
		$stmt->execute($bind);
		$total = (int) $stmt->fetchColumn();

		$pageCount = max(1, (int) ceil($total / $perPage));
		$page = min($page, $pageCount);
		$offset = ($page - 1) * $perPage;

		$stmt = $pdo->prepare(
			'SELECT id, user_id, name, description FROM users WHERE ' . $whereSql
			. ' ORDER BY point DESC, name ASC LIMIT ' . $perPage . ' OFFSET ' . $offset
		);
		$stmt->execute($bind);
		$rows = $stmt->fetchAll();

		return [
			'rows' => is_array($rows) ? $rows : [],
			'total' => $total,
			'page' => $page,
			'page_count' => $pageCount,
		];
	}

	/**
	 * ユーザーカード（GET /api/user）用。内部ID（UUID）または外部 user_id で引く。
	 *
	 * @return array{id:string,user_id:string,name:string,point:int,role:int}|null
	 */
	public static function findCardByKey(string $key): ?array
	{
		$key = trim($key);
		if ($key === '') {
			return null;
		}
		$uuidPattern = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';
		$sql = preg_match($uuidPattern, $key) === 1
			? 'SELECT id, user_id, name, point, role FROM users WHERE id = ? LIMIT 1'
			: 'SELECT id, user_id, name, point, role FROM users WHERE user_id = ? LIMIT 1';
		$stmt = Database::act()->prepare($sql);
		$stmt->execute([$key]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		return [
			'id' => (string) $row['id'],
			'user_id' => (string) $row['user_id'],
			'name' => (string) $row['name'],
			'point' => (int) ($row['point'] ?? 0),
			'role' => (int) ($row['role'] ?? 0),
		];
	}
}
