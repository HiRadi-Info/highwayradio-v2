<?php
declare(strict_types=1);

namespace App\Controller\Api\Reception;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use Throwable;

/**
 * GET /api/reception/history（V1 src/router/Api/Reception/History.php 相当）。
 *
 * 自分の受信報告履歴（受信報告の参照はログイン + TOTP 認証が必要）。
 */
final class HistoryController
{
	private const PER_PAGE = 20;

	#[Route('/api/reception/history', name: 'api.reception.history', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		// V1 Router\Api\Guard::require() 相当（未ログイン・TOTP 未認証は 401 JSON）
		if (!Auth::check(false) || Auth::totpPending()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$userId = (string) Auth::id();
		$page = max(1, $request->queryInt('page', 1));

		try {
			$rows = SurveyRepository::receptionHistory($userId, $page);
			$mapIds = array_values(array_unique(array_map(static fn (array $row): string => (string) $row['map'], $rows)));
			$mapNames = CheckRepository::findNamesByIds($mapIds);

			$data = array_map(static function (array $row) use ($mapNames): array {
				$map = $mapNames[(string) $row['map']] ?? null;
				return [
					'id' => $row['id'],
					'map_id' => $row['map'],
					'station' => $map['name'] ?? '不明な局',
					'road_name' => $map['road_name'] ?? null,
					'heard' => (int) $row['heard'],
					'lat' => (float) $row['lat'],
					'lng' => (float) $row['lng'],
					'created_at' => $row['created_at'],
				];
			}, $rows);

			return Response::json(['status' => true, 'data' => $data, 'page' => $page]);
		} catch (Throwable $e) {
			$err = $e->getMessage();
			$code = ErrCode::of($err);
			error_log('Site error: ' . $err . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 99, 'err' => $code], 400);
		}
	}
}
