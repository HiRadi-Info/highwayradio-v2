<?php
declare(strict_types = 1);
namespace Router\Api\Check;

\Router\Api\LegacyVendor::ensure();

class Conflict {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$name = \trim($_INPUT["name"] ?? "");
		$kp1 = $_INPUT["kp1"] ?? null;
		$kp2 = $_INPUT["kp2"] ?? null;
		$roadCode = \trim($_INPUT["road_code"] ?? "");
		$roadName = \trim($_INPUT["road_name"] ?? "");
		if(empty($name) || empty($roadCode) || empty($roadName)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}

		$pdo = \DB::getInstance("highwayradio_map");
		$conflicts = [];
		$seen = [];

		// 1. 同名チェック（同じ道路のみ・完全一致）
		//    ナンバリングが共通の道路（例: 新東名/新名神 とも E1A）を区別するため road_name も一致させる
		$stmt = $pdo->prepare("SELECT id, name, road_name, road_code, kp1, kp2, status FROM map WHERE name = ? AND road_code = ? AND road_name = ?");
		$stmt->execute([$name,$roadCode,$roadName]);
		foreach($stmt->fetchAll() as $row) {
			$seen[$row["id"]] = true;
			$conflicts[] = self::build($row,["same_name"]);
		}

		// 2. キロポスト近接チェック（同じ道路・±5kp以内）
		$newKps = \array_values(\array_filter([
			\parseKp($kp1),
			\parseKp($kp2),
		],fn($v) => $v !== null));
		if(!empty($newKps)) {
			$stmt = $pdo->prepare("SELECT id, name, road_name, road_code, kp1, kp2, status FROM map WHERE road_code = ? AND road_name = ? AND (kp1 IS NOT NULL OR kp2 IS NOT NULL)");
			$stmt->execute([$roadCode,$roadName]);
			foreach($stmt->fetchAll() as $row) {
				if(isset($seen[$row["id"]])) continue;
				$oldKps = \array_values(\array_filter([
					\parseKp($row["kp1"]),
					\parseKp($row["kp2"]),
				],fn($v) => $v !== null));
				$isClose = false;
				foreach($newKps as $nk) {
					foreach($oldKps as $ok) {
						if(\abs($nk - $ok) <= 5.0) {
							$isClose = true;
							break 2;
						}
					}
				}
				if($isClose) {
					$seen[$row["id"]] = true;
					$conflicts[] = self::build($row,["kp_close"]);
				}
			}
		}

		\echoJson(["status" => true,"conflicts" => $conflicts]);
		exit;
	}

	/**
	 * 競合候補の行を整形（status を数値化）
	 */
	private static function build(array $row,array $reasons): array {
		$row["reasons"] = $reasons;
		$row["status"] = (int)$row["status"];
		return $row;
	}
}
