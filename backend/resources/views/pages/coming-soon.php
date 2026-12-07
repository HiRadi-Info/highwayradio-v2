<?php
declare(strict_types=1);

/**
 * 準備中ページ（ComingSoonController）
 *
 * @var string $feature 機能名
 * @var string $back_url 戻るURL
 * @var string $base
 */
$feature = (string) ($feature ?? 'この機能');
$backUrl = (string) ($back_url ?? '');
if ($backUrl === '') {
	$backUrl = $base !== '' ? $base . '/' : '/';
}
?>
			<div class="alert2 info"><?= ti_icon('info-circle') ?> <?= e($feature) ?> は V2 で準備中です。現在のV1版の機能は順次V2へ移行予定です。</div>
			<p><a href="<?= e($backUrl) ?>" class="btn" data-back-btn="<?= e($backUrl) ?>"><?= ti_icon('arrow-left') ?> 戻る</a></p>
