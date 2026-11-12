<?php
declare(strict_types=1);

/**
 * account 検証用: アプリが使う act DB（V1 と共通。.env の DB_ACT）にテストユーザーを冪等に作成する。
 *
 *   使い方: php tests/account/setup-test-user.php [role] [--delete --force]
 *     role 既定 0。管理ページ検証時は 4 を指定し、終わったら 0 に戻す。
 *     --delete でテストユーザー（ポイント・パスキー含む）を削除する。--force が必須。
 *
 *   注意: test-account でログインしているセッションがある場合、--delete すると
 *         そのセッションはログアウト状態になります（手動でログインして使っている間は削除しない）。
 *
 *   id:       019d0000-0000-7000-8000-000000000001
 *   user_id:  test-account
 *   email:    test@example.com
 *   password: testpass123（bcrypt / PASSWORD_DEFAULT）
 *   status:   0
 *
 *   注意: DB は V1 と共通のため、本番環境（APP_ENV=production）では実行しない。
 */

require dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Config;
use App\Database\Database;

if ((string) Config::get('app.env', 'develop') === 'production') {
	fwrite(STDERR, 'APP_ENV=production では実行できません（共通DBにテストデータを作らないでください）' . PHP_EOL);
	exit(1);
}

$delete = in_array('--delete', $argv, true);
$force = in_array('--force', $argv, true);
if ($delete && !$force) {
	fwrite(STDERR, '--delete は test-account でログイン中のセッションをログアウトさせます。実行するには --force を付けてください。' . PHP_EOL);
	exit(1);
}
$roleArg = null;
foreach (array_slice($argv, 1) as $arg) {
	if ($arg !== '--delete' && $arg !== '--force') {
		$roleArg = $arg;
	}
}
$role = (int) ($roleArg ?? 0);
if (!$delete && ($role < 0 || $role > 4)) {
	fwrite(STDERR, 'role は 0..4 で指定してください' . PHP_EOL);
	exit(1);
}

$id = '019d0000-0000-7000-8000-000000000001';
$userId = 'test-account';
$email = 'test@example.com';
$name = 'テストアカウント';

try {
	$pdo = Database::get('act');
	$pdo->beginTransaction();
	$pdo->prepare('DELETE FROM point WHERE user = ?')->execute([$id]);
	$pdo->prepare('DELETE FROM authn WHERE user = ?')->execute([$id]);
	$pdo->prepare('DELETE FROM users WHERE id = ? OR user_id = ? OR email = ?')->execute([$id, $userId, $email]);

	if ($delete) {
		$pdo->commit();
		echo 'test user removed: user_id=' . $userId . PHP_EOL;
		exit(0);
	}

	$stmt = $pdo->prepare(
		'INSERT INTO users (id, user_id, name, email, password, role, status, point, login_attempts, login_attempts_at, totp_secret)
		 VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, NULL, NULL)'
	);
	$stmt->execute([$id, $userId, $name, $email, password_hash('testpass123', PASSWORD_DEFAULT), $role]);
	$pdo->commit();
	echo 'test user ready: id=' . $id . ' user_id=' . $userId . ' email=' . $email . ' role=' . $role . PHP_EOL;
} catch (Throwable $e) {
	if (isset($pdo) && $pdo->inTransaction()) {
		$pdo->rollBack();
	}
	fwrite(STDERR, 'setup failed: ' . $e->getMessage() . PHP_EOL);
	exit(1);
}
