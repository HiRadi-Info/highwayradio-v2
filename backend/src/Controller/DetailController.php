<?php
declare(strict_types=1);

namespace App\Controller;

use App\Config;
use App\Data\PrefData;
use App\Data\StatusData;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Repository\CommentRepository;
use App\Repository\DetailRepository;
use App\Repository\EditHistoryRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\Dates;
use App\Support\FacilityEstimator;
use App\Support\GeoDistance;
use App\Support\GeoLine;
use App\Support\StationPresenter;
use App\Support\StatusPanel;
use App\Support\UserPrivacy;
use App\Support\Auth;
use App\View\View;

/**
 * 放送局詳細（docs/CONTRACT.md §6.8）。
 * V1 src/router/Detail.php の SQL・表示項目を読み取り専用で移植する。
 */
final class DetailController
{
	private const FILE_PATTERN = '~^[0-9A-Za-z._-]+$~';
	private const YOUTUBE_PATTERN = '~^[A-Za-z0-9_-]{5,40}$~';

	#[Route('/detail/{id}', name: 'detail', methods: ['GET'])]
	public function show(Request $request, string $id): Response
	{
		$station = StationRepository::findByDetailId($id);
		if ($station === null) {
			throw new RouteNotFoundException('放送局が見つかりません: ' . $id);
		}

		$jsPath = Config::isDevelop() ? "dev" : "minify";

		$stationId = (string) $station['id'];
		$authUser = Auth::user();
		$authUserId = $authUser !== null ? (string) $authUser['id'] : null;
		// 返信・削除は V1 と同じくログイン＋TOTP 認証済みのみ可能
		$canComment = $authUser !== null
			&& !in_array((int) ($authUser['status'] ?? 0), [-2, -4], true)
			&& !Auth::totpPending();
		$editData = EditHistoryRepository::editors($stationId, 15);
		$statusInt = (int) $station['status'];
		$dataStatusInt = (int) $station['data_status'];
		$roadName = (string) ($station['road_name'] ?? '');

		$lineUp = GeoLine::parse($station['line_up_geojson'] ?? null);
		$lineDown = GeoLine::parse($station['line_down_geojson'] ?? null);

		$moveTo = null;
		if ($statusInt === 3 && !empty($station['move_id'])) {
			$target = StationRepository::findMoveTarget((string) $station['move_id']);
			if ($target !== null) {
				$moveTo = [
					'name' => (string) $target['name'],
					'url' => url('detail', ['id' => StationPresenter::detailId($target)]),
				];
			}
		}

		$prefCode = $station['pref'] !== null ? (int) $station['pref'] : null;

		$mapData = null;
		$nearby = [];
		if ($lineUp !== [] || $lineDown !== []) {
			$center = GeoDistance::center($lineUp, $lineDown);
			$mapData = [
				'line_up' => $lineUp,
				'line_down' => $lineDown,
				'lat' => $center !== null ? $center[0] : null,
				'lng' => $center !== null ? $center[1] : null,
				'distance_text' => GeoDistance::distanceText($lineUp, $lineDown),
			];
			if ($center !== null) {
				$nearby = $this->buildNearby($stationId, $center[0], $center[1]);
			}
		}

		return View::render('pages/detail', [
			'title' => (string) $station['name'] . '局',
			'station' => [
				'id' => $stationId,
				'name' => (string) $station['name'],
				'road_code' => (string) ($station['road_code'] ?? ''),
				'road_name' => $roadName,
				'numbering_url' => StationPresenter::numberingUrl($station['road_code'] ?? null),
				'operator_html' => StationPresenter::operatorHtml((string) ($station['operator'] ?? '')),
				'status' => $statusInt,
				'status_text' => StatusData::stationText($statusInt),
				'data_status' => $dataStatusInt,
				'data_status_text' => StatusData::dataText($dataStatusInt),
				'description_html' => nl2br(e((string) ($station['description'] ?? '') !== '' ? (string) $station['description'] : '（説明なし）'), false),
				'kp1' => (string) ($station['kp1'] ?? ''),
				'kp2' => (string) ($station['kp2'] ?? ''),
				'ic1' => (string) ($station['ic1'] ?? ''),
				'ic2' => (string) ($station['ic2'] ?? ''),
				'cable_text' => StatusData::cableText($station['cable'] !== null ? (int) $station['cable'] : null),
				'pref_name' => PrefData::name($prefCode) ?? '不明',
				'generation_rows' => self::generationRows($station),
				'updated_at' => Dates::format($station['updated_at'] ?? null, 'Y/m/d H:i:s'),
				'updated_at_map' => $station['updated_at_map'] !== null ? (string) $station['updated_at_map'] : '—',
				'updated_name' => match ($statusInt) {
					-1 => '廃止',
					3 => '統合',
					default => '更新',
				},
				'started_at' => self::yearValue($station['started_at'] ?? null),
				'closed_at' => self::yearValue($station['closed_at'] ?? null),
				'like_count' => (int) ($station['like_count'] ?? 0),
				'move_to' => $moveTo,
			],
			'status_panel_html' => StatusPanel::html(),
			'history_url' => url('history', ['id' => $stationId]),
			'map' => $mapData,
			'nearby' => $nearby,
			'google_maps_url' => self::googleMapsUrl($lineUp, $lineDown),
			'facilities' => FacilityEstimator::estimate(
				$station['kp1'] !== null ? (string) $station['kp1'] : null,
				$station['kp2'] !== null ? (string) $station['kp2'] : null,
				$roadName,
			),
			'surveys' => $this->buildSurveys($stationId),
			'comments' => $this->buildComments($stationId, $authUserId, $canComment),
			'edit_users' => $this->editorRows($editData['users']),
			'edit_users_more' => $editData['more'],
			'is_logged_in' => $authUser !== null,
			'can_comment' => $canComment,
			'is_favorite' => $authUserId !== null && AuthRepository::isFavorite($authUserId, $stationId),
			'favorite_count' => AuthRepository::getFavoriteCount($stationId),
			'login_url' => url('account.login'),
			'comment_endpoint' => url('api.comment.create'),
			'page_scripts' => [static_url("js/".$jsPath."/detail.js")],
			"edit_url" => $authUser !== null ? "/account/check/edit?id=".$stationId : null,
		]);
	}

	/**
	 * 編集者アバターの表示データ（V1 Detail.php の edit-avatars 相当）。
	 *
	 * @param list<array<string,mixed>> $rows EditHistoryRepository::editors() の users
	 * @return list<array{user_id:string,name:string,hidden:bool,img_url:string,user_url:string}>
	 */
	private function editorRows(array $rows): array
	{
		$result = [];
		foreach ($rows as $row) {
			$userId = (string) ($row['user_id'] ?? '');
			if ($userId === '') {
				continue;
			}
			$hidden = (bool) ($row['hidden'] ?? true);
			$result[] = [
				'user_id' => $userId,
				'name' => $hidden ? '非公開ユーザー' : (string) ($row['name'] ?? ''),
				'hidden' => $hidden,
				'img_url' => url('api.act.img', ['id' => $userId]),
				'user_url' => url('user', ['user_id' => $userId]),
			];
		}
		return $result;
	}

	/**
	 * 周辺の局（現在地から近い順）を組み立てる。
	 *
	 * @return list<array{id:string,name:string,url:string,numbering_url:string,road_name:string,distance_text:string}>
	 */
	private function buildNearby(string $stationId, float $lat, float $lng): array
	{
		$nearby = [];
		foreach (StationRepository::nearby($lat, $lng, $stationId, 4) as $row) {
			$distanceText = GeoDistance::formatDistance((float) ($row['distance_m'] ?? 0.0));
			$nearby[] = [
				'id' => (string) $row['id'],
				'name' => (string) $row['name'],
				'url' => StationPresenter::detailUrl($row),
				'numbering_url' => StationPresenter::numberingUrl($row['road_code'] ?? null),
				'road_name' => (string) ($row['road_name'] ?? ''),
				'distance_text' => $distanceText ?? '—',
			];
		}
		return $nearby;
	}

	/**
	 * 現地調査を日付ごとにまとめる。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function buildSurveys(string $stationId): array
	{
		$rows = DetailRepository::surveysForMap($stationId);
		if ($rows === []) {
			return [];
		}

		$userIds = [];
		foreach ($rows as $row) {
			$userIds[] = (string) ($row['user'] ?? '');
		}
		$users = UserRepository::findByIds($userIds);

		$grouped = [];
		foreach ($rows as $row) {
			$dateKey = trim((string) ($row['date'] ?? ''));
			if ($dateKey === '') {
				$dateKey = 'unknown';
			}
			if (!isset($grouped[$dateKey])) {
				$grouped[$dateKey] = [
					'date' => $dateKey,
					'date_label' => $dateKey !== 'unknown' ? Dates::format($dateKey) : '日付不明',
					'items' => [],
				];
			}

			$images = [];
			foreach ((array) json_decode((string) ($row['img'] ?? '[]'), true) as $file) {
				if (is_string($file) && preg_match(self::FILE_PATTERN, $file) === 1) {
					$images[] = img_cdn_url($stationId, $file);
				}
			}
			$audio = [];
			foreach ((array) json_decode((string) ($row['audio'] ?? '[]'), true) as $file) {
				if (is_string($file) && preg_match(self::FILE_PATTERN, $file) === 1) {
					$audio[] = img_cdn_url($stationId, $file);
				}
			}
			$youtubeIds = [];
			foreach ((array) json_decode((string) ($row['ytbe'] ?? '[]'), true) as $videoId) {
				if (is_string($videoId) && preg_match(self::YOUTUBE_PATTERN, $videoId) === 1) {
					$youtubeIds[] = $videoId;
				}
			}

			$userId = (string) ($row['user'] ?? '');
			$user = $users[$userId] ?? null;
			$userName = $user !== null ? UserPrivacy::displayName((string) $user['id'], (string) $user['name']) : '非公開ユーザー';
			$externalUserId = $user !== null ? (string) ($user['user_id'] ?? '') : '';

			$grouped[$dateKey]['items'][] = [
				'user' => [
					'name' => $userName,
					'user_id' => $externalUserId,
					'url' => $externalUserId !== '' ? url('user', ['user_id' => $externalUserId]) : null,
					'avatar_url' => $externalUserId !== '' ? url('api.act.img', ['id' => $externalUserId]) : '',
				],
				'images' => $images,
				'audio' => $audio,
				'youtube_ids' => $youtubeIds,
				'memo' => (string) ($row['memo'] ?? ''),
			];
		}

		return array_values($grouped);
	}

	/**
	 * コメント（返信関係・投稿者・削除可否を含む）。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function buildComments(string $stationId, ?string $authUserId, bool $canComment): array
	{
		$rows = CommentRepository::forMap($stationId);
		if ($rows === []) {
			return [];
		}

		$userIds = [];
		foreach ($rows as $row) {
			$userIds[] = (string) ($row['user'] ?? '');
		}
		$users = UserRepository::findByIds($userIds);

		$comments = [];
		foreach ($rows as $row) {
			$userId = (string) ($row['user'] ?? '');
			$user = $users[$userId] ?? null;
			$hidden = $user === null || UserPrivacy::isHidden((string) $user['id']);
			$externalUserId = $user !== null ? (string) ($user['user_id'] ?? '') : '';
			$commentId = (string) ($row['id'] ?? '');

			$comments[] = [
				'id' => $commentId,
				'parent_id' => (string) ($row['parent_id'] ?? ''),
				'name' => (string) ($row['name'] ?? ''),
				'date' => Dates::format($row['updated_at'] ?? null, 'Y/m/d H:i:s'),
				'content_html' => nl2br(e((string) ($row['content'] ?? '')), false),
				'user_name' => $hidden ? '非公開ユーザー' : (string) ($user['name'] ?? ''),
				'user_id' => $hidden ? '' : $externalUserId,
				'user_url' => $hidden || $externalUserId === '' ? null : url('user', ['user_id' => $externalUserId]),
				'avatar_url' => $hidden || $externalUserId === '' ? '' : url('api.act.img', ['id' => $externalUserId]),
				'hidden' => $hidden,
				'can_delete' => $canComment && $authUserId !== null && $commentId !== '' && $userId === $authUserId,
			];
		}
		return $comments;
	}

	/**
	 * 放送開始年・終了年・場所更新年は V1 同様「年」の整数で保持されている。
	 */
	private static function yearValue(mixed $value): string
	{
		if ($value === null || $value === '') {
			return '';
		}
		$int = (int) $value;
		if ($int >= 1900 && $int <= 2200) {
			return (string) $int;
		}
		return Dates::fromTimestamp($int);
	}

	/**
	 * 世代情報の行（V1 src/router/Detail.php と同じ出し分け）。
	 *
	 * @param array<string,mixed> $station
	 * @return list<array{label:string,value:string}>
	 */
	private static function generationRows(array $station): array
	{
		$rows = [];

		$upGeneration = self::generationCode($station['generation'] ?? null);
		$upDisplay = self::generationCode($station['generation2'] ?? null);
		if ($upDisplay === 88 || $upDisplay === 89) {
			$rows[] = [
				'label' => '【上り線】世代',
				'value' => StatusData::generationText($station['generation2'] ?? null),
			];
		} elseif ($upGeneration !== 99 || $upDisplay !== 99) {
			$rows[] = [
				'label' => '【上り線】世代（標識 / 電光掲示板）',
				'value' => StatusData::generationText($station['generation'] ?? null)
					. ' / ' . StatusData::generationText($station['generation2'] ?? null),
			];
		}

		$downGeneration = self::generationCode($station['generation_2'] ?? null);
		$downDisplay = self::generationCode($station['generation2_2'] ?? null);
		if ($downDisplay === 88 || $downDisplay === 89) {
			$rows[] = [
				'label' => '【下り線】世代',
				'value' => StatusData::generationText($station['generation2_2'] ?? null),
			];
		} elseif ($downGeneration !== 99 || $downDisplay !== 99) {
			$rows[] = [
				'label' => '【下り線】世代（標識 / 電光掲示板）',
				'value' => StatusData::generationText($station['generation_2'] ?? null)
					. ' / ' . StatusData::generationText($station['generation2_2'] ?? null),
			];
		}

		return $rows;
	}

	/**
	 * 世代コードを int にする（NULL は「99 以外の不明値」として扱う）。
	 */
	private static function generationCode(mixed $value): int
	{
		if ($value === null || $value === '') {
			return -999;
		}
		return (int) $value;
	}

	/**
	 * @param list<array{0:float,1:float}> $lineUp
	 * @param list<array{0:float,1:float}> $lineDown
	 */
	private static function googleMapsUrl(array $lineUp, array $lineDown): string
	{
		$coords = count($lineUp) >= 2 ? $lineUp : (count($lineDown) >= 2 ? $lineDown : []);
		if ($coords === []) {
			return 'https://www.google.com/maps/dir/';
		}
		$start = $coords[0];
		$end = $coords[count($coords) - 1];
		return 'https://www.google.com/maps/dir/' . $start[1] . ',' . $start[0] . '/' . $end[1] . ',' . $end[0] . '/';
	}
}
