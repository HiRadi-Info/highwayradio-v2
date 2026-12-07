<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;
use Throwable;

/**
 * highwayradio_comment.comment の読み取り・投稿リポジトリ。
 * 投稿は V1 src/router/Api/Comment.php の POST 相当。
 */
final class CommentRepository
{
	/** parent_id 列の確認・追加を試みたか（同一リクエスト内の再実行を避ける） */
	private static bool $parentColumnEnsured = false;

	/** parent_id 列の確認・追加に失敗したか */
	private static bool $parentColumnFailed = false;

	/**
	 * comment テーブルに parent_id 列を追加する（V1 ensureCommentParentColumn 相当）。
	 *
	 * V2 は返信機能で parent_id を参照するが、V1 の古い DB では列が無い場合がある。
	 * 失敗しても元のクエリ側でエラーになるため、ここではログだけ残して続行する。
	 */
	private static function ensureParentColumn(): void
	{
		if (self::$parentColumnEnsured || self::$parentColumnFailed) {
			return;
		}
		try {
			$pdo = Database::comment();
			$stmt = $pdo->prepare(
				'SELECT COUNT(*) FROM information_schema.COLUMNS '
				. 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'comment\' AND COLUMN_NAME = \'parent_id\''
			);
			$stmt->execute();
			if ((int) $stmt->fetchColumn() === 0) {
				$pdo->exec('ALTER TABLE `comment` ADD COLUMN parent_id CHAR(36) NULL AFTER user, ADD INDEX idx_comment_parent (parent_id)');
			}
			self::$parentColumnEnsured = true;
		} catch (Throwable $e) {
			self::$parentColumnFailed = true;
			error_log('CommentRepository::ensureParentColumn: ' . $e->getMessage());
		}
	}

	/**
	 * 指定局のコメント（新しい順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function forMap(string $mapId): array
	{
		self::ensureParentColumn();
		$sql = 'SELECT id, user, parent_id, name, content, updated_at FROM `comment` WHERE map_id = ? ORDER BY updated_at DESC';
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
		self::ensureParentColumn();
		$id = Uuid::v7();
		$stmt = Database::comment()->prepare(
			'INSERT INTO `comment` (id, user, parent_id, map_id, name, content, updated_at)'
			. ' VALUES (?, ?, ?, ?, ?, ?, NOW())'
		);
		$stmt->execute([$id, $userId, $parentId, $mapId, $name, $content]);
		return $id;
	}

	/**
	 * 自分のコメントを削除する（V1 Api/Comment.php の DELETE 相当）。
	 *
	 * @return int 削除件数（他人のコメント・存在しないIDは 0）
	 */
	public static function deleteOwned(string $id, string $userId): int
	{
		$stmt = Database::comment()->prepare('DELETE FROM `comment` WHERE id = ? AND user = ?');
		$stmt->execute([$id, $userId]);
		return $stmt->rowCount();
	}

	/**
	 * 管理者が任意のコメントを削除する（V1 Api/Comment.php の admin=true 相当）。
	 *
	 * @return int 削除件数
	 */
	public static function deleteById(string $id): int
	{
		$stmt = Database::comment()->prepare('DELETE FROM `comment` WHERE id = ?');
		$stmt->execute([$id]);
		return $stmt->rowCount();
	}

	/**
	 * 返信先コメントの投稿者（同一局のコメントのみ）。存在しなければ null。
	 */
	public static function parentAuthor(string $parentId, string $mapId): ?string
	{
		self::ensureParentColumn();
		$stmt = Database::comment()->prepare('SELECT user FROM `comment` WHERE id = ? AND map_id = ?');
		$stmt->execute([$parentId, $mapId]);
		$value = $stmt->fetchColumn();
		return $value !== false && $value !== null ? (string) $value : null;
	}
}
