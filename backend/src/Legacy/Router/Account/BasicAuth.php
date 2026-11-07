<?php
declare(strict_types = 1);
namespace Router\Account;

class BasicAuth {
	public static function handle(string $base,...$params): array {
		if(\accountCheck()) {
			\header("Location: {$base}/account");
			exit;
		}
		try {
			if(!isset($_SERVER["PHP_AUTH_USER"])) {
				\header("WWW-Authenticate: Basic realm=\"ハイウェイラジオ 情報まとめ\"");
				return \Router\Unauthorized::handle($base);
			} else {
				$user = $_SERVER["PHP_AUTH_USER"];
				$password = $_SERVER["PHP_AUTH_PW"];
				$pdo = \DB::getInstance("highwayradio_act");
				$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
				$stmt->execute([$user]);
				$fetch = $stmt->fetch();
				if($fetch && $fetch["login_attempts_at"] && \strtotime($fetch["login_attempts_at"]) > \time()) {
					\http_response_code(400);
					echo "ロックされています。";
					exit;
				}
				if(!$fetch || !\password_verify($password,$fetch["password"]) || !isset($fetch["totp_secret"])) {
					\header("WWW-Authenticate: Basic realm=\"ハイウェイラジオ 情報まとめ\"");
					return \Router\Unauthorized::handle($base);
				}
				if($fetch["status"] === -2) {
					\http_response_code(400);
					$_SESSION["ban"] = $fetch["ban"];
					echo "アカウントは利用不可です。";
					exit;
				}
				if($fetch["status"] === -4) {
					\http_response_code(400);
					echo "アカウントは一時停止されています。登録済みのメールアドレスをご確認ください。";
					exit;
				}
				if($fetch["status"] === 1) {
					\http_response_code(400);
					echo "アカウントはまだ認証されていません。";
					exit;
				}
				// 不審ログイン検知（saveLoginIp より前に判定する）
				$suspicious = \isSuspiciousLogin($fetch["id"]);
				if($suspicious) {
					\suspendSuspiciousLogin($fetch["id"]);
					\saveLoginIp($fetch["id"]);
					\http_response_code(400);
					echo "不審なログインを検出したため、アカウントを一時停止しました。登録済みのメールアドレスをご確認ください。";
					exit;
				}
				unset($_SESSION["ban"]);
				$_SESSION["totp_verified"] = false;
				$_SESSION["act"] = $fetch["id"];
				\sudoClear();
				\session_regenerate_id(true);
				$pdo->prepare("UPDATE users SET login_attempts = 0, login_attempts_at = NULL, last_login = NOW(), updated_at = updated_at WHERE id = ?")->execute([$fetch["id"]]);
				\saveLoginIp($fetch["id"]);
				\header("Location: ".$base."/account/totp");
				return ["",false,""];
			}
		} catch(\Throwable $e) {
			\http_response_code(400);
			$err = $e->getMessage();
			$code = \errCode($err);
			\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
			\echoJson(["status" => false,"code" => 1,"err" => $code]);
			exit;
		}
	}
}