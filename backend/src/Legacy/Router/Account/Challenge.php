<?php
declare(strict_types = 1);
namespace Router\Account;

/**
 * 重要操作の前の本人確認（再認証 / sudo）
 * パスワード＋TOTP、またはパスキーで認証し、15分間 sudo を発行する
 */
class Challenge {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect(false);
		$user = \accountInfo(true);
		if(!$user) {
			\header("Location: {$base}/account/login");
			exit;
		}
		if(\sudoValid("about_edit")) {
			\header("Location: ".\sudoReturnPath());
			exit;
		}
		$hasTotp = \trim((string)($user["totp_secret"] ?? "")) !== "";
		$hasPasskey = false;
		try {
			$pdo = \DB::getInstance("highwayradio_act");
			$stmt = $pdo->prepare("SELECT COUNT(*) FROM authn WHERE user = ?");
			$stmt->execute([$user["id"]]);
			$hasPasskey = (int)$stmt->fetchColumn() > 0;
		} catch(\Throwable $e) {
			\error_log("challenge passkey check: ".$e->getMessage());
		}
		$lockedUntil = (int)($_SESSION["sudo_locked_until"] ?? 0);
		$lockHtml = "";
		if($lockedUntil > \time()) {
			$remain = (int)\ceil(($lockedUntil - \time()) / 60);
			$lockHtml = '<div class="alert2 error"><i class="fa-solid fa-lock"></i> 試行回数の上限に達しました。約'.$remain.'分後にもう一度お試しください。</div>';
		}
		$totpHtml = "";
		if($hasTotp) {
			$totpHtml = <<<HTML
			<div class="input-group">
				<label for="code">認証コード（6桁）</label>
				<input type="text" class="input" id="code" pattern="\d{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="123456">
			</div>
			HTML;
		}
		$passkeyHtml = "";
		if($hasPasskey) {
			$passkeyHtml = <<<HTML
			<div class="challenge-sep"><span>または</span></div>
			<button type="button" class="btn outline blue challenge-passkey"><i class="fa-solid fa-key"></i> パスキーで認証</button>
			HTML;
		}
		$name = $user["name"];
		return ["アカウント - 本人確認",false,<<<HTML
		<div class="auth-wrap">
			<div class="auth-blob auth-blob-1"></div>
			<div class="auth-blob auth-blob-2"></div>
			<div class="auth-blob auth-blob-3"></div>
			<div class="auth-card">
				<div class="auth-card-head">
					<i class="fa-solid fa-shield-halved"></i>
					<h2>本人確認</h2>
					<p><span>{$name}</span> さん、「ハイウェイラジオとは」は重要なコンテンツのため、編集の前に本人確認をお願いします。<br><small>認証後15分間、編集と保存ができます。</small></p>
				</div>
				{$lockHtml}
				<form class="challenge-form">
					<div class="input-group">
						<label for="password">パスワード</label>
						<input type="password" class="input" id="password" autocomplete="current-password" required>
					</div>
					{$totpHtml}
					<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
					<button class="btn blue challenge-submit"><i class="fa-solid fa-check"></i> 認証する</button>
					{$passkeyHtml}
				</form>
				<p class="challenge-note"><i class="fa-solid fa-circle-info"></i> パスキーを登録していない場合、パスワード（＋二要素認証を設定済みなら認証コード）で認証してください。</p>
			</div>
		</div>
		<style>
			.challenge-sep { display: flex; align-items: center; gap: 10px; margin: 14px 0; color: #888; font-size: 12px; }
			.challenge-sep::before,.challenge-sep::after { content: ""; flex: 1; height: 1px; background: currentColor; opacity: .3; }
			.challenge-form .cf-turnstile { margin: 10px 0; }
			.challenge-form .btn { width: 100%; margin-top: 6px; }
			.challenge-note { margin-top: 14px; font-size: 12px; opacity: .8; }
			.challenge-form .input-group { margin-bottom: 10px; }
		</style>
		HTML];
	}
}
