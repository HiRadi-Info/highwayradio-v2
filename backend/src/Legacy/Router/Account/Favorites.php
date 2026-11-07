<?php
declare(strict_types = 1);
namespace Router\Account;

/**
 * お気に入り一覧ページ（旧URL /account/favorites）
 * 新しい場所: /account/info/favorites（アカウントメニュー内）へリダイレクト
 */
class Favorites {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		\header("Location: {$base}/account/info/favorites",true,302);
		return ["アカウント - お気に入り",false,<<<HTML
		<p><a href="{$base}/account/info/favorites">お気に入り</a></p>
		HTML];
	}
}
