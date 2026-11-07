<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Http\Response;
use App\Support\Auth;

/**
 * 管理画面の認可。
 *
 * V1 Admin.php 冒頭の accountCheckForRedirect() + role 判定を Auth に置き換えたもの。
 * 未ログインはログイン（または TOTP）へ、role 不足は /account へリダイレクトする。
 */
final class AdminAccess
{
	/**
	 * ページ用ガード。
	 *
	 * @return array{0:?Response,1:?array<string,mixed>} [リダイレクトすべき Response, ログイン中ユーザー]
	 */
	public static function page(int $minRole = 3): array
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return [$guard, null];
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < $minRole) {
			return [Response::redirect(App::basePath() . '/account'), null];
		}
		return [null, $user];
	}
}
