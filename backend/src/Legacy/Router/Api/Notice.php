<?php
declare(strict_types = 1);
namespace Router\Api;

/**
 * V1 src/router/Api/Notice.php の移植。
 * GET /api/notice?for=act|normal|all&id=... でお知らせを JSON で返す。
 */
class Notice {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$pdo = \DB::getInstance("highwayradio_notice");
		$id = $_GET["id"] ?? null;
		$for = $_GET["for"] ?? "act";
		if(!\in_array($for,["act","normal","all"],true)) $for = "act";

		$forClause = match($for) {
			"act" => "(`for` = 'act' OR `for` = 'all')",
			"normal" => "(`for` = 'normal' OR `for` = 'all')",
			default => "1=1",
		};
		if($id) {
			$stmt = $pdo->prepare("SELECT * FROM list WHERE id = ? AND {$forClause}");
			$stmt->execute([$id]);
			$notice = $stmt->fetch();
			if(!$notice) {
				\http_response_code(404);
				\echoJson(["status" => false]);
				exit;
			}

			$notice["title"] = \htmlspecialchars($notice["title"] ?? "",ENT_QUOTES,"UTF-8");
			\echoJson(["status" => true,"notice" => $notice]);
		} else {
			$stmt = $pdo->prepare("SELECT id, title, type, updated_at, user, `for` FROM list WHERE {$forClause} ORDER BY updated_at DESC");
			$stmt->execute();
			$notices = $stmt->fetchAll();
			foreach($notices as &$n) {
				$n["title"] = \htmlspecialchars($n["title"] ?? "",ENT_QUOTES,"UTF-8");
			}
			unset($n);
			\echoJson(["status" => true,"notice" => $notices]);
		}
		exit;
	}
}
