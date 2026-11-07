<?php
declare(strict_types = 1);
namespace Router\Api\Check;

\Router\Api\LegacyVendor::ensure();

class Add {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		
		$name = \is_string($_INPUT["name"] ?? null) ? \trim($_INPUT["name"]) : "";
		$operator = \is_string($_INPUT["operator"] ?? null) ? \trim($_INPUT["operator"]) : "";
		$roadName = \is_string($_INPUT["road_name"] ?? null) ? \trim($_INPUT["road_name"]) : "";
		$roadCode = \is_string($_INPUT["road_code"] ?? null) ? \trim($_INPUT["road_code"]) : "";
		$pref = \is_numeric($_INPUT["pref"] ?? null) ? $_INPUT["pref"] : "";
		$desc = \is_string($_INPUT["description"] ?? null) ? \trim($_INPUT["description"]) : "";
		$generation = $_INPUT["generation"] ?? null;
		$generation2 = $_INPUT["generation2"] ?? null;
		$generation_2 = $_INPUT["generation_2"] ?? null;
		$generation2_2 = $_INPUT["generation2_2"] ?? null;
		$cable = $_INPUT["cable"] ?? null;
		$status = $_INPUT["status"] ?? 0;
		$moveId = \is_string($_INPUT["move_id"] ?? null) ? \trim($_INPUT["move_id"]) : null;
		$kp1 = \is_string($_INPUT["kp1"] ?? null) ? \trim($_INPUT["kp1"]) : null;
		$kp2 = \is_string($_INPUT["kp2"] ?? null) ? \trim($_INPUT["kp2"]) : null;
		$ic1 = \is_string($_INPUT["ic1"] ?? null) ? \trim($_INPUT["ic1"]) : null;
		$ic2 = \is_string($_INPUT["ic2"] ?? null) ? \trim($_INPUT["ic2"]) : null;
		$startedAt = \is_string($_INPUT["started_at"] ?? null) ? \trim($_INPUT["started_at"]) : null;
		$closedAt = \is_string($_INPUT["closed_at"] ?? null) ? \trim($_INPUT["closed_at"]) : null;
		$updatedAtMap = \is_string($_INPUT["updated_at_map"] ?? null) ? \trim($_INPUT["updated_at_map"]) : null;
		$lineUp = \is_array($_INPUT["line_up"] ?? null) ? $_INPUT["line_up"] : [];
		$lineDown = \is_array($_INPUT["line_down"] ?? null) ? $_INPUT["line_down"] : [];

		if(empty($name) || empty($operator) || empty($roadName) || empty($roadCode) || $pref === "") {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1,"what_null" => $name.$operator.$roadName.$roadCode.$pref]);
			exit;
		}
		if(\mb_strlen($name) > 15 || \mb_strlen($roadName) > 15 || \strlen($roadCode) > 15) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		if(\mb_strlen($operator) > 30 || \mb_strlen($desc) > 1000) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		// pref / status の値域チェック（直接API呼び出しでの不正値登録を防ぐ）
		$prefInt = (int)$pref;
		if($prefInt < 1 || $prefInt > 47) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		if(!\in_array((int)$status,[-2,-1,0,1,2,3],true)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		try {
			$pdo = \DB::getInstance("highwayradio_map");
			$uuid = \uuidv7();
			$userId = $_SESSION["act"];
			$lineUpStr = \buildLineString($lineUp);
			$lineDownStr = \buildLineString($lineDown);
			$dataStatus = (!empty($lineUpStr) || !empty($lineDownStr)) ? 0 : -1;
			$newValues = [
				"name" => $name,
				"description" => $desc,
				"generation" => $generation ? (int)$generation : null,
				"generation2" => $generation2 ? (int)$generation2 : null,
				"generation_2" => $generation_2 ? (int)$generation_2 : null,
				"generation2_2" => $generation2_2 ? (int)$generation2_2 : null,
				"operator" => $operator,
				"road_code" => $roadCode,
				"road_name" => $roadName,
				"pref" => (int)$pref,
				"line_up" => $lineUpStr ?: null,
				"line_down" => $lineDownStr ?: null,
				"kp1" => $kp1 ?: null,
				"kp2" => $kp2 ?: null,
				"ic1" => $ic1 ?: null,
				"ic2" => $ic2 ?: null,
				"cable" => $cable !== null ? (int)$cable : null,
				"move_id" => $moveId ?: null,
				"data_status" => $dataStatus,
				"status" => (int)$status,
				"started_at" => $startedAt !== null ? (int)$startedAt : null,
				"closed_at" => $closedAt !== null ? (int)$closedAt : null,
				"updated_at_map" => $updatedAtMap !== null ? (int)$updatedAtMap : null,
			];
			$sql = "INSERT INTO map (
				id, name, description, generation, generation2, generation_2, generation2_2, operator, road_code, road_name, pref,
				line_up, line_down, kp1, kp2, ic1, ic2, cable, move_id,
				data_status, status, updated_at, started_at, closed_at, updated_at_map
			) VALUES (
				:id, :name, :desc, :generation, :generation2, :generation_2, :generation2_2, :operator, :road_code, :road_name, :pref,
				ST_GeomFromText(:line_up), ST_GeomFromText(:line_down),
				:kp1, :kp2, :ic1, :ic2, :cable, :move_id,
				:data_status, :status, NOW(), :started_at, :closed_at, :updated_at_map
			)";
			$stmt = $pdo->prepare($sql);
			$stmt->execute([
				":id" => $uuid,
				":name" => $newValues["name"],
				":desc" => $newValues["description"],
				":generation" => $newValues["generation"],
				":generation2" => $newValues["generation2"],
				":generation_2" => $newValues["generation_2"],
				":generation2_2" => $newValues["generation2_2"],
				":operator" => $newValues["operator"],
				":road_code" => $newValues["road_code"],
				":road_name" => $newValues["road_name"],
				":pref" => $newValues["pref"],
				":line_up" => $newValues["line_up"],
				":line_down" => $newValues["line_down"],
				":kp1" => $newValues["kp1"],
				":kp2" => $newValues["kp2"],
				":ic1" => $newValues["ic1"],
				":ic2" => $newValues["ic2"],
				":cable" => $newValues["cable"],
				":move_id" => $newValues["move_id"],
				":data_status" => $newValues["data_status"],
				":status" => $newValues["status"],
				":started_at" => $newValues["started_at"],
				":closed_at" => $newValues["closed_at"],
				":updated_at_map" => $newValues["updated_at_map"]
			]);
			$changes = [];
			foreach($newValues as $key => $newVal) {
				$changes[] = ["field" => $key,"old" => null,"new" => $newVal];
			}
			\recordEditHistory($uuid,$userId,"create",$changes);
			\addPointByType("check_1");
			\updateStatusCount("all",1);
			\echoJson(["status" => true,"code" => 0,"id" => $uuid]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Check add error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}