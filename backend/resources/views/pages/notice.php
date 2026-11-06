<?php
declare(strict_types=1);

/**
 * お知らせ一覧（V1 src/router/Notice.php を移植）
 *
 * @var array<int,array<string,mixed>> $notices CONTRACT §6.9
 * @var string $base
 */
$notices = is_array($notices ?? null) ? $notices : [];
?>
			<a href="<?= e($base !== '' ? $base . '/' : '/') ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
			<hr>
			<div class="notice-display" data-for="normal">
<?php if ($notices === []): ?>
				<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> お知らせはありません。</div>
<?php else: ?>
<?php foreach ($notices as $notice): ?>
				<div class="notice-item cursor-default" data-notice-id="<?= e($notice['id'] ?? '') ?>">
					<h3><?= e($notice['title'] ?? '') ?></h3>
					<p><?= e($notice['type_label'] ?? '') ?></p>
					<small><?= e($notice['date'] ?? '') ?></small>
					<div class="notice-body"><?= raw_html((string) ($notice['html'] ?? '')) ?></div>
				</div>
<?php endforeach; ?>
<?php endif; ?>
			</div>
