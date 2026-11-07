<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\View\View;

/**
 * GET /account/logout（V1 Router\Account\Logout 相当。V1 は GET でログアウト）。
 */
final class LogoutController
{
	#[Route('/account/logout', name: 'account.logout', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$guard = Auth::guard(false);
		if ($guard !== null) {
			return $guard;
		}

		unset($_SESSION['act']);
		Auth::sudoClear();

		return View::render('pages/account/auth/logout', [
			'title' => 'アカウント - ログアウト',
			'page_scripts' => [App::basePath() . '/js/act.js'],
		]);
	}
}
