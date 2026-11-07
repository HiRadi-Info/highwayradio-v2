<?php
declare(strict_types = 1);
namespace Router\Account;

class Logout {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect(false);
		unset($_SESSION["act"]);
		\sudoClear();
		return ["アカウント - ログアウト",false,<<<HTML
		<p>ログアウトしました。またのご利用をお待ちしております。</p>
		HTML];
	}
}