<?php
declare(strict_types=1);

namespace App\Support;

/**
 * エラー識別コード（V1 src/function.php の errCode 相当）。
 */
final class ErrCode
{
	public static function of(string $message): int
	{
		return (int) sprintf('%08d', (crc32($message) & 0x7FFFFFFF) % 100000000);
	}
}
