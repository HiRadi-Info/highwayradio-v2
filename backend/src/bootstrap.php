<?php
declare(strict_types=1);

/**
 * V2 アプリケーションのブートストラップ。
 * public/index.php と backend/bin/*.php から require される。
 */

if (!defined('HWR_BACKEND')) {
	define('HWR_BACKEND', dirname(__DIR__));
}
if (!defined('HWR_ROOT')) {
	define('HWR_ROOT', dirname(HWR_BACKEND));
}

// --- autoload -------------------------------------------------------------
$hwrComposerAutoload = HWR_BACKEND . '/vendor/autoload.php';
if (is_file($hwrComposerAutoload)) {
	require $hwrComposerAutoload;
} else {
	spl_autoload_register(static function (string $class): void {
		if (!str_starts_with($class, 'App\\')) {
			return;
		}
		$relative = substr($class, 4);
		$file = HWR_BACKEND . '/src/' . str_replace('\\', '/', $relative) . '.php';
		if (is_file($file)) {
			require $file;
		}
	});
}

require_once HWR_BACKEND . '/src/View/helpers.php';

// --- .env ----------------------------------------------------------------
if (!function_exists('hwr_load_env')) {
	/**
	 * KEY=VALUE 形式の .env を配列にする（# コメント・空行・クォート対応）。
	 *
	 * @return array<string,string>
	 */
	function hwr_load_env(string $file): array
	{
		$result = [];
		if (!is_file($file)) {
			return $result;
		}
		$lines = file($file, FILE_IGNORE_NEW_LINES);
		if ($lines === false) {
			return $result;
		}
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line === '' || str_starts_with($line, '#')) {
				continue;
			}
			$pos = strpos($line, '=');
			if ($pos === false) {
				continue;
			}
			$key = trim(substr($line, 0, $pos));
			$value = trim(substr($line, $pos + 1));
			if (strlen($value) >= 2) {
				$first = $value[0];
				$last = $value[strlen($value) - 1];
				if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
					$value = substr($value, 1, -1);
				}
			}
			if ($key !== '') {
				$result[$key] = $value;
			}
		}
		return $result;
	}
}

$hwrConfig = require HWR_BACKEND . '/config.php';
\App\Config::load(is_array($hwrConfig) ? $hwrConfig : []);

$hwrEnv = hwr_load_env(HWR_ROOT . '/.env');

/**
 * .env と OS 環境変数を Config のドット記法キーへ反映する。
 * 値のキャストはキーごとに決める。
 */
$hwrEnvMap = [
	'APP_ENV' => 'app.env',
	'APP_DEBUG' => 'app.debug',
	'APP_VERSION' => 'app.version',
	'DB_HOST' => 'database.host',
	'DB_PORT' => 'database.port',
	'DB_USER' => 'database.user',
	'DB_PASSWORD' => 'database.password',
	'DB_MAP' => 'database.names.map',
	'DB_DETAIL' => 'database.names.detail',
	'DB_NOTICE' => 'database.names.notice',
	'DB_ACT' => 'database.names.act',
	'DB_COMMENT' => 'database.names.comment',
	'DATA_DIR' => 'paths.data_dir',
	'IMG_CDN' => 'img_cdn',
	'BASE_PATH' => 'base_path',
	'ROUTE_CACHE' => 'paths.route_cache',
	'VIEWS_DIR' => 'paths.views',
	'ASSET_MANIFEST' => 'paths.asset_manifest',
	'TURNSTILE_SITEKEY' => 'legacy.turnstile_sitekey',
	'TURNSTILE_SECRET' => 'legacy.turnstile_secret',
	'CLOUDFLARE_SECRET' => 'legacy.turnstile_secret',
	'MAIL_APP_PASSWORD' => 'legacy.mail_app_password',
	'VALID_KEY' => 'legacy.valid_key',
];

foreach ($hwrEnvMap as $hwrEnvKey => $hwrConfigKey) {
	if (array_key_exists($hwrEnvKey, $hwrEnv)) {
		$hwrEnvValue = $hwrEnv[$hwrEnvKey];
	} else {
		$hwrEnvValue = getenv($hwrEnvKey);
		if ($hwrEnvValue === false) {
			continue;
		}
	}

	$hwrEnvValue = (string) $hwrEnvValue;
	if ($hwrEnvKey === 'APP_DEBUG') {
		$hwrEnvValue = filter_var($hwrEnvValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
	} elseif ($hwrEnvKey === 'DB_PORT') {
		$hwrEnvValue = (int) $hwrEnvValue;
	}

	\App\Config::set($hwrConfigKey, $hwrEnvValue);
}

// --- runtime settings -----------------------------------------------------
date_default_timezone_set((string) \App\Config::get('app.timezone', 'Asia/Tokyo'));

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$hwrLogDir = (string) \App\Config::get('paths.log_dir', HWR_ROOT . '/storage/logs');
if (!is_dir($hwrLogDir) && !@mkdir($hwrLogDir, 0775, true) && !is_dir($hwrLogDir)) {
	// ログディレクトリが作れない場合は PHP の既定ログへ
} else {
	ini_set('error_log', $hwrLogDir . '/php-' . date('Y-m-d') . '.log');
}

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
	if ((error_reporting() & $severity) === 0) {
		return false;
	}
	error_log('[php:' . $severity . '] ' . $message . ' in ' . $file . ':' . $line);
	return true;
});
