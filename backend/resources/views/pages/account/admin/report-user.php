<?php
declare(strict_types=1);

/**
 * ユーザー報告一覧（V1 src/router/Account/Admin.php report/user）。
 *
 * @var list<array<string,mixed>> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn" data-back-btn="<?= e(url('account.admin')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<div class="table-container">
	<table>
		<thead>
			<tr>
				<th>報告日時</th>
				<th>報告者</th>
				<th>対象ユーザー</th>
				<th>理由</th>
				<th>詳細</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $file): ?>
			<tr>
				<td><?= e($file['date']) ?></td>
				<td><a href="<?= e($file['reporter_url']) ?>"><?= e($file['reporter']) ?></a></td>
				<td><a href="<?= e($file['target_url']) ?>"><?= e($file['target']) ?></a></td>
				<td><?= e($file['reason_label']) ?></td>
				<td><?= e($file['detail_preview']) ?></td>
				<td>
					<a href="<?= e($file['view_url']) ?>" class="btn small"><?= ti_icon('eye') ?> 表示</a>
					<button class="btn small red" data-report-delete="<?= e($file['encoded_name']) ?>"><?= ti_icon('trash') ?> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
			<?php if ($rows === []): ?>
			<tr><td colspan="6">ユーザー報告はまだありません。</td></tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>
