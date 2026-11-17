<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\View\View;

/**
 * ヘルプ（V1 src/router/Account/Help.php 相当）。
 *
 * 未ログインでも閲覧できる。ログイン中のみ戻り先を /account にする。
 */
final class HelpController
{
	#[Route('/account/help', name: 'account.help', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = Auth::user();
		$isLoggedIn = false;
		if ($user !== null && !in_array((int) $user['status'], [-2, -4], true)) {
			// V1 accountCheck() と同じく、TOTP 未認証なら TOTP ページへ
			if (Auth::totpPending()) {
				return Response::redirect(Auth::totpUrl());
			}
			$isLoggedIn = true;
		}

		return View::render('pages/account/help', [
			'title' => 'アカウント - ヘルプ',
			'show_title' => true,
			'back_link' => $isLoggedIn ? url('account') : App::basePath(),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
