<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\FollowRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\Input;
use App\Support\UserPrivacy;

/**
 * GET /api/user/follows（プロフィールのフォロー・フォロワー一覧モーダル用）。
 *
 * クエリ: user_id（外部ID・必須）, type=followers|following（既定 followers）。
 * 認証不要（プロフィールと同じ公開範囲）。最大100件、新しいフォロー順。
 * 一覧内の全非公開（visibility 14）ユーザーは name / profile_url を null（hidden=true）にし、
 * 退会・BAN 済みユーザーは一覧から除外する。
 */
final class UserFollowsController
{
	#[Route('/api/user/follows', name: 'api.user.follows', methods: ['GET'])]
	public function show(Request $request): Response
	{
		$userId = Input::str($request->query('user_id', null));
		if ($userId === '' || mb_strlen($userId) > 100) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$type = Input::str($request->query('type', ''));
		if ($type === '') {
			$type = 'followers';
		}
		if (!in_array($type, ['followers', 'following'], true)) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$row = UserRepository::findProfileByUserId($userId);
		if ($row === null || in_array((int) $row['status'], [-2, -4, 1], true)) {
			return $this->json(['status' => false, 'code' => 2], 404);
		}

		$internalId = (string) $row['id'];
		$visibility = UserPrivacy::visibility($internalId);
		// 全非公開（visibility 14）はユーザーの存在自体を伏せる（プロフィールページと同じ扱い）
		if (UserPrivacy::isHidden($internalId)) {
			return $this->json(['status' => false, 'code' => 3], 403);
		}
		// 公開設定 bit 32 でフォロー・フォロワーが非公開
		if (UserPrivacy::hasFlag($visibility, UserPrivacy::VIS_FOLLOW)) {
			return $this->json(['status' => false, 'code' => 4], 403);
		}

		$relations = FollowRepository::listRelations($internalId, $type);
		$users = [];
		foreach ($relations['users'] as $relation) {
			$relatedId = (string) $relation['id'];
			$externalId = (string) $relation['user_id'];
			// 一覧内の全非公開（visibility 14）ユーザーは名前・プロフィールリンクを伏せる
			$hidden = UserPrivacy::isHidden($relatedId);
			$users[] = [
				'user_id' => $externalId,
				'name' => $hidden ? null : (string) $relation['name'],
				'avatar_url' => $externalId !== '' ? url('api.act.img', ['id' => $externalId]) : '',
				'profile_url' => $hidden ? null : url('user', ['user_id' => $externalId]),
				'hidden' => $hidden,
			];
		}

		return $this->json([
			'status' => true,
			'data' => [
				'type' => $type,
				'total' => $relations['total'],
				'users' => $users,
			],
		], 200);
	}

	/**
	 * JSON レスポンス（キャッシュ禁止ヘッダ付き）。
	 *
	 * @param array<string,mixed> $data
	 */
	private function json(array $data, int $status): Response
	{
		return Response::json($data, $status)->withHeader('Cache-Control', 'private, no-store');
	}
}
