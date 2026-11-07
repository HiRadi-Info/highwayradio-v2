<?php
declare(strict_types = 1);
namespace Router;

class Api404 {
	public static function handle(string $base,string $uri,...$params): void {
		\http_response_code(404);
		$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
		echo <<<HTML
		<!DOCTYPE html>
		<html lang="en">
		<head>
		<meta charset="utf-8">
		<title>Error</title>
		</head>
		<body>
		<pre>Cannot {$method} {$base}{$uri}</pre>
		</body>
		</html>
		HTML;
		exit;
	}
}