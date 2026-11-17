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
 * リンク共有（V1 src/router/Account/Link.php 相当）。
 */
final class LinkController
{
	#[Route('/account/link', name: 'account.link', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		return View::render('pages/account/link', [
			'title' => 'リンク共有',
			'show_title' => true,
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
