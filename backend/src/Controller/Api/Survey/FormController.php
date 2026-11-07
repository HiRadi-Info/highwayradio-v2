<?php
declare(strict_types=1);

namespace App\Controller\Api\Survey;

use App\Http\Request;
use App\Http\Response;
use App\Repository\CheckRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\Points;
use Throwable;

/**
 * /api/survey/form（V1 src/router/Api/Survey/Form.php 相当）。
 *
 * POST = 追加 / PUT = 更新 / DELETE = 削除。それ以外は V1 と同じ 400 + code -2。
 */
final class FormController
{
	#[Route('/api/survey/form', name: 'api.survey.form', methods: ['POST', 'PUT', 'DELETE', 'GET', 'PATCH'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return match ($request->method()) {
			'POST' => $this->surveyAdd(),
			'PUT' => $this->surveyEdit(),
			'DELETE' => $this->surveyRemove(),
			default => Response::json(['status' => false, 'code' => -2], 400),
		};
	}

	/**
	 * 現地調査を追加する（V1 surveyAdd 相当）。
	 */
	private function surveyAdd(): Response
	{
		$input = Input::jsonArray();
		$mapId = is_string($input['map_id'] ?? null) ? $input['map_id'] : '';
		$date = $input['date'] ?? '';
		$memo = $input['memo'] ?? '';
		// フロント側は youtube キーで送信する（ytbe は旧キー名）
		$ytbe = $input['youtube'] ?? $input['ytbe'] ?? [];
		$img = $input['img'] ?? [];
		$audio = $input['audio'] ?? [];

		if (empty($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (empty($date)) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		// 日付は Y-m-d のみ許可（データ汚染対策）
		if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || strtotime($date) === false) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		// img / audio / ytbe は配列かつ件数・要素長を制限（防止: 巨大JSON化DoS）
		$invalid = $this->validateMediaArrays(['img' => $img, 'audio' => $audio, 'ytbe' => $ytbe]);
		if ($invalid) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (!is_string($memo) || mb_strlen($memo) > 255) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		if (!CheckRepository::exists($mapId)) {
			return Response::json(['status' => false, 'code' => 4], 404);
		}

		try {
			$userId = (string) Auth::id();
			$isFirstSurvey = SurveyRepository::countForMap($mapId) === 0;
			$uuid = SurveyRepository::insert([
				'map' => $mapId,
				'user' => $userId,
				'img' => $img,
				'audio' => $audio,
				'date' => $date,
				'ytbe' => $ytbe,
				'memo' => $memo,
			]);
			CheckRepository::applySurveyStatus($mapId);
			Points::addByType('survey_1');
			SurveyRepository::updateStatusCount('survey', 1);
			if ($isFirstSurvey) {
				SurveyRepository::updateStatusCount('check', 1);
			}
			return Response::json(['status' => true, 'code' => 0, 'id' => $uuid]);
		} catch (Throwable $e) {
			error_log('Survey add error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}

	/**
	 * 現地調査を更新する（V1 surveyEdit 相当）。
	 */
	private function surveyEdit(): Response
	{
		$input = Input::jsonArray();
		$id = is_string($input['id'] ?? null) ? $input['id'] : '';
		$date = $input['date'] ?? '';
		$memo = $input['memo'] ?? '';
		// フロント側は youtube キーで送信する（ytbe は旧キー名）。未指定なら既存値を保持
		$ytbe = $input['youtube'] ?? $input['ytbe'] ?? null;
		$img = $input['img'] ?? [];
		$audio = $input['audio'] ?? [];

		if (empty($id)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || strtotime($date) === false) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (!is_string($memo) || mb_strlen($memo) > 255) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if ($ytbe !== null && !is_array($ytbe)) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		$invalid = $this->validateMediaArrays(['img' => $img, 'audio' => $audio]);
		if ($invalid) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		try {
			$userId = (string) Auth::id();
			$existing = SurveyRepository::findForEdit($id, $userId);
			if ($existing === null) {
				return Response::json(['status' => false, 'code' => 4], 404);
			}
			$today = date('Y-m-d');
			$lastUpdateDate = date('Y-m-d', strtotime((string) ($existing['updated_at'] ?? '2000-01-01')));
			// 1日1回まで付与（同日中の連続編集でポイントを狙えないようにする）
			$shouldAddPoint = $lastUpdateDate !== $today;
			$ytbeJson = $ytbe === null ? (string) ($existing['ytbe'] ?? '[]') : (string) json_encode($ytbe);
			$withMedia = array_key_exists('img', $input) || array_key_exists('audio', $input);
			SurveyRepository::update($id, $userId, [
				'date' => $date,
				'ytbe' => $ytbeJson,
				'memo' => $memo,
				'img' => $img,
				'audio' => $audio,
			], $withMedia);

			if ($shouldAddPoint) {
				Points::addByType('survey_2');
				return Response::json(['status' => true, 'code' => 0, 'point_added' => true]);
			}
			return Response::json(['status' => true, 'code' => 0, 'point_added' => false]);
		} catch (Throwable $e) {
			error_log('Survey edit error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}

	/**
	 * 現地調査を削除する（V1 surveyRemove 相当）。
	 */
	private function surveyRemove(): Response
	{
		$input = Input::jsonArray();
		$id = is_string($input['id'] ?? null) ? $input['id'] : '';
		if (empty($id)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		try {
			$userId = (string) Auth::id();
			$user = Auth::user();
			$anyUser = $user !== null && (int) $user['role'] >= 3;
			$detail = SurveyRepository::findForRemove($id, $userId, $anyUser);
			if ($detail === null) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			SurveyRepository::delete($id, $userId, $anyUser);
			SurveyRepository::updateStatusCount('survey', -1);
			// この局の現地調査が0件になった場合、check（調査がある局数）も減らす
			if (SurveyRepository::countForMap((string) $detail['map']) === 0) {
				SurveyRepository::updateStatusCount('check', -1);
			}
			return Response::json(['status' => true, 'code' => 0]);
		} catch (Throwable $e) {
			error_log('Survey remove error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}

	/**
	 * img / audio / ytbe の配列チェック（V1 と同じ条件）。
	 *
	 * @param array<string,mixed> $arrays
	 */
	private function validateMediaArrays(array $arrays): bool
	{
		foreach ($arrays as $array) {
			if (!is_array($array)) {
				return true;
			}
			if (count($array) > 50) {
				return true;
			}
			foreach ($array as $element) {
				if (is_array($element) || mb_strlen((string) $element) > 500) {
					return true;
				}
			}
		}
		return false;
	}
}
