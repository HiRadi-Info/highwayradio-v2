<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\View\View;

/**
 * GET /account/totp（V1 Router\Account\Totp 相当。ログイン後の二要素認証入力）。
 */
final class TotpController
{
	#[Route('/account/totp', name: 'account.totp', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$guard = Auth::guard(false);
		if ($guard !== null) {
			return $guard;
		}
		if (!Auth::totpPending()) {
			return Response::redirect(App::basePath() . '/account');
		}
		
		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return View::render('pages/account/auth/totp', [
			'title' => 'アカウント - 二要素認証',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
