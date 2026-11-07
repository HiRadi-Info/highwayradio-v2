<?php
declare(strict_types = 1);
namespace Router\Account;

/**
 * 通知一覧ページ（旧URL /account/notifications）
 * 新しい場所: /account/info/notifications（アカウントメニュー内）へリダイレクト
 */
class Notifications {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		\header("Location: {$base}/account/info/notifications",true,302);
		return ["アカウント - 通知",false,<<<HTML
		<p><a href="{$base}/account/info/notifications">通知</a></p>
		HTML];
	}
}
