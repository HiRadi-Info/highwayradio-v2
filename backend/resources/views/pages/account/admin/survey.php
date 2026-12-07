<?php
declare(strict_types=1);

/**
 * 現地調査管理（V1 src/router/Account/Admin.php survey）。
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
	<input type="text" name="search" class="input" placeholder="メモで検索..." value="<?= e($search) ?>">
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
				<th>撮影日</th>
				<th>画像</th>
				<th>メモ</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $s): ?>
			<tr>
				<td data-click-alert="<?= e($s['id']) ?>">[表示]</td>
				<td><a href="<?= e($s['station_url']) ?>"><?= e($s['station_name']) ?></a></td>
				<td><a href="<?= e($s['user_url']) ?>"><?= e($s['user_name']) ?></a></td>
				<td><?= e($s['date']) ?></td>
				<td><?= (int) $s['img_count'] ?>枚</td>
				<td><?= e($s['memo']) ?></td>
				<td>
					<a href="<?= e($base) ?>/account/survey/edit?id=<?= e(rawurlencode($s['id'])) ?>" class="btn small"><?= ti_icon('pencil') ?> 編集</a>
					<button class="btn small red" data-survey-delete="<?= e($s['id']) ?>" data-survey-date="<?= e($s['date']) ?>"><?= ti_icon('trash') ?> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
			<?php if ($rows === []): ?>
			<tr><td colspan="7">該当する現地調査が見つかりません。</td></tr>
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
