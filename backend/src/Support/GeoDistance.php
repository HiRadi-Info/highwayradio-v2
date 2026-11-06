<?php
declare(strict_types=1);

namespace App\Support;

/**
 * ライン座標の距離計算。
 * V1 src/function.php の calculateLineDistance() / haversineDistance() / formatDistance() を移植する。
 */
final class GeoDistance
{
	/**
	 * ライン座標（[lng, lat] の配列）の総距離（メートル）を返す。
	 *
	 * @param list<array{0:float,1:float}> $coords
	 */
	public static function lineDistance(array $coords): ?float
	{
		if (count($coords) < 2) {
			return null;
		}
		$total = 0.0;
		$count = count($coords);
		for ($i = 1; $i < $count; $i++) {
			$total += self::haversine(
				(float) $coords[$i - 1][1],
				(float) $coords[$i - 1][0],
				(float) $coords[$i][1],
				(float) $coords[$i][0],
			);
		}
		return round($total, 1);
	}

	public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
	{
		$earthRadius = 6371000.0;
		$dLat = deg2rad($lat2 - $lat1);
		$dLng = deg2rad($lng2 - $lng1);
		$a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
		$c = 2 * atan2(sqrt($a), sqrt(1 - $a));
		return $earthRadius * $c;
	}

	/**
	 * メートルを表示用文字列にする（V1 formatDistance 相当）。
	 */
	public static function formatDistance(?float $meters): ?string
	{
		if ($meters === null) {
			return null;
		}
		if ($meters >= 1000) {
			return round($meters / 1000, 2) . ' km';
		}
		return round($meters, 0) . ' m';
	}

	/**
	 * 上り線・下り線の距離から表示用の信頼済み HTML を作る。
	 *
	 * @param list<array{0:float,1:float}> $lineUp
	 * @param list<array{0:float,1:float}> $lineDown
	 */
	public static function distanceText(array $lineUp, array $lineDown): string
	{
		$up = self::formatDistance(self::lineDistance($lineUp));
		$down = self::formatDistance(self::lineDistance($lineDown));
		if ($up !== null && $down !== null) {
			return '<strong>上り線</strong>: ' . e($up) . ' / <strong>下り線</strong>: ' . e($down);
		}
		if ($up !== null) {
			return '<strong>上り線</strong>: ' . e($up);
		}
		if ($down !== null) {
			return '<strong>下り線</strong>: ' . e($down);
		}
		return '距離データなし';
	}

	/**
	 * ライン中央付近の座標（[lat, lng]）を返す。座標が無ければ null。
	 *
	 * @param list<array{0:float,1:float}> $lineUp
	 * @param list<array{0:float,1:float}> $lineDown
	 * @return array{0:float,1:float}|null
	 */
	public static function center(array $lineUp, array $lineDown): ?array
	{
		$coords = $lineUp !== [] ? $lineUp : $lineDown;
		if ($coords === []) {
			return null;
		}
		$mid = $coords[(int) floor(count($coords) / 2)];
		return [(float) $mid[1], (float) $mid[0]];
	}
}
