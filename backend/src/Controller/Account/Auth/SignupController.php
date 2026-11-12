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
 * GET /account/signup（V1 Router\Account\Signup 相当）。
 */
final class SignupController
{
	#[Route('/account/signup', name: 'account.signup', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$base = App::basePath();
		if (Auth::check(false)) {
			// V1 accountCheck() と同じ: TOTP 未認証なら /account/totp、それ以外は /account
			return Response::redirect(Auth::totpPending() ? $base . '/account/totp' : $base . '/account');
		}
		
		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return View::render('pages/account/auth/signup', [
			'title' => '新規登録',
			'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
			'page_scripts' => [
				$base."/js/".$jsPath."/act.js",
				$base."/js/".$jsPath."/account-auth.js"
			],
		]);
	}
}
