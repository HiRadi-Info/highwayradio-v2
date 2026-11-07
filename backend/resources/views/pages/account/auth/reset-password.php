<?php
declare(strict_types=1);

/**
 * パスワードリセットページ本文（V1 Router\Account\ResetPassword 相当）。
 *
 * @var string $base
 * @var string $state request|invalid|form
 * @var string $token
 * @var string $turnstile_sitekey
 */
?>
<div class="auth-wrap">
	<div class="auth-card">
		<div class="auth-card-head">
			<i class="fa-solid fa-key"></i>
			<h2>パスワードリセット</h2>
<?php if ($state === 'request'): ?>
			<p>登録している<strong>ユーザーID / メールアドレス</strong>を入力すると、パスワードリセット用のリンクをメールで送信します。</p>
		</div>
		<form class="reset-password-form" data-type="request">
			<div class="input-group">
				<label for="rp-id">ユーザーID / メールアドレス</label>
				<input type="text" class="input" id="rp-id" autocomplete="username" required>
			</div>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<button class="btn blue"><i class="fa-solid fa-paper-plane"></i> リセットメールを送信</button>
		</form>
		<div class="auth-links">
			<a href="<?= e($base . '/account/login') ?>">ログインへ戻る</a>
		</div>
<?php elseif ($state === 'invalid'): ?>
		</div>
		<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> このリンクは無効か、有効期限が切れています。<br>再度リセットをリクエストしてください。</div>
		<a href="<?= e($base . '/account/reset-password') ?>" class="btn blue" style="margin-top:12px"><i class="fa-solid fa-arrow-rotate-right"></i> 再リクエスト</a>
<?php else: ?>
			<p>新しいパスワードを設定してください。</p>
		</div>
		<form class="reset-password-form" data-type="reset">
			<input type="hidden" name="token" value="<?= e($token) ?>">
			<div class="input-group">
				<label for="rp-pass1">新しいパスワード</label>
				<input type="password" class="input" id="rp-pass1" autocomplete="new-password" required>
			</div>
			<div class="input-group">
				<label for="rp-pass2">新しいパスワード (確認)</label>
				<input type="password" class="input" id="rp-pass2" autocomplete="new-password" required>
			</div>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<button class="btn blue"><i class="fa-solid fa-lock"></i> パスワードを変更</button>
		</form>
<?php endif; ?>
	</div>
</div>
