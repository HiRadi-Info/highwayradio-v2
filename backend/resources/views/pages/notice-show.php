<?php
declare(strict_types=1);

/**
 * お知らせ詳細（/notice/{id}）。
 *
 * 本文は NoticePresenter::bodyHtml() でサニタイズ済みの信頼できる HTML。
 *
 * @var array<string,mixed> $notice
 * @var string $back_url
 * @var string $back_label
 */
$notice = is_array($notice ?? null) ? $notice : [];
?>
			<a href="<?= e($back_url ?? '/notice') ?>" class="btn"><?= ti_icon('arrow-left') ?> <?= e($back_label ?? 'お知らせ一覧へ戻る') ?></a>
			<hr>
			<article class="notice-detail">
				<div class="notice-detail-meta">
					<span class="badge data--1"><?= e($notice['for_label'] ?? '') ?></span>
					<span><?= ti_icon('bell') ?> <?= e($notice['type_label'] ?? '') ?></span>
					<small><?= e($notice['date'] ?? '') ?></small>
				</div>
				<div class="notice-body"><?= raw_html((string) ($notice['html'] ?? '')) ?></div>
			</article>
