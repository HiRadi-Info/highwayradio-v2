<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/**
 * ログアウトAPI（モバイルアプリ用）
 * POST /api/act/logout
 * セッションの act を破棄し、セッションIDを再生成する（セッション固定対策）
 */
class Logout {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		unset($_SESSION["act"]);
		\sudoClear();
		\session_regenerate_id(true);

		\echoJson(["status" => true]);
		exit;
	}
}
