<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\GeoDistance;
use App\View\View;

/**
 * GPS記録詳細（V1 src/router/Gps.php 相当・公開ページ）。
 */
final class GpsController
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

	#[Route('/gps/{id}', name: 'gps', methods: ['GET'])]
	public function show(Request $request, string $id): Response
	{
		if (preg_match(self::UUID_PATTERN, $id) !== 1) {
			throw new RouteNotFoundException('GPS記録が見つかりません: ' . $id);
		}

		$row = DetailRepository::gpsReport($id);
		if ($row === null) {
			throw new RouteNotFoundException('GPS記録が見つかりません: ' . $id);
		}

		$mapId = (string) $row['map'];
		$stations = StationRepository::findSummariesByIds([$mapId]);
		$station = $stations[$mapId] ?? null;
		$stationName = $station !== null ? (string) $station['name'] : '不明な局';
		$roadName = $station !== null ? (string) $station['road_name'] : '高速道路';
		$roadCode = $station !== null ? (string) $station['road_code'] : '';
		$detailId = $station !== null
			? ($roadCode !== '' ? $roadCode . '-' . $stationName : $mapId)
			: $mapId;

		$points = json_decode((string) ($row['points'] ?? '[]'), true);
		$coords = [];
		foreach (is_array($points) ? $points : [] as $point) {
			if (!is_array($point) || !isset($point['lat'], $point['lng'])) {
				continue;
			}
			$coords[] = [(float) $point['lng'], (float) $point['lat']];
		}

		$distance = GeoDistance::lineDistance($coords);
		$distanceText = $distance !== null && $distance > 0 ? (GeoDistance::formatDistance($distance) ?? '距離データなし') : '距離データなし';

		$googleMapsUrl = 'https://www.google.com/maps/';
		if (count($coords) >= 2) {
			$start = $coords[0];
			$end = $coords[count($coords) - 1];
			$googleMapsUrl = 'https://www.google.com/maps/dir/' . $start[1] . ',' . $start[0] . '/' . $end[1] . ',' . $end[0] . '/';
		} elseif (count($coords) === 1) {
			$start = $coords[0];
			$googleMapsUrl = 'https://www.google.com/maps/?q=' . $start[1] . ',' . $start[0];
		}

		$startedAt = (string) ($row['started_at'] ?? '');
		$endedAt = (string) ($row['ended_at'] ?? '');
		$createdAt = (string) ($row['created_at'] ?? '');

		return View::render('pages/gps', [
			'title' => 'GPS記録 - ' . $stationName . '局',
			'record' => [
				'id' => (string) $row['id'],
				'station_name' => $stationName,
				'station_url' => url('detail', ['id' => $detailId]),
				'road_code' => $roadCode,
				'road_name' => $roadName,
				'heard' => (int) $row['heard'],
				'started_at' => $startedAt !== '' ? $startedAt : '—',
				'ended_at' => $endedAt !== '' ? $endedAt : '—',
				'point_count' => (int) $row['point_count'],
				'distance_text' => $distanceText,
				'created_at' => $createdAt !== '' ? $createdAt : '—',
				'points_json' => json_encode($coords, JSON_UNESCAPED_SLASHES) ?: '[]',
				'google_maps_url' => $googleMapsUrl,
			],
		]);
	}
}
