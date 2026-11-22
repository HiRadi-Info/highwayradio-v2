<?php
declare(strict_types=1);

/**
 * 資料個別（V1 src/router/Docs.php の detailPage を移植・読み取り専用）
 *
 * @var array<string,mixed> $doc CONTRACT §6.7
 * @var array<int,array<string,mixed>> $related docsCard[]
 * @var string $base
 */
$doc = is_array($doc ?? null) ? $doc : [];
$related = is_array($related ?? null) ? $related : [];

$docUrl = (string) ($doc['url'] ?? '');
$docHtml = (string) ($doc['html'] ?? '');
$docTocHtml = (string) ($doc['toc_html'] ?? '');
$docTags = is_array($doc['tags'] ?? null) ? $doc['tags'] : [];
$docUpdatedAt = (string) ($doc['updated_at'] ?? '');
$docAuthorName = (string) ($doc['author_name'] ?? '');
$docEditors = is_array($doc['editors'] ?? null) ? $doc['editors'] : [];
$docLikeCount = (int) ($doc['like_count'] ?? 0);
$docThumbnailUrl = (string) ($doc['thumbnail_url'] ?? '');
$docEditUrl = (string) ($doc['edit_url'] ?? '');
$docsRootUrl = $base . '/docs';
?>
<?= raw_html($docTocHtml) ?>
			<div class="docs-detail">
				<p class="docs-breadcrumb"><a href="<?= e($docsRootUrl) ?>" class="btn"><?= ti_icon('arrow-left') ?> 資料一覧</a><?php if ($docEditUrl !== ''): ?> <a href="<?= e($docEditUrl) ?>" class="docs-edit-link"><?= ti_icon('edit') ?> 編集</a><?php endif; ?></p>
				<div class="docs-detail-head">
<?php if ($docThumbnailUrl !== ''): ?>
					<img src="<?= e($docThumbnailUrl) ?>" alt="" loading="lazy" decoding="async">
<?php else: ?>
					<span class="docs-card-noimg"><?= ti_icon('file-text') ?></span>
<?php endif; ?>
					<div class="docs-detail-tags">
<?php foreach ($docTags as $tagName): ?>
						<span class="docs-tag">#<?= e($tagName) ?></span>
<?php endforeach; ?>
					</div>
					<div class="docs-detail-meta">
						<span class="docs-detail-editors"><?= ti_icon('user-edit') ?> <?php if ($docEditors !== []): ?>編集者 <?= partial('components/edit-avatars', ['editors' => $docEditors]) ?><?php else: ?>編集者 <?= e($docAuthorName) ?><?php endif; ?></span>
						<span><?= ti_icon('clock') ?> 更新: <?= e($docUpdatedAt) ?></span>
						<span><?= ti_icon('heart') ?> <?= e($docLikeCount) ?></span>
					</div>
				</div>
				<article class="docs-body">
<?= raw_html($docHtml) ?>
				</article>
			</div>
<?php if ($related !== []): ?>
			<h2>関連資料</h2>
			<div class="docs-cards">
<?php foreach ($related as $relatedDoc): ?>
<?= partial('components/docs-card', ['doc' => $relatedDoc]) ?>
<?php endforeach; ?>
			</div>
<?php endif; ?>
