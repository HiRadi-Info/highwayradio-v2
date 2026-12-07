<?php
declare(strict_types=1);

/**
 * コメント管理（V1 src/router/Account/Admin.php comment）。
 *
 * @var string $search
 * @var string $sort
 * @var string $order
 * @var string $query_string
 * @var list<array<string,mixed>> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn" data-back-btn="<?= e(url('account.admin')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<form class="search-form" method="GET">
	<input type="hidden" name="sort" value="<?= e($sort) ?>">
	<input type="hidden" name="order" value="<?= e($order) ?>">
	<input type="text" name="search" class="input" placeholder="コメント内容・名前で検索..." value="<?= e($search) ?>">
	<button class="btn blue"><?= ti_icon('search') ?> 検索</button>
</form>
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
				<th>ID</th>
				<th>放送局</th>
				<th>ユーザー</th>
				<th>コメント名</th>
				<th>内容</th>
				<th>投稿日</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $c): ?>
			<tr>
				<td data-click-alert="<?= e($c['id']) ?>">[表示]</td>
				<td><a href="<?= e($c['station_url']) ?>"><?= e($c['station_name']) ?></a></td>
				<td><?php if ($c['user_url'] !== ''): ?><a href="<?= e($c['user_url']) ?>"><?= e($c['user_name']) ?></a><?php else: ?><small>非公開ユーザー</small><?php endif; ?></td>
				<td><?= e($c['name']) ?></td>
				<td><?= e($c['content_preview']) ?></td>
				<td><?= e($c['updated_at']) ?></td>
				<td>
					<button class="btn small red" data-comment-delete="<?= e($c['id']) ?>" data-comment-name="<?= e($c['name']) ?>"><?= ti_icon('trash') ?> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
			<?php if ($rows === []): ?>
			<tr><td colspan="7">該当するコメントが見つかりません。</td></tr>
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
