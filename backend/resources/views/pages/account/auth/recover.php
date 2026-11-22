<?php
declare(strict_types=1);

/**
 * アカウント復旧ページ本文（V1 Router\Account\Recover 相当）。
 *
 * @var string $base
 * @var string $state invalid|expired|error|already|success
 */
?>
<div class="auth-wrap">
	<div class="auth-card">
		<div class="auth-card-head">
			<?= ti_icon('user-shield') ?>
			<h2>アカウント復旧</h2>
		</div>
<?php if ($state === 'invalid'): ?>
		<div class="alert2 error"><?= ti_icon('circle-x') ?> リンクが不正です。</div>
<?php elseif ($state === 'expired'): ?>
		<div class="alert2 error"><?= ti_icon('circle-x') ?> このリンクは無効か、有効期限が切れています（24時間で無効になります）。</div>
<?php elseif ($state === 'error'): ?>
		<div class="alert2 error"><?= ti_icon('circle-x') ?> 内部エラーが発生しました。時間をおいて再度お試しください。</div>
<?php elseif ($state === 'already'): ?>
		<div class="alert2 info"><?= ti_icon('info-circle') ?> アカウントは既に復旧済みか、一時停止状態ではありません。そのままご利用ください。</div>
		<a href="<?= e($base . '/account/login') ?>" class="btn blue" style="margin-top:12px"><?= ti_icon('login') ?> ログインへ</a>
<?php else: ?>
		<div class="alert2 success"><?= ti_icon('circle-check') ?> アカウントを復旧しました！<br>引き続きご利用いただけます。</div>
		<a href="<?= e($base . '/account/login') ?>" class="btn blue" style="margin-top:12px"><?= ti_icon('login') ?> ログインへ</a>
<?php endif; ?>
	</div>
</div>
