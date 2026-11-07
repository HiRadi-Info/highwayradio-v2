<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class ResetPassword {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];

		$type = $_INPUT["type"] ?? "";
		$token = $_INPUT["token"] ?? "";

		if($type === "request") {
			self::request($base,$_INPUT);
			exit;
		}
		if($type === "reset") {
			self::reset($base,$_INPUT);
			exit;
		}
		\http_response_code(400);
		\echoJson(["status" => false,"code" => 1]);
		exit;
	}

	private static function request(string $base,array $input): void {
		$identifier = \inputStr($input["user"] ?? null);
		$turnstileToken = \inputStr($input["cf-turnstile-response"] ?? null);

		if(empty($identifier)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}

		$valid = \Router\Api\Turnstile::validate($turnstileToken);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2,"error" => $valid[1]]);
			exit;
		}

		// ユーザー探索（存在しなくてもエラーを返さない: メールアドレスの存在を推測させない）
		$pdo = \DB::getInstance("highwayradio_act");
		if(\filter_var($identifier,FILTER_VALIDATE_EMAIL)) {
			$stmt = $pdo->prepare("SELECT id, status FROM users WHERE email = ?");
			$stmt->execute([$identifier]);
		} else {
			$stmt = $pdo->prepare("SELECT id, status FROM users WHERE user_id = ?");
			$stmt->execute([$identifier]);
		}
		$user = $stmt->fetch();

		if($user) {
			// メール爆弾対策: アカウントごとに10分間のクールダウン
			$cooldownFile = \sys_get_temp_dir()."/reset_cooldown_".\md5((string)$user["id"]).".json";
			$now = \time();
			$cooldown = \file_exists($cooldownFile) ? \json_decode(\file_get_contents($cooldownFile),true) : [];
			if(($cooldown["until"] ?? 0) > $now) {
				\http_response_code(429);
				\echoJson(["status" => false,"code" => 429]);
				exit;
			}
			@\file_put_contents($cooldownFile,\json_encode(["until" => $now + 600]),LOCK_EX);
			\sendPasswordResetMail($user["id"]);
		} else {
			sleep(random_int(3,6));
		}

		\echoJson(["status" => true]);
		exit;
	}

	private static function reset(string $base,array $input): void {
		$token = \inputStr($input["token"] ?? null);
		$pass1 = \inputStr($input["password"] ?? null);
		$pass2 = \inputStr($input["password2"] ?? null);
		$turnstileToken = \inputStr($input["cf-turnstile-response"] ?? null);

		if(empty($token) || empty($pass1) || empty($pass2)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if($pass1 !== $pass2) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}

		$valid = \Router\Api\Turnstile::validate($turnstileToken);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2,"error" => $valid[1]]);
			exit;
		}

		$userId = \validateSecurityToken($token,"account_reset");
		if(!$userId) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}

		// パスワード強度確認（開発用: 最低8文字）
		if(\mb_strlen($pass1) < 8 || !\preg_match("/[a-zA-Z0-9]/",$pass1)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 5]);
			exit;
		}

		$hashedPassword = \password_hash($pass1,PASSWORD_ARGON2ID,[
			"memory_cost" => 65536,
			"time_cost" => 4,
			"threads" => 3
		]);

		$pdo = \DB::getInstance("highwayradio_act");
		try {
			$pdo->transaction(function($db) use($userId,$hashedPassword) {
				// 一時停止中（-4）の場合は復旧も同時に行う
				$stmt = $db->prepare("UPDATE users SET password = ?, status = CASE WHEN status = -4 THEN 0 ELSE status END, login_attempts = 0, login_attempts_at = NULL, updated_at = NOW() WHERE id = ?");
				$stmt->execute([$hashedPassword,$userId]);
				if($stmt->rowCount() === 0) {
					throw new \RuntimeException("user_not_found");
				}
			});
		} catch(\Throwable $e) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 6]);
			exit;
		}

		\deleteSecurityToken($token,"account_reset");
		// パスワード再設定後は再認証（sudo）をやり直させる
		\sudoClear();
		\echoJson(["status" => true]);
		exit;
	}
}
