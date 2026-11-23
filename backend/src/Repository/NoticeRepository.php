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

	/**
	 * ID で1件取得する（公開範囲を問わない。呼び出し側で for を判定する）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findAnyById(string $id): ?array
	{
		if ($id === '') {
			return null;
		}
		$stmt = Database::notice()->prepare('SELECT * FROM list WHERE id = ? LIMIT 1');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * /api/notice 用の一覧（V1 src/router/Api/Notice.php 相当）。
	 * title は V1 と同じく htmlspecialchars 済みで返す。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function apiList(string $for): array
	{
		$clause = self::forClause($for);
		$stmt = Database::notice()->prepare(
			'SELECT id, title, type, updated_at, user, `for` FROM list WHERE ' . $clause . ' ORDER BY updated_at DESC'
		);
		$stmt->execute();
		$rows = $stmt->fetchAll();
		if (!is_array($rows)) {
			return [];
		}
		foreach ($rows as &$row) {
			$row['title'] = htmlspecialchars((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8');
		}
		unset($row);
		return $rows;
	}

	/**
	 * /api/notice?id=... 用の1件取得（V1 src/router/Api/Notice.php 相当）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function apiFind(string $id, string $for): ?array
	{
		$clause = self::forClause($for);
		$stmt = Database::notice()->prepare('SELECT * FROM list WHERE id = ? AND ' . $clause . ' LIMIT 1');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		$row['title'] = htmlspecialchars((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8');
		return $row;
	}

	/**
	 * 通知の公開範囲（act / normal / all）を SQL 条件にする。
	 */
	public static function forClause(string $for): string
	{
		return match ($for) {
			'act' => "(`for` = 'act' OR `for` = 'all')",
			'normal' => "(`for` = 'normal' OR `for` = 'all')",
			default => '1=1',
		};
	}
}
