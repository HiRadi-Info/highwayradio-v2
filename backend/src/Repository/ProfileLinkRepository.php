<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\ProfileLinkVerifier;
use App\Support\Uuid;
use Throwable;

/**
 * プロフィール専用リンク（profile_link テーブル。act DB・V1 と共通）。
 * 「リンク共有」（既存の link テーブル）とは別物。1ユーザー最大5件。
 *
 * テーブルは初回アクセス時に CREATE TABLE IF NOT EXISTS で遅延生成する
 * （NotificationRepository::ensureTable() と同じ「static bool 済みフラグ」方式）。
 */
final class ProfileLinkRepository
{
	/** プロフィールに登録できるリンクの最大件数 */
	public const MAX_LINKS = 5;

	/** このリクエスト内でテーブル作成が成功したか */
	private static bool $tableEnsured = false;

	/** テーブル作成を試みて失敗したか（毎回 CREATE TABLE を投げない） */
	private static bool $tableFailed = false;

	/**
	 * profile_link テーブルが無ければ作る。失敗時は error_log のみ。
	 */
	public static function ensureTable(): void
	{
		if (self::$tableEnsured || self::$tableFailed) {
			return;
		}
		try {
			Database::act()->exec(
				'CREATE TABLE IF NOT EXISTS profile_link (
					id CHAR(36) NOT NULL,
					user CHAR(36) NOT NULL,
					name VARCHAR(50) NOT NULL,
					url VARCHAR(2048) NOT NULL,
					sort INT NOT NULL DEFAULT 0,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY (id),
					KEY idx_user (user, sort)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
			);
			self::$tableEnsured = true;
		} catch (Throwable $e) {
			self::$tableFailed = true;
			error_log('ProfileLinkRepository::ensureTable: ' . $e->getMessage());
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
	 * プロフィールに表示するリンク一覧（sort 順・最大5件）。
	 *
	 * 値は DB の生データを返す（XSS 対策はビュー側の e() で行う）。
	 * verified は rel="me" の本人確認キャッシュ（未確認・キャッシュ無しは false）。
	 *
	 * @return list<array{id:string,name:string,url:string,host:string,verified:bool}>
	 */
	public static function forUser(string $userId): array
	{
		if (!Uuid::isValid($userId) || !self::isReady()) {
			return [];
		}
		try {
			$stmt = Database::act()->prepare(
				'SELECT id, name, url FROM profile_link WHERE user = ? ORDER BY sort ASC, created_at ASC, id ASC LIMIT ' . self::MAX_LINKS
			);
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();
		} catch (Throwable $e) {
			error_log('ProfileLinkRepository::forUser: ' . $e->getMessage());
			return [];
		}
		if (!is_array($rows)) {
			return [];
		}
		$links = [];
		foreach ($rows as $row) {
			$url = (string) ($row['url'] ?? '');
			$links[] = [
				'id' => (string) ($row['id'] ?? ''),
				'name' => (string) ($row['name'] ?? ''),
				'url' => $url,
				'host' => self::hostOf($url),
				'verified' => false,
			];
		}
		if ($links === []) {
			return [];
		}
		// rel="me" の本人確認結果（保存時に更新されるキャッシュ）を付与する
		$statuses = ProfileLinkVerifier::statusForUser($userId, $links);
		if ($statuses !== []) {
			foreach ($links as $index => $link) {
				$hash = ProfileLinkVerifier::urlHash($link['url']);
				$links[$index]['verified'] = $statuses[$hash] ?? false;
			}
		}
		return $links;
	}

	/**
	 * リンクを全置換する（transaction: DELETE -> INSERT。sort は配列順）。
	 *
	 * @param list<array{name:string,url:string}> $links normalizeLinks() で検証済みのもの
	 */
	public static function replaceForUser(string $userId, array $links): bool
	{
		if (!Uuid::isValid($userId)) {
			return false;
		}
		$links = array_slice(array_values($links), 0, self::MAX_LINKS);
		if (!self::isReady()) {
			return false;
		}

		$pdo = Database::act();
		try {
			$pdo->beginTransaction();
			$delete = $pdo->prepare('DELETE FROM profile_link WHERE user = ?');
			$delete->execute([$userId]);
			$insert = $pdo->prepare(
				'INSERT INTO profile_link (id, user, name, url, sort, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
			);
			foreach ($links as $sort => $link) {
				$insert->execute([
					Uuid::v7(),
					$userId,
					mb_substr((string) $link['name'], 0, 50),
					mb_substr((string) $link['url'], 0, 2048),
					$sort,
				]);
			}
			$pdo->commit();
			return true;
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			error_log('ProfileLinkRepository::replaceForUser: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * 入力（JSON の links 配列）を検証・正規化する。
	 *
	 * code 0  成功
	 * code 10 件数超過（links_too_many）
	 * code 11 要素不正
	 *
	 * @return array{code:int,links:list<array{name:string,url:string}>}
	 */
	public static function normalizeLinks(mixed $raw): array
	{
		if (!is_array($raw)) {
			return ['code' => 11, 'links' => []];
		}
		$raw = array_values($raw);
		if (count($raw) > self::MAX_LINKS) {
			return ['code' => 10, 'links' => []];
		}

		$links = [];
		foreach ($raw as $item) {
			if (!is_array($item)) {
				return ['code' => 11, 'links' => []];
			}
			$name = is_string($item['name'] ?? null) ? trim((string) $item['name']) : '';
			$rawUrl = is_string($item['url'] ?? null) ? trim((string) $item['url']) : '';
			if ($name === '' || mb_strlen($name) > 50 || $rawUrl === '') {
				return ['code' => 11, 'links' => []];
			}

			// スキームが無ければ https:// を補完し、URL として妥当か検証する。
			$url = $rawUrl;
			if (preg_match('~^[a-z][a-z0-9+.\-]*://~i', $url) !== 1) {
				$url = 'https://' . ltrim($url, '/');
			}
			if (mb_strlen($url) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $url) === 1) {
				return ['code' => 11, 'links' => []];
			}
			if (filter_var($url, FILTER_VALIDATE_URL) === false) {
				return ['code' => 11, 'links' => []];
			}
			$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
			$host = (string) parse_url($url, PHP_URL_HOST);
			if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
				return ['code' => 11, 'links' => []];
			}

			$links[] = ['name' => $name, 'url' => $url];
		}

		return ['code' => 0, 'links' => $links];
	}

	/**
	 * URL のホスト名（表示用）。
	 */
	public static function hostOf(string $url): string
	{
		$host = parse_url($url, PHP_URL_HOST);
		return is_string($host) ? $host : '';
	}
}
