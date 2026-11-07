<?php
declare(strict_types=1);

namespace App\Controller\Api\Survey;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\LineString;
use Throwable;

/**
 * GET /api/survey/map（V1 src/router/Api/Survey/Map.php 相当）。
 *
 * 指定地点の近くの局を距離順に最大50件、自分の現地調査つきで返す。
 */
final class MapController
{
	#[Route('/api/survey/map', name: 'api.survey.map', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		// V1 は filter_input(INPUT_GET, ..., FILTER_VALIDATE_FLOAT) のため、
		// 未指定は null（そのまま距離計算）、不正な値のみ false（400）になる。
		$query = $request->queryAll();
		$lat = array_key_exists('lat', $query) ? filter_var($query['lat'], FILTER_VALIDATE_FLOAT) : null;
		$lng = array_key_exists('lng', $query) ? filter_var($query['lng'], FILTER_VALIDATE_FLOAT) : null;
		if ($lat === false || $lng === false) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		$latValue = $lat !== null ? (float) $lat : null;
		$lngValue = $lng !== null ? (float) $lng : null;

		try {
			$userId = (string) Auth::id();
			$rows = CheckRepository::nearbyMapRows($latValue, $lngValue);

			$userSurveys = [];
			if ($rows !== []) {
				$mapIds = array_map(static fn (array $row): string => (string) $row['id'], $rows);
				$userSurveys = SurveyRepository::userSurveysForMaps($mapIds, $userId);
			}

			$stations = array_map(static function (array $row) use ($userSurveys): array {
				$id = (string) $row['id'];
				return [
					'id' => $row['id'],
					'name' => $row['name'],
					'operator' => $row['operator'],
					'road_code' => $row['road_code'],
					'road_name' => $row['road_name'],
					'pref' => $row['pref'],
					'status' => $row['status'],
					'data_status' => $row['data_status'],
					'line_up_geojson' => ((string) ($row['line_up_geojson'] ?? '')) !== ''
						? LineString::roundGeoJsonCoords(json_decode((string) $row['line_up_geojson']))
						: [],
					'line_down_geojson' => ((string) ($row['line_down_geojson'] ?? '')) !== ''
						? LineString::roundGeoJsonCoords(json_decode((string) $row['line_down_geojson']))
						: [],
					'dist' => round((float) ($row['dist'] ?? 9999999), 2),
					'my_surveys' => $userSurveys[$id] ?? [],
					'has_detail' => !empty($userSurveys[$id]),
				];
			}, $rows);

			return Response::json(['data' => $stations, 'status' => true]);
		} catch (Throwable $e) {
			error_log('Survey map error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 1], 400);
		}
	}
}
