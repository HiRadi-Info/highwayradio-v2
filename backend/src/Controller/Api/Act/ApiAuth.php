<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Response;
use App\Support\Auth;

/**
 * API 用の認証ガード（V1 Router\Api\Guard::require() 相当）。
 *
 * accountCheck() は TOTP 未認証時に 302 を返すため API では使えない。
 * 未ログイン・TOTP 未認証は常に 401 の JSON（{"status":false,"code":-1}）を返す。
 */
trait ApiAuth
{
	/**
	 * @param bool $totp false のときは TOTP 未認証でも許可する（ログインのみ確認）
	 */
	private static function guard(bool $totp = true): ?Response
	{
		if (!Auth::check(false)) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		if ($totp && Auth::totpPending()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		return null;
	}

	/**
	 * WebAuthn 用 base64url エンコード（V1 base64url_encode 相当）。
	 */
	private static function base64UrlEncode(string $data): string
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	/**
	 * WebAuthn 用 base64url デコード（V1 base64url_decode 相当）。
	 */
	private static function base64UrlDecode(string $data): string
	{
		return (string) base64_decode(strtr($data, '-_', '+/') . str_repeat('=', 3 - (3 + strlen($data)) % 4));
	}
}
