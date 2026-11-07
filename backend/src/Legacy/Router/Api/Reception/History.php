<?php
declare(strict_types = 1);
namespace Router\Api\Reception;

class History {
	private const PER_PAGE = 20;

	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 自分の受信報告履歴の参照はログイン＋TOTP認証が必要
		\Router\Api\Guard::require();
		$userId = $_SESSION["act"];
		$page = \max(1,(int)($_GET["page"] ?? 1));
		$offset = (self::PER_PAGE) * ($page - 1);

		try {
			$detailDb = \DB::getInstance("highwayradio_detail");
			$stmt = $detailDb->prepare("SELECT id, map, heard, lat, lng, created_at
				FROM reception_report WHERE user = ? ORDER BY created_at DESC LIMIT ".self::PER_PAGE." OFFSET {$offset}");
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();

			$mapIds = \array_values(\array_unique(\array_column($rows,"map")));
			$mapNames = [];
			if(!empty($mapIds)) {
				$mapDb = \DB::getInstance("highwayradio_map");
				$ph = \implode(",",\array_fill(0,\count($mapIds),"?"));
				$stmt = $mapDb->prepare("SELECT id, name, road_name FROM map WHERE id IN ($ph)");
				$stmt->execute($mapIds);
				foreach($stmt->fetchAll() as $m) {
					$mapNames[$m["id"]] = $m;
				}
			}

			$data = \array_map(function($r) use($mapNames) {
				$m = $mapNames[$r["map"]] ?? null;
				return [
					"id" => $r["id"],
					"map_id" => $r["map"],
					"station" => $m["name"] ?? "不明な局",
					"road_name" => $m["road_name"] ?? null,
					"heard" => (int)$r["heard"],
					"lat" => (float)$r["lat"],
					"lng" => (float)$r["lng"],
					"created_at" => $r["created_at"],
				];
			},$rows);

			\echoJson(["status" => true,"data" => $data,"page" => $page]);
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
