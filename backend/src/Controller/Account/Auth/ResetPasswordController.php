<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\SecurityToken;
use App\View\View;

/**
 * GET /account/reset-password（V1 Router\Account\ResetPassword 相当）。
 * token ありなら新しいパスワードの入力フォーム、無しならリセット要求フォーム。
 */
final class ResetPasswordController
{
	#[Route('/account/reset-password', name: 'account.reset-password', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$base = App::basePath();
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$scripts = [$base."/js/".$jsPath."/act.js"];
		$token = $request->queryString('token');

		if ($token === '') {
			return View::render('pages/account/auth/reset-password', [
				'title' => 'パスワードリセット',
				'state' => 'request',
				'token' => '',
				'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
				'page_scripts' => $scripts,
			]);
		}

		if (SecurityToken::validate($token, 'account_reset') === null) {
			return View::render('pages/account/auth/reset-password', [
				'title' => 'パスワードリセット',
				'state' => 'invalid',
				'token' => '',
				'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
				'page_scripts' => $scripts,
			])->withStatus(400);
		}

		return View::render('pages/account/auth/reset-password', [
			'title' => 'パスワードリセット',
			'state' => 'form',
			'token' => $token,
			'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
			'page_scripts' => $scripts,
		]);
	}
}
