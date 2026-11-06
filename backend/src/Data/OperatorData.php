<?php
declare(strict_types=1);

namespace App\Data;

/**
 * 管理会社（operator）の静的データ。
 * V1 src/function.php の operatorName() / operatorHtml() の対応表を移植する。
 */
final class OperatorData
{
	/** @var array<string,string> */
	public const NAMES = [
		'e-nexco-1' => '北海道道路管制',
		'e-nexco-2' => '新潟道路管制',
		'e-nexco-3' => '仙台道路管制',
		'e-nexco-4' => '岩槻道路管制',
		'c-nexco-1' => '川崎道路管制',
		'c-nexco-2' => '八王子道路管制',
		'c-nexco-3' => '一宮道路管制',
		'c-nexco-4' => '金沢道路管制',
		'w-nexco-1' => '吹田道路管制',
		'w-nexco-2' => '四国管制',
		'w-nexco-3' => '中国管制',
		'w-nexco-4' => '九州管制',
		'mlit' => '国土交通省',
		// V1 の DB enum は "milt" と綴られているため両対応する
		'milt' => '国土交通省',
		'nagoya' => '名古屋高速',
		'hanshin' => '阪神高速',
		'pref' => '都道府県警察',
		'honshi' => '本四路側',
		'fukuoka' => '福岡高速',
		'other' => 'その他',
		'unknown' => '不明',
	];

	/** @var array<string,string> */
	public const LOGOS = [
		'e-nexco-1' => 'E_NEXCO_2.avif',
		'e-nexco-2' => 'E_NEXCO_2.avif',
		'e-nexco-3' => 'E_NEXCO_2.avif',
		'e-nexco-4' => 'E_NEXCO_2.avif',
		'c-nexco-1' => 'C_NEXCO_2.avif',
		'c-nexco-2' => 'C_NEXCO_2.avif',
		'c-nexco-3' => 'C_NEXCO_2.avif',
		'c-nexco-4' => 'C_NEXCO_2.avif',
		'w-nexco-1' => 'W_NEXCO_2.avif',
		'w-nexco-2' => 'W_NEXCO_2.avif',
		'w-nexco-3' => 'W_NEXCO_2.avif',
		'w-nexco-4' => 'W_NEXCO_2.avif',
		'hanshin' => 'hanshin.svg',
	];

	public static function name(string $operator): string
	{
		return self::NAMES[$operator] ?? $operator;
	}

	public static function logo(string $operator): ?string
	{
		return self::LOGOS[$operator] ?? null;
	}
}
