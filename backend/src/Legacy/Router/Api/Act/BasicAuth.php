<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class BasicAuth {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		
		// Basic-認証の状態確認・切替はログイン＋TOTP認証が必要
		\Router\Api\Guard::require();
		$user = \accountInfo(true);
		if(!$user) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}

		// GETは状態確認のみ、状態変更はPOST（CSRF対策: GETでトップレベル遷移に乗せて変更されないようにする）
		$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
		$_INPUT = ($method === "POST") ? (\json_decode(\file_get_contents("php://input"),true) ?? []) : [];
		$enabled = \inputStr($_GET["enabled"] ?? $_INPUT["enabled"] ?? null);
		$dir = \HWR_ROOT . "/data/account/".$user["id"];

		try {
			if($method === "POST" && $enabled === "enable") {
				if(!isset($user["totp_secret"]) || empty(trim($user["totp_secret"]))) {
					\echoJson(["status" => false,"code" => 2]);
					exit;
				}
				
				if(!\is_dir($dir)) {
					\mkdir($dir,0755,true);
				}
				\touch($dir."/basic_auth");
				\echoJson(["status" => true,"code" => 0]);
			} elseif($method === "POST" && $enabled === "disable") {
				$file = $dir."/basic_auth";
				if(\file_exists($file)) {
					\unlink($file);
					\echoJson(["status" => true,"code" => 3]);
				} else {
					\echoJson(["status" => false,"code" => 4]);
				}
			} elseif($method !== "POST") {
				\echoJson([
					"status" => true,
					"basic"  => \file_exists($dir."/basic_auth")
				]);
			} else {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 1]);
			}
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