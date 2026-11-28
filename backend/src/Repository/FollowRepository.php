<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;
use Throwable;

/**
 * フォロー機能（user_follow テーブル。act DB・V1 と共通）。
 *
 * テーブルは初回アクセス時に CREATE TABLE IF NOT EXISTS で遅延生成する
 * （NotificationRepository::ensureTable() と同じ「static bool 済みフラグ」方式）。
 * 生成に失敗しても例外は送出せず error_log に残し、読み取りは 0 / false を返す
 * （プロフィールページを 500 にしないため。書き込み側は呼び出し元が 500 を返す）。
 */
final class FollowRepository
{
	/** このリクエスト内でテーブル作成が成功したか */
	private static bool $tableEnsured = false;

	/** テーブル作成を試みて失敗したか（毎回 CREATE TABLE を投げない） */
	private static bool $tableFailed = false;

	/**
	 * user_follow テーブルが無ければ作る。失敗時は error_log のみ。
	 */
	public static function ensureTable(): void
	{
		if (self::$tableEnsured || self::$tableFailed) {
			return;
		}
		try {
			Database::act()->exec(
				'CREATE TABLE IF NOT EXISTS user_follow (
					follower CHAR(36) NOT NULL,
					followed CHAR(36) NOT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY (follower, followed),
					KEY idx_followed (followed, created_at),
					KEY idx_follower (follower, created_at)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
			);
			self::$tableEnsured = true;
		} catch (Throwable $e) {
			self::$tableFailed = true;
			error_log('FollowRepository::ensureTable: ' . $e->getMessage());
		}
	}

	/**
	 * テーブルが利用可能か（ensureTable を試みたうえで判定）。
	 */
	public static function isReady(): bool
	{
		self::ensureTable();
		return self::$tableEnsured;
	}

	/**
	 * フォロワー数・フォロー数（公開情報）。
	 *
	 * @return array{followers:int,following:int}
	 */
	public static function counts(string $userId): array
	{
		$empty = ['followers' => 0, 'following' => 0];
		if (!Uuid::isValid($userId) || !self::isReady()) {
			return $empty;
		}
		try {
			$stmt = Database::act()->prepare(
				'SELECT'
				. ' (SELECT COUNT(*) FROM user_follow WHERE followed = ?) AS followers,'
				. ' (SELECT COUNT(*) FROM user_follow WHERE follower = ?) AS following'
			);
			$stmt->execute([$userId, $userId]);
			$row = $stmt->fetch();
			if (!is_array($row)) {
				return $empty;
			}
			return [
				'followers' => (int) ($row['followers'] ?? 0),
				'following' => (int) ($row['following'] ?? 0),
			];
		} catch (Throwable $e) {
			error_log('FollowRepository::counts: ' . $e->getMessage());
			return $empty;
		}
	}

	/**
	 * フォロー中かどうか。
	 */
	public static function isFollowing(string $followerId, string $followedId): bool
	{
		if (!Uuid::isValid($followerId) || !Uuid::isValid($followedId) || $followerId === $followedId) {
			return false;
		}
		if (!self::isReady()) {
			return false;
		}
		try {
			$stmt = Database::act()->prepare('SELECT 1 FROM user_follow WHERE follower = ? AND followed = ? LIMIT 1');
			$stmt->execute([$followerId, $followedId]);
			return $stmt->fetchColumn() !== false;
		} catch (Throwable $e) {
			error_log('FollowRepository::isFollowing: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * フォロー / フォロワー一覧（新しいフォロー順・最大 $limit 件）。
	 * 退会・BAN・未認証（status -2 / -4 / 1）のユーザーは一覧から除外する。
	 * 全非公開ユーザーの伏せ字化は呼び出し側（API）で行う。
	 *
	 * @return array{total:int,users:list<array{id:string,user_id:string,name:string}>}
	 */
	public static function listRelations(string $userId, string $type = 'followers', int $limit = 100): array
	{
		$empty = ['total' => 0, 'users' => []];
		if (!Uuid::isValid($userId) || !self::isReady()) {
			return $empty;
		}
		$limit = max(1, min($limit, 100));
		$isFollowers = $type !== 'following';
		$joinColumn = $isFollowers ? 'f.follower' : 'f.followed';
		$whereColumn = $isFollowers ? 'f.followed' : 'f.follower';
		$fromSql = ' FROM user_follow f INNER JOIN users u ON u.id = ' . $joinColumn
			. ' WHERE ' . $whereColumn . ' = ? AND u.status NOT IN (-2, -4, 1)';
		try {
			$pdo = Database::act();
			$stmt = $pdo->prepare(
				'SELECT u.id, u.user_id, u.name' . $fromSql
				. ' ORDER BY f.created_at DESC, u.id DESC LIMIT ' . $limit
			);
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();
			$countStmt = $pdo->prepare('SELECT COUNT(*)' . $fromSql);
			$countStmt->execute([$userId]);
			$users = [];
			foreach (is_array($rows) ? $rows : [] as $row) {
				$users[] = [
					'id' => (string) $row['id'],
					'user_id' => (string) $row['user_id'],
					'name' => (string) $row['name'],
				];
			}
			return ['total' => (int) $countStmt->fetchColumn(), 'users' => $users];
		} catch (Throwable $e) {
			error_log('FollowRepository::listRelations: ' . $e->getMessage());
			return $empty;
		}
	}

	/**
	 * フォローする（二重フォローは INSERT IGNORE で成功扱い）。
	 *
	 * 戻り値は「処理に成功したか」と「新規に挿入されたか」の配列。
	 * created は INSERT IGNORE の rowCount() で判定し、フォロー通知の二重作成を防ぐ。
	 * （旧実装の bool 戻り値からの変更。呼び出し側は UserFollowController のみ）
	 *
	 * @return array{ok:bool,created:bool}
	 */
	public static function follow(string $followerId, string $followedId): array
	{
		$failed = ['ok' => false, 'created' => false];
		if (!Uuid::isValid($followerId) || !Uuid::isValid($followedId) || $followerId === $followedId) {
			return $failed;
		}
		if (!self::isReady()) {
			return $failed;
		}
		try {
			$stmt = Database::act()->prepare(
				'INSERT IGNORE INTO user_follow (follower, followed, created_at) VALUES (?, ?, NOW())'
			);
			$stmt->execute([$followerId, $followedId]);
			return ['ok' => true, 'created' => $stmt->rowCount() > 0];
		} catch (Throwable $e) {
			error_log('FollowRepository::follow: ' . $e->getMessage());
			return $failed;
		}
	}

	/**
	 * フォロー解除（未フォローでも成功扱い）。
	 */
	public static function unfollow(string $followerId, string $followedId): bool
	{
		if (!Uuid::isValid($followerId) || !Uuid::isValid($followedId)) {
			return false;
		}
		if (!self::isReady()) {
			return false;
		}
		try {
			$stmt = Database::act()->prepare('DELETE FROM user_follow WHERE follower = ? AND followed = ?');
			$stmt->execute([$followerId, $followedId]);
			return true;
		} catch (Throwable $e) {
			error_log('FollowRepository::unfollow: ' . $e->getMessage());
			return false;
		}
	}
}
