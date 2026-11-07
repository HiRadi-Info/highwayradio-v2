<?php
declare(strict_types = 1);
namespace Router\Account;

class Totp {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect(false);
		if(($_SESSION["totp_verified"] ?? null) !== false) {
			\header("Location: {$base}/account");
			exit;
		}
		return ["アカウント - 二要素認証",false,<<<HTML
		<form class="totp-form">
			<label for="code">6桁のコード</label>
			<input type="text" id="code" class="input" pattern="\d{6}" maxlength="6" inputmode="numeric" required autofocus>
			<button><i class="fa-solid fa-check"></i> 認証</button>
		</form>
		HTML];
	}
}