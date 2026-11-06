<?php
declare(strict_types=1);

namespace App\Support;

use DateTime;

/**
 * 日付まわりの表示用ヘルパー。
 * V1 src/function.php の getDateSince() などを移植する。
 */
final class Dates
{
	/**
	 * 指定日からの経過時間をフォーマットして返す（V1 getDateSince 相当）。
	 */
	public static function since(string $date, string $format = '%y-%m-%d'): string
	{
		try {
			return (new DateTime($date))->diff(new DateTime())->format($format);
		} catch (\Throwable) {
			return '';
		}
	}

	/**
	 * datetime 文字列を表示用にフォーマットする。失敗時は空文字。
	 */
	public static function format(?string $dateTime, string $format = 'Y/m/d'): string
	{
		if ($dateTime === null || trim($dateTime) === '') {
			return '';
		}
		$ts = strtotime($dateTime);
		return $ts === false ? '' : date($format, $ts);
	}

	/**
	 * UUID v7 の先頭48bit（生成時刻）から日時文字列を作る（V1 uuidToDateTime 相当）。
	 */
	public static function fromUuid(string $uuid): ?string
	{
		if (strlen($uuid) < 8) {
			return null;
		}
		$hex = substr(str_replace('-', '', $uuid), 0, 12);
		$timestampMs = hexdec($hex);
		return date('Y/m/d H:i:s', (int) ($timestampMs / 1000));
	}

	/**
	 * UNIX 秒を表示用にフォーマットする。0/null は空文字。
	 */
	public static function fromTimestamp(?int $timestamp, string $format = 'Y/m/d'): string
	{
		if ($timestamp === null || $timestamp <= 0) {
			return '';
		}
		return date($format, $timestamp);
	}
}
