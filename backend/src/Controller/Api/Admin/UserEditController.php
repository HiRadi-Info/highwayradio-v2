<?php
declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Repository\NotificationRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * 管理者によるユーザー編集 API（V1 src/router/Api/Admin/User/Edit.php 相当）。
 */
final class UserEditController
{
	#[Route('/api/admin/user/edit', name: 'api.admin.user.edit', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 3) {
			return Response::json(['status' => false, 'code' => -1], 403);
		}

		$input = Input::jsonArray();
		$id = Input::str($input['id'] ?? null);
		$role = (int) ($input['role'] ?? 0);
		$status = (int) ($input['status'] ?? 0);
		$ban = Input::str($input['ban'] ?? null);
		$pointAdj = (int) ($input['point_adj'] ?? 0);
		$adminId = (string) $user['id'];
		$adminRole = (int) $user['role'];

		if ($id === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}
		if ($id === $adminId) {
			return Response::json(['status' => false, 'code' => 2], 403);
		}

		$target = AdminRepository::findUser($id);
		if ($target === null) {
			return Response::json(['status' => false, 'code' => 3]);
		}
		if ((int) ($target['role'] ?? 0) >= $adminRole) {
			return Response::json(['status' => false, 'code' => 4], 403);
		}
		if ($adminRole === 3 && $role === 4) {
			return Response::json(['status' => false, 'code' => 5], 403);
		}
		if ($role >= $adminRole) {
			return Response::json(['status' => false, 'code' => 6], 403);
		}

		if (!in_array($role, [0, 1, 2, 3, 4], true)) {
			return Response::json(['status' => false, 'code' => 7]);
		}
		if (!in_array($status, [-4, -2, -1, 0, 1], true)) {
			return Response::json(['status' => false, 'code' => 8]);
		}
		if (mb_strlen($ban) > 500) {
			return Response::json(['status' => false, 'code' => 9]);
		}

		try {
			$oldRole = AdminRepository::updateUser($id, $role, $status, $ban, $pointAdj);

			// ロール変更通知（変更があった場合のみ・自分自身には送らない）
			if ($oldRole >= 0 && $oldRole !== $role) {
				NotificationRepository::create(
					$id,
					'role_change',
					'ロールが変更されました！',
					'あなたのロールが「' . UserRole::of($role)[0] . '」に変更されました。',
					'/account',
				);
			}

			return Response::json(['status' => true, 'code' => 0]);
		} catch (\Throwable $e) {
			error_log('Admin user edit error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}
}
