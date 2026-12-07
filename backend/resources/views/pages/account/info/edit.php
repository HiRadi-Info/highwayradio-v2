<?php
declare(strict_types=1);

/**
 * アカウント - プロフィール編集（V1 src/router/Account/Info.php の edit() を移行）。
 *
 * @var array<string,mixed> $user
 * @var string $turnstile_sitekey
 * @var list<array<string,mixed>> $profile_links プロフィールリンク（最大5件・任意。verified を含む）
 */
$profileLinks = is_array($profile_links ?? null) ? array_values(array_filter($profile_links, 'is_array')) : [];
$profileLinks = array_slice($profileLinks, 0, 5);
$profileLinkFull = count($profileLinks) >= 5;
?>
		<h2 class="account-page-title"><?= ti_icon('user-edit') ?> プロフィール編集</h2>
		<form class="act-edit-form">
			<fieldset class="form-section">
				<legend class="section-title"><?= ti_icon('info-circle') ?> 基本情報</legend>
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
			<fieldset class="form-section" data-profile-links>
				<legend class="section-title"><?= ti_icon('link') ?> リンク（最大5件）</legend>
				<p class="section-desc">プロフィールに表示するリンクです。X・Instagram・ブログなど最大5件。<br>リンク先のページに、このプロフィールへの <code>rel="me"</code> リンクを貼ると本人確認済みマークが付きます（Mastodon などの本人確認と同じ仕組み）。</p>
				<div class="profile-link-rows" data-profile-link-rows>
<?php foreach ($profileLinks as $profileLink): ?>
<?php $linkVerified = !empty($profileLink['verified']); ?>
					<div class="profile-link-row">
						<input type="text" class="input" data-link-name maxlength="50" placeholder="表示名（例: X）" value="<?= e($profileLink['name'] ?? '') ?>" autocomplete="off">
						<input type="text" class="input" data-link-url maxlength="2048" placeholder="https://..." value="<?= e($profileLink['url'] ?? '') ?>" autocomplete="off">
						<span class="profile-link-verified" data-link-verified title="本人確認済み（rel=&quot;me&quot;）" aria-label="本人確認済み"<?= $linkVerified ? '' : ' hidden' ?>><?= ti_icon('circle-check') ?></span>
						<button type="button" class="btn outline red icon-only" data-link-remove title="削除" aria-label="削除"><?= ti_icon('trash') ?></button>
					</div>
<?php endforeach; ?>
				</div>
				<div class="profile-link-actions">
					<button type="button" class="btn light" data-link-add<?= $profileLinkFull ? ' disabled' : '' ?>><?= ti_icon('plus') ?> 追加</button>
					<small data-link-limit>最大5件まで登録できます。</small>
				</div>
			</fieldset>
			<fieldset class="form-section">
				<legend class="section-title"><?= ti_icon('lock') ?> パスワード変更</legend>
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
			<button class="btn blue" data-edit-submit><?= ti_icon('pencil') ?> 変更</button>
		</form>
