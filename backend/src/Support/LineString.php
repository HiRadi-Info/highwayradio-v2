<?php
declare(strict_types=1);

namespace App\Support;

/**
 * ライン座標（[lng, lat]）と GeoJSON の変換。
 * V1 src/function.php の buildLineString() / roundGeoJsonCoords() を移植する。
 */
final class LineString
{
	/**
	 * 座標配列から MySQL の LINESTRING 文字列を作る（V1 buildLineString 相当）。
	 * 2点未満・不正な要素が混ざる場合は null（V1 と同じ）。
	 *
	 * @param mixed $coords [["lat"=>..,"lng"=>..], ...]
	 */
	public static function build(mixed $coords): ?string
	{
		if (!is_array($coords) || $coords === [] || count($coords) < 2) {
			return null;
		}

		$points = [];
		foreach ($coords as $coord) {
			if (!is_array($coord) || !isset($coord['lat'], $coord['lng'])) {
				return null;
			}
			$lat = $coord['lat'];
			$lng = $coord['lng'];
			if (!is_numeric($lat) || !is_numeric($lng)) {
				return null;
			}
			$lat = (float) $lat;
			$lng = (float) $lng;
			// 緯度経度の範囲チェック（日本周辺の合理的な範囲に丸める）
			$lat = max(-90.0, min(90.0, $lat));
			$lng = max(-180.0, min(180.0, $lng));
			$points[] = sprintf('%.7f %.7f', $lng, $lat);
		}

		return 'LINESTRING(' . implode(',', $points) . ')';
	}

	/**
	 * GeoJSON(LineString) の座標を丸める（V1 roundGeoJsonCoords 相当）。
	 *
	 * json_encode の設定次第では 139.957470000000000709… のような長大な小数になるため、
	 * ライン座標は常に 7 桁程度で返す。
	 */
	public static function roundGeoJsonCoords(mixed $geojson, int $digits = 7): mixed
	{
		if (is_object($geojson)) {
			$geojson = (array) $geojson;
		}
		if (!is_array($geojson) || !is_array($geojson['coordinates'] ?? null)) {
			return $geojson;
		}
		foreach ($geojson['coordinates'] as $i => $point) {
			if (!is_array($point)) {
				continue;
			}
			foreach ($point as $j => $value) {
				if (is_numeric($value)) {
					$geojson['coordinates'][$i][$j] = round((float) $value, $digits);
				}
			}
		}
		return $geojson;
	}
}
