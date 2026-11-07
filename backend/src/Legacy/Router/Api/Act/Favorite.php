<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/**
 * お気に入り API（data/account/{userId}/favorite/{uuid} の空ファイル方式）
 * GET  /api/act/favorite?map_id=…   … 自分の状態 + お気に入り数
 * POST /api/act/favorite {"map_id","on"} … 追加/解除（追加時は放送局作成者に通知）
 * GET  /api/act/favorite/list      … 自分のお気に入りUUID一覧
 */
class Favorite {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// お気に入りの参照・追加/解除はログイン＋TOTP認証が必要
		\Router\Api\Guard::require();
		$userId = (string)$_SESSION["act"];
		$method = $_SERVER["REQUEST_METHOD"];

		if($method === "GET" && ($_GET["list"] ?? "") === "1") {
			$ids = \getUserFavorites($userId);
			$detail = ($_GET["detail"] ?? "") === "1" ? true : false;
			$data = [];
			if($detail && !empty($ids)) {
				$db = \DB::getInstance("highwayradio_map");
				$ph = \implode(",",\array_fill(0,\count($ids),"?"));
				$stmt = $db->prepare("SELECT id, name, road_name, road_code, status FROM map WHERE id IN ($ph) ORDER BY name");
				$stmt->execute($ids);
				foreach($stmt->fetchAll() as $row) {
					$row["name"] = \htmlspecialchars($row["name"] ?? "",ENT_QUOTES,"UTF-8");
					$row["road_name"] = \htmlspecialchars($row["road_name"] ?? "",ENT_QUOTES,"UTF-8");
					$row["road_code"] = \htmlspecialchars($row["road_code"] ?? "",ENT_QUOTES,"UTF-8");
					$data[] = $row;
				}
			} else {
				$data = $ids;
			}
			\echoJson(["status" => true,"data" => $data]);
			exit;
		}
		if($method === "GET") {
			$mapId = \inputStr($_GET["map_id"] ?? null);
			if(!\isValidMapId($mapId)) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 1]);
				exit;
			}
			\echoJson([
				"status" => true,
				"fav" => \isFavorite($userId,$mapId),
				"count" => \getFavoriteCount($mapId),
			]);
			exit;
		}
		if($method === "POST") {
			$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
			$mapId = \inputStr($_INPUT["map_id"] ?? null);
			if(!\isValidMapId($mapId)) {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => 1]);
				exit;
			}
			$on = !empty($_INPUT["on"]);
			if($on && !\isFavorite($userId,$mapId)) {
				// 放送局作成者（予備調査の作成者）に通知
				$creator = \getStationCreator($mapId);
				if($creator && $creator !== $userId) {
					$stmt = \DB::getInstance("highwayradio_map")->prepare("SELECT name, road_code FROM map WHERE id = ?");
					$stmt->execute([$mapId]);
					$mapRow = $stmt->fetch() ?: [];
					$name = (string)($mapRow["name"] ?? "");
					$detailId = ((string)($mapRow["road_code"] ?? "") !== "") ? $mapRow["road_code"]."-".\rawurlencode((string)$mapRow["name"]) : (string)$mapId;
					\createNotification($creator,"favorite","あなたの放送局がお気に入りされました！","「{$name}局」が誰かにお気に入りに追加されました。","/detail/{$detailId}");
				}
			}
			\setFavorite($userId,$mapId,$on);
			\echoJson([
				"status" => true,
				"fav" => \isFavorite($userId,$mapId),
				"count" => \getFavoriteCount($mapId),
			]);
			exit;
		}
		\http_response_code(405);
		\echoJson(["status" => false,"code" => 99]);
		exit;
	}
}
