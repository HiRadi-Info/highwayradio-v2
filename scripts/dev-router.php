<?php
declare(strict_types=1);

/**
 * PHP ビルトインサーバー用ルーター。
 * 実ファイルはそのまま配信し、それ以外は front controller へ送る。
 */

$publicDir = realpath(dirname(__DIR__) . '/public');
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$requestPath = is_string($requestPath) && $requestPath !== '' ? $requestPath : '/';
// 日本語ファイル名などは URL エンコードされて届くため、静的ファイル判定の前にデコードする
$requestPath = rawurldecode($requestPath);

if ($publicDir !== false && $requestPath !== '/' && !str_contains($requestPath, '..')) {
	$file = $publicDir . str_replace('/', DIRECTORY_SEPARATOR, $requestPath);
	if (is_file($file)) {
		return false;
	}
}

require dirname(__DIR__) . '/public/index.php';
