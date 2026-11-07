<?php
declare(strict_types=1);

namespace App\Legacy;

use App\App;
use App\Http\Response;
use App\View\View;

/**
 * V1 由来の Router\* クラスを V2 の Response に変換するブリッジ。
 */
final class LegacyBridge
{
	/** @return list<string> */
	public static function scriptsFor(string $path): array
	{
		$base = App::basePath();
		$scripts = [];
		if (preg_match('~^/account(?:/|$)~', $path) === 1) {
			$scripts[] = $base . '/js/act.js';
			if (preg_match('~^/account/(?:login|signup)(?:/|$)~', $path) === 1) {
				$scripts[] = $base . '/js/account-auth.js';
			}
			if (preg_match('~^/account/(?:survey|check)(?:/|$)~', $path) === 1) {
				$scripts[] = $base . '/js/line-editor.js';
			}
		}
		return $scripts;
	}

	public static function handlePage(string $path): ?Response
	{
		LegacyBootstrap::init();
		$result = self::dispatch($path);
		if ($result === null) {
			return null;
		}
		[$body, $status, $headers] = $result;
		if ($status >= 300 && $status < 400 && isset($headers['Location'])) {
			return Response::redirect($headers['Location'], $status);
		}
		$pageHtml = (string) ($body['html'] ?? '');
		if (\defined('TURNSTILE_SITEKEY') && TURNSTILE_SITEKEY !== '') {
			$pageHtml = str_replace('data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"', 'data-sitekey="' . TURNSTILE_SITEKEY . '"', $pageHtml);
		}
		$response = View::render('pages/legacy', [
			'title' => (string) ($body['title'] ?? ''),
			'legacy_html' => $pageHtml,
			'show_title' => (bool) ($body['show_title'] ?? true),
			'legacy_scripts' => self::scriptsFor($path),
		]);
		if ($status >= 400) {
			$response = $response->withStatus($status);
		}
		foreach ($headers as $name => $value) {
			if (in_array(strtolower($name), ['content-type', 'location', 'content-length'], true)) {
				continue;
			}
			$response = $response->withHeader($name, $value);
		}
		return $response;
	}

	public static function handleApi(string $path): ?Response
	{
		LegacyBootstrap::init();
		$result = self::dispatch($path);
		if ($result === null) {
			return null;
		}
		[$data, $status, $headers] = $result;
		if (!isset($headers['Content-Type'])) {
			$headers['Content-Type'] = 'application/json; charset=UTF-8';
		}
		return Response::make($data, $status, $headers);
	}

	/**
	 * @return array{0:array<string,mixed>|string,1:int,2:array<string,string>}|null
	 */
	private static function dispatch(string $path): ?array
	{
		$captured = false;
		ob_start();
		$captured = true;
		$status = 200;
		try {
			$router = new \Route(BASE);
			$result = $router->dispatch($path);
			if (!($result['found'] ?? false)) {
				ob_end_clean();
				return null;
			}
			$output = (string) ob_get_clean();
			$captured = false;
			$status = (int) http_response_code();
			$headers = self::captureHeaders();
			header_remove();
			if ($output !== '') {
				return [$output, $status, $headers];
			}
			return [[
				'title' => (string) ($result['title'] ?? ''),
				'html' => (string) ($result['body'] ?? ''),
				'show_title' => ($result['titleFlag'] ?? true) !== false,
			], $status, $headers];
		} catch (LegacyExit $e) {
			if ($captured) {
				$output = (string) ob_get_clean();
			} else {
				$output = '';
			}
			$status = (int) http_response_code();
			$headers = self::captureHeaders();
			header_remove();
			if ($output !== '') {
				return [$output, $status, $headers];
			}
			return [[
				'title' => '',
				'html' => '',
				'show_title' => false,
			], $status, $headers];
		} catch (\Throwable $e) {
			if ($captured) {
				@ob_end_clean();
			}
			throw $e;
		}
	}

	/** @return array<string,string> */
	private static function captureHeaders(): array
	{
		$headers = [];
		foreach (headers_list() as $line) {
			$pos = strpos($line, ':');
			if ($pos === false) {
				continue;
			}
			$headers[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
		}
		return $headers;
	}
}
