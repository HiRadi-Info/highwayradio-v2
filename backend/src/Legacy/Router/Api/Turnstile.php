<?php
declare(strict_types=1);

namespace Router\Api;

/**
 * Cloudflare Turnstile の検証ラッパー。
 *
 * 開発環境（app.env=develop かつ CLOUDFLARE_SECRET 未設定）では外部通信を行わずに
 * 検証をスキップする。本番（secret 設定済み）では V1 の validateTurnstile() をそのまま使う。
 */
final class Turnstile
{
	/**
	 * @return array{0:bool,1:?string} [成功可否, エラー内容]
	 */
	public static function validate(string $token): array
	{
		$secret = \defined('CLOUDFLARE_SECRET') ? trim((string) \CLOUDFLARE_SECRET) : '';
		$isDevelop = (string) \App\Config::get('app.env', '') !== 'production';
		if ($secret === '' && $isDevelop) {
			return [true, null];
		}
		// 開発環境のCloudflare公式テストシークレットはウィジェット表示のみで検証は素通し
		if ($secret === '1x0000000000000000000000000000000AA' && $isDevelop) {
			return [true, null];
		}
		return \validateTurnstile($token);
	}
}
