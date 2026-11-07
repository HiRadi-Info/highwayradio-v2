<?php
declare(strict_types = 1);
namespace Router\Account;

class ResetPassword {
	public static function handle(string $base,...$params): array {
		$token = $_GET["token"] ?? "";
		if($token !== "") {
			return self::form($base,$token);
		}
		return ["パスワードリセット",false,<<<HTML
		<div class="auth-wrap">
			<div class="auth-card">
				<div class="auth-card-head">
					<i class="fa-solid fa-key"></i>
					<h2>パスワードリセット</h2>
					<p>登録している<strong>ユーザーID / メールアドレス</strong>を入力すると、パスワードリセット用のリンクをメールで送信します。</p>
				</div>
				<form class="reset-password-form" data-type="request">
					<div class="input-group">
						<label for="rp-id">ユーザーID / メールアドレス</label>
						<input type="text" class="input" id="rp-id" autocomplete="username" required>
					</div>
					<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
					<button class="btn blue"><i class="fa-solid fa-paper-plane"></i> リセットメールを送信</button>
				</form>
				<div class="auth-links">
					<a href="{$base}/account/login">ログインへ戻る</a>
				</div>
			</div>
		</div>
		HTML];
	}

	private static function form(string $base,string $token): array {
		if(!\validateSecurityToken($token,"account_reset")) {
			\http_response_code(400);
			return ["パスワードリセット",false,<<<HTML
			<div class="auth-wrap">
				<div class="auth-card">
					<div class="auth-card-head">
						<i class="fa-solid fa-key"></i>
						<h2>パスワードリセット</h2>
					</div>
					<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> このリンクは無効か、有効期限が切れています。<br>再度リセットをリクエストしてください。</div>
					<a href="{$base}/account/reset-password" class="btn blue" style="margin-top:12px"><i class="fa-solid fa-arrow-rotate-right"></i> 再リクエスト</a>
				</div>
			</div>
			HTML];
		}
		$tokenEsc = \htmlspecialchars($token,ENT_QUOTES,"UTF-8");
		return ["パスワードリセット",false,<<<HTML
		<div class="auth-wrap">
			<div class="auth-card">
				<div class="auth-card-head">
					<i class="fa-solid fa-key"></i>
					<h2>パスワードリセット</h2>
					<p>新しいパスワードを設定してください。</p>
				</div>
				<form class="reset-password-form" data-type="reset">
					<input type="hidden" name="token" value="{$tokenEsc}">
					<div class="input-group">
						<label for="rp-pass1">新しいパスワード</label>
						<input type="password" class="input" id="rp-pass1" autocomplete="new-password" required>
					</div>
					<div class="input-group">
						<label for="rp-pass2">新しいパスワード (確認)</label>
						<input type="password" class="input" id="rp-pass2" autocomplete="new-password" required>
					</div>
					<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
					<button class="btn blue"><i class="fa-solid fa-lock"></i> パスワードを変更</button>
				</form>
			</div>
		</div>
		HTML];
	}
}
