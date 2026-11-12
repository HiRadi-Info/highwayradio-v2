<?php
declare(strict_types=1);

/**
 * フッター（V1 index.php の <footer> を移植）
 *
 * @var string $base
 */
$currentYear = (string) (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tokyo')))->format('Y');
?>
			<footer>
				<div class="footer-inner">
					<div class="footer-content">
						<h3 class="logo-text"></h3>
						<p>日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。</p>
					</div>
					<ul class="footer-links">
						<li><a href="<?= e($base . '/') ?>">Top</a></li>
						<li><a href="<?= e($base . '/about-site') ?>">このサイトについて</a></li>
						<li><a href="<?= e($base . '/map') ?>">放送マップ</a></li>
						<li><a href="<?= e($base . '/docs') ?>">資料</a></li>
						<li><a href="<?= e($base . '/analyze') ?>">分析</a></li>
						<li><a href="<?= e($base . '/link') ?>">相互リンク</a></li>
						<li><a href="<?= e($base . '/account/benefits') ?>">アカウントの利点</a></li>
					</ul>
					<ul class="footer-links">
						<li><a href="<?= e($base . '/contact') ?>">お問い合わせ</a></li>
						<li><a href="<?= e($base . '/version') ?>">更新履歴</a></li>
						<li><a href="<?= e($base . '/terms') ?>">利用規約</a></li>
						<li><a href="<?= e($base . '/privacy') ?>">プライバシーポリシー</a></li>
						<li><a href="https://highwayradioinfo.statuspage.io" rel="noopener noreferrer" target="_blank">ステータス <i class="fa-solid fa-arrow-up-right-from-square"></i></a></li>
					</ul>
					<ul class="footer-links">
						<li><a href="<?= e($base . '/my') ?>">自己紹介</a></li>
						<li><a href="<?= e($base . '/api-docs') ?>">APIドキュメント</a></li>
						<li><a href="<?= e($base . '/config-site') ?>">サイトの仕様・仕組み</a></li>
					</ul>
					<ul class="footer-links">
						<li><a href="https://jexco.cloudfree.jp/" rel="noopener noreferrer" target="_blank">JEXCO高速（Minecraft高速道路会社） <i class="fa-solid fa-arrow-up-right-from-square"></i></a></li>
					</ul>
					<div class="copyright">
						&copy; 2017-<?= e($currentYear) ?> 𛃤ー / yu-, &copy; 2018-2026 JEXCO, &copy; 2026 ハイウェイラジオ 情報まとめ.<br>
						<i><a href="<?= e($base . '/logo/highway') ?>" class="a-license" data-btn="nexco-license" data-transition="false">各高速道路会社ロゴに関するライセンス情報はこちらから</a></i>
					</div>
				</div>
			</footer>
