<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\CheckHistory;
use App\Support\Input;
use App\Support\UserActivityPresenter;
use App\Support\UserPrivacy;

/**
 * GET /api/user/activity（ユーザープロフィールの「現地調査 / 予備調査」タブ用）。
 *
 * クエリ: user_id（外部ID・必須）, type=survey|check（既定 survey）, sort, order。
 * html は components/user-activity-list の partial 結果（信頼済み HTML）を返し、
 * クライアントはそのまま innerHTML へ挿入する。
 */
final class UserActivityController
{
	#[Route('/api/user/activity', name: 'api.user.activity', methods: ['GET'])]
	public function show(Request $request): Response
	{
		$userId = Input::str($request->query('user_id', null));
		if ($userId === '' || mb_strlen($userId) > 100) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$type = Input::str($request->query('type', 'survey'));
		if ($type === '') {
			$type = 'survey';
		}
		if (!in_array($type, ['survey', 'check'], true)) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$allowedSorts = $type === 'survey' ? UserActivityPresenter::SURVEY_SORTS : UserActivityPresenter::CHECK_SORTS;
		$sort = Input::str($request->query('sort', ''));
		if ($sort === '') {
			$sort = $allowedSorts[0];
		} elseif (!in_array($sort, $allowedSorts, true)) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$order = strtoupper(Input::str($request->query('order', '')));
		if ($order === '') {
			$order = 'DESC';
		} elseif (!in_array($order, ['ASC', 'DESC'], true)) {
			return $this->json(['status' => false, 'code' => 1], 400);
		}

		$row = UserRepository::findProfileByUserId($userId);
		if ($row === null) {
			return $this->json(['status' => false, 'code' => 2], 404);
		}
		$internalId = (string) $row['id'];
		if (in_array((int) $row['status'], [-2, -4, 1], true)) {
			return $this->json(['status' => false, 'code' => 2], 404);
		}
		$visibility = UserPrivacy::visibility($internalId);
		if (($visibility & 14) === 14) {
			return $this->json(['status' => false, 'code' => 3], 403);
		}

		// 追補 §C: 現地調査は bit 4、予備調査は bit 16 で個別に非公開判定する
		$hidden = UserPrivacy::hasFlag(
			$visibility,
			$type === 'survey' ? UserPrivacy::VIS_SURVEY : UserPrivacy::VIS_CHECK,
		);
		$items = [];
		if (!$hidden) {
			$items = $type === 'survey'
				? UserActivityPresenter::surveys($internalId, $sort, $order, 10)
				: CheckHistory::forUser($internalId, $sort, $order, 10);
		}

		return $this->json([
			'status' => true,
			'data' => [
				'html' => UserActivityPresenter::html($type, $items, $hidden),
				'type' => $type,
				'sort' => $sort,
				'order' => $order,
				'count' => count($items),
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
