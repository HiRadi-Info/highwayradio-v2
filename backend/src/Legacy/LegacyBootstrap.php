<?php
declare(strict_types=1);

namespace App\Legacy;

use App\Config;
use App\Data\PrefData;

/**
 * V1 由来コード（function.php / class.php / Router\*）のブートストラップ。
 */
final class LegacyBootstrap
{
	private static bool $loaded = false;

	public static function init(): void
	{
		if (self::$loaded) {
			return;
		}
		self::$loaded = true;

		$root = \HWR_ROOT;
		if (!\defined("HWR_ROOT")) {
			\define("HWR_ROOT", $root);
		}
		if (!\defined("BASE")) {
			\define("BASE", \App\App::basePath());
		}
		if (!\defined("VERSION")) {
			\define("VERSION", (string) Config::get("app.version", ""));
		}
		if (!\defined("IS_DARK")) {
			\define("IS_DARK", (($_COOKIE["isDark"] ?? "") === "true"));
		}
		if (!\defined("IS_HALLOWEEN")) {
			\define("IS_HALLOWEEN", false);
		}
		$legacy = (array) Config::get("legacy", []);
		$isDev = (string) Config::get("app.env", "develop") !== "production";
		if ($isDev && ($legacy["turnstile_sitekey"] ?? "") === "" && ($legacy["turnstile_secret"] ?? "") === "") {
			// 開発環境（未設定）は Cloudflare 公式テストキー: 常に表示・検証成功
			$legacy["turnstile_sitekey"] = "1x00000000000000000000AA";
			$legacy["turnstile_secret"] = "1x0000000000000000000000000000000AA";
		}
		$legacyConstants = [
			"CLOUDFLARE_SECRET" => (string) ($legacy["turnstile_secret"] ?? ""),
			"TURNSTILE_SITEKEY" => (string) ($legacy["turnstile_sitekey"] ?? ""),
			"MAIL_APP_PASSWORD" => (string) ($legacy["mail_app_password"] ?? ""),
			"VALID_KEY" => (string) ($legacy["valid_key"] ?? ""),
			"MYSQL_PASSWORD" => "",
		];
		foreach ($legacyConstants as $name => $value) {
			if (!\defined($name)) {
				\define($name, $value);
			}
		}

		// Router\* は V1 のクラス名のまま Legacy/Router 配下から読み込む。
		\spl_autoload_register(static function (string $class): void {
			if (!\str_starts_with($class, "Router\\")) {
				return;
			}
			$file = HWR_BACKEND . "/src/Legacy/Router/" . \str_replace("\\", "/", \substr($class, 7)) . ".php";
			if (\is_file($file)) {
				require $file;
			}
		});

		require_once __DIR__ . "/functions.php";
		require_once __DIR__ . "/class.php";
		require_once __DIR__ . "/docs.php";
		require_once __DIR__ . "/push.php";

		$prefList = [];
		foreach (PrefData::all() as $code => $name) {
			$prefList[(int) $code] = (string) $name;
		}
		$GLOBALS["prefList"] = $prefList;
	}
}
