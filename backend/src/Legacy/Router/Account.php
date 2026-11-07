<?php
declare(strict_types = 1);
namespace Router;

class Account {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo();
		$adminTile = $user["role"] >= 3 ? <<<HTML
		<a href="{$base}/account/admin" class="tile admin">
			<h2><i class="fa-solid fa-screwdriver-wrench"></i> 管理パネル</h2>
			<p>管理者・モデレーターのみ操作可能</p>
		</a>
		HTML : "";
		$noticeTile = $user["role"] >= 2 ? <<<HTML
		<a href="{$base}/account/notice/admin" class="tile notice-admin">
			<h2><i class="fa-solid fa-paper-plane"></i> お知らせ管理</h2>
			<p>お知らせや障害情報を投稿できます。</p>
		</a>
		HTML : "";
		$unreadCount = \getUnreadNoticeCount($user["id"]);
		$noticeBadge = "";
		if($unreadCount > 0) {
			$badgeText = $unreadCount > 99 ? "99+" : (string)$unreadCount;
			$noticeBadge = "<span class=\"tile-badge\">{$badgeText}</span>";
		}
		return ["アカウント",false,<<<HTML
		<p>ようこそ、<span>{$user["name"]}</span>さん！ 現在のポイント: <strong>{$user["point"]}</strong></p>
		<div class="tile-container">
			<a href="{$base}/account/survey" class="tile">
				<h2><i class="fa-solid fa-upload"></i> 現地調査</h2>
				<p>各放送局の調査をアップロード</p>
			</a>
			<a href="{$base}/account/check" class="tile">
				<h2><i class="fa-solid fa-list-check"></i> 予備調査</h2>
				<p>各放送局の情報を編集</p>
			</a>
			<a href="{$base}/account/info" class="tile">
				<h2><i class="fa-solid fa-address-card"></i> ユーザー情報</h2>
				<p>アカウントの情報を確認できます。</p>
			</a>
			<a href="{$base}/account/point" class="tile">
				<h2><i class="fa-solid fa-coins"></i> ポイント管理</h2>
				<p>ポイントの利用明細を確認できます。</p>
			</a>
			<a href="{$base}/account/link" class="tile">
				<h2><i class="fa-solid fa-link"></i> リンク共有</h2>
				<p>リンクを共有・管理することができます。</p>
			</a>
			{$adminTile}
			{$noticeTile}
			<a href="{$base}/account/notice" class="tile">
				<h2><i class="fa-solid fa-info"></i> お知らせ</h2>
				<p>最新情報やメンテナンスなど</p>
				{$noticeBadge}
			</a>
			<a href="{$base}/account/help" class="tile">
				<h2><i class="fa-solid fa-question"></i> ヘルプ</h2>
				<p>困った方はこちらを確認</p>
			</a>
			<a href="{$base}/account/logout" class="tile logout" data-transition="false">
				<h2><i class="fa-solid fa-arrow-right-from-bracket"></i> ログアウト</h2>
				<p>またのご利用をお待ちしております。</p>
			</a>
		</div>
		HTML];
	}
}