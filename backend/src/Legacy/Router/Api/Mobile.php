<?php
declare(strict_types = 1);
namespace Router\Api;

/**
 * モバイルアプリ用API
 * - GET  /api/mobile/list    放送局一覧（オフライン用プリダウンロード）
 * - POST /api/mobile/gps     GPSトラックのアップロード
 * - GET  /api/mobile/gps     GPSトラック一覧（投稿履歴用）
 * - POST /api/mobile/gps/delete  GPSトラックの削除
 * - GET  /api/mobile/version アプリの最新バージョン情報（更新チェック用）
 *
 * アプリ更新リリース時は、ここの APP_VERSION を app.js / sw.js の VERSION と揃えて上げる。
 */
class Mobile {
	/** モバイルアプリの最新バージョン */
	private const APP_VERSION = "0.3.3";
	private const GPS_MAX_POINTS = 5000;
	private const GPS_MAX_DISTANCE_M = 20000;
	private const GPS_LIST_LIMIT = 100;

	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// ルーターは残りセグメントを「guard/delete」「notice/{id}」のように1つのパラメータで渡す
		$action = $params[0] ?? "";
		$sub = "";
		if(\str_contains($action,"/")) {
			[$action,$sub] = \explode("/",$action,2);
		}

		try {
			switch($action) {
				case "list":
					self::listStations();
					break;
				case "version":
					self::version();
					break;
				case "gps":
					if($sub === "delete") {
						self::gpsDelete();
					} elseif(($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
						self::gpsUpload();
					} else {
						self::gpsList();
					}
					break;
				case "pass":
					self::passUpload();
					break;
				case "passes":
					self::passList();
					break;
				case "notices":
					self::noticeList();
					break;
				case "notice":
					if($sub === "read") {
						self::noticeMarkRead();
					} elseif($sub !== "") {
						self::noticeDetail($sub);
					} else {
						\http_response_code(404);
						\echoJson(["status" => false,"code" => 1]);
					}
					break;
				case "push":
					if($sub === "subscribe") {
						self::pushSubscribe();
					} elseif($sub === "unsubscribe") {
						self::pushUnsubscribe();
					} elseif($sub === "key") {
						self::pushKey();
					} else {
						\http_response_code(404);
						\echoJson(["status" => false,"code" => 1]);
					}
					break;
				default:
					\http_response_code(404);
					\echoJson(["status" => false,"code" => 1]);
			}
		} catch(\Throwable $e) {
			\http_response_code(400);
			$err = $e->getMessage();
			$code = \errCode($err);
			\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
			\echoJson(["status" => false,"code" => 99,"err" => $code]);
		}
		exit;
	}

	/** アプリの最新バージョン情報（更新チェック用・要ログイン不要） */
	private static function version(): void {
		\echoJson([
			"status" => true,
			"version" => self::APP_VERSION,
			"site_version" => \defined("VERSION") ? \constant("VERSION") : "",
			"server_time" => \date("Y-m-d H:i:s"),
		]);
	}

	/** 全局一覧（オフライン検索・GPS判定用） */
	private static function listStations(): void {
		$mapDb = \DB::getInstance("highwayradio_map");
		$stmt = $mapDb->query("SELECT id,name,description,operator,road_code,road_name,pref,
			ST_AsGeoJSON(line_up) AS line_up_geojson,
			ST_AsGeoJSON(line_down) AS line_down_geojson,
			kp1,kp2,ic1,ic2,cable,move_id,data_status,status,
			generation,generation2,generation_2,generation2_2,
			started_at,closed_at,updated_at_map,updated_at
		FROM map ORDER BY road_code,name");
		$rows = $stmt->fetchAll();

		// 現地調査数・画像数・サムネイルを一括取得
		$mapIds = \array_column($rows,"id");
		$surveyByMap = [];
		$imgByMap = [];
		$thumbByMap = [];
		if(!empty($mapIds)) {
			$detailDb = \DB::getInstance("highwayradio_detail");
			$ph = \implode(",",\array_fill(0,\count($mapIds),"?"));
			$stmt2 = $detailDb->prepare("SELECT map,
				COUNT(*) AS cnt,
				COALESCE(SUM(CASE WHEN img IS NOT NULL THEN JSON_LENGTH(img,'$') ELSE 0 END),0) AS img_cnt,
				MAX(idx_first_img) AS first_img
				FROM (
					SELECT d.map, d.img,
						JSON_UNQUOTE(JSON_EXTRACT(d.img,'$[0]')) AS idx_first_img
					FROM detail d WHERE d.map IN ($ph)
				) t GROUP BY map");
			$stmt2->execute($mapIds);
			foreach($stmt2->fetchAll() as $agg) {
				$surveyByMap[$agg["map"]] = (int)$agg["cnt"];
				$imgByMap[$agg["map"]] = (int)$agg["img_cnt"];
				$thumbByMap[$agg["map"]] = $agg["first_img"] ?? "";
			}
		}

		$stations = \array_map(function($row) use($surveyByMap,$imgByMap,$thumbByMap) {
			$up = \json_decode($row["line_up_geojson"] ?? "[]",true) ?: [];
			$down = \json_decode($row["line_down_geojson"] ?? "[]",true) ?: [];
			$survey = $surveyByMap[$row["id"]] ?? 0;
			return [
				"id" => $row["id"],
				"name" => $row["name"],
				"description" => (string)($row["description"] ?? ""),
				"operator" => $row["operator"],
				"road_code" => $row["road_code"],
				"road_name" => $row["road_name"],
				"pref" => (int)$row["pref"],
				"status" => (int)$row["status"],
				"data_status" => (int)$row["data_status"],
				"kp1" => $row["kp1"] ?? "",
				"kp2" => $row["kp2"] ?? "",
				"ic1" => $row["ic1"] ?? "",
				"ic2" => $row["ic2"] ?? "",
				"cable" => $row["cable"] !== null ? (int)$row["cable"] : null,
				"move_id" => $row["move_id"],
				"generation" => $row["generation"] !== null ? (int)$row["generation"] : null,
				"generation2" => $row["generation2"] !== null ? (int)$row["generation2"] : null,
				"generation_2" => $row["generation_2"] !== null ? (int)$row["generation_2"] : null,
				"generation2_2" => $row["generation2_2"] !== null ? (int)$row["generation2_2"] : null,
				"started_at" => $row["started_at"] !== null ? (int)$row["started_at"] : null,
				"closed_at" => $row["closed_at"] !== null ? (int)$row["closed_at"] : null,
				"updated_at_map" => $row["updated_at_map"] !== null ? (int)$row["updated_at_map"] : null,
				"updated_at" => $row["updated_at"],
				"line_up" => self::coordsOf($up),
				"line_down" => self::coordsOf($down),
				"survey" => $survey,
				"img" => $imgByMap[$row["id"]] ?? 0,
				"thumbnail" => $thumbByMap[$row["id"]] ?? "",
				"has_detail" => $survey > 0,
			];
		},$rows);

		\echoJson([
			"status" => true,
			"server_time" => \date("Y-m-d H:i:s"),
			"count" => \count($stations),
			"stations" => $stations,
		]);
	}

	/** GeoJSON から座標列だけ取り出す（小数点6桁丸めでコンパクト化） */
	private static function coordsOf(array $geojson): array {
		$coords = $geojson["coordinates"] ?? [];
		$out = [];
		foreach($coords as $c) {
			if(!\is_array($c) || \count($c) < 2) continue;
			$out[] = [\round((float)$c[0],6),\round((float)$c[1],6)];
		}
		return $out;
	}

	/** GPSトラックのアップロード（GPS専用テーブル gps_report に保存） */
	private static function gpsUpload(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];

		$mapId = \trim((string)($input["map_id"] ?? ""));
		$heard = \in_array($input["heard"] ?? null,[0,1,true,false],true) ? ((int)$input["heard"] === 1 ? 1 : 0) : null;
		$startedAt = self::cleanDate($input["started_at"] ?? "");
		$endedAt = self::cleanDate($input["ended_at"] ?? "");
		$points = $input["points"] ?? null;
		$transcript = \mb_substr(\trim((string)($input["transcript"] ?? "")),0,1000);

		if(empty($mapId) || $heard === null || !\is_array($points) || \count($points) < 1) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if(\count($points) > self::GPS_MAX_POINTS) {
			$points = \array_slice($points,0,self::GPS_MAX_POINTS);
		}

		$cleanPoints = [];
		foreach($points as $p) {
			$lat = \filter_var($p["lat"] ?? null,FILTER_VALIDATE_FLOAT);
			$lng = \filter_var($p["lng"] ?? null,FILTER_VALIDATE_FLOAT);
			if($lat === false || $lng === false) continue;
			if($lat < 20 || $lat > 46 || $lng < 122 || $lng > 154) continue;
			$acc = \filter_var($p["acc"] ?? null,FILTER_VALIDATE_FLOAT);
			// 計算を軽くするため ts は秒（unix）として格納
			$ts = \strtotime((string)($p["ts"] ?? ""));
			$cleanPoints[] = [
				"lat" => \round($lat,6),
				"lng" => \round($lng,6),
				"ts" => $ts !== false ? $ts : null,
				"acc" => $acc !== false ? \min((int)$acc,60000) : null,
			];
		}
		if(empty($cleanPoints)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}

		// 放送局の存在確認のみ（距離での拒否はしない: 表示用途のため保存する）
		$mapDb = \DB::getInstance("highwayradio_map");
		$stmt = $mapDb->prepare("SELECT id FROM map WHERE id = ?");
		$stmt->execute([$mapId]);
		if(!$stmt->fetch()) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}

		$uuid = \uuidV7();
		$detailDb = \DB::getInstance("highwayradio_detail");
		$stmt = $detailDb->prepare("INSERT INTO gps_report
			(id, map, user, heard, started_at, ended_at, points, point_count, transcript, created_at)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
		$stmt->execute([
			$uuid,
			$mapId,
			$userId,
			$heard,
			$startedAt ?: \date("Y-m-d H:i:s"),
			$endedAt ?: \date("Y-m-d H:i:s"),
			\json_encode($cleanPoints,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
			\count($cleanPoints),
			$transcript !== "" ? $transcript : null,
		]);

		\echoJson(["status" => true,"code" => 0,"id" => $uuid]);
	}

	/** GPSトラック一覧（自分宛てのもののみ） */
	private static function gpsList(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$detailDb = \DB::getInstance("highwayradio_detail");
		$stmt = $detailDb->prepare("SELECT id, map, heard, started_at, ended_at, point_count, created_at
			FROM gps_report WHERE user = ? ORDER BY created_at DESC LIMIT ".\intval(self::GPS_LIST_LIMIT));
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();

		$tracks = \array_map(fn($r) => self::trackView($r),$rows);
		\echoJson(["status" => true,"data" => $tracks]);
	}

	/** GPSトラックの削除（自分のもののみ） */
	private static function gpsDelete(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$id = \trim((string)($input["id"] ?? ""));
		if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$detailDb = \DB::getInstance("highwayradio_detail");
		$stmt = $detailDb->prepare("DELETE FROM gps_report WHERE id = ? AND user = ?");
		$stmt->execute([$id,$userId]);
		\echoJson(["status" => true]);
	}

	/** 履歴表示用の整形（アカウント情報は含めない） */
	private static function trackView(array $data): array {
		$mapName = null;
		$roadName = null;
		try {
			$mapDb = \DB::getInstance("highwayradio_map");
			$stmt = $mapDb->prepare("SELECT name,road_name FROM map WHERE id = ?");
			$stmt->execute([$data["map"] ?? ""]);
			$m = $stmt->fetch();
			if($m) {
				$mapName = $m["name"];
				$roadName = $m["road_name"];
			}
		} catch(\Throwable $e) {
			// 名前解決失敗時は null のまま
		}
		return [
			"id" => $data["id"] ?? "",
			"map_id" => $data["map"] ?? "",
			"station" => $mapName ?? "不明な局",
			"road_name" => $roadName,
			"heard" => (int)($data["heard"] ?? 0),
			"started_at" => $data["started_at"] ?? null,
			"ended_at" => $data["ended_at"] ?? null,
			"point_count" => (int)($data["point_count"] ?? 0),
			"created_at" => $data["created_at"] ?? null,
		];
	}

	/* ============================================================
	 * 通過実績（データはCSVに追記: data/internal/app_community/<date>/<map>.csv）
	 * 行形式: 2026-08-25T17:21:00+09:00,<actまたは空>
	 * ============================================================ */

	/** 通過実績のアップロード（アカウント任意） */
	private static function passUpload(): void {
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$mapId = \trim((string)($input["map_id"] ?? ""));
		$ts = \trim((string)($input["ts"] ?? ""));
		$publish = !empty($input["publish"]);

		if(empty($mapId) || $ts === "" || !\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$mapId)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$tsUnix = \strtotime($ts);
		if($tsUnix === false || $tsUnix < \time() - 86400 || $tsUnix > \time() + 120) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}

		$mapDb = \DB::getInstance("highwayradio_map");
		$stmt = $mapDb->prepare("SELECT id FROM map WHERE id = ?");
		$stmt->execute([$mapId]);
		if(!$stmt->fetch()) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}

		// アカウント情報はサーバー側のセッションから決める（クライアントは指定できない）
		// 通過実績そのものはゲストでも送れるため 401 にはせず、TOTP 未認証のときは匿名として扱う
		$act = "";
		if($publish && \accountCheck(false) && \Router\Api\Guard::totpVerified()) {
			$act = (string)($_SESSION["act"] ?? "");
		}

		// クールダウン（同一アカウント/同一IP×局の連続送信を防ぐ・10分）
		if(!self::passCooldown($mapId,$act)) {
			\http_response_code(429);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}

		// CSV追記
		$date = \date("Y-m-d",$tsUnix);
		$dir = \HWR_ROOT."/data/internal/app_community/".$date;
		$file = $dir."/".$mapId.".csv";
		if(!\is_dir($dir) && !\mkdir($dir,0755,true)) {
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 5]);
			exit;
		}
		$tz = new \DateTimeZone("Asia/Tokyo");
		$dt = (new \DateTimeImmutable("@{$tsUnix}"))->setTimezone($tz);
		$line = $dt->format("Y-m-d\TH:i:sP").",".$act."\n";
		$fp = \fopen($file,"a");
		if($fp === false) {
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 6]);
			exit;
		}
		try {
			if(!\flock($fp,LOCK_EX)) {
				\http_response_code(500);
				\echoJson(["status" => false,"code" => 7]);
				exit;
			}
			\fwrite($fp,$line);
			\fflush($fp);
			\flock($fp,LOCK_UN);
		} finally {
			\fclose($fp);
		}

		\echoJson(["status" => true,"code" => 0]);
	}

	/** 最近の通過実績（3日以内が既定、最大7日） */
	private static function passList(): void {
		$mapId = \trim((string)($_GET["map_id"] ?? ""));
		$days = \min(7,\max(1,(int)($_GET["days"] ?? 3)));
		if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$mapId)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}

		$base = \HWR_ROOT."/data/internal/app_community";
		$tz = new \DateTimeZone("Asia/Tokyo");
		$rows = [];
		for($i = 0;$i < $days;$i++) {
			$d = (new \DateTimeImmutable("now",$tz))->modify("-{$i} day")->format("Y-m-d");
			$file = $base."/".$d."/".$mapId.".csv";
			if(!\is_file($file)) continue;
			$lines = \file($file,\FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [];
			foreach($lines as $line) {
				$parts = \explode(",",$line,2);
				$rows[] = [
					"time" => $parts[0] ?? "",
					"act" => \trim($parts[1] ?? ""),
				];
			}
		}
		\usort($rows,fn($a,$b) => \strcmp($b["time"],$a["time"]));
		$rows = \array_slice($rows,0,200);

		// act（アカウント公開済み）の名前解決
		$actIds = \array_values(\array_unique(\array_column(\array_filter($rows,fn($r) => $r["act"] !== ""),"act")));
		$userData = [];
		if(!empty($actIds)) {
			try {
				$actDb = \DB::getInstance("highwayradio_act");
				$ph = \implode(",",\array_fill(0,\count($actIds),"?"));
				$stmt = $actDb->prepare("SELECT id, user_id, name, status FROM users WHERE id IN ($ph) AND status IN (0,1)");
				$stmt->execute($actIds);
				foreach($stmt->fetchAll() as $u) {
					// プロフィール非公開設定の場合は名前を出さない
					if(($visibility = \getProfileVisibility($u["id"])) !== null && ($visibility & 14) === 14) continue;
					$userData[$u["id"]] = [
						"user_id" => $u["user_id"],
						"name" => $u["name"],
					];
				}
			} catch(\Throwable $e) {
				// 名前解決に失敗しても通行情報は返す
			}
		}

		$data = \array_map(function($r) use($userData) {
			$user = $r["act"] !== "" && isset($userData[$r["act"]]) ? $userData[$r["act"]] : null;
			return [
				"time" => $r["time"],
				"user" => $user,
			];
		},$rows);

		\echoJson(["status" => true,"data" => $data]);
	}

	/** 通過実績のクールダウン（10分）＋ 記録更新。公開済みはアカウント単位、匿名はIP単位 */
	private static function passCooldown(string $mapId,string $act): bool {
		if($act !== "") {
			$key = \md5("act|".$act."|".$mapId);
		} else {
			$ip = \getClientIp();
			$key = \md5($ip."|".$mapId);
		}
		$metaDir = \HWR_ROOT."/data/internal/app_community/_meta";
		if(!\is_dir($metaDir) && !\mkdir($metaDir,0755,true)) return false;
		$file = $metaDir."/".$key;
		$fp = \fopen($file,"c+");
		if($fp === false) return false;
		try {
			if(!\flock($fp,LOCK_EX)) return false;
			$last = (int)\trim((string)\stream_get_contents($fp));
			$now = \time();
			if($last !== 0 && $now - $last < 600) return false;
			\rewind($fp);
			\ftruncate($fp,0);
			\fwrite($fp,(string)$now);
			\fflush($fp);
			\flock($fp,LOCK_UN);
			return true;
		} finally {
			\fclose($fp);
		}
	}

	/* ============================================================
	 * お知らせ（アプリ用・for の仕様に準拠）
	 *  - act   … ログイン中のユーザーのみ表示（アカウント専用）
	 *  - normal / all … 誰でも表示
	 * ============================================================ */

	private static function noticeForClause(): string {
		if(\accountCheck(false)) {
			return "`for` IN ('act','normal','all')";
		}
		return "`for` IN ('normal','all')";
	}

	private static function noticeList(): void {
		$pdo = \DB::getInstance("highwayradio_notice");
		$stmt = $pdo->query("SELECT id, title, type, content, `for`, updated_at
			FROM list WHERE ".self::noticeForClause()." ORDER BY updated_at DESC LIMIT 50");
		$rows = $stmt->fetchAll();
		$readSet = self::noticeReadSet();
		$data = \array_map(function($r) use($readSet) {
			return [
				"id" => $r["id"],
				"title" => $r["title"],
				"type" => $r["type"],
				"content" => $r["content"],
				"for" => $r["for"],
				"updated_at" => $r["updated_at"],
				"unread" => !isset($readSet[$r["id"]]),
			];
		},$rows);
		\echoJson(["status" => true,"data" => $data,"logged_in" => \accountCheck(false)]);
	}

	private static function noticeDetail(string $id): void {
		if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$id)) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$pdo = \DB::getInstance("highwayradio_notice");
		$stmt = $pdo->prepare("SELECT id, title, type, content, `for`, updated_at
			FROM list WHERE id = ? AND ".self::noticeForClause());
		$stmt->execute([$id]);
		$notice = $stmt->fetch();
		if(!$notice) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		$readSet = self::noticeReadSet();
		\echoJson([
			"status" => true,
			"data" => [
				"id" => $notice["id"],
				"title" => $notice["title"],
				"type" => $notice["type"],
				"content" => $notice["content"],
				"for" => $notice["for"],
				"updated_at" => $notice["updated_at"],
				"unread" => !isset($readSet[$notice["id"]]),
			],
		]);
	}

	/** 既読にする（ログイン中のみ・act/all のみ対象＝アカウント向けの既読管理と同仕様） */
	private static function noticeMarkRead(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$id = \trim((string)($input["id"] ?? ""));
		if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$pdo = \DB::getInstance("highwayradio_notice");
		$stmt = $pdo->prepare("SELECT id FROM list WHERE id = ? AND `for` IN ('act','all')");
		$stmt->execute([$id]);
		if(!$stmt->fetch()) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		\markNoticeRead($userId,$id);
		\echoJson(["status" => true]);
	}

	/** ログイン中の既読セット（未ログインは空＝全件未読扱い） */
	private static function noticeReadSet(): array {
		if(!\accountCheck(false)) return [];
		$userId = (string)($_SESSION["act"] ?? "");
		$dir = \noticeReadDir($userId);
		if(!\is_dir($dir)) return [];
		$out = [];
		foreach(\glob($dir."/*") ?: [] as $f) {
			$out[\basename($f)] = true;
		}
		return $out;
	}

	/* ============================================================
	 * Web Push（PWA のお知らせ通知・バックグラウンド対応）
	 *  - GET  /api/mobile/push/key          … VAPID公開鍵（base64url・誰でも取得可）
	 *  - POST /api/mobile/push/subscribe    … サブスクリプション登録（要ログイン）
	 *  - POST /api/mobile/push/unsubscribe  … サブスクリプション解除（要ログイン）
	 * データはテーブルを使わず data/internal/push_subs/{userId}.json に保存
	 * ============================================================ */

	/** VAPID公開鍵 */
	private static function pushKey(): void {
		\echoJson(["status" => true,"key" => \pushPublicKey()]);
	}

	/** サブスクリプション登録（要ログイン） */
	private static function pushSubscribe(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$ok = \pushAddSubscription($userId,[
			"endpoint" => (string)($input["endpoint"] ?? ""),
			"p256dh" => (string)($input["p256dh"] ?? ""),
			"auth" => (string)($input["auth"] ?? ""),
		]);
		if(!$ok) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		\echoJson(["status" => true]);
	}

	/** サブスクリプション解除（endpoint一致。endpoint="*" で全解除） */
	private static function pushUnsubscribe(): void {
		\Router\Api\Guard::require();
		$userId = (string)($_SESSION["act"] ?? "");
		$input = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$endpoint = \trim((string)($input["endpoint"] ?? ""));
		if($endpoint === "") {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if($endpoint === "*") {
			$file = \pushSubDir()."/".$userId.".json";
			if(\is_file($file)) @\unlink($file);
		} else {
			\pushRemoveSubscription($userId,$endpoint);
		}
		\echoJson(["status" => true]);
	}

	private static function cleanDate(string $v): string {
		$v = \trim((string)$v);
		if($v === "") return "";
		$ts = \strtotime($v);
		return $ts === false ? "" : \date("Y-m-d H:i:s",$ts);
	}
}
