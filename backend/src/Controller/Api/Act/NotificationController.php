<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NotificationRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * /api/act/notification（V1 Router\Api\Act\Notification 相当）。
 *
 * GET  /api/act/notification             … 一覧（新しい順）+ 未読数
 * PUT  /api/act/notification             … 既読 {"id": "<uuid>"} または {"id":"all"}
 * GET  /api/act/notification/settings    … 通知設定の取得
 * PUT  /api/act/notification/settings    … 通知設定の変更 {"type":"...","on":true|false}
 *
 * 参照・既読・設定変更はログイン＋TOTP 認証が必要（V1 Router\Api\Guard::require 相当）。
 */
final class NotificationController
{
	use ApiAuth;

	#[Route('/api/act/notification', name: 'api.act.notification', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return Response::json([
			'status' => true,
			'unread' => NotificationRepository::unreadCount($userId),
			'data' => NotificationRepository::all($userId, 50),
		]);
	}

	#[Route('/api/act/notification', name: 'api.act.notification.read', methods: ['PUT'])]
	public function read(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$id = Input::str(Input::jsonArray()['id'] ?? null);
		if ($id === 'all') {
			NotificationRepository::markAllRead($userId);
		} else {
			NotificationRepository::markRead($userId, $id);
		}

		return Response::json(['status' => true, 'unread' => NotificationRepository::unreadCount($userId)]);
	}

	#[Route('/api/act/notification/settings', name: 'api.act.notification.settings', methods: ['GET'])]
	public function settings(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return Response::json(['status' => true, 'settings' => NotificationRepository::settings($userId)]);
	}

	#[Route('/api/act/notification/settings', name: 'api.act.notification.settings.update', methods: ['PUT'])]
	public function updateSettings(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$type = Input::str($input['type'] ?? null);
		$on = !empty($input['on']);
		if (!NotificationRepository::setSetting($userId, $type, $on)) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}

		return Response::json(['status' => true, 'settings' => NotificationRepository::settings($userId)]);
	}
}
