<?php
declare(strict_types=1);

namespace App\Support;

use App\Database\Database;
use Throwable;

/**
 * ポイント付与（V1 src/function.php の addPoint / addPointByType 相当）。
 */
final class Points
{
	/** @var array<string,int> */
	public const TYPES = [
		'check_1' => 5,
		'check_2' => 3,
		'survey_1' => 6,
		'survey_2' => 4,
		'data_issue' => 3,
		'reception_report' => 1,
	];

	/**
	 * 種別ごとの1日あたりの付与上限（ポイント稼ぎ対策）。
	 * 予備調査の編集（check_2）を繰り返して稼ぐ、といった濫用を防ぐ。
	 * 通常の利用では到達しない十分に大きな値を置く。
	 *
	 * @var array<string,int>
	 */
	public const DAILY_LIMITS = [
		'check_1' => 30,
		'check_2' => 10,
		'survey_1' => 20,
		'survey_2' => 20,
		'data_issue' => 10,
		'reception_report' => 200,
	];

	/**
	 * ログイン中ユーザーにポイントを付与する。
	 *
	 * @return array{0:bool,1:int|string|null} [成功, 新しい残高 または エラー]
	 */
	public static function add(int $amount, string $type): array
	{
		$userId = Auth::id();
		if ($userId === null) {
			return [false, null];
		}

		$pdo = Database::act();
		try {
			// 1日あたりの付与上限を超えていたら付与しない（不正なポイント稼ぎ対策）
			$dailyLimit = self::DAILY_LIMITS[$type] ?? null;
			if ($dailyLimit !== null) {
				$stmt = $pdo->prepare(
					'SELECT COUNT(*) FROM point WHERE user = ? AND type = ? AND created_at >= ?'
				);
				$stmt->execute([$userId, $type, date('Y-m-d 00:00:00')]);
				if ((int) $stmt->fetchColumn() >= $dailyLimit) {
					return [false, 'daily_limit'];
				}
			}

			$pdo->beginTransaction();

			$stmt = $pdo->prepare('SELECT point, role FROM users WHERE id = ? FOR UPDATE');
			$stmt->execute([$userId]);
			$user = $stmt->fetch();
			if (!is_array($user)) {
				$pdo->rollBack();
				return [false, 'user_not_found'];
			}

			$newPoint = (int) $user['point'] + $amount;

			$stmt = $pdo->prepare('UPDATE users SET point = ? WHERE id = ?');
			$stmt->execute([$newPoint, $userId]);

			if ($newPoint >= 50 && (int) $user['role'] < 1) {
				$stmt = $pdo->prepare('UPDATE users SET role = 1 WHERE id = ?');
				$stmt->execute([$userId]);
			}

			$stmt = $pdo->prepare(
				'INSERT INTO point (id, user, type, amount, point, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
			);
			$stmt->execute([Uuid::v7(), $userId, $type, $amount, $newPoint]);

			$pdo->commit();
			return [true, $newPoint];
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			error_log('Points::add error: ' . $e->getMessage());
			return [false, 'db_error'];
		}
	}

	/**
	 * 種別からポイントを付与する。
	 *
	 * @return array{0:bool,1:int|string|null}
	 */
	public static function addByType(string $type): array
	{
		$amount = self::TYPES[$type] ?? null;
		if ($amount === null) {
			return [false, 'unknown_type: ' . $type];
		}
		return self::add($amount, $type);
	}
}
