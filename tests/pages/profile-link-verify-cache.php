<?php
declare(strict_types=1);

/**
 * 検証用: profile_link_verify のキャッシュを操作する（表示確認用）。
 *
 * 実行:
 *   php tests/pages/profile-link-verify-cache.php <外部ユーザーID>          # 全リンクを verified=1 にする
 *   php tests/pages/profile-link-verify-cache.php <外部ユーザーID> --clear  # キャッシュを消す
 *
 * 本番環境（APP_ENV=production）では実行しない。
 * 実際の rel="me" 取得判定は tests/pages/verify-profile-link-verifier.php で検証する。
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Config;
use App\Database\Database;
use App\Repository\ProfileLinkRepository;
use App\Support\ProfileLinkVerifier;

if (Config::env() === 'production') {
	fwrite(STDERR, 'APP_ENV=production では実行できません' . PHP_EOL);
	exit(1);
}

$externalId = (string) ($argv[1] ?? '');
if ($externalId === '') {
	fwrite(STDERR, '使い方: php tests/pages/profile-link-verify-cache.php <外部ユーザーID> [--clear]' . PHP_EOL);
	exit(1);
}

$stmt = Database::act()->prepare('SELECT id FROM users WHERE user_id = ? LIMIT 1');
$stmt->execute([$externalId]);
$internalId = (string) ($stmt->fetchColumn() ?: '');
if ($internalId === '') {
	echo json_encode(['status' => false, 'error' => 'user not found'], JSON_UNESCAPED_UNICODE) . PHP_EOL;
	exit(1);
}

ProfileLinkVerifier::ensureTable();
$links = ProfileLinkRepository::forUser($internalId);

if (in_array('--clear', $argv, true) || $links === []) {
	$delete = Database::act()->prepare('DELETE FROM profile_link_verify WHERE user = ?');
	$delete->execute([$internalId]);
	echo json_encode(['status' => true, 'cleared' => true, 'count' => 0], JSON_UNESCAPED_UNICODE) . PHP_EOL;
	exit(0);
}

$upsert = Database::act()->prepare(
	'INSERT INTO profile_link_verify (user, url_hash, url, verified, failed, checked_at) '
	. 'VALUES (?, ?, ?, 1, 0, NOW()) '
	. 'ON DUPLICATE KEY UPDATE url = VALUES(url), verified = 1, failed = 0, checked_at = NOW()'
);
$count = 0;
foreach ($links as $link) {
	$url = (string) ($link['url'] ?? '');
	if ($url === '') {
		continue;
	}
	$upsert->execute([$internalId, ProfileLinkVerifier::urlHash($url), mb_substr($url, 0, 2048)]);
	$count++;
}
echo json_encode(['status' => true, 'cleared' => false, 'count' => $count], JSON_UNESCAPED_UNICODE) . PHP_EOL;
