<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Repository\NotificationRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;

/**
 * お気に入り API（V1 Router\Api\Act\Favorite 相当）。
 *
 * GET  /api/act/favorite?map_id=…        … 自分の状態 + お気に入り数
 * GET  /api/act/favorite?list=1[&detail=1] … 自分のお気に入り UUID 一覧（detail=1 で局情報付き）
 * POST /api/act/favorite {"map_id","on"} … 追加/解除（追加時は放送局作成者に通知）
 */
final class FavoriteController
{
	use ApiAuth;

	#[Route('/api/act/favorite', name: 'api.act.favorite', methods: ['GET'])]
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

		if ($request->queryString('list') === '1') {
			$ids = AuthRepository::getUserFavorites($userId);
			$data = $ids;
			if ($request->queryString('detail') === '1' && $ids !== []) {
				$data = [];
				foreach (AuthRepository::findFavoriteMaps($ids) as $row) {
					$row['name'] = htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8');
					$row['road_name'] = htmlspecialchars((string) ($row['road_name'] ?? ''), ENT_QUOTES, 'UTF-8');
					$row['road_code'] = htmlspecialchars((string) ($row['road_code'] ?? ''), ENT_QUOTES, 'UTF-8');
					$data[] = $row;
				}
			}
			return Response::json(['status' => true, 'data' => $data]);
		}

		$mapId = Input::str($request->query('map_id'));
		if (!AuthRepository::isValidMapId($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		return Response::json([
			'status' => true,
			'fav' => AuthRepository::isFavorite($userId, $mapId),
			'count' => AuthRepository::getFavoriteCount($mapId),
		]);
	}

	#[Route('/api/act/favorite', name: 'api.act.favorite.update', methods: ['POST'])]
	public function update(Request $request): Response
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
		$mapId = Input::str($input['map_id'] ?? null);
		if (!AuthRepository::isValidMapId($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		$on = !empty($input['on']);
		if ($on && !AuthRepository::isFavorite($userId, $mapId)) {
			// 放送局作成者（予備調査の作成者）に通知
			$creator = AuthRepository::getStationCreator($mapId);
			if ($creator !== null && $creator !== $userId) {
				$summary = AuthRepository::findMapSummary($mapId) ?? ['name' => '', 'road_code' => ''];
				$detailId = $summary['road_code'] !== ''
					? $summary['road_code'] . '-' . rawurlencode($summary['name'])
					: $mapId;
				NotificationRepository::create(
					$creator,
					'favorite',
					'あなたの放送局がお気に入りされました！',
					'「' . $summary['name'] . '局」が誰かにお気に入りに追加されました。',
					'/detail/' . $detailId,
				);
			}
		}

		AuthRepository::setFavorite($userId, $mapId, $on);

		return Response::json([
			'status' => true,
			'fav' => AuthRepository::isFavorite($userId, $mapId),
			'count' => AuthRepository::getFavoriteCount($mapId),
		]);
	}
}
