<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;
use Throwable;

/**
 * 局ごとの編集履歴（V1 data の SQLite: data/detail/{mapId}/edit.db）を読み取り専用で取得する。
 * V1 src/function.php の getEditHistory() / editDbPath() / isValidMapId() を移植する。
 */
final class EditHistoryRepository
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

	/**
	 * パストラバーサル防止の UUID 検証。
	 */
	public static function isValidId(string $mapId): bool
	{
		return preg_match(self::UUID_PATTERN, $mapId) === 1;
	}

	public static function dbPath(string $mapId): string
	{
		return content_path('detail/' . $mapId . '/edit.db');
	}

	/**
	 * 編集履歴を新しい順に取得する（changes はデコード済み）。
	 * edit.db が無い局は空配列。
	 *
	 * @return list<array{id:int,user:string,type:string,changes:list<array<string,mixed>>,created_at:string}>
	 */
	public static function forMap(string $mapId): array
	{
		if (!self::isValidId($mapId)) {
			return [];
		}
		$file = self::dbPath($mapId);
		if (!is_file($file)) {
			return [];
		}

		try {
			$pdo = new PDO('sqlite:' . $file, null, null, self::readOnlyOptions());
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
			$rows = $pdo->query('SELECT id, user, type, changes, created_at FROM edits ORDER BY id DESC')->fetchAll();
		} catch (Throwable $e) {
			error_log('EditHistoryRepository error: ' . $e->getMessage());
			return [];
		}

		$result = [];
		foreach ($rows as $row) {
			$changes = json_decode((string) ($row['changes'] ?? '[]'), true);
			$result[] = [
				'id' => (int) ($row['id'] ?? 0),
				'user' => (string) ($row['user'] ?? ''),
				'type' => (string) ($row['type'] ?? 'edit'),
				'changes' => is_array($changes) ? array_values(array_filter($changes, 'is_array')) : [],
				'created_at' => (string) ($row['created_at'] ?? ''),
			];
		}
		return $result;
	}

	/**
	 * SQLite を読み取り専用で開くための PDO オプション。
	 * PHP 8.5 では PDO::SQLITE_* 定数が deprecation になるため、8.4+ では Pdo\Sqlite の定数を使う。
	 * （PHP 8.3 以前は旧 PDO 定数へフォールバックする）
	 *
	 * @return array<int,int>
	 */
	private static function readOnlyOptions(): array
	{
		if (PHP_VERSION_ID >= 80400 && class_exists('Pdo\\Sqlite')) {
			return [\Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY];
		}
		return [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY];
	}
}
