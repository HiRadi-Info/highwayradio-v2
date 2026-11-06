<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\PrefData;
use App\Data\StatusData;
use App\Http\Request;
use App\Http\Response;
use App\Repository\CommentRepository;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\Dates;
use App\Support\FacilityEstimator;
use App\Support\GeoLine;
use App\Support\StationPresenter;
use App\Support\UserPrivacy;
use App\View\View;

/**
 * 放送局詳細（docs/CONTRACT.md §6.8）。
 * V1 src/router/Detail.php の SQL・表示項目を読み取り専用で移植する。
 */
final class DetailController
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';
	private const FILE_PATTERN = '~^[0-9A-Za-z._-]+$~';
	private const YOUTUBE_PATTERN = '~^[A-Za-z0-9_-]{5,40}$~';

	#[Route('/detail/{id}', name: 'detail', methods: ['GET'])]
	public function show(Request $request, string $id): Response
	{
		$station = $this->findStation($id);
		if ($station === null) {
			throw new RouteNotFoundException('放送局が見つかりません: ' . $id);
		}

		$stationId = (string) $station['id'];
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
				'updated_at' => Dates::format($station['updated_at'] ?? null),
				'started_at' => self::yearValue($station['started_at'] ?? null),
				'closed_at' => self::yearValue($station['closed_at'] ?? null),
				'like_count' => (int) ($station['like_count'] ?? 0),
				'move_to' => $moveTo,
			],
			'google_maps_url' => self::googleMapsUrl($lineUp, $lineDown),
			'facilities' => FacilityEstimator::estimate(
				$station['kp1'] !== null ? (string) $station['kp1'] : null,
				$station['kp2'] !== null ? (string) $station['kp2'] : null,
				$roadName,
			),
			'surveys' => $this->buildSurveys($stationId),
			'comments' => $this->buildComments($stationId),
		]);
	}

	/**
	 * 道路コード-局名 または UUID から1局を解決する。
	 *
	 * @return array<string,mixed>|null
	 */
	private function findStation(string $id): ?array
	{
		$id = trim($id);
		if ($id === '') {
			return null;
		}
		if (preg_match(self::UUID_PATTERN, $id) === 1) {
			return StationRepository::findById($id);
		}

		// "E14-市川" のように道路コードにハイフンを含む場合があるため、全分割位置を試す
		$offset = 0;
		while (($position = strpos($id, '-', $offset)) !== false) {
			$roadCode = substr($id, 0, $position);
			$name = substr($id, $position + 1);
			if ($roadCode !== '' && $name !== '') {
				$station = StationRepository::findByRoadCodeAndName($roadCode, $name);
				if ($station !== null) {
					return $station;
				}
			}
			$offset = $position + 1;
		}
		return null;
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

			$grouped[$dateKey]['items'][] = [
				'user' => [
					'name' => $userName,
					'avatar_url' => '',
					'url' => null,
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
	 * @return list<array<string,mixed>>
	 */
	private function buildComments(string $stationId): array
	{
		$comments = [];
		foreach (CommentRepository::forMap($stationId) as $row) {
			$comments[] = [
				'name' => (string) ($row['name'] ?? ''),
				'date' => Dates::format($row['updated_at'] ?? null),
				'content_html' => nl2br(e((string) ($row['content'] ?? '')), false),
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
