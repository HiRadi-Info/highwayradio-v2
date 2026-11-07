<?php
declare(strict_types=1);

/**
 * アカウント - ユーザー情報 ホーム（V1 src/router/Account/Info.php の home() を移行）。
 *
 * @var array<string,mixed> $user
 * @var array{0:string,1:string} $role
 * @var string $last_login
 * @var string $updated_at
 */
$userId = (string) ($user['user_id'] ?? '');
$description = $user['description'] ?? '（説明なし）';
?>
		<h2 class="account-page-title"><i class="fa-solid fa-address-card"></i> ユーザー情報</h2>
		<hr>
		<div class="profile-container">
			<div class="profile-header">
				<img class="profile-picture" src="<?= e($userId !== '' ? url('api.act.img', ['id' => $userId]) : '') ?>">
				<h1 class="profile-name"><?= e($user['name'] ?? '') ?></h1>
				<div class="profile-sub"><i class="fa-solid <?= e($role[1]) ?>"></i> <?= e($role[0]) ?></div>
			</div>
			<div class="profile-body">
				<h2>プロフィール</h2>
				<p><?= nl2br(e((string) $description), false) ?></p>
				<hr>
				<p class="profile-other">
					<span><i class="fa-solid fa-id-badge"></i> <?= e($userId) ?></span><br>
					<span><i class="fa-solid fa-envelope"></i> <?= e($user['email'] ?? '') ?></span><br>
<?php if (!empty($user['location'])): ?>
					<span><i class="fa-solid fa-location-dot"></i> <?= e($user['location']) ?></span><br>
<?php endif; ?>
					<span class="point"><i class="fa-solid fa-coins"></i> <?= (int) ($user['point'] ?? 0) ?></span><br>
				</p>
			</div>
			<div class="profile-footer">
				<p class="login-date">
					最終ログイン: <?= e($last_login) ?><br>
					最終更新日: <?= e($updated_at) ?><br>
				</p>
				<hr>
				<a href="<?= e(url('account.info.graph')) ?>" class="btn light"><i class="fa-solid fa-chart-column"></i> 貢献度グラフ</a>
				<a href="<?= e(url('account.info.notifications')) ?>" class="btn light"><i class="fa-solid fa-bell"></i> 通知</a>
				<a href="<?= e(url('account.info.favorites')) ?>" class="btn light"><i class="fa-solid fa-star"></i> お気に入り</a>
				<a href="<?= e(url('account.info.leave')) ?>" class="btn red"><i class="fa-solid fa-user-minus"></i> 退会</a>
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
