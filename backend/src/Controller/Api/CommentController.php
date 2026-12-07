<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\Api\Act\ApiAuth;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Repository\CommentRepository;
use App\Repository\NotificationRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\Uuid;
use Throwable;

/**
 * コメント API（V1 src/router/Api/Comment.php の POST / DELETE 相当）。
 * 一覧は詳細ページの SSR が返すため、ここでは投稿・削除のみ扱う。
 */
final class CommentController
{
	use ApiAuth;

	#[Route('/api/comment', name: 'api.comment.create', methods: ['POST'])]
	public function create(Request $request): Response
	{
		// V1 と同じくログイン＋TOTP 認証済みが必須
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$mapId = Input::str($input['map_id'] ?? null);
		$name = Input::str($input['name'] ?? null, 100);
		$content = Input::str($input['content'] ?? null);
		$parentId = Input::str($input['parent'] ?? null);

		if ($mapId === '' || $content === '' || !AuthRepository::isValidMapId($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (mb_strlen($content) > 2500) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if ($parentId !== '' && !Uuid::isValid($parentId)) {
			$parentId = '';
		}

		$parentAuthor = null;
		if ($parentId !== '') {
			$parentAuthor = CommentRepository::parentAuthor($parentId, $mapId);
			if ($parentAuthor === null) {
				return Response::json(['status' => false, 'code' => 3], 400);
			}
		}

		$name = $name !== '' ? $name : '名無し';
		try {
			$id = CommentRepository::create($mapId, $userId, $name, $content, $parentId !== '' ? $parentId : null);
		} catch (Throwable $e) {
			error_log('api/comment: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 500);
		}

		// 返信通知（他のユーザーのコメントに返信した場合）
		if ($parentAuthor !== null && $parentAuthor !== $userId) {
			try {
				$summary = AuthRepository::findMapSummary($mapId) ?? ['name' => '', 'road_code' => ''];
				$detailId = (string) ($summary['road_code'] ?? '') !== ''
					? (string) $summary['road_code'] . '-' . rawurlencode((string) ($summary['name'] ?? ''))
					: $mapId;
				NotificationRepository::create(
					$parentAuthor,
					'comment_reply',
					'あなたのコメントに返信が届きました！',
					'「' . mb_substr($name, 0, 30) . '」さんが返信しました：「' . mb_substr($content, 0, 60) . '」',
					'/detail/' . $detailId,
				);
			} catch (Throwable $e) {
				error_log('api/comment notification: ' . $e->getMessage());
			}
		}

		return Response::json(['status' => true, 'id' => $id]);
	}

	/**
	 * コメント削除（V1 Api/Comment.php の DELETE 相当）。
	 * admin=true は role >= 3 のみ。それ以外は自分のコメントだけ削除できる。
	 */
	#[Route('/api/comment', name: 'api.comment.delete', methods: ['DELETE'])]
	public function delete(Request $request): Response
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
		$id = Input::str($input['id'] ?? null);
		$admin = !empty($input['admin']);

		if ($id === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		if ($admin) {
			$user = Auth::user();
			if ($user === null || (int) ($user['role'] ?? 0) < 3) {
				return Response::json(['status' => false, 'code' => -1], 403);
			}
			try {
				CommentRepository::deleteById($id);
			} catch (Throwable $e) {
				error_log('api/comment delete(admin): ' . $e->getMessage());
				return Response::json(['status' => false, 'code' => 99], 500);
			}
		} else {
			try {
				CommentRepository::deleteOwned($id, $userId);
			} catch (Throwable $e) {
				error_log('api/comment delete: ' . $e->getMessage());
				return Response::json(['status' => false, 'code' => 99], 500);
			}
		}

		return Response::json(['status' => true]);
	}
}
