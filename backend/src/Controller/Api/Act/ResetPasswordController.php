<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\Mail;
use App\Support\SecurityToken;
use App\Support\Turnstile;
use Throwable;

/**
 * POST /api/act/reset-password（V1 Router\Api\Act\ResetPassword 相当）。
 * JSON の {"type":"request"|"reset"} で処理を切り替える。
 */
final class ResetPasswordController
{
	#[Route('/api/act/reset-password', name: 'api.act.reset-password', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$input = Input::jsonArray();
		$type = Input::str($input['type'] ?? null);

		if ($type === 'request') {
			return $this->requestReset($input);
		}
		if ($type === 'reset') {
			return $this->reset($input);
		}
		return Response::json(['status' => false, 'code' => 1], 400);
	}

	/**
	 * @param array<string,mixed> $input
	 */
	private function requestReset(array $input): Response
	{
		$identifier = Input::str($input['user'] ?? null);
		$turnstileToken = Input::str($input['cf-turnstile-response'] ?? null);

		if ($identifier === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		$valid = Turnstile::verify($turnstileToken);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 2, 'error' => $valid[1]], 400);
		}

		// ユーザー探索（存在しなくてもエラーを返さない: メールアドレスの存在を推測させない）
		$user = filter_var($identifier, FILTER_VALIDATE_EMAIL)
			? AuthRepository::findUserByEmail($identifier)
			: AuthRepository::findUserByUserId($identifier);
		if ($user !== null) {
			// メール爆弾対策: アカウントごとに10分間のクールダウン
			$cooldownFile = sys_get_temp_dir() . '/reset_cooldown_' . md5((string) $user['id']) . '.json';
			$now = time();
			$cooldown = is_file($cooldownFile) ? json_decode((string) @file_get_contents($cooldownFile), true) : null;
			if (is_array($cooldown) && (int) ($cooldown['until'] ?? 0) > $now) {
				return Response::json(['status' => false, 'code' => 429], 429);
			}
			@file_put_contents($cooldownFile, json_encode(['until' => $now + 600]), LOCK_EX);
			Mail::sendPasswordResetMail((string) $user['id']);
		} else {
			sleep(random_int(3, 6));
		}

		return Response::json(['status' => true]);
	}

	/**
	 * @param array<string,mixed> $input
	 */
	private function reset(array $input): Response
	{
		$token = Input::str($input['token'] ?? null);
		$pass1 = Input::str($input['password'] ?? null);
		$pass2 = Input::str($input['password2'] ?? null);
		$turnstileToken = Input::str($input['cf-turnstile-response'] ?? null);

		if ($token === '' || $pass1 === '' || $pass2 === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if ($pass1 !== $pass2) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		$valid = Turnstile::verify($turnstileToken);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 2, 'error' => $valid[1]], 400);
		}

		$userId = SecurityToken::validate($token, 'account_reset');
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}

		// パスワード強度確認（V1 と同じ: 8文字以上・英数字を含む）
		if (mb_strlen($pass1) < 8 || preg_match('/[a-zA-Z0-9]/', $pass1) !== 1) {
			return Response::json(['status' => false, 'code' => 5], 400);
		}

		$hashedPassword = password_hash($pass1, PASSWORD_ARGON2ID, [
			'memory_cost' => 65536,
			'time_cost' => 4,
			'threads' => 3,
		]);

		try {
			AuthRepository::resetPassword($userId, $hashedPassword);
		} catch (Throwable $e) {
			error_log('reset-password error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 6], 400);
		}

		SecurityToken::delete($token, 'account_reset');
		// パスワード再設定後は再認証（sudo）をやり直させる
		Auth::sudoClear();

		return Response::json(['status' => true]);
	}
}
