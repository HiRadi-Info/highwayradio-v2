<?php
declare(strict_types=1);

namespace App\Data;

/**
 * アカウントの役職表示（V1 src/function.php の accountRole() を移植）。
 */
final class UserRole
{
	/**
	 * @return array{0:string,1:string} [ラベル, FontAwesomeアイコン]
	 */
	public static function of(int $role): array
	{
		return match ($role) {
			4 => ['管理者', 'fa-crown'],
			3 => ['モデレーター', 'fa-shield-halved'],
			2 => ['データ検査員', 'fa-flask'],
			1 => ['情報提供者', 'fa-newspaper'],
			default => ['利用者', 'fa-user'],
		};
	}
}
