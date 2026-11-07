<?php
declare(strict_types=1);

namespace App\Controller\Api\Check;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use Throwable;

/**
 * POST /api/check/remove（V1 src/router/Api/Check/Remove.php 相当）。
 *
 * モデレーター以上のみ。局と紐づく現地調査を削除し、カウンタを補正する。
 */
final class RemoveController
{
	#[Route('/api/check/remove', name: 'api.check.remove', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$user = Auth::user();
		if ($user === null || (int) $user['role'] < 3) {
			return Response::json(['status' => false, 'code' => -2], 403);
		}

		$input = Input::jsonArray();
		$id = is_string($input['id'] ?? null) ? $input['id'] : '';
		if (empty($id)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		try {
			$station = CheckRepository::findName($id);
			if ($station === null) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			CheckRepository::delete($id);

			// 削除する局の現地調査件数を数えてから削除（survey/check カウントの整合性を保つ）
			$detailCount = SurveyRepository::countForMap($id);
			SurveyRepository::deleteForMap($id);
			SurveyRepository::updateStatusCount('all', -1);
			if ($detailCount > 0) {
				SurveyRepository::updateStatusCount('survey', -$detailCount);
				SurveyRepository::updateStatusCount('check', -1);
			}

			return Response::json(['status' => true, 'code' => 0, 'name' => (string) $station['name']]);
		} catch (Throwable $e) {
			error_log('Check remove error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}
}
