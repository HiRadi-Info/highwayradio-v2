<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Leave {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);

		$valid = \Router\Api\Turnstile::validate($token);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 8,"error" => $valid[1]]);
			exit;
		}

		$userId = $_SESSION["act"];
		try {
			$pdo = \DB::getInstance("highwayradio_act");
			$stmt = $pdo->prepare("UPDATE users SET status = -3, updated_at = NOW() WHERE id = ?");
			$stmt->execute([$userId]);
			\session_destroy();
			\echoJson(["status" => true,"code" => 0]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			$err = $e->getMessage();
			$code = \errCode($err);
			\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
			\echoJson(["status" => false,"code" => 1,"err" => $code]);
		}
		exit;
	}
}
