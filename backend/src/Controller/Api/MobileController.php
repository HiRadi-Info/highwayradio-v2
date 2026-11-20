<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\MobileRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\GeoLine;
use App\Support\Input;
use App\Support\Mobile;
use App\Support\NoticeHtml;
use App\Support\NoticeState;
use App\Support\Push;
use App\Support\UserPrivacy;
use App\Support\Uuid;
use Throwable;

/**
 * モバイルアプリ（/app/mobile）用 API。
 * V1 src/router/Api/Mobile.php を App\Controller へ移植したもの。
 *
 * - GET  /api/mobile/list            放送局一覧（オフライン用プリダウンロード）
 * - GET  /api/mobile/version         アプリの最新バージョン情報（更新チェック用）
 * - GET  /api/mobile/gps             GPSトラック一覧（投稿履歴用）
 * - POST /api/mobile/gps             GPSトラックのアップロード
 * - POST /api/mobile/gps/delete      GPSトラックの削除
 * - POST /api/mobile/pass            通過実績のアップロード
 * - GET  /api/mobile/passes          通過実績の一覧
 * - GET  /api/mobile/notices         お知らせ一覧
 * - GET  /api/mobile/notice/{id}     お知らせ詳細
 * - POST /api/mobile/notice/read     お知らせを既読にする
 * - GET  /api/mobile/push/key        VAPID公開鍵
 * - POST /api/mobile/push/subscribe  Web Push 購読登録
 * - POST /api/mobile/push/unsubscribe Web Push 購読解除
 *
 * 未ログイン時の 401 code -1・入力エラーの code 値・JSON キーは V1 と完全互換。
 */
final class MobileController
{
	/* ------------------------------------------------------------------
	 * 一覧系
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/list', name: 'api.mobile.list', methods: ['GET'])]
	public function list(Request $request): Response
	{
		return $this->run(function (): Response {
			$rows = MobileRepository::stations();
			$mapIds = [];
			foreach ($rows as $row) {
				$mapIds[] = (string) $row['id'];
			}
			$stats = MobileRepository::stationStats($mapIds);

			$stations = [];
			foreach ($rows as $row) {
				$id = (string) $row['id'];
				$stationStats = $stats[$id] ?? ['cnt' => 0, 'img' => 0, 'first_img' => ''];
				$stations[] = [
					'id' => $id,
					'name' => (string) ($row['name'] ?? ''),
					'description' => (string) ($row['description'] ?? ''),
					'operator' => (string) ($row['operator'] ?? ''),
					'road_code' => (string) ($row['road_code'] ?? ''),
					'road_name' => (string) ($row['road_name'] ?? ''),
					'pref' => (int) ($row['pref'] ?? 0),
					'status' => (int) ($row['status'] ?? 0),
					'data_status' => (int) ($row['data_status'] ?? 0),
					'kp1' => $row['kp1'] ?? '',
					'kp2' => $row['kp2'] ?? '',
					'ic1' => $row['ic1'] ?? '',
					'ic2' => $row['ic2'] ?? '',
					'cable' => $row['cable'] !== null ? (int) $row['cable'] : null,
					'move_id' => $row['move_id'] ?? null,
					'generation' => $row['generation'] !== null ? (int) $row['generation'] : null,
					'generation2' => $row['generation2'] !== null ? (int) $row['generation2'] : null,
					'generation_2' => $row['generation_2'] !== null ? (int) $row['generation_2'] : null,
					'generation2_2' => $row['generation2_2'] !== null ? (int) $row['generation2_2'] : null,
					'started_at' => $row['started_at'] !== null ? (int) $row['started_at'] : null,
					'closed_at' => $row['closed_at'] !== null ? (int) $row['closed_at'] : null,
					'updated_at_map' => $row['updated_at_map'] !== null ? (int) $row['updated_at_map'] : null,
					'updated_at' => $row['updated_at'] ?? null,
					'line_up' => GeoLine::parse(is_string($row['line_up_geojson'] ?? null) ? $row['line_up_geojson'] : null, 6),
					'line_down' => GeoLine::parse(is_string($row['line_down_geojson'] ?? null) ? $row['line_down_geojson'] : null, 6),
					'survey' => (int) $stationStats['cnt'],
					'img' => (int) $stationStats['img'],
					'thumbnail' => (string) $stationStats['first_img'],
					'has_detail' => (int) $stationStats['cnt'] > 0,
				];
			}

			return Response::json([
				'status' => true,
				'server_time' => date('Y-m-d H:i:s'),
				'count' => count($stations),
				'stations' => $stations,
			]);
		});
	}

	#[Route('/api/mobile/version', name: 'api.mobile.version', methods: ['GET'])]
	public function version(Request $request): Response
	{
		return $this->run(static function (): Response {
			return Response::json([
				'status' => true,
				'version' => Mobile::APP_VERSION,
				'site_version' => (string) Config::get('app.version', ''),
				'server_time' => date('Y-m-d H:i:s'),
			]);
		});
	}

	/* ------------------------------------------------------------------
	 * GPS トラック（要ログイン）
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/gps', name: 'api.mobile.gps', methods: ['GET'])]
	public function gpsList(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$rows = MobileRepository::gpsList($userId, Mobile::GPS_LIST_LIMIT);

			$stations = [];
			try {
				$mapIds = [];
				foreach ($rows as $row) {
					$mapIds[] = (string) ($row['map'] ?? '');
				}
				$stations = StationRepository::findSummariesByIds($mapIds);
			} catch (Throwable) {
				// 名前解決失敗時は「不明な局」のまま返す（V1 と同じ）
				$stations = [];
			}

			$tracks = [];
			foreach ($rows as $row) {
				$station = $stations[(string) ($row['map'] ?? '')] ?? null;
				$tracks[] = [
					'id' => (string) ($row['id'] ?? ''),
					'map_id' => (string) ($row['map'] ?? ''),
					'station' => $station !== null ? (string) $station['name'] : '不明な局',
					'road_name' => $station !== null ? (string) $station['road_name'] : null,
					'heard' => (int) ($row['heard'] ?? 0),
					'started_at' => $row['started_at'] ?? null,
					'ended_at' => $row['ended_at'] ?? null,
					'point_count' => (int) ($row['point_count'] ?? 0),
					'created_at' => $row['created_at'] ?? null,
				];
			}

			return Response::json(['status' => true, 'data' => $tracks]);
		});
	}

	#[Route('/api/mobile/gps', name: 'api.mobile.gps.upload', methods: ['POST'])]
	public function gpsUpload(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$input = Input::jsonArray();

			$mapId = Input::str($input['map_id'] ?? '');
			$heardInput = $input['heard'] ?? null;
			$heard = in_array($heardInput, [0, 1, true, false], true)
				? ((int) $heardInput === 1 ? 1 : 0)
				: null;
			$startedAt = $this->cleanDate($input['started_at'] ?? '');
			$endedAt = $this->cleanDate($input['ended_at'] ?? '');
			$points = $input['points'] ?? null;
			$transcript = Input::str($input['transcript'] ?? '', 1000);

			if ($mapId === '' || $heard === null || !is_array($points) || count($points) < 1) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			if (count($points) > Mobile::GPS_MAX_POINTS) {
				$points = array_slice($points, 0, Mobile::GPS_MAX_POINTS);
			}

			$cleanPoints = [];
			foreach ($points as $point) {
				$lat = filter_var($point['lat'] ?? null, FILTER_VALIDATE_FLOAT);
				$lng = filter_var($point['lng'] ?? null, FILTER_VALIDATE_FLOAT);
				if ($lat === false || $lng === false) {
					continue;
				}
				$lat = (float) $lat;
				$lng = (float) $lng;
				if ($lat < 20 || $lat > 46 || $lng < 122 || $lng > 154) {
					continue;
				}
				$acc = filter_var($point['acc'] ?? null, FILTER_VALIDATE_FLOAT);
				// 計算を軽くするため ts は秒（unix）として格納
				$ts = strtotime((string) ($point['ts'] ?? ''));
				$cleanPoints[] = [
					'lat' => round($lat, 6),
					'lng' => round($lng, 6),
					'ts' => $ts !== false ? $ts : null,
					'acc' => $acc !== false ? min((int) $acc, 60000) : null,
				];
			}
			if ($cleanPoints === []) {
				return Response::json(['status' => false, 'code' => 2], 400);
			}

			// 放送局の存在確認のみ（距離での拒否はしない: 表示用途のため保存する）
			if (!MobileRepository::mapExists($mapId)) {
				return Response::json(['status' => false, 'code' => 3], 404);
			}

			$id = Uuid::v7();
			MobileRepository::gpsInsert(
				$id,
				$mapId,
				$userId,
				$heard,
				$startedAt !== '' ? $startedAt : date('Y-m-d H:i:s'),
				$endedAt !== '' ? $endedAt : date('Y-m-d H:i:s'),
				$cleanPoints,
				$transcript,
			);

			return Response::json(['status' => true, 'code' => 0, 'id' => $id]);
		});
	}

	#[Route('/api/mobile/gps/delete', name: 'api.mobile.gps.delete', methods: ['POST'])]
	public function gpsDelete(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$input = Input::jsonArray();
			$id = Input::str($input['id'] ?? '');
			if (!Uuid::isValid($id)) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			MobileRepository::gpsDelete($id, $userId);
			return Response::json(['status' => true]);
		});
	}

	/* ------------------------------------------------------------------
	 * 通過実績（データはCSVに追記: data/internal/app_community/<date>/<map>.csv）
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/pass', name: 'api.mobile.pass', methods: ['POST'])]
	public function passUpload(Request $request): Response
	{
		return $this->run(function (): Response {
			$input = Input::jsonArray();
			$mapId = Input::str($input['map_id'] ?? '');
			$ts = Input::str($input['ts'] ?? '');
			$publish = !empty($input['publish']);

			if ($mapId === '' || $ts === '' || !Uuid::isValid($mapId)) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			$tsUnix = strtotime($ts);
			$now = time();
			if ($tsUnix === false || $tsUnix < $now - 86400 || $tsUnix > $now + 120) {
				return Response::json(['status' => false, 'code' => 2], 400);
			}

			if (!MobileRepository::mapExists($mapId)) {
				return Response::json(['status' => false, 'code' => 3], 404);
			}

			// アカウント情報はサーバー側のセッションから決める（クライアントは指定できない）
			// 通過実績そのものはゲストでも送れるため 401 にはせず、TOTP 未認証のときは匿名として扱う
			$act = '';
			if ($publish && Auth::check(false) && !Auth::totpPending()) {
				$act = (string) Auth::id();
			}

			// クールダウン（同一アカウント/同一IP×局の連続送信を防ぐ・10分）
			if (!Mobile::passCooldown($mapId, $act)) {
				return Response::json(['status' => false, 'code' => 4], 429);
			}

			$result = Mobile::appendPass($mapId, $act, $tsUnix);
			if ($result !== 0) {
				return Response::json(['status' => false, 'code' => $result], 500);
			}
			return Response::json(['status' => true, 'code' => 0]);
		});
	}

	#[Route('/api/mobile/passes', name: 'api.mobile.passes', methods: ['GET'])]
	public function passList(Request $request): Response
	{
		return $this->run(function () use ($request): Response {
			$mapId = trim($request->queryString('map_id', ''));
			$days = min(7, max(1, $request->queryInt('days', 3)));
			if (!Uuid::isValid($mapId)) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}

			$rows = Mobile::passRows($mapId, $days);

			// act（アカウント公開済み）の名前解決
			$actIds = [];
			foreach ($rows as $row) {
				if ($row['act'] !== '' && !in_array($row['act'], $actIds, true)) {
					$actIds[] = $row['act'];
				}
			}
			$userData = [];
			if ($actIds !== []) {
				try {
					$userData = MobileRepository::passUsers($actIds);
				} catch (Throwable) {
					// 名前解決に失敗しても通行情報は返す
					$userData = [];
				}
			}

			$data = [];
			foreach ($rows as $row) {
				$user = null;
				if ($row['act'] !== '' && isset($userData[$row['act']]) && !UserPrivacy::isHidden($row['act'])) {
					$user = $userData[$row['act']];
				}
				$data[] = [
					'time' => $row['time'],
					'user' => $user,
				];
			}

			return Response::json(['status' => true, 'data' => $data]);
		});
	}

	/* ------------------------------------------------------------------
	 * お知らせ（アプリ用・for の仕様に準拠）
	 *  - act   … ログイン中のユーザーのみ表示（アカウント専用）
	 *  - normal / all … 誰でも表示
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/notices', name: 'api.mobile.notices', methods: ['GET'])]
	public function noticeList(Request $request): Response
	{
		return $this->run(function (): Response {
			$loggedIn = Auth::check(false);
			$rows = MobileRepository::notices($loggedIn, 50);
			$readSet = $loggedIn ? Mobile::noticeReadSet((string) Auth::id()) : [];

			$data = [];
			foreach ($rows as $row) {
				$id = (string) ($row['id'] ?? '');
				$contentHtml = NoticeHtml::toHtml((string) ($row['content'] ?? ''));
				$data[] = [
					'id' => $id,
					'title' => (string) ($row['title'] ?? ''),
					'type' => (string) ($row['type'] ?? ''),
					'content' => (string) ($row['content'] ?? ''),
					// PWA の一覧はタグを除いたプレーンテキストで抜粋表示する
					'content_text' => trim((string) preg_replace('/\s+/u', ' ', strip_tags($contentHtml))),
					'for' => (string) ($row['for'] ?? ''),
					'updated_at' => $row['updated_at'] ?? null,
					'unread' => !isset($readSet[$id]),
				];
			}

			return Response::json(['status' => true, 'data' => $data, 'logged_in' => $loggedIn]);
		});
	}

	#[Route('/api/mobile/notice/{id}', name: 'api.mobile.notice', methods: ['GET'])]
	public function noticeDetail(Request $request, string $id): Response
	{
		return $this->run(function () use ($id): Response {
			if (!Uuid::isValid($id)) {
				return Response::json(['status' => false, 'code' => 1], 404);
			}
			$loggedIn = Auth::check(false);
			$notice = MobileRepository::findNotice($id, $loggedIn);
			if ($notice === null) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			$readSet = $loggedIn ? Mobile::noticeReadSet((string) Auth::id()) : [];
			$noticeId = (string) ($notice['id'] ?? '');

			return Response::json([
				'status' => true,
				'data' => [
					'id' => $noticeId,
					'title' => (string) ($notice['title'] ?? ''),
					'type' => (string) ($notice['type'] ?? ''),
					'content' => (string) ($notice['content'] ?? ''),
					// TinyMCE の HTML を PWA でも整形表示できるよう、サニタイズ済み表示 HTML を返す
					'html' => NoticeHtml::toHtml((string) ($notice['content'] ?? '')),
					'for' => (string) ($notice['for'] ?? ''),
					'updated_at' => $notice['updated_at'] ?? null,
					'unread' => !isset($readSet[$noticeId]),
				],
			]);
		});
	}

	#[Route('/api/mobile/notice/read', name: 'api.mobile.notice.read', methods: ['POST'])]
	public function noticeMarkRead(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$input = Input::jsonArray();
			$id = Input::str($input['id'] ?? '');
			if (!Uuid::isValid($id)) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			if (!MobileRepository::noticeExistsForRead($id)) {
				return Response::json(['status' => false, 'code' => 2], 404);
			}
			NoticeState::markRead($userId, $id);
			return Response::json(['status' => true]);
		});
	}

	/* ------------------------------------------------------------------
	 * Web Push（PWA のお知らせ通知・バックグラウンド対応）
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/push/key', name: 'api.mobile.push.key', methods: ['GET'])]
	public function pushKey(Request $request): Response
	{
		return $this->run(static function (): Response {
			return Response::json(['status' => true, 'key' => Push::publicKey()]);
		});
	}

	#[Route('/api/mobile/push/subscribe', name: 'api.mobile.push.subscribe', methods: ['POST'])]
	public function pushSubscribe(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$input = Input::jsonArray();
			$ok = Push::addSubscription($userId, [
				'endpoint' => Input::str($input['endpoint'] ?? ''),
				'p256dh' => Input::str($input['p256dh'] ?? ''),
				'auth' => Input::str($input['auth'] ?? ''),
			]);
			if (!$ok) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			return Response::json(['status' => true]);
		});
	}

	#[Route('/api/mobile/push/unsubscribe', name: 'api.mobile.push.unsubscribe', methods: ['POST'])]
	public function pushUnsubscribe(Request $request): Response
	{
		return $this->run(function (): Response {
			$guard = $this->requireLogin();
			if ($guard !== null) {
				return $guard;
			}
			$userId = (string) Auth::id();
			$input = Input::jsonArray();
			$endpoint = Input::str($input['endpoint'] ?? '');
			if ($endpoint === '') {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			if ($endpoint === '*') {
				$file = Push::subDir() . '/' . $userId . '.json';
				if (is_file($file)) {
					@unlink($file);
				}
			} else {
				Push::removeSubscription($userId, $endpoint);
			}
			return Response::json(['status' => true]);
		});
	}

	/* ------------------------------------------------------------------
	 * セグメント付きの未定義アクション（V1 の default: 404 code 1 と同じ）
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile', methods: ['GET', 'POST'])]
	public function rootNotFound(Request $request): Response
	{
		return Response::json(['status' => false, 'code' => 1], 404);
	}

	#[Route('/api/mobile/notice', methods: ['GET', 'POST'])]
	public function noticeWithoutId(Request $request): Response
	{
		return Response::json(['status' => false, 'code' => 1], 404);
	}

	#[Route('/api/mobile/push', methods: ['GET', 'POST'])]
	public function pushWithoutSub(Request $request): Response
	{
		return Response::json(['status' => false, 'code' => 1], 404);
	}

	#[Route('/api/mobile/gps/{sub}', methods: ['GET', 'POST'])]
	public function gpsSub(Request $request, string $sub): Response
	{
		// V1 は gps/delete 以外のサブセグメントを無視し、メソッドで一覧/アップロードを切り替える
		if ($sub === 'delete') {
			return $this->gpsDelete($request);
		}
		return $request->method() === 'POST' ? $this->gpsUpload($request) : $this->gpsList($request);
	}

	#[Route('/api/mobile/push/{sub}', methods: ['GET', 'POST'])]
	public function pushUnknownSub(Request $request, string $sub): Response
	{
		return Response::json(['status' => false, 'code' => 1], 404);
	}

	/* ------------------------------------------------------------------
	 * 未定義アクション（V1 の default: 404 code 1 と同じ）
	 * ------------------------------------------------------------------ */

	#[Route('/api/mobile/{action}', methods: ['GET', 'POST'])]
	public function notFound(Request $request, string $action): Response
	{
		return Response::json(['status' => false, 'code' => 1], 404);
	}

	/* ------------------------------------------------------------------
	 * 内部ヘルパー
	 * ------------------------------------------------------------------ */

	/**
	 * V1 の Mobile::handle の try/catch 相当。
	 * 想定外の例外は 400 + code 99 + err（V1 errCode）で返す。
	 *
	 * @param callable():Response $action
	 */
	private function run(callable $action): Response
	{
		try {
			return $action();
		} catch (Throwable $e) {
			$err = $e->getMessage();
			$code = ErrCode::of($err);
			error_log("Site error: {$err} [{$code}] - " . date('Y-m-d H:i:s'));
			return Response::json(['status' => false, 'code' => 99, 'err' => $code], 400);
		}
	}

	/**
	 * Router\Api\Guard::require 相当（ログイン + TOTP 認証済みでなければ 401 code -1）。
	 */
	private function requireLogin(): ?Response
	{
		if (!Auth::check(false) || Auth::totpPending()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		return null;
	}

	/**
	 * V1 Mobile::cleanDate 相当。
	 */
	private function cleanDate(mixed $value): string
	{
		$string = trim(is_string($value) ? $value : '');
		if ($string === '') {
			return '';
		}
		$ts = strtotime($string);
		return $ts === false ? '' : date('Y-m-d H:i:s', $ts);
	}
}
