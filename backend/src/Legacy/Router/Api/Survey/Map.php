<?php
declare(strict_types=1);
namespace Router\Api\Survey;

\Router\Api\LegacyVendor::ensure();

class Map {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}

		$lat = \filter_input(INPUT_GET,"lat",FILTER_VALIDATE_FLOAT);
		$lng = \filter_input(INPUT_GET,"lng",FILTER_VALIDATE_FLOAT);

		if($lat === false || $lng === false) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}

		try {
			$db = \DB::getInstance("highwayradio_map");
			$userId = $_SESSION["act"];

			$sridFix = fn(string $col): string => "ST_GeomFromWKB(ST_AsWKB({$col}),4326)";
			$pointExpr = "ST_PointFromText(CONCAT('POINT(',:lng,' ',:lat,')'),4326)";
			$midUp = "ST_PointFromText(CONCAT('POINT(',
				(ST_X(ST_StartPoint({$sridFix('line_up')})) + ST_X(ST_EndPoint({$sridFix('line_up')}))) / 2,' ',
				(ST_Y(ST_StartPoint({$sridFix('line_up')})) + ST_Y(ST_EndPoint({$sridFix('line_up')}))) / 2,
				')'),4326)";
			$midDown = "ST_PointFromText(CONCAT('POINT(',
				(ST_X(ST_StartPoint({$sridFix('line_down')})) + ST_X(ST_EndPoint({$sridFix('line_down')}))) / 2,' ',
				(ST_Y(ST_StartPoint({$sridFix('line_down')})) + ST_Y(ST_EndPoint({$sridFix('line_down')}))) / 2,
				')'),4326)";
			$sql = "SELECT
				id,name,operator,road_code,road_name,pref,
				status,data_status,
				ST_AsGeoJSON({$sridFix('line_up')}) AS line_up_geojson,
				ST_AsGeoJSON({$sridFix('line_down')}) AS line_down_geojson,
				COALESCE(
					ST_Distance_Sphere({$midUp},{$pointExpr}),
					ST_Distance_Sphere({$midDown},{$pointExpr}),
					9999999
				) AS dist
			FROM map
			ORDER BY dist ASC
			LIMIT 50";

			$stmt = $db->prepare($sql);
			$stmt->execute([":lat" => $lat,":lng" => $lng]);
			$rows = $stmt->fetchAll();

			$userSurveys = [];
			if(\count($rows) > 0) {
				$detailDb = \DB::getInstance("highwayradio_detail");
				$mapIds = \array_column($rows,"id");
				$placeholders = \implode(",",\array_fill(0,\count($mapIds),"?"));
				$surveyParams = $mapIds;
				$surveyParams[] = $userId;

				$stmt2 = $detailDb->prepare("SELECT map,id,date,img,memo
					FROM detail
					WHERE map IN($placeholders) AND user = ?
					ORDER BY map,date DESC");
				$stmt2->execute($surveyParams);

				foreach($stmt2->fetchAll() as $row) {
					$imgData = \json_decode($row["img"] ?? "[]",true);
					$userSurveys[$row["map"]][] = [
						"id" => $row["id"],
						"date" => $row["date"],
						"img_count" => \is_array($imgData) ? \count($imgData) : 0,
						"memo" => $row["memo"],
					];
				}
			}

			$stations = \array_map(function($row) use($userSurveys) {
				return [
					"id" => $row["id"],
					"name" => $row["name"],
					"operator" => $row["operator"],
					"road_code" => $row["road_code"],
					"road_name" => $row["road_name"],
					"pref" => $row["pref"],
					"status" => $row["status"],
					"data_status" => $row["data_status"],
					"line_up_geojson" => $row["line_up_geojson"] ? \roundGeoJsonCoords(\json_decode($row["line_up_geojson"])) : [],
					"line_down_geojson" => $row["line_down_geojson"] ? \roundGeoJsonCoords(\json_decode($row["line_down_geojson"])) : [],
					"dist" => \round((float)($row["dist"] ?? 9999999),2),
					"my_surveys" => $userSurveys[$row["id"]] ?? [],
					"has_detail" => !empty($userSurveys[$row["id"]]),
				];
			},$rows);

			\echoJson(["data" => $stations,"status" => true]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Survey map error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 1]);
		}
		exit;
	}
}