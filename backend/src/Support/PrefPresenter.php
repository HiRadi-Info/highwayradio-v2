<?php
declare(strict_types=1);

namespace App\Support;

use App\Data\PrefData;
use App\Repository\StationRepository;

/**
 * 都道府県タイル（docs/CONTRACT.md §6.0 prefTile）を組み立てる。
 */
final class PrefPresenter
{
	/**
	 * 47都道府県分の prefTile を返す。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function tiles(): array
	{
		$stats = StationRepository::prefStats();
		$tiles = [];
		foreach (PrefData::all() as $code => $name) {
			$p = $stats[$code] ?? self::emptyStats();
			$total = (int) $p['total'];
			$checked = (int) $p['checked'];
			$rate = $total > 0 ? (int) round($checked / $total * 100) : 0;
			$rate = max(0, min(100, $rate));
			$status = SurveyStatus::ofPref($p);
			$tiles[] = [
				'code' => $code,
				'name' => $name,
				'station_count' => $total,
				'surveyed_count' => $checked,
				'survey_count' => (int) ($p['survey'] ?? 0),
				'img_count' => (int) ($p['img'] ?? 0),
				'audio_count' => (int) ($p['audio'] ?? 0),
				'rate' => $rate,
				'heat' => SurveyStatus::heat($rate),
				'message' => $status[0],
				'message_type' => $status[1],
				'url' => url('search', ['pref' => $code]),
			];
		}
		return $tiles;
	}

	/**
	 * @return array{total:int,checked:int,survey:int,img:int,audio:int,last_update:?string}
	 */
	public static function emptyStats(): array
	{
		return ['total' => 0, 'checked' => 0, 'survey' => 0, 'img' => 0, 'audio' => 0, 'last_update' => null];
	}
}
