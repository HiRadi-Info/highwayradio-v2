<?php
declare(strict_types=1);

/**
 * @var array<string,mixed> $notice
 */
$notice = is_array($notice ?? null) ? $notice : [];
$noticeId = (string) ($notice['id'] ?? '');
$noticeUrl = (string) ($notice['url'] ?? '');
if ($noticeUrl === '') {
	$noticeUrl = $noticeId !== '' ? url('notice.show', ['id' => $noticeId]) : url('notice');
}
?>
				<a class="notice-item" href="<?= e($noticeUrl) ?>"<?php if ($noticeId !== ''): ?> data-notice-id="<?= e($noticeId) ?>"<?php endif; ?>>
					<h3><?= e($notice['title'] ?? '') ?></h3>
					<p><?= e($notice['type_label'] ?? '') ?></p>
					<small><?= e($notice['date'] ?? '') ?></small>
				</a>
