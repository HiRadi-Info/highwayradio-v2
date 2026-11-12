<?php
declare(strict_types=1);

/**
 * 資料カード（CONTRACT §6.0 docsCard）
 *
 * @var array<string,mixed> $doc
 */
$doc = is_array($doc ?? null) ? $doc : [];
$docUrl = (string) ($doc['url'] ?? '');
$docTitle = (string) ($doc['title'] ?? '');
$excerpt = (string) ($doc['excerpt'] ?? '');
$thumbnailUrl = (string) ($doc['thumbnail_url'] ?? '');
$updatedAt = (string) ($doc['updated_at'] ?? '');
$tags = is_array($doc['tags'] ?? null) ? $doc['tags'] : [];
$authorName = (string) ($doc['author_name'] ?? '');
$editors = is_array($doc['editors'] ?? null) ? $doc['editors'] : [];
$likeCount = (int) ($doc['like_count'] ?? 0);
?>
				<article class="docs-card">
					<a class="docs-card-thumb" href="<?= e($docUrl) ?>" aria-hidden="true" tabindex="-1">
						<?php if ($thumbnailUrl !== ''): ?>
						<img src="<?= e($thumbnailUrl) ?>" alt="" loading="lazy" decoding="async">
						<?php else: ?>
						<span class="docs-card-noimg"><i class="fa-solid fa-file-lines"></i></span>
						<?php endif; ?>
					</a>
					<div class="docs-card-body">
						<h2 class="docs-card-title"><a href="<?= e($docUrl) ?>"><?= e($docTitle) ?></a></h2>
						<p class="docs-card-excerpt"><?= e($excerpt) ?></p>
						<div class="docs-card-tags">
							<?php foreach ($tags as $tag): ?>
							<span class="docs-tag">#<?= e($tag) ?></span>
							<?php endforeach; ?>
						</div>
						<div class="docs-card-meta">
							<span class="docs-card-editors"><?php if ($editors !== []): ?><?= partial('components/edit-avatars', ['editors' => $editors]) ?><?php else: ?><i class="fa-solid fa-user-pen"></i> <?= e($authorName) ?><?php endif; ?></span>
							<span><i class="fa-solid fa-clock-rotate-left"></i> <?= e($updatedAt) ?></span>
							<span class="docs-card-like"><i class="fa-solid fa-heart"></i> <?= e($likeCount) ?></span>
						</div>
					</div>
				</article>
