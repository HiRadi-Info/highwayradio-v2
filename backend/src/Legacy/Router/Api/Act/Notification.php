<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/**
 * 通知 API
 * GET  /api/act/notification             … 一覧（新しい順）+ 未読数
 * PUT  /api/act/notification             … 既読 {"id": "<uuid>"} または {"id":"all"}
 * GET  /api/act/notification/settings    … 通知設定の取得
 * PUT  /api/act/notification/settings    … 通知設定の変更 {"type":"role_change|comment_reply|favorite|point","on":true|false}
 */
class Notification {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 通知の参照・既読・設定変更はログイン＋TOTP認証が必要
		\Router\Api\Guard::require();
		$userId = (string)$_SESSION["act"];
		$method = $_SERVER["REQUEST_METHOD"];
		$mode = $params[0] ?? "";

		if($method === "GET" && $mode === "settings") {
			\echoJson(["status" => true,"settings" => \getNotificationSettings($userId)]);
			exit;
		}
		if($method === "PUT" && $mode === "settings") {
			$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
			$type = \inputStr($_INPUT["type"] ?? null);
			$on = !empty($_INPUT["on"]);
			if(!\setNotificationSetting($userId,$type,$on)) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 2]);
				exit;
			}
			\echoJson(["status" => true,"settings" => \getNotificationSettings($userId)]);
			exit;
		}
		if($method === "GET") {
			$items = \getNotifications($userId,50);
			$unread = \getUnreadNotificationCount($userId);
			\echoJson(["status" => true,"unread" => $unread,"data" => $items]);
			exit;
		}
		if($method === "PUT" && $mode === "") {
			$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
			$id = \inputStr($_INPUT["id"] ?? null);
			if($id === "all") {
				\markAllNotificationsRead($userId);
			} else {
				\markNotificationRead($userId,$id);
			}
			\echoJson(["status" => true,"unread" => \getUnreadNotificationCount($userId)]);
			exit;
		}

		\http_response_code(405);
		\echoJson(["status" => false,"code" => 99]);
		exit;
	}
}
