<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * /api/act/visibility（V1 Router\Api\Act\Visibility 相当）。
 * GET はプロフィール公開設定の取得、PUT は保存。
 */
final class VisibilityController
{
	use ApiAuth;

	#[Route('/api/act/visibility', name: 'api.act.visibility', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return Response::json(['status' => true, 'flags' => AuthRepository::visibilityFlags($userId)]);
	}

	#[Route('/api/act/visibility', name: 'api.act.visibility.update', methods: ['PUT'])]
	public function update(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$flags = (int) ($input['flags'] ?? 0);
		AuthRepository::setVisibilityFlags($userId, $flags);

		return Response::json(['status' => true]);
	}
}
