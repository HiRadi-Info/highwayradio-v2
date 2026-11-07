<?php
declare(strict_types=1);

/**
 * ユーザー管理（V1 src/router/Account/Admin.php users）。
 *
 * @var string $search
 * @var string $sort
 * @var string $order
 * @var string $query_string
 * @var list<array<string,mixed>> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<form class="search-form" method="GET">
	<input type="hidden" name="sort" value="<?= e($sort) ?>">
	<input type="hidden" name="order" value="<?= e($order) ?>">
	<input type="text" name="search" class="input" placeholder="名前・ID・メールで検索..." value="<?= e($search) ?>">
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
				<th>ユーザーID</th>
				<th>名前</th>
				<th>メール</th>
				<th>ポイント</th>
				<th>役職</th>
				<th>状態</th>
				<th>最終ログイン</th>
				<th>作成日</th>
				<th>操作</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $u): ?>
			<tr>
				<td data-click-alert="<?= e($u['id']) ?>">[表示]</td>
				<td><?= e($u['user_id']) ?></td>
				<td><a href="<?= e($u['user_url']) ?>"><?= e($u['name']) ?></a></td>
				<td><?= e($u['email']) ?></td>
				<td><?= (int) $u['point'] ?></td>
				<td><i class="fa-solid <?= e($u['role_icon']) ?>"></i> <?= e($u['role_label']) ?></td>
				<td><?= raw_html($u['status_html']) ?></td>
				<td><?= e($u['last_login']) ?></td>
				<td><?= e($u['created_at']) ?></td>
				<td>
					<a href="<?= e($u['edit_url']) ?>" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
<?= partial('pages/account/admin/_pagination', [
	'query_string' => $query_string,
	'page' => $page,
	'total_pages' => $total_pages,
	'total' => $total,
]) ?>
