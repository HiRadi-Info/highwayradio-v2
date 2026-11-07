<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;

/**
 * POST /api/act/logout（V1 Router\Api\Act\Logout 相当。モバイルアプリ用）。
 */
final class LogoutController
{
	#[Route('/api/act/logout', name: 'api.act.logout', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		unset($_SESSION['act']);
		Auth::sudoClear();
		session_regenerate_id(true);

		return Response::json(['status' => true]);
	}
}
