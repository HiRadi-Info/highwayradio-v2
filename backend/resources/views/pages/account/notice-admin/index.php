<?php
declare(strict_types=1);

/**
 * お知らせ管理（V1 src/router/Account/Notice/Admin.php default）。
 *
 * @var list<array<string,mixed>> $rows
 * @var string $add_url
 */
?>
<a href="<?= e($base) ?>/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<a href="<?= e($add_url) ?>" class="btn blue"><i class="fa-solid fa-plus"></i> 新規作成</a>
<div class="table-container">
	<table>
		<thead>
			<tr>
				<th>種類</th>
				<th>対象</th>
				<th>タイトル</th>
				<th>更新日</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $notice): ?>
			<tr>
				<td><?= e($notice['type_label']) ?></td>
				<td><?= raw_html($notice['for_html']) ?></td>
				<td><?= e($notice['title']) ?></td>
				<td><?= e($notice['updated_at']) ?></td>
				<td>
					<a href="<?= e($notice['edit_url']) ?>" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
					<button class="btn small red" data-btn="delete-notice" data-id="<?= e($notice['id']) ?>" data-title="<?= e($notice['title']) ?>"><i class="fa-solid fa-trash"></i> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
