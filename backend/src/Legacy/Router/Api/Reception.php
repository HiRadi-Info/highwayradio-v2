<?php
declare(strict_types = 1);
namespace Router\Api;

class Reception {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		$mapId = $_GET["map_id"] ?? "";
		if(empty($mapId)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}

		try {
			$mapDb = \DB::getInstance("highwayradio_map");
			$stmt = $mapDb->prepare("SELECT id FROM map WHERE id = ?");
			$stmt->execute([$mapId]);
			if(!$stmt->fetch()) {
				\http_response_code(404);
				\echoJson(["status" => false,"code" => 2]);
				exit;
			}

			$limit = \min(\max(1,(int)($_GET["limit"] ?? 500)),1000);
			$detailDb = \DB::getInstance("highwayradio_detail");
			$stmt = $detailDb->prepare("SELECT heard, lat, lng, created_at FROM reception_report WHERE map = ? ORDER BY created_at DESC LIMIT {$limit}");
			$stmt->execute([$mapId]);
			$rows = $stmt->fetchAll();

			// user は一切含めない（個人の位置履歴の公開防止）
			$points = \array_map(fn($r) => [
				"heard" => (int)$r["heard"],
				"lat" => (float)$r["lat"],
				"lng" => (float)$r["lng"],
				"created_at" => $r["created_at"],
			],$rows);

			\echoJson(["status" => true,"data" => $points]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			$err = $e->getMessage();
			$code = \errCode($err);
			\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
			\echoJson(["status" => false,"code" => 99,"err" => $code]);
		}
		exit;
	}
}
