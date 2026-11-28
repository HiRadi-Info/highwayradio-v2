<?php
declare(strict_types=1);

/**
 * 検証用: フォロー通知の件数を DB から確認する（tests/pages/verify-user-page.ps1 から呼ぶ）。
 *
 * 使い方:
 *   php tests/pages/follow-notification-check.php <target_user_id> <follower_user_id> [--clean]
 *     target_user_id   : 通知を受け取るユーザーの外部ID（例: yu-）
 *     follower_user_id : 通知の link に使われるフォローした側の外部ID（例: test-account）
 *     --clean          : 対象の follow 通知（link=/user/<follower_user_id>）を削除してから件数を返す
 *
 * 出力: {"status":true,"count":N}
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Database\Database;

$targetUserId = (string) ($argv[1] ?? '');
$followerUserId = (string) ($argv[2] ?? '');
$clean = in_array('--clean', $argv, true);

$result = ['status' => false, 'count' => 0];
if ($targetUserId !== '' && $followerUserId !== '') {
	try {
		$pdo = Database::act();
		$stmt = $pdo->prepare('SELECT id FROM users WHERE user_id = ? LIMIT 1');
		$stmt->execute([$targetUserId]);
		$targetId = (string) $stmt->fetchColumn();
		if ($targetId !== '') {
			$link = '/user/' . $followerUserId;
			if ($clean) {
				$pdo->prepare("DELETE FROM notifications WHERE user = ? AND type = 'follow' AND link = ?")->execute([$targetId, $link]);
			}
			$countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user = ? AND type = 'follow' AND link = ?");
			$countStmt->execute([$targetId, $link]);
			$result = ['status' => true, 'count' => (int) $countStmt->fetchColumn()];
		}
	} catch (Throwable $e) {
		$result = ['status' => false, 'count' => 0, 'error' => $e->getMessage()];
	}
}
echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
