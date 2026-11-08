<?php
declare(strict_types=1);

/**
 * ヘッダー（V1 index.php の <header> を移植）
 * ナビ7項目は V1 と同じ。通知ベルはログイン機能が無いため出さない。
 *
 * @var string $base
 */

$navItems = [
	['path' => '/', 'icon' => 'fa-house', 'label' => 'Top', 'label_html' => '<span class="sp">Top</span>'],
	['path' => '/about-site', 'icon' => 'fa-circle-info', 'label' => 'このサイトについて', 'label_html' => '<span class="sp">このサイトについて</span>'],
	['path' => '/map', 'icon' => 'fa-map-location-dot', 'label' => '放送マップ', 'label_html' => '放送マップ'],
	['path' => '/search', 'icon' => 'fa-magnifying-glass', 'label' => '検索', 'label_html' => '検索'],
	['path' => '/docs', 'icon' => 'fa-file-lines', 'label' => '資料', 'label_html' => '資料'],
	['path' => '/link', 'icon' => 'fa-link', 'label' => '相互リンク', 'label_html' => '相互リンク'],
	['path' => '/contact', 'icon' => 'fa-envelope', 'label' => 'お問い合わせ', 'label_html' => 'お問い合わせ'],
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
								<a href="<?= e($base . $item['path']) ?>" class="<?= e(nav_active($item['path'])) ?>" aria-label="<?= e($item['label']) ?>"><i class="fa-solid <?= e($item['icon']) ?>"></i> <?= $item['label_html'] ?></a>
							</li>
							<?php endforeach; ?>
							<li>
								<button class="cursor-pointer" data-btn="actMenu" aria-label="アカウントメニュー"><i class="fa-solid fa-user"></i> <span class="sp">アカウント</span></button>
							</li>
							<li>
								<button class="cursor-pointer" data-btn="settingMenu" aria-label="設定"><i class="fa-solid fa-gear"></i> <span class="sp">設定</span></button>
							</li>
						</ul>
					</nav>
				</div>
			</header>
