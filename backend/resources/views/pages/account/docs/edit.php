<?php
declare(strict_types=1);

/**
 * 資料編集 - フォーム（V1 conpane 資料アプリのエディタを通常ページへ移植）
 *
 * SSR で初期値を出し、操作は public_html/js/dev/docs-editor.js が /api/docs を呼ぶ。
 *
 * @var array<string,mixed> $doc
 * @var bool $is_new
 * @var string $img_cdn
 * @var string $back_url
 * @var string $base
 */
$doc = is_array($doc ?? null) ? $doc : [];
$images = is_array($doc['images'] ?? null) ? $doc['images'] : [];
$isPublished = (bool) ($doc['is_published'] ?? false);
$publicUrl = (string) ($doc['public_url'] ?? '');
$thumbnail = (string) ($doc['thumbnail'] ?? '');
$tagsText = (string) ($doc['tags_text'] ?? '');
$markdown = (string) ($doc['markdown'] ?? '');
$statusLabel = $isPublished ? '公開中' : '下書き';
$thumbState = $thumbnail !== '' ? 'サムネイル: ' . $thumbnail : 'サムネイル: 未設定（本文の最初の画像を使います）';
?>
<a href="<?= e($back_url) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<div class="docs-editor"
	data-docs-editor
	data-doc-id="<?= e($doc['id'] ?? '') ?>"
	data-status="<?= e($doc['status'] ?? 'draft') ?>"
	data-updated-at="<?= e($doc['updated_at'] ?? '') ?>"
	data-img-cdn="<?= e($img_cdn) ?>"
	data-public-url="<?= e($publicUrl) ?>">
	<div class="docs-editor-head">
		<div class="docs-editor-status-group">
<?php if ($isPublished): ?>
			<span class="docs-badge" data-docs-role="status"><?= e($statusLabel) ?></span>
<?php else: ?>
			<span class="docs-badge docs-badge-draft" data-docs-role="status"><?= e($statusLabel) ?></span>
<?php endif; ?>
			<span class="docs-editor-state" data-docs-role="state"><?= $is_new ? '未保存（新規）' : '更新: ' . e((string) ($doc['updated_at_display'] ?? '')) ?></span>
		</div>
		<div class="docs-editor-actions">
			<a class="btn small" data-docs-role="view-link" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener"<?= $publicUrl === '' ? ' hidden' : '' ?>><i class="fa-solid fa-eye"></i> 表示</a>
			<button type="button" class="btn small" data-docs-act="preview"><i class="fa-solid fa-magnifying-glass"></i> プレビュー</button>
			<button type="button" class="btn small blue" data-docs-act="save"><i class="fa-solid fa-floppy-disk"></i> 保存</button>
			<button type="button" class="btn small blue" data-docs-act="publish"<?= $isPublished ? ' hidden' : '' ?>><i class="fa-solid fa-upload"></i> 公開</button>
			<button type="button" class="btn small" data-docs-act="unpublish"<?= $isPublished ? '' : ' hidden' ?>><i class="fa-solid fa-download"></i> 下書きに戻す</button>
			<button type="button" class="btn small red" data-docs-act="delete"><i class="fa-solid fa-trash"></i> 削除</button>
		</div>
	</div>

	<div class="docs-editor-card">
		<div class="input-group">
			<label for="docsTitle">タイトル（URLになります）</label>
			<input type="text" class="input" id="docsTitle" data-docs-field="title" maxlength="80" value="<?= e($doc['title'] ?? '') ?>" placeholder="例: ハイウェイラジオとは">
		</div>
		<div class="input-group">
			<label for="docsTags">タグ（カンマ区切り・10個まで）</label>
			<input type="text" class="input" id="docsTags" data-docs-field="tags" value="<?= e($tagsText) ?>" placeholder="例: 歴史, 用語">
		</div>
	</div>

	<div class="docs-editor-card">
		<div class="docs-editor-card-head">
			<strong>画像</strong>
			<label class="btn small">
				<i class="fa-solid fa-upload"></i> 画像を追加
				<input type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple hidden data-docs-field="images">
			</label>
		</div>
		<p class="docs-editor-meta" data-docs-role="thumb-state"><?= e($thumbState) ?></p>
		<div class="docs-editor-images" data-docs-role="images">
<?php foreach ($images as $image): ?>
			<div class="docs-editor-image<?= !empty($image['is_thumbnail']) ? ' is-thumb' : '' ?>" data-image-name="<?= e($image['name']) ?>" data-image-url="<?= e($image['url']) ?>">
<?php if (!empty($image['is_thumbnail'])): ?>
				<span class="docs-editor-thumb-badge"><i class="fa-solid fa-image"></i> サムネイル</span>
<?php endif; ?>
				<img src="<?= e($image['url']) ?>" alt="" loading="lazy" decoding="async">
				<div class="docs-editor-image-actions">
					<button type="button" class="btn small" data-docs-insert-image="<?= e($image['name']) ?>">挿入</button>
<?php if (!empty($image['is_thumbnail'])): ?>
					<button type="button" class="btn small" data-docs-unthumb="1">解除</button>
<?php else: ?>
					<button type="button" class="btn small" data-docs-thumb="<?= e($image['name']) ?>">サムネイル</button>
<?php endif; ?>
				</div>
			</div>
<?php endforeach; ?>
		</div>
	</div>

	<div class="docs-editor-toolbar" role="toolbar" aria-label="Markdown ツールバー">
		<button type="button" class="btn small" data-docs-md="## " title="見出し2">H2</button>
		<button type="button" class="btn small" data-docs-md="### " title="見出し3">H3</button>
		<span class="docs-editor-sep"></span>
		<button type="button" class="btn small" data-docs-wrap="**" title="太字">B</button>
		<button type="button" class="btn small" data-docs-wrap="*" title="斜体">I</button>
		<button type="button" class="btn small" data-docs-code="1" title="コード"><i class="fa-solid fa-code"></i></button>
		<span class="docs-editor-sep"></span>
		<button type="button" class="btn small" data-docs-link="1" title="リンク"><i class="fa-solid fa-link"></i></button>
		<button type="button" class="btn small" data-docs-md="- " title="箇条書き"><i class="fa-solid fa-list-ul"></i></button>
		<button type="button" class="btn small" data-docs-md="1. " title="番号付き"><i class="fa-solid fa-list-ol"></i></button>
		<button type="button" class="btn small" data-docs-md="&gt; " title="引用"><i class="fa-solid fa-quote-left"></i></button>
		<button type="button" class="btn small" data-docs-md="---&#10;" title="区切り線"><i class="fa-solid fa-minus"></i></button>
	</div>

	<div class="docs-editor-layout" data-docs-role="layout">
		<div class="docs-editor-pane">
			<textarea class="input docs-editor-area" data-docs-field="markdown" spellcheck="false" placeholder="# 見出し&#10;本文を Markdown で書きます。"><?= e($markdown) ?></textarea>
			<p class="docs-editor-meta docs-editor-count" data-docs-role="count"></p>
		</div>
		<div class="docs-editor-pane docs-editor-preview-pane" data-docs-role="preview" hidden>
			<div class="docs-editor-preview-head"><strong>プレビュー</strong><span class="docs-editor-meta">保存前の表示</span></div>
			<div class="docs-editor-preview docs-body" data-docs-role="preview-body"></div>
		</div>
	</div>
</div>
