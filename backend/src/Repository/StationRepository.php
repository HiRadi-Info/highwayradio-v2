<?php
declare(strict_types=1);

namespace App\Repository;

use App\Data\PrefData;
use App\Database\Database;
use App\Support\GeoDistance;
use App\Support\GeoLine;
use PDO;

/**
 * map テーブルの読み取り専用リポジトリ。
 * SQL はすべてプリペアドステートメントで実行する（書き込みは行わない）。
 */
final class StationRepository
{
	/**
	 * 今日のトピック局（V1 getTopicStation 相当）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function topicStation(): ?array
	{
		$seed = (int) date('Ymd');
		$sql = 'SELECT id, name, road_name, road_code, pref, status, operator, description FROM map'
			. ' ORDER BY RAND(' . $seed . ') LIMIT 1';
		$row = Database::map()->query($sql)->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 詳細ページ用の1局を取得する（geometry は GeoJSON 文字列）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findById(string $id): ?array
	{
		return self::findDetail('id = ?', [$id]);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findByRoadCodeAndName(string $roadCode, string $name): ?array
	{
		return self::findDetail('road_code = ? AND name = ?', [$roadCode, $name]);
	}

	/**
	 * @param list<scalar> $params
	 * @return array<string,mixed>|null
	 */
	private static function findDetail(string $where, array $params): ?array
	{
		$sql = 'SELECT id, name, description, operator, road_code, road_name, pref, kp1, kp2, ic1, ic2, cable, move_id,'
			. ' generation, generation2, generation_2, generation2_2, data_status, status, `like` AS like_count, updated_at, updated_at_map, started_at, closed_at,'
			. ' ST_AsGeoJSON(line_up) AS line_up_geojson, ST_AsGeoJSON(line_down) AS line_down_geojson'
			. ' FROM map WHERE ' . $where . ' LIMIT 1';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute($params);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 移管先（move_id）の局を取得する。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findMoveTarget(string $id): ?array
	{
		$stmt = Database::map()->prepare('SELECT id, name, road_code FROM map WHERE id = ? LIMIT 1');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * /api/map/stations 用の全件（GeoJSON 付き）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function allForMap(): array
	{
		$sql = 'SELECT id, name, road_code, road_name, operator, status, pref, description, updated_at,'
			. ' ST_AsGeoJSON(line_up) AS line_up_geojson, ST_AsGeoJSON(line_down) AS line_down_geojson'
			. ' FROM map ORDER BY road_code, name';
		$rows = Database::map()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 指定地点から近い局を最大 $limit 件返す（V1 /api/map の nearby 相当）。
	 * ラインの始点・終点の中点までの距離が小さい順。現在表示中の局は除外する。
	 *
	 * @return list<array<string,mixed>> 各行 + distance_m(float)
	 */
	public static function nearby(float $lat, float $lng, string $excludeId = '', int $limit = 4): array
	{
		$limit = max(1, min(20, $limit));

		$sql = 'SELECT id, name, road_code, road_name, operator, status, pref,'
			. ' ST_AsGeoJSON(line_up) AS line_up_geojson, ST_AsGeoJSON(line_down) AS line_down_geojson'
			. ' FROM map';
		$params = [];
		if ($excludeId !== '') {
			$sql .= ' WHERE id <> ?';
			$params[] = $excludeId;
		}

		$stmt = Database::map()->prepare($sql);
		$stmt->execute($params);
		$rows = $stmt->fetchAll();
		if (!is_array($rows)) {
			return [];
		}

		$scored = [];
		foreach ($rows as $row) {
			$midpoints = self::lineMidpoints(
				$row['line_up_geojson'] ?? null,
				$row['line_down_geojson'] ?? null,
			);
			if ($midpoints === []) {
				continue;
			}

			$distance = null;
			foreach ($midpoints as $midpoint) {
				$candidate = GeoDistance::haversine($lat, $lng, (float) $midpoint[1], (float) $midpoint[0]);
				if ($distance === null || $candidate < $distance) {
					$distance = $candidate;
				}
			}
			if ($distance === null) {
				continue;
			}
			$row['distance_m'] = $distance;
			$scored[] = $row;
		}

		usort($scored, static fn (array $a, array $b): int => $a['distance_m'] <=> $b['distance_m']);

		return array_slice($scored, 0, $limit);
	}

	/**
	 * 上り線・下り線それぞれの始点・終点の中点 [lng,lat] を返す。
	 *
	 * @return list<array{0:float,1:float}>
	 */
	private static function lineMidpoints(?string $upGeoJson, ?string $downGeoJson): array
	{
		$midpoints = [];
		foreach ([$upGeoJson, $downGeoJson] as $geoJson) {
			$coordinates = GeoLine::parse($geoJson);
			$count = count($coordinates);
			if ($count === 0) {
				continue;
			}
			$first = $coordinates[0];
			$last = $coordinates[$count - 1];
			$midpoints[] = [
				((float) $first[0] + (float) $last[0]) / 2,
				((float) $first[1] + (float) $last[1]) / 2,
			];
		}
		return $midpoints;
	}

	/**
	 * サイトマップ用の一覧。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function allForSitemap(): array
	{
		$rows = Database::map()->query('SELECT id, name, road_code, updated_at FROM map ORDER BY updated_at DESC')->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 検索（V1 searchStations 相当）。名前・道路・ナンバリング・説明などを対象にする。
	 *
	 * @param list<int>    $statuses  status IN (...) の絞り込み（空ならフィルタなし）
	 * @param list<string> $operators operator IN (...) の絞り込み（空ならフィルタなし）
	 * @param string       $logic     'and' | 'or'（複数キーワードの結合方法）
	 * @return array{total:int,page:int,page_count:int,rows:list<array<string,mixed>>}
	 */
	public static function search(
		string $q,
		?int $pref,
		int $page,
		int $perPage = 20,
		array $statuses = [],
		array $operators = [],
		string $logic = 'and',
	): array
	{
		$perPage = max(1, $perPage);
		$page = max(1, $page);
		$where = [];
		$params = [];
		$plainKeywords = [];

		if ($pref !== null && $pref >= 1 && $pref <= 47) {
			$where[] = 'pref = ?';
			$params[] = $pref;
		}

		$validStatuses = [];
		foreach ($statuses as $status) {
			if (!is_numeric($status)) {
				continue;
			}
			$statusInt = (int) $status;
			if (in_array($statusInt, [-2, -1, 0, 1, 2, 3], true)) {
				$validStatuses[] = $statusInt;
			}
		}
		$validStatuses = array_values(array_unique($validStatuses));
		if ($validStatuses !== []) {
			$where[] = 'status IN (' . implode(',', array_fill(0, count($validStatuses), '?')) . ')';
			foreach ($validStatuses as $statusInt) {
				$params[] = $statusInt;
			}
		}

		$validOperators = [];
		foreach ($operators as $operator) {
			if (!is_scalar($operator)) {
				continue;
			}
			$operator = trim((string) $operator);
			if ($operator !== '') {
				$validOperators[] = $operator;
			}
		}
		$validOperators = array_values(array_unique($validOperators));
		if ($validOperators !== []) {
			$where[] = 'operator IN (' . implode(',', array_fill(0, count($validOperators), '?')) . ')';
			foreach ($validOperators as $operator) {
				$params[] = $operator;
			}
		}

		$q = trim($q);
		if ($q !== '') {
			$searchColumns = ['name', 'road_name', 'road_code', 'operator', 'kp1', 'kp2', 'ic1', 'ic2', 'pref', 'generation', 'generation2', 'generation_2', 'generation2_2', 'description'];
			$columnAliases = [
				'pref' => 'pref',
				'gen' => 'generation',
				'gen2' => 'generation2',
				'gen_2' => 'generation_2',
				'gen2_2' => 'generation2_2',
				'status' => 'status',
				'op' => 'operator',
				'road' => 'road_name',
				'code' => 'road_code',
				'kp' => 'kp1',
				'kp1' => 'kp1',
				'kp2' => 'kp2',
				'ic' => 'ic1',
				'ic1' => 'ic1',
				'ic2' => 'ic2',
			];

			$keywords = preg_split('~[ \x{3000}]+~u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
			$keywordGroups = [];

			foreach ($keywords as $keyword) {
				if (preg_match('~^([a-zA-Z0-9_]+):(.+)$~', $keyword, $match) === 1) {
					$alias = strtolower($match[1]);
					$value = $match[2];
					if (!isset($columnAliases[$alias])) {
						continue;
					}
					$column = $columnAliases[$alias];
					if ($column === 'pref') {
						if (is_numeric($value) && PrefData::name((int) $value) !== null) {
							$keywordGroups[] = 'pref = ?';
							$params[] = (int) $value;
						} else {
							$matchedIds = [];
							foreach (PrefData::all() as $id => $name) {
								if (mb_stripos($name, $value) !== false) {
									$matchedIds[] = $id;
								}
							}
							if ($matchedIds !== []) {
								$keywordGroups[] = 'pref IN (' . implode(',', array_fill(0, count($matchedIds), '?')) . ')';
								foreach ($matchedIds as $id) {
									$params[] = $id;
								}
							} else {
								$likes = [];
								foreach ($searchColumns as $columnName) {
									$likes[] = $columnName . ' LIKE ?';
									$params[] = '%' . $keyword . '%';
								}
								$keywordGroups[] = '(' . implode(' OR ', $likes) . ')';
							}
						}
					} else {
						$keywordGroups[] = $column . ' LIKE ?';
						$params[] = '%' . $value . '%';
					}
				} else {
					$plainKeywords[] = $keyword;
					$likes = [];
					foreach ($searchColumns as $columnName) {
						$likes[] = $columnName . ' LIKE ?';
						$params[] = '%' . $keyword . '%';
					}
					$keywordGroups[] = '(' . implode(' OR ', $likes) . ')';
				}
			}

			if ($keywordGroups !== []) {
				$separator = $logic === 'or' ? ' OR ' : ' AND ';
				$where[] = '(' . implode($separator, $keywordGroups) . ')';
			}
		}

		$pdo = Database::map();

		$countSql = 'SELECT COUNT(*) FROM map';
		if ($where !== []) {
			$countSql .= ' WHERE ' . implode(' AND ', $where);
		}
		$stmt = $pdo->prepare($countSql);
		$stmt->execute($params);
		$total = (int) $stmt->fetchColumn();

		$pageCount = max(1, (int) ceil($total / $perPage));
		$page = min($page, $pageCount);
		$offset = ($page - 1) * $perPage;

		$orderBy = [];
		$orderParams = [];
		if ($plainKeywords !== []) {
			$primary = $plainKeywords[0];
			$orderBy[] = 'CASE WHEN name = ? THEN 0 WHEN name LIKE ? THEN 1 WHEN name LIKE ? THEN 2 ELSE 3 END ASC';
			$orderParams[] = $primary;
			$orderParams[] = $primary . '%';
			$orderParams[] = '%' . $primary . '%';
		}
		$orderBy[] = 'road_code';
		$orderBy[] = 'name';

		$sql = 'SELECT id, name, road_name, road_code, pref, status, operator FROM map';
		if ($where !== []) {
			$sql .= ' WHERE ' . implode(' AND ', $where);
		}
		$sql .= ' ORDER BY ' . implode(', ', $orderBy) . ' LIMIT ' . $perPage . ' OFFSET ' . $offset;

		$stmt = $pdo->prepare($sql);
		$stmt->execute(array_merge($params, $orderParams));
		$rows = $stmt->fetchAll();

		return [
			'total' => $total,
			'page' => $page,
			'page_count' => $pageCount,
			'rows' => is_array($rows) ? $rows : [],
		];
	}

	/**
	 * 都道府県ごとの調査状況（prefSurveyStatus の入力）。
	 * map と detail は別DBなので PHP 側で集計する。
	 *
	 * @return array<int,array{total:int,checked:int,survey:int,img:int,audio:int,last_update:?string}>
	 */
	public static function prefStats(): array
	{
		$mapRows = Database::map()->query('SELECT id, pref, updated_at FROM map')->fetchAll();
		$prefById = [];
		$stats = [];
		foreach ($mapRows as $row) {
			if ($row['pref'] === null) {
				continue;
			}
			$pref = (int) $row['pref'];
			if (!isset($stats[$pref])) {
				$stats[$pref] = ['total' => 0, 'checked' => 0, 'survey' => 0, 'img' => 0, 'audio' => 0, 'last_update' => null];
			}
			$stats[$pref]['total']++;
			$prefById[(string) $row['id']] = $pref;
			$updated = (string) ($row['updated_at'] ?? '');
			if ($updated !== '' && ($stats[$pref]['last_update'] === null || $updated > $stats[$pref]['last_update'])) {
				$stats[$pref]['last_update'] = $updated;
			}
		}

		$detailSql = "SELECT map, COUNT(*) AS survey, COALESCE(SUM(JSON_LENGTH(img, '$')), 0) AS img_count,"
			. " COALESCE(SUM(JSON_LENGTH(audio, '$')), 0) AS audio_count, MAX(updated_at) AS last_update"
			. ' FROM detail GROUP BY map';
		$detailRows = Database::detail()->query($detailSql)->fetchAll();
		foreach ($detailRows as $row) {
			$pref = $prefById[(string) $row['map']] ?? null;
			if ($pref === null || !isset($stats[$pref])) {
				continue;
			}
			$stats[$pref]['checked']++;
			$stats[$pref]['survey'] += (int) $row['survey'];
			$stats[$pref]['img'] += (int) $row['img_count'];
			$stats[$pref]['audio'] += (int) $row['audio_count'];
			$updated = (string) ($row['last_update'] ?? '');
			if ($updated !== '' && ($stats[$pref]['last_update'] === null || $updated > $stats[$pref]['last_update'])) {
				$stats[$pref]['last_update'] = $updated;
			}
		}

		return $stats;
	}

	/**
	 * 局の総数（稼働状況パネル用）。
	 */
	public static function countAll(): int
	{
		return (int) Database::map()->query('SELECT COUNT(*) FROM map')->fetchColumn();
	}

	/**
	 * 更新が新しい局（予備調査更新パネル用）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function latestUpdated(int $limit = 5): array
	{
		$limit = max(1, min(50, $limit));
		$sql = 'SELECT id, name, road_code, road_name, status, updated_at FROM map ORDER BY updated_at DESC LIMIT ' . $limit;
		$rows = Database::map()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 人気局ランキング用の全件（いいね数・ステータス付き）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function rankingRows(): array
	{
		$sql = 'SELECT id, name, road_code, road_name, status, pref, `like` AS like_count, updated_at FROM map';
		$rows = Database::map()->query($sql)->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 複数局の概要（名前・道路コード・ステータス）をまとめて取得する。
	 *
	 * @param list<string> $ids
	 * @return array<string,array{id:string,name:string,road_code:string,road_name:string,status:int}>
	 */
	public static function findSummariesByIds(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::map()->prepare('SELECT id, name, road_code, road_name, status FROM map WHERE id IN (' . $placeholders . ')');
		$stmt->execute($ids);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['id']] = [
				'id' => (string) $row['id'],
				'name' => (string) $row['name'],
				'road_code' => (string) ($row['road_code'] ?? ''),
				'road_name' => (string) ($row['road_name'] ?? ''),
				'status' => (int) ($row['status'] ?? 0),
			];
		}
		return $result;
	}

	/**
	 * 詳細ページの URL 用 ID（UUID または 道路コード-局名）から1局を解決する。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findByDetailId(string $id): ?array
	{
		$id = trim($id);
		if ($id === '') {
			return null;
		}
		if (preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i', $id) === 1) {
			return self::findById($id);
		}

		// 道路コードにハイフンを含む場合があるため、全分割位置を試す
		$offset = 0;
		while (($position = strpos($id, '-', $offset)) !== false) {
			$roadCode = substr($id, 0, $position);
			$name = substr($id, $position + 1);
			if ($roadCode !== '' && $name !== '') {
				$station = self::findByRoadCodeAndName($roadCode, $name);
				if ($station !== null) {
					return $station;
				}
			}
			$offset = $position + 1;
		}
		return null;
	}
}
