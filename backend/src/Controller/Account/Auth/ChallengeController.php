<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\View\View;

/**
 * GET /account/challenge（V1 Router\Account\Challenge 相当。重要操作前の本人確認）。
 */
final class ChallengeController
{
	#[Route('/account/challenge', name: 'account.challenge', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$guard = Auth::guard(false);
		if ($guard !== null) {
			return $guard;
		}

		$user = Auth::user(true);
		if ($user === null) {
			return Response::redirect(App::basePath() . '/account/login');
		}
		if (Auth::sudoValid('about_edit')) {
			return Response::redirect(Auth::sudoReturnPath());
		}

		$hasTotp = trim((string) ($user['totp_secret'] ?? '')) !== '';
		$hasPasskey = false;
		try {
			$hasPasskey = AuthRepository::countAuthn((string) $user['id']) > 0;
		} catch (\Throwable $e) {
			error_log('challenge passkey check: ' . $e->getMessage());
		}

		$lockedUntil = (int) ($_SESSION['sudo_locked_until'] ?? 0);
		$lockMinutes = $lockedUntil > time() ? (int) ceil(($lockedUntil - time()) / 60) : 0;

		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return View::render('pages/account/auth/challenge', [
			'title' => 'アカウント - 本人確認',
			'user_name' => (string) $user['name'],
			'has_totp' => $hasTotp,
			'has_passkey' => $hasPasskey,
			'lock_minutes' => $lockMinutes,
			'turnstile_sitekey' => (string) config('legacy.turnstile_sitekey', ''),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
