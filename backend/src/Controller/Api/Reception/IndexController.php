<?php
declare(strict_types=1);

namespace App\Controller\Api\Reception;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\ErrCode;
use Throwable;

/**
 * GET /api/reception（V1 src/router/Api/Reception.php 相当）。
 *
 * 局の受信報告地点を返す。user は一切含めない（個人の位置履歴の公開防止）。
 */
final class IndexController
{
	#[Route('/api/reception', name: 'api.reception', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		$mapId = $request->queryString('map_id');
		if ($mapId === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		try {
			if (!CheckRepository::exists($mapId)) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			$limit = min(max(1, (int) ($request->query('limit') ?? 500)), 1000);
			return Response::json([
				'status' => true,
				'data' => SurveyRepository::receptionPoints($mapId, $limit),
			]);
		} catch (Throwable $e) {
			$err = $e->getMessage();
			$code = ErrCode::of($err);
			error_log('Site error: ' . $err . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 99, 'err' => $code], 400);
		}
	}
}
