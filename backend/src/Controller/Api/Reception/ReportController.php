<?php
declare(strict_types=1);

namespace App\Controller\Api\Reception;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;
use App\Support\Points;
use App\Support\Uuid;
use Throwable;

/**
 * POST /api/reception/report（V1 src/router/Api/Reception/Report.php 相当）。
 *
 * 現在地でその局が「聞こえた/聞こえなかった」を1件報告する。
 * クールダウン(300秒)・1日上限(200件)・ラインからの距離(20km)を V1 と同じく検査する。
 */
final class ReportController
{
	/** 同一ユーザー×同一局のクールダウン（秒） */
	private const COOLDOWN_SECONDS = 300;
	/** 1日あたりの投稿上限（サーキットブレーカー） */
	private const DAILY_LIMIT = 200;
	/** 局のラインから報告地点までの許容距離（m） */
	private const MAX_DISTANCE_M = 20000;

	#[Route('/api/reception/report', name: 'api.reception.report', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		// V1 Router\Api\Guard::require() 相当（未ログイン・TOTP 未認証は 401 JSON）
		if (!Auth::check(false) || Auth::totpPending()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$userId = (string) Auth::id();

		$input = Input::jsonArray();
		$mapId = Input::str($input['map_id'] ?? null);
		$heard = $input['heard'] ?? null;
		$lat = filter_var($input['lat'] ?? null, FILTER_VALIDATE_FLOAT);
		$lng = filter_var($input['lng'] ?? null, FILTER_VALIDATE_FLOAT);
		$accuracy = $input['accuracy'] ?? null;

		if ($mapId === '' || !in_array($heard, [0, 1, true, false], true) || $lat === false || $lng === false) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		$heardInt = ((int) $heard === 1 || $heard === true) ? 1 : 0;

		// 日本国内相当のざっくりした範囲チェック（明らかに不正な座標を弾く）
		$latValue = (float) $lat;
		$lngValue = (float) $lng;
		if ($latValue < 20 || $latValue > 46 || $lngValue < 122 || $lngValue > 154) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		$accuracyValue = ($accuracy !== null && is_numeric($accuracy)) ? min((int) $accuracy, 60000) : null;

		try {
			$mapRow = CheckRepository::distanceRow($mapId, $latValue, $lngValue);
			if ($mapRow === null) {
				return Response::json(['status' => false, 'code' => 3], 404);
			}
			// ライン座標が未登録の局は距離チェックをスキップ（予備調査中の局を想定）
			if ($mapRow['dist'] !== null && (float) $mapRow['dist'] > self::MAX_DISTANCE_M) {
				return Response::json(['status' => false, 'code' => 4], 400);
			}

			// クールダウン: 同一ユーザー×同一局
			$last = SurveyRepository::receptionLastCreatedAt($userId, $mapId);
			if ($last !== null && $last !== '' && (time() - (int) strtotime($last)) < self::COOLDOWN_SECONDS) {
				return Response::json(['status' => false, 'code' => 5], 429);
			}

			// 1日あたりの上限
			if (SurveyRepository::receptionTodayCount($userId) >= self::DAILY_LIMIT) {
				return Response::json(['status' => false, 'code' => 6], 429);
			}

			$uuid = Uuid::v7();
			$userAgent = substr((string) ($request->server('HTTP_USER_AGENT') ?? ''), 0, 255) ?: null;
			SurveyRepository::receptionInsert(
				$uuid,
				$mapId,
				$userId,
				$heardInt,
				$latValue,
				$lngValue,
				$accuracyValue,
				$userAgent,
			);
			[$pointOk] = Points::addByType('reception_report');

			return Response::json([
				'status' => true,
				'code' => 0,
				'id' => $uuid,
				'point_awarded' => (bool) $pointOk,
			]);
		} catch (Throwable $e) {
			$err = $e->getMessage();
			$code = ErrCode::of($err);
			error_log('Site error: ' . $err . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 99, 'err' => $code], 400);
		}
	}
}
