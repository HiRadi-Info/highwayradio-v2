<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;
use Throwable;

/**
 * /api/act/basic-auth（V1 Router\Api\Act\BasicAuth 相当）。
 * GET は状態確認のみ、状態変更は POST（CSRF 対策: GET でトップレベル遷移に乗せて変更されないようにする）。
 */
final class BasicAuthController
{
	use ApiAuth;

	#[Route('/api/act/basic-auth', name: 'api.act.basic-auth', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return Response::json([
			'status' => true,
			'basic' => is_file(content_path('account/' . $user['id'] . '/basic_auth')),
		]);
	}

	#[Route('/api/act/basic-auth', name: 'api.act.basic-auth.update', methods: ['POST'])]
	public function update(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$enabledRaw = $request->query('enabled');
		if (!is_string($enabledRaw)) {
			$enabledRaw = $input['enabled'] ?? null;
		}
		$enabled = Input::str($enabledRaw);
		$dir = content_path('account/' . $user['id']);

		try {
			if ($enabled === 'enable') {
				if (trim((string) ($user['totp_secret'] ?? '')) === '') {
					return Response::json(['status' => false, 'code' => 2]);
				}
				if (!is_dir($dir)) {
					mkdir($dir, 0755, true);
				}
				touch($dir . '/basic_auth');
				return Response::json(['status' => true, 'code' => 0]);
			}
			if ($enabled === 'disable') {
				$file = $dir . '/basic_auth';
				if (is_file($file)) {
					unlink($file);
					return Response::json(['status' => true, 'code' => 3]);
				}
				return Response::json(['status' => false, 'code' => 4]);
			}
			return Response::json(['status' => false, 'code' => 1], 400);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}
	}
}
