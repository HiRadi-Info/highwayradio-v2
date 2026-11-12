<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\ContributionGraph;
use App\Support\UserPrivacy;
use DateTime;
use Throwable;

/**
 * GET /api/user?id={user_id|UUID}
 * 編集者アバター（.edit-avatar）のクリックで表示するユーザーカード用の情報。
 * V1 src/router/Api/User.php 相当。
 *
 * 公開設定（profile_visibility のビット）に従う。
 *   1 = ポイント非公開 / 2 = ロール非公開 / 14 = 全部非公開（名前も出さない）
 */
final class UserCardController
{
	#[Route('/api/user', name: 'api.user', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$key = trim((string) $request->queryString('id', ''));
		if ($key === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		try {
			$user = UserRepository::findCardByKey($key);
		} catch (Throwable $e) {
			error_log('api/user: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 500);
		}
		if ($user === null) {
			return Response::json(['status' => false, 'code' => 2], 404);
		}

		$internalId = (string) $user['id'];
		$userId = (string) $user['user_id'];
		$visibility = UserPrivacy::visibility($internalId);
		$hidden = ($visibility & 14) === 14;

		[$roleLabel, $roleIcon] = UserRole::of((int) $user['role']);

		$point = null;
		$roleLabelOut = null;
		$roleIconOut = null;
		$contrib = null;
		$profileUrl = null;
		if (!$hidden) {
			$point = ($visibility & 1) !== 0 ? null : (int) $user['point'];
			$roleLabelOut = ($visibility & 2) !== 0 ? null : $roleLabel;
			$roleIconOut = ($visibility & 2) !== 0 ? null : $roleIcon;
			$profileUrl = url('user', ['user_id' => $userId]);

			// 直近3か月（今日を含む91日）の貢献を日別に（集計値のみ）
			$days = (array) (ContributionGraph::forUser($internalId)['days'] ?? []);
			$start = new DateTime('today');
			$start->modify('-90 days');
			$end = new DateTime('today');
			$list = [];
			$total = 0;
			for ($d = clone $start; $d <= $end; $d->modify('+1 day')) {
				$date = $d->format('Y-m-d');
				$count = (int) ($days[$date] ?? 0);
				$total += $count;
				$list[] = ['date' => $date, 'count' => $count];
			}
			$contrib = ['total' => $total, 'days' => $list];
		}

		return Response::json([
			'status' => true,
			'data' => [
				'id' => $internalId,
				'userId' => $userId,
				'name' => $hidden ? null : (string) $user['name'],
				'hidden' => $hidden,
				'img' => url('api.act.img', ['id' => $userId]),
				'point' => $point,
				'roleLabel' => $roleLabelOut,
				'roleIcon' => $roleIconOut,
				'contrib' => $contrib,
				'profileUrl' => $profileUrl,
			],
		]);
	}
}
