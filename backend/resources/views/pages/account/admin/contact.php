<?php
declare(strict_types=1);

/**
 * 問い合わせ一覧（V1 src/router/Account/Admin.php contact）。
 *
 * @var string $sort
 * @var string $order
 * @var string $query_string
 * @var string $name_arrow
 * @var string $date_arrow
 * @var string $toggle_name_order
 * @var string $toggle_time_order
 * @var list<array<string,mixed>> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn" data-back-btn="<?= e(url('account.admin')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<?= partial('pages/account/admin/_pagination', [
	'query_string' => $query_string,
	'page' => $page,
	'total_pages' => $total_pages,
	'total' => $total,
]) ?>
<div class="table-container">
	<table>
		<thead>
			<tr>
				<th><a href="?sort=name&amp;order=<?= e($toggle_name_order) ?>">タイトル<?= e($name_arrow) ?></a></th>
				<th>名前</th>
				<th>問い合わせ日時</th>
				<th>IP</th>
				<th><a href="?sort=time&amp;order=<?= e($toggle_time_order) ?>">保存日時<?= e($date_arrow) ?></a></th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $file): ?>
			<tr>
				<td><a href="<?= e($file['view_url']) ?>"><?= e($file['name']) ?></a></td>
				<td><?= e($file['contact_name']) ?></td>
				<td><?= e($file['contact_date']) ?></td>
				<td><?= e($file['ip']) ?></td>
				<td><?= e($file['saved_at']) ?></td>
				<td>
					<a href="<?= e($file['view_url']) ?>" class="btn small"><?= ti_icon('eye') ?> 表示</a>
					<button class="btn small red" data-contact-delete="<?= e($file['encoded_name']) ?>"><?= ti_icon('trash') ?> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
			<?php if ($rows === []): ?>
			<tr><td colspan="6">問い合わせはまだありません。</td></tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>
<?= partial('pages/account/admin/_pagination', [
	'query_string' => $query_string,
	'page' => $page,
	'total_pages' => $total_pages,
	'total' => $total,
]) ?>
