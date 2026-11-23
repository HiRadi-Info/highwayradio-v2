<?php
declare(strict_types=1);

/**
 * トップページ「情報板」（ログイン前後で共通。中身は JS が描画する）。
 */
?>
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
