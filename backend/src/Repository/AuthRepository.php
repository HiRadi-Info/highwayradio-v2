<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;
use PDO;
use RuntimeException;
use Throwable;

/**
 * 認証・アカウント系の DB アクセス（V1 src/router/Api/Act/** と src/router/Account/** の SQL を移植）。
 *
 * 書き込み先は V1 と共通の DB（highwayradio_act）と V2 data。
 * V1 の DB::getInstance()->transaction() の代わりに beginTransaction / commit / rollBack を使う。
 */
final class AuthRepository
{
	/* ------------------------------------------------------------------
	 * users
	 * ------------------------------------------------------------------ */

	/**
	 * ログイン識別子（メールアドレス or ユーザーID）でユーザーを取得する。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findUserByLogin(string $login): ?array
	{
		$sql = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'SELECT * FROM users WHERE email = ?' : 'SELECT * FROM users WHERE user_id = ?';
		$stmt = Database::act()->prepare($sql);
		$stmt->execute([$login]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findUserById(string $id): ?array
	{
		$stmt = Database::act()->prepare('SELECT * FROM users WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findUserByEmail(string $email): ?array
	{
		$stmt = Database::act()->prepare('SELECT * FROM users WHERE email = ?');
		$stmt->execute([$email]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findUserByUserId(string $userId): ?array
	{
		$stmt = Database::act()->prepare('SELECT * FROM users WHERE user_id = ?');
		$stmt->execute([$userId]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * メールアドレスが他のアカウントで使用されているか。
	 */
	public static function emailExistsForOther(string $email, string $exceptId): bool
	{
		$stmt = Database::act()->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
		$stmt->execute([$email, $exceptId]);
		return $stmt->fetch() !== false;
	}

	/**
	 * ログイン失敗回数とロック期限を更新する。
	 */
	public static function updateLoginFailure(string $id, int $attempts, ?string $lockedUntil): void
	{
		if ($lockedUntil === null) {
			$stmt = Database::act()->prepare('UPDATE users SET login_attempts = ?, login_attempts_at = NULL WHERE id = ?');
			$stmt->execute([$attempts, $id]);
			return;
		}
		$stmt = Database::act()->prepare('UPDATE users SET login_attempts = ?, login_attempts_at = ? WHERE id = ?');
		$stmt->execute([$attempts, $lockedUntil, $id]);
	}

	/**
	 * ログイン成功時のカウンタリセットと最終ログイン日時の更新。
	 */
	public static function recordLogin(string $id): void
	{
		Database::act()
			->prepare('UPDATE users SET login_attempts = 0, login_attempts_at = NULL, last_login = NOW(), updated_at = updated_at WHERE id = ?')
			->execute([$id]);
	}

	public static function updateStatus(string $id, int $status): void
	{
		$stmt = Database::act()->prepare('UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?');
		$stmt->execute([$status, $id]);
	}

	/**
	 * status が from のときだけ to に更新し、更新行数を返す。
	 */
	public static function updateStatusIf(string $id, int $from, int $to): int
	{
		$stmt = Database::act()->prepare('UPDATE users SET status = ?, updated_at = NOW() WHERE id = ? AND status = ?');
		$stmt->execute([$to, $id, $from]);
		return $stmt->rowCount();
	}

	public static function deleteUser(string $id): void
	{
		Database::act()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
	}

	/**
	 * 新規登録（V1 Signup.php のトランザクション相当）。
	 * 既存の未認証アカウント（status=1）は削除して作り直す。
	 *
	 * @throws RuntimeException メール重複・ユーザーID重複・INSERT 失敗
	 */
	public static function signup(string $id, string $userId, string $name, string $email, string $passwordHash): void
	{
		$pdo = Database::act();
		$pdo->beginTransaction();
		try {
			$stmt = $pdo->prepare('SELECT id, status FROM users WHERE email = ? FOR UPDATE');
			$stmt->execute([$email]);
			$existing = $stmt->fetch();
			if (is_array($existing)) {
				if ((int) $existing['status'] === 1) {
					$pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$existing['id']]);
				} else {
					throw new RuntimeException('email_exists');
				}
			}

			$stmt = $pdo->prepare('SELECT id FROM users WHERE user_id = ? FOR UPDATE');
			$stmt->execute([$userId]);
			if ($stmt->fetch() !== false) {
				throw new RuntimeException('user_id_exists');
			}

			$stmt = $pdo->prepare('INSERT INTO users(id,user_id,name,email,password,role,status,point) VALUES(?,?,?,?,?,0,1,0)');
			if (!$stmt->execute([$id, $userId, $name, $email, $passwordHash])) {
				throw new RuntimeException('insert_failed');
			}

			$pdo->commit();
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	 * メール認証（V1 Verify.php 相当）。認証成功で status=0 とポイント +10 を行う。
	 *
	 * @return bool 認証できたか（false は「ユーザーが無い / 既に認証済み」）
	 * @throws Throwable DB エラー
	 */
	public static function verifyEmail(string $userId): bool
	{
		$pdo = Database::act();
		$pdo->beginTransaction();
		try {
			$stmt = $pdo->prepare('UPDATE users SET status = 0 WHERE id = ? AND status = 1');
			$stmt->execute([$userId]);
			if ($stmt->rowCount() === 0) {
				$pdo->rollBack();
				return false;
			}
			$stmt = $pdo->prepare("INSERT INTO point (id, user, type, amount, point) VALUES (?, ?, 'register', 10, 10)");
			$stmt->execute([Uuid::v7(), $userId]);
			$pdo->prepare('UPDATE users SET point = point + 10 WHERE id = ?')->execute([$userId]);
			$pdo->commit();
			return true;
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	 * パスワード再設定（V1 ResetPassword.php 相当）。一時停止中（-4）は同時に復旧する。
	 *
	 * @throws RuntimeException ユーザーが見つからない
	 */
	public static function resetPassword(string $userId, string $passwordHash): void
	{
		$pdo = Database::act();
		$pdo->beginTransaction();
		try {
			$stmt = $pdo->prepare(
				'UPDATE users SET password = ?, status = CASE WHEN status = -4 THEN 0 ELSE status END,'
				. ' login_attempts = 0, login_attempts_at = NULL, updated_at = NOW() WHERE id = ?'
			);
			$stmt->execute([$passwordHash, $userId]);
			if ($stmt->rowCount() === 0) {
				throw new RuntimeException('user_not_found');
			}
			$pdo->commit();
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	 * プロフィール編集（V1 Edit.php 相当）。パスワード変更は任意。
	 */
	public static function updateProfile(
		string $id,
		string $name,
		string $email,
		string $description,
		?string $location,
		?string $passwordHash,
	): void {
		$pdo = Database::act();
		$pdo->beginTransaction();
		try {
			$stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, description = ?, location = ? WHERE id = ?');
			$stmt->execute([$name, $email, $description, $location, $id]);
			if ($passwordHash !== null) {
				$pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$passwordHash, $id]);
			}
			$pdo->commit();
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	public static function updateTotpSecret(string $id, ?string $secret): void
	{
		$stmt = Database::act()->prepare('UPDATE users SET totp_secret = ? WHERE id = ?');
		$stmt->execute([$secret, $id]);
	}

	/* ------------------------------------------------------------------
	 * authn（パスキー / WebAuthn）
	 * ------------------------------------------------------------------ */

	/**
	 * @return list<array<string,mixed>>
	 */
	public static function listAuthn(string $userId): array
	{
		$stmt = Database::act()->prepare('SELECT id, name, counter, last_used_at FROM authn WHERE user = ?');
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	public static function countAuthn(string $userId): int
	{
		$stmt = Database::act()->prepare('SELECT COUNT(*) FROM authn WHERE user = ?');
		$stmt->execute([$userId]);
		return (int) $stmt->fetchColumn();
	}

	/**
	 * @return list<string> credential_id の一覧
	 */
	public static function listCredentialIds(string $userId): array
	{
		$stmt = Database::act()->prepare('SELECT credential_id FROM authn WHERE user = ?');
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();
		if (!is_array($rows)) {
			return [];
		}
		return array_map(static fn (array $row): string => (string) $row['credential_id'], $rows);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findAuthnByCredentialId(string $credentialId): ?array
	{
		$stmt = Database::act()->prepare('SELECT * FROM authn WHERE credential_id = ?');
		$stmt->execute([$credentialId]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	public static function insertAuthn(string $id, string $name, string $userId, string $publicKey, string $credentialId): void
	{
		$stmt = Database::act()->prepare('INSERT INTO authn (id, name, user, public_key, credential_id, counter) VALUES (?, ?, ?, ?, ?, 0)');
		$stmt->execute([$id, $name, $userId, $publicKey, $credentialId]);
	}

	public static function updateAuthnCounter(string $id, int $counter): void
	{
		$stmt = Database::act()->prepare('UPDATE authn SET counter = ?, last_used_at = NOW() WHERE id = ?');
		$stmt->execute([$counter, $id]);
	}

	/**
	 * 本人のパスキー名を変更する（更新できたら true）。
	 */
	public static function renameAuthn(string $id, string $userId, string $name): bool
	{
		$stmt = Database::act()->prepare('SELECT id FROM authn WHERE id = ? AND user = ?');
		$stmt->execute([$id, $userId]);
		if ($stmt->fetch() === false) {
			return false;
		}
		Database::act()->prepare('UPDATE authn SET name = ? WHERE id = ?')->execute([$name, $id]);
		return true;
	}

	/**
	 * パスキーを削除し、削除行数を返す。
	 */
	public static function deleteAuthn(string $id, string $userId): int
	{
		$stmt = Database::act()->prepare('DELETE FROM authn WHERE user = ? AND id = ?');
		$stmt->execute([$userId, $id]);
		return $stmt->rowCount();
	}

	/* ------------------------------------------------------------------
	 * link（リンク共有）
	 * ------------------------------------------------------------------ */

	/**
	 * @return list<array<string,mixed>>
	 */
	public static function listLinks(string $userId): array
	{
		$stmt = Database::act()->prepare('SELECT * FROM link WHERE user_id = ? ORDER BY updated_at DESC');
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 公開リンクの検索（V1 Link.php の search 相当）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function searchLinks(string $q): array
	{
		$keyword = '%' . $q . '%';
		$stmt = Database::act()->prepare('SELECT * FROM link WHERE open = 1 AND(name LIKE ? OR url LIKE ?) ORDER BY updated_at DESC');
		$stmt->execute([$keyword, $keyword]);
		$links = $stmt->fetchAll();
		if (!is_array($links) || $links === []) {
			return [];
		}

		$userIds = array_values(array_unique(array_column($links, 'user_id')));
		$userData = [];
		if ($userIds !== []) {
			$placeholders = implode(',', array_fill(0, count($userIds), '?'));
			$stmtUser = Database::act()->prepare('SELECT id,user_id,name FROM users WHERE id IN(' . $placeholders . ')');
			$stmtUser->execute($userIds);
			foreach ($stmtUser->fetchAll() as $u) {
				$userData[(string) $u['id']] = $u;
			}
		}

		foreach ($links as &$link) {
			$u = $userData[(string) $link['user_id']] ?? null;
			if ($u !== null) {
				$visibility = self::visibilityFlags((string) $u['id']);
				$hidden = ($visibility & 14) === 14;
				// 表示名は JS の innerHTML に挿入されるためエスケープする（V1 と同じ方針）
				$link['user_name'] = $hidden ? null : htmlspecialchars((string) $u['name'], ENT_QUOTES, 'UTF-8');
				$link['user_user_id'] = $hidden ? null : htmlspecialchars((string) $u['user_id'], ENT_QUOTES, 'UTF-8');
			} else {
				$link['user_name'] = null;
				$link['user_user_id'] = null;
			}
		}
		unset($link);

		return $links;
	}

	public static function addLink(string $id, string $userId, string $name, string $url, int $open): void
	{
		$stmt = Database::act()->prepare('INSERT INTO link(id,user_id,name,url,open) VALUES(?,?,?,?,?)');
		$stmt->execute([$id, $userId, $name, $url, $open]);
	}

	public static function updateLink(string $id, string $userId, string $name, string $url, int $open): void
	{
		$stmt = Database::act()->prepare('UPDATE link SET name = ?,url = ?,open = ?,updated_at = NOW() WHERE id = ? AND user_id = ?');
		$stmt->execute([$name, $url, $open, $id, $userId]);
	}

	public static function removeLink(string $id, string $userId): void
	{
		Database::act()->prepare('DELETE FROM link WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
	}

	/* ------------------------------------------------------------------
	 * favorite（お気に入り。data/account/{id}/favorite/{mapId} の空ファイル方式）
	 * ------------------------------------------------------------------ */

	public static function favoriteDir(string $userId): string
	{
		return content_path('account/' . $userId . '/favorite');
	}

	public static function isFavorite(string $userId, string $mapId): bool
	{
		if (!self::isValidMapId($mapId)) {
			return false;
		}
		return is_file(self::favoriteDir($userId) . '/' . $mapId);
	}

	public static function setFavorite(string $userId, string $mapId, bool $on): bool
	{
		if (!self::isValidMapId($mapId)) {
			return false;
		}
		$dir = self::favoriteDir($userId);
		if ($on) {
			if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
				return false;
			}
			return @touch($dir . '/' . $mapId);
		}
		$file = $dir . '/' . $mapId;
		if (is_file($file)) {
			return @unlink($file);
		}
		return true;
	}

	/**
	 * @return list<string>
	 */
	public static function getUserFavorites(string $userId): array
	{
		$dir = self::favoriteDir($userId);
		if (!is_dir($dir)) {
			return [];
		}
		$ids = array_map('basename', glob($dir . '/*') ?: []);
		return array_values(array_filter($ids, static fn (string $id): bool => self::isValidMapId($id)));
	}

	public static function getFavoriteCount(string $mapId): int
	{
		if (!self::isValidMapId($mapId)) {
			return 0;
		}
		$dir = content_path('account');
		if (!is_dir($dir)) {
			return 0;
		}
		$count = 0;
		foreach (glob($dir . '/*/favorite/' . $mapId) ?: [] as $file) {
			if (is_file($file)) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * 全ユーザーのお気に入り数を局ごとに集計する（トップの「人気局」用）。
	 *
	 * @return array<string,int>
	 */
	public static function favoriteCounts(): array
	{
		$dir = content_path('account');
		if (!is_dir($dir)) {
			return [];
		}
		$counts = [];
		foreach (glob($dir . '/*/favorite/*') ?: [] as $file) {
			if (!is_file($file)) {
				continue;
			}
			$mapId = basename($file);
			if (!self::isValidMapId($mapId)) {
				continue;
			}
			$counts[$mapId] = ($counts[$mapId] ?? 0) + 1;
		}
		return $counts;
	}

	/**
	 * お気に入り詳細表示用の放送局情報（map DB・読み取りのみ）。
	 *
	 * @param list<string> $ids
	 * @return list<array<string,mixed>>
	 */
	public static function findFavoriteMaps(array $ids): array
	{
		$ids = array_values(array_filter($ids, static fn (string $id): bool => self::isValidMapId($id)));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::map()->prepare('SELECT id, name, road_name, road_code, status FROM map WHERE id IN (' . $placeholders . ') ORDER BY name');
		$stmt->execute($ids);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 放送局の名前と道路コード（map DB・読み取りのみ）。
	 *
	 * @return array{name:string,road_code:string}|null
	 */
	public static function findMapSummary(string $mapId): ?array
	{
		if (!self::isValidMapId($mapId)) {
			return null;
		}
		$stmt = Database::map()->prepare('SELECT name, road_code FROM map WHERE id = ?');
		$stmt->execute([$mapId]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		return ['name' => (string) ($row['name'] ?? ''), 'road_code' => (string) ($row['road_code'] ?? '')];
	}

	/**
	 * 放送局の作成者（予備調査の作成者）を編集履歴から探す。
	 */
	public static function getStationCreator(string $mapId): ?string
	{
		if (!self::isValidMapId($mapId)) {
			return null;
		}
		$dbFile = content_path('detail/' . $mapId . '/edit.db');
		if (!is_file($dbFile)) {
			return null;
		}
		try {
			$pdo = new PDO('sqlite:' . $dbFile);
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$stmt = $pdo->prepare("SELECT user FROM edits WHERE type = 'create' ORDER BY id ASC LIMIT 1");
			$stmt->execute();
			$user = $stmt->fetchColumn();
			return $user !== false && $user !== null ? (string) $user : null;
		} catch (Throwable $e) {
			return null;
		}
	}

	/* ------------------------------------------------------------------
	 * profile_visibility
	 * ------------------------------------------------------------------ */

	public static function visibilityFlags(string $userId): int
	{
		$file = content_path('account/' . $userId . '/profile_visibility');
		return is_file($file) ? (int) @file_get_contents($file) : 0;
	}

	public static function setVisibilityFlags(string $userId, int $flags): bool
	{
		$dir = content_path('account/' . $userId);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		return @file_put_contents($dir . '/profile_visibility', (string) $flags) !== false;
	}

	/**
	 * map ID が UUID 形式か（パストラバーサル対策）。
	 */
	public static function isValidMapId(string $mapId): bool
	{
		return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $mapId) === 1;
	}
}
