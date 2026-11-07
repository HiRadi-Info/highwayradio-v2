<?php
declare(strict_types = 1);
namespace Router\Api\Check;

\Router\Api\LegacyVendor::ensure();

class Remove {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$user = \accountInfo();
		if($user["role"] < 3) {
			\http_response_code(403);
			\echoJson(["status" => false,"code" => -2]);
			exit;
		}
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$id = $_INPUT["id"] ?? "";
		if(empty($id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		try {
			$pdo = \DB::getInstance("highwayradio_map");
			$stmt = $pdo->prepare("SELECT id, name FROM map WHERE id = ?");
			$stmt->execute([$id]);
			$station = $stmt->fetch();
			if(!$station) {
				\http_response_code(404);
				\echoJson(["status" => false,"code" => 2]);
				exit;
			}
			$stmt = $pdo->prepare("DELETE FROM map WHERE id = ?");
			$stmt->execute([$id]);
			$detailDb = \DB::getInstance("highwayradio_detail");
			// 削除する局の現地調査件数を数えてから削除（survey/check カウントの整合性を保つ）
			$stmt = $detailDb->prepare("SELECT COUNT(*) FROM detail WHERE map = ?");
			$stmt->execute([$id]);
			$detailCount = (int)$stmt->fetchColumn();
			$stmt = $detailDb->prepare("DELETE FROM detail WHERE map = ?");
			$stmt->execute([$id]);
			\updateStatusCount("all",-1);
			if($detailCount > 0) {
				\updateStatusCount("survey",-$detailCount);
				\updateStatusCount("check",-1);
			}
			\echoJson(["status" => true,"code" => 0,"name" => $station["name"]]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Check remove error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}