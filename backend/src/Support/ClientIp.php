<?php
declare(strict_types=1);

namespace App\Support;

/**
 * クライアント IP の解決。
 *
 * Cloudflare 経由の場合は CF-Connecting-IP が実際のクライアント IP だが、
 * このヘッダはクライアントが自由に付けられるため、無条件に信用すると
 * ログイン試行制限・新規登録のレート制限・ログイン履歴を偽装できてしまう。
 * そこで「TCP 接続元（REMOTE_ADDR）が Cloudflare の IP レンジである場合」だけ
 * CF-Connecting-IP を採用し、それ以外は REMOTE_ADDR を使う。
 */
final class ClientIp
{
	/**
	 * Cloudflare の公開 IP レンジ（https://www.cloudflare.com/ips/ の IPv4）。
	 *
	 * @var list<string>
	 */
	private const CLOUDFLARE_V4 = [
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
	];

	/**
	 * Cloudflare の公開 IP レンジ（IPv6）。
	 *
	 * @var list<string>
	 */
	private const CLOUDFLARE_V6 = [
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	];

	/**
	 * 現在のクライアント IP を返す（IP が取れなければ 'unknown'）。
	 */
	public static function get(): string
	{
		$remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
		$cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
		if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false && self::isCloudflare($remote)) {
			return $cf;
		}
		return $remote !== '' ? $remote : 'unknown';
	}

	/**
	 * TCP 接続元が Cloudflare か（IPv4 / IPv6 のレンジ照合）。
	 */
	public static function isCloudflare(string $ip): bool
	{
		if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
			return false;
		}
		foreach (self::CLOUDFLARE_V4 as $cidr) {
			if (self::inRange($ip, $cidr)) {
				return true;
			}
		}
		foreach (self::CLOUDFLARE_V6 as $cidr) {
			if (self::inRange($ip, $cidr)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * CIDR に含まれるか。
	 */
	private static function inRange(string $ip, string $cidr): bool
	{
		$parts = explode('/', $cidr, 2);
		if (count($parts) !== 2) {
			return false;
		}
		$network = @inet_pton($parts[0]);
		$address = @inet_pton($ip);
		if ($network === false || $address === false || strlen($network) !== strlen($address)) {
			return false;
		}
		$bits = (int) $parts[1];
		if ($bits < 0 || $bits > strlen($network) * 8) {
			return false;
		}
		$bytes = intdiv($bits, 8);
		$rest = $bits % 8;
		if ($bytes > 0 && strncmp($address, $network, $bytes) !== 0) {
			return false;
		}
		if ($rest === 0) {
			return true;
		}
		$mask = (0xFF << (8 - $rest)) & 0xFF;
		return (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
	}
}
