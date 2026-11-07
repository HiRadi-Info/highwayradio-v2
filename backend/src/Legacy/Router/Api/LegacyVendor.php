<?php
declare(strict_types=1);

namespace Router\Api;

/**
 * V1 由来 API 用 vendor（PHPMailer / OTPHP / WebAuthn / QRコード 等）の互換シム。
 *
 * フェーズ2で backend/composer.json に統合済み。Composer autoload が
 * bootstrap で読み込まれているため、ここでは何もしない（既存APIの呼び出し互換用）。
 */
final class LegacyVendor
{
	public static function ensure(): void
	{
		// Composer autoload（backend/vendor/autoload.php）で読み込み済み。
	}

	public static function missing(string $class): bool
	{
		return !class_exists($class) && !interface_exists($class);
	}
}
