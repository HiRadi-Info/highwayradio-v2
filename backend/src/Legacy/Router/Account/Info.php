<?php
declare(strict_types = 1);
namespace Router\Account;

class Info {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo(true);
		$mode = $params[0] ?? null;
		switch($mode) {
			case "edit":
				return self::edit($base,$user);
			case "security":
				return self::security($base,$user);
			case "graph":
				return self::graph($base,$user);
			case "notifications":
				return self::notifications($base,$user);
			case "favorites":
				return self::favorites($base,$user);
			case "leave":
				return self::leave($base,$user);
			default:
				return self::home($base,$user);
		}
	}

	private static function graph(string $base,array $user): array {
		$contrib = \getContributions((string)$user["id"]);
		$total = (int)$contrib["total"];
		$survey = (int)$contrib["survey"];
		$check = (int)$contrib["check"];
		$comment = (int)$contrib["comment"];
		$graphHtml = \contributionGraphHtml($contrib);
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-chart-column"></i> 貢献度</h2>
		<hr>
		<p>過去1年の貢献（<strong>{$total}</strong> 件）</p>
		<div class="contrib-summary">
			<span class="badge status-0"><i class="fa-solid fa-camera"></i> 現地調査 {$survey} 件</span>
			<span class="badge status-1"><i class="fa-solid fa-pen-to-square"></i> 予備調査 {$check} 件</span>
			<span class="badge status-2"><i class="fa-solid fa-comments"></i> コメント {$comment} 件</span>
		</div>
		{$graphHtml}
		<small>
			※ 集計対象: 現地調査・予備調査の新規作成/編集、コメント投稿（お気に入りは含みません）。<br>
			※ 色は濃いほどその日の貢献が多いことを表します（0 / 1 / 2〜3 / 4〜6 / 7件以上）。
		</small>
		HTML;
		return self::layout($base,"アカウント - 貢献度","graph",$content);
	}

	private static function notifications(string $base,array $user): array {
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-bell"></i> 通知</h2>
		<p class="section-desc">ロール変更・コメント返信・お気に入り・ポイント達成などのお知らせが届きます。</p>
		<hr>
		<div class="notification-page">
			<div class="notification-head">
				<button class="btn small light" id="notifReadAll"><i class="fa-solid fa-check-double"></i> すべて既読にする</button>
			</div>
			<div id="notificationList"><p>読み込み中...</p></div>
		</div>
		<template id="notificationTemplate">
			<div class="notification-item">
				<div class="notification-icon"><i class="fa-solid fa-bell"></i></div>
				<div class="notification-body">
					<div class="notification-title"></div>
					<div class="notification-text"></div>
					<div class="notification-date"></div>
				</div>
			</div>
		</template>
		HTML;
		return self::layout($base,"アカウント - 通知","notifications",$content);
	}

	private static function favorites(string $base,array $user): array {
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-star"></i> お気に入りの放送局</h2>
		<p class="section-desc">放送局の詳細ページの★ボタンから追加・解除できます。</p>
		<hr>
		<div id="favList" class="fav-list">
			<div class="tile-container" id="favTiles"><p>読み込み中...</p></div>
		</div>
		<template id="favTileTemplate">
			<a class="tile flex" href="">
				<img src="" class="thumbnail" alt="">
				<div class="info flex">
					<h3></h3>
					<div class="station-meta flex"></div>
				</div>
			</a>
		</template>
		HTML;
		return self::layout($base,"アカウント - お気に入り","favorites",$content);
	}

	/**
	 * 左サイドバー + 右メインパネルのレイアウトで包んで返す
	 * デザインは更新履歴（Wiki風）を流用
	 */
	public static function layout(string $base,string $title,string $active,string $content): array {
		$user = \accountInfo();
		$uidEsc = \htmlspecialchars((string)($user["user_id"] ?? ""),ENT_QUOTES,"UTF-8");

		$items = [
			["{$base}/account/info","fa-solid fa-house","ホーム","home"],
			["{$base}/account/info/edit","fa-solid fa-user-pen","プロフィール編集","edit"],
			["{$base}/account/info/security","fa-solid fa-shield-halved","セキュリティ","security"],
			["{$base}/account/info/login-history","fa-solid fa-clock-rotate-left","ログイン情報","login-history"],
			["{$base}/account/info/graph","fa-solid fa-chart-column","貢献度","graph"],
			["{$base}/account/info/notifications","fa-solid fa-bell","通知","notifications"],
			["{$base}/account/info/favorites","fa-solid fa-star","お気に入り","favorites"],
		];
		$nav = "";
		foreach($items as [$href,$icon,$label,$key]) {
			$cls = "account-nav-item".($active === $key ? " active" : "");
			$nav .= "\t\t\t\t\t<a href=\"{$href}\" class=\"{$cls}\"><i class=\"{$icon}\"></i> {$label}</a>\n";
		}
		$profileCls = "account-nav-item external".($active === "profile" ? " active" : "");
		$nav .= "\t\t\t\t\t<hr class=\"account-sidebar-divider\">\n";
		$nav .= "\t\t\t\t\t<a href=\"{$base}/user/{$uidEsc}\" class=\"{$profileCls}\" target=\"_blank\" rel=\"noopener\"><i class=\"fa-solid fa-eye\"></i> プロフィールを確認<i class=\"fa-solid fa-arrow-up-right-from-square\"></i></a>\n";

		return [$title,false,<<<HTML
		<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<div class="account-container">
			<nav class="account-sidebar">
				<input type="checkbox" id="account-menu-toggle" class="account-menu-toggle" hidden>
				<label for="account-menu-toggle" class="account-menu-toggle-label" aria-label="メニュー一覧"><i class="fa-solid fa-list-ul"></i> アカウントメニュー<i class="fa-solid fa-chevron-down account-menu-chev"></i></label>
				<div class="account-menu-body">
					{$nav}
				</div>
			</nav>
			<div class="account-panel">
				{$content}
			</div>
		</div>
		HTML];
	}

	private static function home(string $base,array $user): array {
		$role = \accountRole($user["role"]);
		$desc = $user["description"] ?? "（説明なし）";
		$desc = \nl2br(\htmlspecialchars($desc,ENT_QUOTES,"UTF-8"),false);
		$lastLogin = new \DateTime($user["last_login"])->format("Y/m/d H:i:s");
		$updatedAt = new \DateTime($user["updated_at"])->format("Y/m/d H:i:s");
		$locationLine = "";
		if(!empty($user["location"])) {
			$locationLine = '<span><i class="fa-solid fa-location-dot"></i> '.\htmlspecialchars($user["location"],ENT_QUOTES,"UTF-8").'</span><br>';
		}
		$userIdEsc = \htmlspecialchars($user["user_id"] ?? "",ENT_QUOTES,"UTF-8");
		$emailEsc = \htmlspecialchars($user["email"] ?? "",ENT_QUOTES,"UTF-8");
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-address-card"></i> ユーザー情報</h2>
		<hr>
		<div class="profile-container">
			<div class="profile-header">
				<img class="profile-picture" src="{$base}/api/act/img?id={$userIdEsc}">
				<h1 class="profile-name">{$user["name"]}</h1>
				<div class="profile-sub"><i class="fa-solid {$role[1]}"></i> {$role[0]}</div>
			</div>
			<div class="profile-body">
				<h2>プロフィール</h2>
				<p>{$desc}</p>
				<hr>
				<p class="profile-other">
					<span><i class="fa-solid fa-id-badge"></i> {$userIdEsc}</span><br>
					<span><i class="fa-solid fa-envelope"></i> {$emailEsc}</span><br>
					{$locationLine}
					<span class="point"><i class="fa-solid fa-coins"></i> {$user["point"]}</span><br>
				</p>
			</div>
			<div class="profile-footer">
				<p class="login-date">
					最終ログイン: {$lastLogin}<br>
					最終更新日: {$updatedAt}<br>
				</p>
				<hr>
				<a href="{$base}/account/info/graph" class="btn light"><i class="fa-solid fa-chart-column"></i> 貢献度グラフ</a>
				<a href="{$base}/account/info/notifications" class="btn light"><i class="fa-solid fa-bell"></i> 通知</a>
				<a href="{$base}/account/info/favorites" class="btn light"><i class="fa-solid fa-star"></i> お気に入り</a>
				<a href="{$base}/account/info/leave" class="btn red"><i class="fa-solid fa-user-minus"></i> 退会</a>
			</div>
		</div>
		<div class="detail-section">
			<h2><i class="fa-solid fa-bell"></i> 通知設定</h2>
			<p class="section-desc">受け取る通知の種類を変更できます。</p>
			<form class="notification-settings-form">
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="role_change">
					<span class="visibility-text">
						<span class="visibility-title"><i class="fa-solid fa-user-shield"></i> ロール変更</span>
						<span class="visibility-desc">役職（情報提供者・データ検査者など）が変更されたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="comment_reply">
					<span class="visibility-text">
						<span class="visibility-title"><i class="fa-solid fa-reply"></i> コメント返信</span>
						<span class="visibility-desc">自分のコメントに返信が付いたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="favorite">
					<span class="visibility-text">
						<span class="visibility-title"><i class="fa-solid fa-star"></i> お気に入り</span>
						<span class="visibility-desc">自分が作成した放送局がお気に入りされたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="point">
					<span class="visibility-text">
						<span class="visibility-title"><i class="fa-solid fa-coins"></i> ポイント達成</span>
						<span class="visibility-desc">1週間ごとに、前回よりポイントが増えたときに通知</span>
					</span>
				</label>
				<div class="space-6px"></div>
				<button class="btn blue" type="submit"><i class="fa-solid fa-check"></i> 保存</button>
			</form>
		</div>
		HTML;
		return self::layout($base,"アカウント - ユーザー情報","home",$content);
	}

	private static function edit(string $base,array $user): array {
		// value / textarea に挿入するため必ずエスケープする
		$userLocation = \htmlspecialchars($user["location"] ?? "",ENT_QUOTES,"UTF-8");
		$userEmail = \htmlspecialchars($user["email"] ?? "",ENT_QUOTES,"UTF-8");
		$userDesc = \htmlspecialchars($user["description"] ?? "",ENT_QUOTES,"UTF-8");
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-user-pen"></i> プロフィール編集</h2>
		<form class="act-edit-form">
			<fieldset class="form-section">
				<legend class="section-title"><i class="fa-solid fa-circle-info"></i> 基本情報</legend>
				<div class="section-grid">
					<div class="input-group">
						<label for="name">ユーザー名</label>
						<input type="text" class="input" id="name" autocomplete="username" value="{$user['name']}" autocomplete="off" required>
					</div>
					<div class="input-group">
						<label for="email">メールアドレス</label>
						<input type="text" class="input" id="email" autocomplete="email" value="{$userEmail}" autocomplete="off" required>
					</div>
					<div class="input-group">
						<label for="location">居場所</label>
						<input type="text" class="input" id="location" maxlength="50" placeholder="例: 東京都 / 神奈川県横浜市..." value="{$userLocation}" autocomplete="off">
						<small>プロフィールに表示されます。公開範囲はプロフィール公開設定で変更できます。</small>
					</div>
					<div class="input-group full-width">
						<label for="desc">説明</label>
						<textarea id="desc" maxlength="250" autocomplete="off">{$userDesc}</textarea>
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
			<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
			<button class="btn blue"><i class="fa-solid fa-pen"></i> 変更</button>
		</form>
		HTML;
		return self::layout($base,"アカウント - プロフィール編集","edit",$content);
	}

	private static function security(string $base,array $user): array {
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-shield-halved"></i> セキュリティ</h2>
		<div class="security-container">
			<div class="detail-section">
				<h2><i class="fa-solid fa-eye"></i> プロフィール公開設定</h2>
				<p class="section-desc">他のユーザーに公開する情報を選択します。</p>
				<form class="profile-visibility-form">
					<div class="visibility-grid">
						<label class="visibility-option">
							<input type="checkbox" class="input" name="hidden_point" value="1">
							<span class="visibility-text">
								<span class="visibility-title"><i class="fa-solid fa-coins"></i> ポイント</span>
								<span class="visibility-desc">所持ポイント数を非公開にする</span>
							</span>
						</label>
						<label class="visibility-option">
							<input type="checkbox" class="input" name="hidden_role" value="2">
							<span class="visibility-text">
								<span class="visibility-title"><i class="fa-solid fa-shield-halved"></i> 役職（ロール）</span>
								<span class="visibility-desc">役職・権限を非公開にする</span>
							</span>
						</label>
						<label class="visibility-option">
							<input type="checkbox" class="input" name="hidden_survey" value="4">
							<span class="visibility-text">
								<span class="visibility-title"><i class="fa-solid fa-camera-retro"></i> 現地調査の履歴</span>
								<span class="visibility-desc">投稿した現地調査を非公開にする</span>
							</span>
						</label>
						<label class="visibility-option all">
							<input type="checkbox" class="input" name="hidden_all" value="7">
							<span class="visibility-text">
								<span class="visibility-title"><i class="fa-solid fa-eye-slash"></i> プロフィール全体</span>
								<span class="visibility-desc">名前・説明以外のすべてを非公開にする</span>
							</span>
						</label>
					</div>
					<button class="btn blue" type="submit"><i class="fa-solid fa-check"></i> 保存</button>
				</form>
			</div>
			<div class="detail-section">
				<h2><i class="fa-solid fa-shield-halved"></i> 不審なログイン検出</h2>
				<p class="section-desc">普段と異なるIPアドレスからログインすると「不審なログイン」として一時停止します。<br>iPhoneのiCloudプライベートリレーなどでIPアドレスが毎回変わる環境では誤って検出されることがあるため、検出の範囲（レベル）を変更できます。</p>
				<form class="suspicious-login-form">
					<label class="visibility-option">
						<span class="visibility-text">
							<span class="visibility-title"><i class="fa-solid fa-shield-halved"></i> 検出範囲</span>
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
					<button class="btn blue" type="submit"><i class="fa-solid fa-check"></i> 保存</button>
				</form>
			</div>
			<div class="detail-section">
				<h2><i class="fa-regular fa-window-restore"></i> Basic-認証</h2>
				<p class="section-desc">ユーザー名とパスワードによる簡易認証です。</p>
				<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> この認証方法は、安全性が他より<strong>非常に低く</strong>おすすめできません。ONにする場合は二要素認証が必須です。</div>
				<div class="basic-auth-div"></div>
			</div>
			<div class="detail-section">
				<h2><i class="fa-solid fa-fingerprint"></i> パスキー</h2>
				<p class="section-desc">指紋・顔認証・PINなどでログインできます。</p>
				<div class="security-actions">
					<button class="create-authn btn blue"><i class="fa-solid fa-circle-plus"></i> パスキーを作成</button>
				</div>
				<div class="passkey-list"></div>
			</div>
			<div class="detail-section">
				<h2><i class="fa-solid fa-hourglass-end"></i> 二要素認証（TOTP）</h2>
				<p class="section-desc">ワンタイムパスワードによる追加認証です。</p>
				<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> パスキーでログインした場合、二要素認証はスキップされます。</div>
				<div class="totp-buttons">
					<button class="create-totp btn blue"><i class="fa-solid fa-circle-plus"></i> 作成</button>
					<button class="remove-totp btn red"><i class="fa-solid fa-trash-can"></i> 削除</button>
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
					<iframe class="totp-qr-pdf" src="{$base}/api/act/totp?type=show&img=pdf" style="display:none" width="100%" height="555"></iframe>
					<img src="{$base}/api/act/totp?type=show" class="totp-qr">
				</details>
			</div>
		</div>
		HTML;
		return self::layout($base,"アカウント - セキュリティ","security",$content);
	}

	private static function leave(string $base,array $user): array {
		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-user-minus"></i> 退会</h2>
		<div class="alert2 warning">
			<i class="fa-solid fa-triangle-exclamation"></i>
			<p>退会すると、以下のようになります。</p>
			<ul>
				<li>アカウントにログインできなくなります</li>
				<li>プロフィールは非表示になります</li>
				<li>投稿した現地調査・予備調査は<strong>匿名化されて残ります</strong></li>
			</ul>
			<p>この操作は取り消せません。</p>
		</div>
		<div class="cf-turnstile" data-sitekey="0x4AAAAAACwV9qoZ0sWv-R_5"></div>
		<button class="btn red" id="leaveConfirm">
			<i class="fa-solid fa-user-minus"></i> 退会する
		</button>
		HTML;
		return self::layout($base,"アカウント - 退会","leave",$content);
	}
}
