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
use App\Support\LoginSecurity;
use App\View\View;
use Throwable;

/**
 * GET /account/basic-auth（V1 Router\Account\BasicAuth 相当）。
 *
 * Basic 認証で ID / パスワードを受け取り、TOTP へ進む。
 * 認証が無い・失敗時は 401 + WWW-Authenticate（V1 と同じ）。
 */
final class BasicAuthController
{
	private const REALM = 'ハイウェイラジオ 情報まとめ';

	#[Route('/account/basic-auth', name: 'account.basic-auth', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		// Turbo の先読み（hover だけで GET される）に 401 + WWW-Authenticate を返すと、
		// ブラウザが Basic 認証ダイアログを表示してしまう。先読みには本文もチャレンジも返さない。
		$purpose = strtolower((string) ($request->header('X-Sec-Purpose') ?? $request->header('Sec-Purpose') ?? $request->header('Purpose') ?? ''));
		if (str_contains($purpose, 'prefetch')) {
			return Response::noContent()
				->withHeader('Cache-Control', 'no-store')
				->withHeader('Vary', 'X-Sec-Purpose');
		}

		$base = App::basePath();

		// ログイン済みなら /account（TOTP 未認証なら /account/totp）へ
		if (Auth::check(false)) {
			return Response::redirect(Auth::totpPending() ? $base . '/account/totp' : $base . '/account');
		}

		$authUser = $request->server('PHP_AUTH_USER');
		if (!is_string($authUser) || $authUser === '') {
			return $this->unauthorized();
		}
		$password = (string) $request->server('PHP_AUTH_PW', '');

		try {
			$fetch = AuthRepository::findUserByUserId($authUser);
			if ($fetch !== null && !empty($fetch['login_attempts_at']) && strtotime((string) $fetch['login_attempts_at']) > time()) {
				return Response::html('ロックされています。', 400);
			}
			if ($fetch === null || !password_verify($password, (string) $fetch['password']) || !isset($fetch['totp_secret'])) {
				return $this->unauthorized();
			}

			$status = (int) $fetch['status'];
			if ($status === -2) {
				$_SESSION['ban'] = $fetch['ban'] ?? '';
				return Response::html('アカウントは利用不可です。', 400);
			}
			if ($status === -4) {
				return Response::html('アカウントは一時停止されています。登録済みのメールアドレスをご確認ください。', 400);
			}
			if ($status === 1) {
				return Response::html('アカウントはまだ認証されていません。', 400);
			}

			// 不審ログイン検知（saveLoginIp より前に判定する）
			if (LoginSecurity::isSuspiciousLogin((string) $fetch['id']) !== null) {
				LoginSecurity::suspendSuspiciousLogin((string) $fetch['id']);
				LoginSecurity::saveLoginIp((string) $fetch['id']);
				return Response::html('不審なログインを検出したため、アカウントを一時停止しました。登録済みのメールアドレスをご確認ください。', 400);
			}

			unset($_SESSION['ban']);
			$_SESSION['totp_verified'] = false;
			Auth::login((string) $fetch['id']);
			Auth::sudoClear();
			session_regenerate_id(true);
			AuthRepository::recordLogin((string) $fetch['id']);
			LoginSecurity::saveLoginIp((string) $fetch['id']);

			// V1 と同じ: 200 + Location（dispatch が 200 を設定してから header を出していた挙動を維持）
			return View::render('pages/account/auth/basic-auth', [
				'title' => '',
				'show_title' => false,
				'state' => 'redirect',
				'page_scripts' => [$base."/js/".self::jsPath()."/act.js"],
			])->withHeader('Location', $base . '/account/totp');
		} catch (Throwable $e) {
			// V1 と同じ: 例外時は JSON（code 1 + err）で 400
			$code = \App\Support\ErrCode::of($e->getMessage());
			error_log('BasicAuth error: ' . $e->getMessage() . ' [' . $code . ']');
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}
	}

	/**
	 * 401 + WWW-Authenticate + V1 と同じ案内ページ。
	 */
	private function unauthorized(): Response
	{
		return View::render('pages/account/auth/unauthorized', [
			'title' => '401 Unauthorized',
			'page_scripts' => [App::basePath()."/js/".self::jsPath()."/act.js"],
		])
			->withStatus(401)
			->withHeader('WWW-Authenticate', 'Basic realm="' . self::REALM . '"');
	}

	private static function jsPath(): string
	{
		return Config::isDevelop() ? "dev" : "minify";
	}
}
