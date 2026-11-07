<?php
declare(strict_types=1);

/**
 * V1 の src/router 配下のクラスを V2 の Legacy/Router に移植する。
 *
 * 使い方: php tools/legacy/port-router.php [relative/path ...]
 * 例: php tools/legacy/port-router.php Account.php Account Api/Act Api/Mobile.php Api/Reception.php
 */

$root = dirname(__DIR__, 2);
$v1 = 'C:\\Users\\user\\Documents\\highwayradio';
$srcRoot = $v1 . '/src/router';
$destRoot = $root . '/backend/src/Legacy/Router';

$targets = array_slice($argv, 1);
if ($targets === []) {
	$targets = ['Account.php', 'Account', 'Api/Act', 'Api/Mobile.php', 'Api/Reception.php', 'NotFound.php', 'Forbidden.php', 'Unauthorized.php', 'Api404.php', 'LoginRequired.php'];
}

$copyFile = static function (string $relative) use ($srcRoot, $destRoot): array {
	$source = $srcRoot . '/' . $relative;
	if (!is_file($source)) {
		return ['missing', $relative];
	}
	$code = (string) file_get_contents($source);
	// exit を例外化（API/リダイレクト後に V2 へ戻す）
	$code = preg_replace('~(?:\\?exit)(?:\s*\(\s*\))?\s*;~i', 'throw new \\App\\Legacy\\LegacyExit();', $code) ?? $code;
	// __DIR__ 基準のデータパスを V2 の data へ（深さに依存せず置換）
	$code = preg_replace('~(?:\\?dirname)\(__DIR__,?\s*[234]\)\.\"/data~', '\\HWR_ROOT . \"/data', $code) ?? $code;
	$code = str_replace('\\dirname(__DIR__) . \"/data', '\\HWR_ROOT . \"/data', $code);
	$dest = $destRoot . '/' . $relative;
	$dir = dirname($dest);
	if (!is_dir($dir)) {
		mkdir($dir, 0777, true);
	}
	file_put_contents($dest, $code);
	return ['ok', $relative];
};

foreach ($targets as $target) {
	$path = $srcRoot . '/' . $target;
	if (is_dir($path)) {
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'php') {
				continue;
			}
			$relative = str_replace('\\', '/', substr($file->getPathname(), strlen($srcRoot) + 1));
			[$status, $name] = $copyFile($relative);
			echo $status . ': ' . $name . PHP_EOL;
		}
	} else {
		[$status, $name] = $copyFile($target);
		echo $status . ': ' . $name . PHP_EOL;
	}
}
