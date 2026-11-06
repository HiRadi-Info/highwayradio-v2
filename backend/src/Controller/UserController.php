<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\ContributionGraph;
use App\Support\Dates;
use App\Support\StationPresenter;
use App\Support\UserPrivacy;
use App\View\View;

/**
 * ユーザープロフィール（V1 src/router/User.php 相当・公開情報のみ）。
 */
final class UserController
{
	#[Route('/user/{user_id}', name: 'user', methods: ['GET'])]
	public function show(Request $request, string $user_id): Response
	{
		$sort = (string) $request->queryString('sort', 'date');
		if (!in_array($sort, ['date', 'posted'], true)) {
			$sort = 'date';
		}
		$order = strtoupper((string) $request->queryString('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

		$row = UserRepository::findProfileByUserId($user_id);
		if ($row === null) {
			return $this->renderState('not_found', $sort, $order);
		}

		$internalId = (string) $row['id'];
		$visibility = UserPrivacy::visibility($internalId);
		$status = (int) $row['status'];
		$externalId = (string) $row['user_id'];
		$role = UserRole::of((int) $row['role']);

		$isHidden = ($visibility & 14) === 14;
		if ($isHidden) {
			return $this->renderState('hidden', $sort, $order);
		}
		if (in_array($status, [-2, -4, 1], true)) {
			return $this->renderState('unavailable', $sort, $order);
		}

		$hiddenPoint = ($visibility & 1) === 1;
		$hiddenRole = ($visibility & 2) === 2;
		$hiddenSurveys = ($visibility & 4) === 4;
		$state = $status === -1 ? 'warning' : '';

		$user = [
			'id' => $internalId,
			'user_id' => $externalId,
			'name' => (string) $row['name'],
			'avatar_url' => $externalId !== '' ? url('api.act.img', ['id' => $externalId]) : '',
			'icon_url' => $externalId !== '' ? url('api.act.img', ['id' => $externalId]) : '',
			'description_html' => nl2br(e((string) $row['description'] !== '' ? (string) $row['description'] : '（説明なし）'), false),
			'location' => (string) $row['location'],
			'point' => (int) $row['point'],
			'point_text' => $hiddenPoint ? '' : ((int) $row['point'] . ' pt'),
			'role_text' => $hiddenRole ? '' : $role[0],
			'role_label' => $hiddenRole ? '' : $role[0],
			'role_icon' => $role[1],
			'hidden_point' => $hiddenPoint,
			'hidden_role' => $hiddenRole,
			'hidden' => false,
			'hidden_profile' => false,
			'unavailable' => false,
			'warning' => $state === 'warning',
			'status' => $status,
			'visibility' => $visibility,
			'surveys_hidden' => $hiddenSurveys,
			'state' => $state,
		];

		$contrib = ContributionGraph::forUser($internalId);
		$surveys = $hiddenSurveys ? [] : $this->buildSurveys($internalId, $sort, $order);

		return View::render('pages/user', [
			'title' => (string) $row['name'],
			'show_title' => false,
			'state' => $state,
			'user' => $user,
			'contribution_html' => ContributionGraph::html($contrib),
			'contrib_total' => (int) $contrib['total'],
			'surveys' => $surveys,
			'surveys_hidden' => $hiddenSurveys,
			'sort' => $sort,
			'order' => $order,
			'hidden_flags' => [
				'point' => $hiddenPoint,
				'role' => $hiddenRole,
				'surveys' => $hiddenSurveys,
				'profile' => false,
			],
		]);
	}

	/**
	 * 「見つからない / 非公開 / 利用不可」の表示。
	 */
	private function renderState(string $state, string $sort, string $order): Response
	{
		$title = match ($state) {
			'hidden' => 'プロフィール',
			'unavailable' => 'プロフィール',
			default => 'ユーザーが見つかりません',
		};
		return View::render('pages/user', [
			'title' => $title,
			'show_title' => false,
			'state' => $state,
			'user' => null,
			'contribution_html' => '',
			'contrib_total' => 0,
			'surveys' => [],
			'surveys_hidden' => false,
			'sort' => $sort,
			'order' => $order,
			'hidden_flags' => [],
		]);
	}

	/**
	 * 最近の現地調査（V1 User.php 相当）。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function buildSurveys(string $userId, string $sort, string $order): array
	{
		$rows = DetailRepository::surveysForUser($userId, $sort, $order, 10);
		if ($rows === []) {
			return [];
		}

		$mapIds = [];
		foreach ($rows as $row) {
			$mapIds[] = (string) $row['map'];
		}
		$stations = StationRepository::findSummariesByIds($mapIds);

		$surveys = [];
		foreach ($rows as $row) {
			$mapId = (string) $row['map'];
			$station = $stations[$mapId] ?? null;
			$stationName = $station !== null ? (string) $station['name'] : '不明な局';
			$roadCode = $station !== null ? (string) $station['road_code'] : '';
			$roadName = $station !== null ? (string) $station['road_name'] : '高速道路';
			$detailId = $station !== null ? StationPresenter::detailId($station) : $mapId;
			$posted = Dates::fromUuid((string) $row['id']);
			$dateKey = trim((string) ($row['date'] ?? ''));

			$surveys[] = [
				'date' => $dateKey !== '' ? Dates::format($dateKey) : '日付不明',
				'station_name' => $stationName,
				'name' => $stationName,
				'road_code' => $roadCode,
				'road_name' => $roadName,
				'detail_url' => url('detail', ['id' => $detailId]),
				'url' => url('detail', ['id' => $detailId]),
				'memo' => mb_strimwidth((string) ($row['memo'] ?? ''), 0, 100, '…'),
				'posted_date' => $posted !== null ? substr($posted, 0, 10) : '不明',
				'posted_title' => $posted ?? '投稿日時不明',
			];
		}

		return $surveys;
	}
}
