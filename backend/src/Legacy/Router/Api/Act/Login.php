<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Login {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];

		$user = \inputStr($_INPUT["user"] ?? null);
		$password = \inputStr($_INPUT["password"] ?? null);
		$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);

		if(empty($user) || empty($password)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}

		$valid = \Router\Api\Turnstile::validate($token);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson([
				"status" => false,
				"code" => 7,
				"error" => $valid[1]
			]);
			exit;
		}

		$pdo = \DB::getInstance("highwayradio_act");

		if(\filter_var($user,FILTER_VALIDATE_EMAIL)) {
			$stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
			$stmt->execute([$user]);
		} else {
			$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
			$stmt->execute([$user]);
		}
		$fetch = $stmt->fetch();

		if($fetch && $fetch["login_attempts_at"] && \strtotime($fetch["login_attempts_at"]) > \time()) {
			\http_response_code(400);
			\echoJson([
				"status"      => false,
				"code"        => 6,
				"lockedUntil" => $fetch["login_attempts_at"]
			]);
			exit;
		}

		if(!$fetch || !\password_verify($password,$fetch["password"])) {
			\http_response_code(400);
			if($fetch) {
				$newAttempts = $fetch["login_attempts"] + 1;
				if($newAttempts >= 5) {
					$lockedUntil = \date("Y-m-d H:i:s",\strtotime("+".\getLockoutTime($newAttempts - 5)." seconds"));
					$pdo->prepare("UPDATE users SET login_attempts = ?,login_attempts_at = ? WHERE id = ?")->execute([$newAttempts,$lockedUntil,$fetch["id"]]);
					\echoJson([
						"status" => false,
						"code" => 5,
						"lockedUntil" => $lockedUntil
					]);
					exit;
				} else {
					$pdo->prepare("UPDATE users SET login_attempts = ?,login_attempts_at = NULL WHERE id = ?")
						->execute([$newAttempts,$fetch["id"]]);
				}
			}
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}

		if($fetch["status"] === -2) {
			\http_response_code(400);
			$_SESSION["ban"] = $fetch["ban"];
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}

		if($fetch["status"] === -4) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 8]);
			exit;
		}

		if($fetch["status"] === 1) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}

		// 不審ログイン検知（savaLoginIp より前に判定する: 現在のIPが履歴に存在しないことを確認するため）
		$suspicious = \isSuspiciousLogin($fetch["id"]);
		if($suspicious) {
			\suspendSuspiciousLogin($fetch["id"]);
			\saveLoginIp($fetch["id"]);
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 9]);
			exit;
		}

		// TOTP を設定しているアカウントは、パスワードだけでは未認証（totp_verified=false）で開始する
		$totpRequired = isset($fetch["totp_secret"]);
		if($totpRequired) {
			$_SESSION["totp_verified"] = false;
		} else {
			$_SESSION["totp_verified"] = null;
		}

		unset($_SESSION["ban"]);
		$_SESSION["act"] = $fetch["id"];
		\sudoClear();
		\session_regenerate_id(true);

		$pdo->prepare("UPDATE users SET login_attempts = 0,login_attempts_at = NULL,last_login = NOW(),updated_at = updated_at WHERE id = ?")->execute([$fetch["id"]]);

		\saveLoginIp($fetch["id"]);
		\addPointByType("login");

		\echoJson(["status" => true,"totp" => $totpRequired]);
		exit;
	}
}