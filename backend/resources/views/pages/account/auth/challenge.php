<?php
declare(strict_types=1);

/**
 * 本人確認（sudo）ページ本文（V1 Router\Account\Challenge 相当）。
 *
 * @var string $user_name
 * @var bool $has_totp
 * @var bool $has_passkey
 * @var int $lock_minutes
 * @var string $turnstile_sitekey
 */
?>
<div class="auth-wrap">
	<div class="auth-blob auth-blob-1"></div>
	<div class="auth-blob auth-blob-2"></div>
	<div class="auth-blob auth-blob-3"></div>
	<div class="auth-card">
		<div class="auth-card-head">
			<i class="fa-solid fa-shield-halved"></i>
			<h2>本人確認</h2>
			<p><span><?= e($user_name) ?></span> さん、「ハイウェイラジオとは」は重要なコンテンツのため、編集の前に本人確認をお願いします。<br><small>認証後15分間、編集と保存ができます。</small></p>
		</div>
<?php if ($lock_minutes > 0): ?>
		<div class="alert2 error"><i class="fa-solid fa-lock"></i> 試行回数の上限に達しました。約<?= (int) $lock_minutes ?>分後にもう一度お試しください。</div>
<?php endif; ?>
		<form class="challenge-form">
			<div class="input-group">
				<label for="password">パスワード</label>
				<input type="password" class="input" id="password" autocomplete="current-password" required>
			</div>
<?php if ($has_totp): ?>
			<div class="input-group">
				<label for="code">認証コード（6桁）</label>
				<input type="text" class="input" id="code" pattern="\d{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="123456">
			</div>
<?php endif; ?>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<button class="btn blue challenge-submit"><i class="fa-solid fa-check"></i> 認証する</button>
<?php if ($has_passkey): ?>
			<div class="challenge-sep"><span>または</span></div>
			<button type="button" class="btn outline blue challenge-passkey"><i class="fa-solid fa-key"></i> パスキーで認証</button>
<?php endif; ?>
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
