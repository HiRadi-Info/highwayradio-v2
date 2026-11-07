<?php
declare(strict_types=1);

/**
 * port-router.php でコピーした Legacy API クラスへの V2 向け後処理。
 *
 * - V1 vendor（Api/Vendor）の自動読み込み呼び出しを挿入
 * - data パスを HWR_ROOT/data に補正（port-router の置換漏れ対策）
 * - Turnstile 検証を開発環境スキップ対応ラッパーへ置換
 * - DOCUMENT_ROOT 基準の data パスを補正
 *
 * 使い方: php tests/pages/patch-legacy-api.php [ディレクトリ ...]
 * 既定: backend/src/Legacy/Router/Api/Act backend/src/Legacy/Router/Api/Check backend/src/Legacy/Router/Api/Survey
 */

$root = dirname(__DIR__, 2);
$targets = array_slice($argv, 1);
if ($targets === []) {
	$targets = [
		$root . '/backend/src/Legacy/Router/Api/Act',
		$root . '/backend/src/Legacy/Router/Api/Check',
		$root . '/backend/src/Legacy/Router/Api/Survey',
	];
}

$files = [];
foreach ($targets as $target) {
	if (is_file($target)) {
		$files[] = $target;
		continue;
	}
	if (!is_dir($target)) {
		continue;
	}
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS));
	foreach ($iterator as $file) {
		if ($file->isFile() && $file->getExtension() === 'php') {
			$files[] = $file->getPathname();
		}
	}
}

$changed = 0;
foreach ($files as $file) {
	$code = (string) file_get_contents($file);
	$original = $code;

	// 1) vendor autoload 呼び出し（namespace 宣言直後）
	if (!str_contains($code, 'LegacyVendor::ensure();')) {
		$code = preg_replace(
			'/^(namespace [A-Za-z\\\\]+;)/m',
			"\$1\n\n\\Router\\Api\\LegacyVendor::ensure();",
			$code,
			1,
		) ?? $code;
	}

	// 2) data パス補正（port-router の置換漏れ）
	$code = str_replace('\\dirname(__DIR__,4)."/data', '\\HWR_ROOT . "/data', $code);
	$code = str_replace('\\dirname(__DIR__,3)."/data', '\\HWR_ROOT . "/data', $code);
	$code = str_replace('\\dirname(__DIR__,2)."/data', '\\HWR_ROOT . "/data', $code);
	$code = str_replace('\\dirname(__DIR__)."/data', '\\HWR_ROOT . "/data', $code);
	$code = str_replace('$_SERVER["DOCUMENT_ROOT"]."/data', '\\HWR_ROOT . "/data', $code);

	// 3) Turnstile を開発環境スキップ対応ラッパーへ
	$code = str_replace('\\validateTurnstile(', '\\Router\\Api\\Turnstile::validate(', $code);

	if ($code !== $original) {
		file_put_contents($file, $code);
		$changed++;
		echo 'patched: ' . str_replace($root . '/', '', $file) . PHP_EOL;
	}
}

echo 'files=' . count($files) . ' changed=' . $changed . PHP_EOL;
