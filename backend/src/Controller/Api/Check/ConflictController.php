<?php
declare(strict_types=1);

namespace App\Controller\Api\Check;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * POST /api/check/conflict（V1 src/router/Api/Check/Conflict.php 相当）。
 *
 * 同名・キロポスト近接の競合候補を返す（読み取りのみ）。
 */
final class ConflictController
{
	#[Route('/api/check/conflict', name: 'api.check.conflict', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$name = Input::str($input['name'] ?? null);
		$kp1 = is_string($input['kp1'] ?? null) ? $input['kp1'] : null;
		$kp2 = is_string($input['kp2'] ?? null) ? $input['kp2'] : null;
		$roadCode = Input::str($input['road_code'] ?? null);
		$roadName = Input::str($input['road_name'] ?? null);
		if (empty($name) || empty($roadCode) || empty($roadName)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		return Response::json([
			'status' => true,
			'conflicts' => CheckRepository::conflicts($name, $roadCode, $roadName, $kp1, $kp2),
		]);
	}
}
