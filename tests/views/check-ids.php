<?php
declare(strict_types=1);

/**
 * レンダリング結果（tests/views/out/*.html）の簡易チェック。
 * - 重複 id が無いこと
 *
 * 使い方: php tests/views/check-ids.php
 */

$dir = __DIR__ . '/out';
$files = glob($dir . '/*.html');
$ng = 0;
foreach (($files === false ? [] : $files) as $file) {
	$html = (string) file_get_contents($file);
	preg_match_all('/\sid="([^"]+)"/', $html, $matches);
	$counts = array_count_values($matches[1]);
	$duplicates = array_filter($counts, static fn (int $count): bool => $count > 1);
	if ($duplicates !== []) {
		$ng++;
		echo basename($file) . ': 重複id ' . json_encode($duplicates, JSON_UNESCAPED_UNICODE) . PHP_EOL;
	}
}
echo 'FILES=' . count($files === false ? [] : $files) . ' DUPLICATE_ID_NG=' . $ng . PHP_EOL;
