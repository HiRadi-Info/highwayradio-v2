<?php
declare(strict_types=1);

/**
 * トップページ「その他」リンク集（ログイン前後で共通）。
 *
 * @var string $base
 */
?>
			<h2>その他</h2>
			<div class="tile-container">
				<a href="<?= e($base."/app/windows") ?>" class="tile">
					<h3><?= ti_icon("brand-windows") ?> Windows アプリの入手</h3>
					<p>ダウンロードページ</p>
				</a>
				<a href="<?= e($base."/web/numbering") ?>" class="tile">
					<h3>ナンバリングジェネレーター</h3>
					<p>国道、都道府県道、高速道路のナンバリングを生成</p>
				</a>
				<a href="<?= e($base."/discord") ?>" class="tile">
					<h3><?= ti_icon("brand-discord") ?> Discord</h3>
					<p>鯖に入りたい？ここから！<br>雑談でもなんでも～</p>
				</a>
				<a href="https://twitter.com/highway_1620" target="_blank" rel="noopener noreferrer" class="tile">
					<h3><?= ti_icon("brand-twitter") ?> Twitter</h3>
					<p><strong>公式アカウント</strong>です。</p>
				</a>
				<a href="<?= e($base."/app/mobile/") ?>" target="_blank" rel="noopener noreferrer" class="tile">
					<h3><?= ti_icon("map-2") ?> ハイウェイラジオ 受信マップ</h3>
					<p>スマホ向けPWA。GPS計測・現在地周辺の受信区間・オフライン対応</p>
				</a>
				<a href="<?= e("https://status.highwayradio.f5.si/") ?>" target="_blank" rel="noopener noreferrer" class="tile">
					<h3><?= ti_icon("chart-line") ?> ステータスページ</h3>
					<p>サイトや画像サーバーなどのステータスを確認</p>
				</a>
			</div>
