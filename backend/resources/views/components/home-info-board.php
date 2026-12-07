<?php
declare(strict_types=1);

/**
 * トップページ「情報板」（ログイン前後で共通。中身は JS が描画する）。
 *
 * @var array<int,string> $info_board_titles 管理パネルで設定した見出し（未指定は既定値）
 */
$boardTitles = is_array($info_board_titles ?? null) ? $info_board_titles : [];
$boardTitle = static function (int $index, string $default) use ($boardTitles): string {
	$value = $boardTitles[$index] ?? '';
	return is_string($value) && trim($value) !== '' ? $value : $default;
};
?>
			<h2>情報板</h2>
			<small>どれもフルカラー対応ですが、3色縛りもしているときもあります。</small>
			<div class="tile-container">
				<div class="tile">
					<h2><?= e($boardTitle(1, '更新情報（自動）')) ?></h2>
					<div class="image-stack" data-id="info-1">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2><?= e($boardTitle(2, 'ニュース・障害情報')) ?></h2>
					<div class="image-stack" data-id="info-2">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2><?= e($boardTitle(3, '注意事項')) ?></h2>
					<div class="image-stack" data-id="info-3">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
				<div class="tile">
					<h2><?= e($boardTitle(4, 'その他')) ?></h2>
					<div class="image-stack" data-id="info-4">
						<img src="<?= e(static_url('data/img/C2-info-1.svg')) ?>" alt="背景" class="background">
						<div class="text-overlay">&nbsp;</div>
						<div class="text-overlay-2">&nbsp;</div>
					</div>
				</div>
			</div>
