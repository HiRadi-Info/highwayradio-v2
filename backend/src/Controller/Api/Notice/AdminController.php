<?php
declare(strict_types=1);

namespace App\Controller\Api\Notice;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeAdminRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * お知らせ管理 API（V1 src/router/Api/Notice/Admin.php 相当。role>=2）。
 *
 * ?mode=save（JSON ボディ） / ?mode=remove（フォーム or JSON の id）。
 */
final class AdminController
{
	/** @var list<string> */
	private const ALLOWED_TYPES = ['notice', 'alert', 'issue', 'maintenance', 'info', 'warning', 'error', 'success'];

	/** @var list<string> */
	private const ALLOWED_FOR = ['act', 'normal', 'all'];

	#[Route('/api/notice/admin', name: 'api.notice.admin', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 403);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 2) {
			return Response::json(['status' => false, 'code' => -1], 403);
		}

		return match ($request->queryString('mode')) {
			'save' => $this->save((string) $user['id']),
			'remove' => $this->remove(),
			default => Response::json(['status' => false, 'code' => 99], 400),
		};
	}

	private function save(string $userId): Response
	{
		$input = Input::jsonArray();
		$id = Input::str($input['id'] ?? null);
		$title = Input::str($input['title'] ?? null);
		$type = Input::str($input['type'] ?? null);
		$content = Input::str($input['content'] ?? null);
		$for = Input::str($input['for'] ?? null);

		if (!in_array($for, self::ALLOWED_FOR, true)) {
			$for = 'act';
		}
		if (!in_array($type, self::ALLOWED_TYPES, true)) {
			$type = 'info';
		}
		if ($title === '' || $content === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		try {
			$savedId = NoticeAdminRepository::save($id, $title, $type, $content, $userId, $for);
		} catch (\Throwable $e) {
			error_log('Notice admin save error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}

		// PWA（Web Push）へバックグラウンド通知（V1 pushNoticeToSubscribers 相当・ベストエフォート）
		self::pushToSubscribers([
			'id' => $savedId,
			'title' => $title,
			'type' => $type,
			'content' => $content,
		]);

		return Response::json(['status' => true, 'code' => 0, 'id' => $savedId]);
	}

	/**
	 * Web Push 通知（V1 pushNoticeToSubscribers）。Push 未実装・失敗時も保存結果には影響させない。
	 *
	 * @param array<string,string> $payload
	 */
	private static function pushToSubscribers(array $payload): void
	{
		if (!class_exists(\App\Support\Push::class)) {
			return;
		}
		try {
			\App\Support\Push::noticeToSubscribers($payload);
		} catch (\Throwable $e) {
			error_log('pushNoticeToSubscribers: ' . $e->getMessage());
		}
	}

	private function remove(): Response
	{
		$id = $_POST['id'] ?? null;
		if (!is_string($id)) {
			$input = Input::jsonArray();
			$id = $input['id'] ?? null;
		}
		if (!is_string($id)) {
			return Response::json(['status' => false]);
		}

		try {
			NoticeAdminRepository::remove($id);
		} catch (\Throwable $e) {
			error_log('Notice admin remove error: ' . $e->getMessage());
			return Response::json(['status' => false]);
		}
		return Response::json(['status' => true]);
	}
}
