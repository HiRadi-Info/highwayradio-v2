<?php
declare(strict_types=1);

/**
 * ポイント履歴管理（V1 src/router/Account/Admin.php point）。
 *
 * @var int $total
 * @var int $old
 * @var string $old_date
 * @var bool $cleanup_enabled
 * @var list<array{label:string,cnt:int,sum:int}> $rows
 */
?>
<a href="<?= e(url('account.admin')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<div class="detail-section">
	<h2><i class="fa-solid fa-coins"></i> ポイント履歴</h2>
	<p>
		全履歴: <strong><?= (int) $total ?></strong> 件<br>
		<?= e($old_date) ?> より前（1か月以上前）: <strong><?= (int) $old ?></strong> 件
	</p>
	<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> 1か月より前のポイント履歴を削除します。この操作は<strong>取り消せません</strong>。</div>
	<button class="btn red" id="point-cleanup" data-count="<?= (int) $old ?>"<?= $cleanup_enabled ? '' : ' disabled' ?>><i class="fa-solid fa-trash-can"></i> 1か月より前の履歴を削除</button>
</div>
<div class="detail-section">
	<h2><i class="fa-solid fa-chart-simple"></i> 種類別集計</h2>
	<div class="table-container">
		<table>
			<thead>
				<tr>
					<th>種類</th>
					<th>件数</th>
					<th>合計ポイント</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($rows as $row): ?>
				<tr>
					<td><?= e($row['label']) ?></td>
					<td><?= (int) $row['cnt'] ?>件</td>
					<td><?= (int) $row['sum'] ?></td>
				</tr>
				<?php endforeach; ?>
				<?php if ($rows === []): ?>
				<tr><td colspan="3">ポイント履歴はまだありません。</td></tr>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
