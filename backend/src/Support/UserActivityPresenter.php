<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\View\View;

/**
 * プロフィールのアクティビティ（現地調査タイル / 予備調査行）の整形。
 *
 * ページ初期表示（SSR）と GET /api/user/activity の両方で同じ item 形状を使う。
 * 返す item は表示用の値で、HTML は components/user-activity-list が組み立てる
 * （動的な HTML はサーバー側で信頼済みのものだけを生成する）。
 */
final class UserActivityPresenter
{
	/** 現地調査タブの並び替えキー */
	public const SURVEY_SORTS = ['date', 'posted'];

	/** 予備調査タブの並び替えキー */
	public const CHECK_SORTS = ['updated', 'count', 'name'];

	/**
	 * 指定ユーザーの最近の現地調査（最大 $limit 件）。
	 *
	 * @return list<array{date:string,station_name:string,name:string,road_code:string,road_name:string,detail_url:string,url:string,memo:string,posted_date:string,posted_title:string}>
	 */
	public static function surveys(string $userId, string $sort = 'date', string $order = 'DESC', int $limit = 10): array
	{
		if (!in_array($sort, self::SURVEY_SORTS, true)) {
			$sort = 'date';
		}
		$order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

		$rows = DetailRepository::surveysForUser($userId, $sort, $order, $limit);
		if ($rows === []) {
			return [];
		}

		$mapIds = [];
		foreach ($rows as $row) {
			$mapIds[] = (string) $row['map'];
		}
		$stations = StationRepository::findSummariesByIds($mapIds);

		$surveys = [];
		foreach ($rows as $row) {
			$mapId = (string) $row['map'];
			$station = $stations[$mapId] ?? null;
			$stationName = $station !== null ? (string) $station['name'] : '不明な局';
			$roadCode = $station !== null ? (string) $station['road_code'] : '';
			$roadName = $station !== null ? (string) $station['road_name'] : '高速道路';
			$detailId = $station !== null ? StationPresenter::detailId($station) : $mapId;
			$posted = Dates::fromUuid((string) $row['id']);
			$dateKey = trim((string) ($row['date'] ?? ''));

			$surveys[] = [
				'date' => $dateKey !== '' ? Dates::format($dateKey) : '日付不明',
				'station_name' => $stationName,
				'name' => $stationName,
				'road_code' => $roadCode,
				'road_name' => $roadName,
				'detail_url' => url('detail', ['id' => $detailId]),
				'url' => url('detail', ['id' => $detailId]),
				'memo' => mb_strimwidth((string) ($row['memo'] ?? ''), 0, 100, '…'),
				'posted_date' => $posted !== null ? substr($posted, 0, 10) : '不明',
				'posted_title' => $posted ?? '投稿日時不明',
			];
		}

		return $surveys;
	}

	/**
	 * アクティビティ一覧の HTML（信頼済み）を返す。
	 *
	 * 通常は components/user-activity-list に委譲する。コンポーネント未作成の間は
	 * 仕様書 §7 と同じ empty / hidden メッセージだけを最小限の HTML で返す。
	 *
	 * @param list<array<string,mixed>> $items
	 */
	public static function html(string $type, array $items, bool $hidden): string
	{
		if (View::exists('components/user-activity-list')) {
			return View::partial('components/user-activity-list', [
				'type' => $type,
				'items' => $items,
				'hidden' => $hidden,
			]);
		}

		if ($hidden) {
			return '<div class="alert2 info">このユーザーは現地調査の履歴を非公開にしています。</div>';
		}
		if ($items === []) {
			$message = $type === 'check' ? 'まだ予備調査の記録はありません。' : 'まだ現地調査の投稿はありません。';
			return '<div class="alert2 info">' . e($message) . '</div>';
		}
		return '<div class="user-activity-list"></div>';
	}
}
