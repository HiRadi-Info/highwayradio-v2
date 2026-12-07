<?php
declare(strict_types=1);

/**
 * お知らせ管理（V1 src/router/Account/Notice/Admin.php default）。
 *
 * @var list<array<string,mixed>> $rows
 * @var string $add_url
 */
?>
<a href="<?= e($base) ?>/account" class="btn" data-back-btn="<?= e($base) ?>/account"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<a href="<?= e($add_url) ?>" class="btn blue"><?= ti_icon('plus') ?> 新規作成</a>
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
					<a href="<?= e($notice['edit_url']) ?>" class="btn small"><?= ti_icon('pencil') ?> 編集</a>
<?php if (!empty($notice['can_delete'])): ?>
					<button class="btn small red" data-btn="delete-notice" data-id="<?= e($notice['id']) ?>" data-title="<?= e($notice['title']) ?>"><?= ti_icon('trash') ?> 削除</button>
<?php else: ?>
					<button class="btn small gray" type="button" disabled title="作成者のみ削除できます"><?= ti_icon('lock') ?> 削除</button>
<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
