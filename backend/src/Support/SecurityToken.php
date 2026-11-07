<?php
declare(strict_types=1);

namespace App\Support;

/**
 * セキュリティトークン（V1 src/function.php の createSecurityToken / validateSecurityToken / deleteSecurityToken 相当）。
 *
 * ドキュメントルートの外（HWR_ROOT 直下）に空ファイルとして置く V1 と同じ方式。
 * - account_reset / account_recover : パスワード再設定・アカウント復旧（24時間有効）
 * - verify                          : 新規登録のメール認証（1時間有効）
 */
final class SecurityToken
{
	/** トークン形式: hex32 + UUID（V1 と同じ。パストラバーサル対策） */
	private const TOKEN_PATTERN = '/^[0-9a-f]{32}[0-9a-f\-]{36}$/';

	/**
	 * セキュリティトークンを発行する。
	 */
	public static function create(string $id, string $dirName): ?string
	{
		$dir = self::dirPath($dirName);
		if ($dir === null) {
			return null;
		}
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return null;
		}
		$token = bin2hex(random_bytes(16)) . $id;
		return @touch($dir . '/' . $token) ? $token : null;
	}

	/**
	 * トークンを検証してユーザー内部 ID を返す（無効・期限切れは null）。
	 */
	public static function validate(string $token, string $dirName, int $ttl = 86400): ?string
	{
		if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
			return null;
		}
		$dir = self::dirPath($dirName);
		if ($dir === null) {
			return null;
		}
		$file = $dir . '/' . $token;
		if (!is_file($file)) {
			return null;
		}
		if (time() - (int) filemtime($file) > $ttl) {
			@unlink($file);
			return null;
		}
		return substr($token, 32);
	}

	/**
	 * トークンを削除する。
	 */
	public static function delete(string $token, string $dirName): void
	{
		if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
			return;
		}
		$dir = self::dirPath($dirName);
		if ($dir === null) {
			return;
		}
		$file = $dir . '/' . $token;
		if (is_file($file)) {
			@unlink($file);
		}
	}

	/**
	 * メール認証トークンを発行する（Signup が発行し Verify が消費する）。
	 */
	public static function createVerifyToken(string $userId): ?string
	{
		$dir = self::verifyDir();
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return null;
		}
		$token = bin2hex(random_bytes(16)) . $userId;
		return @touch($dir . '/' . $token) ? $token : null;
	}

	/**
	 * メール認証トークンを検証してユーザー内部 ID を返す（1時間有効）。
	 */
	public static function validateVerifyToken(string $token, int $ttl = 3600): ?string
	{
		if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
			return null;
		}
		$file = self::verifyDir() . '/' . $token;
		if (!is_file($file)) {
			return null;
		}
		if (time() - (int) filemtime($file) > $ttl) {
			@unlink($file);
			return null;
		}
		return substr($token, 32);
	}

	/**
	 * メール認証トークンのファイルを削除する。
	 */
	public static function deleteVerifyToken(string $token): void
	{
		if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
			return;
		}
		$file = self::verifyDir() . '/' . $token;
		if (is_file($file)) {
			@unlink($file);
		}
	}

	/**
	 * メール認証トークンのディレクトリ（V1 の /verify と同じ配置）。
	 */
	public static function verifyDir(): string
	{
		return HWR_ROOT . '/verify';
	}

	/**
	 * 保存ディレクトリ名から実パスを作る（ディレクトリ名は英数字・_・- のみ許可）。
	 */
	private static function dirPath(string $dirName): ?string
	{
		if (preg_match('/^[A-Za-z0-9_\-]+$/', $dirName) !== 1) {
			return null;
		}
		return HWR_ROOT . '/' . $dirName;
	}
}
