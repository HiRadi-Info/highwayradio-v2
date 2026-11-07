<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Link {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");

		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}

		$userId = $_SESSION["act"];
		$type = \inputStr($_GET["type"] ?? null);
		$name = \htmlspecialchars(\inputStr($_POST["name"] ?? null),ENT_HTML5,"UTF-8");
		$url = \inputStr($_POST["url"] ?? null);
		$id = \inputStr($_POST["id"] ?? null);
		$open =(int)($_POST["open"] ?? 0);

		try {
			$pdo = \DB::getInstance("highwayradio_act");

			match($type) {
				"list" =>(function() use($userId,$pdo) {
					$stmt = $pdo->prepare("SELECT * FROM link WHERE user_id = ? ORDER BY updated_at DESC");
					$stmt->execute([$userId]);
					\echoJson(["status" => true,"data" => $stmt->fetchAll()]);
				})(),
				"add" =>(function() use($userId,$pdo,$name,$url,$open) {
					if(empty($name) || empty($url)) {
						\echoJson(["status" => false,"code" => 1]);
						return;
					}
					if(!\preg_match("#^https?://#",$url)) {
						$url = "https://".$url;
					}
					if(!\filter_var($url,FILTER_VALIDATE_URL)) {
						\echoJson(["status" => false,"code" => 2]);
						return;
					}
					$newId = \uuidV7();
					$stmt = $pdo->prepare("INSERT INTO link(id,user_id,name,url,open) VALUES(?,?,?,?,?)");
					$stmt->execute([$newId,$userId,$name,$url,$open]);
					\echoJson(["status" => true,"id" => $newId]);
				})(),
				"edit" =>(function() use($userId,$pdo,$id,$name,$url,$open) {
					if(empty($id) || empty($name) || empty($url)) {
						\echoJson(["status" => false,"code" => 3]);
						return;
					}
					if(!\preg_match("#^https?://#",$url)) {
						$url = "https://".$url;
					}
					if(!\filter_var($url,FILTER_VALIDATE_URL)) {
						\echoJson(["status" => false,"code" => 2]);
						return;
					}
					$stmt = $pdo->prepare("UPDATE link SET name = ?,url = ?,open = ?,updated_at = NOW() WHERE id = ? AND user_id = ?");
					$stmt->execute([$name,$url,$open,$id,$userId]);
					\echoJson(["status" => true]);
				})(),
				"remove" =>(function() use($userId,$pdo,$id) {
					if(empty($id)) {
						\echoJson(["status" => false,"code" => 4]);
						return;
					}
					$stmt = $pdo->prepare("DELETE FROM link WHERE id = ? AND user_id = ?");
					$stmt->execute([$id,$userId]);
					\echoJson(["status" => true]);
				})(),
				"search" =>(function() use($pdo) {
					$q = $_GET["q"] ?? "";
					if(empty($q)) {
						\echoJson(["status" => false,"code" => 1]);
						return;
					}
					$keyword = "%{$q}%";
					$stmt = $pdo->prepare("SELECT * FROM link WHERE open = 1 AND(name LIKE ? OR url LIKE ?) ORDER BY updated_at DESC");
					$stmt->execute([$keyword,$keyword]);
					$links = $stmt->fetchAll();

					$userIds = \array_unique(\array_column($links,"user_id"));
					$userData = [];
					if(!empty($userIds)) {
						$actDb = \DB::getInstance("highwayradio_act");
						$placeholders = \implode(",",\array_fill(0,\count($userIds),"?"));
						$stmtUser = $actDb->prepare("SELECT id,user_id,name FROM users WHERE id IN($placeholders)");
						$stmtUser->execute(\array_values($userIds));
						foreach($stmtUser->fetchAll() as $u) {
							$userData[$u["id"]] = $u;
						}
					}

					foreach($links as &$link) {
						$u = $userData[$link["user_id"]] ?? null;
						if($u) {
							$visibility = \getProfileVisibility($u["id"]);
							// 表示名は innerHTML に挿入されるためエスケープする（Comment.php と同じ方針）
							$link["user_name"] =($visibility & 14) === 14 ? null : \htmlspecialchars($u["name"],ENT_QUOTES,"UTF-8");
							$link["user_user_id"] =($visibility & 14) === 14 ? null : \htmlspecialchars($u["user_id"],ENT_QUOTES,"UTF-8");
						} else {
							$link["user_name"] = null;
							$link["user_user_id"] = null;
						}
					}

					\echoJson(["status" => true,"data" => $links]);
				})(),
				default =>(function() {
					\http_response_code(400);
					\echoJson(["status" => false,"code" => -1]);
				})(),
			};
		} catch(\Throwable $e) {
			\http_response_code(400);
			\error_log("link error: ".$e->getMessage());
			\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}
}