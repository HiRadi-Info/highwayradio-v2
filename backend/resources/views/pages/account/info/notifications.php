<?php
declare(strict_types=1);

/**
 * アカウント - 通知（V1 src/router/Account/Info.php の notifications() を移行）。
 * 一覧は frontend/src/main.js が #notificationList に描画する。
 */
?>
		<h2 class="account-page-title"><?= ti_icon('bell') ?> 通知</h2>
		<p class="section-desc">ロール変更・コメント返信・お気に入り・ポイント達成などのお知らせが届きます。</p>
		<hr>
		<div class="notification-page">
			<div class="notification-head">
				<button class="btn small light" id="notifReadAll"><?= ti_icon('checks') ?> すべて既読にする</button>
			</div>
			<div id="notificationList"><p>読み込み中...</p></div>
		</div>
		<template id="notificationTemplate">
			<div class="notification-item">
				<div class="notification-icon"><?= ti_icon('bell') ?></div>
				<div class="notification-body">
					<div class="notification-title"></div>
					<div class="notification-text"></div>
					<div class="notification-date"></div>
				</div>
			</div>
		</template>
