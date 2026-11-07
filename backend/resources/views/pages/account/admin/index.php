<?php
declare(strict_types=1);

/** 管理パネル トップ（V1 src/router/Account/Admin.php default）。 */
?>
<a href="<?= e($base) ?>/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<div class="tile-container">
	<a href="<?= e(url('account.admin.users')) ?>" class="tile">
		<h2><i class="fa-solid fa-users"></i> ユーザー管理</h2>
		<p>ユーザー一覧・BAN・ロール変更</p>
	</a>
	<a href="<?= e(url('account.admin.check')) ?>" class="tile">
		<h2><i class="fa-solid fa-map-location-dot"></i> 放送局管理</h2>
		<p>予備調査・現地調査の確認・削除</p>
	</a>
	<a href="<?= e(url('account.admin.survey')) ?>" class="tile">
		<h2><i class="fa-solid fa-camera"></i> 現地調査管理</h2>
		<p>現地調査の一覧・削除</p>
	</a>
	<a href="<?= e(url('account.admin.comment')) ?>" class="tile">
		<h2><i class="fa-solid fa-comments"></i> コメント管理</h2>
		<p>コメントの一覧・削除</p>
	</a>
	<a href="<?= e(url('account.admin.mode')) ?>" class="tile">
		<h2><i class="fa-solid fa-wrench"></i> モード切替</h2>
		<p>このサイトのモード切替</p>
	</a>
	<a href="<?= e(url('account.admin.contact')) ?>" class="tile">
		<h2><i class="fa-solid fa-envelope"></i> 問い合わせ一覧</h2>
		<p>お問い合わせフォームの内容確認</p>
	</a>
	<a href="<?= e(url('account.admin.point')) ?>" class="tile">
		<h2><i class="fa-solid fa-coins"></i> ポイント履歴管理</h2>
		<p>ポイント履歴の集計・古いデータの削除</p>
	</a>
	<a href="<?= e(url('account.admin.report-user')) ?>" class="tile">
		<h2><i class="fa-solid fa-flag"></i> ユーザー報告</h2>
		<p>ユーザーからの報告の確認・削除</p>
	</a>
</div>
