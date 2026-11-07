<?php
declare(strict_types = 1);
namespace Router\Account;

class Login {
	public static function handle(string $base,...$params): array {
		$loggedIn = \accountCheck(false);
		// 二要素認証が未入力の間はログインページを表示する（/account 側は従来どおり 302 で守られている）
		$totpPending = $loggedIn && (($_SESSION["totp_verified"] ?? null) === false);
		if($loggedIn && !$totpPending) {
			\header("Location: {$base}/account");
			exit;
		}
		$totpNotice = "";
		if($totpPending) {
			$totpNotice = <<<HTML
			<div class="alert2 warning"><i class="fa-solid fa-shield-halved"></i> 二要素認証が未完了です。認証を完了するか、別のアカウントでログインしてください。<br><a href="{$base}/account/totp" class="btn outline blue" style="margin-top:8px;"><i class="fa-solid fa-shield-halved"></i> 認証を完了する</a></div>
			HTML;
		}
		return ["ログイン",false,<<<HTML
		<div class="auth-wrap">
			<div class="auth-blob auth-blob-1"></div>
			<div class="auth-blob auth-blob-2"></div>
			<div class="auth-blob auth-blob-3"></div>
			<div class="auth-card">
				{$totpNotice}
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
					<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
					<button class="btn blue"><i class="fa-solid fa-arrow-right-to-bracket"></i> ログイン</button>
				</form>
				<div class="auth-links">
					<button class="get-authn btn outline blue"><i class="fa-solid fa-key"></i> パスキーを使用する</button>
					<hr>
					<a href="basic-auth">Basic-認証でログインする</a>
					<a href="signup">初めての方は登録から</a>
					<a href="reset-password">パスワードを忘れた場合</a>
					<a href="ban">利用停止確認</a>
					<a href="help#password-lock">パスワードロックされた場合はこちら</a>
				</div>
			</div>
		</div>
		HTML];
	}
}
