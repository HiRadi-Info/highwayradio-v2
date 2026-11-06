<?php
declare(strict_types=1);

namespace App\Support;

/**
 * MySQL の ST_AsGeoJSON() の結果（LineString）を [lng, lat] 配列へ変換する。
 */
final class GeoLine
{
	/**
	 * @return list<array{0:float,1:float}>
	 */
	public static function parse(?string $geoJson, int $digits = 7): array
	{
		if ($geoJson === null || trim($geoJson) === '') {
			return [];
		}
		$data = json_decode($geoJson, true);
		if (!is_array($data)) {
			return [];
		}
		$coordinates = $data['coordinates'] ?? null;
		if (!is_array($coordinates)) {
			return [];
		}

		$result = [];
		foreach ($coordinates as $point) {
			if (!is_array($point) || count($point) < 2) {
				continue;
			}
			if (!is_numeric($point[0]) || !is_numeric($point[1])) {
				continue;
			}
			$result[] = [round((float) $point[0], $digits), round((float) $point[1], $digits)];
		}
		return $result;
	}

	/**
	 * GeoJSON の type / coordinates をそのまま array で返す（詳細ページの地図用）。
	 *
	 * @return array{type:string,coordinates:list<array{0:float,1:float}>}
	 */
	public static function geometry(?string $geoJson, int $digits = 7): array
	{
		return ['type' => 'LineString', 'coordinates' => self::parse($geoJson, $digits)];
	}
}
