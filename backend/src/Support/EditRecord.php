<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\EditHistoryRepository;
use PDO;
use Throwable;

/**
 * 局の編集履歴（SQLite: data/detail/{mapId}/edit.db）への追記。
 * V1 src/function.php の recordEditHistory() / getEditDb() を V2 data 向けに移植する。
 *
 * 表示（読み取り）は既存の App\Repository\EditHistoryRepository を使う。
 */
final class EditRecord
{
	/**
	 * 編集履歴を記録する（V1 recordEditHistory 相当）。
	 *
	 * @param string                   $mapId  局ID（UUID 以外は無視）
	 * @param string                   $userId ユーザー内部ID
	 * @param string                   $type   'create' | 'edit'
	 * @param list<array<string,mixed>> $changes [["field"=>...,"old"=>...,"new"=>...], ...]
	 */
	public static function record(string $mapId, string $userId, string $type, array $changes): void
	{
		if (!EditHistoryRepository::isValidId($mapId)) {
			return;
		}
		if ($changes === []) {
			return;
		}
		try {
			$db = self::open($mapId);
			$stmt = $db->prepare('INSERT INTO edits (user, type, changes) VALUES (?, ?, ?)');
			$stmt->execute([
				$userId,
				$type,
				json_encode($changes, JSON_UNESCAPED_UNICODE),
			]);
		} catch (Throwable $e) {
			error_log('recordEditHistory error: ' . $e->getMessage());
		}
	}

	public static function dbPath(string $mapId): string
	{
		return content_path('detail/' . $mapId . '/edit.db');
	}

	/**
	 * 編集履歴DBを開く（なければ作成）。V1 getEditDb 相当。
	 */
	private static function open(string $mapId): PDO
	{
		$dir = content_path('detail/' . $mapId);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
			if (!file_exists($dir . '/.htaccess')) {
				file_put_contents($dir . '/.htaccess', "Require all denied\n");
			}
		}
		$pdo = new PDO('sqlite:' . $dir . '/edit.db');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
		$pdo->exec('CREATE TABLE IF NOT EXISTS edits (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			user TEXT NOT NULL,
			type TEXT NOT NULL,
			changes TEXT NOT NULL,
			created_at TEXT NOT NULL DEFAULT (datetime(\'now\',\'localtime\'))
		)');
		return $pdo;
	}
}
