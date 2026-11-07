<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\GeoLine;

/**
 * /api/detail 用の放送局・現地調査データ（V1 src/function.php の detailStation 相当）。
 */
final class StationApiRepository
{
	/**
	 * map テーブルの1行を API 形式（line_*_geojson を GeoJSON 配列に変換）で返す。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findStation(string $id): ?array
	{
		$sql = 'SELECT
				id, name, description, generation, generation2, generation_2, generation2_2,
				operator, road_code, road_name, pref,
				ST_AsGeoJSON(line_up) AS line_up_geojson,
				ST_AsGeoJSON(line_down) AS line_down_geojson,
				kp1, kp2, ic1, ic2, cable, move_id,
				data_status, status, `like`, updated_at, updated_at_map, started_at, closed_at
			FROM map WHERE id = ?';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		$row['line_up_geojson'] = GeoLine::geometry(isset($row['line_up_geojson']) ? (string) $row['line_up_geojson'] : null);
		$row['line_down_geojson'] = GeoLine::geometry(isset($row['line_down_geojson']) ? (string) $row['line_down_geojson'] : null);
		return $row;
	}

	/**
	 * 1局の現地調査一覧（/api/detail?type=all 用）。img/audio/ytbe は JSON 配列に変換する。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function surveysForStation(string $mapId): array
	{
		$stmt = Database::detail()->prepare(
			'SELECT id, user, date, ytbe, img, audio, memo FROM detail WHERE map = ? ORDER BY date DESC'
		);
		$stmt->execute([$mapId]);
		$rows = $stmt->fetchAll();
		if (!is_array($rows)) {
			return [];
		}
		return array_map(static function (array $row): array {
			$row['ytbe'] = json_decode((string) ($row['ytbe'] ?? '[]'), true) ?? [];
			$row['img'] = json_decode((string) ($row['img'] ?? '[]'), true) ?? [];
			$row['audio'] = json_decode((string) ($row['audio'] ?? '[]'), true) ?? [];
			return $row;
		}, $rows);
	}

	/**
	 * 現地調査1件（/api/detail?type=detail 用）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findSurvey(string $id): ?array
	{
		$stmt = Database::detail()->prepare(
			'SELECT id, map, user, img, audio, date, ytbe, memo FROM detail WHERE id = ?'
		);
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		if (!is_array($row)) {
			return null;
		}
		$row['ytbe'] = json_decode((string) ($row['ytbe'] ?? '[]'), true) ?? [];
		$row['img'] = json_decode((string) ($row['img'] ?? '[]'), true) ?? [];
		$row['audio'] = json_decode((string) ($row['audio'] ?? '[]'), true) ?? [];
		return $row;
	}
}
