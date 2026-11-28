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
		<h2 class="account-page-title"><?= ti_icon('id-badge') ?> ユーザー情報</h2>
		<hr>
		<div class="profile-container">
			<div class="profile-header">
				<img class="profile-picture" src="<?= e($userId !== '' ? url('api.act.img', ['id' => $userId]) : '') ?>">
				<h1 class="profile-name"><?= e($user['name'] ?? '') ?></h1>
				<div class="profile-sub"><?= ti_icon((string) $role[1]) ?> <?= e($role[0]) ?></div>
			</div>
			<div class="profile-body">
				<h2>プロフィール</h2>
				<p><?= nl2br(e((string) $description), false) ?></p>
				<hr>
				<p class="profile-other">
					<span><?= ti_icon('id-badge') ?> <?= e($userId) ?></span><br>
					<span><?= ti_icon('mail') ?> <?= e($user['email'] ?? '') ?></span><br>
<?php if (!empty($user['location'])): ?>
					<span><?= ti_icon('map-pin') ?> <?= e($user['location']) ?></span><br>
<?php endif; ?>
					<span class="point"><?= ti_icon('coins') ?> <?= (int) ($user['point'] ?? 0) ?></span><br>
				</p>
			</div>
			<div class="profile-footer">
				<p class="login-date">
					最終ログイン: <?= e($last_login) ?><br>
					最終更新日: <?= e($updated_at) ?><br>
				</p>
				<hr>
				<a href="<?= e(url('account.info.graph')) ?>" class="btn light"><?= ti_icon('chart-column') ?> 貢献度グラフ</a>
				<a href="<?= e(url('account.info.favorites')) ?>" class="btn light"><?= ti_icon('star') ?> お気に入り</a>
				<a href="<?= e(url('account.info.leave')) ?>" class="btn red"><?= ti_icon('user-minus') ?> 退会</a>
			</div>
		</div>
		<div class="detail-section" id="notification-settings">
			<h2><?= ti_icon('bell') ?> 通知設定</h2>
			<p class="section-desc">受け取る通知の種類を変更できます。</p>
			<form class="notification-settings-form">
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="role_change">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('user-shield') ?> ロール変更</span>
						<span class="visibility-desc">役職（情報提供者・データ検査者など）が変更されたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="comment_reply">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('corner-up-left') ?> コメント返信</span>
						<span class="visibility-desc">自分のコメントに返信が付いたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="follow">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('user-plus') ?> フォロー</span>
						<span class="visibility-desc">自分がフォローされたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="favorite">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('star') ?> お気に入り</span>
						<span class="visibility-desc">自分が作成した放送局がお気に入りされたときに通知</span>
					</span>
				</label>
				<label class="visibility-option">
					<input type="checkbox" class="input" name="type" value="point">
					<span class="visibility-text">
						<span class="visibility-title"><?= ti_icon('coins') ?> ポイント達成</span>
						<span class="visibility-desc">1週間ごとに、前回よりポイントが増えたときに通知</span>
					</span>
				</label>
				<div class="space-6px"></div>
				<button class="btn blue" type="submit"><?= ti_icon('check') ?> 保存</button>
			</form>
		</div>
