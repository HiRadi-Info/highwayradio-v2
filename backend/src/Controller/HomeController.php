<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\StatusData;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Repository\DetailRepository;
use App\Repository\InfoPanelRepository;
use App\Repository\NoticeRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Dates;
use App\Support\NoticePresenter;
use App\Support\StationPresenter;
use App\Support\UserPrivacy;
use App\View\View;
use Throwable;

/**
 * トップページ（docs/CONTRACT.md §6.1）。
 *
 * パスはログイン前後で同じ / のまま、ログイン状態に応じて表示を切り替える。
 * - 未ログイン: pages/home.php（従来の一般公開トップ）
 * - ログイン中: pages/home-member.php（サイドバー + 更新情報 / 人気局 / ニュース）
 */
final class HomeController
{
	#[Route('/', name: 'home', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$isLoggedIn = false;
		try {
			$isLoggedIn = Auth::check();
		} catch (Throwable $e) {
			// act DB が一時的に落ちていてもゲスト用トップは表示する
			error_log('Home auth error: ' . $e->getMessage());
		}
		if ($isLoggedIn) {
			return $this->memberHome();
		}

		return View::render('pages/home', [
			'title' => 'Top',
			'topic' => $this->topic(),
			'notices' => $this->notices(3),
			'info_board_titles' => InfoPanelRepository::titles(),
		]);
	}

	/**
	 * 今日のトピック（駅タイル）。取得できなければ null。
	 *
	 * @return array<string,mixed>|null
	 */
	private function topic(): ?array
	{
		try {
			$station = StationRepository::topicStation();
			if ($station === null) {
				return null;
			}
			$stationId = (string) $station['id'];
			$stats = DetailRepository::statsForMaps([$stationId]);
			return StationPresenter::tile($station, $stats[$stationId] ?? []);
		} catch (Throwable $e) {
			error_log('Home topic error: ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * 一般公開のお知らせ最新 N 件。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function notices(int $limit): array
	{
		try {
			return NoticePresenter::items(NoticeRepository::latestPublic($limit));
		} catch (Throwable $e) {
			error_log('Home notice error: ' . $e->getMessage());
			return [];
		}
	}

	/**
	 * ログイン中のユーザー向けトップ。
	 */
	private function memberHome(): Response
	{
		return View::render('pages/home-member', [
			'title' => 'Top',
			'topic' => $this->topic(),
			'recent_surveys' => $this->recentSurveys(5),
			'recent_stations' => $this->recentStations(5),
			'popular_stations' => $this->popularStations(5),
			'notices' => $this->notices(5),
			'info_board_titles' => InfoPanelRepository::titles(),
		])
			// セッション依存のページなので共有キャッシュに残さない
			->withHeader('Cache-Control', 'private, no-cache, no-store, must-revalidate')
			->withHeader('Vary', 'Cookie');
	}

	/**
	 * 更新が新しい現地調査（トップ「更新情報 > 現地調査」）。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function recentSurveys(int $limit): array
	{
		try {
			$rows = DetailRepository::latestSurveys($limit);
			if ($rows === []) {
				return [];
			}

			$mapIds = [];
			$userIds = [];
			foreach ($rows as $row) {
				$mapIds[] = (string) ($row['map'] ?? '');
				$userIds[] = (string) ($row['user'] ?? '');
			}
			$stations = StationRepository::findSummariesByIds($mapIds);
			$users = UserRepository::findByIds($userIds);

			$result = [];
			foreach ($rows as $row) {
				$mapId = (string) ($row['map'] ?? '');
				$station = $stations[$mapId] ?? null;
				if ($station === null) {
					continue;
				}

				$user = $users[(string) ($row['user'] ?? '')] ?? null;
				$externalUserId = $user !== null ? (string) ($user['user_id'] ?? '') : '';
				$hidden = $user !== null ? UserPrivacy::isHidden((string) $user['id']) : true;
				$userName = $user !== null
					? UserPrivacy::displayName((string) $user['id'], (string) $user['name'])
					: '非公開ユーザー';

				$images = json_decode((string) ($row['img'] ?? '[]'), true);
				$images = is_array($images) ? array_values(array_filter($images, 'is_string')) : [];
				$audio = json_decode((string) ($row['audio'] ?? '[]'), true);
				$audio = is_array($audio) ? array_values(array_filter($audio, 'is_string')) : [];

				$status = (int) ($station['status'] ?? 0);
				$result[] = [
					'id' => (string) ($row['id'] ?? ''),
					'station_name' => (string) ($station['name'] ?? ''),
					'road_code' => (string) ($station['road_code'] ?? ''),
					'road_name' => (string) ($station['road_name'] ?? ''),
					'status' => $status,
					'status_text' => StatusData::stationText($status),
					'url' => StationPresenter::detailUrl($station),
					'numbering_url' => StationPresenter::numberingUrl($station['road_code'] ?? null),
					'thumbnail_url' => StationPresenter::thumbnailUrl($mapId, $images[0] ?? null),
					'user' => [
						'user_id' => $externalUserId,
						'name' => $userName,
						'hidden' => $hidden,
						'img_url' => $externalUserId !== '' ? url('api.act.img', ['id' => $externalUserId]) : '',
						'user_url' => $externalUserId !== '' ? url('user', ['user_id' => $externalUserId]) : '',
					],
					'date' => Dates::format((string) ($row['date'] ?? ''), 'Y/m/d'),
					'memo' => mb_strimwidth((string) ($row['memo'] ?? ''), 0, 160, '…'),
					'img_count' => count($images),
					'audio_count' => count($audio),
				];
			}
			return $result;
		} catch (Throwable $e) {
			error_log('Home recent surveys error: ' . $e->getMessage());
			return [];
		}
	}

	/**
	 * 更新が新しい放送局（トップ「更新情報 > 放送局」）。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function recentStations(int $limit): array
	{
		try {
			$rows = StationRepository::latestUpdated($limit);
			if ($rows === []) {
				return [];
			}
			$favoriteCounts = AuthRepository::favoriteCounts();
			$stationIds = [];
			foreach ($rows as $row) {
				$stationIds[] = (string) ($row['id'] ?? '');
			}
			$stats = DetailRepository::statsForMaps($stationIds);

			$result = [];
			foreach ($rows as $row) {
				$stationId = (string) ($row['id'] ?? '');
				$status = (int) ($row['status'] ?? 0);
				$result[] = [
					'id' => $stationId,
					'name' => (string) ($row['name'] ?? ''),
					'road_code' => (string) ($row['road_code'] ?? ''),
					'road_name' => (string) ($row['road_name'] ?? ''),
					'status' => $status,
					'status_text' => StatusData::stationText($status),
					'url' => StationPresenter::detailUrl($row),
					'numbering_url' => StationPresenter::numberingUrl($row['road_code'] ?? null),
					'updated_at' => Dates::format((string) ($row['updated_at'] ?? ''), 'Y/m/d'),
					'favorite_count' => $favoriteCounts[$stationId] ?? 0,
					'survey_count' => (int) ($stats[$stationId]['survey'] ?? 0),
					'img_count' => (int) ($stats[$stationId]['img'] ?? 0),
					'audio_count' => (int) ($stats[$stationId]['audio'] ?? 0),
				];
			}
			return $result;
		} catch (Throwable $e) {
			error_log('Home recent stations error: ' . $e->getMessage());
			return [];
		}
	}

	/**
	 * 人気局（お気に入り数 > 現地調査数 > いいね数 > 更新日時 の順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	private function popularStations(int $limit): array
	{
		try {
			$rows = StationRepository::rankingRows();
			if ($rows === []) {
				return [];
			}
			$favoriteCounts = AuthRepository::favoriteCounts();
			$surveyCounts = DetailRepository::surveyCounts();

			usort($rows, static function (array $a, array $b) use ($favoriteCounts, $surveyCounts): int {
				$aId = (string) ($a['id'] ?? '');
				$bId = (string) ($b['id'] ?? '');
				return [
					$favoriteCounts[$bId] ?? 0,
					$surveyCounts[$bId] ?? 0,
					(int) ($b['like_count'] ?? 0),
					(string) ($b['updated_at'] ?? ''),
				] <=> [
					$favoriteCounts[$aId] ?? 0,
					$surveyCounts[$aId] ?? 0,
					(int) ($a['like_count'] ?? 0),
					(string) ($a['updated_at'] ?? ''),
				];
			});

			$topRows = array_slice($rows, 0, $limit);
			$topIds = [];
			foreach ($topRows as $row) {
				$topIds[] = (string) ($row['id'] ?? '');
			}
			$stats = DetailRepository::statsForMaps($topIds);

			$result = [];
			$rank = 1;
			foreach ($topRows as $row) {
				$stationId = (string) ($row['id'] ?? '');
				$status = (int) ($row['status'] ?? 0);
				$result[] = [
					'rank' => $rank++,
					'id' => $stationId,
					'name' => (string) ($row['name'] ?? ''),
					'road_code' => (string) ($row['road_code'] ?? ''),
					'road_name' => (string) ($row['road_name'] ?? ''),
					'status' => $status,
					'status_text' => StatusData::stationText($status),
					'url' => StationPresenter::detailUrl($row),
					'numbering_url' => StationPresenter::numberingUrl($row['road_code'] ?? null),
					'favorite_count' => $favoriteCounts[$stationId] ?? 0,
					'survey_count' => (int) ($stats[$stationId]['survey'] ?? 0),
					'img_count' => (int) ($stats[$stationId]['img'] ?? 0),
					'audio_count' => (int) ($stats[$stationId]['audio'] ?? 0),
				];
			}
			return $result;
		} catch (Throwable $e) {
			error_log('Home popular stations error: ' . $e->getMessage());
			return [];
		}
	}
}
