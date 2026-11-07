<?php
declare(strict_types = 1);
namespace Router\Api\Survey;

\Router\Api\LegacyVendor::ensure();

class Form {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$method = $_SERVER["REQUEST_METHOD"];
		match($method) {
			"POST" => self::surveyAdd($base),
			"PUT" => self::surveyEdit($base),
			"DELETE" => self::surveyRemove($base),
			default => \http_response_code(400)
		};
		\echoJson(["status" => false,"code" => -2]);
		exit;
	}

	private static function surveyAdd(string $base): void {
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$mapId = $_INPUT["map_id"] ?? "";
		$date = $_INPUT["date"] ?? "";
		$memo = $_INPUT["memo"] ?? "";
		// フロント側は youtube キーで送信する（ytbe は旧キー名）
		$ytbe = $_INPUT["youtube"] ?? $_INPUT["ytbe"] ?? [];
		$img = $_INPUT["img"] ?? [];
		$audio = $_INPUT["audio"] ?? [];
		if(empty($mapId)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if(empty($date)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		// 日付は Y-m-d のみ許可（データ汚染対策）
		if(!\is_string($date) || !\preg_match("/^\d{4}-\d{2}-\d{2}$/",$date) || \strtotime($date) === false) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		// img / audio / ytbe は配列かつ件数・要素長を制限（防止: 巨大JSON化DoS）
		foreach(["img","audio","ytbe"] as $arrKey) {
			$arr = $$arrKey;
			if(!\is_array($arr)) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 3]);
				exit;
			}
			if(\count($arr) > 50) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 3]);
				exit;
			}
			foreach($arr as $el) {
				if(\is_array($el) || \mb_strlen((string)$el) > 500) {
					\http_response_code(400);
					\echoJson(["status" => false,"code" => 3]);
					exit;
				}
			}
		}
		if(!\is_string($memo) || \mb_strlen($memo) > 255) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		$mapDb = \DB::getInstance("highwayradio_map");
		$stmt = $mapDb->prepare("SELECT id FROM map WHERE id = ?");
		$stmt->execute([$mapId]);
		if(!$stmt->fetch()) {
			\http_response_code(404);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}
		try {
			$detailDb = \DB::getInstance("highwayradio_detail");
			$uuid = \uuidv7();
			$userId = $_SESSION["act"];
			$isFirstSurvey = false;
			$existing = $detailDb->prepare("SELECT COUNT(*) FROM detail WHERE map = ?");
			$existing->execute([$mapId]);
			if((int)$existing->fetchColumn() === 0) {
				$isFirstSurvey = true;
			}
			$stmt = $detailDb->prepare("INSERT INTO detail (id, map, user, img, audio, date, ytbe, memo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
			$stmt->execute([$uuid,$mapId,$userId,\json_encode($img),\json_encode($audio),$date,\json_encode($ytbe),$memo]);
			$mapDb->prepare("UPDATE map SET data_status = 0, updated_at = NOW() WHERE id = ? AND data_status = -1")->execute([$mapId]);
			\addPointByType("survey_1");
			\updateStatusCount("survey",1);
			if($isFirstSurvey) {
				\updateStatusCount("check",1);
			}
			\echoJson(["status" => true,"code" => 0,"id" => $uuid]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Survey add error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}

	private static function surveyEdit(string $base): void {
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$id = $_INPUT["id"] ?? "";
		$date = $_INPUT["date"] ?? "";
		$memo = $_INPUT["memo"] ?? "";
		// フロント側は youtube キーで送信する（ytbe は旧キー名）。未指定なら既存値を保持
		$ytbe = $_INPUT["youtube"] ?? $_INPUT["ytbe"] ?? null;
		$img = $_INPUT["img"] ?? [];
		$audio = $_INPUT["audio"] ?? [];
		if(empty($id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		if(!\is_string($date) || !\preg_match("/^\d{4}-\d{2}-\d{2}$/",$date) || \strtotime($date) === false) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		if(!\is_string($memo) || \mb_strlen($memo) > 255) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		if($ytbe !== null && !\is_array($ytbe)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		foreach(["img","audio"] as $arrKey) {
			$arr = $$arrKey;
			if(!\is_array($arr) || \count($arr) > 50) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 3]);
				exit;
			}
			foreach($arr as $el) {
				if(\is_array($el) || \mb_strlen((string)$el) > 500) {
					\http_response_code(400);
					\echoJson(["status" => false,"code" => 3]);
					exit;
				}
			}
		}
		try {
			$detailDb = \DB::getInstance("highwayradio_detail");
			$userId = $_SESSION["act"];
			$stmt = $detailDb->prepare("SELECT id, map, updated_at, ytbe FROM detail WHERE id = ? AND user = ?");
			$stmt->execute([$id,$userId]);
			$existing = $stmt->fetch();
			if(!$existing) {
				\http_response_code(404);
				\echoJson(["status" => false,"code" => 4]);
				exit;
			}
			$today = \date("Y-m-d");
			$lastUpdateDate = \date("Y-m-d",\strtotime($existing["updated_at"] ?? "2000-01-01"));
			// 1日1回まで付与（同日中の連続編集でポイントを狙えないようにする）
			$shouldAddPoint = $lastUpdateDate !== $today;
			$ytbeJson = $ytbe === null ? ($existing["ytbe"] ?? "[]") : \json_encode($ytbe);
			if(\array_key_exists("img",$_INPUT) || \array_key_exists("audio",$_INPUT)) {
				$stmt = $detailDb->prepare("UPDATE detail SET date = ?, ytbe = ?, memo = ?, img = ?, audio = ?, updated_at = NOW() WHERE id = ? AND user = ?");
				$stmt->execute([$date,$ytbeJson,$memo,\json_encode($img),\json_encode($audio),$id,$userId]);
			} else {
				$stmt = $detailDb->prepare("UPDATE detail SET date = ?, ytbe = ?, memo = ?, updated_at = NOW() WHERE id = ? AND user = ?");
				$stmt->execute([$date,$ytbeJson,$memo,$id,$userId]);
			}
			if($shouldAddPoint) {
				\addPointByType("survey_2");
				\echoJson(["status" => true,"code" => 0,"point_added" => true]);
			} else {
				\echoJson(["status" => true,"code" => 0,"point_added" => false]);
			}
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Survey edit error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}

	private static function surveyRemove(string $base): void {
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$id = $_INPUT["id"] ?? "";
		if(empty($id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		try {
			$detailDb = \DB::getInstance("highwayradio_detail");
			$userId = $_SESSION["act"];
			$user = \accountInfo();
			if($user["role"] >= 3) {
				$stmt = $detailDb->prepare("SELECT id, map, img FROM detail WHERE id = ?");
				$stmt->execute([$id]);
			} else {
				$stmt = $detailDb->prepare("SELECT id, map, img FROM detail WHERE id = ? AND user = ?");
				$stmt->execute([$id,$userId]);
			}
			$detail = $stmt->fetch();
			if(!$detail) {
				\http_response_code(404);
				\echoJson(["status" => false,"code" => 2]);
				exit;
			}
			if($user["role"] >= 3) {
				$stmt = $detailDb->prepare("DELETE FROM detail WHERE id = ?");
				$stmt->execute([$id]);
			} else {
				$stmt = $detailDb->prepare("DELETE FROM detail WHERE id = ? AND user = ?");
				$stmt->execute([$id,$userId]);
			}
			\updateStatusCount("survey",-1);
			// この局の現地調査が0件になった場合、check（調査がある局数）も減らす
			$stmt = $detailDb->prepare("SELECT COUNT(*) FROM detail WHERE map = ?");
			$stmt->execute([$detail["map"]]);
			if((int)$stmt->fetchColumn() === 0) {
				\updateStatusCount("check",-1);
			}
			\echoJson(["status" => true,"code" => 0]);
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("Survey remove error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}