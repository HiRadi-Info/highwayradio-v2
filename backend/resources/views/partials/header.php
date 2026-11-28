<?php
declare(strict_types=1);

/**
 * ヘッダー（V1 index.php の <header> を移植）
 * ナビ7項目は V1 と同じ。通知ベルはアカウントログイン中のみ常設する。
 *
 * @var string $base
 */

$navItems = [
	['path' => '/', 'icon' => 'home', 'label' => 'Top', 'label_html' => '<span class="sp">Top</span>'],
	['path' => '/about-site', 'icon' => 'info-circle', 'label' => 'このサイトについて', 'label_html' => '<span class="sp">このサイトについて</span>'],
	['path' => '/map', 'icon' => 'map-2', 'label' => '放送マップ', 'label_html' => '放送マップ'],
	['path' => '/search', 'icon' => 'search', 'label' => '検索', 'label_html' => '検索'],
	['path' => '/docs', 'icon' => 'file-text', 'label' => '資料', 'label_html' => '資料'],
	['path' => '/link', 'icon' => 'link', 'label' => '相互リンク', 'label_html' => '相互リンク'],
	['path' => '/contact', 'icon' => 'mail', 'label' => 'お問い合わせ', 'label_html' => 'お問い合わせ'],
];
?>
			<header>
				<div class="header-inner">
					<div class="logo">
						<a href="<?= e($base !== '' ? $base : '/') ?>">
							<img src="<?= e(static_url('data/img/Header-w400.avif')) ?>" alt="ヘッダー" fetchpriority="high">
						</a>
					</div>
					<button class="hamburger" aria-label="メニュー" aria-expanded="false">
						<span class="hamburger-line"></span>
						<span class="hamburger-line"></span>
						<span class="hamburger-line"></span>
					</button>
					<nav class="navbar">
						<ul class="nav-menu">
							<?php foreach ($navItems as $item): ?>
							<li>
								<a href="<?= e($base . $item['path']) ?>" class="<?= e(nav_active($item['path'])) ?>" aria-label="<?= e($item['label']) ?>"><?= ti_icon((string) $item['icon']) ?> <?= $item['label_html'] ?></a>
							</li>
							<?php endforeach; ?>
<?php if (\App\Support\Auth::id() !== null): ?>
							<li>
								<button class="cursor-pointer notification-bell" data-btn="notificationMenu" aria-label="通知" data-logged-in="1"><?= ti_icon('bell') ?><span class="nav-badge" data-notification-badge hidden>0</span></button>
							</li>
<?php endif; ?>
							<li>
								<button class="cursor-pointer" data-btn="actMenu" aria-label="アカウントメニュー"><?= ti_icon('user') ?> <span class="sp">アカウント</span></button>
							</li>
							<li>
								<button class="cursor-pointer" data-btn="settingMenu" aria-label="設定"><?= ti_icon('settings') ?> <span class="sp">設定</span></button>
							</li>
						</ul>
					</nav>
				</div>
			</header>
