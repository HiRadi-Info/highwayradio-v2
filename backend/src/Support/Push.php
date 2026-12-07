<?php
declare(strict_types=1);

namespace App\Support;

use App\Config;

/**
 * Web Push（RFC8030 / RFC8291 / RFC8292）実装。
 * V1 src/push.php を App\Support へ移植したもの。
 *
 * - VAPID鍵（P-256）の生成・永続化（data/internal/vapid.json）
 * - メッセージの aes128gcm 暗号化（ECDH + HMAC-SHA256 + HKDF + AES-128-GCM）
 * - push エンドポイントへの送信
 * - サブスクリプションの保存（data/internal/push_subs/{userId}.json。DBは使わない）
 */
final class Push
{
	/* ------------------------------------------------------------------
	 * VAPID 鍵（data/internal/vapid.json）
	 * ------------------------------------------------------------------ */

	public static function keysDir(): string
	{
		$dir = content_path('internal');
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		return $dir;
	}

	/**
	 * openssl.cnf のパスを探す（EC鍵生成時に必要）。
	 */
	public static function openSslConfig(): string
	{
		$env = getenv('OPENSSL_CONF');
		if (is_string($env) && $env !== '' && is_file($env)) {
			return $env;
		}
		$candidates = [
			'C:/xampp/php/extras/openssl/openssl.cnf',
			'C:/xampp/php/openssl.cnf',
			'C:/Program Files/OpenSSL-Win64/bin/openssl.cnf',
			'/etc/ssl/openssl.cnf',
			'/usr/local/etc/openssl/openssl.cnf',
			'/etc/openssl.cnf',
		];
		foreach ($candidates as $candidate) {
			if (is_file($candidate)) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * VAPID 鍵ペアを生成・保存して返す（data/internal/vapid.json）。
	 *
	 * @return array{private:string,public:string,public_raw:string}
	 */
	public static function vapidKeys(): array
	{
		$file = self::keysDir() . '/vapid.json';
		if (file_exists($file)) {
			$data = json_decode((string) @file_get_contents($file), true);
			if (is_array($data) && !empty($data['private']) && !empty($data['public']) && !empty($data['public_raw'])) {
				/** @var array{private:string,public:string,public_raw:string} $data */
				return $data;
			}
		}

		$options = [
			'private_key_type' => OPENSSL_KEYTYPE_EC,
			'curve_name' => 'prime256v1',
		];
		$config = self::openSslConfig();
		if ($config !== '') {
			$options['config'] = $config;
		}
		$resource = openssl_pkey_new($options);
		if ($resource === false) {
			throw new \RuntimeException('openssl EC key generation failed');
		}
		$details = openssl_pkey_get_details($resource);
		$ec = $details['ec'] ?? null;
		if (!is_array($ec) || empty($ec['x']) || empty($ec['y']) || empty($ec['d'])) {
			throw new \RuntimeException('EC key details missing');
		}
		$publicRaw = "\x04" . $ec['x'] . $ec['y']; // 65バイト（uncompressed）
		$data = [
			'private' => base64_encode($ec['d']),
			'public' => self::base64UrlEncode($publicRaw),
			'public_raw' => base64_encode($publicRaw),
		];
		@file_put_contents($file, json_encode($data), LOCK_EX);
		return $data;
	}

	/**
	 * VAPID 公開鍵（base64url）を返す。
	 */
	public static function publicKey(): string
	{
		return self::vapidKeys()['public'];
	}

	/* ------------------------------------------------------------------
	 * エンコード・ハッシュ
	 * ------------------------------------------------------------------ */

	public static function base64UrlEncode(string $bin): string
	{
		return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
	}

	public static function base64UrlDecode(string $value): string
	{
		return (string) base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4));
	}

	public static function hmacSha256(string $key, string $data): string
	{
		return hash_hmac('sha256', $data, $key, true);
	}

	/**
	 * HKDF-SHA256 (RFC5869)。
	 */
	public static function hkdf(string $ikm, string $salt, string $info, int $length): string
	{
		$prk = hash_hmac('sha256', $ikm, $salt, true);
		$t = '';
		$out = '';
		for ($i = 1; strlen($out) < $length; $i++) {
			$t = hash_hmac('sha256', $t . $info . chr($i), $prk, true);
			$out .= $t;
		}
		return substr($out, 0, $length);
	}

	/* ------------------------------------------------------------------
	 * DER エンコード（PEM 生成用）
	 * ------------------------------------------------------------------ */

	public static function derLen(int $length): string
	{
		if ($length < 0x80) {
			return chr($length);
		}
		$bytes = '';
		while ($length > 0) {
			$bytes = chr($length & 0xFF) . $bytes;
			$length >>= 8;
		}
		return chr(0x80 | strlen($bytes)) . $bytes;
	}

	public static function derSeq(string $body): string
	{
		return "\x30" . self::derLen(strlen($body)) . $body;
	}

	public static function derOctets(string $body): string
	{
		return "\x04" . self::derLen(strlen($body)) . $body;
	}

	public static function derInt(string $body): string
	{
		return "\x02" . self::derLen(strlen($body)) . $body;
	}

	public static function derBitString(string $body): string
	{
		return "\x03" . self::derLen(strlen($body) + 1) . "\x00" . $body;
	}

	/**
	 * SEC1 (d 32B / pub 65B) から PKCS#8 秘密鍵 PEM を作る。
	 */
	public static function rawPrivateKeyPem(string $d, string $publicRaw): string
	{
		// ECPrivateKey (SEC1 / RFC5915) — openssl が生成する形式と同じ構造にする
		// [0] namedCurve は EXPLICIT: OID の TLV ごと [0] で包む (a0 0a 06 08 ...)
		$paramTag = "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
		$pubBits = self::derBitString($publicRaw); // [1] publicKey (EXPLICIT: BIT STRING の TLV ごと)
		$pubTag = "\xa1" . self::derLen(strlen($pubBits)) . $pubBits;
		$ecPriv = self::derSeq(
			self::derInt("\x01")
			. self::derOctets($d)
			. $paramTag
			. $pubTag
		);
		// PrivateKeyInfo (RFC5208)
		$algId = "\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
		$p8 = self::derSeq(self::derInt("\x00") . $algId . self::derOctets($ecPriv));
		return "-----BEGIN PRIVATE KEY-----\n" . chunk_split(base64_encode($p8), 64, "\n") . "-----END PRIVATE KEY-----\n";
	}

	/**
	 * 公開鍵 raw (65B) から SPKI PEM を作る。
	 */
	public static function rawPublicKeyPem(string $publicRaw): string
	{
		$algId = "\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
		$spki = self::derSeq($algId . self::derBitString($publicRaw));
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
	}

	/* ------------------------------------------------------------------
	 * ECDH
	 * ------------------------------------------------------------------ */

	/**
	 * ECDH: 自分の秘密 raw と相手の公開 raw(65B) から共有秘密を導出する。
	 */
	public static function ecdhShared(string $privateRaw, string $peerPublicRaw): string
	{
		if (strlen($peerPublicRaw) !== 65 || $peerPublicRaw[0] !== "\x04") {
			return '';
		}
		// openssl_pkey_derive が動く環境（主に本番 Linux）ではそちらを使う
		if (function_exists('openssl_pkey_derive')) {
			try {
				$privPem = self::rawPrivateKeyPem($privateRaw, $peerPublicRaw);
				$priv = openssl_pkey_get_private($privPem);
				$pubPem = self::rawPublicKeyPem($peerPublicRaw);
				$pub = openssl_pkey_get_public($pubPem);
				if ($priv !== false && $pub !== false) {
					$shared = openssl_pkey_derive($pub, $priv, 64);
					if ($shared !== false && strlen($shared) === 32) {
						return $shared;
					}
				}
			} catch (\Throwable) {
			}
		}
		if (!function_exists('gmp_init')) {
			return '';
		}
		// --- 純PHP実装（P-256 / gmp） ---
		$p = gmp_init('FFFFFFFF00000001000000000000000000000000FFFFFFFFFFFFFFFFFFFFFFFF', 16);
		$a = gmp_sub($p, 3);
		$b = gmp_init('5AC635D8AA3A93E7B3EBBD55769886BC651D06B0CC53B0F63BCE3C3E27D2604B', 16);
		$n = gmp_init('FFFFFFFF00000000FFFFFFFFFFFFFFFFBCE6FAADA7179E84F3B9CAC2FC632551', 16);
		$px = gmp_import(substr($peerPublicRaw, 1, 32), 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
		$py = gmp_import(substr($peerPublicRaw, 33, 32), 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
		$d = gmp_import($privateRaw, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
		if ($px === false || $py === false || $d === false) {
			return '';
		}
		// 点が曲線上にあるか確認（y^2 = x^3 + ax + b）
		$lhs = gmp_mod(gmp_sub(gmp_mul($py, $py), gmp_add(gmp_add(gmp_mul($px, gmp_mul($px, $px)), gmp_mul($a, $px)), $b)), $p);
		if (gmp_cmp($lhs, 0) !== 0) {
			return '';
		}
		$d = gmp_mod($d, $n);
		if (gmp_cmp($d, 0) === 0) {
			return '';
		}
		// Montgomery ladder（LSB先行: Q=i番目の位置の 2^i・P を持っておく）
		$rx = gmp_init(0);
		$ry = gmp_init(0); // R = 無限遠点
		$qx = $px;
		$qy = $py; // Q = P (2^0)
		for ($i = 0; $i <= 255; $i++) {
			if (gmp_testbit($d, $i)) {
				[$rx, $ry] = self::ecAdd([$rx, $ry], [$qx, $qy], $a, $p);
			}
			$dq = self::ecDouble([$qx, $qy], $a, $p);
			$qx = $dq[0];
			$qy = $dq[1];
		}
		if (gmp_cmp($rx, 0) === 0) {
			return '';
		}
		$shared = gmp_export($rx, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
		return str_pad($shared, 32, "\x00", STR_PAD_LEFT);
	}

	/**
	 * 楕円加算（affine座標）。
	 *
	 * @param array{0:mixed,1:mixed} $p1
	 * @param array{0:mixed,1:mixed} $p2
	 * @return array{0:mixed,1:mixed}
	 */
	public static function ecAdd(array $p1, array $p2, mixed $a, mixed $p): array
	{
		[$x1, $y1] = $p1;
		[$x2, $y2] = $p2;
		if (gmp_cmp($x1, 0) === 0 && gmp_cmp($y1, 0) === 0) {
			return [$x2, $y2];
		}
		if (gmp_cmp($x2, 0) === 0 && gmp_cmp($y2, 0) === 0) {
			return [$x1, $y1];
		}
		if (gmp_cmp($x1, $x2) === 0) {
			if (gmp_cmp(gmp_add($y1, $y2), $p) === 0) {
				return [gmp_init(0), gmp_init(0)];
			}
			return self::ecDouble([$x1, $y1], $a, $p);
		}
		$s = gmp_mod(gmp_mul(gmp_sub($y2, $y1), gmp_invert(gmp_sub($x2, $x1), $p)), $p);
		$x3 = gmp_mod(gmp_sub(gmp_sub(gmp_mul($s, $s), $x1), $x2), $p);
		$y3 = gmp_mod(gmp_sub(gmp_mul($s, gmp_sub($x1, $x3)), $y1), $p);
		return [$x3, $y3];
	}

	/**
	 * 楕円2倍（affine座標）。
	 *
	 * @param array{0:mixed,1:mixed} $point
	 * @return array{0:mixed,1:mixed}
	 */
	public static function ecDouble(array $point, mixed $a, mixed $p): array
	{
		[$x1, $y1] = $point;
		if (gmp_cmp($y1, 0) === 0) {
			return [gmp_init(0), gmp_init(0)];
		}
		$s = gmp_mod(gmp_mul(gmp_add(gmp_mul(3, gmp_mul($x1, $x1)), $a), gmp_invert(gmp_mul(2, $y1), $p)), $p);
		$x3 = gmp_mod(gmp_sub(gmp_mul($s, $s), gmp_mul(2, $x1)), $p);
		$y3 = gmp_mod(gmp_sub(gmp_mul($s, gmp_sub($x1, $x3)), $y1), $p);
		return [$x3, $y3];
	}

	/* ------------------------------------------------------------------
	 * 暗号化・JWT
	 * ------------------------------------------------------------------ */

	/**
	 * WebPush メッセージを aes128gcm で暗号化する（RFC8291）。
	 *
	 * @return array{body:string,public:string}
	 */
	public static function encrypt(string $payload, string $p256dhRaw, string $authSecret): array
	{
		$vapid = self::vapidKeys();
		$serverPubRaw = (string) base64_decode($vapid['public_raw']);
		$serverPrivRaw = (string) base64_decode($vapid['private']);

		$salt = random_bytes(16);
		$ecdh = self::ecdhShared($serverPrivRaw, $p256dhRaw);
		if ($ecdh === '') {
			throw new \RuntimeException('ECDH failed');
		}
		// IKM = HMAC(HMAC(auth_secret, ecdh), "WebPush: info\0" || ua_pub || as_pub)
		$ikm = self::hmacSha256(
			self::hmacSha256($authSecret, $ecdh),
			"WebPush: info\0" . $p256dhRaw . $serverPubRaw
		);
		$cek = self::hkdf($ikm, $salt, "Content-Encoding: aes128gcm\0", 16);
		$nonce = self::hkdf($ikm, $salt, "Content-Encoding: nonce\0", 12);

		// レコード本文: payload + 0x02 + パディング（4096バイトレコードに揃える）
		$record = $payload . "\x02";
		if (strlen($record) > 4080) {
			throw new \RuntimeException('payload too large');
		}
		$tag = '';
		$cipher = openssl_encrypt($record, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
		if ($cipher === false) {
			throw new \RuntimeException('encrypt failed');
		}

		// ヘッダー: salt(16) + rs(4, big-endian 4096) + idlen(1=65) + サーバー公開鍵(65)
		$header = $salt . pack('N', 4096) . "\x41" . $serverPubRaw;

		return [
			'body' => $header . $cipher . $tag,
			'public' => $vapid['public'],
		];
	}

	/**
	 * VAPID JWT (ES256) を作成する。$endpoint を渡すと aud をプッシュサービスの origin にする。
	 */
	public static function vapidJwt(string $publicKey, string $endpoint = ''): string
	{
		$vapid = self::vapidKeys();
		$privateRaw = (string) base64_decode($vapid['private']);
		$publicRaw = (string) base64_decode($vapid['public_raw']);
		$priv = openssl_pkey_get_private(self::rawPrivateKeyPem($privateRaw, $publicRaw));
		if ($priv === false) {
			throw new \RuntimeException('vapid private key load failed');
		}

		// aud: エンドポイントURLの origin（例: https://fcm.googleapis.com）。不明なら既定値
		$aud = 'https://fcm.googleapis.com';
		if ($endpoint !== '') {
			$parts = parse_url($endpoint);
			if (is_array($parts) && !empty($parts['scheme']) && !empty($parts['host'])) {
				$aud = $parts['scheme'] . '://' . $parts['host'];
			}
		}

		$header = self::base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
		$claims = self::base64UrlEncode((string) json_encode([
			'aud' => $aud,
			'exp' => time() + 3600,
			'sub' => 'mailto:admin@highwayradio.cloudfree.jp',
		]));
		$signingInput = $header . '.' . $claims;
		$signature = '';
		if (!openssl_sign($signingInput, $signature, $priv, OPENSSL_ALGO_SHA256)) {
			throw new \RuntimeException('vapid sign failed');
		}
		$raw = self::derToRaw($signature);
		return $signingInput . '.' . self::base64UrlEncode($raw);
	}

	/**
	 * ECDSA DER 署名を raw r||s (64B) に変換する。
	 */
	public static function derToRaw(string $der): string
	{
		if (strlen($der) < 8 || $der[0] !== "\x30") {
			return $der;
		}
		$i = 1;
		$i += (ord($der[1]) & 0x80) ? 1 + (ord($der[1]) & 0x7F) : 1;
		$parts = [];
		while ($i < strlen($der) && count($parts) < 2) {
			if ($der[$i] !== "\x02") {
				$i++;
				continue;
			}
			$blen = ord($der[$i + 1]);
			$b = substr($der, $i + 2, $blen);
			$i += 2 + $blen;
			if (strlen($b) > 32) {
				$b = substr($b, -32);
			}
			$parts[] = str_pad($b, 32, "\x00", STR_PAD_LEFT);
		}
		if (count($parts) < 2) {
			return $der;
		}
		return $parts[0] . $parts[1];
	}

	/* ------------------------------------------------------------------
	 * 送信
	 * ------------------------------------------------------------------ */

	/**
	 * サブスクリプションへプッシュ送信する。
	 *
	 * @return int HTTPステータスコード（0 = 接続失敗・例外。410/404 = エンドポイント無効）
	 */
	public static function send(string $endpoint, string $p256dh, string $auth, string $payload): int
	{
		// 保存済みの旧データや改竄された JSON を経由した SSRF を防ぐため、送信時にも検証する。
		if (!self::isAllowedEndpoint($endpoint)) {
			error_log('Push::send rejected endpoint: ' . substr($endpoint, 0, 60));
			return 0;
		}
		try {
			$enc = self::encrypt($payload, self::base64UrlDecode($p256dh), self::base64UrlDecode($auth));
			$jwt = self::vapidJwt($enc['public'], $endpoint);
			$ch = curl_init();
			curl_setopt_array($ch, [
				CURLOPT_URL => $endpoint,
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $enc['body'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 15,
				CURLOPT_HTTPHEADER => [
					'Content-Type: application/octet-stream',
					'Content-Encoding: aes128gcm',
					'TTL: 86400',
					'Urgency: normal',
					'Authorization: vapid t=' . $jwt . ', k=' . $enc['public'],
				],
			]);
			$response = curl_exec($ch);
			$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			return $response !== false ? $status : 0;
		} catch (\Throwable $e) {
			error_log('Push::send: ' . $e->getMessage());
			return 0;
		}
	}

	/* ------------------------------------------------------------------
	 * サブスクリプション管理（data/internal/push_subs/{userId}.json）
	 * PWA はテーブルを使わない（JSONファイル方式・アカウントごと）
	 * ------------------------------------------------------------------ */

	public static function subDir(): string
	{
		$dir = content_path('internal/push_subs');
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		return $dir;
	}

	/**
	 * 有効なサブスクリプションなら正規化して返す（無効なら null）。
	 *
	 * @param array<string,mixed> $sub
	 * @return array{endpoint:string,p256dh:string,auth:string,created_at:string}|null
	 */
	public static function normalizeSubscription(array $sub): ?array
	{
		$endpoint = trim((string) ($sub['endpoint'] ?? ''));
		$p256dh = trim((string) ($sub['p256dh'] ?? ''));
		$auth = trim((string) ($sub['auth'] ?? ''));
		if (!self::isAllowedEndpoint($endpoint)) {
			return null;
		}
		$pub = self::base64UrlDecode($p256dh);
		$key = self::base64UrlDecode($auth);
		if (strlen($pub) !== 65 || $pub[0] !== "\x04") {
			return null;
		}
		if (strlen($key) !== 16) {
			return null;
		}
		// 正規化（base64url で保存し直す＝改竄・重複の揺れを吸収）
		return [
			'endpoint' => $endpoint,
			'p256dh' => self::base64UrlEncode($pub),
			'auth' => self::base64UrlEncode($key),
			'created_at' => date('Y-m-d H:i:s'),
		];
	}

	/**
	 * 送信・登録してよいエンドポイントか（SSRF 対策）。
	 * HTTPS のみ（開発用 loopback は HTTP 可）で、許可したプッシュ配信サービスのみ。
	 */
	private static function isAllowedEndpoint(string $endpoint): bool
	{
		$endpoint = trim($endpoint);
		if ($endpoint === '' || strlen($endpoint) > 1024) {
			return false;
		}
		// loopback の HTTP 許可は開発環境だけに限定する。本番で許可すると、
		// 任意のログインユーザーが localhost 宛の購読を登録して内部サービスへ
		// POST させられる（SSRF）ため。
		$isLocal = Config::isDevelop()
			&& preg_match('#^http://(127\.0\.0\.1|localhost|192\.168\.1\.73)(:\d+)?/#i', $endpoint) === 1;
		if (preg_match('#^https://#i', $endpoint) !== 1 && !$isLocal) {
			return false;
		}
		return $isLocal || self::isAllowedPushHost($endpoint);
	}

	/**
	 * プッシュ配信サービスのホストか（SSRF 対策の許可リスト）。
	 *
	 * ブラウザが発行する Web Push のエンドポイントは以下のサービスのいずれかになる。
	 * これ以外のホストや IP リテラルは、内部ネットワークへの POST 踏み台になり得るため拒否する。
	 */
	private static function isAllowedPushHost(string $endpoint): bool
	{
		$host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
		if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return false;
		}
		$allowed = [
			'fcm.googleapis.com',            // Chrome / Edge（FCM）
			'android.googleapis.com',        // 旧 FCM
			'push.services.mozilla.com',     // Firefox
			'updates.push.services.mozilla.com',
			'web.push.apple.com',            // Safari
			'push.apple.com',
		];
		if (in_array($host, $allowed, true)) {
			return true;
		}
		// Windows Push Notification Service（wns2-xxx.notify.windows.com 等）
		return str_ends_with($host, '.notify.windows.com');
	}

	/**
	 * @return list<array<string,mixed>>
	 */
	public static function subscriptions(string $userId): array
	{
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $userId) !== 1) {
			return [];
		}
		$file = self::subDir() . '/' . $userId . '.json';
		if (!is_file($file)) {
			return [];
		}
		$data = json_decode((string) @file_get_contents($file), true);
		if (!is_array($data)) {
			return [];
		}
		return array_values(array_filter($data, static fn ($sub): bool => is_array($sub) && !empty($sub['endpoint'])));
	}

	/**
	 * サブスクリプションを追加（endpoint 重複は置き換え・1ユーザー最大20件）。
	 *
	 * @param array<string,mixed> $sub
	 */
	public static function addSubscription(string $userId, array $sub): bool
	{
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $userId) !== 1) {
			return false;
		}
		$normalized = self::normalizeSubscription($sub);
		if ($normalized === null) {
			return false;
		}
		$file = self::subDir() . '/' . $userId . '.json';
		$subs = self::subscriptions($userId);
		$subs = array_values(array_filter($subs, static fn ($item): bool => (string) ($item['endpoint'] ?? '') !== $normalized['endpoint']));
		$subs[] = $normalized;
		$subs = array_slice($subs, -20); // 最新20件のみ保持
		return file_put_contents($file, json_encode($subs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
	}

	/**
	 * サブスクリプションを削除（endpoint 一致）。
	 */
	public static function removeSubscription(string $userId, string $endpoint): bool
	{
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $userId) !== 1) {
			return false;
		}
		$file = self::subDir() . '/' . $userId . '.json';
		$subs = self::subscriptions($userId);
		$new = array_values(array_filter($subs, static fn ($item): bool => (string) ($item['endpoint'] ?? '') !== $endpoint));
		if (count($new) === count($subs)) {
			return true;
		}
		return file_put_contents($file, json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
	}

	/**
	 * 全サブスクライバーへお知らせプッシュを送る（ベストエフォート・失敗はログのみ）。
	 * V1 push.php の pushNoticeToSubscribers() と同名・同シグネチャ。
	 *
	 * @param array<string,mixed> $notice {id,title,type,content}
	 */
	public static function pushNoticeToSubscribers(array $notice): void
	{
		$dir = self::subDir();
		if (!is_dir($dir)) {
			return;
		}
		$payload = (string) json_encode([
			'id' => (string) ($notice['id'] ?? ''),
			'title' => mb_substr((string) ($notice['title'] ?? ''), 0, 80),
			'type' => (string) ($notice['type'] ?? 'info'),
			'body' => mb_substr(trim((string) ($notice['content'] ?? '')), 0, 180),
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$sent = 0;
		foreach (glob($dir . '/*.json') ?: [] as $file) {
			$subs = json_decode((string) @file_get_contents($file), true);
			if (!is_array($subs)) {
				continue;
			}
			$changed = false;
			foreach ($subs as $index => $sub) {
				if (!is_array($sub) || empty($sub['endpoint'])) {
					continue;
				}
				if (!self::isAllowedEndpoint((string) $sub['endpoint'])) {
					// 旧バージョンで保存された不正なエンドポイントは掃除する
					error_log('pushNoticeToSubscribers: drop invalid endpoint=' . substr((string) $sub['endpoint'], 0, 60));
					unset($subs[$index]);
					$changed = true;
					continue;
				}
				$status = self::send((string) $sub['endpoint'], (string) $sub['p256dh'], (string) $sub['auth'], $payload);
				if ($status >= 200 && $status < 300) {
					$sent++;
				} elseif ($status === 410 || $status === 404) {
					// エンドポイント無効（410 Gone 等）→ サブスクリプションを清掃
					error_log('pushNoticeToSubscribers: drop dead endpoint=' . substr((string) $sub['endpoint'], 0, 60) . ' status=' . $status);
					unset($subs[$index]);
					$changed = true;
				} else {
					// 一時エラー（接続失敗・5xx 等）は次回再送に委ねる
					error_log('pushNoticeToSubscribers: failed endpoint=' . substr((string) $sub['endpoint'], 0, 60) . ' status=' . $status);
				}
			}
			if ($changed) {
				@file_put_contents($file, json_encode(array_values($subs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
			}
		}
		error_log('pushNoticeToSubscribers: notice=' . ($notice['id'] ?? '') . ' sent=' . $sent);
	}

	/**
	 * pushNoticeToSubscribers() の別名（呼び出し側の互換用）。
	 *
	 * @param array<string,mixed> $notice
	 */
	public static function noticeToSubscribers(array $notice): void
	{
		self::pushNoticeToSubscribers($notice);
	}
}
