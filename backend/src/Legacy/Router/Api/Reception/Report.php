<?php
declare(strict_types = 1);
namespace Router\Api\Reception;

class Report {
	// 同一ユーザー×同一局のクールダウン（秒）
	private const COOLDOWN_SECONDS = 300;
	// 1日あたりの投稿上限（サーキットブレーカー）
	private const DAILY_LIMIT = 200;
	// 局のラインから報告地点までの許容距離（m）
	private const MAX_DISTANCE_M = 20000;

	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 受信報告の投稿はログイン＋TOTP認証が必要
		\Router\Api\Guard::require();
		$userId = $_SESSION["act"];

		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$mapId = \trim($_INPUT["map_id"] ?? "");
		$heard = $_INPUT["heard"] ?? null;
		$lat = \filter_var($_INPUT["lat"] ?? null,FILTER_VALIDATE_FLOAT);
		$lng = \filter_var($_INPUT["lng"] ?? null,FILTER_VALIDATE_FLOAT);
		$accuracy = $_INPUT["accuracy"] ?? null;

		if(empty($mapId) || !\in_array($heard,[0,1,true,false],true) || $lat === false || $lng === false) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$heard = ((int)$heard === 1 || $heard === true) ? 1 : 0;

		// 日本国内相当のざっくりした範囲チェック（明らかに不正な座標を弾く）
		if($lat < 20 || $lat > 46 || $lng < 122 || $lng > 154) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		$accuracy = ($accuracy !== null && \is_numeric($accuracy)) ? \min((int)$accuracy,60000) : null;

		try {
			$mapDb = \DB::getInstance("highwayradio_map");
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
			$stmt = $mapDb->prepare("SELECT id,
				COALESCE(ST_Distance_Sphere({$midUp},{$pointExpr}),ST_Distance_Sphere({$midDown},{$pointExpr})) AS dist
				FROM map WHERE id = :map_id");
			$stmt->execute([":lat" => $lat,":lng" => $lng,":map_id" => $mapId]);
			$mapRow = $stmt->fetch();
			if(!$mapRow) {
				\http_response_code(404);
				\echoJson(["status" => false,"code" => 3]);
				exit;
			}
			// ライン座標が未登録の局は距離チェックをスキップ（予備調査中の局を想定）
			if($mapRow["dist"] !== null && (float)$mapRow["dist"] > self::MAX_DISTANCE_M) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 4]);
				exit;
			}

			$detailDb = \DB::getInstance("highwayradio_detail");

			// クールダウン: 同一ユーザー×同一局
			$stmt = $detailDb->prepare("SELECT created_at FROM reception_report WHERE user = ? AND map = ? ORDER BY created_at DESC LIMIT 1");
			$stmt->execute([$userId,$mapId]);
			$last = $stmt->fetchColumn();
			if($last && (\time() - \strtotime($last)) < self::COOLDOWN_SECONDS) {
				\http_response_code(429);
				\echoJson(["status" => false,"code" => 5]);
				exit;
			}

			// 1日あたりの上限
			$stmt = $detailDb->prepare("SELECT COUNT(*) FROM reception_report WHERE user = ? AND created_at >= CURDATE()");
			$stmt->execute([$userId]);
			if((int)$stmt->fetchColumn() >= self::DAILY_LIMIT) {
				\http_response_code(429);
				\echoJson(["status" => false,"code" => 6]);
				exit;
			}

			$uuid = \uuidV7();
			$userAgent = \substr($_SERVER["HTTP_USER_AGENT"] ?? "",0,255) ?: null;
			$stmt = $detailDb->prepare("INSERT INTO reception_report (id, map, user, heard, lat, lng, accuracy, user_agent, created_at)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
			$stmt->execute([$uuid,$mapId,$userId,$heard,$lat,$lng,$accuracy,$userAgent]);

			[$pointOk] = \addPointByType("reception_report");

			\echoJson(["status" => true,"code" => 0,"id" => $uuid,"point_awarded" => (bool)$pointOk]);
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
