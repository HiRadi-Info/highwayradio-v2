<?php
declare(strict_types=1);

/**
 * /account/info/security 本文（V1 Router\Account\Info::security 相当）。
 *
 * @var string $base
 */
?>
<h2 class="account-page-title"><?= ti_icon('shield-half') ?> セキュリティ</h2>
<div class="security-container">
	<div class="detail-section">
		<h2><?= ti_icon('eye') ?> プロフィール公開設定</h2>
		<p class="section-desc">他のユーザーに公開する情報を選択します。</p>
		<form class="profile-visibility-form">
			<div class="visibility-grid">
				<label class="visibility-option">
					<input type="checkbox" class="input" name="hidden_point" value="1">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('coins') ?> ポイント</span>
						<span class="visibility-desc">所持ポイント数を非公開にする</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="hidden_role" value="2">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('shield-half') ?> 役職（ロール）</span>
						<span class="visibility-desc">役職・権限を非公開にする</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="hidden_survey" value="4">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('camera') ?> 現地調査の記録</span>
						<span class="visibility-desc">投稿した現地調査を非公開にする</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="hidden_check" value="16">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('edit') ?> 予備調査の記録</span>
						<span class="visibility-desc">編集した予備調査の履歴を非公開にする</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="hidden_follow" value="32">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('users') ?> フォロー・フォロワー</span>
						<span class="visibility-desc">フォロー・フォロワーの一覧と件数を非公開にする</span>
					</span>
				</label>
				<label class="visibility-option all">
					<input type="checkbox" class="input" name="hidden_all" value="8">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('eye-off') ?> プロフィール全体</span>
						<span class="visibility-desc">名前・説明以外のすべてを非公開にする</span>
					</span>
				</label>
			</div>
			<button class="btn blue" type="submit"><?= ti_icon('check') ?> 保存</button>
		</form>
	</div>
	<div class="detail-section">
		<h2><?= ti_icon('shield-half') ?> 不審なログイン検出</h2>
		<p class="section-desc">普段と異なるIPアドレスからログインすると「不審なログイン」として一時停止します。<br>iPhoneのiCloudプライベートリレーなどでIPアドレスが毎回変わる環境では誤って検出されることがあるため、検出の範囲（レベル）を変更できます。</p>
		<form class="suspicious-login-form">
			<label class="visibility-option">
				<span class="visibility-text">
					<span class="visibility-title"><?= ti_icon('shield-half') ?> 検出範囲</span>
					<span class="visibility-desc">レベルを緩めるほど誤検出は減りますが、普段と異なる地域からのログインを見逃す可能性があります。</span>
				</span>
				<select class="input" name="level">
					<option value="strict">厳密 – IPが履歴にない場合のみ検出</option>
					<option value="region" selected>地域（既定） – 同じ都道府県からの履歴があれば検出しない</option>
					<option value="country">国 – 同じ国からの履歴があれば検出しない</option>
					<option value="off">無効 – 検出しない（セキュリティ低下に注意）</option>
				</select>
			</label>
			<div class="space-6px"></div>
			<button class="btn blue" type="submit"><?= ti_icon('check') ?> 保存</button>
		</form>
	</div>
	<div class="detail-section">
		<h2><?= ti_icon('window-maximize') ?> Basic-認証</h2>
		<p class="section-desc">ユーザー名とパスワードによる簡易認証です。</p>
		<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> この認証方法は、安全性が他より<strong>非常に低く</strong>おすすめできません。ONにする場合は二要素認証が必須です。</div>
		<div class="basic-auth-div"></div>
	</div>
	<div class="detail-section">
		<h2><?= ti_icon('fingerprint') ?> パスキー</h2>
		<p class="section-desc">指紋・顔認証・PINなどでログインできます。</p>
		<div class="security-actions">
			<button class="create-authn btn blue"><?= ti_icon('circle-plus') ?> パスキーを作成</button>
		</div>
		<div class="passkey-list"></div>
	</div>
	<div class="detail-section">
		<h2><?= ti_icon('hourglass') ?> 二要素認証（TOTP）</h2>
		<p class="section-desc">ワンタイムパスワードによる追加認証です。</p>
		<div class="alert2 info"><?= ti_icon('info-circle') ?> パスキーでログインした場合、二要素認証はスキップされます。</div>
		<div class="totp-buttons">
			<button class="create-totp btn blue"><?= ti_icon('circle-plus') ?> 作成</button>
			<button class="remove-totp btn red"><?= ti_icon('trash') ?> 削除</button>
		</div>
		<details>
			<summary>QRコードを表示</summary>
			<select class="totp-qr-select">
				<option selected>SVG</option>
				<option>PNG</option>
				<option>GIF</option>
				<option>WebP</option>
				<option>PDF</option>
			</select>
			<iframe class="totp-qr-pdf" src="<?= e($base . '/api/act/totp?type=show&img=pdf') ?>" style="display:none" width="100%" height="555" title="二要素認証（TOTP）の登録用QRコード（PDF）"></iframe>
			<img src="<?= e($base . '/api/act/totp?type=show') ?>" class="totp-qr" alt="二要素認証（TOTP）の登録用QRコード">
		</details>
	</div>
</div>
