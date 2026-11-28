<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Repository\FollowRepository;
use App\Repository\ProfileLinkRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ContributionGraph;
use App\Support\UserActivityPresenter;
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

		$hiddenPoint = ($visibility & UserPrivacy::VIS_POINT) === UserPrivacy::VIS_POINT;
		$hiddenRole = ($visibility & UserPrivacy::VIS_ROLE) === UserPrivacy::VIS_ROLE;
		$hiddenSurveys = ($visibility & UserPrivacy::VIS_SURVEY) === UserPrivacy::VIS_SURVEY;
		// 追補 §C: 予備調査は bit 16、フォロー・フォロワーは bit 32 で個別に非公開判定する
		$hiddenCheck = ($visibility & UserPrivacy::VIS_CHECK) === UserPrivacy::VIS_CHECK;
		$hiddenFollow = ($visibility & UserPrivacy::VIS_FOLLOW) === UserPrivacy::VIS_FOLLOW;
		$state = $status === -1 ? 'warning' : '';

		// フォロー状態・リンク（テーブル未作成でも 0 / [] にフォールバックする）
		$viewerId = Auth::id();
		$isLoggedIn = $viewerId !== null && Auth::check(false);
		$isSelf = $viewerId !== null && $viewerId === $internalId;
		$followCounts = FollowRepository::counts($internalId);
		$isFollowing = ($isLoggedIn && !$isSelf) ? FollowRepository::isFollowing((string) $viewerId, $internalId) : false;
		$profileLinks = ProfileLinkRepository::forUser($internalId);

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
			'hidden_check' => $hiddenCheck,
			'hidden_follow' => $hiddenFollow,
			'follows_api_url' => url('api.user.follows'),
			'state' => $state,
			'followers' => $followCounts['followers'],
			'following' => $followCounts['following'],
			'is_self' => $isSelf,
			'is_following' => $isFollowing,
			'can_follow' => $isLoggedIn && !$isSelf,
			'can_report' => $isLoggedIn && !$isSelf,
			'links' => $profileLinks,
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
			'contrib_summary' => [
				'total' => (int) $contrib['total'],
				'survey' => (int) $contrib['survey'],
				'check' => (int) $contrib['check'],
				'comment' => (int) $contrib['comment'],
			],
			'surveys' => $surveys,
			'surveys_hidden' => $hiddenSurveys,
			'checks_hidden' => $hiddenCheck,
			'sort' => $sort,
			'order' => $order,
			'activity_api_url' => url('api.user.activity'),
			'hidden_flags' => [
				'point' => $hiddenPoint,
				'role' => $hiddenRole,
				'surveys' => $hiddenSurveys,
				'checks' => $hiddenCheck,
				'follows' => $hiddenFollow,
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
			'checks_hidden' => false,
			'sort' => $sort,
			'order' => $order,
			'hidden_flags' => [],
		]);
	}

	/**
	 * 最近の現地調査（V1 User.php 相当）。item 形状は API と共通のため Presenter に委譲する。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function buildSurveys(string $userId, string $sort, string $order): array
	{
		return UserActivityPresenter::surveys($userId, $sort, $order, 10);
	}
}
