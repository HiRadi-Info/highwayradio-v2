<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

/**
 * モバイルアプリ用 API（/api/mobile/*）の DB アクセス。
 * V1 src/router/Api/Mobile.php の SQL を移植したもの。
 * 書き込み先は V2 複製 DB（highwayradio_detail_v2）のみ。
 */
final class MobileRepository
{
	/**
	 * 全局一覧（オフライン検索・GPS判定用）。V1 Mobile::listStations と同じ列。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function stations(): array
	{
		$sql = 'SELECT id, name, description, operator, road_code, road_name, pref,'
			. ' ST_AsGeoJSON(line_up) AS line_up_geojson,'
			. ' ST_AsGeoJSON(line_down) AS line_down_geojson,'
			. ' kp1, kp2, ic1, ic2, cable, move_id, data_status, status,'
			. ' generation, generation2, generation_2, generation2_2,'
			. ' started_at, closed_at, updated_at_map, updated_at'
			. ' FROM map ORDER BY road_code, name';
		$rows = Database::map()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 現地調査数・画像数・サムネイルを一括取得する（V1 と同じ集計）。
	 *
	 * @param list<string> $mapIds
	 * @return array<string,array{cnt:int,img:int,first_img:string}>
	 */
	public static function stationStats(array $mapIds): array
	{
		$stats = [];
		if ($mapIds === []) {
			return $stats;
		}
		$placeholders = implode(',', array_fill(0, count($mapIds), '?'));
		$sql = "SELECT map,"
			. " COUNT(*) AS cnt,"
			. " COALESCE(SUM(CASE WHEN img IS NOT NULL THEN JSON_LENGTH(img, '$') ELSE 0 END), 0) AS img_cnt,"
			. " MAX(idx_first_img) AS first_img"
			. " FROM ("
			. "   SELECT d.map, d.img,"
			. "     JSON_UNQUOTE(JSON_EXTRACT(d.img, '$[0]')) AS idx_first_img"
			. "   FROM detail d WHERE d.map IN ($placeholders)"
			. " ) t GROUP BY map";
		$stmt = Database::detail()->prepare($sql);
		$stmt->execute($mapIds);
		foreach ($stmt->fetchAll() as $row) {
			$stats[(string) $row['map']] = [
				'cnt' => (int) $row['cnt'],
				'img' => (int) $row['img_cnt'],
				'first_img' => (string) ($row['first_img'] ?? ''),
			];
		}
		return $stats;
	}

	/**
	 * 放送局が存在するか。
	 */
	public static function mapExists(string $mapId): bool
	{
		$stmt = Database::map()->prepare('SELECT id FROM map WHERE id = ?');
		$stmt->execute([$mapId]);
		return $stmt->fetch() !== false;
	}

	/* ------------------------------------------------------------------
	 * GPS トラック（gps_report）
	 * ------------------------------------------------------------------ */

	/**
	 * GPS トラックを保存する。
	 *
	 * @param list<array{lat:float,lng:float,ts:int|null,acc:int|null}> $points
	 */
	public static function gpsInsert(
		string $id,
		string $mapId,
		string $userId,
		int $heard,
		string $startedAt,
		string $endedAt,
		array $points,
		string $transcript,
	): void {
		$stmt = Database::detail()->prepare(
			'INSERT INTO gps_report'
			. ' (id, map, user, heard, started_at, ended_at, points, point_count, transcript, created_at)'
			. ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
		);
		$stmt->execute([
			$id,
			$mapId,
			$userId,
			$heard,
			$startedAt,
			$endedAt,
			(string) json_encode($points, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			count($points),
			$transcript !== '' ? $transcript : null,
		]);
	}

	/**
	 * 自分宛ての GPS トラック一覧（新しい順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function gpsList(string $userId, int $limit): array
	{
		$limit = max(1, min($limit, 1000));
		$stmt = Database::detail()->prepare(
			'SELECT id, map, heard, started_at, ended_at, point_count, created_at'
			. ' FROM gps_report WHERE user = ? ORDER BY created_at DESC LIMIT ' . $limit
		);
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 自分の GPS トラックを削除する。
	 */
	public static function gpsDelete(string $id, string $userId): void
	{
		$stmt = Database::detail()->prepare('DELETE FROM gps_report WHERE id = ? AND user = ?');
		$stmt->execute([$id, $userId]);
	}

	/* ------------------------------------------------------------------
	 * 通過実績のユーザー名解決
	 * ------------------------------------------------------------------ */

	/**
	 * 公開プロフィールのユーザー名を引く（status 0/1 のみ）。
	 *
	 * @param list<string> $ids
	 * @return array<string,array{user_id:string,name:string}>
	 */
	public static function passUsers(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::act()->prepare(
			'SELECT id, user_id, name, status FROM users WHERE id IN (' . $placeholders . ') AND status IN (0,1)'
		);
		$stmt->execute($ids);
		$users = [];
		foreach ($stmt->fetchAll() as $row) {
			$users[(string) $row['id']] = [
				'user_id' => (string) $row['user_id'],
				'name' => (string) $row['name'],
			];
		}
		return $users;
	}

	/* ------------------------------------------------------------------
	 * お知らせ（notice.list）
	 * ------------------------------------------------------------------ */

	/**
	 * お知らせ一覧（新しい順・最大50件）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function notices(bool $loggedIn, int $limit = 50): array
	{
		$limit = max(1, min($limit, 100));
		$stmt = Database::notice()->query(
			'SELECT id, title, type, content, ' . self::forColumn() . ', updated_at FROM list WHERE ' . self::noticeForClause($loggedIn)
			. ' ORDER BY updated_at DESC LIMIT ' . $limit
		);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * お知らせ1件。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findNotice(string $id, bool $loggedIn): ?array
	{
		$stmt = Database::notice()->prepare(
			'SELECT id, title, type, content, ' . self::forColumn() . ', updated_at FROM list WHERE id = ? AND ' . self::noticeForClause($loggedIn)
		);
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 既読にできるお知らせ（act/all のみ）か。
	 */
	public static function noticeExistsForRead(string $id): bool
	{
		$stmt = Database::notice()->prepare('SELECT id FROM list WHERE id = ? AND ' . self::forColumn() . ' IN (?, ?)');
		$stmt->execute([$id, 'act', 'all']);
		return $stmt->fetch() !== false;
	}

	/**
	 * お知らせの公開範囲（V1 noticeForClause 相当）。
	 */
	private static function noticeForClause(bool $loggedIn): string
	{
		$column = self::forColumn();
		return $loggedIn ? $column . " IN ('act','normal','all')" : $column . " IN ('normal','all')";
	}

	/**
	 * 予約語 for を識別子として参照する。
	 */
	private static function forColumn(): string
	{
		return '`for`';
	}
}
