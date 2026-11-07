<?php
declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * ポイント履歴管理 API（V1 src/router/Api/Admin/Point.php 相当）。
 *
 * POST {"action":"cleanup"} で1か月より前の履歴を削除、それ以外は統計を返す。
 */
final class PointController
{
	#[Route('/api/admin/point', name: 'api.admin.point', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 3) {
			return Response::json(['status' => false, 'code' => -2], 403);
		}

		$action = Input::str(Input::jsonArray()['action'] ?? null);

		try {
			if ($action === 'cleanup') {
				$deleted = AdminRepository::cleanupPoint();
				return Response::json(['status' => true, 'code' => 0, 'deleted' => $deleted]);
			}

			$stats = AdminRepository::pointStats();
			return Response::json([
				'status' => true,
				'code' => 0,
				'total' => $stats['total'],
				'old' => $stats['old'],
			]);
		} catch (\Throwable $e) {
			error_log('Point admin error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 1], 400);
		}
	}
}
