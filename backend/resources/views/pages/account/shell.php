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
	['account.info', 'fa-solid fa-house', 'ホーム', 'home'],
	['account.info.edit', 'fa-solid fa-user-pen', 'プロフィール編集', 'edit'],
	['account.info.security', 'fa-solid fa-shield-halved', 'セキュリティ', 'security'],
	['account.info.login-history', 'fa-solid fa-clock-rotate-left', 'ログイン情報', 'login-history'],
	['account.info.graph', 'fa-solid fa-chart-column', '貢献度', 'graph'],
	['account.info.notifications', 'fa-solid fa-bell', '通知', 'notifications'],
	['account.info.favorites', 'fa-solid fa-star', 'お気に入り', 'favorites'],
];
?>
<a href="<?= e(url('account')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<div class="account-container">
	<nav class="account-sidebar">
		<input type="checkbox" id="account-menu-toggle" class="account-menu-toggle" hidden>
		<label for="account-menu-toggle" class="account-menu-toggle-label" aria-label="メニュー一覧"><i class="fa-solid fa-list-ul"></i> アカウントメニュー<i class="fa-solid fa-chevron-down account-menu-chev"></i></label>
		<div class="account-menu-body">
			<?php foreach ($menu as [$routeName, $icon, $label, $key]): ?>
			<a href="<?= e(url($routeName)) ?>" class="account-nav-item<?= $active === $key ? ' active' : '' ?>"><i class="<?= e($icon) ?>"></i> <?= e($label) ?></a>
			<?php endforeach; ?>
			<hr class="account-sidebar-divider">
			<a href="<?= e(url('user', ['user_id' => $account_user_id])) ?>" class="account-nav-item external" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> プロフィールを確認<i class="fa-solid fa-arrow-up-right-from-square"></i></a>
		</div>
	</nav>
	<div class="account-panel">
		<?= raw_html($account_content) ?>
	</div>
</div>
