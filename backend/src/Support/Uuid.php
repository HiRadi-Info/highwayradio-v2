<?php
declare(strict_types=1);

namespace App\Support;

/**
 * UUID v7 の生成と判定（V1 src/function.php の uuidV7 / is_valid_uuid 相当）。
 */
final class Uuid
{
	/**
	 * UUID v7（時刻順）を生成する。
	 */
	public static function v7(): string
	{
		$ts = (int) (microtime(true) * 1000);
		$bytes = random_bytes(16);

		$timeBytes = substr(pack('J', $ts), 2);
		$bytes = $timeBytes . substr($bytes, 6);

		$bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
		$bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

		$hex = bin2hex($bytes);
		return sprintf(
			'%s-%s-%s-%s-%s',
			substr($hex, 0, 8),
			substr($hex, 8, 4),
			substr($hex, 12, 4),
			substr($hex, 16, 4),
			substr($hex, 20, 12),
		);
	}

	public static function isValid(string $value): bool
	{
		return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
	}

	/**
	 * UUID v7 の先頭 48bit から日時（Y/m/d H:i:s）を復元する。
	 */
	public static function toDateTime(string $uuid): ?string
	{
		return Dates::fromUuid($uuid);
	}
}
