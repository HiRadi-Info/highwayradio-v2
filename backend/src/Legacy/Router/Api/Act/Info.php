<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Info {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 401 は未ログインのときだけ。ログイン済みでも TOTP 未認証（パスワードだけのログイン直後）の場合は
		// 「ログインはしている」ことを伝えるため 200 を返し、totp_pending で状態を示す。
		// （accountCheck(true) は 302 で /account/totp へ飛ばすため、ここでは accountCheck(false) を使う）
		if(!\accountCheck(false)) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
	
		$user = \accountInfo(true);
		if(!$user) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -2]);
			exit;
		}
	
		\echoJson([
			"status" => true,
			"totp_pending" => ($_SESSION["totp_verified"] ?? null) === false,
			"data" => [
				"user_id" => $user["user_id"],
				"name" => $user["name"],
				"email" => $user["email"],
				"point" => $user["point"],
				"role" => $user["role"],
				"status" => $user["status"],
				"description" => $user["description"] ?? "",
				"last_login" => $user["last_login"] ?? null,
			]
		]);
		exit;
	}
}