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
use App\Support\LoginSecurity;

/**
 * GET /account/info/login-history（V1 Router\Account\Info\LoginHistory 相当）。
 */
final class LoginHistoryController
{
	#[Route('/account/info/login-history', name: 'account.info.login-history', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		$user = Auth::user(true);
		$rows = $user !== null ? LoginSecurity::getLoginHistory((string) $user['id']) : [];

		$history = [];
		foreach ($rows as $row) {
			$first = strtotime((string) $row['first']);
			$last = strtotime((string) $row['last']);
			$history[] = [
				'browser_label' => $row['browser'][0],
				'browser_icon' => $row['browser'][1],
				'os_label' => $row['os'][0],
				'os_icon' => $row['os'][1],
				'ip' => (string) $row['ip'],
				'user_agent' => (string) $row['user_agent'],
				'first' => $first !== false ? date('Y/m/d H:i', $first) : (string) $row['first'],
				'last' => $last !== false ? date('Y/m/d H:i', $last) : (string) $row['last'],
				'count' => (int) $row['count'],
			];
		}
		
		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return AccountPage::render('pages/account/auth/login-history', 'アカウント - ログイン情報', 'login-history', [
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'history' => $history,
		]);
	}
}
