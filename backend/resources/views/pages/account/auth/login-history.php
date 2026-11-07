<?php
declare(strict_types=1);

/**
 * /account/info/login-history 本文（V1 Router\Account\Info\LoginHistory 相当）。
 *
 * @var list<array<string,mixed>> $history
 */
?>
<h2 class="account-page-title"><i class="fa-solid fa-clock-rotate-left"></i> ログイン情報</h2>
<?php if ($history === []): ?>
<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> まだログイン履歴がありません。</div>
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
					<i class="<?= e($row['browser_icon']) ?>" title="<?= e($row['browser_label']) ?>"></i>
					<i class="<?= e($row['os_icon']) ?>" title="<?= e($row['os_label']) ?>"></i>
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
