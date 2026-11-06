<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\EditHistoryRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\EditHistory;
use App\Support\StationPresenter;
use App\Support\UserPrivacy;
use App\View\View;

/**
 * 更新履歴（V1 src/router/History.php 相当）。
 * 編集履歴は V1 data の SQLite（data/detail/{id}/edit.db）を読み取り専用で参照する。
 */
final class HistoryController
{
	#[Route('/history/{id}', name: 'history', methods: ['GET'])]
	public function show(Request $request, string $id): Response
	{
		$station = StationRepository::findByDetailId($id);
		if ($station === null) {
			throw new RouteNotFoundException('放送局が見つかりません: ' . $id);
		}

		$stationId = (string) $station['id'];
		$rows = EditHistoryRepository::forMap($stationId);

		$userIds = [];
		foreach ($rows as $row) {
			$userIds[] = $row['user'];
		}
		$users = UserRepository::findByIds($userIds);

		$entries = [];
		foreach ($rows as $row) {
			$user = $users[$row['user']] ?? null;
			$hidden = $user === null || UserPrivacy::isHidden((string) $user['id']);
			$externalUserId = $user !== null ? (string) ($user['user_id'] ?? '') : '';
			$entries[] = [
				'id' => (string) $row['id'],
				'type' => in_array($row['type'], ['create', 'edit'], true) ? $row['type'] : 'edit',
				'type_label' => EditHistory::typeLabel($row['type']),
				'time' => EditHistory::time($row['created_at']),
				'user_name' => $hidden ? '非公開ユーザー' : (string) ($user['name'] ?? '非公開ユーザー'),
				'user_id' => $externalUserId,
				'user_url' => $externalUserId !== '' ? url('user', ['user_id' => $externalUserId]) : null,
				'user_avatar_url' => $externalUserId !== '' ? url('api.act.img', ['id' => $externalUserId]) : '',
				'changes' => EditHistory::presentChanges($row['changes']),
			];
		}

		return View::render('pages/history', [
			'title' => (string) $station['name'] . '局 更新履歴',
			'detail_url' => url('detail', ['id' => StationPresenter::detailId($station)]),
			'entries' => $entries,
		]);
	}
}
