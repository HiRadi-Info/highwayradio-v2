<?php
declare(strict_types=1);

/**
 * ユーザー報告の表示（V1 src/router/Account/Admin.php report/user/view）。
 *
 * @var string|null $error
 * @var string $encoded_name
 * @var array<string,string>|null $report
 * @var string $reason_label
 */
?>
<?php if ($error !== null): ?>
<div class="alert2 error"><?= e($error) ?></div>
<?php else: ?>
<a href="<?= e(url('account.admin.report-user')) ?>" class="btn" data-back-btn="<?= e(url('account.admin.report-user')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<button class="btn small red" data-report-delete="<?= e($encoded_name) ?>" style="margin-left: 8px;"><?= ti_icon('trash') ?> 削除</button>
<hr>
<div class="detail-section">
	<h2><?= ti_icon('flag') ?> ユーザー報告</h2>
	<table>
		<tr><th>報告日時</th><td><?= e($report['date']) ?></td></tr>
		<tr><th>報告者</th><td><a href="<?= e(url('user', ['user_id' => $report['reporter']])) ?>"><?= e($report['reporter']) ?></a> <small>(<?= e($report['reporter_id']) ?>)</small></td></tr>
		<tr><th>対象ユーザー</th><td><a href="<?= e(url('user', ['user_id' => $report['target']])) ?>"><?= e($report['target']) ?></a> <small>(<?= e($report['target_id']) ?>)</small></td></tr>
		<tr><th>理由</th><td><?= e($reason_label) ?></td></tr>
	</table>
	<h3>詳細</h3>
	<p><?= nl2br(e($report['detail']), false) ?></p>
</div>
<?php endif; ?>
