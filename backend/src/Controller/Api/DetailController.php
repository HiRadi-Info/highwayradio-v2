<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\StationApiRepository;
use App\Routing\Route;
use Throwable;

/**
 * GET /api/detail（V1 src/router/Api/Detail.php + 関数 detailStation 相当）。
 *
 * type=map|all（既定 all）… 局情報（type=all は現地調査一覧つき）
 * type=detail         … 現地調査1件
 */
final class DetailController
{
	#[Route('/api/detail', name: 'api.detail', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$id = $request->queryString('id');
		$type = $request->queryString('type', 'all');
		if ($id === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		try {
			if ($type === 'detail') {
				$survey = StationApiRepository::findSurvey($id);
				if ($survey === null) {
					return Response::json(['status' => false, 'code' => 2], 404);
				}
				return Response::json(['status' => true, 'data' => $survey]);
			}

			$station = StationApiRepository::findStation($id);
			if ($station === null) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			if ($type === 'all') {
				$station['details'] = StationApiRepository::surveysForStation($id);
			}
			return Response::json(['status' => true, 'data' => $station]);
		} catch (Throwable $e) {
			error_log('Detail API error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 500);
		}
	}
}
