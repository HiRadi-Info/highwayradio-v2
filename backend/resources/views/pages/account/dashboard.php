<?php
declare(strict_types=1);

/**
 * アカウントダッシュボード（V1 src/router/Account.php の本文を移行）。
 *
 * @var array<string,mixed> $user
 * @var int $role
 * @var bool $is_admin
 * @var bool $is_notice_admin
 * @var int $unread_notice_count
 */
$accountUrl = url('account');
$unreadBadge = '';
if ($unread_notice_count > 0) {
	$unreadBadge = '<span class="tile-badge">' . e($unread_notice_count > 99 ? '99+' : (string) $unread_notice_count) . '</span>';
}
?>
		<p>ようこそ、<span><?= e($user['name']) ?></span>さん！ 現在のポイント: <strong><?= (int) $user['point'] ?></strong></p>
		<div class="tile-container">
			<a href="<?= e($accountUrl . '/survey') ?>" class="tile">
				<h2><i class="fa-solid fa-upload"></i> 現地調査</h2>
				<p>各放送局の調査をアップロード</p>
			</a>
			<a href="<?= e($accountUrl . '/check') ?>" class="tile">
				<h2><i class="fa-solid fa-list-check"></i> 予備調査</h2>
				<p>各放送局の情報を編集</p>
			</a>
			<?php if ($role >= 1): ?>
				<a href="<?= e(url('account.docs')) ?>" class="tile">
					<h2><i class="fa-solid fa-file-lines"></i> 資料編集</h2>
					<p>資料（/docs）の投稿・編集</p>
				</a>
			<?php endif; ?>
			<a href="<?= e(url('account.info')) ?>" class="tile">
				<h2><i class="fa-solid fa-address-card"></i> ユーザー情報</h2>
				<p>アカウントの情報を確認できます。</p>
			</a>
			<a href="<?= e(url('account.point')) ?>" class="tile">
				<h2><i class="fa-solid fa-coins"></i> ポイント管理</h2>
				<p>ポイントの利用明細を確認できます。</p>
			</a>
			<a href="<?= e(url('account.link')) ?>" class="tile">
				<h2><i class="fa-solid fa-link"></i> リンク共有</h2>
				<p>リンクを共有・管理することができます。</p>
			</a>
			<?php if ($is_admin): ?>
				<a href="<?= e($accountUrl . '/admin') ?>" class="tile admin">
					<h2><i class="fa-solid fa-screwdriver-wrench"></i> 管理パネル</h2>
					<p>管理者・モデレーターのみ操作可能</p>
				</a>
			<?php endif; ?>
			<?php if ($is_notice_admin): ?>
				<a href="<?= e($accountUrl . '/notice/admin') ?>" class="tile notice-admin">
					<h2><i class="fa-solid fa-paper-plane"></i> お知らせ管理</h2>
					<p>お知らせや障害情報を投稿できます。</p>
				</a>
			<?php endif; ?>
			<a href="<?= e(url('account.notice')) ?>" class="tile">
				<h2><i class="fa-solid fa-info"></i> お知らせ</h2>
				<p>最新情報やメンテナンスなど</p>
				<?= $unreadBadge ?>
			</a>
			<a href="<?= e(url('account.help')) ?>" class="tile">
				<h2><i class="fa-solid fa-question"></i> ヘルプ</h2>
				<p>困った方はこちらを確認</p>
			</a>
			<button type="button" class="tile logout" data-btn="logout">
				<h2><i class="fa-solid fa-arrow-right-from-bracket"></i> ログアウト</h2>
				<p>またのご利用をお待ちしております。</p>
			</button>
		</div>
