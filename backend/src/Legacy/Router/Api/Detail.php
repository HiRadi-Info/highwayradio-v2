<?php
declare(strict_types = 1);
namespace Router\Api;

class Detail {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$id = $_GET["id"] ?? "";
		$type = $_GET["type"] ?? "all";
		if(empty($id)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$result = \detailStation($id,$type);
		\echoJson($result);
		exit;
	}
}