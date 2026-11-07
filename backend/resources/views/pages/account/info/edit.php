<?php
declare(strict_types=1);

/**
 * アカウント - プロフィール編集（V1 src/router/Account/Info.php の edit() を移行）。
 *
 * @var array<string,mixed> $user
 * @var string $turnstile_sitekey
 */
?>
		<h2 class="account-page-title"><i class="fa-solid fa-user-pen"></i> プロフィール編集</h2>
		<form class="act-edit-form">
			<fieldset class="form-section">
				<legend class="section-title"><i class="fa-solid fa-circle-info"></i> 基本情報</legend>
				<div class="section-grid">
					<div class="input-group">
						<label for="name">ユーザー名</label>
						<input type="text" class="input" id="name" autocomplete="username" value="<?= e($user['name'] ?? '') ?>" autocomplete="off" required>
					</div>
					<div class="input-group">
						<label for="email">メールアドレス</label>
						<input type="text" class="input" id="email" autocomplete="email" value="<?= e($user['email'] ?? '') ?>" autocomplete="off" required>
					</div>
					<div class="input-group">
						<label for="location">居場所</label>
						<input type="text" class="input" id="location" maxlength="50" placeholder="例: 東京都 / 神奈川県横浜市..." value="<?= e($user['location'] ?? '') ?>" autocomplete="off">
						<small>プロフィールに表示されます。公開範囲はプロフィール公開設定で変更できます。</small>
					</div>
					<div class="input-group full-width">
						<label for="desc">説明</label>
						<textarea id="desc" maxlength="250" autocomplete="off"><?= e($user['description'] ?? '') ?></textarea>
					</div>
				</div>
			</fieldset>
			<fieldset class="form-section">
				<legend class="section-title"><i class="fa-solid fa-lock"></i> パスワード変更</legend>
				<p class="section-desc">変更しない場合は、すべて空欄のままにしてください。</p>
				<div class="section-grid">
					<div class="input-group">
						<label for="pass0">現在のパスワード</label>
						<input type="password" class="input" id="pass0" autocomplete="current-password">
					</div>
					<div class="input-group">
						<label for="pass1">新しいパスワード</label>
						<input type="password" class="input" id="pass1" autocomplete="new-password">
					</div>
					<div class="input-group">
						<label for="pass2">新しいパスワード (確認)</label>
						<input type="password" class="input" id="pass2" autocomplete="new-password">
					</div>
				</div>
			</fieldset>
			<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
			<button class="btn blue"><i class="fa-solid fa-pen"></i> 変更</button>
		</form>
