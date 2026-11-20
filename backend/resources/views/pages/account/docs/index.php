<?php
declare(strict_types=1);

/**
 * 資料編集 - 一覧（V1 conpane 資料アプリの一覧を通常ページへ移植）
 *
 * @var list<array<string,mixed>> $rows
 * @var string $add_url
 * @var string $public_docs_url
 * @var string $base
 */
$rows = is_array($rows ?? null) ? $rows : [];
?>
<a href="<?= e($base) ?>/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<div class="docs-editor-head">
	<p class="docs-editor-meta">リッチテキスト（WYSIWYG）で資料を書けます。下書きのまま保存し、公開すると <a href="<?= e($public_docs_url) ?>">資料一覧</a> に表示されます。</p>
	<div class="docs-editor-actions">
		<a href="<?= e($public_docs_url) ?>" class="btn"><i class="fa-solid fa-eye"></i> 公開ページ</a>
		<a href="<?= e($add_url) ?>" class="btn blue"><i class="fa-solid fa-plus"></i> 新規作成</a>
	</div>
</div>
<?php if ($rows === []): ?>
<p class="docs-editor-empty"><i class="fa-solid fa-folder-open"></i> まだ資料がありません。「新規作成」から始めてください。</p>
<?php else: ?>
<div class="table-container">
	<table class="docs-editor-list">
		<thead>
			<tr>
				<th>状態</th>
				<th>タイトル</th>
				<th>タグ</th>
				<th>更新日時</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
<?php foreach ($rows as $row): ?>
			<tr>
				<td>
<?php if ($row['is_published']): ?>
					<span class="docs-badge">公開</span>
<?php else: ?>
					<span class="docs-badge docs-badge-draft"><?= e($row['status_label']) ?></span>
<?php endif; ?>
				</td>
				<td><a href="<?= e($row['edit_url']) ?>" class="docs-editor-list-title"><?= e($row['title']) ?></a></td>
				<td>
<?php foreach ($row['tags'] as $tag): ?>
					<span class="docs-tag">#<?= e($tag) ?></span>
<?php endforeach; ?>
				</td>
				<td><?= e($row['updated_at']) ?></td>
				<td class="docs-editor-list-actions">
					<a href="<?= e($row['edit_url']) ?>" class="btn small blue"><i class="fa-solid fa-pen"></i> 編集</a>
<?php if ($row['public_url'] !== ''): ?>
					<a href="<?= e($row['public_url']) ?>" class="btn small" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> 表示</a>
<?php endif; ?>
				</td>
			</tr>
<?php endforeach; ?>
		</tbody>
	</table>
</div>
<?php endif; ?>
