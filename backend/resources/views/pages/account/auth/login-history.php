<?php
declare(strict_types=1);

/**
 * /account/info/login-history 本文（V1 Router\Account\Info\LoginHistory 相当）。
 *
 * @var list<array<string,mixed>> $history
 */
?>
<h2 class="account-page-title"><?= ti_icon('history') ?> ログイン情報</h2>
<?php if ($history === []): ?>
<div class="alert2 info"><?= ti_icon('info-circle') ?> まだログイン履歴がありません。</div>
<?php else: ?>
<p class="section-desc">このアカウントにログインした IP アドレスと端末情報（User-Agent）の履歴です。直近50件まで記録されます。</p>
<div class="table-container">
	<table>
		<thead>
			<tr>
				<th>端末 / ブラウザ</th>
				<th>IPアドレス</th>
				<th>初回ログイン</th>
				<th>最終ログイン</th>
				<th class="text-right">回数</th>
			</tr>
		</thead>
		<tbody>
<?php foreach ($history as $row): ?>
			<tr>
				<td>
					<?= ti_icon((string) $row['browser_icon']) ?>
					<?= ti_icon((string) $row['os_icon']) ?>
					&nbsp;<?= e($row['browser_label']) ?> / <?= e($row['os_label']) ?>
					<br><small class="login-ua" title="<?= e($row['user_agent']) ?>"><?= e($row['user_agent']) ?></small>
				</td>
				<td><code><?= e($row['ip']) ?></code></td>
				<td><?= e($row['first']) ?></td>
				<td><?= e($row['last']) ?></td>
				<td class="text-right"><?= (int) $row['count'] ?>回</td>
			</tr>
<?php endforeach; ?>
		</tbody>
	</table>
</div>
<?php endif; ?>
