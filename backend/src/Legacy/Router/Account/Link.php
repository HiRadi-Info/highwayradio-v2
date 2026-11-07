<?php
declare(strict_types = 1);
namespace Router\Account;

class Link {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		return ["リンク共有",false,<<<HTML
		<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<button class="btn blue" data-btn="add-link"><i class="fa-solid fa-plus"></i> 追加</button>
		<hr>
		<div class="link-area">
			<div class="link-header">
				<input class="input" type="search" data-search="link" placeholder="公開リンクを検索...">
			</div>
			<div class="link-container"></div>
		</div>
		HTML];
	}
}