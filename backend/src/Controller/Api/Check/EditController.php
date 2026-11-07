<?php
declare(strict_types=1);

namespace App\Controller\Api\Check;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\EditRecord;
use App\Support\Input;
use App\Support\LineString;
use App\Support\Points;
use Throwable;

/**
 * POST /api/check/edit（V1 src/router/Api/Check/Edit.php 相当）。
 *
 * 予備調査（放送局）を更新する。変更があった場合のみ check_2 ポイントと編集履歴を記録する。
 */
final class EditController
{
	/** 数値として比較するフィールド（V1 と同じ） */
	private const NUMERIC_FIELDS = [
		'generation', 'generation2', 'generation_2', 'generation2_2', 'pref', 'cable',
		'data_status', 'status', 'started_at', 'closed_at', 'updated_at_map',
	];

	#[Route('/api/check/edit', name: 'api.check.edit', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$id = Input::str($input['id'] ?? null);
		$name = Input::str($input['name'] ?? null);
		$operator = Input::str($input['operator'] ?? null);
		$roadName = Input::str($input['road_name'] ?? null);
		$roadCode = Input::str($input['road_code'] ?? null);
		$pref = is_numeric($input['pref'] ?? null) ? $input['pref'] : '';
		$description = Input::str($input['description'] ?? null);
		$generation = $input['generation'] ?? null;
		$generation2 = $input['generation2'] ?? null;
		$generation_2 = $input['generation_2'] ?? null;
		$generation2_2 = $input['generation2_2'] ?? null;
		$cable = $input['cable'] ?? null;
		$status = $input['status'] ?? 0;
		$moveId = is_string($input['move_id'] ?? null) ? trim($input['move_id']) : null;
		$kp1 = is_string($input['kp1'] ?? null) ? trim($input['kp1']) : null;
		$kp2 = is_string($input['kp2'] ?? null) ? trim($input['kp2']) : null;
		$ic1 = is_string($input['ic1'] ?? null) ? trim($input['ic1']) : null;
		$ic2 = is_string($input['ic2'] ?? null) ? trim($input['ic2']) : null;
		$startedAt = is_string($input['started_at'] ?? null) ? trim($input['started_at']) : null;
		$closedAt = is_string($input['closed_at'] ?? null) ? trim($input['closed_at']) : null;
		$updatedAtMap = is_string($input['updated_at_map'] ?? null) ? trim($input['updated_at_map']) : null;
		$lineUp = is_array($input['line_up'] ?? null) ? $input['line_up'] : [];
		$lineDown = is_array($input['line_down'] ?? null) ? $input['line_down'] : [];

		if (empty($id)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (empty($name) || empty($operator) || empty($roadName) || empty($roadCode) || $pref === '') {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if (mb_strlen($name) > 15 || mb_strlen($roadName) > 15 || strlen($roadCode) > 15) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (mb_strlen($operator) > 30 || mb_strlen($description) > 1000) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		// pref / status の値域チェック（直接API呼び出しでの不正値登録を防ぐ）
		$prefInt = (int) $pref;
		if ($prefInt < 1 || $prefInt > 47) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (!in_array((int) $status, [-2, -1, 0, 1, 2, 3], true)) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		try {
			$userId = (string) Auth::id();
			$old = CheckRepository::findForEdit($id);
			if ($old === null) {
				return Response::json(['status' => false, 'code' => 4], 404);
			}

			$lineUpStr = LineString::build($lineUp);
			$lineDownStr = LineString::build($lineDown);
			$dataStatus = ((string) $lineUpStr !== '' || (string) $lineDownStr !== '') ? 0 : -1;
			$values = [
				'name' => $name,
				'description' => $description,
				'generation' => $generation ? (int) $generation : null,
				'generation2' => $generation2 ? (int) $generation2 : null,
				'generation_2' => $generation_2 ? (int) $generation_2 : null,
				'generation2_2' => $generation2_2 ? (int) $generation2_2 : null,
				'operator' => $operator,
				'road_code' => $roadCode,
				'road_name' => $roadName,
				'pref' => (int) $pref,
				'line_up' => $lineUpStr ?: null,
				'line_down' => $lineDownStr ?: null,
				'kp1' => $kp1 ?: null,
				'kp2' => $kp2 ?: null,
				'ic1' => $ic1 ?: null,
				'ic2' => $ic2 ?: null,
				'cable' => $cable !== null ? (int) $cable : null,
				'move_id' => $moveId ?: null,
				'data_status' => $dataStatus,
				'status' => (int) $status,
				'started_at' => $startedAt !== null ? (int) $startedAt : null,
				'closed_at' => $closedAt !== null ? (int) $closedAt : null,
				'updated_at_map' => $updatedAtMap !== null ? (int) $updatedAtMap : null,
			];

			$changes = [];
			$isChanged = false;
			foreach ($values as $key => $newValue) {
				$oldValue = $old[$key] ?? null;
				if (in_array($key, self::NUMERIC_FIELDS, true)) {
					$oldNorm = $oldValue !== null ? (int) $oldValue : null;
					$newNorm = $newValue !== null ? (int) $newValue : null;
				} else {
					$oldNorm = $oldValue !== null ? (string) $oldValue : null;
					$newNorm = $newValue !== null ? (string) $newValue : null;
				}
				if ($oldNorm !== $newNorm) {
					$isChanged = true;
					if (in_array($key, ['line_up', 'line_down'], true)) {
						// ラインは巨大なため、変更の有無のみ記録
						$changes[] = ['field' => $key, 'old' => null, 'new' => null, 'changed' => true];
					} else {
						$changes[] = ['field' => $key, 'old' => $oldNorm, 'new' => $newNorm];
					}
				}
			}

			CheckRepository::update($id, $values);
			if ($isChanged) {
				Points::addByType('check_2');
				EditRecord::record($id, $userId, 'edit', $changes);
			}

			return Response::json(['status' => true, 'code' => 0, 'changed' => $isChanged]);
		} catch (Throwable $e) {
			error_log('Check edit error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}
}
