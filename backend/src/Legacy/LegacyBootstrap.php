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
		$secrets = (array) Config::get("legacy", []);
		foreach (["CLOUDFLARE_SECRET", "MAIL_APP_PASSWORD", "VALID_KEY", "MYSQL_PASSWORD"] as $name) {
			if (!\defined($name)) {
				\define($name, (string) ($secrets[$name] ?? ""));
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
