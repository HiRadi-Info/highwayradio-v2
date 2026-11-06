<?php
declare(strict_types=1);

/**
 * お知らせ1件（CONTRACT §6.0 noticeItem）
 *
 * @var array<string,mixed> $notice
 */
$notice = is_array($notice ?? null) ? $notice : [];
$noticeId = (string) ($notice['id'] ?? '');
$noticeUrl = (string) ($notice['url'] ?? '');
?>
				<div class="notice-item"<?php if ($noticeId !== ''): ?> data-notice-open="<?= e($noticeId) ?>"<?php endif; ?><?php if ($noticeUrl !== ''): ?> data-notice-url="<?= e($noticeUrl) ?>"<?php endif; ?>>
					<h3><?= e($notice['title'] ?? '') ?></h3>
					<p><?= e($notice['type_label'] ?? '') ?></p>
					<small><?= e($notice['date'] ?? '') ?></small>
				</div>
