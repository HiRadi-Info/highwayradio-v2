<?php
declare(strict_types=1);

namespace App\Support;

use App\Data\OperatorData;
use App\Data\PrefData;
use App\Data\StatusData;

/**
 * 放送局データをビュー契約（docs/CONTRACT.md §6.0 stationTile / §6.8）へ変換する。
 */
final class StationPresenter
{
	/**
	 * 詳細ページの URL 用 ID。道路コード-局名（無ければ UUID）。
	 *
	 * @param array<string,mixed> $station
	 */
	public static function detailId(array $station): string
	{
		$roadCode = trim((string) ($station['road_code'] ?? ''));
		$name = (string) ($station['name'] ?? '');
		$id = (string) ($station['id'] ?? '');
		if ($roadCode !== '' && $name !== '') {
			return $roadCode . '-' . $name;
		}
		return $id;
	}

	/**
	 * @param array<string,mixed> $station
	 */
	public static function detailUrl(array $station): string
	{
		return url('detail', ['id' => self::detailId($station)]);
	}

	/**
	 * 管理会社のロゴ＋名称 HTML（V1 operatorHtml の移植・信頼済み HTML）。
	 */
	public static function operatorHtml(string $operator): string
	{
		$name = e(OperatorData::name($operator));
		$logo = OperatorData::logo($operator);
		if ($logo === null) {
			return $name;
		}
		$src = e(static_url('data/img/' . $logo));
		return '<span data-btn="nexco-license" title="ロゴに関するライセンス情報" aria-label="ロゴに関するライセンス情報" class="auto-img">'
			. '<img src="' . $src . '" aria-label="管理会社" class="img-radius-0">'
			. '</span> ' . $name;
	}

	/**
	 * ナンバリング画像 URL。画像が無い道路コードでは空文字。
	 */
	public static function numberingUrl(?string $roadCode): string
	{
		$roadCode = trim((string) $roadCode);
		if ($roadCode === '' || preg_match('~^[A-Za-z0-9_-]+$~', $roadCode) !== 1) {
			return '';
		}
		$file = content_path('img/numbering/' . $roadCode . '.avif');
		if (!is_file($file)) {
			return '';
		}
		return static_url('data/img/numbering/' . $roadCode . '.avif');
	}

	/**
	 * サムネイル URL（画像が無ければ no-image）。
	 */
	public static function thumbnailUrl(string $stationId, ?string $firstImage): string
	{
		$firstImage = trim((string) $firstImage);
		if ($firstImage !== '' && preg_match('~^[0-9A-Za-z._-]+$~', $firstImage) === 1) {
			return img_cdn_url($stationId, $firstImage);
		}
		return static_url('data/img/no-image.avif');
	}

	/**
	 * stationTile を組み立てる。
	 *
	 * @param array<string,mixed> $station map テーブルの行
	 * @param array{survey?:int,img?:int,audio?:int,thumbnail?:?string} $stats
	 * @return array<string,mixed>
	 */
	public static function tile(array $station, array $stats = []): array
	{
		$status = (int) ($station['status'] ?? 0);
		$prefCode = isset($station['pref']) && $station['pref'] !== null ? (int) $station['pref'] : null;
		$operator = (string) ($station['operator'] ?? '');
		$id = (string) ($station['id'] ?? '');

		return [
			'id' => $id,
			'name' => (string) ($station['name'] ?? ''),
			'url' => self::detailUrl($station),
			'thumbnail_url' => self::thumbnailUrl($id, $stats['thumbnail'] ?? null),
			'numbering_url' => self::numberingUrl($station['road_code'] ?? null),
			'road_name' => (string) ($station['road_name'] ?? ''),
			'operator_html' => self::operatorHtml($operator),
			'operator' => $operator,
			'status' => $status,
			'status_text' => StatusData::stationText($status),
			'survey_count' => (int) ($stats['survey'] ?? 0),
			'img_count' => (int) ($stats['img'] ?? 0),
			'audio_count' => (int) ($stats['audio'] ?? 0),
			'pref_name' => PrefData::name($prefCode) ?? '',
		];
	}
}
