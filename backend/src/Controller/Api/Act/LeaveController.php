<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;
use App\Support\Turnstile;
use Throwable;

/**
 * POST /api/act/leave（V1 Router\Api\Act\Leave 相当。退会）。
 */
final class LeaveController
{
	use ApiAuth;

	#[Route('/api/act/leave', name: 'api.act.leave', methods: ['POST'])]
	public function __invoke(Request $request): Response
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
		$valid = Turnstile::verify(Input::str($input['cf-turnstile-response'] ?? null));
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 8, 'error' => $valid[1]], 400);
		}

		try {
			AuthRepository::updateStatus($userId, -3);
			session_destroy();
			$_SESSION = [];
			return Response::json(['status' => true, 'code' => 0]);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}
	}
}
