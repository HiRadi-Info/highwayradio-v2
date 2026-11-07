<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Signup {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];

		$name = \inputStr($_INPUT["name"] ?? null);
		$id = \inputStr($_INPUT["id"] ?? null);
		$email = \inputStr($_INPUT["email"] ?? null);
		$password = \inputStr($_INPUT["password"] ?? null);
		$password2 = \inputStr($_INPUT["password2"] ?? null);
		$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);

		if(empty($name) || empty($id) || empty($email) || empty($password) || empty($password2)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if(\mb_strlen($name) > 30) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		if(\strlen($id) > 25) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		if(!\preg_match("/^[a-zA-Z0-9_\-\.]+$/",$id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 10]);
			exit;
		}
		if(\strlen($email) > 60) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}
		if(!\filter_var($email,FILTER_VALIDATE_EMAIL) || \preg_match("/[+#!$%&'*\/=?^`{|}~]/",$email)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 5]);
			exit;
		}
		if($password !== $password2) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 6]);
			exit;
		}

		$valid = \Router\Api\Turnstile::validate($token);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson([
				"status" => false,
				"code" => 8,
				"error" => $valid[1]
			]);
			exit;
		}

		// アカウント乱造・認証メール乱射対策: IPあたり1時間に5件まで
		$ip = $_SERVER["HTTP_CF_CONNECTING_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? "unknown";
		$rateFile = \sys_get_temp_dir()."/signup_rate_".\md5($ip).".json";
		$now = \time();
		$rate = \file_exists($rateFile) ? \json_decode(\file_get_contents($rateFile),true) : ["count" => 0,"reset" => $now + 3600];
		if($now > ($rate["reset"] ?? 0)) {
			$rate = ["count" => 0,"reset" => $now + 3600];
		}
		if(($rate["count"] ?? 0) >= 5) {
			\http_response_code(429);
			\echoJson(["status" => false,"code" => 429]);
			exit;
		}
		$rate["count"]++;
		@\file_put_contents($rateFile,\json_encode($rate),LOCK_EX);

		$userId = \uuidV7();
		$hashedPassword = \password_hash($password,PASSWORD_ARGON2ID,[
			"memory_cost" => 65536,
			"time_cost" => 4,
			"threads" => 3
		]);

		$pdo = \DB::getInstance("highwayradio_act");
		try {
			$pdo->transaction(function($pdo) use($email,$id,$userId,$name,$hashedPassword) {
				$stmt = $pdo->prepare("SELECT id,status FROM users WHERE email = ? FOR UPDATE");
				$stmt->execute([$email]);
				$existing = $stmt->fetch();

				if($existing) {
					if($existing["status"] == 1) {
						$stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
						$stmt->execute([$existing["id"]]);
					} else {
						throw new \RuntimeException("email_exists");
					}
				}

				$stmt = $pdo->prepare("SELECT id FROM users WHERE user_id = ? FOR UPDATE");
				$stmt->execute([$id]);
				if($stmt->fetch()) {
					throw new \RuntimeException("user_id_exists");
				}

				$stmt = $pdo->prepare("INSERT INTO users(id,user_id,name,email,password,role,status,point) VALUES(?,?,?,?,?,0,1,0)");
				$result = $stmt->execute([$userId,$id,$name,$email,$hashedPassword]);
				if(!$result) {
					throw new \RuntimeException("insert_failed");
				}
			});
		} catch(\Throwable $e) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 99]);
			exit;
		}

		$verifyDir = \dirname($_SERVER["DOCUMENT_ROOT"])."/verify";
		if(!\is_dir($verifyDir)) {
			\mkdir($verifyDir,0755,true);
		}

		$y = \date("Y");
		$verifyToken = \bin2hex(\random_bytes(16)).$userId;
		$host = $_SERVER["SERVER_NAME"];
		$verifyLink = "https://{$host}{$base}/account/verify?token={$verifyToken}";

		$mailBody = \file_get_contents(\HWR_ROOT . "/data/internal/mail.html");
		$mailBody = \str_replace(
			["{host}","{base}","{verifyLink}","{y}"],
			[$host,$base,$verifyLink,$y],
			$mailBody
		);

		$mailSend = \sendMail($email,"【ハイウェイラジオ 情報まとめ】メールアドレス認証",$mailBody);
		$fileCreated = \touch("{$verifyDir}/{$verifyToken}");

		if(!$mailSend || !$fileCreated) {
			try {
				$pdo->transaction(function($pdo) use($userId) {
					$pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
				});
			} catch(\Throwable $e) {
				\error_log($e->getMessage());
			}
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 98]);
			exit;
		}

		\echoJson([
			"status" => true,
			"code" => 0,
		]);
		exit;
	}
}