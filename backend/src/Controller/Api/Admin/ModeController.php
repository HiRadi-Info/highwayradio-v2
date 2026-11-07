<?php
declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;

/**
 * メンテナンス/サイトロック切替 API（V1 src/router/Api/Admin/Mode.php 相当）。
 */
final class ModeController
{
	#[Route('/api/admin/mode', name: 'api.admin.mode', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 3) {
			return Response::json(['status' => false, 'code' => -2], 403);
		}

		$input = Input::jsonArray();
		$mode = Input::str($input['mode'] ?? null);
		$value = (bool) ($input['action'] ?? false);

		try {
			$state = AdminRepository::setMode($mode, $value);
		} catch (\InvalidArgumentException) {
			return Response::json(['status' => false, 'code' => 1], 400);
		} catch (\Throwable $e) {
			$code = ErrCode::of($e->getMessage());
			error_log('Site error: ' . $e->getMessage() . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}

		return Response::json([
			'status' => true,
			'code' => 0,
			'maintenance' => $state['maintenance'],
			'lock' => $state['lock'],
		]);
	}
}
