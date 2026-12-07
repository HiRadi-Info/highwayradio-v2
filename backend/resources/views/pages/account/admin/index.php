<?php
declare(strict_types=1);

/** 管理パネル トップ（V1 src/router/Account/Admin.php default）。
 *
 * @var array<string,bool> $badges セクションごとの未閲覧有無
 */
$badges = is_array($badges ?? null) ? $badges : [];
$newBadge = static function (string $section) use ($badges): string {
	return !empty($badges[$section])
		? '<span class="tile-badge is-dot" aria-label="新着があります" title="新着があります"></span>'
		: '';
};
?>
<a href="<?= e($base) ?>/account" class="btn" data-back-btn="<?= e($base) ?>/account"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<div class="tile-container">
	<a href="<?= e(url('account.admin.users')) ?>" class="tile">
		<h2><?= ti_icon('users') ?> ユーザー管理</h2>
		<p>ユーザー一覧・BAN・ロール変更</p>
		<?= $newBadge('users') ?>
	</a>
	<a href="<?= e(url('account.admin.check')) ?>" class="tile">
		<h2><?= ti_icon('map-2') ?> 放送局管理</h2>
		<p>予備調査・現地調査の確認・削除</p>
	</a>
	<a href="<?= e(url('account.admin.survey')) ?>" class="tile">
		<h2><?= ti_icon('camera') ?> 現地調査管理</h2>
		<p>現地調査の一覧・削除</p>
	</a>
	<a href="<?= e(url('account.admin.comment')) ?>" class="tile">
		<h2><?= ti_icon('messages') ?> コメント管理</h2>
		<p>コメントの一覧・削除</p>
	</a>
	<a href="<?= e(url('account.admin.info-panel')) ?>" class="tile">
		<h2><?= ti_icon('news') ?> 情報板カスタマイズ</h2>
		<p>トップページの情報板の内容・見出しを編集</p>
	</a>
	<a href="<?= e(url('account.admin.mode')) ?>" class="tile">
		<h2><?= ti_icon('tool') ?> モード切替</h2>
		<p>このサイトのモード切替</p>
	</a>
	<a href="<?= e(url('account.admin.contact')) ?>" class="tile">
		<h2><?= ti_icon('mail') ?> 問い合わせ一覧</h2>
		<p>お問い合わせフォームの内容確認</p>
		<?= $newBadge('contact') ?>
	</a>
	<a href="<?= e(url('account.admin.point')) ?>" class="tile">
		<h2><?= ti_icon('coins') ?> ポイント履歴管理</h2>
		<p>ポイント履歴の集計・古いデータの削除</p>
	</a>
	<a href="<?= e(url('account.admin.report-user')) ?>" class="tile">
		<h2><?= ti_icon('flag') ?> ユーザー報告</h2>
		<p>ユーザーからの報告の確認・削除</p>
		<?= $newBadge('report_user') ?>
	</a>
</div>
