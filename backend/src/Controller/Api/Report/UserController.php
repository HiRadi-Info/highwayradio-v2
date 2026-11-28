<?php
declare(strict_types=1);

namespace App\Controller\Api\Report;

use App\Http\Request;
use App\Http\Response;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * POST /api/report/user（V1 src/router/Api/Report/User.php の移植。ユーザー報告）。
 *
 * 保存先は data/internal/report_user/YYYYmmdd-HHMMSS_乱数.txt で、
 * 管理画面（AdminRepository::reportFiles()）が読む "Field: value" 形式に合わせる。
 * レート制限は V1 と同じ sys_get_temp_dir のファイル方式（1ユーザー1分5件）。
 */
final class UserController
{
	/** 1分あたりの報告上限（V1 と同じ） */
	private const RATE_LIMIT = 5;

	/** 報告理由の許可値（不正値は other に丸める） */
	private const REASONS = ['spam', 'abuse', 'impersonation', 'illegal', 'other'];

	#[Route('/api/report/user', name: 'api.report.user', methods: ['POST'])]
	public function report(Request $request): Response
	{
		// 報告はログインが必要（TOTP 未認証でも可）
		if (!Auth::check(false)) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$me = Auth::user();
		if ($me === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$meId = (string) $me['id'];

		// スパム対策: ユーザーごとに1分あたり5件まで（V1 と同じく検証前にカウントする）
		$rateFile = sys_get_temp_dir() . '/report_rate_' . md5($meId) . '.json';
		$now = time();
		$rate = is_file($rateFile) ? json_decode((string) @file_get_contents($rateFile), true) : null;
		if (!is_array($rate) || !isset($rate['count'], $rate['reset']) || $now > (int) $rate['reset']) {
			$rate = ['count' => 0, 'reset' => $now + 60];
		}
		if ((int) $rate['count'] >= self::RATE_LIMIT) {
			return Response::json(['status' => false, 'code' => 429], 429);
		}
		$rate['count'] = (int) $rate['count'] + 1;
		@file_put_contents($rateFile, json_encode($rate), LOCK_EX);

		$input = Input::jsonArray();
		$targetUserId = Input::str($input['target'] ?? null);
		$reason = Input::str($input['reason'] ?? null);
		$detail = is_string($input['detail'] ?? null) ? trim((string) $input['detail']) : '';

		if (!in_array($reason, self::REASONS, true)) {
			$reason = 'other';
		}
		if ($targetUserId === '' || $detail === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (mb_strlen($detail) > 1000) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}

		$target = UserRepository::findProfileByUserId($targetUserId);
		if ($target === null) {
			return Response::json(['status' => false, 'code' => 3], 404);
		}
		$targetId = (string) $target['id'];
		if ($targetId === $meId) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}

		$dir = content_path('internal/report_user');
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			error_log('[ReportUser] mkdir failed: ' . $dir);
			return Response::json(['status' => false, 'code' => 99], 500);
		}

		$filename = date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.txt';
		$content = 'Date: ' . date('Y-m-d H:i:s') . "\n"
			. 'Reporter: ' . (string) ($me['user_id'] ?? '') . "\n"
			. 'ReporterID: ' . $meId . "\n"
			. 'Target: ' . (string) $target['user_id'] . "\n"
			. 'TargetID: ' . $targetId . "\n"
			. 'Reason: ' . $reason . "\n"
			. 'Detail: ' . $detail . "\n";
		if (@file_put_contents($dir . '/' . $filename, $content, LOCK_EX) === false) {
			error_log('[ReportUser] write failed: ' . $filename);
			return Response::json(['status' => false, 'code' => 99], 500);
		}

		return Response::json(['status' => true, 'code' => 0]);
	}
}
