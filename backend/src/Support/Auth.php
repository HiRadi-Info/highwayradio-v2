<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use App\Database\Database;
use App\Http\Response;
use App\Repository\NotificationRepository;

/**
 * セッション認証まわり（V1 src/function.php の accountCheck / accountInfo / sudo* 相当）。
 *
 * セッションは App::run() が開始済みであること。
 * V1 のグローバル関数（accountInfo() など）は廃止し、新コードはこのクラスを使う。
 */
final class Auth
{
	public const SUDO_TTL = 900;

	/**
	 * ログイン中のユーザー内部 ID（UUID）。
	 */
	public static function id(): ?string
	{
		$id = $_SESSION['act'] ?? null;
		return is_string($id) && $id !== '' ? $id : null;
	}

	/**
	 * ログイン状態にする（パスワード検証後に呼ぶ）。
	 */
	public static function login(string $userId): void
	{
		$_SESSION['act'] = $userId;
	}

	/**
	 * ログアウトする（act と sudo を破棄する）。
	 */
	public static function logout(): void
	{
		unset($_SESSION['act'], $_SESSION['totp_verified']);
		self::sudoClear();
	}

	/**
	 * ログイン中ユーザーの行を返す。V1 accountInfo() と同じ副作用（週次ポイント通知）を持つ。
	 *
	 * 注意: V1 は name を htmlspecialchars していたが、このメソッドは生の値を返す。
	 * 出力時に必ず e() を使うこと。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function user(bool $all = false): ?array
	{
		$userId = self::id();
		if ($userId === null) {
			return null;
		}
		$stmt = Database::act()->prepare(
			'SELECT ' . ($all ? '*' : 'id, user_id, name, point, role, status') . ' FROM users WHERE id = ?'
		);
		$stmt->execute([$userId]);
		$user = $stmt->fetch();
		if (!is_array($user)) {
			return null;
		}
		NotificationRepository::maybeCreateWeeklyPointNotice((string) $user['id']);
		return $user;
	}

	/**
	 * TOTP 未認証（パスワードログイン直後）かどうか。
	 */
	public static function totpPending(): bool
	{
		return (($_SESSION['totp_verified'] ?? null) === false);
	}

	/**
	 * V1 accountCheck() 相当。ログインしていない・停止/BAN 済み・TOTP 未認証なら false。
	 */
	public static function check(bool $totpCheck = true): bool
	{
		$user = self::user();
		if ($user === null || in_array((int) $user['status'], [-2, -4], true)) {
			unset($_SESSION['act']);
			return false;
		}
		if ($totpCheck && self::totpPending()) {
			return false;
		}
		return true;
	}

	/**
	 * ページ用ガード。未ログインならログインへ、TOTP 未認証なら TOTP ページへリダイレクトする。
	 * 問題なければ null を返す（コントローラは null ならそのまま処理を続ける）。
	 *
	 * 戻り先は V1 と同じく `#<元のURI>` のフラグメントで渡す。
	 */
	public static function guard(bool $totpCheck = true): ?Response
	{
		$user = self::user();
		if ($user === null || in_array((int) $user['status'], [-2, -4], true)) {
			unset($_SESSION['act']);
			return Response::redirect(self::loginUrl());
		}
		if ($totpCheck && self::totpPending()) {
			return Response::redirect(self::totpUrl());
		}
		return null;
	}

	public static function loginUrl(): string
	{
		return App::basePath() . '/account/login#' . self::requestUri();
	}

	public static function totpUrl(): string
	{
		return App::basePath() . '/account/totp#' . self::requestUri();
	}

	public static function requestUri(): string
	{
		$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
		return $uri !== '' ? $uri : '/';
	}

	/* ------------------------------------------------------------------
	 * sudo（再認証。V1 src/function.php の sudo* 相当）
	 * ------------------------------------------------------------------ */

	public static function sudoValid(string $scope, int $ttl = self::SUDO_TTL): bool
	{
		if (self::id() === null) {
			return false;
		}
		$at = (int) ($_SESSION['sudo'][$scope] ?? 0);
		return $at > 0 && (time() - $at) < $ttl;
	}

	public static function sudoGrant(string $scope): void
	{
		if (!is_array($_SESSION['sudo'] ?? null)) {
			$_SESSION['sudo'] = [];
		}
		$_SESSION['sudo'][$scope] = time();
		$_SESSION['sudo_attempts'] = 0;
		unset($_SESSION['sudo_locked_until']);
	}

	public static function sudoClear(?string $scope = null): void
	{
		if ($scope === null) {
			unset($_SESSION['sudo']);
		} else {
			unset($_SESSION['sudo'][$scope]);
		}
		unset($_SESSION['sudo_attempts'], $_SESSION['sudo_locked_until']);
	}

	/**
	 * sudo 後に戻すパス（サイト内パスのみ許可）。
	 */
	public static function sudoReturnPath(): string
	{
		$path = (string) ($_SESSION['sudo_return'] ?? '');
		unset($_SESSION['sudo_return']);
		if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
			return App::basePath() . '/account';
		}
		return $path;
	}

	/**
	 * ページ用 sudo ガード。無効なら戻り先を保存して /account/challenge へのリダイレクトを返す。
	 */
	public static function requireSudoPage(string $scope, string $returnTo = ''): ?Response
	{
		if (self::sudoValid($scope)) {
			return null;
		}
		$_SESSION['sudo_return'] = $returnTo !== '' ? $returnTo : self::requestUri();
		return Response::redirect(App::basePath() . '/account/challenge');
	}

	/**
	 * API 用 sudo ガード。無効なら V1 と同じく 403 + code -10 を返す。
	 */
	public static function requireSudoApi(string $scope): ?Response
	{
		if (self::sudoValid($scope)) {
			return null;
		}
		return Response::json([
			'status' => false,
			'code' => -10,
			'challenge' => App::basePath() . '/account/challenge',
		], 403);
	}
}
