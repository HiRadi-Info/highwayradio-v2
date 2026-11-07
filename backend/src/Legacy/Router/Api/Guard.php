<?php
declare(strict_types = 1);
namespace Router\Api;

/**
 * API 共通の認証ガード（ログイン + TOTP）
 *
 * パスワードだけでログインした直後（$_SESSION["totp_verified"] === false）はまだ
 * 2要素認証が済んでいないため、ログインユーザー専用の API は使わせない。
 * accountCheck() は TOTP 未認証時に 302（/account/totp へリダイレクト）を返すため
 * API のレスポンスとしては使えない。ここでは常に 401 JSON を返す。
 */
class Guard {
	/** ログイン済み + TOTP 認証済みでなければ 401 JSON を返して終了する */
	public static function require(): void {
		if(!\accountCheck(false) || !self::totpVerified()) {
			self::deny();
		}
	}

	/**
	 * TOTP 未認証（ログイン済みだが二要素認証が済んでいない）なら 401 JSON を返して終了する
	 * ゲストでも使える API 向け。未ログインは従来どおり許可する。
	 */
	public static function requireTotp(): void {
		if(!self::totpVerified()) {
			self::deny();
		}
	}

	/**
	 * TOTP 認証済みか（未ログイン・TOTP 未設定は true 扱い）
	 * 401 にせずゲストと同じ扱いに落としたい箇所で使う。
	 */
	public static function totpVerified(): bool {
		return ($_SESSION["totp_verified"] ?? null) !== false;
	}

	/** 401 JSON を返して終了する */
	private static function deny(): void {
		\http_response_code(401);
		\echoJson(["status" => false,"code" => -1]);
		exit;
	}
}
