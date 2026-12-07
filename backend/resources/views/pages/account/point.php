<?php
declare(strict_types=1);

/**
 * ポイント管理（V1 src/router/Account/Point.php の本文を移行）。
 *
 * @var list<array{date:string,type:string,amount:string,point:int}> $logs
 * @var int $current_point
 */
?>
		<a href="<?= e(url('account')) ?>" class="btn" data-back-btn="<?= e(url('account')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
		<hr>
		<p>現在のポイント: <strong><?= (int) $current_point ?></strong></p>
		<h2>履歴（直近1ヶ月）</h2>
		<button data-btn="print-points" class="btn dark">発行して印刷</button>
		<div class="table-container">
			<table>
				<thead>
					<tr>
						<th>日時</th>
						<th>種類</th>
						<th>増減</th>
						<th>残高</th>
					</tr>
				</thead>
				<tbody>
<?php if ($logs === []): ?>
					<tr><td colspan="4">最近のポイント履歴はありません。</td></tr>
<?php else: ?>
<?php foreach ($logs as $log): ?>
					<tr>
						<td><?= e($log['date']) ?></td>
						<td><?= e($log['type']) ?></td>
						<td class="text-right"><strong><?= e($log['amount']) ?></strong></td>
						<td class="text-right"><?= (int) $log['point'] ?></td>
					</tr>
<?php endforeach; ?>
<?php endif; ?>
				</tbody>
			</table>
		</div>
		<h2>ポイントの貯め方</h2>
		<ul>
			<li>予備調査の新規作成: +5pt</li>
			<li>予備調査の編集: +3pt</li>
			<li>現地調査の新規作成: +6pt</li>
			<li>現地調査の編集: +4pt</li>
			<li>データの問題報告: +3pt</li>
		</ul>
