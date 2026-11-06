<?php
declare(strict_types=1);

/**
 * V2 既定設定。
 * プロジェクト直下の .env（または OS 環境変数）で上書きできる。
 * マッピングは backend/src/bootstrap.php を参照。
 */

$root = dirname(__DIR__);

return [
	'app' => [
		'name' => 'ハイウェイラジオ 情報まとめ',
		'version' => '2.0.0-dev',
		'env' => 'develop',
		'debug' => true,
		'timezone' => 'Asia/Tokyo',
		'session_name' => 'HWRV2SESS',
	],
	'paths' => [
		'root' => $root,
		'backend' => __DIR__,
		'public' => $root . '/public',
		'views' => __DIR__ . '/resources/views',
		'storage' => $root . '/storage',
		'route_cache' => $root . '/storage/cache/routes.php',
		'asset_manifest' => $root . '/public/assets/.vite/manifest.json',
		'log_dir' => $root . '/storage/logs',
		'data_dir' => dirname($root) . '/highwayradio/data',
	],
	'database' => [
		'host' => '127.0.0.1',
		'port' => 3306,
		'user' => 'root',
		'password' => '',
		'charset' => 'utf8mb4',
		'names' => [
			'map' => 'highwayradio_map',
			'detail' => 'highwayradio_detail',
			'notice' => 'highwayradio_notice',
			'act' => 'highwayradio_act',
			'comment' => 'highwayradio_comment',
		],
	],
	'assets' => [
		'aliases' => [
			'app.js' => 'src/main.js',
			'style.css' => 'src/styles/style.css',
			'dark.css' => 'src/styles/dark.css',
			'docs.css' => 'src/styles/docs.css',
		],
	],
	'img_cdn' => 'https://img.highwayradio.f5.si',
	'base_path' => '',
];
