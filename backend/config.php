<?php
declare(strict_types=1);

/**
 * V2 既定設定。
 * プロジェクト直下の .env（または OS 環境変数）で上書きできる。
 * マッピングは backend/src/bootstrap.php を参照。
 */

$root = dirname(__DIR__);

return [
	"app" => [
		"name" => "ハイウェイラジオ 情報まとめ",
		"version" => "2.0.0-dev8",
		"updated_at" => "2026-11-28",
		"updated_at_num" => 1,
		"env" => "develop",
		"debug" => true,
		"timezone" => "Asia/Tokyo",
		"session_name" => "Highway1620",
	],
	"paths" => [
		"root" => $root,
		"backend" => __DIR__,
		"public" => $root."/public_html",
		"views" => __DIR__."/resources/views",
		"storage" => $root."/storage",
		"route_cache" => $root."/storage/cache/routes.php",
		"asset_manifest" => $root."/public_html/assets/.vite/manifest.json",
		"log_dir" => $root."/storage/logs",
		"data_dir" => $root."/data",
	],
	"database" => [
		"host" => "127.0.0.1",
		"port" => 3306,
		"user" => "root",
		"password" => "",
		"charset" => "utf8mb4",
		"names" => [
			"map" => "highwayradio_map",
			"detail" => "highwayradio_detail",
			"notice" => "highwayradio_notice",
			"act" => "highwayradio_act",
			"comment" => "highwayradio_comment",
		],
	],
	"assets" => [
		"aliases" => [
			"app.js" => "src/main.js",
			"style.css" => "src/styles/style.css",
			"dark.css" => "src/styles/dark.css",
			"docs.css" => "src/styles/docs.css",
		],
	],
	"legacy" => [
		// Cloudflare Turnstile。開発は公式テストキー（常に表示・検証成功）、本番は .env で実キーに上書きする。
		"turnstile_sitekey" => "0x4AAAAAACwV9qoZ0sWv-R_5",
		"turnstile_secret" => "",
		"mail_app_password" => "",
		"valid_key" => "",
	],
	"img_cdn" => "https://img.highwayradio.f5.si",
	"base_path" => "",
];
