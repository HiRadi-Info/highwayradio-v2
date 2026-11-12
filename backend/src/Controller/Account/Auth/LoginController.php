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
 * GET /account/login（V1 Router\Account\Login 相当）。
 */
final class LoginController
{
	#[Route('/account/login', name: 'account.login', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$base = App::basePath();
		$loggedIn = Auth::check(false);
		// 二要素認証が未入力の間はログインページを表示する（/account 側は従来どおり 302 で守られている）
		$totpPending = $loggedIn && Auth::totpPending();
		if ($loggedIn && !$totpPending) {
			return Response::redirect($base . '/account');
		}

		$totpNotice = '';
		if ($totpPending) {
			$totpNotice = '<div class="alert2 warning"><i class="fa-solid fa-shield-halved"></i> 二要素認証が未完了です。認証を完了するか、別のアカウントでログインしてください。<br>'
				. '<a href="' . e($base . '/account/totp') . '" class="btn outline blue" style="margin-top:8px;"><i class="fa-solid fa-shield-halved"></i> 認証を完了する</a></div>';
		}

		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return View::render('pages/account/auth/login', [
			'title' => 'ログイン',
			'totp_notice_html' => $totpNotice,
			'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
			'page_scripts' => [
				$base."/js/".$jsPath."/act.js",
				$base."/js/".$jsPath."/account-auth.js"
			],
		]);
	}
}
