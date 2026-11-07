<?php
declare(strict_types=1);

namespace Router\Api;

/**
 * V1 由来 API 用の不足 vendor（PHPMailer / OTPHP / WebAuthn / QRコード 等）の読み込み。
 *
 * V1 src/vendor を Api/Vendor に vendoring したものを、
 * port-router でコピーした API クラスから必要時に読み込む。
 */
final class LegacyVendor
{
	private static bool $loaded = false;

	public static function ensure(): void
	{
		if (self::$loaded) {
			return;
		}
		self::$loaded = true;

		$autoload = \HWR_BACKEND . '/src/Legacy/Router/Api/Vendor/autoload.php';
		if (is_file($autoload)) {
			require_once $autoload;
		}
	}

	public static function missing(string $class): bool
	{
		self::ensure();
		return !class_exists($class) && !interface_exists($class);
	}
}
