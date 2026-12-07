<?php
declare(strict_types=1);

/**
 * 情報板データ層（App\Repository\InfoPanelRepository）の検証。
 *
 * 実データを書き換えないよう、一時ディレクトリを DATA_DIR にして実行する。
 *
 *   使い方: php tests/pages/verify-info-panel.php
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Config;
use App\Repository\InfoPanelRepository;
use App\Support\InfoPanelConflictException;

$failures = [];
$checks = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
	global $failures, $checks;
	$checks++;
	if ($ok) {
		echo 'OK   ' . $label . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
		return;
	}
	$failures[] = $label . ($detail !== '' ? ' — ' . $detail : '');
	echo 'FAIL ' . $label . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
}

function removeTree(string $dir): void
{
	if (!is_dir($dir)) {
		return;
	}
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST,
	);
	foreach ($iterator as $file) {
		if (!$file instanceof SplFileInfo) {
			continue;
		}
		if ($file->isDir()) {
			@rmdir($file->getPathname());
		} else {
			@unlink($file->getPathname());
		}
	}
	@rmdir($dir);
}

$realData = (string) Config::get('paths.data_dir', '');
$temp = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'hwr-info-panel-' . bin2hex(random_bytes(6));
if (!mkdir($temp . '/internal', 0775, true) && !is_dir($temp . '/internal')) {
	fwrite(STDERR, '一時ディレクトリを作成できません: ' . $temp . PHP_EOL);
	exit(1);
}

// 実際の CSV をコピーして初期状態にする（ファイルが無い場合はスキップ）。
for ($index = 1; $index <= InfoPanelRepository::PANEL_COUNT; $index++) {
	$source = $realData . '/internal/info_panel_' . $index . '.csv';
	if (is_file($source)) {
		copy($source, $temp . '/internal/info_panel_' . $index . '.csv');
	}
}

Config::set('paths.data_dir', $temp);

try {
	$defaults = InfoPanelRepository::defaultTitles();
	check('既定見出しが4件', count($defaults) === 4, json_encode($defaults, JSON_UNESCAPED_UNICODE));
	check('保存前は既定見出し', InfoPanelRepository::titles() === $defaults);

	$before = InfoPanelRepository::fingerprints();
	check('fingerprints に4パネル分', count($before['panels']) === 4);

	// 全パネルの現状を入力形式のまま取り出す。
	$panels = [];
	for ($index = 1; $index <= InfoPanelRepository::PANEL_COUNT; $index++) {
		$panels[$index] = InfoPanelRepository::entries($index);
	}

	// 1パネル目を編集（カンマ入り・アイコン・前景・中央寄せ・空行を含む）。
	$panels[1] = [
		[
			'desc1' => '[color=white]テスト, 1[/color]',
			'desc2' => '[color=yellow]確認[/color]',
			'icon' => 'wind',
			'foreground' => '2',
			'center1' => true,
			'center2' => false,
		],
		[
			'desc1' => '',
			'desc2' => '',
			'icon' => '',
			'foreground' => '',
			'center1' => false,
			'center2' => false,
		],
	];

	InfoPanelRepository::save(
		$panels,
		['1' => 'カスタム見出し', '2' => '', '3' => '注意', '4' => 'その他2'],
		$before,
	);

	$titles = InfoPanelRepository::titles();
	check('見出しが保存される', $titles[1] === 'カスタム見出し', $titles[1]);
	check('空の見出しは既定値', $titles[2] === $defaults[2], $titles[2]);
	check('3パネル目の見出し', $titles[3] === '注意', $titles[3]);

	$saved = InfoPanelRepository::entries(1);
	check('空行は保存されない', count($saved) === 1, 'count=' . count($saved));
	check('カンマ入り文字列が往復する', $saved[0]['desc1'] === '[color=white]テスト, 1[/color]', $saved[0]['desc1']);
	check('アイコンが往復する', $saved[0]['icon'] === 'wind', $saved[0]['icon']);
	check('前景画像が往復する', $saved[0]['foreground'] === '2', $saved[0]['foreground']);
	check('中央寄せが往復する', $saved[0]['center1'] === true && $saved[0]['center2'] === false);

	$rawCsv = (string) file_get_contents($temp . '/internal/info_panel_1.csv');
	check('CSV は6列', substr_count(trim($rawCsv), ',') >= 5, str_replace(PHP_EOL, ' / ', $rawCsv));
	check('設定JSONが生成される', is_file($temp . '/internal/info_panel_config.json'));
	$config = json_decode((string) file_get_contents($temp . '/internal/info_panel_config.json'), true);
	check('設定JSONの形式', is_array($config) && ($config['titles']['1'] ?? '') === 'カスタム見出し');

	$after = InfoPanelRepository::fingerprints();
	check('保存でフィンガープリントが変わる', $after['config'] !== $before['config'] && $after['panels'][1] !== $before['panels'][1]);

	// 同じ内容をもう一度保存してもフィンガープリントは変わらない。
	InfoPanelRepository::save(
		$panels,
		['1' => 'カスタム見出し', '2' => '', '3' => '注意', '4' => 'その他2'],
		$after,
	);
	check('無変更保存ではフィンガープリントが変わらない', InfoPanelRepository::fingerprints() === $after);

	// 古いフィンガープリントでの保存は競合。
	$conflict = false;
	try {
		InfoPanelRepository::save($panels, ['1' => '競合'], $before);
	} catch (InfoPanelConflictException) {
		$conflict = true;
	}
	check('古いフィンガープリントは競合エラー', $conflict);

	// 不正なアイコン・前景画像は拒否。
	$invalidIcon = false;
	$bad = $panels;
	$bad[4][0]['icon'] = 'not-exists';
	try {
		InfoPanelRepository::save($bad, [], $after);
	} catch (InvalidArgumentException) {
		$invalidIcon = true;
	}
	check('存在しないアイコンは拒否', $invalidIcon);

	$invalidForeground = false;
	$bad = $panels;
	$bad[4][0]['foreground'] = '9';
	try {
		InfoPanelRepository::save($bad, [], $after);
	} catch (InvalidArgumentException) {
		$invalidForeground = true;
	}
	check('不正な前景画像は拒否', $invalidForeground);
} catch (Throwable $e) {
	$failures[] = '例外: ' . get_class($e) . ': ' . $e->getMessage();
	echo 'FAIL 例外: ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
} finally {
	Config::set('paths.data_dir', $realData);
	removeTree($temp);
}

echo PHP_EOL . '=== ' . ($failures === [] ? 'ALL OK' : 'NG ' . count($failures) . ' 件') . ' / ' . $checks . ' checks ===' . PHP_EOL;
if ($failures !== []) {
	foreach ($failures as $failure) {
		echo ' - ' . $failure . PHP_EOL;
	}
	exit(1);
}
