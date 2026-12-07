<?php
declare(strict_types=1);

/**
 * 新規登録ページ本文（V1 Router\Account\Signup 相当）。
 *
 * @var string $base
 * @var string $turnstile_sitekey
 */
?>
<a href="<?= e($base . '/account/login') ?>" class="btn" data-back-btn="<?= e($base . '/account/login') ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<div class="auth-wrap">
	<div class="auth-blob auth-blob-1"></div>
	<div class="auth-blob auth-blob-2"></div>
	<div class="auth-blob auth-blob-3"></div>
	<div class="auth-card">
		<div class="auth-card-head">
			<?= ti_icon('user-plus') ?>
			<h2>新規登録</h2>
			<p><span class="logo-text"></span> アカウントに登録する事項を入力してください。</p>
			<small><a href="<?= e($base . '/account/benefits') ?>">アカウントになるとできることはこちら</a></small>
		</div>
		<small>※ ユーザーIDは登録すると二度と変更できません。</small>
		<form class="signup-form">
			<div class="input-group">
				<label for="user">ユーザー名</label>
				<input type="text" class="input" id="user" autocomplete="username" required>
			</div>
			<div class="input-group">
				<label for="id">ユーザーID</label>
				<input type="text" class="input" id="id" required>
			</div>
			<div class="input-group">
				<label for="email">メールアドレス</label>
				<input type="email" class="input" id="email" autocomplete="email" required>
			</div>
			<div class="input-group">
				<label for="password">パスワード</label>
				<input type="password" class="input" id="password" autocomplete="new-password" required>
			</div>
			<div class="input-group">
				<label for="password2">パスワード (確認)</label>
				<input type="password" class="input" id="password2" autocomplete="new-password" required>
			</div>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<p>
				登録した場合、<a href="<?= e($base . '/terms') ?>" target="_blank">利用規約</a>と<a href="<?= e($base . '/privacy') ?>" target="_blank">プライバシーポリシー</a>に<strong>同意したこと</strong>になります。
			</p>
			<button class="btn blue"><?= ti_icon('user-plus') ?> 登録</button>
		</form>
	</div>
</div>
