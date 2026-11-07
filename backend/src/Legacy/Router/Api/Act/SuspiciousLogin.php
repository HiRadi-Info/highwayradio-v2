<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/**
 * 不審ログイン検出の検出レベル設定（アカウントごと）
 * レベル: strict（厳密・既定） / region（地域） / country（国） / off（無効）
 *  - strict  : IPが履歴に一度もない場合のみ不審
 *  - region  : 同じ都道府県からの履歴があれば不審としない（プライベートリレー推奨）
 *  - country : 同じ国からの履歴があれば不審としない
 *  - off     : 検出しない
 * GET /api/act/suspicious-login … 現在の設定を取得
 * PUT /api/act/suspicious-login … レベルを設定（{"level": "strict|region|country|off"}）
 */
class SuspiciousLogin {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$userId = (string)$_SESSION["act"];
		$method = $_SERVER["REQUEST_METHOD"];

		if($method === "GET") {
			\echoJson(["status" => true,"level" => \getSuspiciousLoginLevel($userId)]);
		} elseif($method === "PUT") {
			$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
			$level = \is_string($_INPUT["level"] ?? null) ? $_INPUT["level"] : "";
			if(!$level || !\in_array($level,["strict","region","country","off"],true)) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 2]);
				exit;
			}
			if(!\setSuspiciousLoginLevel($userId,$level)) {
				\http_response_code(500);
				\echoJson(["status" => false,"code" => 1]);
				exit;
			}
			\echoJson(["status" => true,"level" => $level]);
		} else {
			\http_response_code(405);
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}
