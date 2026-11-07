<?php
declare(strict_types=1);

/**
 * account 検証用: highwayradio_act_v2 にテストユーザーを冪等に作成する。
 *
 *   使い方: php tests/account/setup-test-user.php [role]
 *     role 既定 0。管理ページ検証時は 4 を指定し、終わったら 0 に戻す。
 *
 *   id:       019d0000-0000-7000-8000-000000000001
 *   user_id:  test-account
 *   email:    test@example.com
 *   password: testpass123（bcrypt / PASSWORD_DEFAULT）
 *   status:   0
 */

$role = (int) ($argv[1] ?? 0);
if ($role < 0 || $role > 4) {
	fwrite(STDERR, 'role は 0..4 で指定してください' . PHP_EOL);
	exit(1);
}

$id = '019d0000-0000-7000-8000-000000000001';
$userId = 'test-account';
$email = 'test@example.com';
$name = 'テストアカウント';

try {
	$pdo = new PDO(
		'mysql:host=127.0.0.1;port=3306;dbname=highwayradio_act_v2;charset=utf8mb4',
		'root',
		'',
		[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
	);
	$pdo->beginTransaction();
	$pdo->prepare('DELETE FROM users WHERE id = ? OR user_id = ? OR email = ?')->execute([$id, $userId, $email]);
	$pdo->prepare('DELETE FROM point WHERE user = ?')->execute([$id]);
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
