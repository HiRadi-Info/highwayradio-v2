<?php
declare(strict_types=1);

/**
 * アカウントページ共通シェル（V1 src/router/Account/Info.php の layout() 相当）。
 *
 * @var string $active 現在のメニューキー（home / edit / security / login-history / graph / notifications / favorites）
 * @var string $account_user_id 外部 user_id（生値）
 * @var string $account_content 右パネルの HTML（信頼済み）
 */
$menu = [
	['account.info', 'home', 'ホーム', 'home'],
	['account.info.edit', 'user-edit', 'プロフィール編集', 'edit'],
	['account.info.security', 'shield-half', 'セキュリティ', 'security'],
	['account.info.login-history', 'history', 'ログイン情報', 'login-history'],
	['account.info.graph', 'chart-column', '貢献度', 'graph'],
	['account.info.notifications', 'bell', '通知', 'notifications'],
	['account.info.favorites', 'star', 'お気に入り', 'favorites'],
];
?>
<a href="<?= e(url('account')) ?>" class="btn"><?= ti_icon('arrow-left') ?> 戻る</a>
<div class="account-container">
	<nav class="account-sidebar">
		<input type="checkbox" id="account-menu-toggle" class="account-menu-toggle" hidden>
		<label for="account-menu-toggle" class="account-menu-toggle-label" aria-label="メニュー一覧"><?= ti_icon('list') ?> アカウントメニュー<?= ti_icon('chevron-down', 'account-menu-chev') ?></label>
		<div class="account-menu-body">
			<?php foreach ($menu as [$routeName, $icon, $label, $key]): ?>
			<a href="<?= e(url($routeName)) ?>" class="account-nav-item<?= $active === $key ? ' active' : '' ?>"><?= ti_icon((string) $icon) ?> <?= e($label) ?></a>
			<?php endforeach; ?>
			<hr class="account-sidebar-divider">
			<a href="<?= e(url('user', ['user_id' => $account_user_id])) ?>" class="account-nav-item external" target="_blank" rel="noopener"><?= ti_icon('eye') ?> プロフィールを確認<?= ti_icon('external-link') ?></a>
		</div>
	</nav>
	<div class="account-panel">
		<?= raw_html($account_content) ?>
	</div>
</div>
