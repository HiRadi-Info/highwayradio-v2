<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Support\Dates;
use App\Support\GeoLine;
use Throwable;

/**
 * /api/map/stations の JSON API（docs/CONTRACT.md §6.3）。
 */
final class MapApiController
{
	#[Route('/api/map/stations', name: 'api.map.stations', methods: ['GET'])]
	public function stations(Request $request): Response
	{
		try {
			$rows = StationRepository::allForMap();
			$ids = [];
			foreach ($rows as $row) {
				$ids[] = (string) $row['id'];
			}
			$stats = DetailRepository::statsForMaps($ids);

			$data = [];
			foreach ($rows as $row) {
				$id = (string) $row['id'];
				$stationStats = $stats[$id] ?? ['survey' => 0, 'img' => 0, 'audio' => 0, 'thumbnail' => null];
				$data[] = [
					'id' => $id,
					'name' => (string) $row['name'],
					'road_code' => (string) ($row['road_code'] ?? ''),
					'road_name' => (string) ($row['road_name'] ?? ''),
					'operator' => (string) ($row['operator'] ?? ''),
					'status' => (int) $row['status'],
					'pref' => (int) ($row['pref'] ?? 0),
					'description' => (string) ($row['description'] ?? ''),
					'line_down' => GeoLine::parse($row['line_down_geojson'] ?? null),
					'line_up' => GeoLine::parse($row['line_up_geojson'] ?? null),
					'survey_count' => (int) $stationStats['survey'],
					'img_count' => (int) $stationStats['img'],
					'audio_count' => (int) $stationStats['audio'],
					'updated_at' => Dates::format($row['updated_at'] ?? null, 'Y-m-d H:i:s'),
				];
			}

			return Response::json(['status' => true, 'data' => $data]);
		} catch (Throwable $e) {
			error_log('MapApi error: ' . $e->getMessage());
			return Response::json(['status' => false, 'error' => 'stations fetch failed'], 500);
		}
	}
}
