<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Input;
use App\Support\Mail;
use App\Support\SecurityToken;
use App\Support\Turnstile;
use App\Support\Uuid;
use Throwable;

/**
 * POST /api/act/signup（V1 Router\Api\Act\Signup 相当）。
 * 検証コード・HTTP ステータス・JSON は V1 と同じ。メール送信は開発では安全に失敗する（code 98）。
 */
final class SignupController
{
	#[Route('/api/act/signup', name: 'api.act.signup', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$input = Input::jsonArray();
		$name = Input::str($input['name'] ?? null);
		$id = Input::str($input['id'] ?? null);
		$email = Input::str($input['email'] ?? null);
		$password = Input::str($input['password'] ?? null);
		$password2 = Input::str($input['password2'] ?? null);
		$token = Input::str($input['cf-turnstile-response'] ?? null);

		if ($name === '' || $id === '' || $email === '' || $password === '' || $password2 === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (mb_strlen($name) > 30) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if (strlen($id) > 25) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (preg_match('/^[a-zA-Z0-9_\-\.]+$/', $id) !== 1) {
			return Response::json(['status' => false, 'code' => 10], 400);
		}
		if (strlen($email) > 60) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}
		if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match("/[+#!$%&'*\/=?^\x60{|}~]/", $email) === 1) {
			return Response::json(['status' => false, 'code' => 5], 400);
		}
		if ($password !== $password2) {
			return Response::json(['status' => false, 'code' => 6], 400);
		}

		$valid = Turnstile::verify($token);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 8, 'error' => $valid[1]], 400);
		}

		// アカウント乱造・認証メール乱射対策: IP あたり1時間に5件まで
		$ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown');
		$rateFile = sys_get_temp_dir() . '/signup_rate_' . md5($ip) . '.json';
		$now = time();
		$rate = is_file($rateFile) ? json_decode((string) @file_get_contents($rateFile), true) : null;
		if (!is_array($rate)) {
			$rate = ['count' => 0, 'reset' => $now + 3600];
		}
		if ($now > (int) ($rate['reset'] ?? 0)) {
			$rate = ['count' => 0, 'reset' => $now + 3600];
		}
		if ((int) ($rate['count'] ?? 0) >= 5) {
			return Response::json(['status' => false, 'code' => 429], 429);
		}
		$rate['count'] = (int) ($rate['count'] ?? 0) + 1;
		@file_put_contents($rateFile, json_encode($rate), LOCK_EX);

		$userId = Uuid::v7();
		$hashedPassword = password_hash($password, PASSWORD_ARGON2ID, [
			'memory_cost' => 65536,
			'time_cost' => 4,
			'threads' => 3,
		]);

		try {
			AuthRepository::signup($userId, $id, $name, $email, $hashedPassword);
		} catch (Throwable $e) {
			error_log('signup error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}

		$verifyToken = SecurityToken::createVerifyToken($userId);
		$host = (string) ($_SERVER['SERVER_NAME'] ?? '');
		$base = App::basePath();
		$verifyLink = 'https://' . $host . $base . '/account/verify?token=' . (string) $verifyToken;

		$mailBody = (string) @file_get_contents(content_path('internal/mail.html'));
		$mailBody = str_replace(
			['{host}', '{base}', '{verifyLink}', '{y}'],
			[$host, $base, $verifyLink, date('Y')],
			$mailBody,
		);
		$mailSend = Mail::send($email, '【ハイウェイラジオ 情報まとめ】メールアドレス認証', $mailBody);
		$fileCreated = $verifyToken !== null;

		if (!$mailSend || !$fileCreated) {
			try {
				AuthRepository::deleteUser($userId);
			} catch (Throwable $e) {
				error_log('signup rollback error: ' . $e->getMessage());
			}
			return Response::json(['status' => false, 'code' => 98], 400);
		}

		return Response::json(['status' => true, 'code' => 0]);
	}
}
