<?php
declare(strict_types=1);

/**
 * 放送局管理（V1 src/router/Account/Admin.php check）。
 *
 * @var string $search
 * @var string $sort
 * @var string $order
 * @var string $status_filter
 * @var list<array{value:string,label:string,selected:bool}> $status_options
 * @var string $query_string
 * @var list<array<string,mixed>> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<form class="search-form" method="GET">
	<input type="hidden" name="sort" value="<?= e($sort) ?>">
	<input type="hidden" name="order" value="<?= e($order) ?>">
	<input type="text" name="search" class="input" placeholder="局名・道路名・管理会社で検索..." value="<?= e($search) ?>">
	<select name="status">
		<?php foreach ($status_options as $option): ?>
		<option value="<?= e($option['value']) ?>"<?= $option['selected'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
		<?php endforeach; ?>
	</select>
	<button class="btn blue"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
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
				<th>局名</th>
				<th>道路</th>
				<th>状態</th>
				<th>データ</th>
				<th>更新日</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $s): ?>
			<tr>
				<td data-click-alert="<?= e($s['id']) ?>">[表示]</td>
				<td><a href="<?= e($s['detail_url']) ?>"><?= e($s['name']) ?></a></td>
				<td><span class="auto-img"><img src="<?= e($s['numbering_url']) ?>"> <?= e($s['road_name']) ?></span></td>
				<td><?= raw_html($s['status_html']) ?></td>
				<td><?= raw_html($s['data_html']) ?></td>
				<td><?= e($s['updated_at']) ?></td>
				<td>
					<a href="<?= e($base) ?>/account/check/edit?id=<?= e(rawurlencode($s['id'])) ?>" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
					<button class="btn small red" data-check-delete="<?= e($s['id']) ?>" data-check-name="<?= e($s['name']) ?>"><i class="fa-solid fa-trash"></i> 削除</button>
				</td>
			</tr>
			<?php endforeach; ?>
			<?php if ($rows === []): ?>
			<tr><td colspan="7">該当する放送局が見つかりません。</td></tr>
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
