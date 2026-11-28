<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;

/**
 * 旧URL /account/notifications（V1 src/router/Account/Notifications.php 相当）。
 *
 * 追補（2026-11-28 第2次）§E で /account/info/notifications ページは廃止したため、
 * /account へ 302 リダイレクトする（V1 互換の受け皿）。
 */
final class NotificationsController
{
	#[Route('/account/notifications', name: 'account.notifications', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		return Response::redirect(url('account'), 302);
	}
}
