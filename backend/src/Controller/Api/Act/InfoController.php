<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;

/**
 * GET /api/act/info（V1 Router\Api\Act\Info 相当）。
 *
 * 401 は未ログインのときだけ。ログイン済みでも TOTP 未認証（パスワードだけのログイン直後）の場合は
 * 「ログインはしている」ことを伝えるため 200 を返し、totp_pending で状態を示す。
 */
final class InfoController
{
	#[Route('/api/act/info', name: 'api.act.info', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check(false)) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -2], 401);
		}

		return Response::json([
			'status' => true,
			'totp_pending' => Auth::totpPending(),
			'data' => [
				'user_id' => (string) $user['user_id'],
				'name' => (string) $user['name'],
				'email' => (string) ($user['email'] ?? ''),
				'point' => $user['point'],
				'role' => $user['role'],
				'status' => $user['status'],
				'description' => (string) ($user['description'] ?? ''),
				'last_login' => $user['last_login'] ?? null,
			],
		]);
	}
}
