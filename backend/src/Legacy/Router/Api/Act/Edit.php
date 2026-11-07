<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Edit {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}

		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$name = \inputStr($_INPUT["name"] ?? null);
		$email = \inputStr($_INPUT["email"] ?? null);
		$desc = \is_string($_INPUT["desc"] ?? null) ? \trim($_INPUT["desc"]) : "";
		$location = \inputStr($_INPUT["location"] ?? null);
		$pass0 = \inputStr($_INPUT["pass0"] ?? null);
		$pass1 = \inputStr($_INPUT["pass1"] ?? null);
		$pass2 = \inputStr($_INPUT["pass2"] ?? null);
		$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);

		if(empty($name) || empty($email)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if(\mb_strlen($name) > 30) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		if(\strlen($email) > 60) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		if(!\filter_var($email,FILTER_VALIDATE_EMAIL) || \preg_match("/[+#!$%&'*\/=?^`{|}~]/",$email)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}
		if(\mb_strlen($location) > 50) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 8]);
			exit;
		}

		$valid = \Router\Api\Turnstile::validate($token);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 7,"error" => $valid[1]]);
			exit;
		}

		$changePassword = !empty($pass0);
		if($changePassword) {
			if($pass1 !== $pass2) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 5]);
				exit;
			}
		}

		$pdo = \DB::getInstance("highwayradio_act");
		$id = $_SESSION["act"];

		// メールアドレスの重複チェック（自分自身は除外）
		$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
		$stmt->execute([$email,$id]);
		if($stmt->fetch()) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 9]);
			exit;
		}

		if($changePassword) {
			$stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
			$stmt->execute([$id]);
			$fetch = $stmt->fetch();
			if(!\password_verify($pass0,$fetch["password"])) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 6]);
				exit;
			}
		}

		try {
			$pdo->transaction(function($db) use($id,$pass1,$name,$email,$desc,$location,$changePassword) {
				$stmt = $db->prepare("UPDATE users SET name = ?,email = ?,description = ?,location = ? WHERE id = ?");
				$stmt->execute([$name,$email,$desc,$location !== "" ? $location : null,$id]);

				if($changePassword) {
					$hashedPassword = \password_hash($pass1,PASSWORD_ARGON2ID,[
						"memory_cost" => 65536,
						"time_cost" => 4,
						"threads" => 3
					]);
					$stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
					$stmt->execute([$hashedPassword,$id]);
				}
			});

			// パスワード変更後は再認証（sudo）をやり直させる
			\sudoClear();
			\echoJson(["status" => true,"code" => 0]);
			exit;
		} catch(\Throwable $e) {
			\http_response_code(400);
			$err = $e->getMessage();
			$code = \errCode($err);
			\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
			\echoJson(["status" => false,"code" => 99,"err" => $code]);
			exit;
		}
	}
}