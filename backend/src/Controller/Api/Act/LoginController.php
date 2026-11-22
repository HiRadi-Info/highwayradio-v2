<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\LoginSecurity;
use App\Support\Turnstile;

/**
 * POST /api/act/login（V1 Router\Api\Act\Login 相当）。
 * JSON: {"status":bool,"code":int,...} と HTTP ステータスは V1 と完全一致させる。
 */
final class LoginController
{
	#[Route('/api/act/login', name: 'api.act.login', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$input = Input::jsonArray();
		$user = Input::str($input['user'] ?? null);
		$password = Input::str($input['password'] ?? null);
		$token = Input::str($input['cf-turnstile-response'] ?? null);

		if ($user === '' || $password === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		$valid = Turnstile::verify($token);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 7, 'error' => $valid[1]], 400);
		}

		$fetch = AuthRepository::findUserByLogin($user);

		// ロック中
		if ($fetch !== null && !empty($fetch['login_attempts_at']) && strtotime((string) $fetch['login_attempts_at']) > time()) {
			return Response::json([
				'status' => false,
				'code' => 6,
				'lockedUntil' => $fetch['login_attempts_at'],
			], 400);
		}

		if ($fetch === null || !password_verify($password, (string) $fetch['password'])) {
			if ($fetch !== null) {
				$newAttempts = (int) $fetch['login_attempts'] + 1;
				if ($newAttempts >= 5) {
					$lockedUntil = date('Y-m-d H:i:s', strtotime('+' . LoginSecurity::lockoutSeconds($newAttempts - 5) . ' seconds'));
					AuthRepository::updateLoginFailure((string) $fetch['id'], $newAttempts, $lockedUntil);
					return Response::json(['status' => false, 'code' => 5, 'lockedUntil' => $lockedUntil], 400);
				}
				AuthRepository::updateLoginFailure((string) $fetch['id'], $newAttempts, null);
			}
			return Response::json(['status' => false, 'code' => 2], 400);
		}

		$status = (int) $fetch['status'];
		if ($status === -2) {
			$_SESSION['ban'] = $fetch['ban'] ?? '';
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if ($status === -4) {
			return Response::json(['status' => false, 'code' => 8], 400);
		}
		if ($status === 1) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}

		// 不審ログイン検知（saveLoginIp より前に判定する: 現在のIPが履歴に存在しないことを確認するため）
		if (LoginSecurity::isSuspiciousLogin((string) $fetch['id']) !== null) {
			LoginSecurity::suspendSuspiciousLogin((string) $fetch['id']);
			LoginSecurity::saveLoginIp((string) $fetch['id']);
			return Response::json(['status' => false, 'code' => 9], 400);
		}

		// TOTP を設定しているアカウントはパスワードだけでは未認証（totp_verified=false）で開始する
		$totpRequired = isset($fetch['totp_secret']);
		$_SESSION['totp_verified'] = $totpRequired ? false : null;

		unset($_SESSION['ban']);
		Auth::login((string) $fetch['id']);
		Auth::sudoClear();
		session_regenerate_id(true);

		AuthRepository::recordLogin((string) $fetch['id']);
		LoginSecurity::saveLoginIp((string) $fetch['id']);
		// ログイン自体にはポイントを付与しない（V1 と同じ）。
		// 旧実装は未定義の種別 'login' を渡しており、常に失敗する死んだ処理だった。

		return Response::json(['status' => true, 'totp' => $totpRequired]);
	}
}
