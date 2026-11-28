<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\FollowRepository;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\UserPrivacy;

/**
 * POST /api/user/follow（プロフィールのフォロー / フォロー解除）。
 *
 * JSON body: {"target":"<外部 user_id>","action":"follow"|"unfollow"}
 * 認証は Auth::check(false)（TOTP 未認証でも可）。二重フォロー・未フォロー解除は成功扱い。
 * 新規にフォローが成立したときだけ、対象ユーザーへ type=follow の通知を作成する（追補 §D）。
 */
final class UserFollowController
{
	#[Route('/api/user/follow', name: 'api.user.follow', methods: ['POST'])]
	public function follow(Request $request): Response
	{
		if (!Auth::check(false)) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$viewerId = Auth::id();
		if ($viewerId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$targetUserId = Input::str($input['target'] ?? null);
		$action = Input::str($input['action'] ?? null);
		if ($targetUserId === '' || !in_array($action, ['follow', 'unfollow'], true)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		$target = UserRepository::findProfileByUserId($targetUserId);
		if ($target === null || in_array((int) $target['status'], [-2, -4, 1], true)) {
			return Response::json(['status' => false, 'code' => 2], 404);
		}
		$targetId = (string) $target['id'];
		// 全非公開（visibility 14）のユーザーは存在自体を伏せる
		if ((UserPrivacy::visibility($targetId) & 14) === 14) {
			return Response::json(['status' => false, 'code' => 2], 404);
		}

		if ($targetId === $viewerId) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		$following = $action === 'follow';
		$created = false;
		if ($following) {
			$result = FollowRepository::follow($viewerId, $targetId);
			if (!$result['ok']) {
				return Response::json(['status' => false, 'code' => 99], 500);
			}
			$created = $result['created'];
		} elseif (!FollowRepository::unfollow($viewerId, $targetId)) {
			return Response::json(['status' => false, 'code' => 99], 500);
		}

		// 追補 §D: 新規にフォローが成立したときだけ対象ユーザーへ通知する。
		// 通知作成に失敗してもフォローの成功レスポンスは変えない。
		if ($created) {
			$this->notifyFollowed($viewerId, $targetId);
		}

		// 仕様書 §5.2 の "following" は「操作後のフォロー状態（bool）」。
		// フォロワー数は対象ユーザーの現在値、フォロー数はページ再取得で反映されるため返さない
		// （同名キーの重複を避ける。必要になれば following_count 等を追加する）。
		$counts = FollowRepository::counts($targetId);
		return Response::json([
			'status' => true,
			'following' => $following,
			'followers' => $counts['followers'],
		]);
	}

	/**
	 * フォローされた側へ type=follow の通知を作成する（失敗は無視）。
	 *
	 * title: 「{フォローした人の表示名}」さんにフォローされました
	 * body : プロフィールを確認できます。
	 * link : /user/{フォローした人の外部ID}
	 */
	private function notifyFollowed(string $viewerId, string $targetId): void
	{
		$viewers = UserRepository::findByIds([$viewerId]);
		$viewer = $viewers[$viewerId] ?? null;
		if ($viewer === null) {
			return;
		}
		$viewerName = (string) $viewer['name'];
		$viewerExternalId = (string) $viewer['user_id'];
		NotificationRepository::create(
			$targetId,
			'follow',
			'「' . $viewerName . '」さんにフォローされました',
			'プロフィールを確認できます。',
			'/user/' . $viewerExternalId,
		);
	}
}
