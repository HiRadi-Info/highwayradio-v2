<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\LoginSecurity;

/**
 * /api/act/suspicious-login（V1 Router\Api\Act\SuspiciousLogin 相当）。
 * GET は検出レベルの取得、PUT は設定。
 */
final class SuspiciousLoginController
{
	use ApiAuth;

	private const LEVELS = ['strict', 'region', 'country', 'off'];

	#[Route('/api/act/suspicious-login', name: 'api.act.suspicious-login', methods: ['GET'])]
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

		return Response::json(['status' => true, 'level' => LoginSecurity::getSuspiciousLoginLevel($userId)]);
	}

	#[Route('/api/act/suspicious-login', name: 'api.act.suspicious-login.update', methods: ['PUT'])]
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
		$level = is_string($input['level'] ?? null) ? (string) $input['level'] : '';
		if ($level === '' || !in_array($level, self::LEVELS, true)) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if (!LoginSecurity::setSuspiciousLoginLevel($userId, $level)) {
			return Response::json(['status' => false, 'code' => 1], 500);
		}

		return Response::json(['status' => true, 'level' => $level]);
	}
}
