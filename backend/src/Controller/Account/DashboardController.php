<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\AdminBadge;
use App\Support\Auth;
use App\Support\NoticeState;
use App\View\View;

/**
 * アカウントダッシュボード（V1 src/router/Account.php 相当）。
 */
final class DashboardController
{
	#[Route('/account', name: 'account', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user();
		if ($user === null) {
			return Response::redirect(Auth::loginUrl());
		}

		$role = (int) $user['role'];

		return View::render('pages/account/dashboard', [
			'title' => 'アカウント',
			'show_title' => true,
			'user' => $user,
			'role' => $role,
			'is_admin' => $role >= 3,
			'is_notice_admin' => $role >= 2,
			'unread_notice_count' => NoticeState::unreadCount((string) $user['id']),
			'admin_badge' => $role >= 3 && AdminBadge::hasAny((string) $user['id']),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
