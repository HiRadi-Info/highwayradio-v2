<?php
declare(strict_types = 1);
namespace Router\Account;

class Signup {
	public static function handle(string $base,...$params): array {
		if(\accountCheck()) {
			\header("Location: {$base}/account");
			exit;
		}
		return ["新規登録",false,<<<HTML
		<a href="{$base}/account/login" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<div class="auth-wrap">
			<div class="auth-blob auth-blob-1"></div>
			<div class="auth-blob auth-blob-2"></div>
			<div class="auth-blob auth-blob-3"></div>
			<div class="auth-card">
				<div class="auth-card-head">
					<i class="fa-solid fa-user-plus"></i>
					<h2>新規登録</h2>
					<p><span class="logo-text"></span> アカウントに登録する事項を入力してください。</p>
					<small><a href="{$base}/account/benefits">アカウントになるとできることはこちら</a></small>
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
					<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
					<p>
						登録した場合、<a href="{$base}/terms" target="_blank">利用規約</a>と<a href="{$base}/privacy" target="_blank">プライバシーポリシー</a>に<strong>同意したこと</strong>になります。
					</p>
					<button class="btn blue"><i class="fa-solid fa-user-plus"></i> 登録</button>
				</form>
			</div>
		</div>
		HTML];
	}
}
