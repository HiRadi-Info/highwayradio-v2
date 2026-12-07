<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use App\Database\Database;
use Throwable;

/**
 * プロフィールリンクの本人確認（Mastodon などで使われる rel="me" 検証の再実装）。
 *
 * - 公開プロフィールのリンクには rel="me" を付ける（相手サイトがこのプロフィールへの
 *   rel="me" リンクを持っていれば、Mastodon 側で本人確認できる）。
 * - このクラスは逆方向の確認も行う: リンク先のページに「このプロフィール URL」への
 *   rel="me" リンクがあるかを取得して調べ、あれば本人確認済みとしてバッジを出す。
 * - 結果は profile_link_verify テーブル（act DB）にキャッシュする。
 *   毎回リンク先へアクセスしないよう、保存時にだけ再確認する。
 *
 * 外部 URL を取得するため、SSRF 対策としてポート 80/443 のみ・private/reserved IP へは
 * 接続しない（DNS 解決後の IP を検査し、CURLOPT_RESOLVE で固定する）。
 * 本人確認の取得は HTTPS のみ（開発用 loopback だけ HTTP を許可する）。
 */
final class ProfileLinkVerifier
{
	/** 本人確認結果のキャッシュ有効期間（秒） */
	public const CACHE_TTL = 86400;

	/** 1回の保存でリンク先へアクセスする合計時間の上限（秒） */
	public const FETCH_BUDGET = 4.0;

	/** 取得する HTML の上限（バイト） */
	private const MAX_BYTES = 524288;

	/** リダイレクトを追う最大回数 */
	private const MAX_REDIRECTS = 3;

	/** 本人確認の結果が失敗（通信エラー等）だった場合の再試行間隔（秒） */
	private const FAILURE_RETRY = 3600;

	private const USER_AGENT = 'HighwayRadio-Verifier/1.0 (+https://highwayradio.cloudfree.jp/)';

	/** このリクエスト内でテーブル作成が成功したか */
	private static bool $tableEnsured = false;

	/** テーブル作成を試みて失敗したか（毎回 CREATE TABLE を投げない） */
	private static bool $tableFailed = false;

	/**
	 * profile_link_verify テーブルが無ければ作る。失敗時は error_log のみ。
	 */
	public static function ensureTable(): void
	{
		if (self::$tableEnsured || self::$tableFailed) {
			return;
		}
		try {
			Database::act()->exec(
				'CREATE TABLE IF NOT EXISTS profile_link_verify (
					user CHAR(36) NOT NULL,
					url_hash CHAR(64) NOT NULL,
					url VARCHAR(2048) NOT NULL,
					verified TINYINT NOT NULL DEFAULT 0,
					failed TINYINT NOT NULL DEFAULT 0,
					checked_at DATETIME NOT NULL,
					PRIMARY KEY (user, url_hash),
					KEY idx_checked (checked_at)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
			);
			self::$tableEnsured = true;
		} catch (Throwable $e) {
			self::$tableFailed = true;
			error_log('ProfileLinkVerifier::ensureTable: ' . $e->getMessage());
		}
	}

	public static function isReady(): bool
	{
		self::ensureTable();
		return self::$tableEnsured;
	}

	/**
	 * 保存済みの本人確認結果を返す（リンク先へはアクセスしない）。
	 *
	 * @param list<array<string,mixed>> $links
	 * @return array<string,bool> url_hash => verified
	 */
	public static function statusForUser(string $userId, array $links): array
	{
		if (!Uuid::isValid($userId) || $links === [] || !self::isReady()) {
			return [];
		}
		$hashes = [];
		foreach ($links as $link) {
			if (!is_array($link)) {
				continue;
			}
			$url = (string) ($link['url'] ?? '');
			if ($url !== '') {
				$hashes[self::urlHash($url)] = true;
			}
		}
		if ($hashes === []) {
			return [];
		}
		try {
			$stmt = Database::act()->prepare('SELECT url_hash, verified FROM profile_link_verify WHERE user = ?');
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();
		} catch (Throwable $e) {
			error_log('ProfileLinkVerifier::statusForUser: ' . $e->getMessage());
			return [];
		}
		$status = [];
		foreach ($rows as $row) {
			$hash = (string) ($row['url_hash'] ?? '');
			if ($hash !== '' && isset($hashes[$hash])) {
				$status[$hash] = (int) ($row['verified'] ?? 0) === 1;
			}
		}
		return $status;
	}

	/**
	 * リンク先へアクセスして本人確認を行い、キャッシュを更新する。
	 * 前回と URL が同じでキャッシュが新しい場合はアクセスしない。
	 *
	 * @param list<array{name?:string,url:string}> $links
	 * @return array<string,bool> url_hash => verified
	 */
	public static function refresh(string $userId, string $profileUrl, array $links): array
	{
		if (!Uuid::isValid($userId) || $profileUrl === '' || !self::isReady()) {
			return [];
		}
		$urls = [];
		foreach ($links as $link) {
			if (!is_array($link)) {
				continue;
			}
			$url = trim((string) ($link['url'] ?? ''));
			if ($url !== '') {
				$urls[self::urlHash($url)] = $url;
			}
		}
		if ($urls === []) {
			self::deleteStale($userId, []);
			return [];
		}

		$cached = self::loadCache($userId);
		$deadline = microtime(true) + self::FETCH_BUDGET;
		$results = [];
		foreach ($urls as $hash => $url) {
			$entry = $cached[$hash] ?? null;
			if ($entry !== null && $entry['fresh']) {
				$results[$hash] = $entry['verified'];
				continue;
			}
			$remaining = $deadline - microtime(true);
			if ($remaining <= 0.3) {
				// 時間切れ: 既存の結果を維持し、次回の保存で再確認する
				$results[$hash] = $entry !== null ? $entry['verified'] : false;
				continue;
			}
			$verified = self::verifyUrl($url, $profileUrl, min(3.0, $remaining));
			if ($verified === null) {
				// 通信エラー: 既存の結果を維持（無ければ false）。1時間後に再試行できるよう failed=1 で保存する
				$results[$hash] = $entry !== null ? $entry['verified'] : false;
				if ($entry === null) {
					self::saveResult($userId, $hash, $url, false, true);
				}
				continue;
			}
			$results[$hash] = $verified;
			self::saveResult($userId, $hash, $url, $verified, false);
		}
		// キャッシュ済みで今回触らなかった行も含め、現在のリンクに無い結果を削除する
		self::deleteStale($userId, array_keys($urls));
		return $results;
	}

	/**
	 * プロフィールの絶対 URL（本人確認でリンク先と突き合わせる URL）。
	 *
	 * 本番は https、ローカル開発は http を既定にする。リバースプロキシ配下でも
	 * ホストは App::requestHost()（許可ホストのみ）を使う。
	 */
	public static function profileUrl(string $externalUserId): string
	{
		$host = App::requestHost();
		$localHosts = ['localhost', '127.0.0.1', '192.168.1.73'];
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
		if ($secure) {
			$scheme = 'https';
			$port = (int) ($_SERVER['SERVER_PORT'] ?? 443);
		} elseif (in_array($host, $localHosts, true)) {
			$scheme = 'http';
			$port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
		} else {
			// 本番（Apache 配下）は https 前提とする
			$scheme = 'https';
			$port = 443;
		}
		$defaultPort = $scheme === 'https' ? 443 : 80;
		$portSuffix = ($port > 0 && $port !== $defaultPort) ? ':' . $port : '';
		$base = rtrim(App::basePath(), '/');
		return $scheme . '://' . $host . $portSuffix . $base . '/user/' . rawurlencode($externalUserId);
	}

	/** URL キャッシュキー。 */
	public static function urlHash(string $url): string
	{
		return hash('sha256', trim($url));
	}

	/**
	 * 1件の URL を取得して、プロフィール URL への rel="me" リンクを探す。
	 *
	 * @return bool|null true=本人確認済み / false=未確認 / null=通信失敗
	 */
	public static function verifyUrl(string $url, string $profileUrl, float $timeout = 3.0, bool $allowPrivate = false): ?bool
	{
		$deadline = microtime(true) + max(0.5, $timeout);
		$current = $url;
		for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
			// 本人確認バッジの信頼性を守るため、公開 URL は HTTPS のみ取得する。
			// 開発用 loopback（allowPrivate=true）だけ HTTP を許可する。
			$scheme = strtolower((string) parse_url($current, PHP_URL_SCHEME));
			if ($scheme !== 'https' && !$allowPrivate) {
				return false;
			}
			if (!self::isSafeUrl($current, $allowPrivate)) {
				return false;
			}
			$remaining = $deadline - microtime(true);
			if ($remaining <= 0.2) {
				return null;
			}
			$response = self::fetch($current, $remaining, $allowPrivate);
			if ($response === null) {
				return null;
			}
			$status = (int) $response['status'];
			if ($status >= 300 && $status < 400) {
				$location = (string) ($response['headers']['location'] ?? '');
				$next = self::resolveUrl($current, $location);
				if ($next === null) {
					return false;
				}
				$current = $next;
				continue;
			}
			if ($status < 200 || $status >= 300) {
				return false;
			}
			return self::hasBacklink((string) $response['body'], $profileUrl, $current);
		}
		return false;
	}

	/**
	 * 取得した HTML に「プロフィール URL への rel="me" リンク」があるか。
	 * テスト用に public。
	 */
	public static function hasBacklink(string $html, string $profileUrl, string $pageUrl = ''): bool
	{
		if ($html === '' || $profileUrl === '') {
			return false;
		}
		if (preg_match_all('~<a\b[^>]*>~i', $html, $matches) === false || ($matches[0] ?? []) === []) {
			return false;
		}
		$target = self::normalizeUrl($profileUrl, true);
		if ($target === '') {
			return false;
		}
		foreach ($matches[0] as $tag) {
			$rel = '';
			$href = '';
			if (preg_match_all('~([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~', $tag, $attrs, PREG_SET_ORDER) !== false) {
				foreach ($attrs as $attr) {
					$name = strtolower((string) ($attr[1] ?? ''));
					$value = (string) ($attr[2] ?? '');
					if ($value === '' && !empty($attr[3])) {
						$value = (string) $attr[3];
					}
					if ($value === '' && isset($attr[4])) {
						$value = (string) $attr[4];
					}
					if ($name === 'rel') {
						$rel = $value;
					} elseif ($name === 'href') {
						$href = $value;
					}
				}
			}
			if ($rel === '' || $href === '') {
				continue;
			}
			$tokens = preg_split('~\s+~', strtolower(trim($rel))) ?: [];
			if (!in_array('me', $tokens, true)) {
				continue;
			}
			$href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$absolute = self::resolveUrl($pageUrl !== '' ? $pageUrl : $profileUrl, $href);
			if ($absolute !== null && self::normalizeUrl($absolute, true) === $target) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 外部アクセスしてよい URL か（SSRF 対策）。
	 * http/https のみ・ポート 80/443 のみ・private/reserved IP を拒否する。
	 * $allowPrivate はテスト専用（本番コードからは true にしない）。
	 */
	public static function isSafeUrl(string $url, bool $allowPrivate = false): bool
	{
		$parts = parse_url($url);
		if (!is_array($parts)) {
			return false;
		}
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		if (!in_array($scheme, ['http', 'https'], true)) {
			return false;
		}
		if (isset($parts['user']) || isset($parts['pass'])) {
			return false;
		}
		$host = (string) ($parts['host'] ?? '');
		if ($host === '') {
			return false;
		}
		$port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
		// 本番は 80/443 のみ。$allowPrivate はテスト用で、任意のポートを許可する。
		if (!$allowPrivate && !in_array($port, [80, 443], true)) {
			return false;
		}
		$bareHost = trim($host, '[]');
		if (filter_var($bareHost, FILTER_VALIDATE_IP) !== false) {
			return self::isPublicIp($bareHost, $allowPrivate);
		}
		$ips = self::resolveHost($bareHost);
		if ($ips === []) {
			return false;
		}
		foreach ($ips as $ip) {
			if (!self::isPublicIp($ip, $allowPrivate)) {
				return false;
			}
		}
		return true;
	}

	/** URL を比較用に正規化する（ホスト小文字・既定ポート削除・末尾スラッシュ削除）。 */
	public static function normalizeUrl(string $url, bool $ignoreScheme = false): string
	{
		$parts = parse_url(trim($url));
		if (!is_array($parts) || (string) ($parts['host'] ?? '') === '') {
			return '';
		}
		$scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
		$host = strtolower((string) $parts['host']);
		$port = isset($parts['port']) ? (int) $parts['port'] : null;
		if (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
			$port = null;
		}
		$path = (string) ($parts['path'] ?? '/');
		if ($path === '') {
			$path = '/';
		}
		$path = rtrim($path, '/');
		if ($path === '') {
			$path = '/';
		}
		$prefix = $ignoreScheme ? '' : $scheme . '://';
		return $prefix . $host . ($port !== null ? ':' . $port : '') . $path;
	}

	/**
	 * 相対 URL をページ URL 基準で解決する。解決できなければ null。
	 */
	public static function resolveUrl(string $baseUrl, string $href): ?string
	{
		$href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if ($href === '' || $href[0] === '#') {
			return null;
		}
		if (preg_match('~^[a-z][a-z0-9+.\-]*://~i', $href) === 1) {
			return $href;
		}
		$base = parse_url($baseUrl);
		if (!is_array($base) || (string) ($base['host'] ?? '') === '') {
			return null;
		}
		$scheme = strtolower((string) ($base['scheme'] ?? 'https'));
		$authority = $scheme . '://' . $base['host'];
		if (isset($base['port'])) {
			$authority .= ':' . (int) $base['port'];
		}
		if (str_starts_with($href, '//')) {
			return $scheme . ':' . $href;
		}
		if ($href[0] === '/') {
			return $authority . self::removeDotSegments($href);
		}
		$path = (string) ($base['path'] ?? '/');
		$slash = strrpos($path, '/');
		$dir = $slash === false ? '/' : substr($path, 0, $slash + 1);
		return $authority . self::removeDotSegments($dir . $href);
	}

	/* ------------------------------------------------------------------
	 * 内部処理
	 * ------------------------------------------------------------------ */

	/**
	 * @return array<string,array{verified:bool,fresh:bool}>
	 */
	private static function loadCache(string $userId): array
	{
		try {
			$stmt = Database::act()->prepare(
				'SELECT url_hash, verified, '
				. '((failed = 0 AND checked_at >= DATE_SUB(NOW(), INTERVAL ' . self::CACHE_TTL . ' SECOND)) '
				. ' OR (failed = 1 AND checked_at >= DATE_SUB(NOW(), INTERVAL ' . self::FAILURE_RETRY . ' SECOND))) AS fresh '
				. 'FROM profile_link_verify WHERE user = ?'
			);
			$stmt->execute([$userId]);
			$rows = $stmt->fetchAll();
		} catch (Throwable $e) {
			error_log('ProfileLinkVerifier::loadCache: ' . $e->getMessage());
			return [];
		}
		$cache = [];
		foreach ($rows as $row) {
			$cache[(string) $row['url_hash']] = [
				'verified' => (int) ($row['verified'] ?? 0) === 1,
				'fresh' => (int) ($row['fresh'] ?? 0) === 1,
			];
		}
		return $cache;
	}

	private static function saveResult(string $userId, string $hash, string $url, bool $verified, bool $failed): void
	{
		try {
			$stmt = Database::act()->prepare(
				'INSERT INTO profile_link_verify (user, url_hash, url, verified, failed, checked_at) '
				. 'VALUES (?, ?, ?, ?, ?, NOW()) '
				. 'ON DUPLICATE KEY UPDATE url = VALUES(url), verified = VALUES(verified), failed = VALUES(failed), checked_at = NOW()'
			);
			$stmt->execute([
				$userId,
				$hash,
				mb_substr($url, 0, 2048),
				$verified ? 1 : 0,
				$failed ? 1 : 0,
			]);
		} catch (Throwable $e) {
			error_log('ProfileLinkVerifier::saveResult: ' . $e->getMessage());
		}
	}

	/**
	 * 現在のリンクに無い検証結果を削除する。
	 *
	 * @param list<string> $hashes
	 */
	private static function deleteStale(string $userId, array $hashes): void
	{
		try {
			$pdo = Database::act();
			if ($hashes === []) {
				$stmt = $pdo->prepare('DELETE FROM profile_link_verify WHERE user = ?');
				$stmt->execute([$userId]);
				return;
			}
			$placeholders = implode(',', array_fill(0, count($hashes), '?'));
			$stmt = $pdo->prepare('DELETE FROM profile_link_verify WHERE user = ? AND url_hash NOT IN (' . $placeholders . ')');
			$stmt->execute(array_merge([$userId], $hashes));
		} catch (Throwable $e) {
			error_log('ProfileLinkVerifier::deleteStale: ' . $e->getMessage());
		}
	}

	/**
	 * URL を取得する（リダイレクトは追わない）。
	 *
	 * @return array{status:int,headers:array<string,string>,body:string}|null
	 */
	private static function fetch(string $url, float $timeout, bool $allowPrivate = false): ?array
	{
		if (!function_exists('curl_init')) {
			return null;
		}
		$parts = parse_url($url);
		if (!is_array($parts)) {
			return null;
		}
		$scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
		$host = strtolower((string) ($parts['host'] ?? ''));
		$bareHost = trim($host, '[]');
		$port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
		$ips = self::resolveHost($bareHost);
		if ($ips === []) {
			return null;
		}
		// 取得直前に再解決した IP も検証する。isSafeUrl() の判定後に DNS 応答を
		// 差し替えられる（DNS リバインディング）と内部 IP へ接続できてしまうため、
		// 1件でも内部・予約 IP が混ざった場合は取得しない。
		$address = null;
		foreach ($ips as $ip) {
			if (!self::isPublicIp($ip, $allowPrivate)) {
				return null;
			}
			$address = $address ?? $ip;
		}
		if ($address === null) {
			return null;
		}
		$pinned = str_contains($address, ':') ? '[' . $address . ']' : $address;

		$headers = [];
		$body = '';
		$tooLarge = false;
		$timeoutMs = (int) max(500, min(4000, $timeout * 1000));
		$connectMs = (int) max(300, min(1500, $timeout * 1000));
		$ch = curl_init($url);
		if ($ch === false) {
			return null;
		}
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS => 0,
			CURLOPT_CONNECTTIMEOUT_MS => $connectMs,
			CURLOPT_TIMEOUT_MS => $timeoutMs,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_USERAGENT => self::USER_AGENT,
			CURLOPT_HTTPHEADER => [
				'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.1',
				'Accept-Language: ja,en;q=0.8',
			],
			CURLOPT_ENCODING => '',
			CURLOPT_RESOLVE => [$bareHost . ':' . $port . ':' . $pinned],
			CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
				$length = strlen($line);
				if (preg_match('~^HTTP/\S+\s+\d{3}~', $line) === 1) {
					// レスポンスが切り替わったらヘッダをリセットする
					$headers = [];
					return $length;
				}
				$pos = strpos($line, ':');
				if ($pos !== false) {
					$name = strtolower(trim(substr($line, 0, $pos)));
					$value = trim(substr($line, $pos + 1));
					if ($name !== '') {
						$headers[$name] = $value;
					}
				}
				return $length;
			},
			CURLOPT_WRITEFUNCTION => static function ($curl, string $data) use (&$body, &$tooLarge): int {
				$length = strlen($data);
				if (strlen($body) + $length > self::MAX_BYTES) {
					$tooLarge = true;
					return 0;
				}
				$body .= $data;
				return $length;
			},
		]);
		curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$error = curl_error($ch);
		@curl_close($ch);
		if ($tooLarge || $status === 0) {
			if ($error !== '') {
				error_log('ProfileLinkVerifier: fetch failed ' . $url . ' - ' . $error);
			}
			return null;
		}
		return ['status' => $status, 'headers' => $headers, 'body' => $body];
	}

	/**
	 * ホスト名を解決して IP の一覧を返す（IPv4 を先頭に）。
	 *
	 * @return list<string>
	 */
	private static function resolveHost(string $host): array
	{
		$host = trim($host, '[]');
		if ($host === '') {
			return [];
		}
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}
		$ips = [];
		$records = @dns_get_record($host, DNS_A | DNS_AAAA);
		if (is_array($records)) {
			foreach ($records as $record) {
				if (!empty($record['ip'])) {
					$ips[] = (string) $record['ip'];
				}
				if (!empty($record['ipv6'])) {
					$ips[] = (string) $record['ipv6'];
				}
			}
		}
		if ($ips === []) {
			$v4 = @gethostbynamel($host);
			if (is_array($v4)) {
				$ips = $v4;
			}
		}
		$ips = array_values(array_unique(array_filter($ips, static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false)));
		usort($ips, static fn (string $a, string $b): int => (str_contains($a, ':') ? 1 : 0) <=> (str_contains($b, ':') ? 1 : 0));
		return $ips;
	}

	private static function isPublicIp(string $ip, bool $allowPrivate): bool
	{
		$ip = trim($ip, '[]');
		if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
			return false;
		}
		if ($allowPrivate) {
			return true; // テスト専用
		}
		if (str_contains($ip, ':')) {
			// IPv4 埋め込み（::ffff:127.0.0.1 等）は IPv4 として判定する
			if (preg_match('~^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$~i', $ip, $m) === 1) {
				return self::isPublicIp($m[1], false);
			}
			if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
				return false;
			}
			$packed = @inet_pton($ip);
			if ($packed === false || strlen($packed) !== 16) {
				return false;
			}
			$b0 = ord($packed[0]);
			$b1 = ord($packed[1]);
			if ($b0 === 0xFF) {
				return false; // multicast
			}
			if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
				return false; // link-local fe80::/10
			}
			if ($b0 === 0xFE && ($b1 & 0xC0) === 0xC0) {
				return false; // site-local fec0::/10
			}
			if ($b0 === 0xFC || $b0 === 0xFD) {
				return false; // ULA fc00::/7
			}
			// IPv4 を埋め込める移行アドレス（NAT64 / 6to4 / Teredo）は、
			// 内部 IPv4 へ到達できる SSRF 経路になり得るため拒否する。
			$embeddedIpv4Prefixes = [
				['64:ff9b::', 12],      // NAT64 well-known prefix
				['64:ff9b:1::', 6],     // NAT64 local-use prefix
				['2002::', 2],          // 6to4
				['2001::', 4],          // Teredo
			];
			foreach ($embeddedIpv4Prefixes as [$prefix, $length]) {
				$packedPrefix = @inet_pton($prefix);
				if (is_string($packedPrefix) && strncmp($packed, $packedPrefix, $length) === 0) {
					return false;
				}
			}
			if ($b0 === 0x00 && $b1 === 0x00 && $packed === str_repeat("\0", 16)) {
				return false; // unspecified ::
			}
			return true;
		}
		$long = ip2long($ip);
		if ($long === false) {
			return false;
		}
		$ranges = [
			['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8],
			['169.254.0.0', 16], ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24],
			['192.168.0.0', 16], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24],
			['224.0.0.0', 4], ['240.0.0.0', 4],
		];
		foreach ($ranges as $range) {
			$net = ip2long($range[0]);
			if ($net === false) {
				continue;
			}
			$bits = $range[1];
			$mask = $bits === 0 ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
			if (($long & $mask) === ($net & $mask)) {
				return false;
			}
		}
		return true;
	}

	private static function removeDotSegments(string $path): string
	{
		if ($path === '' || $path[0] !== '/') {
			$path = '/' . $path;
		}
		$segments = [];
		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				array_pop($segments);
				continue;
			}
			$segments[] = $segment;
		}
		return '/' . implode('/', $segments);
	}
}
