<?php
declare(strict_types=1);

namespace App;

use App\Asset\AssetManager;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\MethodNotAllowedException;
use App\Routing\RouteCache;
use App\Routing\RouteNotFoundException;
use App\Routing\Router;
use App\Support\Auth;
use App\View\View;

/**
 * アプリケーションのエントリポイント。
 */
final class App
{
	private const ALLOWED_HOSTS = ['highwayradio.cloudfree.jp', 'highwayradio.f5.si', 'www.highwayradio.f5.si', 'localhost', '127.0.0.1', '192.168.1.73'];

	private static ?Router $router = null;
	private static ?Request $request = null;
	private static string $basePath = '';

	public static function run(): void
	{
		$request = Request::fromGlobals();
		self::$basePath = self::detectBasePath($request);
		$request = $request->withBasePath(self::$basePath);
		self::$request = $request;

		self::sendSecurityHeaders();
		self::checkOrigin($request);
		// アカウント認証・モバイルAPIはセッションを使う
		self::startSession();

		// メンテナンス / サイトロック（V1 index.php 相当）
		$siteMode = self::siteModeState();
		$siteModeBypass = self::siteModeBypass($siteMode);

		// ルート表を読み込む（develop 時はコントローラ更新で自動再コンパイル）
		$prefixToDir = ['App\\Controller\\' => HWR_BACKEND . '/src/Controller'];
		$routes = [];
		try {
			$routes = RouteCache::load(
				(string) Config::get('paths.route_cache'),
				$prefixToDir,
				Config::isDevelop(),
			);
		} catch (\Throwable $e) {
			self::logThrowable($e);
		}

		self::$router = new Router($routes, self::$basePath);
		self::initView($request, $siteMode, $siteModeBypass);

		try {
			$response = self::$router->handle($request);
		} catch (RouteNotFoundException $e) {
			$path = $request->path();
			if ($path === '/api' || str_starts_with($path, '/api/')) {
				// 未登録の API は V1 互換の JSON 404（V1 Api404 相当）
				$response = Response::json(['status' => false, 'code' => 404], 404);
			} else {
				$response = self::errorResponse($request, 'errors/404', '404 Not Found', 404);
			}
		} catch (MethodNotAllowedException $e) {
			$response = self::errorResponse(
				$request,
				'errors/405',
				'405 Method Not Allowed',
				405,
				['Allow' => $e->allowHeader()],
			);
		} catch (\Throwable $e) {
			self::logThrowable($e);
			$response = self::errorResponse($request, 'errors/500', '500 Internal Server Error', 500);
		}

		// メンテナンス / サイトロック中は一般ユーザーへ 503 を返す
		$response = self::applySiteMode($request, $response, $siteMode, $siteModeBypass);

		// ログイン中のページを共有キャッシュ・ブラウザキャッシュに残さない
		$response = self::withPrivateCache($response);
		$response->send($request->isHead());
	}

	public static function routerOrNull(): ?Router
	{
		return self::$router;
	}

	public static function router(): Router
	{
		if (self::$router === null) {
			throw new \RuntimeException('Router がまだ初期化されていません');
		}
		return self::$router;
	}

	public static function requestOrNull(): ?Request
	{
		return self::$request;
	}

	public static function basePath(): string
	{
		return self::$basePath;
	}

	public static function isDark(Request $request): bool
	{
		return ($request->cookie('isDark') ?? '') === 'true';
	}

	/**
	 * セッションは必要になった時だけ開始する（アカウント機能はフェーズ2）。
	 */
	public static function startSession(): void
	{
		if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
			return;
		}
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
		// V1 と同じ 30 日。php.ini の既定（1440 秒 = 24 分）だとアイドル後に GC で消える
		ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
		// 未初期化のセッションIDを受け付けない（セッション固定攻撃の緩和）
		ini_set('session.use_strict_mode', '1');
		session_name((string) Config::get('app.session_name', 'HWRV2SESS'));
		session_set_cookie_params([
			'lifetime' => 3600 * 24 * 30,
			'path' => self::$basePath !== '' ? self::$basePath : '/',
			'httponly' => true,
			'secure' => $secure,
			'samesite' => 'Lax',
		]);
		session_start();
	}

	/**
	 * @param array{maintenance:bool,lock:bool} $siteMode
	 */
	private static function initView(Request $request, array $siteMode, bool $siteModeBypass): void
	{
		View::init((string) Config::get('paths.views', HWR_BACKEND . '/resources/views'));
		View::share([
			'base' => self::$basePath,
			'isDark' => self::isDark($request),
			'version' => (string) Config::get('app.version', ''),
			'siteName' => (string) Config::get('app.name', 'ハイウェイラジオ 情報まとめ'),
			'siteHost' => self::siteHost(),
			'requestPath' => $request->path(),
			'query' => $request->queryAll(),
			'siteMode' => $siteMode,
			'siteModeBypass' => $siteModeBypass,
		]);
		AssetManager::init(
			(string) Config::get('paths.asset_manifest', ''),
			(array) Config::get('assets.aliases', []),
			self::$basePath,
		);
	}

	/**
	 * メンテナンス / サイトロックの状態（V1 index.php の isMaintenance / isLock）。
	 *
	 * @return array{maintenance:bool,lock:bool}
	 */
	private static function siteModeState(): array
	{
		try {
			return AdminRepository::modeState();
		} catch (\Throwable $e) {
			self::logThrowable($e);
			return ['maintenance' => false, 'lock' => false];
		}
	}

	/**
	 * モード中でもサイトを利用できるか（V1 と同じく role >= 2 のログインユーザー）。
	 *
	 * @param array{maintenance:bool,lock:bool} $siteMode
	 */
	private static function siteModeBypass(array $siteMode): bool
	{
		if (!$siteMode['maintenance'] && !$siteMode['lock']) {
			return false;
		}
		try {
			$user = Auth::user();
		} catch (\Throwable $e) {
			self::logThrowable($e);
			return false;
		}
		return $user !== null && (int) ($user['role'] ?? 0) >= 2;
	}

	/**
	 * モード中のレスポンスを V1 と同じ挙動へ差し替える。
	 *
	 * - ロック: 503・本文なし
	 * - メンテナンス: 503・Retry-After: 3600・案内文
	 * - モデレータ以上: 通常表示（レイアウト側で注意書きを表示）
	 * - API と sitemap.xml / map.xml: V1 と同様にそのまま応答
	 *
	 * @param array{maintenance:bool,lock:bool} $siteMode
	 */
	private static function applySiteMode(Request $request, Response $response, array $siteMode, bool $siteModeBypass): Response
	{
		if ($siteModeBypass || (!$siteMode['maintenance'] && !$siteMode['lock'])) {
			return $response;
		}

		$path = $request->path();
		if (
			$path === '/api' || str_starts_with($path, '/api/')
			|| $path === '/sitemap.xml' || $path === '/map.xml'
		) {
			return $response;
		}

		$noCache = 'no-store, no-cache, must-revalidate, max-age=0';
		if ($siteMode['lock']) {
			return Response::html('', 503)->withHeader('Cache-Control', $noCache);
		}

		return Response::html(self::maintenanceHtml(), 503)
			->withHeader('Retry-After', '3600')
			->withHeader('Cache-Control', $noCache);
	}

	private static function maintenanceHtml(): string
	{
		$year = date('Y');
		return '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="robots" content="noindex">'
			. '<title>メンテナンス中 | ハイウェイラジオ 情報まとめ</title></head><body>'
			. '<p>現在サイトメンテナンス中です。しばらくお待ちください。</p>'
			. '<pre>&copy; 2025-' . $year . ' 𛃤ー / yu-., &copy; 2026 ハイウェイラジオ 情報まとめ.</pre>'
			. '</body></html>';
	}

	/**
	 * ドキュメントルートからの相対ベースパスを求める。
	 * サブディレクトリ配備（/v2 など）でも url() が正しく動くようにする。
	 */
	private static function detectBasePath(Request $request): string
	{
		$configured = trim((string) Config::get('base_path', ''));
		if ($configured !== '') {
			$configured = '/' . trim($configured, '/');
			return $configured === '/' ? '' : $configured;
		}

		// PHP ビルトインサーバーは public/ がドキュメントルートなので常にルート。
		if (PHP_SAPI === 'cli-server') {
			return '';
		}

		$documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
		$scriptFilename = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
		if ($documentRoot !== '' && $scriptFilename !== '') {
			$documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
			$scriptDir = str_replace('\\', '/', dirname($scriptFilename));
			if ($documentRoot !== '' && str_starts_with($scriptDir, $documentRoot)) {
				$base = rtrim(substr($scriptDir, strlen($documentRoot)), '/');
				if ($base !== '' && $base[0] !== '/') {
					$base = '/' . $base;
				}
				return $base;
			}
		}

		$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
		$base = rtrim(dirname($scriptName), '/');
		if ($base === '.' || $base === '/') {
			return '';
		}
		return $base;
	}

	private static function sendSecurityHeaders(): void
	{
		if (PHP_SAPI === 'cli') {
			return;
		}
		header('X-Content-Type-Options: nosniff');
		header('X-Frame-Options: SAMEORIGIN');
		header('Referrer-Policy: strict-origin-when-cross-origin');
		header('Permissions-Policy: geolocation=(self), microphone=(), camera=(), payment=(), usb=()');
		header('X-Powered-By: HighwayRadio-V2');
	}

	/**
	 * 非 GET リクエストの同一オリジン検査（V1 と同じ考え方）。
	 */
	private static function checkOrigin(Request $request): void
	{
		if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS', 'TRACE'], true)) {
			return;
		}

		// ブラウザが送る Sec-Fetch-Site が cross-site なら、Origin が無い場合でも拒否する
		// （Origin を付けない一部の環境・拡張機能からの CSRF を防ぐ）。
		if (strtolower((string) ($request->header('sec-fetch-site') ?? '')) === 'cross-site') {
			Response::json(['status' => false, 'code' => -1, 'error' => 'huh???'], 403)->send();
			exit;
		}

		$origin = $request->header('origin') ?? '';
		if ($origin === '') {
			return;
		}

		$originHost = (string) parse_url($origin, PHP_URL_HOST);
		$expectedHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
		$expectedHostName = preg_replace('/:\d+$/', '', $expectedHost) ?? $expectedHost;
		$originPort = parse_url($origin, PHP_URL_PORT);
		$expectedPort = null;
		if (str_contains($expectedHost, ':')) {
			$expectedPort = (int) substr($expectedHost, strrpos($expectedHost, ':') + 1);
		}
		$hostOk = strcasecmp($originHost, (string) $expectedHostName) === 0;
		$portOk = ($originPort === null) || ($expectedPort === null) || ((int) $originPort === $expectedPort);

		if (!$hostOk || !$portOk) {
			Response::json(['status' => false, 'code' => -1, 'error' => 'huh???'], 403)->send();
			exit;
		}
	}

	/**
	 * @param array<string,string> $headers
	 */
	private static function errorResponse(Request $request, string $template, string $title, int $status, array $headers = []): Response
	{
		$path = $request->path();
		if ($path === '/api' || str_starts_with($path, '/api/')) {
			$error = match ($status) {
				404 => 'not found',
				405 => 'method not allowed',
				403 => 'forbidden',
				default => 'internal server error',
			};
			return Response::json(['status' => false, 'error' => $error], $status, $headers);
		}

		try {
			$response = View::render($template, ['title' => $title, 'show_title' => true]);
			$response = $response->withStatus($status);
		} catch (\Throwable $e) {
			self::logThrowable($e);
			$response = Response::html(self::fallbackErrorHtml($title), $status);
		}

		foreach ($headers as $name => $value) {
			$response = $response->withHeader($name, $value);
		}
		return $response;
	}

	private static function fallbackErrorHtml(string $title): string
	{
		$safe = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<title>' . $safe . '</title></head><body>'
			. '<h1>' . $safe . '</h1>'
			. '<p>申し訳ありません。ページを表示できませんでした。</p>'
			. '</body></html>';
	}

	private static function logThrowable(\Throwable $e): void
	{
		error_log(sprintf(
			'[%s] %s: %s in %s:%d',
			get_class($e),
			'アプリケーションエラー',
			$e->getMessage(),
			$e->getFile(),
			$e->getLine(),
		));
	}

	public static function siteHost(): string
	{
		$host = strtolower((string) ($_SERVER['SERVER_NAME'] ?? ''));
		return in_array($host, self::ALLOWED_HOSTS, true) ? $host : 'highwayradio.cloudfree.jp';
	}

	/**
	 * メール本文などに埋め込む「このサイトのホスト名」。
	 *
	 * Host ヘッダはクライアントが自由に付けられるため、そのまま URL を組み立てると
	 * パスワードリセット等のリンクを攻撃者ドメインへ差し替えられる（Host ヘッダ
	 * インジェクション）。許可リストにあるホストだけを採用し、それ以外は既定ホストへ落とす。
	 */
	public static function requestHost(): string
	{
		$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
		$host = (string) preg_replace('/:\d+$/', '', $host);
		if ($host !== '' && self::isAllowedHost($host)) {
			return $host;
		}
		return self::siteHost();
	}

	/**
	 * 許可済みのホスト名か（Host ヘッダの反映による URL 偽装・キャッシュ汚染の防止）。
	 * ポートは無視する。
	 */
	public static function isAllowedHost(string $host): bool
	{
		$host = strtolower(trim($host));
		$host = (string) preg_replace('/:\d+$/', '', $host);
		return $host !== '' && in_array($host, self::ALLOWED_HOSTS, true);
	}

	/**
	 * ログイン中のレスポンスに個人情報がキャッシュとして残らないようにする。
	 * コントローラが Cache-Control を明示している場合はそちらを尊重する。
	 */
	private static function withPrivateCache(Response $response): Response
	{
		$headers = array_change_key_case($response->headers(), CASE_LOWER);
		if (isset($headers['cache-control'])) {
			return $response;
		}
		if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION['act'])) {
			return $response;
		}
		return $response
			->withHeader('Cache-Control', 'private, no-cache, no-store, must-revalidate')
			->withHeader('Vary', 'Cookie');
	}
}
