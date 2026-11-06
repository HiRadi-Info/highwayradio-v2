<?php
declare(strict_types=1);

namespace App\Data;

/**
 * 放送局の状態・データ状態・ケーブル設置位置の表示文言。
 * V1 src/router/Home.php, Detail.php の対応表を移植する。
 */
final class StatusData
{
	/** @var array<int,string> */
	public const STATION_STATUS = [
		-2 => '不明',
		-1 => '廃止',
		0 => '運用中',
		1 => '準備中',
		2 => '休止中',
		3 => '統合',
	];

	/** @var array<int,string> */
	public const DATA_STATUS = [
		-1 => '仮データ',
		0 => '本データ',
		1 => '現地調査なし',
		2 => '予備調査（仮）＋現地調査あり',
	];

	/** @var array<int,string> */
	public const CABLE = [
		0 => '中央分離帯',
		1 => '路肩',
		2 => '中央分離帯＋路肩',
		3 => 'その他',
	];

	/** @var array<int,string> 世代（V1 Detail.php の generationMap） */
	public const GENERATIONS = [
		1 => '初代',
		2 => '第2世代',
		3 => '第3世代',
		4 => '第4世代',
		5 => '第5世代',
		88 => '路側情報板（縦）',
		89 => '路側情報板（横）',
		99 => 'なし',
	];

	public static function stationText(int $status): string
	{
		return self::STATION_STATUS[$status] ?? '不明';
	}

	public static function dataText(int $status): string
	{
		return self::DATA_STATUS[$status] ?? '不明';
	}

	public static function cableText(?int $cable): string
	{
		if ($cable === null) {
			return '不明';
		}
		return self::CABLE[$cable] ?? '不明';
	}

	/**
	 * 世代コードを表示文言にする（V1 generationMap と同じ・不明は「非分類・不明」）。
	 */
	public static function generationText(mixed $generation): string
	{
		if ($generation === null || $generation === '') {
			return '非分類・不明';
		}
		$code = (int) $generation;
		return self::GENERATIONS[$code] ?? '非分類・不明';
	}
}
