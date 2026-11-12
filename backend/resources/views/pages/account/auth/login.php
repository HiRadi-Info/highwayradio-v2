<?php
declare(strict_types=1);

/**
 * ログインページ本文（V1 Router\Account\Login 相当）。
 *
 * @var string $totp_notice_html 信頼済み HTML（コントローラで組み立て）
 * @var string $base
 * @var string $turnstile_sitekey
 */
?>
<div class="auth-wrap">
	<div class="auth-blob auth-blob-1"></div>
	<div class="auth-blob auth-blob-2"></div>
	<div class="auth-blob auth-blob-3"></div>
	<div class="auth-card">
		<?= raw_html($totp_notice_html) ?>
		<div class="auth-card-head">
			<i class="fa-solid fa-tower-broadcast"></i>
			<h2>ログイン</h2>
			<p><span class="logo-text"></span> アカウントにログインする事項を入力してください。</p>
		</div>
		<form class="login-form">
			<div class="input-group">
				<label for="user">ユーザーID / メールアドレス</label>
				<input type="text" class="input" id="user" required>
			</div>
			<div class="input-group">
				<label for="password">パスワード</label>
				<input type="password" class="input" id="password" autocomplete="current-password" required>
			</div>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<button class="btn blue"><i class="fa-solid fa-arrow-right-to-bracket"></i> ログイン</button>
		</form>
		<div class="auth-links">
			<button class="get-authn btn outline blue"><i class="fa-solid fa-key"></i> パスキーを使用する</button>
			<hr>
			<a href="basic-auth" data-turbo="false" data-turbo-prefetch="false">Basic-認証でログインする</a>
			<a href="signup">初めての方は登録から</a>
			<a href="reset-password">パスワードを忘れた場合</a>
			<a href="ban">利用停止確認</a>
			<a href="help#password-lock">パスワードロックされた場合はこちら</a>
		</div>
	</div>
</div>
