<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Visibility {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false, "code" => -1]);
			exit;
		}

		$userId = $_SESSION["act"];
		$file = \HWR_ROOT . "/data/account/{$userId}/profile_visibility";
		$method = $_SERVER["REQUEST_METHOD"];

		if($method === "GET") {
			$flags = \file_exists($file) ? (int)\file_get_contents($file) : 0;
			\echoJson(["status" => true, "flags" => $flags]);
		} elseif($method === "PUT") {
			$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
			$flags = (int)($_INPUT["flags"] ?? 0);
			$dir = \dirname($file);
			if(!\is_dir($dir)) {
				\mkdir($dir,0755,true);
			}
			\file_put_contents($file,(string)$flags);
			\echoJson(["status" => true]);
		} else {
			\http_response_code(405);
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}