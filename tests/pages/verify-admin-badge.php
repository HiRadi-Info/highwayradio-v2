<?php
declare(strict_types=1);

/**
 * 管理パネル新着バッジ（App\Support\AdminBadge）の検証。
 *
 * - data/internal/admin/{users,contact,report_user} の最終更新時刻から未閲覧を判定する
 * - markSeen() で data/account/{uuid}/admin/ に空ファイルが作られる
 *
 * 使い方: php tests/pages/verify-admin-badge.php
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Support\AdminBadge;

$fakeUser = '11111111-1111-7111-8111-111111111111';
$adminDir = content_path('account/' . $fakeUser . '/admin');
$failures = [];

function check(string $label, bool $ok, string $detail = ''): void
{
	global $failures;
	if ($ok) {
		echo 'OK   ' . $label . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
		return;
	}
	$failures[] = $label . ($detail !== '' ? ' — ' . $detail : '');
	echo 'FAIL ' . $label . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
}

function removeAdminDir(string $adminDir): void
{
	foreach (glob($adminDir . '/*') ?: [] as $file) {
		@unlink($file);
	}
	if (is_dir($adminDir)) {
		@rmdir($adminDir);
	}
	$userDir = dirname($adminDir);
	if (is_dir($userDir)) {
		@rmdir($userDir);
	}
}

removeAdminDir($adminDir);

$latest = [];
foreach (AdminBadge::SECTIONS as $section) {
	$latest[$section] = AdminBadge::latest($section);
	$marker = content_path('internal/admin/' . $section);
	check('internal marker: ' . $section, is_file($marker), $marker . ' size=' . (is_file($marker) ? filesize($marker) : '-'));
}

$before = AdminBadge::unseen($fakeUser);
foreach (AdminBadge::SECTIONS as $section) {
	check('未閲覧（初回）: ' . $section, $before[$section] === ($latest[$section] > 0), json_encode($before[$section]));
	check('初回に3マーカー生成: ' . $section, is_file($adminDir . '/' . $section));
}

foreach (AdminBadge::SECTIONS as $section) {
	AdminBadge::markSeen($fakeUser, $section);
	$file = $adminDir . '/' . $section;
	check('既読マーカー生成: ' . $section, is_file($file), $file . ' size=' . (is_file($file) ? filesize($file) : '-'));
	check('既読マーカーは空: ' . $section, is_file($file) && filesize($file) === 0);
}

$after = AdminBadge::unseen($fakeUser);
foreach (AdminBadge::SECTIONS as $section) {
	check('既読後は未閲覧なし: ' . $section, $after[$section] === false);
}
check('既読後 hasAny=false', AdminBadge::hasAny($fakeUser) === false);

removeAdminDir($adminDir);
check('テスト用ディレクトリを削除', !is_dir($adminDir));

if ($failures !== []) {
	echo PHP_EOL . 'NG: ' . count($failures) . ' 件' . PHP_EOL;
	foreach ($failures as $failure) {
		echo ' - ' . $failure . PHP_EOL;
	}
	exit(1);
}
echo PHP_EOL . '=== 結果: ALL OK ===' . PHP_EOL;
