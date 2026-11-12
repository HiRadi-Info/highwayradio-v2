<?php
declare(strict_types=1);

/**
 * トップページ（V1 src/router/Home.php の HTML を移植）
 *
 * @var array<string,mixed>|null $topic 今日のトピック（CONTRACT §6.0 stationTile）
 * @var array<int,array<string,mixed>> $notices 最新3件（CONTRACT §6.0 noticeItem）
 * @var string $base
 */
$topic = is_array($topic ?? null) ? $topic : null;
$notices = is_array($notices ?? null) ? $notices : [];
?>
			<blockquote><strong class="logo-text"></strong>は、日本全国の高速道路で放送されている「ハイウェイラジオ」の情報を、ユーザーの皆さんと一緒に収集して全国制覇を目標にしているサイトです。</blockquote>
<?php if ($topic !== null): ?>
			<h2>今日のトピック！</h2>
<?= partial('components/station-tile', ['station' => $topic, 'show_audio' => false]) ?>
<?php endif; ?>
<?php if ($notices !== []): ?>
			<h2><i class="fa-solid fa-bullhorn"></i> お知らせ</h2>
			<div class="notice-list">
<?php foreach ($notices as $notice): ?>
<?= partial('components/notice-item', ['notice' => $notice]) ?>
<?php endforeach; ?>
			</div>
			<p><a href="<?= e($base . '/notice') ?>" class="btn light"><i class="fa-solid fa-list"></i> すべて見る</a></p>
<?php endif; ?>
			<h2>お願い</h2>
			<div class="alert2 info">
				<h3><i class="fa-solid fa-circle-info"></i> 情報提供のお願い</h3>
				<p>
					現在、全国の放送局の情報を収集しています。<br>
					アカウント登録して、近くの局の情報を追加していただけると幸いです！
				</p>
			</div>
			<a href="<?= e($base . '/account/benefits') ?>" class="tile">
				<h3>アカウントになるとできること</h3>
				<p>「ハイウェイラジオ 情報まとめ」のアカウントサービスに関する説明、概要。</p>
			</a>
			<h2>その他</h2>
			<div class="tile-container">
				<a href="<?= e($base . '/app/windows') ?>" class="tile">
					<h3><i class="fa-brands fa-windows"></i> Windows アプリの入手</h3>
					<p>ダウンロードページ</p>
				</a>
				<a href="<?= e($base . '/web/numbering') ?>" class="tile">
					<h3>ナンバリングジェネレーター</h3>
					<p>国道、都道府県道、高速道路のナンバリングを生成</p>
				</a>
				<a href="<?= e($base . '/discord') ?>" class="tile">
					<h3><i class="fa-brands fa-discord"></i> Discord</h3>
					<p>鯖に入りたい？ここから！<br>雑談でもなんでも～</p>
				</a>
				<a href="https://twitter.com/highway_1620" target="_blank" rel="noopener noreferrer" class="tile">
					<h3><i class="fa-brands fa-twitter"></i> Twitter</h3>
					<p><strong>公式アカウント</strong>です。</p>
				</a>
				<a href="<?= e($base . '/app/mobile/') ?>" target="_blank" rel="noopener noreferrer" class="tile">
					<h3><i class="fa-solid fa-map-location-dot"></i> ハイウェイラジオ 受信マップ</h3>
					<p>スマホ向けPWA。GPS計測・現在地周辺の受信区間・オフライン対応</p>
				</a>
			</div>
			<h2>情報板</h2>
			<small>どれもフルカラー対応ですが、3色縛りもしているときもあります。</small>
			<div class="tile-container">
				<div class="tile">
					<h2>更新情報（自動）</h2>
					<div class="image-stack" data-id="info-1">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2>ニュース・障害情報</h2>
					<div class="image-stack" data-id="info-2">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2>注意事項</h2>
					<div class="image-stack" data-id="info-3">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2>その他</h2>
					<div class="image-stack" data-id="info-4">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
			</div>
