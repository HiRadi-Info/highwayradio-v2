<?php
declare(strict_types = 1);
namespace Router\Account;

class Notice {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo();
		// お知らせ一覧を開いたら既読にする（アカウント向けのみ）
		try {
			$pdo = \DB::getInstance("highwayradio_notice");
			$ids = \array_column($pdo->query("SELECT id FROM list WHERE `for` IN ('act','all')")->fetchAll(),"id");
			\markNoticesRead($user["id"],$ids);
		} catch(\Throwable $e) {
			\error_log("Notice mark read error: ".$e->getMessage());
		}
		return ["アカウント - お知らせ",false,<<<HTML
		<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<hr>
		<div class="notice-display"></div>
		HTML];
	}
}