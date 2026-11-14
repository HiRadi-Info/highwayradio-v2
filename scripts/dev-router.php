<?php
declare(strict_types=1);

/**
 * PHP ビルトインサーバー用ルーター。
 * 実ファイルはそのまま配信し、それ以外は front controller へ送る。
 */

$publicDir = realpath(dirname(__DIR__) . '/public_html');
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$requestPath = is_string($requestPath) && $requestPath !== '' ? $requestPath : '/';
// 日本語ファイル名などは URL エンコードされて届くため、静的ファイル判定の前にデコードする
$requestPath = rawurldecode($requestPath);

if ($publicDir !== false && $requestPath !== '/' && !str_contains($requestPath, '..')) {
	$file = $publicDir . str_replace('/', DIRECTORY_SEPARATOR, $requestPath);
	if (is_file($file)) {
		return false;
	}

	// ディレクトリ直下の index.html（モバイルPWAの /app/mobile/ など）
	if (is_dir($file) && is_file(rtrim($file, '/\\') . '/index.html')) {
		$index = rtrim($file, '/\\') . '/index.html';
		$ext = strtolower(pathinfo($index, PATHINFO_EXTENSION));
		$types = ['html' => 'text/html; charset=UTF-8', 'js' => 'application/javascript', 'css' => 'text/css', 'json' => 'application/json', 'webmanifest' => 'application/manifest+json', 'png' => 'image/png', 'svg' => 'image/svg+xml'];
		header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
		readfile($index);
		return true;
	}
}

require dirname(__DIR__) . '/public_html/index.php';
