<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\AccountPage;
use App\Support\Auth;

/**
 * GET /account/info/security（V1 Router\Account\Info::security 相当）。
 * 左サイドバー付きシェルで表示する。保存は各 API（/api/act/visibility など）が行う。
 */
final class SecurityController
{
	#[Route('/account/info/security', name: 'account.info.security', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		
		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return AccountPage::render('pages/account/auth/security', 'アカウント - セキュリティ', 'security', [
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
