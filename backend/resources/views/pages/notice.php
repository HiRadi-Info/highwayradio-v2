<?php
declare(strict_types=1);

/**
 * @var array<int,array<string,mixed>> $notices
 * @var string $base
 */
$notices = is_array($notices ?? null) ? $notices : [];
?>
			<a href="<?= e($base !== '' ? $base . '/' : '/') ?>" class="btn" data-back-btn="<?= e($base !== '' ? $base . '/' : '/') ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
			<hr>
			<div class="notice-display notice-list" data-for="normal">
<?php if ($notices === []): ?>
				<div class="alert2 info"><?= ti_icon('info-circle') ?> お知らせはありません。</div>
<?php else: ?>
<?php foreach ($notices as $notice): ?>
<?= partial('components/notice-item', ['notice' => $notice]) ?>
<?php endforeach; ?>
<?php endif; ?>
			</div>
